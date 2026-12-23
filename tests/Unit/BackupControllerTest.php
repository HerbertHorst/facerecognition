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
use OCP\AppFramework\Utility\ITimeFactory;
use OCP\Files\IRootFolder;
use OCP\IL10N;
use OCP\IRequest;
use OCP\IURLGenerator;

use OCA\FaceRecognition\Controller\BackupController;
use OCA\FaceRecognition\Db\ImportMapper;
use OCA\FaceRecognition\Db\WaitlistMapper;
use OCA\FaceRecognition\Service\BackupService;
use OCA\FaceRecognition\Service\ImportService;
use OCA\FaceRecognition\Service\ModelTransferService;
use OCA\FaceRecognition\Service\SettingsService;
use OCA\FaceRecognition\Service\WaitlistService;

use Test\TestCase;

/**
 * The page of the backup only reaches the own account, and asks the services
 * only what they may be asked.
 */
class BackupControllerTest extends TestCase {

	private const USER = 'alice';

	private $waitlistService;
	private $waitlistMapper;
	private $importService;
	private $settingsService;
	private $controller;
	private $routes = [];

	protected function setUp(): void {
		parent::setUp();
		$this->waitlistService = $this->createMock(WaitlistService::class);
		$this->waitlistMapper = $this->createMock(WaitlistMapper::class);
		$this->importService = $this->createMock(ImportService::class);
		$this->settingsService = $this->createMock(SettingsService::class);
		$this->waitlistMapper->method('countByState')->willReturn(array_fill_keys(WaitlistMapper::STATES, 0));

		$l10n = $this->createMock(IL10N::class);
		$l10n->method('t')->willReturnCallback(function (string $text): string {
			return '[' . $text . ']';
		});
		$urls = $this->createMock(IURLGenerator::class);
		$urls->method('linkToRoute')->willReturnCallback(function (string $route, array $parameters): string {
			$this->routes[] = [$route, $parameters];
			return '/url';
		});

		$this->controller = new BackupController('facerecognition',
			$this->createMock(IRequest::class),
			$this->createMock(BackupService::class),
			$this->importService,
			$this->waitlistService,
			$this->waitlistMapper,
			$this->createMock(ImportMapper::class),
			$this->settingsService,
			$this->createMock(IRootFolder::class),
			$urls,
			$this->createMock(ITimeFactory::class),
			$l10n,
			$this->createMock(ModelTransferService::class),
			self::USER);
	}

	public function testAnUnknownStateIsRefused(): void {
		$this->waitlistMapper->expects($this->never())->method('findByState');
		$this->assertSame(Http::STATUS_BAD_REQUEST, $this->controller->waitlist('everything')->getStatus());
	}

	public function testWhatWaitsCannotBeDiscardedAllAtOnce(): void {
		$this->waitlistMapper->expects($this->never())->method('deleteState');
		$this->assertSame(Http::STATUS_BAD_REQUEST, $this->controller->discard([], WaitlistMapper::STATE_WAITING)->getStatus(),
			'What waits for its photo goes one by one, or after 30 days');
		$this->assertSame(Http::STATUS_BAD_REQUEST, $this->controller->discard([], WaitlistMapper::STATE_NEW)->getStatus());
	}

	public function testAStateIsDiscardedForTheOwnAccountOnly(): void {
		$this->waitlistMapper->expects($this->once())->method('deleteState')->with(self::USER, WaitlistMapper::STATE_CONFLICT);
		$this->assertSame(Http::STATUS_OK, $this->controller->discard([], WaitlistMapper::STATE_CONFLICT)->getStatus());
	}

	public function testEntriesAreDiscardedForTheOwnAccountOnly(): void {
		$this->waitlistService->expects($this->once())->method('discard')->with(self::USER, [3, 4]);
		$this->controller->discard(['3', 4]);
	}

	public function testWhatSettledItselfIsNotShownAgain(): void {
		$open = ['id' => 1, 'state' => WaitlistMapper::STATE_REVIEW];
		$settled = ['id' => 2, 'state' => WaitlistMapper::STATE_REVIEW];
		$this->waitlistMapper->method('findByState')->willReturn([$open, $settled]);
		$this->waitlistService->expects($this->exactly(2))->method('evaluate');
		$this->waitlistMapper->method('find')->willReturnCallback(function (string $userId, int $id) use ($open) {
			$this->assertSame(self::USER, $userId);
			return $id === 1 ? $open : null;
		});
		$this->waitlistService->method('describe')->willReturnCallback(function (array $entry): array {
			return ['id' => $entry['id'], 'path' => 'a.jpg', 'fileId' => null, 'etag' => null, 'candidates' => []];
		});

		$data = $this->controller->waitlist(WaitlistMapper::STATE_REVIEW)->getData();
		$this->assertSame([1], array_column($data['entries'], 'id'));
	}

	public function testThePhotoIsShownByItsFileId(): void {
		$entry = ['id' => 1, 'state' => WaitlistMapper::STATE_REVIEW];
		$this->waitlistMapper->method('findByState')->willReturn([$entry]);
		$this->waitlistMapper->method('find')->willReturn($entry);
		$this->waitlistService->method('describe')->willReturn(
			['id' => 1, 'path' => 'Photos/a.jpg', 'fileId' => 42, 'etag' => 'e1', 'candidates' => []]);

		$this->controller->waitlist(WaitlistMapper::STATE_REVIEW);
		$previews = array_values(array_filter($this->routes, function (array $route): bool {
			return strpos($route[0], 'core.Preview.') === 0;
		}));
		// The route that takes a path (core.Preview.getPreview) answers 400
		// to a file id: the browser story test found it.
		$this->assertSame('core.Preview.getPreviewByFileId', $previews[0][0]);
		$this->assertSame(42, $previews[0][1]['fileId']);
		$this->assertSame('e1', $previews[0][1]['v'], 'A new version of the photo is not taken from the cache');
	}

	public function testAnImportNeedsTheAnalysis(): void {
		$this->settingsService->method('getUserEnabled')->willReturn(false);
		$this->importService->expects($this->never())->method('start');
		$response = $this->controller->import('backup.json', ImportService::SCOPE_ALL);
		$this->assertSame(Http::STATUS_BAD_REQUEST, $response->getStatus());
		$this->assertSame('[The analysis is switched off]', $response->getData()['message']);
	}

	public function testARefusalIsInTheLanguageOfTheUser(): void {
		$this->importService->method('readFile')->willThrowException(new \InvalidArgumentException('This is no backup of Face Recognition'));
		$response = $this->controller->preview('notes.json');
		$this->assertSame(Http::STATUS_BAD_REQUEST, $response->getStatus());
		$this->assertSame('[This is no backup of Face Recognition]', $response->getData()['message']);
	}

	public function testOnlyEntriesToLookAtAreTakenAtOnce(): void {
		$this->waitlistService->method('acceptAllSingle')->willReturnCallback(function (string $userId, string $state) {
			throw new \InvalidArgumentException('Only entries to look at are taken at once');
		});
		$this->assertSame(Http::STATUS_BAD_REQUEST, $this->controller->acceptAll(WaitlistMapper::STATE_CONFLICT)->getStatus());
	}
}
