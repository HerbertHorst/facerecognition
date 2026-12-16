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

use OCP\IDBConnection;
use OCP\Migration\IOutput;

use OCA\FaceRecognition\Db\ClusterMapper;
use OCA\FaceRecognition\Db\FaceMapper;
use OCA\FaceRecognition\Db\Image;
use OCA\FaceRecognition\Db\ImageMapper;
use OCA\FaceRecognition\Db\ManualRegionMapper;
use OCA\FaceRecognition\Db\PersonMapper;
use OCA\FaceRecognition\Migration\Version0998Date20261217000000;
use OCA\FaceRecognition\Service\FaceManagementService;
use OCA\FaceRecognition\Service\RegroupService;
use OCA\FaceRecognition\Service\SettingsService;

/**
 * What the user decided survives what used to delete it: a change of the
 * clustering settings, hiding a person, and analyzing a photo again. And the
 * scopes that do delete names delete exactly what they say.
 *
 * The photos are analyzed for real, with the model, so that what is tested is
 * what the background job does.
 *
 * @group DB
 */
class DecisionsSurviveTest extends ManualFaceIntegrationTestCase {

	/** @var Image[] */
	private $photos = [];

	/** @var int Cluster the faces of the photos ended up in, named Anna */
	private $annaCluster;

	/**
	 * Two photos of the same face, analyzed and grouped, and the cluster
	 * named Anna the way the user names it: as a whole.
	 */
	private function annaOnTwoPhotos(): void {
		$this->photos[] = $this->upload('anna-1.jpg', $this->lennaScaled(2));
		$this->photos[] = $this->upload('anna-2.jpg', $this->lennaScaled(3));
		$this->analyze(false);
		$this->runClustering();

		$clusters = $this->clustersOf($this->photos);
		$this->assertCount(1, array_unique($clusters), 'Both faces must be in one cluster to start with');
		$this->annaCluster = $clusters[0];

		$person = $this->persons()->findOrCreateByName($this->uid(), 'Anna');
		$this->clusters()->setPerson($this->annaCluster, $person->getId());
	}

	public function testHidingAPersonKeepsTheName(): void {
		$this->annaOnTwoPhotos();

		$this->clusters()->setVisibility($this->annaCluster, false);

		$cluster = $this->clusters()->find($this->uid(), $this->annaCluster);
		$this->assertFalse($cluster->getIsVisible());
		$this->assertSame('Anna', $this->nameOfCluster($this->annaCluster), 'Hiding keeps the person on the cluster');
		$this->assertSame([], $this->listedNames(), 'A hidden person is not listed');
		$this->assertSame([$this->annaCluster], array_map(function ($c) { return $c->getId(); },
			$this->clusters()->findIgnored($this->uid(), self::MODEL_ID)), 'A hidden named cluster is among the ignored ones');
		$this->assertSame([], $this->faces()->findFromPerson($this->uid(), 'Anna', self::MODEL_ID), 'Its faces are not shown');

		// A run of the clustering does not take the name away either.
		$this->runClustering();
		$this->assertSame('Anna', $this->nameOfCluster($this->annaCluster));

		$this->clusters()->setVisibility($this->annaCluster, true);
		$this->assertSame(['Anna'], $this->listedNames(), 'Showing it again brings the person back as it was');
	}

	public function testChangingTheClusteringSettingsKeepsNamesAndRegroupsTheRest(): void {
		$this->annaOnTwoPhotos();

		// A third photo of her, that a stricter setting had put in a cluster
		// of its own, which nobody named.
		$third = $this->upload('anna-3.jpg', $this->lennaScaled(4));
		$this->analyze(false);
		$faceId = $this->faceIdsOf($third->getId())[0];
		$loose = $this->clusters()->create($this->uid(), self::MODEL_ID);
		$this->clusters()->attachFaces([$faceId], $loose);

		// A run without anything to regroup leaves it there: only the faces
		// without a cluster are grouped.
		$this->runClustering();
		$this->assertSame($loose, $this->row($faceId)['cluster']);

		// What the settings controller does for every account.
		$this->regroup()->scheduleRegroup($this->uid(), RegroupService::KEEP_NAMED);
		$this->runClustering();

		$this->assertSame(['Anna'], $this->listedNames());
		$this->assertSame([$this->annaCluster, $this->annaCluster], $this->clustersOf($this->photos), 'The named faces did not move');
		$this->assertSame($this->annaCluster, $this->row($faceId)['cluster'], 'The unnamed face was grouped again, and joined Anna');
		$this->assertNull($this->settings()->getRegroupScope($this->uid()), 'The regrouping is done once');
	}

	public function testTheFlagOfBeforeTheScopesKeepsTheNames(): void {
		$this->annaOnTwoPhotos();

		// What a settings change left behind before this version.
		$this->container->query('OCP\IConfig')->setUserValue($this->uid(), 'facerecognition', SettingsService::USER_RECREATE_CLUSTERS_KEY, 'true');
		$this->assertSame(RegroupService::KEEP_NAMED, $this->settings()->getRegroupScope($this->uid()));

		$this->runClustering();
		$this->assertSame(['Anna'], $this->listedNames());
	}

	public function testKeepingWhatWasSetByHandLosesTheNamesOfWholeClusters(): void {
		$this->annaOnTwoPhotos();

		// One face named on its own: the user said this one is Bert.
		$bertFace = $this->faceIdsOf($this->photos[1]->getId())[0];
		$bert = $this->persons()->findOrCreateByName($this->uid(), 'Bert');
		$bertCluster = $this->clusters()->detachFace($this->annaCluster, $bertFace, $bert->getId())->getId();
		$this->assertTrue($this->row($bertFace)['is_manual']);
		$this->assertFalse((bool) $this->row($bertFace)['is_detached']);

		$cost = $this->regroup()->describe($this->uid(), RegroupService::KEEP_MANUAL);
		$this->assertSame(['persons' => 2, 'personsKept' => 1, 'personsLost' => 1, 'manualFaces' => 1], $cost);

		$this->regroup()->regroup($this->uid(), RegroupService::KEEP_MANUAL);
		$this->runClustering();

		$this->assertSame(['Bert'], $this->listedNames(), 'Only the person set by hand is left');
		$this->assertSame($bertCluster, $this->row($bertFace)['cluster']);
		$annaFace = $this->faceIdsOf($this->photos[0]->getId())[0];
		$this->assertNotNull($this->row($annaFace)['cluster'], 'The other face is grouped again');
		$this->assertNull($this->nameOfCluster($this->row($annaFace)['cluster']), 'without its name');
	}

	public function testKeepingNothingLeavesOnlyWhatTheAnalysisFound(): void {
		$this->annaOnTwoPhotos();
		$black = $this->upload('black.jpg', $this->black());
		$this->analyze(false);

		// Every kind of decision: a face taken out, a hidden cluster, a marking.
		$detachedFace = $this->faceIdsOf($this->photos[1]->getId())[0];
		$this->clusters()->detachFace($this->annaCluster, $detachedFace, null);
		$marking = $this->insertMarking($black->getId(), 10, 10, 40, 40);
		$this->container->query(ManualRegionMapper::class)->enqueue($black->getId(), 0, 0, 60, 60);
		$this->clusters()->setVisibility($this->annaCluster, false);

		$this->assertSame(1, $this->regroup()->describe($this->uid(), RegroupService::KEEP_NONE)['persons']);

		$this->regroup()->regroup($this->uid(), RegroupService::KEEP_NONE);

		$this->assertNull($this->row($marking->getId()), 'The marking is deleted');
		$this->assertSame([], $this->container->query(ManualRegionMapper::class)->findByImage($black->getId()), 'The marked region is deleted');
		foreach ($this->photos as $photo) {
			$faceIds = $this->faceIdsOf($photo->getId());
			$this->assertCount(1, $faceIds, 'The face the analysis found stays');
			$row = $this->row($faceIds[0]);
			$this->assertFalse($row['is_manual']);
			$this->assertFalse((bool) $row['is_detached']);
			$this->assertTrue($row['is_groupable']);
			$this->assertNull($row['cluster']);
		}
		$this->assertSame(0, $this->persons()->countAllPersons($this->uid()));
		$this->assertSame([], $this->clusters()->findAll($this->uid(), self::MODEL_ID));

		$this->runClustering();
		$this->assertSame(1, count(array_unique($this->clustersOf($this->photos))), 'and they are grouped again, together');
	}

	public function testAnalyzingAgainWithSmallerImagesKeepsTheNamedFacesItMisses(): void {
		$this->annaOnTwoPhotos();
		$before = [];
		foreach ($this->photos as $photo) {
			$before[] = $this->faceIdsOf($photo->getId());
		}

		// So small that the face can not be found any more, which is how a
		// change of the size of the images used to lose the named faces.
		$this->setAppValue('max_image_area', (string) (40 * 40));
		$this->container->query(FaceManagementService::class)->resetRefined($this->user);
		$this->analyze(false);

		foreach ($this->photos as $i => $photo) {
			$this->assertSame($before[$i], $this->faceIdsOf($photo->getId()), 'The named face is kept, and nothing is added');
			$this->assertSame($this->annaCluster, $this->row($before[$i][0])['cluster']);
		}
		$this->assertSame(['Anna'], $this->listedNames());
	}

	public function testAnalyzingAgainReplacesANamedFaceThatIsFoundAgain(): void {
		$this->annaOnTwoPhotos();
		$old = $this->faceIdsOf($this->photos[0]->getId())[0];

		$this->container->query(FaceManagementService::class)->resetRefined($this->user);
		$this->analyze(false);

		$this->assertNull($this->row($old), 'The face found again is replaced by the new one');
		$new = $this->faceIdsOf($this->photos[0]->getId());
		$this->assertCount(1, $new);
		$this->assertSame($this->annaCluster, $this->row($new[0])['cluster'], 'which takes its cluster');
		$this->assertSame(['Anna'], $this->listedNames());
	}

	public function testAnalyzingAgainKeepsAFaceTakenOut(): void {
		$this->annaOnTwoPhotos();
		$faceId = $this->faceIdsOf($this->photos[0]->getId())[0];

		$this->clusters()->detachFace($this->annaCluster, $faceId, null);
		$row = $this->row($faceId);
		$this->assertTrue($row['is_manual'], 'Taking a face out is a decision about that face');
		$this->assertTrue((bool) $row['is_detached']);
		$this->assertFalse($row['is_groupable']);

		$this->container->query(FaceManagementService::class)->resetRefined($this->user);
		$this->analyze(false);
		$this->runClustering();

		$row = $this->row($faceId);
		$this->assertNotNull($row, 'The face taken out is still there');
		$this->assertTrue((bool) $row['is_detached']);
		$this->assertNotSame($this->annaCluster, $row['cluster'], 'and still not Anna');
		$this->assertCount(1, $this->faceIdsOf($this->photos[0]->getId()), 'with no second face in its place');
	}

	public function testTheFastPassDoesNotReplaceANamedFace(): void {
		$this->annaOnTwoPhotos();
		$faceId = $this->faceIdsOf($this->photos[0]->getId())[0];

		// An image taken again from the start, as after a reset of its error.
		$this->container->query(ImageMapper::class)->resetImage($this->photos[0]);
		$this->analyze(true);

		$this->assertSame([$faceId], $this->faceIdsOf($this->photos[0]->getId()), 'The named face stays, and no second face is added');
		$this->assertSame($this->annaCluster, $this->row($faceId)['cluster']);
	}

	public function testTheMigrationMarksTheFacesTakenOutBefore(): void {
		$this->annaOnTwoPhotos();
		$moved = $this->faceIdsOf($this->photos[0]->getId())[0];
		$detached = $this->faceIdsOf($this->photos[1]->getId())[0];

		// How taking out left them before: not groupable, and nothing else.
		$bertCluster = $this->clusterOf('Bert');
		$this->setColumns($moved, ['cluster' => $bertCluster, 'is_groupable' => false, 'is_manual' => false, 'is_detached' => false]);
		$alone = $this->clusters()->create($this->uid(), self::MODEL_ID);
		$this->setColumns($detached, ['cluster' => $alone, 'is_groupable' => false, 'is_manual' => false, 'is_detached' => false]);

		$migration = new Version0998Date20261217000000($this->container->query(IDBConnection::class));
		$migration->postSchemaChange($this->createMock(IOutput::class), function () {}, []);

		$this->assertTrue($this->row($moved)['is_manual']);
		$this->assertFalse((bool) $this->row($moved)['is_detached']);
		$this->assertTrue($this->row($detached)['is_manual']);
		$this->assertTrue((bool) $this->row($detached)['is_detached']);
	}

	public function testTheResetCommandKeepsTheNamesUnlessToldOtherwise(): void {
		$this->annaOnTwoPhotos();
		$service = $this->container->query(FaceManagementService::class);

		$this->assertSame(['accounts' => 1, 'persons' => 1, 'personsLost' => 0, 'manualFaces' => 0],
			$service->describeReset($this->user, 'clustering'));
		$this->assertSame(1, $service->describeReset($this->user, 'clustering', RegroupService::KEEP_MANUAL)['personsLost']);
		$this->assertSame(1, $service->describeReset($this->user, 'model')['personsLost']);
		$this->assertSame(1, $service->describeReset($this->user, 'all')['personsLost']);

		// Without --keep: nothing is taken now, the run does it and keeps Anna.
		$service->resetClusters($this->user);
		$this->assertSame([$this->annaCluster, $this->annaCluster], $this->clustersOf($this->photos));
		$this->assertSame(RegroupService::KEEP_NAMED, $this->settings()->getRegroupScope($this->uid()));
		$this->runClustering();
		$this->assertSame(['Anna'], $this->listedNames());

		$service->resetClusters($this->user, RegroupService::KEEP_NONE);
		$this->assertSame([], $this->listedNames(), '--keep=none deletes the names right away');
		$this->assertSame([null, null], $this->clustersOf($this->photos));
	}

	// --- Helpers ----------------------------------------------------------

	private function uid(): string {
		return $this->user->getUID();
	}

	/**
	 * @param Image[] $photos
	 * @return array<int|null> the cluster of the one face of each photo
	 */
	private function clustersOf(array $photos): array {
		$clusters = [];
		foreach ($photos as $photo) {
			$faceIds = $this->faceIdsOf($photo->getId());
			$this->assertCount(1, $faceIds);
			$clusters[] = $this->row($faceIds[0])['cluster'];
		}
		return $clusters;
	}

	/** @return string[] the names the user sees in the list of people */
	private function listedNames(): array {
		return array_map(function ($person) {
			return $person->getName();
		}, $this->persons()->findAll($this->uid(), self::MODEL_ID));
	}

	private function clusters(): ClusterMapper {
		return $this->container->query(ClusterMapper::class);
	}

	private function persons(): PersonMapper {
		return $this->container->query(PersonMapper::class);
	}

	private function faces(): FaceMapper {
		return $this->container->query(FaceMapper::class);
	}

	private function regroup(): RegroupService {
		return $this->container->query(RegroupService::class);
	}

	private function settings(): SettingsService {
		return $this->container->query(SettingsService::class);
	}
}
