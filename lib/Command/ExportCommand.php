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
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;

use OCA\FaceRecognition\Service\BackupService;

/**
 * Writes a backup of the decisions of an account into its files, as "Export
 * now" does in the settings.
 */
class ExportCommand extends Command {

	/** @var BackupService */
	private $backupService;

	/** @var IUserManager */
	private $userManager;

	public function __construct(BackupService $backupService, IUserManager $userManager) {
		parent::__construct();
		$this->backupService = $backupService;
		$this->userManager   = $userManager;
	}

	protected function configure() {
		$this
			->setName('face:export')
			->setDescription('Writes a backup of the names and assignments of faces of an account into its files, ' .
				'in the folder "' . BackupService::FOLDER . '".')
			->addOption('user_id', 'u', InputOption::VALUE_REQUIRED, 'The account to back up', null);
	}

	protected function execute(InputInterface $input, OutputInterface $output): int {
		$userId = $input->getOption('user_id');
		if (is_null($userId) || is_null($this->userManager->get($userId))) {
			$output->writeln('Give an existing account with -u');
			return 1;
		}

		$result = $this->backupService->export($userId);
		$output->writeln(sprintf('%d decision(s) of %s written to "%s".', $result['entries'], $userId, $result['path']));
		return 0;
	}
}
