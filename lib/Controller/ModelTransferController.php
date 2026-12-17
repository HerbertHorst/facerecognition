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
 */

namespace OCA\FaceRecognition\Controller;

use OCP\AppFramework\Controller;
use OCP\AppFramework\Http;
use OCP\AppFramework\Http\Attribute\PasswordConfirmationRequired;
use OCP\AppFramework\Http\JSONResponse;
use OCP\IRequest;

use OCA\FaceRecognition\Model\ModelManager;
use OCA\FaceRecognition\Service\ModelTransferService;

/**
 * The previous model, for the administrator: how far its names came along,
 * and deleting its data once they did. Administrators only.
 */
class ModelTransferController extends Controller {

	/** @var ModelTransferService */
	private $modelTransfer;

	/** @var ModelManager */
	private $modelManager;

	public function __construct($appName,
	                            IRequest             $request,
	                            ModelTransferService $modelTransfer,
	                            ModelManager         $modelManager)
	{
		parent::__construct($appName, $request);
		$this->modelTransfer = $modelTransfer;
		$this->modelManager  = $modelManager;
	}

	/**
	 * What the previous model still holds, or null when there is nothing.
	 */
	public function status(): JSONResponse {
		$state = $this->modelTransfer->previousModelState();
		if (!is_null($state)) {
			$model = $this->modelManager->getModel($state['model']);
			$state['name'] = is_null($model) ? null : $model->getName();
		}
		return new JSONResponse(['previous' => $state]);
	}

	/**
	 * Deletes the data of the previous model, in every account. Its names are
	 * carried over first where that was not done yet.
	 */
	#[PasswordConfirmationRequired]
	public function deletePrevious(): JSONResponse {
		$state = $this->modelTransfer->previousModelState();
		if (is_null($state)) {
			return new JSONResponse(['error' => 'There is no previous model with data'], Http::STATUS_BAD_REQUEST);
		}
		$carried = $this->modelTransfer->deleteModel($state['model']);
		return new JSONResponse(['deleted' => $state['model'], 'carried' => $carried]);
	}
}
