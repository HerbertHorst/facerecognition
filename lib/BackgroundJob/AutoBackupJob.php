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
namespace OCA\FaceRecognition\BackgroundJob;

use OCP\AppFramework\Utility\ITimeFactory;
use OCP\BackgroundJob\IJob;
use OCP\BackgroundJob\TimedJob;

use Psr\Log\LoggerInterface;

use OCA\FaceRecognition\Service\BackupService;
use OCA\FaceRecognition\Service\SettingsService;

/**
 * The automatic backup: once a night, for each user who switched it on, a
 * backup of the decisions when they changed since the last one, or when the
 * file of the last one is gone. The last seven automatic backups are kept.
 *
 * It is a job of Nextcloud and not a task of the analysis, so that it runs
 * whether or not the analysis does.
 */
class AutoBackupJob extends TimedJob {

	/** @var BackupService */
	private $backupService;

	/** @var SettingsService */
	private $settingsService;

	/** @var LoggerInterface */
	private $logger;

	public function __construct(ITimeFactory    $time,
	                            BackupService   $backupService,
	                            SettingsService $settingsService,
	                            LoggerInterface $logger)
	{
		parent::__construct($time);
		$this->backupService   = $backupService;
		$this->settingsService = $settingsService;
		$this->logger          = $logger;

		$this->setInterval(24 * 3600);
		// At night, when the server has the time.
		$this->setTimeSensitivity(IJob::TIME_INSENSITIVE);
	}

	protected function run($argument): void {
		foreach ($this->settingsService->getUsersWithAutoBackup() as $userId) {
			try {
				$result = $this->backupService->runAutomatic($userId);
				if (!is_null($result) && $result['written']) {
					$this->logger->info('Wrote the backup of the faces of ' . $userId . ' to ' . $result['path'], ['app' => 'facerecognition']);
				}
			} catch (\Throwable $e) {
				$this->logger->error('Cannot write the backup of the faces of ' . $userId . ': ' . $e->getMessage(), ['app' => 'facerecognition', 'exception' => $e]);
			}
		}
	}
}
