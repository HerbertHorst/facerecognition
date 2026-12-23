<?php
/**
 * @copyright Copyright (c) 2026, Matias De lellis <mati86dl@gmail.com>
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
namespace OCA\FaceRecognition\Tests\Unit;

use OCP\Files\File;
use OCP\Files\Events\Node\NodeWrittenEvent;
use OCP\IUser;
use OCP\IUserManager;
use OCP\IUserSession;

use Psr\Log\LoggerInterface;

use OCA\FaceRecognition\Db\ClusterMapper;
use OCA\FaceRecognition\Db\Face;
use OCA\FaceRecognition\Db\FaceMapper;
use OCA\FaceRecognition\Db\ImageMapper;
use OCA\FaceRecognition\Db\XmpMapper;
use OCA\FaceRecognition\Listener\PostWriteListener;
use OCA\FaceRecognition\Service\FileService;
use OCA\FaceRecognition\Service\SettingsService;
use OCA\FaceRecognition\Service\WaitlistService;
use OCA\FaceRecognition\Service\XmpService;

use Test\TestCase;

/**
 * A new version of a photo drops the faces the analysis found on the old one,
 * and keeps what the user put there by hand: writing the date or the place of
 * a photo into its metadata is a new version too, and nothing would bring a
 * marking back.
 */
class PostWriteListenerManualFacesTest extends TestCase {

	private const IMAGE_ID = 42;

	/** @var ImageMapper|\PHPUnit\Framework\MockObject\MockObject */
	private $imageMapper;

	/** @var FaceMapper|\PHPUnit\Framework\MockObject\MockObject */
	private $faceMapper;

	/** @var ClusterMapper|\PHPUnit\Framework\MockObject\MockObject */
	private $clusterMapper;

	/** @var WaitlistService|\PHPUnit\Framework\MockObject\MockObject */
	private $waitlistService;

	/** @var XmpMapper|\PHPUnit\Framework\MockObject\MockObject */
	private $xmpMapper;

	/** @var PostWriteListener */
	private $listener;

	public function setUp(): void {
		parent::setUp();

		$this->imageMapper = $this->createMock(ImageMapper::class);
		$this->faceMapper = $this->createMock(FaceMapper::class);
		$this->clusterMapper = $this->createMock(ClusterMapper::class);
		$this->waitlistService = $this->createMock(WaitlistService::class);
		$this->xmpMapper = $this->createMock(XmpMapper::class);

		$userManager = $this->createMock(IUserManager::class);
		$userManager->method('userExists')->willReturn(true);

		$settingsService = $this->createMock(SettingsService::class);
		$settingsService->method('getCurrentFaceModel')->willReturn(1);
		$settingsService->method('getUserEnabled')->willReturn(true);
		$settingsService->method('isAllowedMimetype')->willReturn(true);

		$fileService = $this->createMock(FileService::class);
		$fileService->method('isAllowedNode')->willReturn(true);
		$fileService->method('isUserFile')->willReturn(true);
		$fileService->method('isUnderNoDetection')->willReturn(false);

		$this->listener = new PostWriteListener($this->createMock(LoggerInterface::class), $userManager,
			$this->createMock(IUserSession::class), $this->faceMapper, $this->imageMapper,
			$this->clusterMapper, $settingsService, $fileService, $this->waitlistService, $this->xmpMapper,
			$this->createMock(\OCA\FaceRecognition\Service\SharedFilesService::class));
	}

	protected function tearDown(): void {
		$this->writing([]);
		parent::tearDown();
	}

	/** What XmpService writes right now, as it says to the listener */
	private function writing(array $fileIds): void {
		$property = new \ReflectionProperty(XmpService::class, 'writing');
		$property->setAccessible(true);
		$property->setValue(null, $fileIds);
	}

	private function write(): void {
		$owner = $this->createMock(IUser::class);
		$owner->method('getUID')->willReturn('alice');
		$node = $this->createMock(File::class);
		$node->method('getOwner')->willReturn($owner);
		$node->method('getId')->willReturn(500);
		$node->method('getSize')->willReturn(123456);
		$node->method('getName')->willReturn('photo.jpg');
		$node->method('getMimeType')->willReturn('image/jpeg');
		$node->method('getPath')->willReturn('/alice/files/Photos/photo.jpg');

		$this->listener->handle(new NodeWrittenEvent($node));
	}

	private function faceInCluster(?int $clusterId, int $id = 0): Face {
		$face = new Face();
		$face->setId($id);
		$face->setCluster($clusterId);
		return $face;
	}

	/**
	 * What the user decided about the faces that go is kept on the waitlist
	 * first, while the image still says what the old version was like, and
	 * the analysis of the other models is marked as being of another file.
	 * The faces set by hand stay on the photo, and are not kept twice.
	 */
	public function testTheDecisionsOnTheFacesThatGoAreKeptBeforeTheImageIsReset() {
		$this->imageMapper->method('imageExists')->willReturn(self::IMAGE_ID);
		$this->faceMapper->method('findManualFacesOfImage')->willReturn([$this->faceInCluster(3, 11)]);
		$this->faceMapper->method('findByImage')->willReturn([$this->faceInCluster(3, 11), $this->faceInCluster(7, 12), $this->faceInCluster(null, 13)]);
		$this->faceMapper->method('removeAnalysisFacesFromImage')->willReturn([]);

		$calls = [];
		$this->waitlistService->expects($this->once())->method('rememberImage')
			->with('alice', self::IMAGE_ID, [12, 13], 'Photos/photo.jpg')
			->willReturnCallback(function () use (&$calls) {
				$calls[] = 'remember';
				return 2;
			});
		$this->imageMapper->expects($this->once())->method('markFileChanged')->with('alice', 500, 1)
			->willReturnCallback(function () use (&$calls) {
				$calls[] = 'others';
			});
		$this->imageMapper->method('resetImage')->willReturnCallback(function () use (&$calls) {
			$calls[] = 'reset';
		});

		$this->write();

		// The other models are marked first, since a photo new to the
		// current model has no decisions to keep. Their rows are not the one
		// the decisions are read from.
		$this->assertSame(['others', 'remember', 'reset'], $calls);
	}

	/**
	 * Right after a switch of the model, the current one does not know the
	 * photo yet: what the previous model found on it is still from before
	 * the change, and must not come along by itself.
	 */
	public function testAPhotoNewToTheCurrentModelMarksTheOtherModelsToo() {
		$this->imageMapper->method('imageExists')->willReturn(null);
		$this->imageMapper->expects($this->once())->method('markFileChanged')->with('alice', 500, 1);
		$this->imageMapper->expects($this->once())->method('insert');
		$this->waitlistService->expects($this->never())->method('rememberImage');

		$this->write();
	}

	/**
	 * The app wrote the names into the photo: the same picture, with a new
	 * size in bytes. Nothing is analyzed again, and the sizes it had stay
	 * known as the same picture.
	 */
	public function testTheOwnWriteOfTheNamesOnlyTellsTheNewSize() {
		$this->writing([500 => true]);
		$this->imageMapper->expects($this->once())->method('setFileSizeOfFile')->with('alice', 500, 123456);
		$this->imageMapper->expects($this->never())->method('resetImage');
		$this->imageMapper->expects($this->never())->method('markFileChanged');
		$this->waitlistService->expects($this->never())->method('rememberImage');
		$this->xmpMapper->expects($this->never())->method('forgetSizes');

		$this->write();
	}

	/**
	 * Anyone else writing the photo makes it another file: what sizes it
	 * had before the app wrote into it say nothing any more.
	 */
	public function testAWriteOfSomeoneElseForgetsTheEarlierSizes() {
		$this->writing([501 => true]);
		$this->imageMapper->method('imageExists')->willReturn(self::IMAGE_ID);
		$this->imageMapper->expects($this->never())->method('setFileSizeOfFile');
		$this->xmpMapper->expects($this->once())->method('forgetSizes')->with(500);
		$this->imageMapper->expects($this->once())->method('resetImage');

		$this->write();
	}

	/**
	 * Keeping the decisions must never stop the new version from being
	 * analyzed.
	 */
	public function testAFailureToKeepTheDecisionsDoesNotStopTheReset() {
		$this->imageMapper->method('imageExists')->willReturn(self::IMAGE_ID);
		$this->faceMapper->method('findByImage')->willReturn([$this->faceInCluster(7, 12)]);
		$this->waitlistService->method('rememberImage')->willThrowException(new \RuntimeException('database gone'));
		$this->imageMapper->expects($this->once())->method('resetImage');

		$this->write();
	}

	/**
	 * Only the faces of the analysis go, and never all the faces of the
	 * photo: the analysis is queued again and finds its own.
	 */
	public function testANewVersionOfAPhotoDropsOnlyTheFacesOfTheAnalysis() {
		$this->imageMapper->method('imageExists')->willReturn(self::IMAGE_ID);
		$this->imageMapper->expects($this->once())->method('resetImage');
		$this->faceMapper->expects($this->once())->method('removeAnalysisFacesFromImage')->with(self::IMAGE_ID)->willReturn([]);
		$this->faceMapper->expects($this->never())->method('removeFromImage');

		$this->write();
	}

	/**
	 * The clusters the dropped faces were in are removed if that left them
	 * empty, and the ones of the faces that stay are not looked at.
	 */
	public function testTheClustersOfTheDroppedFacesAreRemovedIfEmpty() {
		$this->imageMapper->method('imageExists')->willReturn(self::IMAGE_ID);
		$this->faceMapper->method('removeAnalysisFacesFromImage')->willReturn([
			$this->faceInCluster(7),
			$this->faceInCluster(null),
			$this->faceInCluster(9),
		]);

		$checked = [];
		$this->clusterMapper->method('removeIfEmpty')->willReturnCallback(function (int $clusterId) use (&$checked) {
			$checked[] = $clusterId;
		});

		$this->write();

		$this->assertEquals([7, 9], $checked);
	}

	public function testANewPhotoHasNoFacesToDrop() {
		$this->imageMapper->method('imageExists')->willReturn(null);
		$this->imageMapper->expects($this->once())->method('insert');
		$this->faceMapper->expects($this->never())->method('removeAnalysisFacesFromImage');
		$this->faceMapper->expects($this->never())->method('removeFromImage');

		$this->write();
	}
}
