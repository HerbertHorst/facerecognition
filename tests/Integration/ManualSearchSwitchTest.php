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

use OCA\FaceRecognition\Db\Face;
use OCA\FaceRecognition\Db\ManualRegion;
use OCA\FaceRecognition\Db\ManualRegionMapper;

use OCA\FaceRecognition\Service\SettingsService;

/**
 * The search of what the user marks is something the administrator switches
 * on. Without it, which is how the app is installed, a marking is what the
 * user drew and nothing more: a box on the photo with a name. It never
 * reaches the model, and it is never compared with another face.
 *
 * @group DB
 */
class ManualSearchSwitchTest extends ManualFaceIntegrationTestCase {

	public function setUp(): void {
		parent::setUp();
		$this->setAppValue(SettingsService::MANUAL_SEARCH_ENABLED_KEY, 'false');
	}

	private function switchOn(): void {
		$this->setAppValue(SettingsService::MANUAL_SEARCH_ENABLED_KEY, 'true');
	}

	public function testTheSearchIsOffUnlessItIsSwitchedOn() {
		$this->config->deleteAppValue('facerecognition', SettingsService::MANUAL_SEARCH_ENABLED_KEY);

		$this->assertFalse($this->container->query(SettingsService::class)->getManualSearchEnabled());
	}

	/**
	 * The tasks run, as they do on every run of the background job, and
	 * leave the markings and the regions as they are. A named marking stays
	 * with its person, an unnamed one stays without a group, and neither is
	 * a face the clustering compares or gives a group of its own.
	 */
	public function testWithoutTheSearchAMarkingStaysWhatTheUserDrew() {
		$regionMapper = $this->container->query(ManualRegionMapper::class);
		$image = $this->upload('lenna.jpg', $this->lenna());

		// Both are drawn around the face of the photo, where a search would find it.
		$named = $this->insertMarking($image->getId(), 30, 40, 110, 110, $this->clusterOf('Anna'));
		$unnamed = $this->insertMarking($image->getId(), 32, 42, 110, 110);
		// A region queued while the search was still on.
		$region = $regionMapper->enqueue($image->getId(), 0, 0, 158, 158);

		$this->runDescriptorTask();
		$this->runRegionTask();
		$this->runClustering();

		$row = $this->row($named->getId());
		$this->assertEquals(Face::MANUAL_STATE_PENDING, $row['manual_state']);
		$this->assertEquals([], $row['descriptor']);
		$this->assertEquals([30, 40, 110, 110], [$row['x'], $row['y'], $row['width'], $row['height']]);
		$this->assertEquals('Anna', $this->nameOfCluster($row['cluster']));

		$row = $this->row($unnamed->getId());
		$this->assertEquals(Face::MANUAL_STATE_PENDING, $row['manual_state']);
		$this->assertEquals([], $row['descriptor']);
		$this->assertNull($row['cluster']);

		$this->assertEquals([$named->getId(), $unnamed->getId()], $this->faceIdsOf($image->getId()), 'Nothing was found, and nothing merged');
		$regions = $regionMapper->findByImage($image->getId());
		$this->assertCount(1, $regions);
		$this->assertEquals($region->getId(), $regions[0]->getId());
		$this->assertEquals(ManualRegion::STATE_PENDING, $regions[0]->getState());
	}

	/**
	 * What was marked while the search was off is searched once it is
	 * switched on: nothing has to be marked again.
	 */
	public function testSwitchingTheSearchOnSearchesWhatWasMarkedBefore() {
		$image = $this->upload('lenna.jpg', $this->lenna());
		$marking = $this->insertMarking($image->getId(), 10, 10, 138, 138, $this->clusterOf('Anna'));

		$this->runDescriptorTask();
		$this->assertEquals(Face::MANUAL_STATE_PENDING, $this->row($marking->getId())['manual_state']);

		$this->switchOn();
		$this->runDescriptorTask();

		$row = $this->row($marking->getId());
		$this->assertEquals(Face::MANUAL_STATE_FOUND, $row['manual_state']);
		$this->assertNotEmpty($row['descriptor']);
		$this->assertEquals('Anna', $this->nameOfCluster($row['cluster']));
	}

	/**
	 * The analysis of the photo is not the search of the markings: a face it
	 * finds by itself is one of its own, also where the user had marked it.
	 * The marking then carries what the analysis found, and its name.
	 */
	public function testTheAnalysisStillTakesOverAMarkingOfAFaceItFinds() {
		$image = $this->upload('lenna.jpg', $this->lenna());
		$face = self::LENNA_FACE;
		$marking = $this->insertMarking($image->getId(), $face['x'], $face['y'], $face['width'], $face['height'], $this->clusterOf('Anna'));

		$this->analyze(false);

		$row = $this->row($marking->getId());
		$this->assertEquals([$marking->getId()], $this->faceIdsOf($image->getId()));
		$this->assertEquals(Face::MANUAL_STATE_CONFIRMED, $row['manual_state']);
		$this->assertNotEmpty($row['descriptor']);
		$this->assertEquals('Anna', $this->nameOfCluster($row['cluster']));
	}
}
