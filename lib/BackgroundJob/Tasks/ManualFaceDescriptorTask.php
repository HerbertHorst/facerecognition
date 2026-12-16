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

use OCA\FaceRecognition\Db\FaceMapper;

use OCA\FaceRecognition\Helper\FaceRect;

use OCA\FaceRecognition\Model\IModel;
use OCA\FaceRecognition\Model\ModelManager;

use OCA\FaceRecognition\Service\FileService;
use OCA\FaceRecognition\Service\ManualFaceService;
use OCA\FaceRecognition\Service\SettingsService;

/**
 * Task that searches the faces the user marked by hand for a descriptor. A
 * manual face carries no model descriptor, so it cannot participate in
 * clustering on its own. For each marking that waits for it, this task crops
 * the marked region from the original photo and runs face detection on just
 * that crop (see ManualFaceDetector).
 *
 * If a face is found, the marking takes its descriptor, its box and the
 * confidence the detector gave it, and from then on the clustering treats it
 * like any other face, minimums included. If that face is on the photo
 * already, found by the analysis or marked before, the marking is merged into
 * it instead (see ManualFaceService::mergeMarking()), so the user does not see
 * the same face twice. If no face can be detected on the marked region, only
 * in the margin around it, or none at all, the face is simply excluded from
 * clustering: it stays pinned to its person, if it has one. No fallback
 * descriptor is fabricated.
 *
 * A marking on a photo that cannot be read is recorded as having no face. One
 * whose search could not run for another reason is recorded as failed, which
 * is shown as such and can be asked for again (see ManualSearchTask).
 */
class ManualFaceDescriptorTask extends ManualSearchTask {

	/**
	 * Extra context kept around the user rectangle before detection, as a
	 * fraction of the rectangle size. Detectors work better with some margin.
	 */
	private const CROP_MARGIN = 0.4;

	/** @var FaceMapper */
	private $faceMapper;

	/** @var ManualFaceService */
	private $manualFaces;

	public function __construct(FaceMapper        $faceMapper,
	                            FileService       $fileService,
	                            SettingsService   $settingsService,
	                            ModelManager      $modelManager,
	                            ITempManager      $tempManager,
	                            ManualFaceService $manualFaces)
	{
		parent::__construct($fileService, $settingsService, $modelManager, $tempManager);

		$this->faceMapper  = $faceMapper;
		$this->manualFaces = $manualFaces;
	}

	/**
	 * @inheritdoc
	 */
	public function description() {
		return "Compute descriptors for the faces marked by hand";
	}

	protected function subject(): string {
		return 'marking';
	}

	protected function findPending(string $userId, int $modelId): array {
		return $this->faceMapper->findManualFacesPendingDescriptor($userId, $modelId);
	}

	/**
	 * Computes and stores the descriptor of a marking, or excludes it from
	 * clustering if no face is found.
	 *
	 * @param array<string, mixed> $row id, image, cluster, file, x, y, width, height
	 */
	protected function search(IModel $model, string $userId, array $row): void {
		$faceId = (int) $row['id'];
		$drawn = [
			'x'      => (int) $row['x'],
			'y'      => (int) $row['y'],
			'width'  => (int) $row['width'],
			'height' => (int) $row['height'],
		];

		$faces = $this->detector->detect($model, $userId, (int) $row['file'], $drawn,
			(int) round($drawn['width'] * self::CROP_MARGIN),
			(int) round($drawn['height'] * self::CROP_MARGIN),
			min($drawn['width'], $drawn['height']));

		$best = self::pickMarkedFace($drawn, $faces);
		if (is_null($best) || empty($best['descriptor'])) {
			$this->log('Marking ' . $faceId . ': ' . (count($faces) === 0
				? 'no face detected in the marked region'
				: 'the faces detected are in the margin around the marked region, or have no descriptor')
				. ', excluding it from clustering');
			$this->faceMapper->markManualFaceNotGroupable($faceId);
			return;
		}

		if ($this->mergeIntoSameFace($userId, $row, $best)) {
			return;
		}

		// The box is replaced with the one the descriptor was actually
		// computed from, so that what the frontend shows is what the
		// clustering compares. The face picked touches the drawn box, but a
		// loose or misplaced box may overlap it only a little; when the two
		// do not overlap like two finds of the same face, the user is told
		// the box moved.
		$boxAdjusted = FaceRect::overlapPercent(FaceRect::edges($drawn), FaceRect::edges($best))
			< FaceRect::SAME_FACE_MIN_OVERLAP;

		$this->faceMapper->setManualFaceDescriptor(
			$faceId, $best['descriptor'],
			$best['x'], $best['y'], $best['width'], $best['height'],
			$best['confidence'], $boxAdjusted
		);
		$this->log('Marking ' . $faceId . ': descriptor computed with a confidence of ' . $best['confidence']);
	}

	/**
	 * A photo that cannot be read has no face to find either.
	 */
	protected function recordUnusable(array $row, string $reason): void {
		$this->faceMapper->markManualFaceNotGroupable((int) $row['id']);
	}

	protected function recordFailure(array $row): void {
		$this->faceMapper->markManualFaceFailed((int) $row['id']);
	}

	/**
	 * Merges the marking into the face the search found, if that face is on
	 * the photo already: found by the analysis, or marked before. A marking
	 * the user ignored is kept as it is.
	 *
	 * @param array<string, mixed> $row the marking: id, image, cluster
	 * @param array<string, mixed> $found the face the search found, in pixels of the photo
	 *
	 * @return bool whether the marking was merged, and is gone
	 */
	private function mergeIntoSameFace(string $userId, array $row, array $found): bool {
		$markingId = (int) $row['id'];
		$markingCluster = is_null($row['cluster']) ? null : (int) $row['cluster'];
		if ($this->manualFaces->isIgnored($userId, $markingCluster)) {
			return false;
		}

		// The marking itself is not one of the faces it could be: one that is
		// searched again is still where its last search put it.
		$others = array_filter($this->faceMapper->findComparableFacesOfImage((int) $row['image']),
			function ($face) use ($markingId): bool {
				return (int) $face->getId() !== $markingId;
			});

		$same = ManualFaceService::sameFace($found, $others);
		if (is_null($same)) {
			return false;
		}

		$tookName = $this->manualFaces->mergeMarking($userId, $markingId, $markingCluster, $same);
		$this->log('Marking ' . $markingId . ': the face it marks is face ' . $same->getId() . ', which was on the photo already; the marking is merged into it'
			. ($tookName ? ', and that face takes its name' : ''));
		return true;
	}

	/**
	 * The face the user marked, of the ones detected in the crop: the one
	 * that overlaps the drawn box the most. The biggest one would be wrong
	 * whenever a bigger face sits in the margin, and its descriptor would then
	 * be stored for the person of the marking. A face that does not touch the
	 * drawn box at all is only in the margin, and never the marked one, so if
	 * every face is like that, there is none.
	 *
	 * @param array{x: int, y: int, width: int, height: int} $drawn
	 * @param array<int, array<string, mixed>> $faces faces in pixels of the original photo
	 * @return array<string, mixed>|null the marked face, or null if none is on the drawn box
	 */
	public static function pickMarkedFace(array $drawn, array $faces): ?array {
		$drawnEdges = FaceRect::edges($drawn);
		$best = null;
		$bestOverlap = 0.0;
		foreach ($faces as $face) {
			$overlap = FaceRect::overlapPercent($drawnEdges, FaceRect::edges($face));
			if ($overlap > $bestOverlap) {
				$bestOverlap = $overlap;
				$best = $face;
			}
		}
		return $best;
	}
}
