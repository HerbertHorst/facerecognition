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
use OCP\AppFramework\Http\JSONResponse;
use OCP\IRequest;

use OCA\FaceRecognition\Service\SettingsService;
use OCA\FaceRecognition\Service\XmpService;

/**
 * Whether the names are written into the photos of the own account, and
 * where: off, into a sidecar, or into the JPEG file.
 */
class XmpController extends Controller {

	/** @var XmpService */
	private $xmpService;

	/** @var SettingsService */
	private $settingsService;

	/** @var string|null */
	private $userId;

	public function __construct($appName,
	                            IRequest        $request,
	                            XmpService      $xmpService,
	                            SettingsService $settingsService,
	                            $userId)
	{
		parent::__construct($appName, $request);
		$this->xmpService      = $xmpService;
		$this->settingsService = $settingsService;
		$this->userId          = $userId;
	}

	/**
	 * The mode, and what the photos hold.
	 */
	#[NoAdminRequired]
	public function status(): JSONResponse {
		return new JSONResponse($this->statusData());
	}

	/**
	 * Sets the mode. "remove" takes out again what the app wrote, and is
	 * "off" once it is all out; "off" leaves it where it is.
	 */
	#[NoAdminRequired]
	public function setMode(string $mode): JSONResponse {
		if (!in_array($mode, SettingsService::XMP_MODES, true)) {
			return new JSONResponse(['message' => 'Unknown mode'], Http::STATUS_BAD_REQUEST);
		}
		if ($mode === SettingsService::XMP_REMOVE && $this->xmpService->holding($this->userId) === 0) {
			// Nothing to take out.
			$mode = SettingsService::XMP_OFF;
		}
		$this->settingsService->setUserXmp($this->userId, $mode);
		$this->xmpService->retry($this->userId);
		return new JSONResponse($this->statusData());
	}

	private function statusData(): array {
		return $this->xmpService->status($this->userId) + [
			'analysis' => $this->settingsService->getUserEnabled($this->userId),
		];
	}
}
