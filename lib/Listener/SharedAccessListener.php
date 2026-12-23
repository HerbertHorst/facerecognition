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

namespace OCA\FaceRecognition\Listener;

use OCP\EventDispatcher\Event;
use OCP\EventDispatcher\IEventListener;

use OCP\Files\Events\Node\BeforeNodeRenamedEvent;
use OCP\Files\Events\Node\NodeRenamedEvent;

use OCP\Share\Events\ShareAcceptedEvent;
use OCP\Share\Events\ShareCreatedEvent;
use OCP\Share\Events\ShareDeletedEvent;
use OCP\Share\Events\ShareDeletedFromSelfEvent;

use OCA\FaceRecognition\Service\SharedFilesService;

use Psr\Log\LoggerInterface;

/**
 * What an account reaches through a share changes without any of its files
 * being written: a share is made or taken back, or a folder is moved into a
 * shared one or out of it. The accounts that analyze the photos shared with
 * them are told to look again, on the next run of the background job.
 */
class SharedAccessListener implements IEventListener {

	/** @var SharedFilesService */
	private $sharedFiles;

	/** @var LoggerInterface */
	private $logger;

	/**
	 * Who reached what is being moved, before it moved: the path it had, and
	 * the accounts.
	 *
	 * @var array<string, string[]>
	 */
	private static $before = [];

	public function __construct(SharedFilesService $sharedFiles,
	                            LoggerInterface    $logger)
	{
		$this->sharedFiles = $sharedFiles;
		$this->logger      = $logger;
	}

	public function handle(Event $event): void {
		try {
			if ($event instanceof ShareCreatedEvent || $event instanceof ShareAcceptedEvent) {
				$this->sharedFiles->lookForNewPhotos($this->sharedFiles->recipientsOfShare($event->getShare()));
			} else if ($event instanceof ShareDeletedEvent || $event instanceof ShareDeletedFromSelfEvent) {
				$this->sharedFiles->lookForGonePhotos($this->sharedFiles->recipientsOfShare($event->getShare()));
			} else if ($event instanceof BeforeNodeRenamedEvent) {
				if ($this->sharedFiles->anybodyHandlesSharedFiles()) {
					self::$before[$event->getSource()->getPath()] = $this->sharedFiles->recipientsOf($event->getSource());
				}
			} else if ($event instanceof NodeRenamedEvent) {
				$this->moved($event);
			}
		} catch (\Throwable $e) {
			// Never in the way of the share or of the move itself.
			$this->logger->warning('Face Recognition could not tell the accounts a share reaches: ' . $e->getMessage());
		}
	}

	private function moved(NodeRenamedEvent $event): void {
		if (!$this->sharedFiles->anybodyHandlesSharedFiles()) {
			return;
		}

		$path = $event->getSource()->getPath();
		$before = self::$before[$path] ?? [];
		unset(self::$before[$path]);
		$after = $this->sharedFiles->recipientsOf($event->getTarget());

		// Whoever reached it before and after has the same files as before:
		// a file keeps its id when it is moved.
		$this->sharedFiles->lookForNewPhotos(array_values(array_diff($after, $before)));
		$this->sharedFiles->lookForGonePhotos(array_values(array_diff($before, $after)));
	}

}
