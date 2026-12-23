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

use OC\Files\Node\NonExistingFile;
use OC\Files\View;

use OCP\Constants;
use OCP\Files\Events\Node\BeforeNodeDeletedEvent;
use OCP\Files\Events\Node\NodeDeletedEvent;
use OCP\Files\Events\Node\NodeWrittenEvent;
use OCP\Files\IRootFolder;
use OCP\IUser;
use OCP\IUserManager;
use OCP\Share\Events\ShareCreatedEvent;
use OCP\Share\Events\ShareDeletedEvent;
use OCP\Share\IManager as IShareManager;
use OCP\Share\IShare;

use OCA\FaceRecognition\BackgroundJob\Tasks\StaleImagesRemovalTask;
use OCA\FaceRecognition\Db\ClusterMapper;
use OCA\FaceRecognition\Db\FaceMapper;
use OCA\FaceRecognition\Db\Image;
use OCA\FaceRecognition\Db\ImageMapper;
use OCA\FaceRecognition\Db\PersonMapper;
use OCA\FaceRecognition\Listener\PostDeleteListener;
use OCA\FaceRecognition\Listener\PostWriteListener;
use OCA\FaceRecognition\Listener\SharedAccessListener;
use OCA\FaceRecognition\Service\SettingsService;
use OCA\FaceRecognition\Service\SharedFacesService;

/**
 * Photos another account shares: analyzed by the account they are shared
 * with only when it asks for it, with the names of the other account as
 * proposals, and with its faces to correct only when that account allows it.
 *
 * The owner of the photos is the user of the test, the other account is the
 * one they are shared with.
 *
 * @group DB
 */
class SharedFilesTest extends ManualFaceIntegrationTestCase {

	/** @var IUser the owner of the photos */
	private $owner;

	/** @var IUser|null the account the photos are shared with */
	private $other;

	public function setUp(): void {
		parent::setUp();
		$this->owner = $this->user;

		$username = 'shareduser' . rand(0, PHP_INT_MAX);
		$this->other = \OC::$server->get(IUserManager::class)->createUser($username, 'password');
		$this->config->setUserValue($username, 'facerecognition', 'enabled', 'true');

		(new View('/' . $this->owner->getUID() . '/files'))->mkdir('album');
	}

	public function tearDown(): void {
		$this->user = $this->owner;
		if (!is_null($this->other)) {
			$this->container->query('OCA\FaceRecognition\Service\FaceManagementService')->resetAllForUser($this->other->getUID());
			$this->other->delete();
			$this->other = null;
		}
		parent::tearDown();
	}

	// --- Photos shared with an account are analyzed only if it asks for it --

	public function testSharedPhotosAreLeftAloneByDefault() {
		$fileId = $this->ownerSharesAPhoto();

		$this->asOther(function () {
			$this->scanImages();
		});

		$this->assertNull($this->imageOf($this->other, $fileId), 'A shared photo is not analyzed unless the account asks for it');
		$this->assertNotNull($this->imageOf($this->owner, $fileId));
	}

	public function testAnAccountCanAskForTheSharedPhotos() {
		$fileId = $this->ownerSharesAPhoto();
		$this->ownerAnalyzes();

		$this->otherAsksForSharedPhotos();
		$this->asOther(function () {
			$this->scanImages();
			$this->analyze(true);
		});

		$image = $this->imageOf($this->other, $fileId);
		$this->assertNotNull($image, 'The shared photo is one of the account now');
		$this->assertTrue($image->getIsProcessed());

		// The faces are its own: the same the owner has, in no cluster.
		$faceMapper = $this->container->query(FaceMapper::class);
		$mine = $faceMapper->findByImage($image->getId());
		$theirs = $faceMapper->findByImage($this->imageOf($this->owner, $fileId)->getId());
		$this->assertCount(count($theirs), $mine);
		$this->assertGreaterThan(0, count($mine));
		$this->assertNull($mine[0]->getCluster());
	}

	public function testAskingAndNotAskingAnyMoreAreFollowedByTheScans() {
		$settings = $this->container->query(SettingsService::class);
		$fileId = $this->ownerSharesAPhoto();
		$otherId = $this->other->getUID();

		$this->asOther(function () {
			$this->scanImages();
		});
		$this->assertTrue($settings->getUserFullScanDone($otherId));

		$controller = $this->sharedController($otherId);
		$status = $controller->set(true)->getData();
		$this->assertTrue($status['handleShared']);
		$this->assertFalse($status['sharedEdit']);
		$this->assertFalse($settings->getUserFullScanDone($otherId), 'The photos shared are looked for on the next run');

		$this->asOther(function () {
			$this->scanImages();
		});
		$this->assertNotNull($this->imageOf($this->other, $fileId));

		$status = $controller->set(false)->getData();
		$this->assertFalse($status['handleShared']);
		$this->assertTrue($settings->getNeedRemoveStaleImages($otherId), 'What is not analyzed any more is forgotten on the next run');

		$this->asOther(function () {
			$this->removeStaleImages();
		});
		$this->assertNull($this->imageOf($this->other, $fileId));
		$this->assertNotNull($this->imageOf($this->owner, $fileId), 'The owner keeps the photo');
	}

	public function testTheAdministratorCanStillAskForEverybody() {
		$fileId = $this->ownerSharesAPhoto();
		$this->setAppValue(SettingsService::HANDLE_SHARED_FILES_KEY, 'true');

		$status = $this->sharedController($this->other->getUID())->status()->getData();
		$this->assertTrue($status['forced']);

		$this->asOther(function () {
			$this->scanImages();
		});
		$this->assertNotNull($this->imageOf($this->other, $fileId));
	}

	// --- What happens to a shared photo reaches every account that has it ---

	public function testANewShareIsLookedForOnTheNextRun() {
		$settings = $this->container->query(SettingsService::class);
		$otherId = $this->other->getUID();
		$this->otherAsksForSharedPhotos();
		$settings->setUserFullScanDone(true, $otherId);
		$settings->setNeedRemoveStaleImages(false, $otherId);

		$this->upload('album/first.jpg', $this->lenna());
		$share = $this->share('album', Constants::PERMISSION_ALL);
		$listener = $this->container->query(SharedAccessListener::class);
		$listener->handle(new ShareCreatedEvent($share));
		$this->assertFalse($settings->getUserFullScanDone($otherId));

		$listener->handle(new ShareDeletedEvent($share));
		$this->assertTrue($settings->getNeedRemoveStaleImages($otherId));
	}

	public function testAShareToAnAccountThatDidNotAskChangesNothing() {
		$settings = $this->container->query(SettingsService::class);
		$otherId = $this->other->getUID();
		$settings->setUserFullScanDone(true, $otherId);

		$this->upload('album/first.jpg', $this->lenna());
		$share = $this->share('album', Constants::PERMISSION_ALL);
		$this->container->query(SharedAccessListener::class)->handle(new ShareCreatedEvent($share));

		$this->assertTrue($settings->getUserFullScanDone($otherId));
	}

	public function testAPhotoPutIntoASharedFolderIsNewToTheOtherAccountToo() {
		$this->ownerSharesAPhoto();
		$this->otherAsksForSharedPhotos();

		// The owner uploads another one, and the app is told as it is on a
		// server: once, for the account that wrote.
		$this->loginAsUser($this->owner->getUID());
		$view = new View('/' . $this->owner->getUID() . '/files');
		$view->file_put_contents('album/second.jpg', $this->lennaScaled(2));
		$node = $this->nodeOfOwner('album/second.jpg');
		$this->container->query(PostWriteListener::class)->handle(new NodeWrittenEvent($node));

		$this->assertNotNull($this->imageOf($this->owner, $node->getId()));
		$this->assertNotNull($this->imageOf($this->other, $node->getId()), 'The account the folder is shared with has the photo as well');
	}

	public function testAPhotoPutIntoASharedFolderIsNotForAnAccountThatDidNotAsk() {
		$this->ownerSharesAPhoto();

		$this->loginAsUser($this->owner->getUID());
		$view = new View('/' . $this->owner->getUID() . '/files');
		$view->file_put_contents('album/second.jpg', $this->lennaScaled(2));
		$node = $this->nodeOfOwner('album/second.jpg');
		$this->container->query(PostWriteListener::class)->handle(new NodeWrittenEvent($node));

		$this->assertNotNull($this->imageOf($this->owner, $node->getId()));
		$this->assertNull($this->imageOf($this->other, $node->getId()));
	}

	public function testAPhotoTheOtherAccountUploadsIntoTheSharedFolderIsTheirsAndTheOwners() {
		$this->ownerSharesAPhoto();
		$this->otherAsksForSharedPhotos();

		$otherId = $this->other->getUID();
		$this->loginAsUser($otherId);
		$folder = $this->container->query(IRootFolder::class)->getUserFolder($otherId);
		$node = $folder->get('album')->newFile('third.jpg', $this->lennaScaled(2));
		$this->container->query(PostWriteListener::class)->handle(new NodeWrittenEvent($node));

		$this->assertNotNull($this->imageOf($this->owner, $node->getId()), 'It is a file of the owner of the folder');
		$this->assertNotNull($this->imageOf($this->other, $node->getId()), 'And one the account that uploaded it analyzes');
	}

	public function testAPhotoWrittenAgainIsAnalyzedAgainInEveryAccount() {
		$fileId = $this->ownerSharesAPhoto();
		$this->ownerAnalyzes();
		$this->otherAsksForSharedPhotos();
		$this->asOther(function () {
			$this->scanImages();
			$this->analyze(true);
		});
		$this->assertTrue($this->imageOf($this->other, $fileId)->getIsProcessed());

		$this->loginAsUser($this->owner->getUID());
		$view = new View('/' . $this->owner->getUID() . '/files');
		$view->file_put_contents('album/first.jpg', $this->black());
		$this->container->query(PostWriteListener::class)->handle(new NodeWrittenEvent($this->nodeOfOwner('album/first.jpg')));

		$this->assertFalse($this->imageOf($this->owner, $fileId)->getIsProcessed());
		$other = $this->imageOf($this->other, $fileId);
		$this->assertFalse($other->getIsProcessed(), 'What the other account found is of the picture before');
		$this->assertCount(0, $this->container->query(FaceMapper::class)->findByImage($other->getId()));
	}

	public function testAPhotoDeletedIsGoneInEveryAccount() {
		$fileId = $this->ownerSharesAPhoto();
		$this->otherAsksForSharedPhotos();
		$this->asOther(function () {
			$this->scanImages();
		});
		$this->assertNotNull($this->imageOf($this->other, $fileId));

		$this->loginAsUser($this->owner->getUID());
		$node = $this->nodeOfOwner('album/first.jpg');
		$listener = $this->container->query(PostDeleteListener::class);
		$listener->handle(new BeforeNodeDeletedEvent($node));
		// As the server tells it: what is gone is a node that does not
		// exist, that still knows what it was.
		$gone = new NonExistingFile($this->container->query(IRootFolder::class),
			new View(''), $node->getPath(), $node->getFileInfo());
		$node->delete();
		$listener->handle(new NodeDeletedEvent($gone));

		$this->assertNull($this->imageOf($this->owner, $fileId));
		$this->assertNull($this->imageOf($this->other, $fileId), 'The other account does not keep a photo that is gone');
	}

	public function testAPhotoNotSharedAnyMoreIsForgottenByTheScan() {
		$fileId = $this->ownerSharesAPhoto();
		$this->otherAsksForSharedPhotos();
		$this->asOther(function () {
			$this->scanImages();
		});
		$this->assertNotNull($this->imageOf($this->other, $fileId));

		$shareManager = $this->container->query(IShareManager::class);
		foreach ($shareManager->getSharesBy($this->owner->getUID(), IShare::TYPE_USER) as $share) {
			$shareManager->deleteShare($share);
			$this->container->query(SharedAccessListener::class)->handle(new ShareDeletedEvent($share));
		}

		$settings = $this->container->query(SettingsService::class);
		$this->assertTrue($settings->getNeedRemoveStaleImages($this->other->getUID()));
		$this->asOther(function () {
			$this->removeStaleImages();
		});
		$this->assertNull($this->imageOf($this->other, $fileId));
		$this->assertNotNull($this->imageOf($this->owner, $fileId));
	}

	// --- The names of the other account are proposals -----------------------

	public function testTheNameTheOwnerGaveIsProposedForTheSameFace() {
		[$fileId, $ownerFace, $otherFace] = $this->bothHaveTheFace('Lenna');

		$shared = $this->container->query(SharedFacesService::class);
		$otherId = $this->other->getUID();
		$others = $shared->findFacesOfOthers($otherId, self::MODEL_ID, $fileId);
		$this->assertArrayHasKey($this->owner->getUID(), $others);

		$faces = $this->container->query(FaceMapper::class)->findByImage($this->imageOf($this->other, $fileId)->getId());
		$suggestions = $shared->suggestNamesForFaces($faces, $others);
		$this->assertEquals('Lenna', $suggestions[$otherFace]['name']);
		$this->assertEquals($this->owner->getUID(), $suggestions[$otherFace]['user']);

		// Nothing was done with it: the face of the account is still nobody.
		$this->assertNull($this->row($otherFace)['cluster']);
		$this->assertCount(0, $this->container->query(PersonMapper::class)->findAll($otherId, self::MODEL_ID));
	}

	public function testTheNamesAreProposedForTheGroupTheFaceIsIn() {
		[$fileId, $ownerFace, $otherFace] = $this->bothHaveTheFace('Lenna');
		$otherId = $this->other->getUID();

		$clusterMapper = $this->container->query(ClusterMapper::class);
		$clusterId = $clusterMapper->create($otherId, self::MODEL_ID);
		$this->setColumns($otherFace, ['cluster' => $clusterId]);
		$empty = $clusterMapper->create($otherId, self::MODEL_ID);

		$shared = $this->container->query(SharedFacesService::class);
		$suggestions = $shared->suggestNamesForClusters($otherId, self::MODEL_ID, [$clusterId, $empty]);
		$this->assertArrayNotHasKey($empty, $suggestions);
		$this->assertCount(1, $suggestions[$clusterId]);
		$this->assertEquals('Lenna', $suggestions[$clusterId][0]['name']);
		$this->assertEquals($this->owner->getUID(), $suggestions[$clusterId][0]['user']);
		$this->assertEquals(1, $suggestions[$clusterId][0]['faces']);

		// The owner is proposed nothing by an account that named nobody.
		$ownerCluster = (int) $this->row($ownerFace)['cluster'];
		$this->assertSame([], $shared->suggestNamesForClusters($this->owner->getUID(), self::MODEL_ID, [$ownerCluster]));
	}

	public function testAFaceTheOwnerIgnoresProposesNothing() {
		[$fileId, $ownerFace, $otherFace] = $this->bothHaveTheFace('Lenna');
		$ownerCluster = (int) $this->row($ownerFace)['cluster'];
		$this->container->query(ClusterMapper::class)->setVisibility($ownerCluster, false);

		$shared = $this->container->query(SharedFacesService::class);
		$this->assertSame([], $shared->findFacesOfOthers($this->other->getUID(), self::MODEL_ID, $fileId));
	}

	// --- The faces of another account are corrected only if it allows it ----

	public function testTheFacesOfAnotherAccountAreNotToBeCorrectedByDefault() {
		[$fileId, $ownerFace] = $this->bothHaveTheFace('Lenna');

		$shared = $this->container->query(SharedFacesService::class);
		$result = $shared->nameFaceOfOther($this->other->getUID(), $ownerFace, 'Somebody else');
		$this->assertEquals(403, $result['status']);
		$this->assertEquals('not_allowed', $result['error']);
		$this->assertEquals('Lenna', $this->nameOfCluster($this->row($ownerFace)['cluster']));
	}

	public function testTheFacesOfAnotherAccountAreCorrectedWhenItAllowsIt() {
		[$fileId, $ownerFace] = $this->bothHaveTheFace('Lenna');
		$settings = $this->container->query(SettingsService::class);
		$settings->setUserSharedEdit(true, $this->owner->getUID());
		$before = (int) $this->row($ownerFace)['cluster'];
		// Another face of the same person, that stays who it is.
		$stays = $this->insertRescanFace($this->imageOf($this->owner, $fileId)->getId(), ['x' => 1, 'y' => 1, 'width' => 20, 'height' => 20]);
		$this->setColumns((int) $stays->getId(), ['cluster' => $before]);

		$shared = $this->container->query(SharedFacesService::class);
		$result = $shared->nameFaceOfOther($this->other->getUID(), $ownerFace, 'Somebody else');
		$this->assertEquals(200, $result['status']);
		$this->assertEquals('Somebody else', $result['personName']);

		$row = $this->row($ownerFace);
		$this->assertNotEquals($before, $row['cluster'], 'Only that face moves, to a group of its own');
		$this->assertEquals('Somebody else', $this->nameOfCluster($row['cluster']));
		$this->assertTrue($row['is_manual'], 'A decision, kept as one');
		$this->assertEquals('Lenna', $this->nameOfCluster($this->row((int) $stays->getId())['cluster']));

		// And the name is taken away again.
		$result = $shared->nameFaceOfOther($this->other->getUID(), $ownerFace, null);
		$this->assertEquals(200, $result['status']);
		$this->assertNull($this->nameOfCluster($this->row($ownerFace)['cluster']));
		$this->assertCount(0, array_filter($this->container->query(PersonMapper::class)->findAll($this->owner->getUID(), self::MODEL_ID), function ($person) {
			return $person->getName() === 'Somebody else';
		}), 'A person nobody is any more is not kept');
	}

	public function testAReadOnlyShareIsNotEnoughToCorrect() {
		[$fileId, $ownerFace] = $this->bothHaveTheFace('Lenna', Constants::PERMISSION_READ);
		$this->container->query(SettingsService::class)->setUserSharedEdit(true, $this->owner->getUID());

		$shared = $this->container->query(SharedFacesService::class);
		$result = $shared->nameFaceOfOther($this->other->getUID(), $ownerFace, 'Somebody else');
		$this->assertEquals(403, $result['status']);
		$this->assertEquals('read_only', $result['error']);
		$this->assertEquals('Lenna', $this->nameOfCluster($this->row($ownerFace)['cluster']));
	}

	public function testAFaceOfAPhotoThatIsNotSharedIsNotThere() {
		$image = $this->upload('private.jpg', $this->lenna());
		$this->ownerAnalyzes();
		$face = $this->faceIdsOf($image->getId())[0];
		$this->setColumns($face, ['cluster' => $this->clusterOf('Lenna')]);
		$this->container->query(SettingsService::class)->setUserSharedEdit(true, $this->owner->getUID());

		$shared = $this->container->query(SharedFacesService::class);
		$result = $shared->nameFaceOfOther($this->other->getUID(), $face, 'Somebody else');
		$this->assertEquals(404, $result['status']);
		$this->assertEquals('Lenna', $this->nameOfCluster($this->row($face)['cluster']));
	}

	public function testOnesOwnFacesAreNotCorrectedThisWay() {
		[$fileId, $ownerFace] = $this->bothHaveTheFace('Lenna');
		$result = $this->container->query(SharedFacesService::class)->nameFaceOfOther($this->owner->getUID(), $ownerFace, 'Somebody else');
		$this->assertEquals(400, $result['status']);
	}

	// --- Helpers ------------------------------------------------------------

	/**
	 * The owner has a photo in a folder shared with the other account.
	 *
	 * @return int the file id of the photo
	 */
	private function ownerSharesAPhoto(int $permissions = Constants::PERMISSION_ALL): int {
		$image = $this->upload('album/first.jpg', $this->lenna());
		$this->share('album', $permissions);
		return (int) $image->getFile();
	}

	/**
	 * Both accounts analyzed the shared photo, and the owner said who is on it.
	 *
	 * @return int[] the file id, the face of the owner and the one of the other account
	 */
	private function bothHaveTheFace(string $name, int $permissions = Constants::PERMISSION_ALL): array {
		$fileId = $this->ownerSharesAPhoto($permissions);
		$this->ownerAnalyzes();
		$ownerFace = $this->faceIdsOf($this->imageOf($this->owner, $fileId)->getId())[0];
		$this->setColumns($ownerFace, ['cluster' => $this->clusterOf($name)]);

		$this->otherAsksForSharedPhotos();
		$this->asOther(function () {
			$this->scanImages();
			$this->analyze(true);
		});
		$otherFace = $this->faceIdsOf($this->imageOf($this->other, $fileId)->getId())[0];

		return [$fileId, $ownerFace, $otherFace];
	}

	private function share(string $folder, int $permissions): IShare {
		$this->loginAsUser($this->owner->getUID());
		$shareManager = $this->container->query(IShareManager::class);
		$share = $shareManager->newShare();
		$share->setNode($this->nodeOfOwner($folder))
			->setShareType(IShare::TYPE_USER)
			->setSharedBy($this->owner->getUID())
			->setSharedWith($this->other->getUID())
			->setPermissions($permissions);
		$share = $shareManager->createShare($share);
		// Whether a share has to be accepted first depends on the server.
		$share = $shareManager->getShareById($share->getFullId());
		if ($share->getStatus() !== IShare::STATUS_ACCEPTED) {
			$share = $shareManager->acceptShare($share, $this->other->getUID());
		}
		return $share;
	}

	private function nodeOfOwner(string $path) {
		return $this->container->query(IRootFolder::class)->getUserFolder($this->owner->getUID())->get($path);
	}

	private function ownerAnalyzes(): void {
		$this->user = $this->owner;
		$this->loginAsUser($this->owner->getUID());
		$this->analyze(true);
	}

	private function otherAsksForSharedPhotos(): void {
		$this->container->query(SettingsService::class)->setUserHandleSharedFiles(true, $this->other->getUID());
	}

	/**
	 * Runs what is given as the background job of the other account would.
	 */
	private function asOther(callable $what): void {
		$this->user = $this->other;
		try {
			$what();
		} finally {
			$this->user = $this->owner;
			$this->loginAsUser($this->owner->getUID());
		}
	}

	private function removeStaleImages(): void {
		$this->context->user = $this->user;
		$this->context->propertyBag['run_mode'] = 'default-mode';
		$task = $this->container->query(StaleImagesRemovalTask::class);
		$generator = $task->execute($this->context);
		foreach ($generator as $_) {
		}
		$this->assertTrue($generator->getReturn());
	}

	private function imageOf(IUser $user, int $fileId): ?Image {
		$imageMapper = $this->container->query(ImageMapper::class);
		$found = $imageMapper->findFromFile($user->getUID(), self::MODEL_ID, $fileId);
		return is_null($found) ? null : $imageMapper->find($user->getUID(), $found->getId());
	}

	private function sharedController(string $userId) {
		return new \OCA\FaceRecognition\Controller\SharedController(
			'facerecognition',
			$this->container->query('OCP\IRequest'),
			$this->container->query(SettingsService::class),
			$userId);
	}

}
