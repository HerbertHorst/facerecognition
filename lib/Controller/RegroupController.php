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

namespace OCA\FaceRecognition\Controller;

use OCP\AppFramework\Controller;
use OCP\AppFramework\Http;
use OCP\AppFramework\Http\Attribute\NoAdminRequired;
use OCP\AppFramework\Http\Attribute\PasswordConfirmationRequired;
use OCP\AppFramework\Http\JSONResponse;
use OCP\IRequest;

use OCA\FaceRecognition\Service\RegroupService;
use OCA\FaceRecognition\Service\SettingsService;

/**
 * Lets a user group the faces of their own account again, with one of the
 * scopes of RegroupService. Only the account of the user who asks is touched:
 * for every account there is `occ face:reset --clustering --keep=...`.
 *
 * Keeping the names costs nothing that cannot be done again, so it is a plain
 * request. The scopes that delete names ask for the password, as Nextcloud
 * does for the other things that cannot be undone.
 */
class RegroupController extends Controller {

	/** @var RegroupService */
	private $regroupService;

	/** @var SettingsService */
	private $settingsService;

	/** @var string|null */
	private $userId;

	public function __construct($appName,
	                            IRequest        $request,
	                            RegroupService  $regroupService,
	                            SettingsService $settingsService,
	                            $userId)
	{
		parent::__construct($appName, $request);

		$this->regroupService  = $regroupService;
		$this->settingsService = $settingsService;
		$this->userId          = $userId;
	}

	/**
	 * What each scope would cost the account, for the dialog that asks.
	 */
	#[NoAdminRequired]
	public function describe(): JSONResponse {
		$scopes = [];
		foreach (RegroupService::SCOPES as $scope) {
			$scopes[$scope] = $this->regroupService->describe($this->userId, $scope);
		}

		return new JSONResponse([
			'scopes' => $scopes,
			'hasPersons' => $scopes[RegroupService::KEEP_NAMED]['persons'] > 0,
			'pending' => $this->settingsService->getRegroupScope($this->userId),
			// Names that go are taken out of the photos too, where they were
			// written.
			'xmp' => $this->settingsService->getUserXmp($this->userId),
		]);
	}

	/**
	 * Groups again the faces nobody named or hid, on the next run of the
	 * background job. Every name stays.
	 *
	 * It waits for the run, and does not take the faces out of their clusters
	 * right now, because only the run groups them: until then the user would
	 * see the groups they had disappear, with nothing in their place.
	 */
	#[NoAdminRequired]
	public function regroupKeepingNames(): JSONResponse {
		$this->regroupService->scheduleRegroup($this->userId, RegroupService::KEEP_NAMED);
		return new JSONResponse(['scope' => RegroupService::KEEP_NAMED, 'scheduled' => true]);
	}

	/**
	 * Groups again everything but what was set by hand, or everything. The
	 * names go right now, because that is what the user confirmed with their
	 * password, and the faces are grouped again on the next run.
	 */
	#[NoAdminRequired]
	#[PasswordConfirmationRequired]
	public function regroupLosingNames(string $scope): JSONResponse {
		if ($scope !== RegroupService::KEEP_MANUAL && $scope !== RegroupService::KEEP_NONE) {
			return new JSONResponse(['error' => 'unknown scope'], Http::STATUS_BAD_REQUEST);
		}

		$this->regroupService->regroup($this->userId, $scope);
		return new JSONResponse(['scope' => $scope, 'scheduled' => false]);
	}
}
