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

use OCP\Files\FileInfo;
use OCP\Files\Folder;
use OCP\Files\Node;
use OCP\Files\Events\Node\BeforeNodeDeletedEvent;
use OCP\Files\Events\Node\NodeDeletedEvent;

use OCP\IUserSession;

use OCA\FaceRecognition\Service\FileService;
use OCA\FaceRecognition\Service\SettingsService;
use OCA\FaceRecognition\Service\SharedFilesService;
use OCA\FaceRecognition\Service\WaitlistService;
use OCA\FaceRecognition\Db\FaceMapper;
use OCA\FaceRecognition\Db\Image;
use OCA\FaceRecognition\Db\ImageMapper;
use OCA\FaceRecognition\Db\ClusterMapper;

use Psr\Log\LoggerInterface;

class PostDeleteListener implements IEventListener {

	/** @var LoggerInterface $logger */
	private $logger;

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

	/** @var WaitlistService */
	private $waitlistService;

	/** @var SharedFilesService */
	private $sharedFiles;

	/**
	 * Who reached what is being deleted, through a share: its path, and the
	 * accounts.
	 *
	 * @var array<string, string[]>
	 */
	private static $recipients = [];

	public function __construct(LoggerInterface       $logger,
	                            IUserSession          $userSession,
	                            FaceMapper            $faceMapper,
	                            ImageMapper           $imageMapper,
	                            ClusterMapper         $clusterMapper,
	                            SettingsService       $settingsService,
	                            FileService           $fileService,
	                            WaitlistService       $waitlistService,
	                            SharedFilesService    $sharedFiles)
	{
		$this->sharedFiles           = $sharedFiles;
		$this->logger                = $logger;
		$this->userSession           = $userSession;
		$this->faceMapper            = $faceMapper;
		$this->imageMapper           = $imageMapper;
		$this->clusterMapper         = $clusterMapper;
		$this->settingsService       = $settingsService;
		$this->fileService           = $fileService;
		$this->waitlistService       = $waitlistService;
	}


	/**
	 * A node has been deleted. Remove faces with file id
	 * with the current user in the DB
	 *
	 * The event tells it for the account that deleted. A photo that is
	 * shared is gone in the other accounts that analyze it as well, and
	 * what they reach is only known before it is deleted.
	 */
	public function handle(Event $event): void {
		if ($event instanceof BeforeNodeDeletedEvent) {
			$this->rememberRecipients($event->getNode());
			return;
		}
		if (!($event instanceof NodeDeletedEvent)) {
			return;
		}

		$node = $event->getNode();
		$handled = $this->handleForDeleter($node);
		try {
			$this->tellOthers($node, $handled);
		} catch (\Throwable $e) {
			// Never in the way of the deletion itself.
			$this->logger->warning('Face Recognition could not tell the other accounts that ' . $node->getName() . ' is gone: ' . $e->getMessage());
		}
	}

	/**
	 * What the deletion means for the account it happened in.
	 *
	 * @return string|null the account whose image of the file was taken
	 *  care of, or null when there was none to take care of
	 */
	private function handleForDeleter(Node $node): ?string {
		if (!$this->fileService->isAllowedNode($node)) {
			// Nextcloud sends the Hooks when create thumbnails for example.
			return null;
		}

		$modelId = $this->settingsService->getCurrentFaceModel();
		if ($modelId === SettingsService::FALLBACK_CURRENT_MODEL) {
			$this->logger->debug("Skipping deleting file since there are no configured model");
			return null;
		}

		$owner = null;
		if ($this->fileService->isUserFile($node)) {
			$owner = $node->getOwner()->getUid();
		} else {
			if (!$this->userSession->isLoggedIn()) {
				$this->logger->debug('Skipping deleting ' . $node->getName() .  ' since we cannot determine the owner');
				return null;
			}
			$owner = $this->userSession->getUser()->getUID();
		}

		$enabled = $this->settingsService->getUserEnabled($owner);
		if (!$enabled) {
			$this->logger->debug('The user ' . $owner . ' not have the analysis enabled. Skipping');
			return null;
		}

		// Note that the node of a deletion is a NonExistingFile, whatever was
		// deleted, so being a folder has to be asked to its type and not to the
		// class of the node.
		if ($this->isFolder($node)) {
			// The event only carries the folder, and walking it here would make
			// the hook as slow as the folder is big. Just remember that there is
			// something to look for, and let StaleImagesRemovalTask find the
			// images that are gone, which is what it is for.
			$this->logger->debug('Deleted the folder ' . $node->getName() . ', its images will be removed in the next background job');
			$this->settingsService->setNeedRemoveStaleImages(true, $owner);
			return null;
		}

		if ($node->getName() === FileService::NOMEDIA_FILE ||
		    $node->getName() === FileService::NOIMAGE_FILE) {
			// If user deleted file named .nomedia, that means all images in this and all child directories should be added.
			// But, instead of doing that here, better option seem to be to just reset flag that image scan is not done.
			// This will trigger another round of image crawling in AddMissingImagesTask for this user and those images will be added.
			$this->settingsService->setUserFullScanDone(false, $owner);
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

		$this->logger->debug("Deleting image " . $node->getName() . " from face recognition");

		$this->imageDeleted($owner, (int) $node->getId(), $modelId, PostWriteListener::relativePath($owner, $node->getPath()));

		return $owner;
	}

	/**
	 * The file of an image of the account is gone.
	 *
	 * @param string|null $path where the file was, in the files of the account
	 */
	private function imageDeleted(string $owner, int $fileId, int $modelId, ?string $path): void {
		$image = new Image();
		$image->setUser($owner);
		$image->setFile($fileId);
		$image->setModel($modelId);

		$imageId = $this->imageMapper->imageExists($image);
		if ($imageId !== null) {
			// Note that the clusters of these faces are not invalidated: the
			// clustering does not rebuild them, so removing the faces is the
			// whole of it, and any cluster left without faces is deleted below.

			// What the user decided about these faces is kept on the
			// waitlist: a photo that comes back from the trash, or is put
			// back, gets it back.
			try {
				$this->waitlistService->rememberImage($owner, $imageId, null, $path);
			} catch (\Exception $e) {
				$this->logger->error('Cannot keep the decisions of the deleted image ' . $imageId . ': ' . $e->getMessage());
			}

			// Fetch all faces to be deleted before deleting them, and then delete them
			$facesToRemove = $this->faceMapper->findByImage($imageId);
			$this->faceMapper->removeFromImage($imageId);

			$image->setId($imageId);
			$this->imageMapper->delete($image);

			// If any person is now without faces, remove those (empty) persons
			foreach ($facesToRemove as $faceToRemove) {
				if ($faceToRemove->getCluster() !== null) {
					$this->clusterMapper->removeIfEmpty($faceToRemove->getCluster());
				}
			}
		}
	}

	private function isFolder(Node $node): bool {
		return $node instanceof Folder || $node->getType() === FileInfo::TYPE_FOLDER;
	}

	/**
	 * Whether the node is among the files of an account, and not a preview,
	 * a version or in the trash bin.
	 */
	private function isAmongFiles(Node $node): bool {
		return preg_match('#^/[^/]+/files/#', (string) $node->getPath()) === 1;
	}

	/**
	 * Before a folder, or a file that says what is analyzed, is deleted: who
	 * reaches it through a share cannot be told any more afterwards.
	 */
	private function rememberRecipients(Node $node): void {
		try {
			if (!$this->isAmongFiles($node) || !$this->sharedFiles->anybodyHandlesSharedFiles()) {
				return;
			}
			$name = $node->getName();
			if ($this->isFolder($node) || $name === FileService::NOMEDIA_FILE || $name === FileService::NOIMAGE_FILE ||
			    $name === FileService::FACERECOGNITION_SETTINGS_FILE) {
				self::$recipients[$node->getPath()] = $this->sharedFiles->recipientsOf($node);
			}
		} catch (\Throwable $e) {
			$this->logger->debug('Cannot tell who reaches ' . $node->getName() . ' before it is deleted: ' . $e->getMessage());
		}
	}

	/**
	 * What the deletion means for the accounts other than the one it
	 * happened in.
	 *
	 * @param string|null $handled the account already taken care of
	 */
	private function tellOthers(Node $node, ?string $handled): void {
		if (!$this->isAmongFiles($node)) {
			return;
		}

		$path = $node->getPath();
		$recipients = self::$recipients[$path] ?? [];
		unset(self::$recipients[$path]);
		$recipients = array_values(array_diff($recipients, [$handled]));

		$name = $node->getName();
		if ($this->isFolder($node)) {
			$this->sharedFiles->lookForGonePhotos($recipients);
			return;
		}
		if ($name === FileService::NOMEDIA_FILE || $name === FileService::NOIMAGE_FILE ||
		    $name === FileService::FACERECOGNITION_SETTINGS_FILE) {
			$this->sharedFiles->lookForGonePhotos($recipients);
			$this->sharedFiles->lookForNewPhotos($recipients);
			return;
		}

		$modelId = $this->settingsService->getCurrentFaceModel();
		if ($modelId === SettingsService::FALLBACK_CURRENT_MODEL ||
		    !$this->settingsService->isAllowedMimetype((string) $node->getMimeType())) {
			return;
		}

		// The photo is gone for everybody who had it.
		$fileId = (int) $node->getId();
		foreach ($this->imageMapper->findUsersOfFile($fileId, $modelId) as $userId => $imageId) {
			if ($userId !== $handled) {
				$this->imageDeleted($userId, $fileId, $modelId, null);
			}
		}
	}

}
