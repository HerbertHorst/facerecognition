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
use OCP\Files\Node;
use OCP\Files\Events\Node\NodeWrittenEvent;

use OCP\IUserManager;
use OCP\IUserSession;

use OCA\FaceRecognition\Service\FileService;
use OCA\FaceRecognition\Service\SettingsService;
use OCA\FaceRecognition\Service\SharedFilesService;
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

	/** @var SharedFilesService */
	private $sharedFiles;

	public function __construct(LoggerInterface       $logger,
	                            IUserManager          $userManager,
	                            IUserSession          $userSession,
	                            FaceMapper            $faceMapper,
	                            ImageMapper           $imageMapper,
	                            ClusterMapper         $clusterMapper,
	                            SettingsService       $settingsService,
	                            FileService           $fileService,
	                            WaitlistService       $waitlistService,
	                            XmpMapper             $xmpMapper,
	                            SharedFilesService    $sharedFiles)
	{
		$this->sharedFiles           = $sharedFiles;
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
	 *
	 * The event tells it for the account that wrote. A photo that is shared
	 * is the same file in the other accounts that analyze it, and they are
	 * told here as well.
	 */
	public function handle(Event $event): void {
		$restored = is_a($event, self::NODE_RESTORED_EVENT);
		if (!($event instanceof NodeWrittenEvent) && !$restored) {
			return;
		}

		$node = $restored ? $event->getTarget() : $event->getNode();
		if (!$restored && $node instanceof File && XmpService::isOwnWrite((int) $node->getId())) {
			// The app wrote the names into it: the same picture, with a new
			// size in bytes. It is not analyzed again, in any account.
			$fileId = (int) $node->getId();
			$size = (int) $node->getSize();
			$this->imageMapper->setFileSizeOfFile($node->getOwner()->getUID(), $fileId, $size);
			foreach ($this->othersWithImage($fileId, $node->getOwner()->getUID()) as $userId => $imageId) {
				$this->imageMapper->setFileSizeOfFile($userId, $fileId, $size);
			}
			return;
		}

		$handled = $this->handleForWriter($node, $restored);
		try {
			$this->tellOthers($node, $restored, $handled);
		} catch (\Throwable $e) {
			// Never in the way of the write itself.
			$this->logger->warning('Face Recognition could not tell the other accounts of ' . $node->getName() . ': ' . $e->getMessage());
		}
	}

	/**
	 * What the write means for the account it happened in.
	 *
	 * @return string|null the account whose image of the file was taken
	 *  care of, or null when there was none to take care of
	 */
	private function handleForWriter(Node $node, bool $restored): ?string {
		if (!$this->fileService->isAllowedNode($node)) {
			// Nextcloud sends the Hooks when create thumbnails for example.
			return null;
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
			return null;
		}

		$modelId = $this->settingsService->getCurrentFaceModel();
		if ($modelId === SettingsService::FALLBACK_CURRENT_MODEL) {
			$this->logger->debug("Skipping inserting file since there are no configured model");
			return null;
		}

		$owner = null;
		if ($this->fileService->isUserFile($node)) {
			$owner = $node->getOwner()->getUid();
		} else {
			if (!$this->userSession->isLoggedIn()) {
				$this->logger->debug('Skipping interting file ' . $node->getName() . ' since we cannot determine the owner.');
				return null;
			}
			$owner = $this->userSession->getUser()->getUID();
		}

		if (!$this->userManager->userExists($owner)) {
			$this->logger->debug(
				"Skipping inserting file " . $node->getName() . " because it seems that user  " . $owner . " doesn't exist");
			return null;
		}

		$enabled = $this->settingsService->getUserEnabled($owner);
		if (!$enabled) {
			$this->logger->debug('The user ' . $owner . ' not have the analysis enabled. Skipping');
			return null;
		}

		if ($node->getName() === FileService::NOMEDIA_FILE ||
		    $node->getName() === FileService::NOIMAGE_FILE) {
			// If user added this file, it means all images in this and all child directories should be removed.
			// Instead of doing that here, it's better to just add flag that image removal should be done.
			$this->settingsService->setNeedRemoveStaleImages(true, $owner);
			return null;
		}

		if ($node->getName() === FileService::FACERECOGNITION_SETTINGS_FILE) {
			// This file can enable or disable the analysis, so I have to look for new files and forget others.
			$this->settingsService->setNeedRemoveStaleImages(true, $owner);
			$this->settingsService->setUserFullScanDone(false, $owner);
			return null;
		}

		if (!$this->settingsService->isAllowedMimetype($node->getMimeType())) {
			// The file is not an image or the model does not support it
			return null;
		}

		if ($this->fileService->isUnderNoDetection($node)) {
			$this->logger->debug(
				"Skipping inserting image " . $node->getName() . " because is inside an folder that contains a .nomedia file");
			return null;
		}

		$this->logger->debug("Inserting/updating image " . $node->getName() . " for face recognition");

		$this->imageWritten($owner, (int) $node->getId(), $modelId, self::relativePath($owner, $node->getPath()), true);

		return $owner;
	}

	/**
	 * The file of an image of the account was written: what was found on it
	 * is of the version before.
	 *
	 * @param string|null $path where the file is, in the files of the account
	 * @param bool $insert whether the account gets an image of the file if
	 *  it has none yet
	 */
	private function imageWritten(string $owner, int $fileId, int $modelId, ?string $path, bool $insert): void {
		$image = new Image();
		$image->setUser($owner);
		$image->setFile($fileId);
		$image->setModel($modelId);

		// What the other models found is from before the change: their
		// faces stay, but are never taken over by themselves any more. Also
		// when the current model does not know the photo yet, as right after
		// a switch of the model.
		$this->imageMapper->markFileChanged($owner, $fileId, $modelId);

		$imageId = $this->imageMapper->imageExists($image);
		if ($imageId === null) {
			if ($insert) {
				// todo: can we have larger transaction with bulk insert?
				$this->imageMapper->insert($image);
			}
		} else {
			// What the user decided about the faces that go now is kept on
			// the waitlist, with what the photo was like before. It comes
			// back by itself where the photo is still the same picture, and
			// waits for the user where it changed.
			$this->rememberDecisions($owner, $imageId, $path);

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
	 * The other accounts that have an image of the file.
	 *
	 * @return array<string, int> [userId => imageId]
	 */
	private function othersWithImage(int $fileId, ?string $except): array {
		$modelId = $this->settingsService->getCurrentFaceModel();
		if ($modelId === SettingsService::FALLBACK_CURRENT_MODEL) {
			return [];
		}
		$others = $this->imageMapper->findUsersOfFile($fileId, $modelId);
		if (!is_null($except)) {
			unset($others[$except]);
		}
		return $others;
	}

	/**
	 * What the write means for the accounts other than the one it happened
	 * in: the ones that have an image of the file, whose faces are of the
	 * version before, and the ones the file is shared with, that analyze
	 * the photos shared with them and do not know this one yet.
	 *
	 * @param string|null $handled the account already taken care of
	 */
	private function tellOthers(Node $node, bool $restored, ?string $handled): void {
		if (preg_match('#^/[^/]+/files/#', (string) $node->getPath()) !== 1) {
			// Not among the files of an account: a preview, a version, the
			// trash bin.
			return;
		}
		if ($node instanceof Folder) {
			if ($restored) {
				$this->sharedFiles->lookForNewPhotos($this->sharedFiles->recipientsOf($node, $handled));
			}
			return;
		}
		if (!($node instanceof File)) {
			return;
		}

		$name = $node->getName();
		if ($name === FileService::NOMEDIA_FILE || $name === FileService::NOIMAGE_FILE ||
		    $name === FileService::FACERECOGNITION_SETTINGS_FILE) {
			// It takes the photos next to it out of the analysis, or puts
			// them back, in every account that reaches them.
			$recipients = $this->sharedFiles->recipientsOf($node, $handled);
			$this->sharedFiles->lookForGonePhotos($recipients);
			$this->sharedFiles->lookForNewPhotos($recipients);
			return;
		}

		if (!$this->settingsService->isAllowedMimetype((string) $node->getMimeType())) {
			return;
		}
		$modelId = $this->settingsService->getCurrentFaceModel();
		if ($modelId === SettingsService::FALLBACK_CURRENT_MODEL) {
			return;
		}

		$fileId = (int) $node->getId();
		$known = $this->othersWithImage($fileId, $handled);
		// A photo back from the trash bin is the picture it was: what the
		// accounts that still have it found on it holds.
		foreach ($restored ? [] : $known as $userId => $imageId) {
			if (!$this->settingsService->getUserEnabled($userId)) {
				// Its data goes when the job sees the analysis is off.
				continue;
			}
			$this->imageWritten($userId, $fileId, $modelId, null, false);
		}

		// Written by an account it is shared with, it is new to its owner
		// as well, who has it as a file of their own.
		$candidates = $this->sharedFiles->recipientsOf($node, $handled);
		$owner = $node->getOwner();
		if (!is_null($owner) && $owner->getUID() !== $handled &&
		    $this->settingsService->getUserEnabled($owner->getUID())) {
			$candidates[] = $owner->getUID();
		}

		foreach (array_unique($candidates) as $userId) {
			if (isset($known[$userId])) {
				continue;
			}
			// As that account reaches it: the folder it is in may be out
			// of its analysis.
			$theirs = $this->sharedFiles->nodeFor($userId, $fileId);
			if (is_null($theirs) || !$this->fileService->isAllowedNode($theirs, $userId) ||
			    $this->fileService->isUnderNoDetection($theirs)) {
				continue;
			}
			$this->imageWritten($userId, $fileId, $modelId, null, true);
		}
	}

	/**
	 * Keeps the decisions on the faces that the change deletes: the ones the
	 * analysis found. The faces the user put there stay on the photo anyway.
	 */
	private function rememberDecisions(string $owner, int $imageId, ?string $path): void {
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
				$this->waitlistService->rememberImage($owner, $imageId, $going, $path);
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
