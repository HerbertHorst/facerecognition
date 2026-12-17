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

use OCP\AppFramework\Http;
use OCP\AppFramework\Http\Attribute\NoAdminRequired;
use OCP\IRequest;

use OCA\FaceRecognition\Controller\XmpController;
use OCA\FaceRecognition\Service\SettingsService;
use OCA\FaceRecognition\Service\XmpService;

use Test\TestCase;

/**
 * Every user sets for their own account whether the names go into their
 * photos, and nothing else.
 */
class XmpControllerTest extends TestCase {

	private const USER = 'alice';

	private $xmpService;
	private $settingsService;
	private $controller;

	protected function setUp(): void {
		parent::setUp();
		$this->xmpService = $this->createMock(XmpService::class);
		$this->xmpService->method('status')->willReturn(['mode' => 'off', 'written' => 0, 'waiting' => 0,
			'later' => 0, 'unknown' => 0, 'failed' => [], 'removing' => 0]);
		$this->settingsService = $this->createMock(SettingsService::class);
		$this->settingsService->method('getUserEnabled')->willReturn(true);
		$this->controller = new XmpController('facerecognition', $this->createMock(IRequest::class),
			$this->xmpService, $this->settingsService, self::USER);
	}

	public function testEveryUserReachesItForTheirOwnAccount(): void {
		foreach (['status', 'setMode'] as $method) {
			$attributes = (new \ReflectionMethod(XmpController::class, $method))->getAttributes(NoAdminRequired::class);
			$this->assertCount(1, $attributes, $method);
		}
		$this->xmpService->expects($this->once())->method('status')->with(self::USER);
		$data = $this->controller->status()->getData();
		$this->assertSame('off', $data['mode']);
		$this->assertTrue($data['analysis']);
	}

	public function testTheModeIsSetForTheOwnAccount(): void {
		$this->settingsService->expects($this->once())->method('setUserXmp')->with(self::USER, 'embedded');
		// What could not be taken out is tried again: the user may have fixed it.
		$this->xmpService->expects($this->once())->method('retry')->with(self::USER);
		$this->assertSame(Http::STATUS_OK, $this->controller->setMode('embedded')->getStatus());
	}

	public function testAnUnknownModeChangesNothing(): void {
		$this->settingsService->expects($this->never())->method('setUserXmp');
		$this->xmpService->expects($this->never())->method('retry');
		foreach (['', 'on', 'EMBEDDED', 'sidecar '] as $mode) {
			$this->assertSame(Http::STATUS_BAD_REQUEST, $this->controller->setMode($mode)->getStatus(), $mode);
		}
	}

	public function testTakingOutWhatIsNotThereIsOffRightAway(): void {
		$this->xmpService->method('holding')->with(self::USER)->willReturn(0);
		$this->settingsService->expects($this->once())->method('setUserXmp')->with(self::USER, 'off');
		$this->controller->setMode('remove');
	}

	public function testTakingOutWaitsForTheBackgroundJob(): void {
		$this->xmpService->method('holding')->with(self::USER)->willReturn(3);
		$this->settingsService->expects($this->once())->method('setUserXmp')->with(self::USER, 'remove');
		$this->controller->setMode('remove');
	}
}
