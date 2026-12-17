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

use OCA\FaceRecognition\BackgroundJob\FaceRecognitionBackgroundTask;
use OCA\FaceRecognition\BackgroundJob\FaceRecognitionContext;

use OCA\FaceRecognition\Service\FileService;
use OCA\FaceRecognition\Service\SettingsService;
use OCA\FaceRecognition\Service\XmpService;

/**
 * Writes the names into the photos of the users who asked for it, after the
 * clustering, so that what is written is what the user sees: a few photos of
 * each user on each run. It takes them out again where they changed or went.
 */
class XmpTask extends FaceRecognitionBackgroundTask {

	/** @var XmpService */
	private $xmpService;

	/** @var FileService */
	private $fileService;

	/** @var SettingsService */
	private $settingsService;

	public function __construct(XmpService      $xmpService,
	                            FileService     $fileService,
	                            SettingsService $settingsService)
	{
		parent::__construct();

		$this->xmpService      = $xmpService;
		$this->fileService     = $fileService;
		$this->settingsService = $settingsService;
	}

	/**
	 * @inheritdoc
	 */
	public function description() {
		return "Write the names into the photos of the users who asked for it";
	}

	/**
	 * @inheritdoc
	 */
	public function execute(FaceRecognitionContext $context) {
		$this->setContext($context);

		$users = array_flip($this->settingsService->getXmpUsers());
		foreach ($this->context->getEligibleUsers() as $userId) {
			if (!isset($users[$userId])) {
				continue;
			}
			if (!$this->settingsService->getUserEnabled($userId) &&
			    $this->settingsService->getUserXmp($userId) !== SettingsService::XMP_REMOVE) {
				// Without the analysis the names are not kept up to date.
				// What the user asked to be taken out is, still.
				continue;
			}
			$this->fileService->setupFS($userId);
			try {
				$done = $this->xmpService->run($userId);
				if ($done['written'] + $done['removed'] + $done['failed'] > 0) {
					$this->logInfo(sprintf('Names of %s: written into %d photo(s), taken out of %d, %d could not be written%s',
						$userId, $done['written'], $done['removed'], $done['failed'], $done['left'] ? ', more on the next run' : ''));
				}
			} catch (\Throwable $e) {
				$this->logInfo(sprintf('Cannot write the names of %s into the photos, trying again on the next run: %s', $userId, $e->getMessage()));
			}
			yield;
		}

		return true;
	}
}
