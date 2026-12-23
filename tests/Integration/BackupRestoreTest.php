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

use OC\Files\View;

use OCA\FaceRecognition\BackgroundJob\Tasks\ImageMetaBackfillTask;
use OCA\FaceRecognition\BackgroundJob\Tasks\WaitlistTask;
use OCA\FaceRecognition\Command\ExportCommand;
use OCA\FaceRecognition\Command\ImportCommand;
use OCA\FaceRecognition\Controller\ClusterController;
use OCA\FaceRecognition\Db\ClusterMapper;
use OCA\FaceRecognition\Db\FaceMapper;
use OCA\FaceRecognition\Db\Image;
use OCA\FaceRecognition\Db\ImageMapper;
use OCA\FaceRecognition\Db\ImportMapper;
use OCA\FaceRecognition\Db\PersonMapper;
use OCA\FaceRecognition\Db\WaitlistMapper;
use OCA\FaceRecognition\Helper\ImageMeta;
use OCA\FaceRecognition\Service\BackupService;
use OCA\FaceRecognition\Service\FileService;
use OCA\FaceRecognition\Service\ImportService;
use OCA\FaceRecognition\Service\RegroupService;
use OCA\FaceRecognition\Service\SettingsService;
use OCA\FaceRecognition\Service\WaitlistService;
use Symfony\Component\Console\Input\ArrayInput;
use Symfony\Component\Console\Output\BufferedOutput;

/**
 * What a backup brings back, and what it never applies by itself: the
 * decisions of the user come back where the photo is still the same picture,
 * wait for the user where it changed, and never land on a photo of other
 * dimensions. What the user decided after the backup wins.
 *
 * The photos are analyzed for real, with the model, as the background job
 * does it.
 *
 * @group DB
 */
class BackupRestoreTest extends ManualFaceIntegrationTestCase {

	/** @var Image[] */
	private $photos = [];

	/** @var int */
	private $annaCluster;

	public function setUp(): void {
		parent::setUp();
		// The waitlist decides after the full analysis only when there is
		// one; these tests analyze in one pass.
		$this->setAppValue(SettingsService::REFINEMENT_ENABLED_KEY, 'false');

		// The bootstrap of the tests clears the hooks, which the events of
		// the files come from, and the trash bin is not set up.
		\OC::$server->get(\OC\Files\Node\HookConnector::class)->viewToNode();
		$trashbin = new \OCA\Files_Trashbin\AppInfo\Application();
		$trashbin->boot(new \OC\AppFramework\Bootstrap\BootContext(
			new \OC\AppFramework\DependencyInjection\DIContainer('', [], \OC::$server)));
		$this->loginAsUser($this->uid());
	}

	public function tearDown(): void {
		\OC_Hook::clear();
		\OC\Files\Filesystem::getLoader()->removeStorageWrapper('oc_trashbin');
		parent::tearDown();
	}

	// --- A backup after option 3 --------------------------------------------

	public function testABackupBringsBackWhatDeletingAllPersonsDeleted(): void {
		$this->annaOnTwoPhotos();

		// Bernd, set by hand on a third photo of the face.
		$bernd = $this->upload('bernd.jpg', $this->lennaScaled(4));
		$this->analyze(false);
		$berndFace = $this->faceIdsOf($bernd->getId())[0];
		$berndCluster = $this->namedCluster('Bernd');
		$this->faces()->placeFace($berndFace, $berndCluster, true);

		// Carla, a marking on a photo where the analysis finds nobody.
		$black = $this->upload('black.jpg', $this->black());
		$this->analyze(false);
		$this->assertSame([], $this->faceIdsOf($black->getId()));
		$carlaMarking = $this->insertMarking($black->getId(), 20, 20, 40, 40, $this->namedCluster('Carla'));

		// A face the user hid.
		$hiddenPhoto = $this->upload('hidden.jpg', $this->lennaScaled(5));
		$this->analyze(false);
		$hiddenFace = $this->faceIdsOf($hiddenPhoto->getId())[0];
		$hiddenCluster = $this->clusters()->create($this->uid(), self::MODEL_ID);
		$this->clusters()->attachFaces([$hiddenFace], $hiddenCluster);
		$this->clusters()->setVisibility($hiddenCluster, false);

		$backup = $this->export();
		$this->assertCount(5, $backup['entries']);
		$classes = array_count_values(array_column($backup['entries'], 'decision'));
		ksort($classes);
		$this->assertSame(['hidden' => 1, 'manual' => 2, 'named' => 2], $classes);

		// Option 3: everything goes.
		$this->regroup()->regroup($this->uid(), RegroupService::KEEP_NONE);
		$this->assertSame([], $this->listedNames());
		$this->assertNull($this->row($carlaMarking->getId()), 'The marking is gone with the rest');

		$importId = $this->import($backup, ImportService::SCOPE_ALL);

		$this->assertSame(['Anna', 'Bernd', 'Carla'], $this->listedNames());
		[$first, $second] = $this->clustersOf($this->photos);
		$this->assertSame($first, $second, 'The faces of one cluster come back in one cluster');
		$this->assertSame('Anna', $this->nameOfCluster($first));
		foreach ($this->photos as $photo) {
			$this->assertFalse((bool) $this->row($this->faceIdsOf($photo->getId())[0])['is_manual'],
				'A face of a named cluster does not come back as set by hand');
		}

		$berndRow = $this->row($berndFace);
		$this->assertSame('Bernd', $this->nameOfCluster($berndRow['cluster']));
		$this->assertTrue((bool) $berndRow['is_manual'], 'Set by hand stays set by hand');

		$markings = $this->faceIdsOf($black->getId());
		$this->assertCount(1, $markings, 'The marking is drawn again');
		$marking = $this->row($markings[0]);
		$this->assertSame('Carla', $this->nameOfCluster($marking['cluster']));
		$this->assertSame([20, 20, 40, 40], [(int) $marking['x'], (int) $marking['y'], (int) $marking['width'], (int) $marking['height']]);

		$hiddenRow = $this->row($hiddenFace);
		$this->assertNotNull($hiddenRow['cluster']);
		$this->assertFalse($this->clusters()->find($this->uid(), $hiddenRow['cluster'])->getIsVisible(), 'Hidden comes back hidden');

		$this->assertSame(array_fill_keys(WaitlistMapper::STATES, 0), $this->waitlist()->countByState($this->uid()));
		$import = $this->imports()->findLast($this->uid());
		$this->assertSame([$importId, 5, 0], [$import['id'], $import['applied'], $import['already']]);
		$this->assertNotNull($import['finished_at']);

		// The same file again changes nothing.
		$this->import($backup, ImportService::SCOPE_ALL);
		$again = $this->imports()->findLast($this->uid());
		$this->assertSame([0, 5], [$again['applied'], $again['already']]);
		$this->assertSame(['Anna', 'Bernd', 'Carla'], $this->listedNames());
		$this->assertCount(1, $this->faceIdsOf($black->getId()), 'No second marking');

		// And the clustering keeps it.
		$this->runClustering();
		$this->assertSame(['Anna', 'Bernd', 'Carla'], $this->listedNames());
		$this->assertSame([$first, $first], $this->clustersOf($this->photos));
	}

	public function testABackupOfAnotherServerFindsThePhotosByTheirPath(): void {
		$this->annaOnTwoPhotos();
		$backup = $this->export();
		// A new installation: another server id, and its file ids mean other files.
		$backup['header']['instance'] = 'another-server';
		foreach ($backup['entries'] as &$entry) {
			$entry['file']['id'] += 100000;
		}
		unset($entry);
		$this->regroup()->regroup($this->uid(), RegroupService::KEEP_NONE);
		$this->runClustering();

		$this->assertSame(['ready' => 2, 'waiting' => 0, 'review' => 0, 'unusable' => 0],
			$this->importer()->preview($this->uid(), $backup)['fit'][ImportService::SCOPE_ALL]);
		$this->import($backup, ImportService::SCOPE_ALL);
		[$first, $second] = $this->clustersOf($this->photos);
		$this->assertSame($first, $second);
		$this->assertSame('Anna', $this->nameOfCluster($first));
	}

	public function testAPhotoUploadedAgainIsFoundByItsPath(): void {
		$this->annaOnTwoPhotos();
		$backup = $this->export();
		// Deleted and uploaded again, with the same bytes: another file id.
		$file = $this->userFolder()->get('anna-1.jpg');
		$data = $file->getContent();
		$oldId = $file->getId();
		$file->delete();
		$this->photos[0] = $this->upload('anna-1.jpg', $data);
		$this->assertNotSame($oldId, $this->photos[0]->getFile());
		$this->analyze(false);
		$this->regroup()->regroup($this->uid(), RegroupService::KEEP_NONE);
		$this->runClustering();

		$this->assertSame(['ready' => 2, 'waiting' => 0, 'review' => 0, 'unusable' => 0],
			$this->importer()->preview($this->uid(), $backup)['fit'][ImportService::SCOPE_ALL],
			'The dialog says what the import does: the gone id is looked for by its path');
		$this->import($backup, ImportService::SCOPE_ALL);
		[$first, $second] = $this->clustersOf($this->photos);
		$this->assertSame($first, $second);
		$this->assertSame('Anna', $this->nameOfCluster($first));
	}

	public function testAPhotoMovedOnTheSameServerIsFoundByItsId(): void {
		$this->annaOnTwoPhotos();
		$backup = $this->export();
		$this->userFolder()->newFolder('Moved');
		$this->userFolder()->get('anna-1.jpg')->move($this->userFolder()->getPath() . '/Moved/anna-1.jpg');
		$this->regroup()->regroup($this->uid(), RegroupService::KEEP_NONE);
		$this->runClustering();

		$this->import($backup, ImportService::SCOPE_ALL);
		[$first, $second] = $this->clustersOf($this->photos);
		$this->assertSame($first, $second, 'Moving keeps the file id, and the bytes');
		$this->assertSame('Anna', $this->nameOfCluster($first));
	}

	public function testOnlyWhatWasSetByHand(): void {
		$this->annaOnTwoPhotos();
		$bernd = $this->upload('bernd.jpg', $this->lennaScaled(4));
		$this->analyze(false);
		$this->faces()->placeFace($this->faceIdsOf($bernd->getId())[0], $this->namedCluster('Bernd'), true);

		$backup = $this->export();
		$this->regroup()->regroup($this->uid(), RegroupService::KEEP_NONE);

		$preview = $this->importer()->preview($this->uid(), $backup);
		$this->assertSame([3, 1], [$preview['entries'], $preview['manual']]);
		$this->assertSame(['ready' => 1, 'waiting' => 0, 'review' => 0, 'unusable' => 0], $preview['fit'][ImportService::SCOPE_MANUAL]);
		$this->assertSame(['ready' => 3, 'waiting' => 0, 'review' => 0, 'unusable' => 0], $preview['fit'][ImportService::SCOPE_ALL]);

		$this->import($backup, ImportService::SCOPE_MANUAL);
		$this->assertSame(['Bernd'], $this->listedNames());
	}

	public function testAPersonCanBeGivenToAnotherOrLeftOut(): void {
		$this->annaOnTwoPhotos();
		$bernd = $this->upload('bernd.jpg', $this->lennaScaled(4));
		$this->analyze(false);
		$this->faces()->placeFace($this->faceIdsOf($bernd->getId())[0], $this->namedCluster('Bernd'), true);

		$backup = $this->export();
		$this->regroup()->regroup($this->uid(), RegroupService::KEEP_NONE);
		$this->persons()->findOrCreateByName($this->uid(), 'Anna Maria');

		$this->import($backup, ImportService::SCOPE_ALL, ['Anna' => ['to' => 'Anna Maria'], 'Bernd' => ['skip' => true]]);
		$this->assertSame(['Anna Maria'], $this->listedNames());
		$this->assertSame(1, $this->imports()->findLast($this->uid())['skipped']);
	}

	// --- The rules ------------------------------------------------------------

	public function testAPhotoOfOtherDimensionsNeverGetsTheName(): void {
		$this->annaOnTwoPhotos();
		$backup = $this->export();
		$this->regroup()->regroup($this->uid(), RegroupService::KEEP_NONE);

		// The first photo is scaled: the same face, other dimensions.
		$this->rewrite('anna-1.jpg', $this->lennaScaled(3));
		$this->analyze(false);

		$this->import($backup, ImportService::SCOPE_ALL);

		$this->assertNull($this->row($this->faceIdsOf($this->photos[0]->getId())[0])['cluster'], 'Never on another picture');
		$this->assertSame('Anna', $this->nameOfCluster($this->clustersOf([$this->photos[1]])[0]));
		$counts = $this->waitlist()->countByState($this->uid());
		$this->assertSame(1, $counts[WaitlistMapper::STATE_UNUSABLE]);

		// A user cannot take it either.
		$entry = $this->waitlist()->findByState($this->uid(), WaitlistMapper::STATE_UNUSABLE, 1)[0];
		try {
			$this->waitlistService()->accept($this->uid(), (int) $entry['id'], $this->faceIdsOf($this->photos[0]->getId())[0]);
			$this->fail('An entry that never fits cannot be taken');
		} catch (\InvalidArgumentException $e) {
		}
		$described = $this->waitlistService()->describe($entry);
		$this->assertNull($described['box'], 'Its frame is not drawn on another picture');
	}

	public function testAPhotoWithOtherBytesWaitsForTheUser(): void {
		$this->annaOnTwoPhotos();
		$backup = $this->export();
		$this->regroup()->regroup($this->uid(), RegroupService::KEEP_NONE);

		// The same dimensions, other bytes: edited, or only its metadata.
		$this->rewrite('anna-1.jpg', $this->lennaScaled(2, 70));
		$this->analyze(false);

		$this->import($backup, ImportService::SCOPE_ALL);
		$faceId = $this->faceIdsOf($this->photos[0]->getId())[0];
		$this->assertNull($this->row($faceId)['cluster'], 'Not applied by itself');
		$entries = $this->waitlist()->findByState($this->uid(), WaitlistMapper::STATE_REVIEW, 10);
		$this->assertCount(1, $entries);
		$this->assertSame([$faceId], $entries[0]['candidates']);

		$described = $this->waitlistService()->describe($entries[0]);
		$this->assertSame(['changed'], $described['reasons']);
		$this->assertSame($faceId, $described['candidates'][0]['id']);
		$this->assertEqualsWithDelta($described['box']['left'], $described['candidates'][0]['box']['left'], 0.05,
			'The frame of the backup is drawn where the face is');

		$this->waitlistService()->accept($this->uid(), (int) $entries[0]['id'], $faceId);
		$row = $this->row($faceId);
		$this->assertSame('Anna', $this->nameOfCluster($row['cluster']));
		$this->assertTrue((bool) $row['is_manual'], 'What the user confirmed is set by hand');
		$this->assertSame(0, $this->waitlist()->countByState($this->uid())[WaitlistMapper::STATE_REVIEW]);
	}

	public function testAllWithOneFaceAtThePlaceAreTakenAtOnce(): void {
		$this->annaOnTwoPhotos();
		$backup = $this->export();
		$this->regroup()->regroup($this->uid(), RegroupService::KEEP_NONE);
		$this->rewrite('anna-1.jpg', $this->lennaScaled(2, 70));
		$this->rewrite('anna-2.jpg', $this->lennaScaled(3, 70));
		$this->analyze(false);
		$this->import($backup, ImportService::SCOPE_ALL);
		$this->assertSame(2, $this->waitlist()->countByState($this->uid())[WaitlistMapper::STATE_REVIEW]);

		$first = $this->waitlistService()->acceptAllSingle($this->uid(), WaitlistMapper::STATE_REVIEW, 0, 1);
		$this->assertSame([1, 1, false], [$first['looked'], $first['accepted'], $first['done']]);
		$rest = $this->waitlistService()->acceptAllSingle($this->uid(), WaitlistMapper::STATE_REVIEW, $first['last'], 1);
		$this->assertSame(1, $rest['accepted']);

		$this->assertSame(['Anna'], $this->listedNames());
		[$a, $b] = $this->clustersOf($this->photos);
		$this->assertSame($a, $b, 'Taken at once, they still come back in one cluster');
	}

	public function testTwoFacesAtThePlaceWaitForTheUser(): void {
		$this->annaOnTwoPhotos();
		$backup = $this->export();
		$this->regroup()->regroup($this->uid(), RegroupService::KEEP_NONE);

		// A second face at nearly the same place of the first photo.
		$face = $this->row($this->faceIdsOf($this->photos[0]->getId())[0]);
		$this->insertMarking($this->photos[0]->getId(), (int) $face['x'] + 6, (int) $face['y'] + 6, (int) $face['width'], (int) $face['height']);

		$this->import($backup, ImportService::SCOPE_ALL);
		$this->assertNull($this->row((int) $face['id'])['cluster'], 'Which one is Anna, only the user can say');
		$entries = $this->waitlist()->findByState($this->uid(), WaitlistMapper::STATE_REVIEW, 10);
		$this->assertCount(1, $entries);
		$this->assertCount(2, $entries[0]['candidates']);
		$this->assertSame(['several'], $this->waitlistService()->describe($entries[0])['reasons']);

		// Taking them at once leaves it for the user too.
		$this->assertSame(0, $this->waitlistService()->acceptAllSingle($this->uid(), WaitlistMapper::STATE_REVIEW, 0, 10)['accepted']);
	}

	public function testAPhotoTurnedAnotherWayWaitsForTheUser(): void {
		$this->annaOnTwoPhotos();
		$backup = $this->export();
		$this->regroup()->regroup($this->uid(), RegroupService::KEEP_NONE);

		// The same file and size, but now analyzed as turned by orientation 6.
		$imageId = $this->photos[0]->getId();
		$meta = $this->images()->findMetaState($imageId)['meta'];
		$this->images()->setMeta($imageId, new ImageMeta($meta->width, $meta->height, $meta->fileSize, 6, true));

		$this->import($backup, ImportService::SCOPE_ALL);
		$entries = $this->waitlist()->findByState($this->uid(), WaitlistMapper::STATE_REVIEW, 10);
		$this->assertCount(1, $entries);
		$this->assertSame(['layout'], $this->waitlistService()->describe($entries[0])['reasons']);
		$this->assertSame('Anna', $this->nameOfCluster($this->clustersOf([$this->photos[1]])[0]), 'The other photo is applied');
	}

	public function testWhatWasDecidedAfterTheBackupWins(): void {
		$this->annaOnTwoPhotos();
		$backup = $this->export();
		$this->regroup()->regroup($this->uid(), RegroupService::KEEP_NONE);

		// Grouped again and named otherwise.
		$this->runClustering();
		[$cluster] = array_unique($this->clustersOf($this->photos));
		$this->clusters()->setPerson($cluster, $this->persons()->findOrCreateByName($this->uid(), 'Bernd')->getId());

		$this->import($backup, ImportService::SCOPE_ALL);
		$this->assertSame(['Bernd'], $this->listedNames());
		$conflicts = $this->waitlist()->findByState($this->uid(), WaitlistMapper::STATE_CONFLICT, 10);
		$this->assertCount(2, $conflicts);

		$described = $this->waitlistService()->describe($conflicts[0]);
		$this->assertSame(['class' => 'named', 'person' => 'Bernd', 'hidden' => false], $described['candidates'][0]['current']);

		// The user takes the backup for one of them.
		$this->waitlistService()->accept($this->uid(), (int) $conflicts[0]['id'], $described['candidates'][0]['id']);
		$this->assertSame(['Anna', 'Bernd'], $this->listedNames());
		$this->assertTrue((bool) $this->row($described['candidates'][0]['id'])['is_manual']);

		// And keeps the other as it is.
		$this->waitlistService()->discard($this->uid(), [(int) $conflicts[1]['id']]);
		$this->assertSame(array_fill_keys(WaitlistMapper::STATES, 0), $this->waitlist()->countByState($this->uid()));
	}

	public function testAFaceTheAnalysisDoesNotFindAgainIsListed(): void {
		$this->annaOnTwoPhotos();
		$backup = $this->export();
		$this->regroup()->regroup($this->uid(), RegroupService::KEEP_NONE);

		// The analysis of now finds nothing there.
		$this->faces()->deleteFaces($this->faceIdsOf($this->photos[0]->getId()));

		$this->import($backup, ImportService::SCOPE_ALL);
		$entries = $this->waitlist()->findByState($this->uid(), WaitlistMapper::STATE_NOT_FOUND, 10);
		$this->assertCount(1, $entries);
		$this->assertTrue($this->waitlistService()->describe($entries[0])['canMark']);

		// The user takes the frame as a marking.
		$this->waitlistService()->accept($this->uid(), (int) $entries[0]['id'], null);
		$faces = $this->faceIdsOf($this->photos[0]->getId());
		$this->assertCount(1, $faces);
		$this->assertSame('Anna', $this->nameOfCluster($this->row($faces[0])['cluster']));
	}

	public function testAnImportWaitsForPhotosThatAreNotAnalyzedYet(): void {
		$this->annaOnTwoPhotos();
		$backup = $this->export();

		// A new installation: the photos are there, not analyzed yet.
		$this->container->query(\OCA\FaceRecognition\Service\FaceManagementService::class)->resetAllForUser($this->uid());
		$this->config->setUserValue($this->uid(), 'facerecognition', 'enabled', 'true');
		$this->scanImages();

		$this->import($backup, ImportService::SCOPE_ALL);
		$this->assertSame(2, $this->waitlist()->countByState($this->uid())[WaitlistMapper::STATE_WAITING]);
		$this->assertNotNull($this->imports()->findLast($this->uid())['finished_at'],
			'An import is done once everything was looked at: what waits for its photo comes later');

		$this->analyze(false);
		$this->runWaitlist();
		$this->assertSame(['Anna'], $this->listedNames());
		$this->assertSame(2, $this->imports()->findLast($this->uid())['applied']);
	}

	// --- What the app keeps by itself ---------------------------------------

	public function testAPhotoWrittenAgainGetsItsNamesBack(): void {
		$this->annaOnTwoPhotos();

		// The same bytes written again, as a sync client does.
		$this->rewrite('anna-1.jpg', $this->lennaScaled(2));
		$faceIds = $this->faceIdsOf($this->photos[0]->getId());
		$this->assertSame([], $faceIds, 'Writing a photo drops the faces the analysis found');
		$this->assertSame(1, $this->waitlist()->countByState($this->uid())[WaitlistMapper::STATE_WAITING],
			'The name waits for the photo to be analyzed again');

		$this->analyze(false);
		$this->runWaitlist();
		$this->assertSame([$this->annaCluster, $this->annaCluster], $this->clustersOf($this->photos));
		$this->assertFalse((bool) $this->row($this->faceIdsOf($this->photos[0]->getId())[0])['is_manual']);
	}

	public function testAnEditedPhotoWaitsUntilTheClusteringSettlesIt(): void {
		$this->annaOnTwoPhotos();

		$this->rewrite('anna-1.jpg', $this->lennaScaled(2, 70));
		$this->analyze(false);
		$this->runWaitlist();
		$this->assertSame(1, $this->waitlist()->countByState($this->uid())[WaitlistMapper::STATE_REVIEW]);

		// The clustering puts the face back with Anna, and the next look
		// sees there is nothing left to ask.
		$this->runClustering();
		$this->assertSame([$this->annaCluster, $this->annaCluster], $this->clustersOf($this->photos));
		$this->settings()->setWaitlistChecked($this->uid(), 0);
		$this->runWaitlist();
		$this->assertSame(0, $this->waitlist()->countByState($this->uid())[WaitlistMapper::STATE_REVIEW]);
	}

	public function testAPhotoBackFromTheTrashGetsItsNamesBack(): void {
		$this->annaOnTwoPhotos();
		$fileId = $this->photos[0]->getFile();

		$view = new View('/' . $this->uid() . '/files');
		$this->assertTrue($view->unlink('anna-1.jpg'));
		$this->assertNull($this->images()->findFromFile($this->uid(), self::MODEL_ID, $fileId), 'Deleting forgets the image');
		$this->assertSame(1, $this->waitlist()->countByState($this->uid())[WaitlistMapper::STATE_WAITING]);

		// Waiting in the trash does not end it.
		$this->settings()->setWaitlistChecked($this->uid(), 0);
		$this->runWaitlist();
		$this->assertSame(1, $this->waitlist()->countByState($this->uid())[WaitlistMapper::STATE_WAITING]);

		$trash = \OCA\Files_Trashbin\Helper::getTrashFiles('/', $this->uid());
		$this->assertCount(1, $trash);
		$this->assertTrue(\OCA\Files_Trashbin\Trashbin::restore('anna-1.jpg.d' . $trash[0]->getMtime(), 'anna-1.jpg', $trash[0]->getMtime()));

		$image = $this->images()->findFromFile($this->uid(), self::MODEL_ID, $fileId);
		$this->assertNotNull($image, 'Back from the trash, the photo is analyzed again');
		$this->analyze(false);
		$this->runWaitlist();
		$this->assertSame('Anna', $this->nameOfCluster($this->row($this->faceIdsOf($image->getId())[0])['cluster']));
		$this->assertSame(0, $this->waitlist()->countByState($this->uid())[WaitlistMapper::STATE_WAITING]);
	}

	public function testWhatWaitsForAPhotoDeletedForGoodIsDropped(): void {
		$this->annaOnTwoPhotos();
		$view = new View('/' . $this->uid() . '/files');
		$view->unlink('anna-1.jpg');
		\OCA\Files_Trashbin\Trashbin::deleteAll();
		$this->assertSame(1, $this->waitlist()->countByState($this->uid())[WaitlistMapper::STATE_WAITING]);

		$this->settings()->setWaitlistChecked($this->uid(), 0);
		$this->runWaitlist();
		$this->assertSame(0, $this->waitlist()->countByState($this->uid())[WaitlistMapper::STATE_WAITING]);
	}

	// --- Hints ----------------------------------------------------------------

	public function testTheRestOfAnUnnamedClusterGetsAHint(): void {
		$this->annaOnTwoPhotos();
		$backup = $this->export();
		$this->regroup()->regroup($this->uid(), RegroupService::KEEP_NONE);

		// Grouped again with a third photo, which the backup does not know.
		$this->upload('anna-3.jpg', $this->lennaScaled(4));
		$this->analyze(false);
		$this->runClustering();
		$clusters = $this->clusters()->findUnassigned($this->uid(), self::MODEL_ID);
		$this->assertCount(1, $clusters);
		$unnamed = $clusters[0]->getId();

		$this->import($backup, ImportService::SCOPE_ALL);
		$this->assertSame(['Anna'], $this->listedNames());
		$this->assertSame(1, $this->clusters()->countClusterFaces($unnamed), 'Only the new photo is left, unnamed');
		$this->assertSame([$unnamed => ['person' => 'Anna', 'faces' => 2]], $this->imports()->findHints($this->uid(), [$unnamed]));

		$controller = $this->clusterController();
		$listed = $controller->findUnassigned()->getData()['clusters'];
		$this->assertCount(1, $listed, 'Shown, although it is smaller than the clusters the list shows');
		$this->assertSame(['person' => 'Anna', 'faces' => 2], $listed[0]['hint']);

		// Named, the hint has its answer.
		$controller->updateName($unnamed, 'Anna');
		$this->assertSame([], $this->imports()->findHints($this->uid(), [$unnamed]));
	}

	// --- The automatic backup -------------------------------------------------

	public function testTheAutomaticBackupWritesOnlyWhatChangedAndKeepsSeven(): void {
		$this->annaOnTwoPhotos();
		$backups = $this->container->query(BackupService::class);

		$this->assertNull($backups->runAutomatic($this->uid()), 'Off unless the user switches it on');
		$this->settings()->setUserAutoBackup(true, $this->uid());

		$first = $backups->runAutomatic($this->uid());
		$this->assertTrue($first['written']);
		$this->assertStringStartsWith('Face Recognition/face-backup-auto-', $first['path']);
		$this->assertFalse($backups->runAutomatic($this->uid())['written'], 'Nothing changed: nothing written');

		$export = $backups->export($this->uid());
		$this->assertTrue($export['written'], 'Export now always writes');

		$anna = $this->persons()->findByName($this->uid(), 'Anna');
		for ($i = 1; $i <= 8; $i++) {
			$this->persons()->rename($anna->getId(), 'Anna ' . $i);
			$this->assertTrue($backups->runAutomatic($this->uid())['written']);
		}
		$names = $this->backupFiles();
		$automatic = array_filter($names, function (string $name): bool {
			return strpos($name, 'face-backup-auto-') === 0;
		});
		$this->assertCount(BackupService::KEEP_AUTOMATIC, $automatic);
		$this->assertContains(basename($export['path']), $names, 'An export is never deleted');

		// A file the user deleted is written again, though nothing changed.
		$last = $this->settings()->getLastBackup($this->uid());
		$this->userFolder()->get($last['path'])->delete();
		$this->assertTrue($backups->backupIfChanged($this->uid())['written']);
	}

	// --- The commands for the administrator ------------------------------------

	public function testTheCommandsBackUpAndBringBackAnAccount(): void {
		$this->annaOnTwoPhotos();
		$this->container->query(FileService::class)->setupFS($this->uid());

		$output = new BufferedOutput();
		$status = $this->container->query(ExportCommand::class)->run(new ArrayInput(['-u' => $this->uid()]), $output);
		$text = $output->fetch();
		$this->assertSame(0, $status, $text);
		$this->assertCount(1, $this->backupFiles(), $text);
		$file = 'Face Recognition/' . $this->backupFiles()[0];

		$this->regroup()->regroup($this->uid(), RegroupService::KEEP_NONE);
		$this->runClustering();
		$this->assertSame([], $this->listedNames());

		// Without --only, everything: as the dialog chooses at first.
		$output = new BufferedOutput();
		$status = $this->container->query(ImportCommand::class)->run(new ArrayInput(['-u' => $this->uid(), 'file' => $file]), $output);
		$text = $output->fetch();
		$this->assertSame(0, $status, $text);
		$this->assertStringContainsString('Applied 2, there already 0', $text);
		[$first, $second] = $this->clustersOf($this->photos);
		$this->assertSame($first, $second);
		$this->assertSame('Anna', $this->nameOfCluster($first));

		$output = new BufferedOutput();
		$this->container->query(ImportCommand::class)->run(new ArrayInput(['-u' => $this->uid(), 'file' => $file]), $output);
		$this->assertStringContainsString('Applied 0, there already 2', $output->fetch(), 'A second import changes nothing');

		$output = new BufferedOutput();
		$status = $this->container->query(ImportCommand::class)->run(new ArrayInput(['-u' => $this->uid(), 'file' => $file, '--only' => 'some']), $output);
		$this->assertSame(1, $status, 'An unknown scope is refused, not taken as one of the two');
	}

	// --- Photos analyzed before -----------------------------------------------

	public function testWhatPhotosAnalyzedBeforeWereLikeIsRecorded(): void {
		$this->annaOnTwoPhotos();
		$images = $this->images();
		$first = $this->photos[0]->getId();
		$second = $this->photos[1]->getId();
		$this->assertSame(ImageMeta::STATE_KNOWN, $images->findMetaState($first)['state'], 'The analysis records it');
		$size = $images->findMetaState($first)['meta'];
		$this->assertSame([316, 316], [$size->width, $size->height]);

		// As before this version.
		$images->setMetaState($first, ImageMeta::STATE_PENDING);
		$images->setMetaState($second, ImageMeta::STATE_PENDING);
		// The second file changed after it was analyzed.
		$this->setColumns2($second, ['last_processed_time' => new \DateTime('-1 day')]);
		$this->userFolder()->get('anna-2.jpg')->touch(time());

		$task = $this->container->query(ImageMetaBackfillTask::class);
		$this->context->user = $this->user;
		foreach ($task->execute($this->context) as $_) {
		}

		$measured = $images->findMetaState($first);
		$this->assertSame(ImageMeta::STATE_KNOWN, $measured['state']);
		$this->assertTrue($size->sameSize($measured['meta']) && $size->sameBytes($measured['meta']) && $size->sameLayout($measured['meta']));
		$this->assertSame(ImageMeta::STATE_UNKNOWN, $images->findMetaState($second)['state'], 'Changed since: nothing is known');
	}

	// --- Helpers ----------------------------------------------------------

	private function annaOnTwoPhotos(): void {
		$this->photos[] = $this->upload('anna-1.jpg', $this->lennaScaled(2));
		$this->photos[] = $this->upload('anna-2.jpg', $this->lennaScaled(3));
		$this->analyze(false);
		$this->runClustering();

		$clusters = $this->clustersOf($this->photos);
		$this->assertCount(1, array_unique($clusters), 'Both faces must be in one cluster to start with');
		$this->annaCluster = $clusters[0];
		$this->clusters()->setPerson($this->annaCluster, $this->persons()->findOrCreateByName($this->uid(), 'Anna')->getId());
	}

	/** lenna.jpg scaled up, saved with the given quality: other bytes, the same picture */
	protected function lennaScaled(int $factor, int $quality = 95): string {
		if ($quality === 95) {
			return parent::lennaScaled($factor);
		}
		$source = imagecreatefromstring($this->lenna());
		$scaled = imagescale($source, 158 * $factor, 158 * $factor);
		ob_start();
		imagejpeg($scaled, null, $quality);
		return ob_get_clean();
	}

	private function rewrite(string $name, string $data): void {
		$view = new View('/' . $this->uid() . '/files');
		$view->file_put_contents($name, $data);
	}

	private function namedCluster(string $name): int {
		$cluster = $this->clusters()->create($this->uid(), self::MODEL_ID);
		$this->clusters()->setPerson($cluster, $this->persons()->findOrCreateByName($this->uid(), $name)->getId());
		return $cluster;
	}

	private function export(): array {
		$result = $this->container->query(BackupService::class)->export($this->uid());
		$this->assertTrue($result['written']);
		return $this->importer()->readFile($this->uid(), $result['path']);
	}

	private function import(array $backup, string $scope, array $persons = []): int {
		$importId = $this->importer()->start($this->uid(), $backup, $scope, $persons, 'test.json');
		$this->runWaitlist();
		return $importId;
	}

	private function runWaitlist(): void {
		$task = $this->container->query(WaitlistTask::class);
		$this->context->user = $this->user;
		$generator = $task->execute($this->context);
		foreach ($generator as $_) {
		}
		$this->assertTrue($generator->getReturn());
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
		$names = array_map(function ($person) {
			return $person->getName();
		}, $this->persons()->findAll($this->uid(), self::MODEL_ID));
		sort($names);
		return $names;
	}

	/** @return string[] the files in the backup folder */
	private function backupFiles(): array {
		return array_map(function ($node) {
			return $node->getName();
		}, $this->userFolder()->get(BackupService::FOLDER)->getDirectoryListing());
	}

	private function setColumns2(int $imageId, array $values): void {
		$qb = $this->container->query(\OCP\IDBConnection::class)->getQueryBuilder();
		$qb->update('facerecog_images');
		foreach ($values as $column => $value) {
			$qb->set($column, $qb->createNamedParameter($value, $value instanceof \DateTime ? 'datetime' : \PDO::PARAM_STR));
		}
		$qb->where($qb->expr()->eq('id', $qb->createNamedParameter($imageId)))->executeStatement();
	}

	private function clusterController(): ClusterController {
		return new ClusterController('facerecognition',
			$this->container->query(\OCP\IRequest::class),
			$this->faces(),
			$this->images(),
			$this->clusters(),
			$this->persons(),
			$this->container->query(\OCA\FaceRecognition\Service\ClusterLinkService::class),
			$this->settings(),
			new \OCA\FaceRecognition\Service\UrlService(
				$this->container->query(\OCP\Files\IRootFolder::class),
				$this->container->query(\OCP\IUserSession::class),
				$this->container->query(\OCP\IURLGenerator::class),
				$this->settings(),
				$this->uid()),
			$this->imports(),
			$this->container->query(\OCA\FaceRecognition\Service\SharedFacesService::class),
			$this->uid());
	}

	private function userFolder() {
		return $this->container->query(\OCP\Files\IRootFolder::class)->getUserFolder($this->uid());
	}

	private function uid(): string {
		return $this->user->getUID();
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

	private function images(): ImageMapper {
		return $this->container->query(ImageMapper::class);
	}

	private function waitlist(): WaitlistMapper {
		return $this->container->query(WaitlistMapper::class);
	}

	private function imports(): ImportMapper {
		return $this->container->query(ImportMapper::class);
	}

	private function waitlistService(): WaitlistService {
		return $this->container->query(WaitlistService::class);
	}

	private function importer(): ImportService {
		return $this->container->query(ImportService::class);
	}

	private function regroup(): RegroupService {
		return $this->container->query(RegroupService::class);
	}

	private function settings(): SettingsService {
		return $this->container->query(SettingsService::class);
	}
}
