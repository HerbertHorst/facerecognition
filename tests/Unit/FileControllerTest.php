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

use Test\TestCase;

use OCP\Files\File;
use OCP\IRequest;

use OCA\FaceRecognition\Controller\FileController;

use OCA\FaceRecognition\Db\Cluster;
use OCA\FaceRecognition\Db\ClusterMapper;
use OCA\FaceRecognition\Db\Face;
use OCA\FaceRecognition\Db\FaceMapper;
use OCA\FaceRecognition\Db\Image;
use OCA\FaceRecognition\Db\ImageMapper;
use OCA\FaceRecognition\Db\PersonMapper;

use OCA\FaceRecognition\Service\FileService;
use OCA\FaceRecognition\Service\SettingsService;
use OCA\FaceRecognition\Service\UrlService;

/**
 * The people of a photo, as the sidebar of the files shows them: a face
 * without a cluster means that the clustering did not get to the photo yet,
 * unless it is a marking of the user that waits for its search.
 */
class FileControllerTest extends TestCase {

	private const USER = 'alice';

	/** @var FaceMapper|\PHPUnit\Framework\MockObject\MockObject */
	private $faceMapper;
	/** @var FileController */
	private $controller;

	public function setUp(): void {
		parent::setUp();

		$this->faceMapper = $this->createMock(FaceMapper::class);

		$settingsService = $this->createMock(SettingsService::class);
		$settingsService->method('getUserEnabled')->willReturn(true);

		$file = $this->createMock(File::class);
		$file->method('getId')->willReturn(42);
		$fileService = $this->createMock(FileService::class);
		$fileService->method('getFileByPath')->willReturn($file);

		$image = new Image();
		$image->setId(7);
		$image->setIsProcessed(true);
		$imageMapper = $this->createMock(ImageMapper::class);
		$imageMapper->method('findFromFile')->willReturn($image);

		$clusterMapper = $this->createMock(ClusterMapper::class);
		$clusterMapper->method('find')->willReturnCallback(function (string $userId, int $clusterId): Cluster {
			$cluster = new Cluster();
			$cluster->setId($clusterId);
			$cluster->setIsVisible(true);
			return $cluster;
		});

		$this->controller = new FileController(
			'facerecognition',
			$this->createMock(IRequest::class),
			$imageMapper,
			$clusterMapper,
			$this->createMock(PersonMapper::class),
			$this->faceMapper,
			$fileService,
			$settingsService,
			$this->createMock(UrlService::class),
			$this->createMock(\OCA\FaceRecognition\Service\SharedFacesService::class),
			self::USER
		);
	}

	private function makeFace(int $id, ?int $clusterId, ?string $manualState = null): Face {
		$face = new Face();
		$face->setId($id);
		$face->setCluster($clusterId);
		$face->setManualState($manualState);
		return $face;
	}

	/**
	 * @return array the answer for a photo with these faces
	 */
	private function peopleOf(array $faces): array {
		$this->faceMapper->method('findFromFile')->willReturn($faces);
		return $this->controller->getPersonsFromPath('/photo.jpg')->getData();
	}

	private function faceIdsOf(array $answer): array {
		return array_column($answer['persons'], 'face_id');
	}

	public function testAFaceWithoutAClusterMeansThePhotoIsNotReadyYet(): void {
		$answer = $this->peopleOf([$this->makeFace(1, 3), $this->makeFace(2, null)]);

		$this->assertFalse($answer['is_processed']);
	}

	/**
	 * @dataProvider waitingStates
	 */
	public function testAMarkingThatWaitsForItsSearchDoesNotHoldThePhotoBack(string $state): void {
		$answer = $this->peopleOf([$this->makeFace(1, null, $state), $this->makeFace(2, 3)]);

		$this->assertTrue($answer['is_processed']);
		$this->assertSame([2], $this->faceIdsOf($answer));
	}

	public function waitingStates(): array {
		return [
			'the search did not run yet' => [Face::MANUAL_STATE_PENDING],
			'the search could not run'   => [Face::MANUAL_STATE_FAILED],
		];
	}

	public function testAMarkingWithANameIsShownWhileItWaits(): void {
		$answer = $this->peopleOf([$this->makeFace(1, 3, Face::MANUAL_STATE_PENDING)]);

		$this->assertTrue($answer['is_processed']);
		$this->assertSame([1], $this->faceIdsOf($answer));
	}

	public function testAMarkingWithoutAFaceWaitsForItsClusterLikeAnyFace(): void {
		$answer = $this->peopleOf([$this->makeFace(1, null, Face::MANUAL_STATE_NO_FACE)]);

		$this->assertFalse($answer['is_processed']);
	}
}
