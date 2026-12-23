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

namespace OCA\FaceRecognition\Service;

use OCA\FaceRecognition\Db\ClusterMapper;
use OCA\FaceRecognition\Db\FaceMapper;
use OCA\FaceRecognition\Db\ManualRegionMapper;
use OCA\FaceRecognition\Db\PersonMapper;
use OCA\FaceRecognition\Db\WaitlistMapper;
use OCA\FaceRecognition\Db\ImportMapper;

/**
 * Puts the faces of a user in clusters again, keeping what the user decided.
 *
 * There are three scopes, from the one that keeps the most to the one that
 * keeps nothing:
 *
 *  - KEEP_NAMED: only the faces of the clusters nobody named or hid are
 *    grouped again. Every decision of the user stays, and a named cluster can
 *    still take in faces of what was regrouped. This is what a change of the
 *    clustering settings does.
 *  - KEEP_MANUAL: only what the user set face by face stays (the faces they
 *    marked, named one by one, ignored one by one, or took out of a person).
 *    The rest, named clusters and hidden ones included, is grouped again, and
 *    a person left without any cluster in any model is deleted.
 *  - KEEP_NONE: no decision stays, in any model. The faces the analysis found
 *    stay, so no photo has to be analyzed again, but the ones only the user
 *    put there are deleted, every flag of theirs is cleared, and every cluster
 *    and person of the user is deleted.
 *
 * The first two only touch the current model: the other models keep what they
 * have, so switching back to one of them finds it as it was.
 *
 * Nothing here groups anything: it only takes faces out of their clusters.
 * The next run of the clustering puts them back, with the current settings.
 */
class RegroupService {

	public const KEEP_NAMED = 'named';
	public const KEEP_MANUAL = 'manual';
	public const KEEP_NONE = 'none';

	public const SCOPES = [self::KEEP_NAMED, self::KEEP_MANUAL, self::KEEP_NONE];

	/** @var FaceMapper */
	private $faceMapper;

	/** @var ClusterMapper */
	private $clusterMapper;

	/** @var PersonMapper */
	private $personMapper;

	/** @var ManualRegionMapper */
	private $regionMapper;

	/** @var SettingsService */
	private $settingsService;

	/** @var WaitlistMapper */
	private $waitlistMapper;

	/** @var ImportMapper */
	private $importMapper;

	public function __construct(FaceMapper         $faceMapper,
	                            ClusterMapper      $clusterMapper,
	                            PersonMapper       $personMapper,
	                            ManualRegionMapper $regionMapper,
	                            SettingsService    $settingsService,
	                            WaitlistMapper     $waitlistMapper,
	                            ImportMapper       $importMapper) {
		$this->waitlistMapper  = $waitlistMapper;
		$this->importMapper    = $importMapper;
		$this->faceMapper      = $faceMapper;
		$this->clusterMapper   = $clusterMapper;
		$this->personMapper    = $personMapper;
		$this->regionMapper    = $regionMapper;
		$this->settingsService = $settingsService;
	}

	public static function isScope(?string $scope): bool {
		return in_array($scope, self::SCOPES, true);
	}

	/**
	 * Takes the faces of the user out of their clusters according to the scope,
	 * right now. Any regrouping that was waiting for the next run is done by it.
	 */
	public function regroup(string $userId, string $scope): void {
		if (!self::isScope($scope)) {
			throw new \InvalidArgumentException('Unknown scope: ' . $scope);
		}

		$modelId = $this->settingsService->getCurrentFaceModel();

		switch ($scope) {
			case self::KEEP_NAMED:
				$this->faceMapper->unsetClustersOfUndecided($userId, $modelId);
				$this->clusterMapper->deleteOrphaned($userId);
				break;
			case self::KEEP_MANUAL:
				$this->faceMapper->unsetClustersKeepingManual($userId, $modelId);
				$this->clusterMapper->deleteOrphaned($userId);
				$this->personMapper->deleteOrphaned($userId);
				break;
			case self::KEEP_NONE:
				// Nothing of the user's decisions is left, and nothing that
				// waits to come back either.
				$this->waitlistMapper->deleteUser($userId);
				$this->importMapper->deleteUser($userId);
				$this->regionMapper->deleteUserRegions($userId);
				$this->faceMapper->deleteMarkingsOfUser($userId);
				$this->faceMapper->forgetDecisionsOfUser($userId);
				$this->clusterMapper->deleteUserClusters($userId);
				$this->personMapper->deleteUserPersons($userId);
				break;
		}

		$this->settingsService->setRegroupScope(null, $userId);
	}

	/**
	 * Leaves a regrouping for the next run of the background job. Used for the
	 * users who are not asked, when a setting of the clustering changes.
	 */
	public function scheduleRegroup(string $userId, string $scope): void {
		if (!self::isScope($scope)) {
			throw new \InvalidArgumentException('Unknown scope: ' . $scope);
		}
		$this->settingsService->setRegroupScope($scope, $userId);
	}

	/**
	 * What the scope would cost the user, for the dialog that asks for it.
	 *
	 * @return array{persons: int, personsKept: int, personsLost: int, manualFaces: int}
	 */
	public function describe(string $userId, string $scope): array {
		$modelId = $this->settingsService->getCurrentFaceModel();
		$persons = $this->personMapper->countAllPersons($userId);

		switch ($scope) {
			case self::KEEP_NAMED:
				$kept = $persons;
				break;
			case self::KEEP_MANUAL:
				$kept = $this->personMapper->countPersonsKeptByManualFaces($userId, $modelId);
				break;
			default:
				$kept = 0;
				break;
		}

		return [
			'persons'     => $persons,
			'personsKept' => $kept,
			'personsLost' => $persons - $kept,
			'manualFaces' => $this->faceMapper->countManualFacesOfUser($userId),
		];
	}
}
