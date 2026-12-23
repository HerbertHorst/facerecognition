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
namespace OCA\FaceRecognition\Tests\Unit;

use Test\TestCase;

use OCP\AppFramework\Http;
use OCP\AppFramework\Http\Attribute\NoAdminRequired;
use OCP\AppFramework\Http\Attribute\PasswordConfirmationRequired;
use OCP\IL10N;
use OCP\IRequest;
use OCP\IUser;
use OCP\IUserManager;

use OCA\FaceRecognition\Controller\RegroupController;
use OCA\FaceRecognition\Controller\SettingsController;
use OCA\FaceRecognition\Model\ModelManager;
use OCA\FaceRecognition\Service\FaceManagementService;
use OCA\FaceRecognition\Service\RegroupService;
use OCA\FaceRecognition\Service\SettingsService;

/**
 * Who may delete names, and how: the scopes that lose names ask for the
 * password, and nothing else does it on the side.
 */
class RegroupControllerTest extends TestCase {

	private const USER = 'alice';

	/** @var RegroupService|\PHPUnit\Framework\MockObject\MockObject */
	private $regroupService;
	/** @var SettingsService|\PHPUnit\Framework\MockObject\MockObject */
	private $settingsService;

	public function setUp(): void {
		parent::setUp();
		$this->regroupService = $this->createMock(RegroupService::class);
		$this->settingsService = $this->createMock(SettingsService::class);
	}

	private function regroupController(): RegroupController {
		return new RegroupController('facerecognition', $this->createMock(IRequest::class),
			$this->regroupService, $this->settingsService, self::USER);
	}

	public function testKeepingTheNamesWaitsForTheNextRun(): void {
		$this->regroupService->expects($this->never())->method('regroup');
		$this->regroupService->expects($this->once())->method('scheduleRegroup')
			->with(self::USER, RegroupService::KEEP_NAMED);

		$response = $this->regroupController()->regroupKeepingNames();
		$this->assertSame(['scope' => 'named', 'scheduled' => true], $response->getData());
	}

	public function testLosingNamesHappensNowForTheOwnAccountOnly(): void {
		$this->regroupService->expects($this->once())->method('regroup')
			->with(self::USER, RegroupService::KEEP_MANUAL);

		$response = $this->regroupController()->regroupLosingNames('manual');
		$this->assertSame(Http::STATUS_OK, $response->getStatus());
	}

	public function testOnlyTheScopesThatLoseNamesGoThroughThePassword(): void {
		$this->regroupService->expects($this->never())->method('regroup');

		foreach (['named', 'all', '', 'NONE'] as $scope) {
			$response = $this->regroupController()->regroupLosingNames($scope);
			$this->assertSame(Http::STATUS_BAD_REQUEST, $response->getStatus(), $scope);
		}
	}

	public function testTheDialogGetsTheCostOfEveryScope(): void {
		$this->regroupService->method('describe')->willReturnCallback(function ($user, $scope) {
			return ['persons' => 3, 'personsKept' => $scope === 'named' ? 3 : 0,
				'personsLost' => $scope === 'named' ? 0 : 3, 'manualFaces' => 0];
		});
		$this->settingsService->method('getRegroupScope')->willReturn(null);
		$this->settingsService->method('getUserXmp')->with(self::USER)->willReturn('sidecar');

		$data = $this->regroupController()->describe()->getData();
		$this->assertSame(['named', 'manual', 'none'], array_keys($data['scopes']));
		$this->assertTrue($data['hasPersons']);
		$this->assertNull($data['pending']);
		// The dialog says that the names go out of the photos too.
		$this->assertSame('sidecar', $data['xmp']);
	}

	/**
	 * The password is asked by Nextcloud itself, from the attribute: a test
	 * that the attribute is there is what keeps it from going missing.
	 */
	public function testWhatDeletesNamesAsksForThePassword(): void {
		$asks = function (string $class, string $method): bool {
			return count((new \ReflectionMethod($class, $method))->getAttributes(PasswordConfirmationRequired::class)) === 1;
		};
		$users = function (string $class, string $method): bool {
			return count((new \ReflectionMethod($class, $method))->getAttributes(NoAdminRequired::class)) === 1;
		};

		$this->assertTrue($asks(RegroupController::class, 'regroupLosingNames'));
		$this->assertTrue($asks(SettingsController::class, 'disableAnalysis'));
		$this->assertFalse($asks(RegroupController::class, 'regroupKeepingNames'));
		$this->assertFalse($asks(RegroupController::class, 'describe'));

		// Every user can do these for their own account.
		foreach (['describe', 'regroupKeepingNames', 'regroupLosingNames'] as $method) {
			$this->assertTrue($users(RegroupController::class, $method), $method);
		}
		$this->assertTrue($users(SettingsController::class, 'disableAnalysis'));
		$this->assertFalse($users(SettingsController::class, 'reanalyze'), 'Analyzing every account again is for the administrator');
	}

	// --- The settings that used to delete names -----------------------------

	private function settingsController(?IUserManager $userManager = null): SettingsController {
		return new SettingsController('facerecognition', $this->createMock(IRequest::class),
			$this->createMock(ModelManager::class), $this->settingsService, $this->createMock(IL10N::class),
			$userManager ?? $this->createMock(IUserManager::class),
			$this->regroupService, $this->createMock(FaceManagementService::class), self::USER);
	}

	public function testAChangeOfTheClusteringKeepsTheNamesInEveryAccount(): void {
		foreach ([SettingsService::SENSITIVITY_KEY, SettingsService::MINIMUM_CONFIDENCE_KEY] as $key) {
			$userManager = $this->createMock(IUserManager::class);
			$userManager->method('callForSeenUsers')->willReturnCallback(function ($callback) {
				foreach (['alice', 'bob'] as $uid) {
					$user = $this->createMock(IUser::class);
					$user->method('getUID')->willReturn($uid);
					$callback($user);
				}
			});
			$this->regroupService = $this->createMock(RegroupService::class);
			$this->regroupService->expects($this->exactly(2))->method('scheduleRegroup')
				->withConsecutive(['alice', RegroupService::KEEP_NAMED], ['bob', RegroupService::KEEP_NAMED]);
			$this->regroupService->expects($this->never())->method('regroup');

			$this->settingsController($userManager)->setAppValue($key, '0.5');
		}
	}

	public function testTheAnalysisIsNotSwitchedOffWithoutThePassword(): void {
		$this->settingsService->expects($this->never())->method('setUserEnabled');

		foreach (['false', '', 'no'] as $value) {
			$response = $this->settingsController()->setUserValue(SettingsService::USER_ENABLED_KEY, $value);
			$this->assertSame(Http::STATUS_BAD_REQUEST, $response->getStatus(), $value);
		}
	}

	public function testTheAnalysisIsSwitchedOnWithoutThePassword(): void {
		$this->settingsService->expects($this->once())->method('setUserEnabled')->with(true);
		$this->settingsService->expects($this->once())->method('setUserFullScanDone')->with(false);

		$response = $this->settingsController()->setUserValue(SettingsService::USER_ENABLED_KEY, 'true');
		$this->assertSame(Http::STATUS_OK, $response->getStatus());
	}
}
