<?php
declare(strict_types=1);

/**
 * @copyright Copyright (c) 2026 HerbertHorst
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

namespace OCA\FaceRecognition\Controller;

use OCP\AppFramework\Controller;
use OCP\AppFramework\Http\Attribute\NoAdminRequired;
use OCP\AppFramework\Http\JSONResponse;
use OCP\IRequest;

use OCA\FaceRecognition\Service\SettingsService;

/**
 * What the account does about the photos it shares with others, or others
 * with it. Both are off unless the account asks for them:
 *
 *  - whether the photos shared with it are analyzed for it, so that it has
 *    faces and persons of its own on them;
 *  - whether whoever may change a photo of its analysis may correct the name
 *    of a face of the account on that photo.
 */
class SharedController extends Controller {

	/** @var SettingsService */
	private $settingsService;

	/** @var string|null */
	private $userId;

	public function __construct($appName,
	                            IRequest        $request,
	                            SettingsService $settingsService,
	                            $userId)
	{
		parent::__construct($appName, $request);
		$this->settingsService = $settingsService;
		$this->userId          = $userId;
	}

	#[NoAdminRequired]
	public function status(): JSONResponse {
		return new JSONResponse($this->statusData());
	}

	/**
	 * Sets what is given, and leaves the rest as it is.
	 *
	 * Asking for the photos shared with the account has them looked for on
	 * the next run of the background job. Taking that back has the faces of
	 * these photos removed on the next run; what the account decided about
	 * them is kept, and comes back if it asks for them again.
	 */
	#[NoAdminRequired]
	public function set(?bool $handleShared = null, ?bool $sharedEdit = null): JSONResponse {
		if (!is_null($handleShared) && $handleShared !== $this->settingsService->getUserHandleSharedFiles($this->userId)) {
			$this->settingsService->setUserHandleSharedFiles($handleShared, $this->userId);
			if ($handleShared) {
				$this->settingsService->setUserFullScanDone(false, $this->userId);
			} else if (!$this->settingsService->getHandleSharedFiles()) {
				$this->settingsService->setNeedRemoveStaleImages(true, $this->userId);
			}
		}
		if (!is_null($sharedEdit)) {
			$this->settingsService->setUserSharedEdit($sharedEdit, $this->userId);
		}
		return new JSONResponse($this->statusData());
	}

	private function statusData(): array {
		return [
			'analysis'     => $this->settingsService->getUserEnabled($this->userId),
			'handleShared' => $this->settingsService->getUserHandleSharedFiles($this->userId),
			// The administrator asked for it for every account.
			'forced'       => $this->settingsService->getHandleSharedFiles(),
			'sharedEdit'   => $this->settingsService->getUserSharedEdit($this->userId),
		];
	}
}
