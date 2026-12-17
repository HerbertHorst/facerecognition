<?php
declare(strict_types=1);
/**
 * @copyright Copyright (c) 2016, Roeland Jago Douma <roeland@famdouma.nl>
 * @copyright Copyright (c) 2017-2021 Matias De lellis <mati86dl@gmail.com>
 * @copyright Copyright (c) 2021 Ming Tsang <nkming2@gmail.com>
 *
 * @author Roeland Jago Douma <roeland@famdouma.nl>
 * @author Matias De lellis <mati86dl@gmail.com>
 * @author Ming Tsang <nkming2@gmail.com>
 *
 * @license GNU AGPL version 3 or any later version
 *
 * This program is free software: you can redistribute it and/or modify
 * it under the terms of the GNU Affero General Public License as
 * published by the Free Software Foundation, either version 3 of the
 * License, or (at your option) any later version.
 *
 * This program is distributed in the hope that it will be useful,
 * but WITHOUT ANY WARRANTY; without even the implied warranty of
 * MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE.  See the
 * GNU Affero General Public License for more details.
 *
 * You should have received a copy of the GNU Affero General Public License
 * along with this program.  If not, see <http://www.gnu.org/licenses/>.
 *
 */

namespace OCA\FaceRecognition\Listener;

use OCP\EventDispatcher\Event;
use OCP\EventDispatcher\IEventListener;

use OCP\Files\File;
use OCP\Files\Folder;
use OCP\Files\Events\Node\NodeWrittenEvent;

use OCP\IUserManager;
use OCP\IUserSession;

use OCA\FaceRecognition\Service\FileService;
use OCA\FaceRecognition\Service\SettingsService;
use OCA\FaceRecognition\Service\WaitlistService;
use OCA\FaceRecognition\Service\XmpService;
use OCA\FaceRecognition\Db\FaceMapper;
use OCA\FaceRecognition\Db\Image;
use OCA\FaceRecognition\Db\ImageMapper;
use OCA\FaceRecognition\Db\XmpMapper;
use OCA\FaceRecognition\Db\ClusterMapper;

use Psr\Log\LoggerInterface;

class PostWriteListener implements IEventListener {

	/** The event of the trash bin, which may not be installed */
	public const NODE_RESTORED_EVENT = 'OCA\\Files_Trashbin\\Events\\NodeRestoredEvent';

	/** @var LoggerInterface $logger */
	private $logger;

	/** @var IUserManager */
	private $userManager;

	/** @var IUserSession */
	private $userSession;

	/** @var FaceMapper */
	private $faceMapper;

	/** @var ImageMapper */
	private $imageMapper;

	/** @var ClusterMapper */
	private $clusterMapper;

	/** @var SettingsService */
	private $settingsService;

	/** @var FileService */
	private $fileService;

	/** @var XmpMapper */
	private $xmpMapper;

	/** @var WaitlistService */
	private $waitlistService;

	public function __construct(LoggerInterface       $logger,
	                            IUserManager          $userManager,
	                            IUserSession          $userSession,
	                            FaceMapper            $faceMapper,
	                            ImageMapper           $imageMapper,
	                            ClusterMapper         $clusterMapper,
	                            SettingsService       $settingsService,
	                            FileService           $fileService,
	                            WaitlistService       $waitlistService,
	                            XmpMapper             $xmpMapper)
	{
		$this->logger                = $logger;
		$this->userManager           = $userManager;
		$this->userSession           = $userSession;
		$this->faceMapper            = $faceMapper;
		$this->imageMapper           = $imageMapper;
		$this->clusterMapper         = $clusterMapper;
		$this->settingsService       = $settingsService;
		$this->fileService           = $fileService;
		$this->waitlistService       = $waitlistService;
		$this->xmpMapper             = $xmpMapper;
	}


	/**
	 * A node has been updated. We just store the file id
	 * with the current user in the DB
	 *
	 * A node restored from the trash bin is new to the app as well: deleting
	 * it forgot its image, and moving it back writes nothing.
	 */
	public function handle(Event $event): void {
		$restored = is_a($event, self::NODE_RESTORED_EVENT);
		if (!($event instanceof NodeWrittenEvent) && !$restored) {
			return;
		}

		$node = $restored ? $event->getTarget() : $event->getNode();
		if (!$restored && $node instanceof File && XmpService::isOwnWrite((int) $node->getId())) {
			// The app wrote the names into it: the same picture, with a new
			// size in bytes. It is not analyzed again.
			$this->imageMapper->setFileSizeOfFile($node->getOwner()->getUID(), (int) $node->getId(), (int) $node->getSize());
			return;
		}
		if (!$this->fileService->isAllowedNode($node)) {
			// Nextcloud sends the Hooks when create thumbnails for example.
			return;
		}

		if ($node instanceof File && strpos((string) $node->getMimeType(), 'image/') === 0) {
			// Written by someone else, or an older version is back: the
			// sizes the photo had before the app wrote its names into it are
			// not known to be the same picture any more.
			$this->xmpMapper->forgetSizes((int) $node->getId());
		}

		if ($node instanceof Folder) {
			if ($restored && $this->fileService->isUserFile($node)) {
				// The photos in it are looked for on the next run, as the
				// scan of all the files of the user does.
				$this->settingsService->setUserFullScanDone(false, $node->getOwner()->getUid());
			}
			return;
		}

		$modelId = $this->settingsService->getCurrentFaceModel();
		if ($modelId === SettingsService::FALLBACK_CURRENT_MODEL) {
			$this->logger->debug("Skipping inserting file since there are no configured model");
			return;
		}

		$owner = null;
		if ($this->fileService->isUserFile($node)) {
			$owner = $node->getOwner()->getUid();
		} else {
			if (!$this->userSession->isLoggedIn()) {
				$this->logger->debug('Skipping interting file ' . $node->getName() . ' since we cannot determine the owner.');
				return;
			}
			$owner = $this->userSession->getUser()->getUID();
		}

		if (!$this->userManager->userExists($owner)) {
			$this->logger->debug(
				"Skipping inserting file " . $node->getName() . " because it seems that user  " . $owner . " doesn't exist");
			return;
		}

		$enabled = $this->settingsService->getUserEnabled($owner);
		if (!$enabled) {
			$this->logger->debug('The user ' . $owner . ' not have the analysis enabled. Skipping');
			return;
		}

		if ($node->getName() === FileService::NOMEDIA_FILE ||
		    $node->getName() === FileService::NOIMAGE_FILE) {
			// If user added this file, it means all images in this and all child directories should be removed.
			// Instead of doing that here, it's better to just add flag that image removal should be done.
			$this->settingsService->setNeedRemoveStaleImages(true, $owner);
			return;
		}

		if ($node->getName() === FileService::FACERECOGNITION_SETTINGS_FILE) {
			// This file can enable or disable the analysis, so I have to look for new files and forget others.
			$this->settingsService->setNeedRemoveStaleImages(true, $owner);
			$this->settingsService->setUserFullScanDone(false, $owner);
			return;
		}

		if (!$this->settingsService->isAllowedMimetype($node->getMimeType())) {
			// The file is not an image or the model does not support it
			return;
		}

		if ($this->fileService->isUnderNoDetection($node)) {
			$this->logger->debug(
				"Skipping inserting image " . $node->getName() . " because is inside an folder that contains a .nomedia file");
			return;
		}

		$this->logger->debug("Inserting/updating image " . $node->getName() . " for face recognition");

		$image = new Image();
		$image->setUser($owner);
		$image->setFile($node->getId());
		$image->setModel($modelId);

		// What the other models found is from before the change: their
		// faces stay, but are never taken over by themselves any more. Also
		// when the current model does not know the photo yet, as right after
		// a switch of the model.
		$this->imageMapper->markFileChanged($owner, (int) $node->getId(), $modelId);

		$imageId = $this->imageMapper->imageExists($image);
		if ($imageId === null) {
			// todo: can we have larger transaction with bulk insert?
			$this->imageMapper->insert($image);
		} else {
			// What the user decided about the faces that go now is kept on
			// the waitlist, with what the photo was like before. It comes
			// back by itself where the photo is still the same picture, and
			// waits for the user where it changed.
			$this->rememberDecisions($owner, $imageId, $node->getPath());

			$this->imageMapper->resetImage($image);
			// The faces the analysis found on the previous version of the image
			// are dropped, and the ones of the new version are clustered on the
			// next run. The clusters they belonged to are left alone: nothing
			// rebuilds them.
			//
			// What the user put there by hand stays, and so do the regions
			// that were searched: writing the date or the place of a photo
			// into its metadata is a new version too, and the analysis cannot
			// bring a marking back. It takes over the ones it finds by itself
			// on the new version, as it does on any analysis.
			$facesRemoved = $this->faceMapper->removeAnalysisFacesFromImage($imageId);

			// If any person is now without faces, remove those (empty) persons
			foreach ($facesRemoved as $faceRemoved) {
				if ($faceRemoved->getCluster() !== null) {
					$this->clusterMapper->removeIfEmpty($faceRemoved->getCluster());
				}
			}
		}
	}

	/**
	 * Keeps the decisions on the faces that the change deletes: the ones the
	 * analysis found. The faces the user put there stay on the photo anyway.
	 */
	private function rememberDecisions(string $owner, int $imageId, string $path): void {
		try {
			$manual = [];
			foreach ($this->faceMapper->findManualFacesOfImage($imageId) as $face) {
				$manual[(int) $face->getId()] = true;
			}
			$going = [];
			foreach ($this->faceMapper->findByImage($imageId) as $face) {
				if (!isset($manual[(int) $face->getId()])) {
					$going[] = (int) $face->getId();
				}
			}
			if (!empty($going)) {
				$this->waitlistService->rememberImage($owner, $imageId, $going, self::relativePath($owner, $path));
			}
		} catch (\Exception $e) {
			$this->logger->error('Cannot keep the decisions of the image ' . $imageId . ' before it is analyzed again: ' . $e->getMessage());
		}
	}

	/**
	 * Where a file is in the files of its owner, or null when it is not in
	 * them.
	 */
	public static function relativePath(string $owner, string $path): ?string {
		$prefix = '/' . $owner . '/files/';
		return (strpos($path, $prefix) === 0) ? substr($path, strlen($prefix)) : null;
	}

}
