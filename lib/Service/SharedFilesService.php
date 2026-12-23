<?php
declare(strict_types=1);

/**
 * @copyright Copyright (c) 2026 HerbertHorst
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

namespace OCA\FaceRecognition\Service;

use OCP\Files\IRootFolder;
use OCP\Files\Node;
use OCP\IGroupManager;
use OCP\Share\IManager as IShareManager;
use OCP\Share\IShare;

use Psr\Log\LoggerInterface;

/**
 * Who else analyzes a photo: the accounts it is shared with, when they asked
 * for faces of their own on the photos shared with them, or when the
 * administrator asked for that for everybody.
 *
 * What happens to a photo happens in the account of whoever does it, and the
 * events of the files only say so for that account. The other accounts that
 * analyze the same photo have to be told, which is what this finds them for.
 */
class SharedFilesService {

	/** @var IShareManager */
	private $shareManager;

	/** @var IRootFolder */
	private $rootFolder;

	/** @var IGroupManager */
	private $groupManager;

	/** @var SettingsService */
	private $settingsService;

	/** @var LoggerInterface */
	private $logger;

	public function __construct(IShareManager   $shareManager,
	                            IRootFolder     $rootFolder,
	                            IGroupManager   $groupManager,
	                            SettingsService $settingsService,
	                            LoggerInterface $logger)
	{
		$this->shareManager    = $shareManager;
		$this->rootFolder      = $rootFolder;
		$this->groupManager    = $groupManager;
		$this->settingsService = $settingsService;
		$this->logger          = $logger;
	}

	/**
	 * Whether any account analyzes the photos shared with it at all. Nothing
	 * else here has to be asked when none does, which is how the app is
	 * installed.
	 */
	public function anybodyHandlesSharedFiles(): bool {
		return $this->settingsService->getHandleSharedFiles() ||
		       !empty($this->settingsService->getUsersHandlingSharedFiles());
	}

	/**
	 * Of the given accounts, the ones that analyze the photos shared with
	 * them.
	 *
	 * @param string[] $userIds
	 * @return string[]
	 */
	public function handling(array $userIds): array {
		$userIds = array_values(array_unique($userIds));
		if (!$this->settingsService->getHandleSharedFiles()) {
			$userIds = array_values(array_intersect($userIds, $this->settingsService->getUsersHandlingSharedFiles()));
		}
		return array_values(array_filter($userIds, function (string $userId): bool {
			return $this->settingsService->getUserEnabled($userId);
		}));
	}

	/**
	 * The accounts a file or folder is shared with, directly or through a
	 * folder above it, that analyze the photos shared with them.
	 *
	 * @param string|null $except An account that is not asked about
	 * @return string[]
	 */
	public function recipientsOf(Node $node, ?string $except = null): array {
		if (!$this->anybodyHandlesSharedFiles()) {
			return [];
		}

		try {
			$access = $this->shareManager->getAccessList($node, true, false);
			$owner = $node->getOwner();
		} catch (\Throwable $e) {
			$this->logger->debug('Cannot tell who a file is shared with: ' . $e->getMessage());
			return [];
		}

		$users = array_map('strval', $access['users'] ?? []);
		// The owner has it as a file of their own, and not through a share.
		$skip = [$except, is_null($owner) ? null : $owner->getUID()];
		$users = array_values(array_filter($users, function (string $userId) use ($skip): bool {
			return !in_array($userId, $skip, true);
		}));

		return $this->handling($users);
	}

	/**
	 * The accounts a share gives the files to, that analyze the photos
	 * shared with them. Only the shares between accounts of this server: to
	 * one of them, or to a group.
	 *
	 * @return string[]
	 */
	public function recipientsOfShare(IShare $share): array {
		if (!$this->anybodyHandlesSharedFiles()) {
			return [];
		}

		$users = [];
		$with = (string) $share->getSharedWith();
		if ($share->getShareType() === IShare::TYPE_USER) {
			$users[] = $with;
		} else if ($share->getShareType() === IShare::TYPE_GROUP) {
			$group = $this->groupManager->get($with);
			if (!is_null($group)) {
				foreach ($group->getUsers() as $user) {
					$users[] = $user->getUID();
				}
			}
		}

		return $this->handling($users);
	}

	/**
	 * The file or folder as the account reaches it, or null when it does
	 * not.
	 */
	public function nodeFor(string $userId, int $fileId): ?Node {
		try {
			$nodes = $this->rootFolder->getUserFolder($userId)->getById($fileId);
		} catch (\Throwable $e) {
			return null;
		}
		return empty($nodes) ? null : $nodes[0];
	}

	/**
	 * The accounts are told to look for the photos that are new to them, on
	 * the next run of the background job.
	 *
	 * @param string[] $userIds
	 */
	public function lookForNewPhotos(array $userIds): void {
		foreach ($userIds as $userId) {
			$this->settingsService->setUserFullScanDone(false, $userId);
		}
	}

	/**
	 * The accounts are told to look for the photos they do not reach any
	 * more, on the next run of the background job.
	 *
	 * @param string[] $userIds
	 */
	public function lookForGonePhotos(array $userIds): void {
		foreach ($userIds as $userId) {
			$this->settingsService->setNeedRemoveStaleImages(true, $userId);
		}
	}

}
