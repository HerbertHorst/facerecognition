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

use OCA\FaceRecognition\BackgroundJob\Tasks\DisabledUserRemovalTask;
use OCA\FaceRecognition\BackgroundJob\Tasks\WaitlistTask;
use OCA\FaceRecognition\BackgroundJob\Tasks\XmpTask;
use OCA\FaceRecognition\Db\ClusterMapper;
use OCA\FaceRecognition\Db\Face;
use OCA\FaceRecognition\Db\FaceMapper;
use OCA\FaceRecognition\Db\ImageMapper;
use OCA\FaceRecognition\Db\PersonMapper;
use OCA\FaceRecognition\Db\WaitlistMapper;
use OCA\FaceRecognition\Db\XmpMapper;
use OCA\FaceRecognition\Helper\ImageMeta;
use OCA\FaceRecognition\Helper\JpegXmp;
use OCA\FaceRecognition\Helper\XmpRegions;
use OCA\FaceRecognition\Service\BackupService;
use OCA\FaceRecognition\Service\FaceManagementService;
use OCA\FaceRecognition\Service\FileService;
use OCA\FaceRecognition\Service\ImportService;
use OCA\FaceRecognition\Service\RegroupService;
use OCA\FaceRecognition\Service\SettingsService;
use OCA\FaceRecognition\Service\XmpService;

/**
 * The names written into the photos as XMP, with the real analysis: into a
 * sidecar or into the JPEG, kept in step with the names, and taken out
 * again, without touching what others wrote.
 *
 * @group DB
 */
class XmpTest extends ManualFaceIntegrationTestCase {

	/** @var array<string, int> file ids by name */
	private $files = [];

	public function setUp(): void {
		parent::setUp();
		$this->setAppValue(SettingsService::REFINEMENT_ENABLED_KEY, 'false');
		// The events of the files come from the hooks, which the bootstrap
		// of the tests clears.
		\OC::$server->get(\OC\Files\Node\HookConnector::class)->viewToNode();
		$this->loginAsUser($this->uid());
	}

	public function tearDown(): void {
		\OC_Hook::clear();
		parent::tearDown();
	}

	public function testASidecarHoldsTheNamedFaces(): void {
		$this->photoOfAnna('anna.jpg');
		$before = $this->content('anna.jpg');
		$this->settings()->setUserXmp($this->uid(), SettingsService::XMP_SIDECAR);

		$this->assertSame(['written' => 1, 'removed' => 0, 'failed' => 0, 'left' => false], $this->xmp()->run($this->uid()));
		$this->assertSame($before, $this->content('anna.jpg'), 'The photo stays as it is');

		$read = XmpRegions::read($this->content('anna.jpg.xmp'));
		$this->assertSame(['Anna'], $read['names']);
		$this->assertSame([474, 316], [$read['size']['w'], $read['size']['h']]);
		$this->assertCount(1, $read['regions']);
		$this->assertAreaNear($this->lennaArea(474, 316, 0), $read['regions'][0]['area']);

		$this->assertSame(['written' => 0, 'removed' => 0, 'failed' => 0, 'left' => false], $this->xmp()->run($this->uid()),
			'Nothing changed: nothing is written');
		$status = $this->xmp()->status($this->uid());
		$this->assertSame([1, 0], [$status['written'], $status['waiting']]);
	}

	public function testTheJpegGetsTheNamesAndIsNotAnalyzedAgain(): void {
		$this->photoOfAnna('anna.jpg');
		$before = $this->content('anna.jpg');
		$image = $this->images()->findFromFile($this->uid(), self::MODEL_ID, $this->files['anna.jpg']);
		$faces = $this->faceIdsOf($image->getId());
		$this->settings()->setUserXmp($this->uid(), SettingsService::XMP_EMBEDDED);

		$this->assertSame(1, $this->xmp()->run($this->uid())['written']);
		$after = $this->content('anna.jpg');
		$this->assertSame($before, JpegXmp::write($after, null), 'Only the XMP was added, the picture is the same byte for byte');
		$this->assertSame(['Anna'], XmpRegions::read(JpegXmp::read($after))['names']);
		$this->assertFalse((new View('/' . $this->uid() . '/files'))->file_exists('anna.jpg.xmp'), 'No sidecar');

		$image = $this->images()->findFromFile($this->uid(), self::MODEL_ID, $this->files['anna.jpg']);
		$this->assertTrue((bool) $image->getIsProcessed(), 'Not analyzed again');
		$this->assertSame($faces, $this->faceIdsOf($image->getId()), 'The faces stay');
		$meta = $this->images()->findMetaState($image->getId());
		$this->assertSame(ImageMeta::STATE_KNOWN, $meta['state']);
		$this->assertSame(strlen($after), $meta['meta']->fileSize, 'The new size is known');
	}

	public function testANewNameIsWrittenAndNoNameTakesItOut(): void {
		$cluster = $this->photoOfAnna('anna.jpg');
		$this->settings()->setUserXmp($this->uid(), SettingsService::XMP_SIDECAR);
		$this->xmp()->run($this->uid());

		$this->clusters()->setPerson($cluster, $this->persons()->findOrCreateByName($this->uid(), 'Anna Maria')->getId());
		$this->assertSame(1, $this->xmp()->run($this->uid())['written']);
		$this->assertSame(['Anna Maria'], XmpRegions::read($this->content('anna.jpg.xmp'))['names']);

		$this->clusters()->setPerson($cluster, null);
		$this->assertSame(1, $this->xmp()->run($this->uid())['removed']);
		$this->assertFalse((new View('/' . $this->uid() . '/files'))->file_exists('anna.jpg.xmp'),
			'The sidecar the app made goes, with nothing left in it');
		$this->assertSame([], $this->container->query(XmpMapper::class)->findByUser($this->uid()));
	}

	public function testAHiddenPersonIsNotWritten(): void {
		$cluster = $this->photoOfAnna('anna.jpg');
		$this->clusters()->setVisibility($cluster, false);
		$this->settings()->setUserXmp($this->uid(), SettingsService::XMP_SIDECAR);
		$this->assertSame(0, $this->xmp()->run($this->uid())['written']);
		$this->assertFalse((new View('/' . $this->uid() . '/files'))->file_exists('anna.jpg.xmp'));
	}

	public function testWhatOthersWroteStaysAndRemovingTakesOutOnlyTheApps(): void {
		$this->photoOfAnna('anna.jpg');
		$foreign = '<x:xmpmeta xmlns:x="adobe:ns:meta/"><rdf:RDF xmlns:rdf="http://www.w3.org/1999/02/22-rdf-syntax-ns#">'
			. '<rdf:Description rdf:about="" xmlns:xmp="http://ns.adobe.com/xap/1.0/" xmp:Rating="5"/></rdf:RDF></x:xmpmeta>';
		(new View('/' . $this->uid() . '/files'))->file_put_contents('anna.jpg.xmp', $foreign);
		$this->settings()->setUserXmp($this->uid(), SettingsService::XMP_SIDECAR);

		$this->xmp()->run($this->uid());
		$written = $this->content('anna.jpg.xmp');
		$this->assertStringContainsString('xmp:Rating="5"', $written);
		$this->assertSame(['Anna'], XmpRegions::read($written)['names']);

		$this->settings()->setUserXmp($this->uid(), SettingsService::XMP_REMOVE);
		$this->assertSame(1, $this->xmp()->run($this->uid())['removed']);
		$left = $this->content('anna.jpg.xmp');
		$this->assertStringContainsString('xmp:Rating="5"', $left, 'The sidecar of others stays, with what they wrote');
		$this->assertSame([], XmpRegions::read($left)['names']);
		$this->assertSame(SettingsService::XMP_OFF, $this->settings()->getUserXmp($this->uid()), 'All out: off');
	}

	public function testSwitchingToTheJpegMovesTheNamesOutOfTheSidecar(): void {
		$this->photoOfAnna('anna.jpg');
		$this->settings()->setUserXmp($this->uid(), SettingsService::XMP_SIDECAR);
		$this->xmp()->run($this->uid());

		$this->settings()->setUserXmp($this->uid(), SettingsService::XMP_EMBEDDED);
		$this->assertSame(1, $this->xmp()->run($this->uid())['written']);
		$this->assertFalse((new View('/' . $this->uid() . '/files'))->file_exists('anna.jpg.xmp'));
		$this->assertSame(['Anna'], XmpRegions::read(JpegXmp::read($this->content('anna.jpg')))['names']);

		$this->settings()->setUserXmp($this->uid(), SettingsService::XMP_REMOVE);
		$this->xmp()->run($this->uid());
		$this->assertNull(JpegXmp::read($this->content('anna.jpg')), 'The packet the app made goes again');
	}

	public function testTheSidecarFollowsThePhoto(): void {
		$this->photoOfAnna('anna.jpg');
		$this->settings()->setUserXmp($this->uid(), SettingsService::XMP_SIDECAR);
		$this->xmp()->run($this->uid());
		$view = new View('/' . $this->uid() . '/files');

		$view->rename('anna.jpg', 'anna-2019.jpg');
		$this->assertSame(1, $this->xmp()->run($this->uid())['written']);
		$this->assertFalse($view->file_exists('anna.jpg.xmp'));
		$this->assertSame(['Anna'], XmpRegions::read($view->file_get_contents('anna-2019.jpg.xmp'))['names']);

		// A folder above it moves: the photo itself has no event of its own.
		$view->mkdir('Urlaub');
		$view->rename('anna-2019.jpg', 'Urlaub/anna-2019.jpg');
		$view->rename('anna-2019.jpg.xmp', 'Urlaub/anna-2019.jpg.xmp');
		$this->assertSame(0, $this->xmp()->run($this->uid())['written'], 'Moved together: nothing to do');
		$view->mkdir('Alben');
		$view->rename('Urlaub', 'Alben/Urlaub');
		$this->assertSame(0, $this->xmp()->run($this->uid())['written'], 'Still next to each other');

		$view->rename('Alben/Urlaub/anna-2019.jpg', 'anna-2019.jpg');
		$this->assertSame(1, $this->xmp()->run($this->uid())['written']);
		$this->assertTrue($view->file_exists('anna-2019.jpg.xmp'));
		$this->assertFalse($view->file_exists('Alben/Urlaub/anna-2019.jpg.xmp'));
		$this->assertSame(0, $this->xmp()->run($this->uid())['written']);
	}

	public function testASidecarTheUserDeletedComesBackWhileTheModeIsOn(): void {
		$this->photoOfAnna('anna.jpg');
		$this->settings()->setUserXmp($this->uid(), SettingsService::XMP_SIDECAR);
		$this->xmp()->run($this->uid());
		$view = new View('/' . $this->uid() . '/files');
		$view->unlink('anna.jpg.xmp');

		$this->assertSame(1, $this->xmp()->run($this->uid())['written']);
		$this->assertSame(['Anna'], XmpRegions::read($view->file_get_contents('anna.jpg.xmp'))['names']);
	}

	public function testAPhotoChangedSinceTheAnalysisIsLeftAsItIs(): void {
		$this->photoOfAnna('anna.jpg');
		$this->settings()->setUserXmp($this->uid(), SettingsService::XMP_SIDECAR);
		$this->xmp()->run($this->uid());
		$sidecar = $this->content('anna.jpg.xmp');

		// Edited with another program: analyzed again by the next job.
		$this->rewrite('anna.jpg', $this->jpegOf(imagescale(imagecreatefromstring($this->wideLenna()), 400)));
		$this->assertSame(['written' => 0, 'removed' => 0, 'failed' => 0, 'left' => false], $this->xmp()->run($this->uid()));
		$this->assertSame($sidecar, $this->content('anna.jpg.xmp'), 'Not touched until it is analyzed again');
		$status = $this->xmp()->status($this->uid());
		$this->assertSame([1, 0, 1], [$status['written'], $status['waiting'], $status['later']]);

		// Another size now: the name never fits again, and goes.
		$this->analyze(false);
		$this->runWaitlist();
		$this->runClustering();
		$this->assertSame(['unusable' => 1], $this->waitlistStates());
		$this->assertSame(['written' => 0, 'removed' => 1, 'failed' => 0, 'left' => false], $this->xmp()->run($this->uid()));
		$this->assertFalse((new View('/' . $this->uid() . '/files'))->file_exists('anna.jpg.xmp'));
		$this->assertSame(0, $this->xmp()->status($this->uid())['later']);
	}

	public function testANewVersionOfTheSamePictureKeepsItsNames(): void {
		$this->photoOfAnna('anna.jpg');
		$this->settings()->setUserXmp($this->uid(), SettingsService::XMP_EMBEDDED);
		$this->xmp()->run($this->uid());
		$written = $this->content('anna.jpg');

		// Another program adds a rating to the XMP of the photo.
		$rated = str_replace('<rdf:Description rdf:about=""', '<rdf:Description rdf:about="" xmlns:xmp="http://ns.adobe.com/xap/1.0/" xmp:Rating="4"', JpegXmp::read($written));
		$this->assertNotSame(JpegXmp::read($written), $rated);
		$this->rewrite('anna.jpg', JpegXmp::write($written, $rated));
		$this->assertSame(0, $this->xmp()->run($this->uid())['removed'], 'Left as it is while it is analyzed again');

		// The bytes changed: the name waits for the user to look at it,
		// and stays in the photo meanwhile.
		$this->analyze(false);
		$this->runWaitlist();
		$this->runClustering();
		$this->assertSame([null], $this->namesOn('anna.jpg'));
		$this->assertSame(['review' => 1], $this->waitlistStates());
		$this->assertSame(['written' => 0, 'removed' => 0, 'failed' => 0, 'left' => false], $this->xmp()->run($this->uid()));
		$this->assertSame(1, $this->xmp()->status($this->uid())['later']);
		$packet = JpegXmp::read($this->content('anna.jpg'));
		$this->assertSame(['Anna'], XmpRegions::read($packet)['names']);

		// The user says it is still Anna.
		$entry = $this->container->query(WaitlistMapper::class)->findByState($this->uid(), WaitlistMapper::STATE_REVIEW, 10)[0];
		$face = $this->faces()->findFromFile($this->uid(), self::MODEL_ID, $this->files['anna.jpg'])[0];
		$this->container->query(\OCA\FaceRecognition\Service\WaitlistService::class)->accept($this->uid(), (int) $entry['id'], (int) $face->getId());
		$this->assertSame(['Anna'], $this->namesOn('anna.jpg'));
		$this->assertSame(['written' => 0, 'removed' => 0, 'failed' => 0, 'left' => false], $this->xmp()->run($this->uid()),
			'The same as the photo holds: nothing to write');
		$packet = JpegXmp::read($this->content('anna.jpg'));
		$this->assertStringContainsString('xmp:Rating="4"', $packet);
		$this->assertSame(['Anna'], XmpRegions::read($packet)['names']);
		$this->assertSame(0, $this->xmp()->status($this->uid())['later']);
	}

	public function testAPhotoThatIsNotThePictureTheFacesWereFoundOnIsNotWritten(): void {
		$this->photoOfAnna('anna.jpg');
		// Changed where Nextcloud did not see it: the faces do not fit.
		$view = new View('/' . $this->uid() . '/files');
		[$storage, $internal] = $view->resolvePath('anna.jpg');
		$storage->file_put_contents($internal, $this->jpegOf(imagescale(imagecreatefromstring($this->wideLenna()), 400)));
		$this->settings()->setUserXmp($this->uid(), SettingsService::XMP_EMBEDDED);

		$this->assertSame(['written' => 0, 'removed' => 0, 'failed' => 1, 'left' => false], $this->xmp()->run($this->uid()));
		$this->assertNull(JpegXmp::read($this->content('anna.jpg')));
		$this->assertSame(['size' => 1], $this->xmp()->status($this->uid())['failed']);
		$this->assertSame(['written' => 0, 'removed' => 0, 'failed' => 0, 'left' => false], $this->xmp()->run($this->uid()),
			'Not tried again and again');
	}

	/**
	 * Writing the names into a JPEG changes its size in bytes, which is how
	 * a backup tells a photo changed. A backup from before still knows the
	 * photo as it was: only the XMP differs.
	 */
	public function testABackupFromBeforeTheNamesWereWrittenStillKnowsThePhoto(): void {
		$rated = '<x:xmpmeta xmlns:x="adobe:ns:meta/"><rdf:RDF xmlns:rdf="http://www.w3.org/1999/02/22-rdf-syntax-ns#">'
			. '<rdf:Description rdf:about="" xmlns:xmp="http://ns.adobe.com/xap/1.0/" xmp:Rating="4"/></rdf:RDF></x:xmpmeta>';
		$this->rewrite('anna.jpg', JpegXmp::write($this->wideLenna(), $rated));
		$this->nameTheFaceOf('anna.jpg', 'Anna');
		$original = $this->content('anna.jpg');
		$backup = $this->export();

		$this->settings()->setUserXmp($this->uid(), SettingsService::XMP_EMBEDDED);
		$this->xmp()->run($this->uid());
		$cluster = (int) $this->faces()->findFromFile($this->uid(), self::MODEL_ID, $this->files['anna.jpg'])[0]->getCluster();
		$this->clusters()->setPerson($cluster, $this->persons()->findOrCreateByName($this->uid(), 'Anna Maria')->getId());
		$this->assertSame(1, $this->xmp()->run($this->uid())['written']);
		// All the names gone in the app.
		$this->container->query(RegroupService::class)->regroup($this->uid(), RegroupService::KEEP_NONE);
		$this->runClustering();
		$this->assertNotSame(strlen($original), strlen($this->content('anna.jpg')), 'Not the bytes of the backup any more');

		$this->assertSame(['ready' => 1, 'waiting' => 0, 'review' => 0, 'unusable' => 0],
			$this->importer()->preview($this->uid(), $backup)['fit'][ImportService::SCOPE_ALL]);
		$this->importer()->start($this->uid(), $backup, ImportService::SCOPE_ALL, [], 'test.json');
		$this->runWaitlist();
		$this->assertSame([], $this->waitlistStates());
		$this->assertSame(['Anna'], $this->namesOn('anna.jpg'), 'Back without asking');
		$this->assertSame(1, $this->xmp()->run($this->uid())['written']);
		$this->assertSame(['Anna'], XmpRegions::read(JpegXmp::read($this->content('anna.jpg')))['names']);

		// Taken out again, what others wrote stays.
		$this->container->query(RegroupService::class)->regroup($this->uid(), RegroupService::KEEP_NONE);
		$this->runClustering();
		$this->assertSame(1, $this->xmp()->run($this->uid())['removed']);
		$now = $this->content('anna.jpg');
		$this->assertSame(JpegXmp::write($original, null), JpegXmp::write($now, null), 'The picture never changed');
		$this->assertStringContainsString('xmp:Rating="4"', JpegXmp::read($now));
		$this->assertSame(['size' => null, 'regions' => [], 'names' => []], XmpRegions::read(JpegXmp::read($now)));
	}

	/**
	 * Once another program changed the photo, a backup from before the
	 * names were written is of another picture, as far as anyone can tell.
	 */
	public function testAfterAnotherProgramChangedThePhotoTheBackupAsksAgain(): void {
		$this->photoOfAnna('anna.jpg');
		$backup = $this->export();
		$this->settings()->setUserXmp($this->uid(), SettingsService::XMP_EMBEDDED);
		$this->xmp()->run($this->uid());

		// Edited somewhere away from the face: the same size, other pixels.
		$edited = imagecreatefromstring($this->content('anna.jpg'));
		imagefilledrectangle($edited, 400, 250, 470, 310, imagecolorallocate($edited, 0, 0, 255));
		$this->rewrite('anna.jpg', JpegXmp::write($this->jpegOf($edited), JpegXmp::read($this->content('anna.jpg'))));
		$this->analyze(false);
		$this->runWaitlist();
		$this->container->query(RegroupService::class)->regroup($this->uid(), RegroupService::KEEP_NONE);
		$this->runClustering();

		$this->assertSame(['ready' => 0, 'waiting' => 0, 'review' => 1, 'unusable' => 0],
			$this->importer()->preview($this->uid(), $backup)['fit'][ImportService::SCOPE_ALL]);
	}

	/**
	 * What cannot be taken out of a photo as it is now is said in the
	 * settings, and not tried again and again: only when the user asks.
	 */
	public function testANameThatCannotBeTakenOutIsToldAndTriedAgainWhenAsked(): void {
		$cluster = $this->photoOfAnna('anna.jpg');
		$this->settings()->setUserXmp($this->uid(), SettingsService::XMP_SIDECAR);
		$this->xmp()->run($this->uid());
		$view = new View('/' . $this->uid() . '/files');
		$written = $view->file_get_contents('anna.jpg.xmp');
		// Another program breaks the sidecar.
		$view->file_put_contents('anna.jpg.xmp', '<x:xmpmeta xmlns:x="adobe:ns:meta/"><rdf:RDF');

		$this->clusters()->setPerson($cluster, null);
		$this->assertSame(['written' => 0, 'removed' => 0, 'failed' => 1, 'left' => false], $this->xmp()->run($this->uid()));
		$status = $this->xmp()->status($this->uid());
		$this->assertSame([['unreadable' => 1], []], [$status['stuck'], $status['failed']]);
		$this->assertSame(['written' => 0, 'removed' => 0, 'failed' => 0, 'left' => false], $this->xmp()->run($this->uid()),
			'Not tried again by itself');

		// Taking all out ends, and says what is left.
		$this->settings()->setUserXmp($this->uid(), SettingsService::XMP_REMOVE);
		$this->assertSame(0, $this->xmp()->status($this->uid())['removing']);
		$this->xmp()->run($this->uid());
		$this->assertSame(SettingsService::XMP_OFF, $this->settings()->getUserXmp($this->uid()));
		$this->assertSame(['unreadable' => 1], $this->xmp()->status($this->uid())['stuck']);

		// Fixed, and asked again: it goes.
		$view->file_put_contents('anna.jpg.xmp', $written);
		$this->assertSame(1, $this->xmp()->holding($this->uid()));
		$this->settings()->setUserXmp($this->uid(), SettingsService::XMP_REMOVE);
		$this->xmp()->retry($this->uid());
		$this->assertSame(1, $this->xmp()->run($this->uid())['removed']);
		$this->assertFalse($view->file_exists('anna.jpg.xmp'));
		$this->assertSame(SettingsService::XMP_OFF, $this->settings()->getUserXmp($this->uid()));
		$this->assertSame([], $this->xmp()->status($this->uid())['stuck']);
	}

	/**
	 * Right after a switch of the model, the new one knows none of the
	 * photos: the names stay in them until it found and analyzed them, and
	 * the names came along.
	 */
	public function testRightAfterASwitchOfTheModelTheNamesStayInThePhotos(): void {
		$this->photoOfAnna('anna.jpg');
		$this->settings()->setUserXmp($this->uid(), SettingsService::XMP_SIDECAR);
		$this->xmp()->run($this->uid());

		$this->setAppValue(SettingsService::CURRENT_MODEL_KEY, '3');
		$this->config->setUserValue($this->uid(), 'facerecognition', 'full_image_scan_done', 'false');
		$this->assertSame(0, $this->xmp()->run($this->uid())['removed'], 'Before it found the photos');
		$this->scanImages();
		$this->assertSame(0, $this->xmp()->run($this->uid())['removed'], 'Before it analyzed them');
		$this->assertSame(['Anna'], XmpRegions::read($this->content('anna.jpg.xmp'))['names']);
		$this->assertSame(1, $this->xmp()->status($this->uid())['later']);
	}

	public function testThePhotosOfOthersAreNotWritten(): void {
		$this->photoOfAnna('anna.jpg');
		$files = $this->container->query(FileService::class);
		$notOwn = $this->createMock(FileService::class);
		$notOwn->method('getFileById')->willReturnCallback([$files, 'getFileById']);
		$notOwn->method('isUserFile')->willReturn(false);
		$xmp = new XmpService($this->settings(), $this->faces(), $this->images(),
			$this->container->query(XmpMapper::class), $this->container->query(WaitlistMapper::class), $notOwn,
			$this->container->query(\OCP\AppFramework\Utility\ITimeFactory::class),
			$this->container->query(\Psr\Log\LoggerInterface::class));
		$this->settings()->setUserXmp($this->uid(), SettingsService::XMP_SIDECAR);

		$this->assertSame(1, $xmp->run($this->uid())['failed']);
		$this->assertFalse((new View('/' . $this->uid() . '/files'))->file_exists('anna.jpg.xmp'));
		$this->assertSame(['not_own' => 1], $xmp->status($this->uid())['failed']);
	}

	/**
	 * A photo stored on its side, with the EXIF orientation that turns it
	 * upright: the analysis finds the face on the upright picture, and the
	 * region is where the face is on the picture as stored, as MWG wants it.
	 */
	public function testTheRegionOfAPhotoStoredOnItsSideIsOnThePictureAsStored(): void {
		$upright = imagecreatefromstring($this->wideLenna());
		// Turned counterclockwise to be stored: orientation 6 turns it back.
		$stored = imagerotate($upright, 90, 0);
		$this->rewrite('turned.jpg', self::withOrientation($this->jpegOf($stored), 6));
		$cluster = $this->nameTheFaceOf('turned.jpg', 'Anna');
		$this->assertNotNull($cluster);
		$image = $this->images()->findFromFile($this->uid(), self::MODEL_ID, $this->files['turned.jpg']);
		$meta = $this->images()->findMetaState($image->getId())['meta'];
		$this->assertSame([474, 316, 6, true], [$meta->width, $meta->height, $meta->orientation, $meta->rotated],
			'Analyzed upright');

		$this->settings()->setUserXmp($this->uid(), SettingsService::XMP_SIDECAR);
		$this->xmp()->run($this->uid());
		$read = XmpRegions::read($this->content('turned.jpg.xmp'));
		$this->assertSame(['w' => 316, 'h' => 474], $read['size'], 'The size as stored');

		// Upright the face is at the left; stored, the left went to the bottom.
		$up = $this->lennaArea(474, 316, 0);
		$this->assertAreaNear(['x' => $up['y'], 'y' => 1 - $up['x'], 'w' => $up['h'], 'h' => $up['w']], $read['regions'][0]['area']);
	}

	public function testTheJobWritesOnlyForWhoAskedForIt(): void {
		$this->photoOfAnna('anna.jpg');
		$this->context->user = $this->user;
		$generator = $this->container->query(XmpTask::class)->execute($this->context);
		foreach ($generator as $_) {
		}
		$this->assertFalse((new View('/' . $this->uid() . '/files'))->file_exists('anna.jpg.xmp'), 'Off by default');

		$this->settings()->setUserXmp($this->uid(), SettingsService::XMP_SIDECAR);
		$generator = $this->container->query(XmpTask::class)->execute($this->context);
		foreach ($generator as $_) {
		}
		$this->assertTrue((new View('/' . $this->uid() . '/files'))->file_exists('anna.jpg.xmp'));
	}

	public function testSwitchingTheAnalysisOffLeavesTheNamesInThePhotos(): void {
		$this->photoOfAnna('anna.jpg');
		$this->settings()->setUserXmp($this->uid(), SettingsService::XMP_SIDECAR);
		$this->xmp()->run($this->uid());

		$this->settings()->setUserEnabled(false, $this->uid());
		$this->runTask(DisabledUserRemovalTask::class);
		$this->runTask(XmpTask::class);

		$this->assertSame(['Anna'], XmpRegions::read($this->content('anna.jpg.xmp'))['names'],
			'The names stay, as the dialog of switching off says');
		$this->assertSame([], $this->xmpMapper()->findByUser($this->uid()), 'And the app forgets it wrote them');
	}

	public function testSwitchingTheAnalysisOffStillTakesOutWhatTheUserAskedToTakeOut(): void {
		$this->photoOfAnna('anna.jpg');
		$this->settings()->setUserXmp($this->uid(), SettingsService::XMP_SIDECAR);
		$this->xmp()->run($this->uid());

		// Take the names out, then switch the analysis off, before the job
		// ran: the analysis data goes first, on the next run.
		$this->settings()->setUserXmp($this->uid(), SettingsService::XMP_REMOVE);
		$this->settings()->setUserEnabled(false, $this->uid());
		$this->runTask(DisabledUserRemovalTask::class);
		$this->assertSame(0, $this->images()->countUserImages($this->uid(), $this->settings()->getCurrentFaceModel()),
			'The analysis data is gone');
		$this->runTask(XmpTask::class);

		$this->assertFalse((new View('/' . $this->uid() . '/files'))->file_exists('anna.jpg.xmp'),
			'The sidecar of the app is taken out all the same');
		$this->assertSame(SettingsService::XMP_OFF, $this->settings()->getUserXmp($this->uid()));
		$this->assertSame([], $this->xmpMapper()->findByUser($this->uid()));
	}

	public function testADeletedAccountLeavesNothingBehind(): void {
		$this->photoOfAnna('anna.jpg');
		$this->settings()->setUserXmp($this->uid(), SettingsService::XMP_SIDECAR);
		$this->xmp()->run($this->uid());
		$this->settings()->setUserXmp($this->uid(), SettingsService::XMP_REMOVE);

		$this->container->query(FaceManagementService::class)->deleteUser($this->uid());

		$this->assertSame([], $this->xmpMapper()->findByUser($this->uid()),
			'Nothing is kept to take out of photos that are gone');
	}

	// --- Helpers ------------------------------------------------------------

	private function runTask(string $class): void {
		$this->context->user = $this->user;
		foreach ($this->container->query($class)->execute($this->context) as $_) {
		}
	}

	private function xmpMapper(): XmpMapper {
		return $this->container->query(XmpMapper::class);
	}

	private function export(): array {
		$result = $this->container->query(BackupService::class)->export($this->uid());
		$this->assertTrue($result['written']);
		return $this->importer()->readFile($this->uid(), $result['path']);
	}

	private function importer(): ImportService {
		return $this->container->query(ImportService::class);
	}

	private function runWaitlist(): void {
		$this->context->user = $this->user;
		$generator = $this->container->query(WaitlistTask::class)->execute($this->context);
		foreach ($generator as $_) {
		}
		$this->assertTrue($generator->getReturn());
	}

	/** How many entries of the waitlist are in each state */
	private function waitlistStates(): array {
		$states = $this->container->query(WaitlistMapper::class)->countByState($this->uid());
		return array_filter($states);
	}

	/** The names of the persons on the photo, as the app knows them */
	private function namesOn(string $name): array {
		$names = [];
		foreach ($this->faces()->findFromFile($this->uid(), self::MODEL_ID, $this->files[$name]) as $face) {
			$names[] = $this->nameOfCluster($face->getCluster());
		}
		return $names;
	}

	/**
	 * A wide photo with lenna at its left, analyzed, its face named Anna.
	 *
	 * @return int the cluster
	 */
	private function photoOfAnna(string $name): int {
		$this->rewrite($name, $this->wideLenna());
		$cluster = $this->nameTheFaceOf($name, 'Anna');
		$this->assertNotNull($cluster);
		return $cluster;
	}

	private function nameTheFaceOf(string $name, string $person): ?int {
		$this->scanImages();
		$this->analyze(false);
		$this->runClustering();
		$faces = $this->faces()->findFromFile($this->uid(), self::MODEL_ID, $this->files[$name]);
		$this->assertCount(1, $faces, 'The analysis finds the face of ' . $name);
		$cluster = $faces[0]->getCluster();
		if (is_null($cluster)) {
			$cluster = $this->clusters()->create($this->uid(), self::MODEL_ID);
			$this->faces()->placeFace((int) $faces[0]->getId(), $cluster, true);
		}
		$this->clusters()->setPerson((int) $cluster, $this->persons()->findOrCreateByName($this->uid(), $person)->getId());
		return (int) $cluster;
	}

	/** lenna.jpg twice as big, at the left of a 474 x 316 photo */
	private function wideLenna(): string {
		$photo = imagecreatetruecolor(474, 316);
		imagefill($photo, 0, 0, imagecolorallocate($photo, 200, 200, 200));
		imagecopy($photo, imagescale(imagecreatefromstring($this->lenna()), 316, 316), 0, 0, 0, 0, 316, 316);
		return $this->jpegOf($photo);
	}

	/** Where the face of lenna is on the wide photo, as parts of it */
	private function lennaArea(int $width, int $height, int $left): array {
		$face = self::LENNA_FACE;
		return [
			'x' => ($left + 2 * ($face['x'] + $face['width'] / 2)) / $width,
			'y' => (2 * ($face['y'] + $face['height'] / 2)) / $height,
			'w' => 2 * $face['width'] / $width,
			'h' => 2 * $face['height'] / $height,
		];
	}

	private function assertAreaNear(array $expected, array $actual): void {
		foreach (['x', 'y', 'w', 'h'] as $key) {
			$this->assertEqualsWithDelta($expected[$key], $actual[$key], 0.05, $key . ': ' . json_encode($actual) . ' expected near ' . json_encode($expected));
		}
	}

	private function jpegOf($image): string {
		ob_start();
		imagejpeg($image, null, 95);
		return ob_get_clean();
	}

	/** The JPEG with an EXIF segment that holds nothing but the orientation */
	private static function withOrientation(string $jpeg, int $orientation): string {
		$tiff = 'MM' . pack('n', 42) . pack('N', 8)
			. pack('n', 1) . pack('n', 0x0112) . pack('n', 3) . pack('N', 1) . pack('n', $orientation) . pack('n', 0)
			. pack('N', 0);
		$payload = "Exif\0\0" . $tiff;
		return substr($jpeg, 0, 2) . "\xFF\xE1" . pack('n', strlen($payload) + 2) . $payload . substr($jpeg, 2);
	}

	private function rewrite(string $name, string $data): void {
		$view = new View('/' . $this->uid() . '/files');
		$view->file_put_contents($name, $data);
		$this->files[$name] = (int) $view->getFileInfo($name)->getId();
	}

	private function content(string $name): string {
		return (new View('/' . $this->uid() . '/files'))->file_get_contents($name);
	}

	private function xmp(): XmpService {
		return $this->container->query(XmpService::class);
	}

	private function settings(): SettingsService {
		return $this->container->query(SettingsService::class);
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

	private function uid(): string {
		return $this->user->getUID();
	}
}
