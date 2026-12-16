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
namespace OCA\FaceRecognition\BackgroundJob\Tasks;

use OCP\ITempManager;

use OCA\FaceRecognition\Db\Face;
use OCA\FaceRecognition\Db\FaceMapper;
use OCA\FaceRecognition\Db\ManualRegionMapper;

use OCA\FaceRecognition\Helper\FaceParticipation;

use OCA\FaceRecognition\Model\IModel;
use OCA\FaceRecognition\Model\ModelManager;

use OCA\FaceRecognition\Service\FileService;
use OCA\FaceRecognition\Service\ManualFaceService;
use OCA\FaceRecognition\Service\SettingsService;

/**
 * Task that searches the regions the user marked for faces again, and creates
 * every face it finds there, not only the biggest one: a region is drawn around
 * a group of faces that the analysis of the whole photo saw too small.
 *
 * The faces are created with what the detection gives them, and left for the
 * clustering to place like the ones of the analysis. The ones that are too
 * small or too uncertain are created as well, so that they are on the photo and
 * can be named by hand; the clustering leaves them out, and the region counts
 * them, so the user can tell why.
 *
 * A region that fails is recorded as failed, and it is not tried again (see
 * ManualSearchTask). The reason is recorded with it when it is about the
 * photo or the region, which the user can do something about; what goes wrong
 * inside the server stays in the log, and the user is only told that it did.
 */
class ManualRegionTask extends ManualSearchTask {

	/**
	 * Margin kept around a region, in pixels of the original photo, on every
	 * side. A region already holds its faces with what is around them, so the
	 * margin of a single marking, proportional to its size, would only spend
	 * the area the model can take: a region of 1000x650 would grow to 2.1
	 * megapixels, which with 2 GB for the model is already scaled down again.
	 * With a fixed margin its share shrinks as the region grows.
	 */
	public const REGION_MARGIN = 64;

	/**
	 * What the user is told when a search could not run for a reason that is
	 * inside the server. The reason itself may name hosts, paths or tables.
	 */
	public const INTERNAL_FAILURE = 'the search could not run, the administrator finds the reason in the log of the server';

	/** @var FaceMapper */
	private $faceMapper;

	/** @var ManualRegionMapper */
	private $regionMapper;

	public function __construct(FaceMapper         $faceMapper,
	                            ManualRegionMapper $regionMapper,
	                            FileService        $fileService,
	                            SettingsService    $settingsService,
	                            ModelManager       $modelManager,
	                            ITempManager       $tempManager)
	{
		parent::__construct($fileService, $settingsService, $modelManager, $tempManager);

		$this->faceMapper   = $faceMapper;
		$this->regionMapper = $regionMapper;
	}

	/**
	 * @inheritdoc
	 */
	public function description() {
		return "Search the regions marked by hand for faces";
	}

	protected function subject(): string {
		return 'region';
	}

	/**
	 * The regions of photos that are gone go, whether the search is on or not.
	 */
	protected function tidyUp(): void {
		$orphaned = $this->regionMapper->deleteOrphaned();
		if ($orphaned > 0) {
			$this->log('Deleted ' . $orphaned . ' region(s) of photos that are gone');
		}
	}

	protected function findPending(string $userId, int $modelId): array {
		return $this->regionMapper->findPending($userId, $modelId);
	}

	/**
	 * Searches a single region, creates the faces it finds, and records the
	 * result on the region.
	 *
	 * @param array<string, mixed> $row id, image, file, x, y, width, height
	 */
	protected function search(IModel $model, string $userId, array $row): void {
		$regionId = (int) $row['id'];
		$imageId = (int) $row['image'];

		$detections = $this->detector->detect($model, $userId, (int) $row['file'], [
			'x'      => (int) $row['x'],
			'y'      => (int) $row['y'],
			'width'  => (int) $row['width'],
			'height' => (int) $row['height'],
		], self::REGION_MARGIN, self::REGION_MARGIN);

		$minFaceSize = $this->settingsService->getMinimumFaceSize();
		$minConfidence = $this->settingsService->getMinimumConfidence();

		$onPhoto = $this->faceMapper->findByImage($imageId);
		$found = 0;
		$tooSmall = 0;
		$lowConfidence = 0;
		foreach ($detections as $detected) {
			if (empty($detected['descriptor'])) {
				continue;
			}
			// A find in the place of a face the photo already has is that same
			// face, found again, and it is left as it is.
			if (!is_null(ManualFaceService::sameFace($detected, $onPhoto))) {
				continue;
			}

			$onPhoto[] = $this->faceMapper->insertFace(Face::foundInRegion($imageId, $detected));
			$found++;

			$reason = FaceParticipation::qualityReason($detected['width'], $detected['height'],
				$detected['confidence'], $minFaceSize, $minConfidence);
			if ($reason === FaceParticipation::REASON_TOO_SMALL) {
				$tooSmall++;
			} elseif ($reason === FaceParticipation::REASON_LOW_CONFIDENCE) {
				$lowConfidence++;
			}
		}

		$this->regionMapper->markDone($regionId, $found, $tooSmall, $lowConfidence);
		$this->log('Region ' . $regionId . ': ' . $found . ' new face(s), of them ' . $tooSmall . ' too small and ' . $lowConfidence . ' below the minimum confidence');
	}

	protected function recordUnusable(array $row, string $reason): void {
		$this->regionMapper->markFailed((int) $row['id'], $reason);
	}

	protected function recordFailure(array $row): void {
		$this->regionMapper->markFailed((int) $row['id'], self::INTERNAL_FAILURE);
	}
}
