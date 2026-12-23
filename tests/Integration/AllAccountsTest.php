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
namespace OCA\FaceRecognition\Tests\Integration;

use OC\Files\View;

use OCP\IUser;
use OCP\IUserManager;

use OCA\FaceRecognition\AppInfo\Application;
use OCA\FaceRecognition\BackgroundJob\BackgroundService;
use OCA\FaceRecognition\BackgroundJob\FaceRecognitionContext;
use OCA\FaceRecognition\Db\ImageMapper;
use OCA\FaceRecognition\Service\FaceManagementService;
use OCA\FaceRecognition\Service\FileService;

/**
 * The cron runs the background job for all accounts at once, and several
 * of its tasks set up the files of each account in turn. The analysis after
 * them still has to find the photos of every account, and not look for all
 * of them in the files of the account set up last.
 *
 * @group DB
 */
class AllAccountsTest extends ManualFaceIntegrationTestCase {

	/** @var IUser|null */
	private $otherUser;

	public function tearDown(): void {
		if (!is_null($this->otherUser)) {
			$this->container->query(FaceManagementService::class)->resetAllForUser($this->otherUser->getUID());
			$this->otherUser->delete();
			$this->otherUser = null;
		}
		parent::tearDown();
	}

	public function testTheJobForAllAccountsAnalyzesThePhotosOfEach(): void {
		$mine = $this->upload('mine.jpg', $this->lenna());
		$theirs = $this->photoOfOtherUser('theirs.jpg', $this->lenna());

		// The accounts of the test, in this order, as the cron goes through
		// all accounts: the other one is set up last.
		$context = new class($this->container->query(IUserManager::class), $this->config) extends FaceRecognitionContext {
			/** @var string[] */
			public $accounts = [];
			public function getEligibleUsers(): array {
				return $this->accounts;
			}
		};
		$context->logger = $this->context->logger;
		$context->accounts = [$this->user->getUID(), $this->otherUser->getUID()];
		$context->propertyBag['run_mode'] = 'default-mode';

		foreach ($this->tasksOfTheJob('default-mode') as $class) {
			$generator = $this->container->query($class)->execute($context);
			if ($generator instanceof \Generator) {
				foreach ($generator as $_) {
				}
			}
		}

		$imageMapper = $this->container->query(ImageMapper::class);
		$mine = $imageMapper->findFromFile($this->user->getUID(), self::MODEL_ID, $mine->getFile());
		$theirs = $imageMapper->findFromFile($this->otherUser->getUID(), self::MODEL_ID, $theirs);
		$this->assertNotNull($theirs, 'The photo of the other account was found');
		$this->assertTrue($imageMapper->find($this->user->getUID(), $mine->getId())->getIsProcessed(),
			'The photo of the account set up first is analyzed');
		$this->assertTrue($imageMapper->find($this->otherUser->getUID(), $theirs->getId())->getIsProcessed(),
			'And the one of the account set up last');
		$this->assertCount(1, $this->faceIdsOf($mine->getId()));
		$this->assertCount(1, $this->faceIdsOf($theirs->getId()));
	}

	public function testAFileIsLookedForInTheAccountAskedFor(): void {
		$mine = $this->upload('mine.jpg', $this->lenna());
		$this->photoOfOtherUser('theirs.jpg', $this->lenna());

		$fileService = $this->container->query(FileService::class);
		$fileService->setupFS($this->otherUser->getUID());

		$node = $fileService->getFileById($mine->getFile(), $this->user->getUID());
		$this->assertNotNull($node, 'Found in the account asked for, not in the one set up last');
		$this->assertSame('/' . $this->user->getUID() . '/files/mine.jpg', $node->getPath());
		$this->assertSame('/' . $this->user->getUID() . '/files', $fileService->getUserFolder($this->user->getUID())->getPath());
	}

	// --- Helpers ------------------------------------------------------------

	/**
	 * The tasks of a run of the job in a mode, without the checks of the
	 * system before them.
	 *
	 * @return string[]
	 */
	private function tasksOfTheJob(string $mode): array {
		$service = new BackgroundService(new Application(), $this->context);
		$buildTaskList = new \ReflectionMethod($service, 'buildTaskList');
		$buildTaskList->setAccessible(true);
		$checks = new \ReflectionClassConstant(BackgroundService::class, 'CHECK_TASKS');
		return array_values(array_diff($buildTaskList->invoke($service, $mode), $checks->getValue()));
	}

	/**
	 * A photo in the files of another account, with the analysis on.
	 *
	 * @return int the file id
	 */
	private function photoOfOtherUser(string $name, string $data): int {
		$userManager = $this->container->query(IUserManager::class);
		$this->otherUser = $userManager->createUser('testuser' . rand(0, PHP_INT_MAX), 'password');
		$this->config->setUserValue($this->otherUser->getUID(), 'facerecognition', 'enabled', 'true');
		$this->loginAsUser($this->otherUser->getUID());
		$view = new View('/' . $this->otherUser->getUID() . '/files');
		$view->file_put_contents($name, $data);
		$fileId = (int) $view->getFileInfo($name)->getId();
		$this->loginAsUser($this->user->getUID());
		return $fileId;
	}
}
