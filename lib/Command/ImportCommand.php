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
namespace OCA\FaceRecognition\Command;

use OCP\IUserManager;

use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputArgument;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;

use OCA\FaceRecognition\Db\WaitlistMapper;
use OCA\FaceRecognition\Service\FileService;
use OCA\FaceRecognition\Service\ImportService;
use OCA\FaceRecognition\Service\SettingsService;
use OCA\FaceRecognition\Service\WaitlistService;

/**
 * Imports a backup into an account, by the same rules as the import in the
 * settings: what the account decided since wins, and what cannot be applied
 * yet waits on the waitlist. Importing the same backup twice changes nothing.
 */
class ImportCommand extends Command {

	/** @var ImportService */
	private $importService;

	/** @var WaitlistService */
	private $waitlistService;

	/** @var WaitlistMapper */
	private $waitlistMapper;

	/** @var FileService */
	private $fileService;

	/** @var SettingsService */
	private $settingsService;

	/** @var IUserManager */
	private $userManager;

	public function __construct(ImportService   $importService,
	                            WaitlistService $waitlistService,
	                            WaitlistMapper  $waitlistMapper,
	                            FileService     $fileService,
	                            SettingsService $settingsService,
	                            IUserManager    $userManager) {
		parent::__construct();
		$this->importService   = $importService;
		$this->waitlistService = $waitlistService;
		$this->waitlistMapper  = $waitlistMapper;
		$this->fileService     = $fileService;
		$this->settingsService = $settingsService;
		$this->userManager     = $userManager;
	}

	protected function configure() {
		$this
			->setName('face:import')
			->setDescription('Imports a backup of names and assignments of faces into an account.')
			->addArgument('file', InputArgument::REQUIRED, 'The backup, as a path in the files of the account')
			->addOption('user_id', 'u', InputOption::VALUE_REQUIRED, 'The account to import into', null)
			->addOption('only', null, InputOption::VALUE_REQUIRED,
				'"manual": only what was set face by face. "all": everything, the persons named as a whole included. As in the dialog, "all" if not given.',
				ImportService::SCOPE_ALL)
			->addOption('person', null, InputOption::VALUE_REQUIRED | InputOption::VALUE_IS_ARRAY,
				'"Name=Other name" gives a person of the backup to the person of another name. "Name=" leaves it out.', [])
			->addOption('dry-run', null, InputOption::VALUE_NONE, 'Only say what the backup holds and what of it fits.');
	}

	protected function execute(InputInterface $input, OutputInterface $output): int {
		$userId = $input->getOption('user_id');
		if (is_null($userId) || is_null($this->userManager->get($userId))) {
			$output->writeln('Give an existing account with -u');
			return 1;
		}
		if (!$this->settingsService->getUserEnabled($userId)) {
			$output->writeln('The analysis is switched off for ' . $userId . '.');
			return 1;
		}
		$only = $input->getOption('only');
		$dryRun = (bool) $input->getOption('dry-run');
		if (!in_array($only, [ImportService::SCOPE_MANUAL, ImportService::SCOPE_ALL], true)) {
			$output->writeln('--only must be "manual" or "all"');
			return 1;
		}

		$persons = [];
		foreach ($input->getOption('person') as $mapping) {
			$parts = explode('=', $mapping, 2);
			if (count($parts) !== 2 || trim($parts[0]) === '') {
				$output->writeln('--person takes "Name=Other name" or "Name="');
				return 1;
			}
			$persons[trim($parts[0])] = trim($parts[1]) === '' ? ['skip' => true] : ['to' => trim($parts[1])];
		}

		$this->fileService->setupFS($userId);
		try {
			$backup = $this->importService->readFile($userId, $input->getArgument('file'));
		} catch (\InvalidArgumentException $e) {
			$output->writeln($e->getMessage());
			return 1;
		}

		$preview = $this->importService->preview($userId, $backup);
		$output->writeln(sprintf('The backup holds %d decision(s), %d of them set by hand, of %d person(s)%s.',
			$preview['entries'], $preview['manual'], count($preview['persons']),
			$preview['invalid'] > 0 ? sprintf(', and %d entries that make no sense', $preview['invalid']) : ''));
		foreach ([ImportService::SCOPE_MANUAL, ImportService::SCOPE_ALL] as $scope) {
			$fit = $preview['fit'][$scope];
			$output->writeln(sprintf('  --only=%s: %d can be applied now, %d wait for their photo, %d need a look, %d never fit.',
				$scope, $fit['ready'], $fit['waiting'], $fit['review'], $fit['unusable']));
		}
		if ($dryRun) {
			return 0;
		}

		$importId = $this->importService->start($userId, $backup, $only, $persons, $input->getArgument('file'));

		$outcomes = [];
		while (true) {
			$entries = $this->waitlistMapper->findByState($userId, WaitlistMapper::STATE_NEW, 100);
			if (empty($entries)) {
				break;
			}
			foreach ($entries as $entry) {
				try {
					$outcome = $this->waitlistService->evaluate($entry);
				} catch (\Throwable $e) {
					// The background job looks at it again.
					$output->writeln(sprintf('<error>Cannot look at the entry of %s: %s</error>', $entry['path'] ?? '?', $e->getMessage()));
					$this->waitlistMapper->update((int) $entry['id'], ['state' => WaitlistMapper::STATE_WAITING]);
					$outcome = WaitlistMapper::STATE_WAITING;
				}
				$outcomes[$outcome] = ($outcomes[$outcome] ?? 0) + 1;
			}
		}
		$this->waitlistService->finishImports($userId);

		$output->writeln(sprintf('Applied %d, there already %d, conflicts %d, need a look %d, waiting %d, not found %d, never fit %d.',
			$outcomes[WaitlistService::OUTCOME_APPLIED] ?? 0,
			$outcomes[WaitlistService::OUTCOME_ALREADY] ?? 0,
			$outcomes[WaitlistMapper::STATE_CONFLICT] ?? 0,
			$outcomes[WaitlistMapper::STATE_REVIEW] ?? 0,
			$outcomes[WaitlistMapper::STATE_WAITING] ?? 0,
			$outcomes[WaitlistMapper::STATE_NOT_FOUND] ?? 0,
			$outcomes[WaitlistMapper::STATE_UNUSABLE] ?? 0));
		$output->writeln('What waits is applied by face:background_job once its photo is analyzed. The rest is in the personal settings.');
		return 0;
	}
}
