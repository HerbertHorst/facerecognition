<?php
/**
 * @copyright Copyright (c) 2026, Matias De lellis <mati86dl@gmail.com>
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
namespace OCA\FaceRecognition\BackgroundJob\Tasks;

use OCP\ITempManager;

use OCA\FaceRecognition\BackgroundJob\FaceRecognitionBackgroundTask;
use OCA\FaceRecognition\BackgroundJob\FaceRecognitionContext;

use OCA\FaceRecognition\Helper\ManualFaceDetector;
use OCA\FaceRecognition\Helper\UnusableRegionException;

use OCA\FaceRecognition\Model\IModel;
use OCA\FaceRecognition\Model\ModelManager;

use OCA\FaceRecognition\Service\FileService;
use OCA\FaceRecognition\Service\SettingsService;

/**
 * What the searches of what the user marked by hand have in common: the one of
 * a face drawn on a photo (ManualFaceDescriptorTask) and the one of a region
 * to be searched for faces again (ManualRegionTask). Each says what waits for
 * it, how one of them is searched, and how the outcome is recorded.
 *
 * They only run when the administrator switched the search on. Without it a
 * marking is an annotation on its photo, and waits.
 *
 * Nothing that goes wrong here leaves the task: the background job treats any
 * exception of a task as fatal, and would stop the analysis and the clustering
 * of every user with it. A search that fails is recorded as such, and is not
 * tried again on every run. The photo or the region itself is told apart from
 * what goes wrong inside the server, like a model or a storage that does not
 * answer: when several searches in a row fail that way the cause is not what
 * was marked, and the rest is left waiting for the next run.
 */
abstract class ManualSearchTask extends FaceRecognitionBackgroundTask {

	/**
	 * Searches that may fail in a row, for a reason that is inside the
	 * server, before the rest is left for the next run.
	 */
	private const MAX_FAILURES_IN_A_ROW = 3;

	/** @var SettingsService */
	protected $settingsService;

	/** @var ManualFaceDetector */
	protected $detector;

	/** @var ModelManager */
	private $modelManager;

	public function __construct(FileService     $fileService,
	                            SettingsService $settingsService,
	                            ModelManager    $modelManager,
	                            ITempManager    $tempManager)
	{
		parent::__construct();

		$this->settingsService = $settingsService;
		$this->modelManager    = $modelManager;
		$this->detector        = new ManualFaceDetector($fileService, $tempManager);
	}

	/**
	 * What is searched, in one word, for the log: 'marking' or 'region'.
	 */
	abstract protected function subject(): string;

	/**
	 * What waits to be searched for the user, oldest first.
	 *
	 * @return array<int, array<string, mixed>> rows with at least id, file, x, y, width, height
	 */
	abstract protected function findPending(string $userId, int $modelId): array;

	/**
	 * Searches one of them, and records what was found.
	 *
	 * @param array<string, mixed> $row
	 *
	 * @throws UnusableRegionException if the photo cannot be read, or the region is not on it
	 * @throws \Throwable if the search could not run for any other reason
	 */
	abstract protected function search(IModel $model, string $userId, array $row): void;

	/**
	 * Records that the photo or the region cannot be searched, for a reason
	 * that is written for the user. Searching again would change nothing.
	 *
	 * @param array<string, mixed> $row
	 */
	abstract protected function recordUnusable(array $row, string $reason): void;

	/**
	 * Records that the search could not run, for a reason that is inside the
	 * server and says nothing about what was marked.
	 *
	 * @param array<string, mixed> $row
	 */
	abstract protected function recordFailure(array $row): void;

	/**
	 * What has to be put in order whether the search is switched on or not.
	 */
	protected function tidyUp(): void {
	}

	/**
	 * @inheritdoc
	 */
	public function execute(FaceRecognitionContext $context) {
		$this->setContext($context);

		// A failure outside of a single search, like opening the model or
		// reading what is pending, costs this task and nothing else of the run.
		try {
			yield from $this->searchPending();
		} catch (\Throwable $e) {
			$this->warn('The ' . $this->subject() . 's could not be searched, they are left for the next run: ' . $e->getMessage());
			$this->logDebug((string) $e);
		}

		return true;
	}

	private function searchPending(): \Generator {
		$this->tidyUp();

		if (!$this->settingsService->getManualSearchEnabled()) {
			$this->log('The search is switched off, the ' . $this->subject() . 's are left as they are');
			return;
		}

		$model = $this->modelManager->getCurrentModel();
		if (is_null($model)) {
			$this->log('No current model configured, skipping the ' . $this->subject() . 's');
			return;
		}

		$modelId = $this->settingsService->getCurrentFaceModel();

		$opened = false;
		$failuresInARow = 0;
		foreach ($this->context->getEligibleUsers() as $userId) {
			$pending = $this->findPending($userId, $modelId);
			if (count($pending) === 0) {
				continue;
			}

			// Only open the (expensive) model when there is actually work to do.
			if (!$opened) {
				$model->open();
				$opened = true;
			}

			$this->log('Searching ' . count($pending) . ' ' . $this->subject() . '(s) of user ' . $userId);
			foreach ($pending as $row) {
				$failuresInARow = $this->searchOne($model, $userId, $row) ? 0 : $failuresInARow + 1;
				yield;

				if ($failuresInARow >= self::MAX_FAILURES_IN_A_ROW) {
					$this->warn('The search failed for ' . $failuresInARow . ' ' . $this->subject() . 's in a row, so the cause is not the ' . $this->subject() . 's: the rest is left for the next run');
					return;
				}
			}
		}
	}

	/**
	 * Searches one of them. Never throws.
	 *
	 * @param array<string, mixed> $row
	 *
	 * @return bool false if the search could not run, for a reason that is inside the server
	 */
	private function searchOne(IModel $model, string $userId, array $row): bool {
		$which = ucfirst($this->subject()) . ' ' . $row['id'] . ' on file ' . $row['file'] . ' of user ' . $userId;

		try {
			$this->search($model, $userId, $row);
			return true;
		} catch (UnusableRegionException $e) {
			$this->warn($which . ': cannot be searched (' . $e->getMessage() . ')');
			$this->logDebug((string) $e);
			$this->record($which, function () use ($row, $e): void {
				$this->recordUnusable($row, $e->getMessage());
			});
			return true;
		} catch (\Throwable $e) {
			// Its message may name hosts, paths or tables: it goes to the log,
			// and not to the user.
			$this->warn($which . ': the search could not run (' . $e->getMessage() . ')');
			$this->logDebug((string) $e);
			$this->record($which, function () use ($row): void {
				$this->recordFailure($row);
			});
			return false;
		} finally {
			// The crop, and the copy of a file that is not on local storage.
			try {
				$this->detector->clean();
			} catch (\Throwable $e) {
				$this->warn($which . ': could not remove the temporary files (' . $e->getMessage() . ')');
			}
		}
	}

	/**
	 * Records how a search ended. If even that fails, what was searched is
	 * left pending for the next run, and the others are still searched.
	 */
	private function record(string $which, callable $outcome): void {
		try {
			$outcome();
		} catch (\Throwable $e) {
			$this->warn($which . ': could not record how its search ended either (' . $e->getMessage() . '), it is left for the next run');
			$this->logDebug((string) $e);
		}
	}

	protected function log(string $message): void {
		$this->logInfo(ManualFaceDetector::LOG_PREFIX . $message);
	}

	/**
	 * What went wrong, as a warning: in the Nextcloud log at its default level
	 * when the job runs from cron, where the info lines are not.
	 */
	protected function warn(string $message): void {
		$this->logWarning(ManualFaceDetector::LOG_PREFIX . $message);
	}
}
