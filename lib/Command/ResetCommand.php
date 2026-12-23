<?php
/**
 * @copyright Copyright (c) 2020, Matias De lellis <mati86dl@gmail.com>
 * @copyright Copyright (c) 2019, Branko Kokanovic <branko@kokanovic.org>
 *
 * @author Branko Kokanovic <branko@kokanovic.org>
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
namespace OCA\FaceRecognition\Command;

use OCP\IUserManager;

use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Helper\QuestionHelper;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Question\ConfirmationQuestion;

use OCA\FaceRecognition\Helper\CommandLock;

use OCA\FaceRecognition\Service\BackupService;
use OCA\FaceRecognition\Service\FaceManagementService;
use OCA\FaceRecognition\Service\ModelTransferService;
use OCA\FaceRecognition\Service\RegroupService;
use OCA\FaceRecognition\Service\SettingsService;

class ResetCommand extends Command {

	/** @var FaceManagementService */
	protected $faceManagementService;

	/** @var IUserManager */
	protected $userManager;

	/** @var InputInterface */
	protected $input;

	/** @var OutputInterface */
	protected $output;

	/** @var  QuestionHelper */
	protected $questionHelper;

	/** @var BackupService */
	protected $backupService;

	/** @var SettingsService */
	protected $settingsService;

	/** @var ModelTransferService */
	protected $modelTransfer;

	/**
	 * @param FaceManagementService $faceManagementService
	 * @param IUserManager $userManager
	 * @param QuestionHelper $questionHelper
	 */
	public function __construct(FaceManagementService $faceManagementService,
	                            IUserManager          $userManager,
	                            QuestionHelper        $questionHelper,
	                            BackupService         $backupService,
	                            SettingsService       $settingsService,
	                            ModelTransferService  $modelTransfer) {
		parent::__construct();

		$this->modelTransfer         = $modelTransfer;

		$this->backupService         = $backupService;
		$this->settingsService       = $settingsService;

		$this->faceManagementService = $faceManagementService;
		$this->userManager           = $userManager;
		$this->questionHelper        = $questionHelper;
	}

	/**
	 * @return void
	 */
	protected function configure() {
		$this
			->setName('face:reset')
			->setDescription(
				'Resets and deletes everything. Good for starting over. ' .
				'BEWARE: Next runs of face:background_job will re-analyze all images.')
			->addOption(
				'user_id',
				'u',
				InputOption::VALUE_REQUIRED,
				'Resets data for a given user only. If not given, resets everything for all users.',
				null
			)
			->addOption(
				'all',
				null,
				InputOption::VALUE_NONE,
				'Reset everything.',
				null
			)
			->addOption(
				'model',
				null,
				InputOption::VALUE_NONE,
				'Reset current model, or the one given with --model_id.',
				null
			)
			->addOption(
				'model_id',
				null,
				InputOption::VALUE_REQUIRED,
				'With --model: the model to delete the data of, if not the current one. ' .
				'Deleting the previous model carries its names over to the current one first, for every account that is still due.',
				null
			)
			->addOption(
				'image-errors',
				null,
				InputOption::VALUE_NONE,
				'Reset errors in images to re-analyze again',
				null
			)
			->addOption(
				'clustering',
				null,
				InputOption::VALUE_NONE,
				'Group the faces again. What stays is set with --keep.',
				null
			)
			->addOption(
				'keep',
				null,
				InputOption::VALUE_REQUIRED,
				'With --clustering: what stays. ' .
				'"named" keeps every name and groups only the faces nobody named or hid again, on the next run of face:background_job. ' .
				'"manual" keeps only what was set face by face, and groups everything else of the current model again. ' .
				'"none" deletes every name, assignment and marked face in every model; the faces the analysis found stay and are grouped again.',
				RegroupService::KEEP_NAMED
			)
			->addOption(
				'backup',
				null,
				InputOption::VALUE_NONE,
				'Before --all, --model or --clustering, write a backup of the decisions of each account into its files ' .
				'(folder "' . BackupService::FOLDER . '"), unless the last backup holds them already.',
				null
			)
			->addOption(
				'refined',
				null,
				InputOption::VALUE_NONE,
				'Reset the refinement, so all the images are analyzed again at maximum quality (e.g. after increasing the size of the images).',
				null
			);
	}

	/**
	 * @param InputInterface $input
	 * @param OutputInterface $output
	 * @return int
	 */
	protected function execute(InputInterface $input, OutputInterface $output): int {
		// Used to questions.
		//
		$this->input = $input;
		$this->output = $output;

		// Extract user, if any
		//
		$userId = $input->getOption('user_id');
		$user = null;

		if (!is_null($userId)) {
			$user = $this->userManager->get($userId);
			if ($user === null) {
				$output->writeln("User with id <$userId> in unknown.");
				return 1;
			}
		}

		$keep = $input->getOption('keep');
		if (!RegroupService::isScope($keep)) {
			$output->writeln('--keep must be one of: ' . implode(', ', RegroupService::SCOPES));
			return 1;
		}
		if ($input->hasParameterOption('--keep') && !$input->getOption('clustering')) {
			$output->writeln('--keep only goes with --clustering');
			return 1;
		}

		$modelId = $input->getOption('model_id');
		if (!is_null($modelId)) {
			if (!$input->getOption('model')) {
				$output->writeln('--model_id only goes with --model');
				return 1;
			}
			if (!ctype_digit((string) $modelId)) {
				$output->writeln('--model_id takes the number of a model');
				return 1;
			}
			$modelId = (int) $modelId;
			if ($modelId === $this->settingsService->getCurrentFaceModel()) {
				// The current model, as without --model_id.
				$modelId = null;
			}
		}

		$backup = (bool) $input->getOption('backup');
		if ($backup && !($input->getOption('all') || $input->getOption('model') || $input->getOption('clustering'))) {
			$output->writeln('--backup only goes with --all, --model or --clustering');
			return 1;
		}

		// Get lock to avoid potential errors.
		//
		$lock = CommandLock::Lock('face:reset');
		if (!$lock) {
			$output->writeln("Another command ('". CommandLock::IsLockedBy().  "') is already running that prevents it from continuing.");
			return 1;
		}

		// Main thing
		//
		$ret = 0;
		if ($input->getOption('all')) {
			if ($this->confirmate($this->describeLoss($user, 'all')) && $this->backupFirst($backup, $user)) {
				$this->resetAll($user);
				$output->writeln('Reset successfully done');
			} else {
				$output->writeln('Aborted');
				$ret = 1;
			}
		}
		else if ($input->getOption('model') && !is_null($modelId)) {
			if ($this->confirmate($this->describeOtherModel($user, $modelId))) {
				$carried = $this->modelTransfer->deleteModel($modelId, is_null($user) ? null : $user->getUID());
				if ($carried > 0) {
					$output->writeln(sprintf('The names of %d account(s) were carried over to the current model first.', $carried));
				}
				$output->writeln('Reset model successfully done');
			} else {
				$output->writeln('Aborted');
				$ret = 1;
			}
		}
		else if ($input->getOption('model')) {
			if ($this->confirmate($this->describeLoss($user, 'model')) && $this->backupFirst($backup, $user)) {
				$this->resetModel($user);
				$output->writeln('Reset model successfully done');
			} else {
				$output->writeln('Aborted');
				$ret = 1;
			}
		}
		else if ($input->getOption('image-errors')) {
			if ($this->confirmate()) {
				$this->resetImageErrors($user);
				$output->writeln('Reset image errors done');
			} else {
				$output->writeln('Aborted');
				$ret = 1;
			}
		}
		else if ($input->getOption('clustering')) {
			if ($this->confirmate($this->describeLoss($user, 'clustering', $keep), $keep === RegroupService::KEEP_NAMED) && $this->backupFirst($backup, $user)) {
				$this->faceManagementService->resetClusters($user, $keep);
				$output->writeln($keep === RegroupService::KEEP_NAMED
					? 'Done. The next run of face:background_job groups the faces again.'
					: 'Reset clustering done. The next run of face:background_job groups the faces again.');
			} else {
				$output->writeln('Aborted');
				$ret = 1;
			}
		}
		else if ($input->getOption('refined')) {
			if ($this->confirmate()) {
				$this->resetRefined($user);
				$output->writeln('Reset refinement done. Next runs of face:background_job will refine all the images again.');
			} else {
				$output->writeln('Aborted');
				$ret = 1;
			}
		}
		else {
			$output->writeln('You must specify what you want to reset');
			$ret = 1;
		}

		// Release obtained lock
		//
		CommandLock::Unlock($lock);

		return $ret;
	}

	/**
	 * Writes the backup of each account the reset touches, when asked to.
	 * A backup that fails stops the reset.
	 */
	private function backupFirst(bool $backup, ?\OCP\IUser $user): bool {
		if (!$backup) {
			return true;
		}
		$userIds = [];
		if (!is_null($user)) {
			$userIds[] = $user->getUID();
		} else {
			$this->userManager->callForSeenUsers(function (\OCP\IUser $seen) use (&$userIds) {
				if ($this->settingsService->getUserEnabled($seen->getUID())) {
					$userIds[] = $seen->getUID();
				}
			});
		}
		foreach ($userIds as $userId) {
			try {
				$result = $this->backupService->backupIfChanged($userId, BackupService::KIND_SAFETY);
			} catch (\Exception $e) {
				$this->output->writeln(sprintf('Cannot write the backup of %s: %s. Nothing was reset.', $userId, $e->getMessage()));
				return false;
			}
			$this->output->writeln($result['written']
				? sprintf('Backup of %s: %d decision(s) written to "%s".', $userId, $result['entries'], $result['path'])
				: sprintf('Backup of %s is up to date: "%s".', $userId, $result['path']));
		}
		return true;
	}

	private function confirmate(?string $what = null, bool $reversible = false) {
		if (!is_null($what)) {
			$this->output->writeln($what);
		}
		$question = new ConfirmationQuestion(($reversible ? '' : 'Warning: This command is not reversible. ') . 'Do you want to continue? [y/N]', false);
		return $this->questionHelper->ask($this->input, $this->output, $question);
	}

	/**
	 * What the reset deletes, in numbers, for the question before it.
	 *
	 * @param string $what 'clustering', 'model' or 'all'
	 */
	private function describeLoss(?\OCP\IUser $user, string $what, string $keep = RegroupService::KEEP_NAMED): string {
		$cost = $this->faceManagementService->describeReset($user, $what, $keep);
		$where = is_null($user) ? sprintf('in %d account(s)', $cost['accounts']) : 'of ' . $user->getUID();

		if ($what === 'clustering' && $keep === RegroupService::KEEP_NAMED) {
			return sprintf('All %d person(s) %s keep their names. Only the faces nobody named or hid are grouped again.',
				$cost['persons'], $where);
		}
		if ($what === 'clustering' && $keep === RegroupService::KEEP_MANUAL) {
			return sprintf('%d of %d person(s) %s lose their names. What was set face by face stays (%d face(s)).',
				$cost['personsLost'], $cost['persons'], $where, $cost['manualFaces']);
		}
		if ($what === 'clustering') {
			return sprintf('All %d person(s) %s lose their names, and every assignment and marked face is deleted, %d of them set by hand.',
				$cost['persons'], $where, $cost['manualFaces']);
		}
		if ($what === 'model') {
			return sprintf('All the analysis data of the current model %s is deleted. %d of %d person(s) lose their names.',
				$where, $cost['personsLost'], $cost['persons']);
		}
		return sprintf('All the analysis data %s is deleted, with all %d person(s) and %d face(s) set by hand.',
			$where, $cost['persons'], $cost['manualFaces']);
	}

	/**
	 * What deleting a model that is not the current one costs: nothing the
	 * user sees, when it is the previous model, as its names are carried over.
	 */
	private function describeOtherModel(?\OCP\IUser $user, int $modelId): string {
		$where = is_null($user) ? 'of every account' : 'of ' . $user->getUID();
		if ($modelId === $this->settingsService->getPreviousFaceModel()) {
			return sprintf('All the analysis data of the previous model %d %s is deleted. Its names are carried over to the current model first, where that was not done yet: they wait there for the photos to be analyzed.',
				$modelId, $where);
		}
		return sprintf('All the analysis data of model %d %s is deleted, with the names given in that model. The current model keeps its own.',
			$modelId, $where);
	}

	/**
	 * @param \OCP\IUser|null $user
	 */
	private function resetRefined(?\OCP\IUser $user): void {
		$this->faceManagementService->resetRefined($user);
	}

	/**
	 * @param \OCP\IUser|null $user
	 */
	private function resetImageErrors(?\OCP\IUser $user): void {
		$this->faceManagementService->resetImageErrors($user);
	}

	/**
	 * @param \OCP\IUser|null $user
	 */
	private function resetAll(?\OCP\IUser $user): void {
		$this->faceManagementService->resetAll($user);
	}

	/**
	 * @param \OCP\IUser|null $user
	 */
	private function resetModel(?\OCP\IUser $user): void {
		$this->faceManagementService->resetModel($user);
	}

}
