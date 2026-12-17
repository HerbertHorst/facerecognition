<?php
/**
 * @copyright Copyright (c) 2026, HerbertHorst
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
 */
namespace OCA\FaceRecognition\BackgroundJob\Tasks;

use OCP\AppFramework\Utility\ITimeFactory;

use OCA\FaceRecognition\BackgroundJob\FaceRecognitionBackgroundTask;
use OCA\FaceRecognition\BackgroundJob\FaceRecognitionContext;

use OCA\FaceRecognition\Db\WaitlistMapper;

use OCA\FaceRecognition\Service\FileService;
use OCA\FaceRecognition\Service\ModelTransferService;
use OCA\FaceRecognition\Service\SettingsService;
use OCA\FaceRecognition\Service\WaitlistService;

/**
 * Applies the import waitlist: what was just imported, and what waited for
 * its photo to be analyzed. Once a day it also looks at everything else that
 * waits, so that a photo that is back, renamed or moved is found, and drops
 * what the app kept of photos that are deleted for good.
 *
 * It runs after the analysis and before the clustering, and never in the
 * parallel workers: the faces that get a name are in their clusters when the
 * clustering grows them.
 */
class WaitlistTask extends FaceRecognitionBackgroundTask {

	/** Entries per query */
	private const BATCH = 100;

	/** How often everything that waits is looked at again */
	private const RECHECK_EVERY = 24 * 3600;

	/** @var WaitlistMapper */
	private $waitlistMapper;

	/** @var WaitlistService */
	private $waitlistService;

	/** @var FileService */
	private $fileService;

	/** @var SettingsService */
	private $settingsService;

	/** @var ITimeFactory */
	private $timeFactory;

	/** @var ModelTransferService */
	private $modelTransfer;

	public function __construct(WaitlistMapper       $waitlistMapper,
	                            WaitlistService      $waitlistService,
	                            FileService          $fileService,
	                            SettingsService      $settingsService,
	                            ITimeFactory         $timeFactory,
	                            ModelTransferService $modelTransfer)
	{
		parent::__construct();

		$this->waitlistMapper  = $waitlistMapper;
		$this->waitlistService = $waitlistService;
		$this->fileService     = $fileService;
		$this->settingsService = $settingsService;
		$this->timeFactory     = $timeFactory;
		$this->modelTransfer   = $modelTransfer;
	}

	/**
	 * @inheritdoc
	 */
	public function description() {
		return "Apply the imported decisions that can be applied now";
	}

	/**
	 * @inheritdoc
	 */
	public function execute(FaceRecognitionContext $context) {
		$this->setContext($context);

		$outcomes = [];
		foreach ($this->context->getEligibleUsers() as $userId) {
			if (!$this->settingsService->getUserEnabled($userId)) {
				continue;
			}
			$this->fileService->setupFS($userId);

			// After a switch of the model, its decisions are carried over:
			// they wait for their photos like an import.
			try {
				$importId = $this->modelTransfer->startIfDue($userId);
				if (!is_null($importId)) {
					$this->logInfo(sprintf('The decisions of %s in the previous model wait for the photos to be analyzed by the current one', $userId));
				}
			} catch (\Throwable $e) {
				$this->logInfo(sprintf('Cannot carry the decisions of %s over from the previous model, trying again on the next run: %s', $userId, $e->getMessage()));
			}

			// What was just imported.
			$seen = [];
			while (true) {
				$entries = array_filter($this->waitlistMapper->findByState($userId, WaitlistMapper::STATE_NEW, self::BATCH),
					function (array $entry) use ($seen): bool {
						return !isset($seen[$entry['id']]);
					});
				if (empty($entries)) {
					break;
				}
				foreach ($entries as $entry) {
					$seen[$entry['id']] = true;
					$outcomes[] = $this->evaluate($entry);
					yield;
				}
			}

			// What waited for its photo, which is analyzed now.
			$modelId = $this->settingsService->getCurrentFaceModel();
			$refinement = $this->settingsService->getRefinementEnabled();
			$after = 0;
			while (true) {
				$entries = $this->waitlistMapper->findWaitingWithAnalyzedImage($userId, $modelId, $refinement, $after, self::BATCH);
				if (empty($entries)) {
					break;
				}
				foreach ($entries as $entry) {
					$after = $entry['id'];
					$outcomes[] = $this->evaluate($entry);
					yield;
				}
			}

			// Everything else, once a day.
			$now = $this->timeFactory->getTime();
			if ($now - $this->settingsService->getWaitlistChecked($userId) >= self::RECHECK_EVERY) {
				$generator = $this->recheck($userId);
				foreach ($generator as $outcome) {
					if (!is_null($outcome)) {
						$outcomes[] = $outcome;
					}
					yield;
				}
				$this->settingsService->setWaitlistChecked($userId, $now);
			}

			$this->waitlistService->finishImports($userId);
		}

		$this->context->propertyBag['WaitlistTask_outcomes'] = array_count_values($outcomes);
		if (!empty($outcomes)) {
			$this->logInfo(sprintf('Looked at %d decisions of the waitlist: %s', count($outcomes), json_encode(array_count_values($outcomes))));
		}
		return true;
	}

	/**
	 * Looks at an entry. What goes wrong with one entry does not stop the
	 * others: a new entry that cannot be looked at waits, and is looked at
	 * again with the rest once a day.
	 */
	private function evaluate(array $entry): string {
		try {
			return $this->waitlistService->evaluate($entry);
		} catch (\Throwable $e) {
			$this->logInfo('Cannot look at the waitlist entry ' . $entry['id'] . ': ' . $e->getMessage());
			if ($entry['state'] === WaitlistMapper::STATE_NEW) {
				$this->waitlistMapper->update((int) $entry['id'], ['state' => WaitlistMapper::STATE_WAITING, 'updated_at' => $this->timeFactory->getTime()]);
			}
			return 'error';
		}
	}

	/**
	 * Looks at everything that waits, or waits for the user, again.
	 */
	private function recheck(string $userId): \Generator {
		// What the app kept of photos that are gone for good, the trash
		// included, can never come back.
		$after = 0;
		while (true) {
			$entries = $this->waitlistMapper->findAfter($userId, [WaitlistMapper::STATE_WAITING], $after, 500);
			if (empty($entries)) {
				break;
			}
			$after = end($entries)['id'];
			$own = array_filter($entries, function (array $entry): bool {
				return is_null($entry['import_id']) && !is_null($entry['file_id']);
			});
			$existing = array_flip($this->waitlistMapper->existingFiles(array_column($own, 'file_id')));
			$gone = [];
			foreach ($own as $entry) {
				if (!isset($existing[$entry['file_id']])) {
					$gone[] = $entry['id'];
				}
			}
			$this->waitlistMapper->deleteAll($userId, $gone);
			yield null;
		}

		$after = 0;
		// Not found included: the photo may have been analyzed again since,
		// with other settings.
		$states = [WaitlistMapper::STATE_WAITING, WaitlistMapper::STATE_REVIEW,
			WaitlistMapper::STATE_CONFLICT, WaitlistMapper::STATE_NOT_FOUND];
		while (true) {
			$entries = $this->waitlistMapper->findAfter($userId, $states, $after, self::BATCH);
			if (empty($entries)) {
				break;
			}
			foreach ($entries as $entry) {
				$after = $entry['id'];
				yield $this->evaluate($entry);
			}
		}
	}
}
