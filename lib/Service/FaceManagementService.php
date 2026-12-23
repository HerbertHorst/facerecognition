<?php
/**
 * @copyright Copyright (c) 2020, Matias De lellis <mati86dl@gmail.com>
 * @copyright Copyright (c) 2019, Branko Kokanovic <branko@kokanovic.org>
 *
 * @author Branko Kokanovic <branko@kokanovic.org>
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

namespace OCA\FaceRecognition\Service;

use OCP\IUser;
use OCP\IUserManager;

use OCA\FaceRecognition\Db\FaceMapper;
use OCA\FaceRecognition\Db\ImageMapper;
use OCA\FaceRecognition\Db\ClusterMapper;
use OCA\FaceRecognition\Db\PersonMapper;
use OCA\FaceRecognition\Db\WaitlistMapper;
use OCA\FaceRecognition\Db\XmpMapper;
use OCA\FaceRecognition\Db\ImportMapper;

use OCA\FaceRecognition\Service\RegroupService;
use OCA\FaceRecognition\Service\SettingsService;

/**
 * Background service. Both command and cron job are calling this service for long-running background operations.
 * Background processing for face recognition is comprised of several steps, called tasks. Each task is independent,
 * idempotent, DI-aware logic unit that yields. Since tasks are non-preemptive, they should yield from time to time, so we son't end up
 * working for more than given timeout.
 *
 * Tasks can be seen as normal sequential functions, but they are easier to work with,
 * reason about them and test them independently. Other than that, they are really glorified functions.
 */
class FaceManagementService {

	/** @var IUserManager */
	private $userManager;

	/** @var FaceMapper */
	private $faceMapper;

	/** @var ImageMapper */
	private $imageMapper;

	/** @var ClusterMapper */
	private $clusterMapper;

	/** @var PersonMapper */
	private $personMapper;

	/** @var SettingsService */
	private $settingsService;

	/** @var RegroupService */
	private $regroupService;

	/** @var WaitlistMapper */
	private $waitlistMapper;

	/** @var ImportMapper */
	private $importMapper;

	/** @var XmpMapper */
	private $xmpMapper;

	public function __construct(IUserManager    $userManager,
	                            FaceMapper      $faceMapper,
	                            ImageMapper     $imageMapper,
	                            ClusterMapper   $clusterMapper,
	                            PersonMapper    $personMapper,
	                            SettingsService $settingsService,
	                            RegroupService  $regroupService,
	                            WaitlistMapper  $waitlistMapper,
	                            ImportMapper    $importMapper,
	                            XmpMapper       $xmpMapper)
	{
		$this->waitlistMapper  = $waitlistMapper;
		$this->importMapper    = $importMapper;
		$this->xmpMapper       = $xmpMapper;
		$this->userManager     = $userManager;
		$this->faceMapper      = $faceMapper;
		$this->imageMapper     = $imageMapper;
		$this->clusterMapper   = $clusterMapper;
		$this->personMapper    = $personMapper;
		$this->settingsService = $settingsService;
		$this->regroupService  = $regroupService;
	}

	/**
	 * Check if the current model has data on db
	 *
	 * @param IUser|null $user Optional user to check
	 * @param Int $modelId Optional model to check
	 *
	 * @return bool
	 */
	public function hasData(?IUser $user = null, int $modelId = -1): bool {
		if ($modelId === -1) {
			$modelId = $this->settingsService->getCurrentFaceModel();
		}
		$eligible_users = $this->getEligiblesUserId($user);
		foreach ($eligible_users as $userId) {
			if ($this->hasDataForUser($userId, $modelId)) {
				return true;
			}
		}
		return false;
	}

	/**
	 * Check if the current model has data on db for user
	 *
	 * @param string $user ID of user to check
	 * @param Int $modelId model to check
	 *
	 * @return bool
	 */
	public function hasDataForUser(string $userId, int $modelId): bool {
		$facesCount = $this->faceMapper->countFaces($userId, $modelId);
		return ($facesCount > 0);
	}

	/**
	 * Deletes all faces, images and persons found. IF no user is given, resetting is executed for all users.
	 *
	 * @param IUser|null $user Optional user to execute resetting for
	 *
	 * @return void
	 */
	public function resetAll(?IUser $user = null): void {
		$eligible_users = $this->getEligiblesUserId($user);
		foreach($eligible_users as $user) {
			$this->resetAllForUser($user);
		}
	}

	/**
	 * Deletes all data of an account that is deleted, the record of what
	 * was written into the photos too: the photos are gone with it.
	 *
	 * @param string $userId
	 *
	 * @return void
	 */
	public function deleteUser(string $userId): void {
		$this->resetAllForUser($userId);
		$this->xmpMapper->deleteUser($userId);
	}

	/**
	 * Deletes all faces, images and persons found for a given user.
	 *
	 * @param string $user ID of user to execute resetting for
	 *
	 * @return void
	 */
	public function resetAllForUser(string $userId): void {
		// Everything goes, the waitlist with it: that is what --all, switching
		// the analysis off and deleting the account mean.
		$this->waitlistMapper->deleteUser($userId);
		$this->importMapper->deleteUser($userId);
		// What was written into the photos stays there: it is the user's
		// now, and the app no longer knows it wrote it. Unless the user
		// asked to take it out: that needs no analysis, and the job still
		// does it.
		if ($this->settingsService->getUserXmp($userId) !== SettingsService::XMP_REMOVE) {
			$this->xmpMapper->deleteUser($userId);
		}
		$this->faceMapper->deleteUserFaces($userId);
		$this->clusterMapper->deleteUserClusters($userId);
		$this->personMapper->deleteUserPersons($userId);
		$this->imageMapper->deleteUserImages($userId);

		$this->settingsService->setUserFullScanDone(false, $userId);
	}

	/**
	 * Deletes all faces, images and persons found. If no user is given, resetting is executed for all users.
	 *
	 * @param IUser|null $user Optional user to execute resetting for
	 * @param Int $modelId Optional model to clean
	 *
	 * @return void
	 */
	public function resetModel(?IUser $user = null, int $modelId = -1): void {
		if ($modelId === -1) {
			$modelId = $this->settingsService->getCurrentFaceModel();
		}
		$eligible_users = $this->getEligiblesUserId($user);
		foreach($eligible_users as $userId) {
			$this->resetModelForUser($userId, $modelId);
		}
	}

	/**
	 * Deletes all faces, images and persons found for a given user.
	 *
	 * @param string $user ID of user to execute resetting for
	 * @param Int $modelId model to clean
	 *
	 * @return void
	 */
	public function resetModelForUser(string $userId, $modelId): void {
		$this->clusterMapper->deleteUserModel($userId, $modelId);
		$this->faceMapper->deleteUserModel($userId, $modelId);
		$this->imageMapper->deleteUserModel($userId, $modelId);
		// The people whose clusters were all of that model are gone with them.
		$this->personMapper->deleteOrphaned($userId);

		$this->settingsService->setUserFullScanDone(false, $userId);
	}

	/**
	 * Reset error in images in order to re-analyze again.
	 * If no user is given, resetting is executed for all users.
	 *
	 * @param IUser|null $user Optional user to execute resetting for
	 *
	 * @return void
	 */
	public function resetImageErrors(?IUser $user = null): void {
		$eligible_users = $this->getEligiblesUserId($user);
		foreach($eligible_users as $userId) {
			$this->imageMapper->resetErrors($userId);
			$this->settingsService->setUserFullScanDone(false, $userId);
		}
	}

	/**
	 * Groups the faces again, keeping what the scope keeps, see RegroupService.
	 * If no user is given, it is done for all users.
	 *
	 * Keeping the names waits for the next run of the background job, which
	 * groups the faces right after taking them out of their clusters. The
	 * scopes that delete names do it now, because that is what was confirmed.
	 *
	 * @param IUser|null $user Optional user to execute resetting for
	 * @param string $scope One of RegroupService::SCOPES
	 */
	public function resetClusters(?IUser $user = null, string $scope = RegroupService::KEEP_NAMED): void {
		foreach ($this->getEligiblesUserId($user) as $userId) {
			if ($scope === RegroupService::KEEP_NAMED) {
				$this->regroupService->scheduleRegroup($userId, $scope);
			} else {
				$this->regroupService->regroup($userId, $scope);
			}
		}
	}

	/**
	 * What a reset would cost, summed over the given user or all users, for
	 * the question asked before it.
	 *
	 * @param string $what 'clustering', 'model' or 'all'
	 * @param string $scope For 'clustering', one of RegroupService::SCOPES
	 *
	 * @return array{accounts: int, persons: int, personsLost: int, manualFaces: int}
	 */
	public function describeReset(?IUser $user, string $what, string $scope = RegroupService::KEEP_NAMED): array {
		$modelId = $this->settingsService->getCurrentFaceModel();
		$total = ['accounts' => 0, 'persons' => 0, 'personsLost' => 0, 'manualFaces' => 0];
		foreach ($this->getEligiblesUserId($user) as $userId) {
			$persons = $this->personMapper->countAllPersons($userId);
			switch ($what) {
				case 'clustering':
					$lost = $this->regroupService->describe($userId, $scope)['personsLost'];
					break;
				case 'model':
					$lost = $this->personMapper->countPersonsLostWithModel($userId, $modelId);
					break;
				default:
					$lost = $persons;
					break;
			}
			$manual = $this->faceMapper->countManualFacesOfUser($userId);
			if ($persons > 0 || $manual > 0) {
				$total['accounts']++;
			}
			$total['persons'] += $persons;
			$total['personsLost'] += $lost;
			$total['manualFaces'] += $manual;
		}
		return $total;
	}

	/**
	 * Marks all the images as not refined, so the refinement pass analyzes them
	 * again with the current model (e.g. after increasing the size of the
	 * images). The faces and clusters are kept.
	 * If no user is given, resetting is executed for all users.
	 *
	 * @param IUser|null $user Optional user to execute resetting for
	 *
	 * @return void
	 */
	public function resetRefined(?IUser $user = null): void {
		$model = $this->settingsService->getCurrentFaceModel();
		$eligible_users = $this->getEligiblesUserId($user);
		foreach($eligible_users as $userId) {
			$this->imageMapper->resetRefined($userId, $model);
		}
	}

	/**
	 * Eliminate all faces relations with person.
	 *
	 * @param string $user ID of user to execute resetting for
	 *
	 * @return void
	 */
	public function resetClustersForUser(string $userId): void {
		$model = $this->settingsService->getCurrentFaceModel();

		$this->faceMapper->unsetClustersRelationForUser($userId, $model);
		$this->clusterMapper->deleteUserClusters($userId);
		$this->personMapper->deleteUserPersons($userId);
	}

	/**
	 * Get an array with the eligibles users taking into account the user argument,
	 * or all users.
	 *
	 * @param IUser|null $user Optional user to get specific user.
	 */
	private function getEligiblesUserId(?IUser $user = null): array {
		$eligible_users = array();
		if (is_null($user)) {
			$this->userManager->callForAllUsers(function (IUser $user) use (&$eligible_users) {
				$eligible_users[] = $user->getUID();
			});
		} else {
			$eligible_users[] = $user->getUID();
		}
		return $eligible_users;
	}

}