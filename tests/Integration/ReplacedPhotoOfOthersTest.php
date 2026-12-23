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

use OCP\Constants;
use OCP\Files\IRootFolder;
use OCP\IDBConnection;
use OCP\IUser;
use OCP\IUserManager;
use OCP\Share\IManager as IShareManager;
use OCP\Share\IShare;

use OCA\FaceRecognition\Db\Image;
use OCA\FaceRecognition\Db\ImageMapper;
use OCA\FaceRecognition\Service\FaceManagementService;
use OCA\FaceRecognition\Service\SettingsService;
use OCA\FaceRecognition\Service\XmpService;

/**
 * A photo that several accounts analyze, because it is shared with them or
 * is in a group folder, is one file with one file id, and each of them has
 * an image of its own for it. When one of them writes another picture into
 * it, what every one of them found is of the picture before: for each of
 * them the faces go, the names wait on the waitlist, and the new picture is
 * analyzed. Before, only the account that wrote was told, and its analysis
 * then took over the faces of the old picture from the others.
 *
 * The owner of the photo is the user of the test.
 *
 * @group DB
 */
class ReplacedPhotoOfOthersTest extends ManualFaceIntegrationTestCase {

	/** @var IUser */
	private $owner;

	/** @var IUser|null the account the photo is shared with */
	private $other;

	public function setUp(): void {
		parent::setUp();
		$this->setAppValue(SettingsService::HANDLE_SHARED_FILES_KEY, 'true');
		$this->setAppValue(SettingsService::REFINEMENT_ENABLED_KEY, 'false');
		// The events of the files come from the hooks, which the bootstrap
		// of the tests clears.
		\OC::$server->get(\OC\Files\Node\HookConnector::class)->viewToNode();

		$this->owner = $this->user;
		$this->other = \OC::$server->get(IUserManager::class)->createUser('testuser' . rand(0, PHP_INT_MAX), 'password');
		$this->config->setUserValue($this->other->getUID(), 'facerecognition', 'enabled', 'true');
		(new View('/' . $this->owner->getUID() . '/files'))->mkdir('album');
	}

	public function tearDown(): void {
		\OC_Hook::clear();
		$this->user = $this->owner;
		if (!is_null($this->other)) {
			$this->container->query(FaceManagementService::class)->resetAllForUser($this->other->getUID());
			$this->other->delete();
			$this->other = null;
		}
		parent::tearDown();
	}

	public function testWhenTheOwnerWritesAnotherPictureTheOtherAccountLooksAtItAgain(): void {
		$fileId = $this->sharedPhotoNamedByBoth();

		$this->loginAsUser($this->owner->getUID());
		(new View('/' . $this->owner->getUID() . '/files'))->file_put_contents('album/photo.jpg', $this->black());

		$this->assertLookedAtAgain($this->other, $fileId);
		$this->assertLookedAtAgain($this->owner, $fileId);
		$this->bothAnalyze();
		$this->assertNoFace($this->owner, $fileId);
		$this->assertNoFace($this->other, $fileId);
	}

	public function testWhenTheOtherAccountWritesAnotherPictureTheOwnerLooksAtItAgain(): void {
		$fileId = $this->sharedPhotoNamedByBoth();

		$this->loginAsUser($this->other->getUID());
		(new View('/' . $this->other->getUID() . '/files'))->file_put_contents('album/photo.jpg', $this->black());
		$this->loginAsUser($this->owner->getUID());

		$this->assertLookedAtAgain($this->owner, $fileId);
		$this->assertLookedAtAgain($this->other, $fileId);
		$this->bothAnalyze();
		$this->assertNoFace($this->owner, $fileId);
		$this->assertNoFace($this->other, $fileId);
	}

	public function testAnAccountWithTheAnalysisOffIsLeftAlone(): void {
		$fileId = $this->sharedPhotoNamedByBoth();
		$this->config->setUserValue($this->other->getUID(), 'facerecognition', 'enabled', 'false');

		$this->loginAsUser($this->owner->getUID());
		(new View('/' . $this->owner->getUID() . '/files'))->file_put_contents('album/photo.jpg', $this->black());

		$image = $this->imageOf($this->other, $fileId);
		$this->assertTrue($image->getIsProcessed(), 'Its data goes when the job removes it, as always');
		$this->assertSame([], $this->waitlistOf($this->other));
	}

	public function testTheNamesTheOwnerWritesIntoThePhotoAreNoChangeForTheOtherAccount(): void {
		$fileId = $this->sharedPhotoNamedByBoth();
		$this->container->query(SettingsService::class)->setUserXmp($this->owner->getUID(), SettingsService::XMP_EMBEDDED);
		$this->loginAsUser($this->owner->getUID());
		$done = $this->container->query(XmpService::class)->run($this->owner->getUID());
		$this->assertSame(1, $done['written'], 'Anna is written into the photo');

		$size = (int) (new View('/' . $this->owner->getUID() . '/files'))->filesize('album/photo.jpg');
		$imageMapper = $this->container->query(ImageMapper::class);
		foreach ([$this->owner, $this->other] as $user) {
			$image = $this->imageOf($user, $fileId);
			$this->assertTrue($image->getIsProcessed(), 'Not analyzed again, for ' . $user->getUID());
			$this->assertCount(1, $this->faceIdsOf($image->getId()));
			$this->assertSame($size, $imageMapper->findMeta($image->getId())->fileSize,
				'The new size in bytes is known, for ' . $user->getUID());
		}
		$this->assertSame([], $this->waitlistOf($this->other));
	}

	public function testAPhotoBackFromTheTrashIsBackForTheOtherAccountWithItsDecisions(): void {
		$fileId = $this->sharedPhotoNamedByBoth();
		$trashbin = new \OCA\Files_Trashbin\AppInfo\Application();
		$trashbin->boot(new \OC\AppFramework\Bootstrap\BootContext(
			new \OC\AppFramework\DependencyInjection\DIContainer('', [], \OC::$server)));
		try {
			$this->loginAsUser($this->owner->getUID());
			(new View('/' . $this->owner->getUID() . '/files'))->unlink('album/photo.jpg');
			$trash = \OCA\Files_Trashbin\Helper::getTrashFiles('/', $this->owner->getUID());
			$this->assertCount(1, $trash);
			$this->assertTrue(\OCA\Files_Trashbin\Trashbin::restore('photo.jpg.d' . $trash[0]->getMtime(), 'photo.jpg', $trash[0]->getMtime()));
		} finally {
			\OC\Files\Filesystem::getLoader()->removeStorageWrapper('oc_trashbin');
		}

		// The photo was gone for the other account as it was for its owner,
		// and it is back for both: it is an image of the account again, and
		// who it said the face is waits to be applied when it is analyzed.
		$image = $this->imageOf($this->other, $fileId);
		$this->assertNotNull($image, 'The photo is back for the other account');
		$this->assertFalse($image->getIsProcessed());
		$this->assertCount(1, $this->waitlistOf($this->other), 'Its decision is kept');
	}

	// --- Helpers ------------------------------------------------------------

	/**
	 * A photo of the owner in a folder shared with the other account, with
	 * write access, analyzed by both, and Anna to each of them.
	 *
	 * @return int the file id
	 */
	private function sharedPhotoNamedByBoth(): int {
		$this->loginAsUser($this->owner->getUID());
		$view = new View('/' . $this->owner->getUID() . '/files');
		$view->file_put_contents('album/photo.jpg', $this->lenna());
		$fileId = (int) $view->getFileInfo('album/photo.jpg')->getId();
		$this->share('album');

		$this->bothAnalyze();
		foreach ([$this->owner, $this->other] as $user) {
			$image = $this->imageOf($user, $fileId);
			$this->assertTrue($image->getIsProcessed());
			$faces = $this->faceIdsOf($image->getId());
			$this->assertCount(1, $faces, 'The face of lenna, for ' . $user->getUID());
			$this->asUser($user, function () use ($faces) {
				$this->setColumns($faces[0], ['cluster' => $this->clusterOf('Anna')]);
			});
		}
		return $fileId;
	}

	private function bothAnalyze(): void {
		foreach ([$this->owner, $this->other] as $user) {
			$this->asUser($user, function () {
				$this->scanImages();
				$this->analyze(true);
			});
		}
	}

	private function assertLookedAtAgain(IUser $user, int $fileId): void {
		$image = $this->imageOf($user, $fileId);
		$this->assertFalse($image->getIsProcessed(), 'The picture is analyzed again for ' . $user->getUID());
		$this->assertSame([], $this->faceIdsOf($image->getId()), 'The faces of the picture before go, for ' . $user->getUID());
		$this->assertCount(1, $this->waitlistOf($user), 'Anna waits on the waitlist of ' . $user->getUID());
	}

	private function assertNoFace(IUser $user, int $fileId): void {
		$image = $this->imageOf($user, $fileId);
		$this->assertTrue($image->getIsProcessed());
		$this->assertSame([], $this->faceIdsOf($image->getId()),
			'The new picture has no face, for ' . $user->getUID() . ', and nothing of the old one is taken over');
	}

	private function share(string $folder): void {
		$shareManager = $this->container->query(IShareManager::class);
		$share = $shareManager->newShare();
		$share->setNode($this->container->query(IRootFolder::class)->getUserFolder($this->owner->getUID())->get($folder))
			->setShareType(IShare::TYPE_USER)
			->setSharedBy($this->owner->getUID())
			->setSharedWith($this->other->getUID())
			->setPermissions(Constants::PERMISSION_ALL);
		$share = $shareManager->createShare($share);
		// Whether a share has to be accepted first depends on the server.
		$share = $shareManager->getShareById($share->getFullId());
		if ($share->getStatus() !== IShare::STATUS_ACCEPTED) {
			$shareManager->acceptShare($share, $this->other->getUID());
		}
	}

	/**
	 * Runs what is given as the background job of that account would: the
	 * helpers of the tests work on the user of the test.
	 */
	private function asUser(IUser $user, callable $what): void {
		$this->user = $user;
		try {
			$this->loginAsUser($user->getUID());
			$what();
		} finally {
			$this->user = $this->owner;
			$this->loginAsUser($this->owner->getUID());
		}
	}

	private function imageOf(IUser $user, int $fileId): Image {
		$imageMapper = $this->container->query(ImageMapper::class);
		$found = $imageMapper->findFromFile($user->getUID(), self::MODEL_ID, $fileId);
		$this->assertNotNull($found, 'An image of the photo for ' . $user->getUID());
		return $imageMapper->find($user->getUID(), $found->getId());
	}

	/** @return array[] the entries of the waitlist of the account */
	private function waitlistOf(IUser $user): array {
		$db = $this->container->query(IDBConnection::class);
		$qb = $db->getQueryBuilder();
		$qb->select('*')
			->from('facerecog_waitlist')
			->where($qb->expr()->eq('user', $qb->createNamedParameter($user->getUID())));
		$result = $qb->executeQuery();
		$rows = $result->fetchAll();
		$result->closeCursor();
		return $rows;
	}
}
