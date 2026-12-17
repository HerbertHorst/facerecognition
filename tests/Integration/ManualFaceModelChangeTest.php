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
namespace OCA\FaceRecognition\Tests\Integration;

use OC\Files\View;

use Symfony\Component\Console\Input\ArrayInput;
use Symfony\Component\Console\Output\BufferedOutput;

use OCA\FaceRecognition\Command\MigrateCommand;

use OCA\FaceRecognition\Db\Face;
use OCA\FaceRecognition\Db\FaceMapper;
use OCA\FaceRecognition\Db\Image;
use OCA\FaceRecognition\Db\ImageMapper;
use OCA\FaceRecognition\Helper\ImageMeta;

use OCA\FaceRecognition\Model\DlibHogModel\DlibHogModel;

use OCA\FaceRecognition\Service\FileService;

/**
 * face:migrate carries the faces of another model over to the current one,
 * by describing each of them again. What the user put there by hand has to
 * arrive as that: a face carried over as one of the analysis is replaced by
 * the next analysis of the photo, and a box without a face has nothing the
 * model could describe.
 *
 * @group DB
 */
class ManualFaceModelChangeTest extends ManualFaceIntegrationTestCase {

	/** The model the faces are migrated from; the current one is MODEL_ID. */
	private const OLD_MODEL_ID = DlibHogModel::FACE_MODEL_ID;

	/** @return Image the image of lenna.jpg in the old model, never seen by the current one */
	private function photoOfTheOldModel(): Image {
		$this->loginAsUser($this->user->getUID());
		$view = new View('/' . $this->user->getUID() . '/files');
		$view->file_put_contents('lenna.jpg', $this->lenna());

		$image = new Image();
		$image->setUser($this->user->getUID());
		$image->setFile($view->getFileInfo('lenna.jpg')->getId());
		$image->setModel(self::OLD_MODEL_ID);
		$image->setIsProcessed(true);
		$image = $this->container->query(ImageMapper::class)->insert($image);
		// What the photo was like when the old model analyzed it: the same
		// as now. face:migrate only takes photos that did not change since.
		$size = getimagesizefromstring($this->lenna());
		$this->container->query(ImageMapper::class)->setMeta($image->getId(),
			new ImageMeta($size[0], $size[1], strlen($this->lenna()), 1, true));
		return $image;
	}

	/** A face in the place of the one of lenna.jpg, moved a little to tell them apart. */
	private function faceAt(int $imageId, int $shift, bool $manual, ?string $state): Face {
		$faceMapper = $this->container->query(FaceMapper::class);
		$box = self::LENNA_FACE;
		$face = Face::fromModel($imageId, [
			'left' => $box['x'] + $shift, 'right' => $box['x'] + $shift + $box['width'],
			'top' => $box['y'], 'bottom' => $box['y'] + $box['height'],
			'detection_confidence' => 1.0,
			'landmarks' => [],
			'descriptor' => self::descriptor(0.0),
		]);
		if ($manual) {
			$face->isManual = true;
			$face->manualState = $state;
			$face->boxAdjusted = is_null($state) ? null : false;
		}
		return $faceMapper->insertFace($face);
	}

	/** @return array<int, array> the rows of the faces of the file in the current model, by their x */
	private function migratedByX(int $fileId): array {
		$rows = [];
		foreach ($this->container->query(FaceMapper::class)->findFromFile($this->user->getUID(), self::MODEL_ID, $fileId) as $face) {
			$row = $this->row($face->getId());
			$rows[$row['x']] = $row;
		}
		return $rows;
	}

	public function testWhatTheUserPutThereArrivesAsThat() {
		$old = $this->photoOfTheOldModel();
		$x = self::LENNA_FACE['x'];

		$this->faceAt($old->getId(), 0, false, null);
		$this->faceAt($old->getId(), 1, true, null);
		$this->faceAt($old->getId(), 2, true, Face::MANUAL_STATE_FOUND);
		$this->faceAt($old->getId(), 3, true, Face::MANUAL_STATE_CONFIRMED);
		$waiting = $this->insertMarking($old->getId(), 5, 5, 30, 30);
		$empty = $this->insertMarking($old->getId(), 115, 5, 30, 30);
		$this->container->query(FaceMapper::class)->markManualFaceNotGroupable($empty->getId());
		$failed = $this->insertMarking($old->getId(), 60, 115, 30, 30);
		$this->container->query(FaceMapper::class)->markManualFaceFailed($failed->getId());

		// The service is shared by the tests, and keeps the user of the last
		// one that set up its files.
		$this->container->query(FileService::class)->setupFS($this->user->getUID());

		$output = new BufferedOutput();
		$status = $this->container->query(MigrateCommand::class)->run(new ArrayInput([
			'--model_id' => (string) self::OLD_MODEL_ID,
			'--user_id' => $this->user->getUID(),
		]), $output);
		$this->assertEquals(0, $status, $output->fetch());

		$migrated = $this->migratedByX($old->getFile());
		$this->assertCount(7, $migrated);

		// A face of the analysis stays one, described by the current model.
		$this->assertFalse($migrated[$x]['is_manual']);
		$this->assertNull($migrated[$x]['manual_state']);
		$this->assertCount(128, $migrated[$x]['descriptor']);

		// A face the user moved, and the markings that have their face, are
		// described again and stay what the user put there.
		$this->assertTrue($migrated[$x + 1]['is_manual']);
		$this->assertNull($migrated[$x + 1]['manual_state']);
		$this->assertCount(128, $migrated[$x + 1]['descriptor']);
		$this->assertTrue($migrated[$x + 2]['is_manual']);
		$this->assertEquals(Face::MANUAL_STATE_FOUND, $migrated[$x + 2]['manual_state']);
		$this->assertCount(128, $migrated[$x + 2]['descriptor']);
		$this->assertTrue($migrated[$x + 3]['is_manual']);
		$this->assertEquals(Face::MANUAL_STATE_CONFIRMED, $migrated[$x + 3]['manual_state']);

		// A marking without a face is carried over as the box it is, and waits
		// for its search with the current model, whatever the old one made of it.
		foreach ([5 => 5, 115 => 5, 60 => 115] as $markingX => $markingY) {
			$marking = $migrated[$markingX];
			$this->assertTrue($marking['is_manual']);
			$this->assertEquals(Face::MANUAL_STATE_PENDING, $marking['manual_state']);
			$this->assertEquals([], $marking['descriptor']);
			$this->assertEquals([$markingX, $markingY, 30, 30], [$marking['x'], $marking['y'], $marking['width'], $marking['height']]);
		}
	}
}
