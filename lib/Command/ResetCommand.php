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

use OCA\FaceRecognition\Service\FaceManagementService;
use OCA\FaceRecognition\Service\RegroupService;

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

	/**
	 * @param FaceManagementService $faceManagementService
	 * @param IUserManager $userManager
	 * @param QuestionHelper $questionHelper
	 */
	public function __construct(FaceManagementService $faceManagementService,
	                            IUserManager          $userManager,
	                            QuestionHelper        $questionHelper) {
		parent::__construct();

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
				'Reset current model.',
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
			if ($this->confirmate($this->describeLoss($user, 'all'))) {
				$this->resetAll($user);
				$output->writeln('Reset successfully done');
			} else {
				$output->writeln('Aborted');
				$ret = 1;
			}
		}
		else if ($input->getOption('model')) {
			if ($this->confirmate($this->describeLoss($user, 'model'))) {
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
			if ($this->confirmate($this->describeLoss($user, 'clustering', $keep), $keep === RegroupService::KEEP_NAMED)) {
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
