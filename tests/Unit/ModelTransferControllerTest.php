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
namespace OCA\FaceRecognition\Tests\Unit;

use OCP\AppFramework\Http;
use OCP\IRequest;

use OCA\FaceRecognition\Controller\ModelTransferController;
use OCA\FaceRecognition\Model\IModel;
use OCA\FaceRecognition\Model\ModelManager;
use OCA\FaceRecognition\Service\ModelTransferService;

use Test\TestCase;

/**
 * The administrator deletes the data of the previous model only when there
 * is one, and only that one.
 */
class ModelTransferControllerTest extends TestCase {

	private $modelTransfer;
	private $controller;

	protected function setUp(): void {
		parent::setUp();
		$this->modelTransfer = $this->createMock(ModelTransferService::class);
		$model = $this->createMock(IModel::class);
		$model->method('getName')->willReturn('DlibHog');
		$modelManager = $this->createMock(ModelManager::class);
		$modelManager->method('getModel')->willReturnMap([[3, $model]]);
		$this->controller = new ModelTransferController('facerecognition',
			$this->createMock(IRequest::class), $this->modelTransfer, $modelManager);
	}

	private function state(): array {
		return ['model' => 3, 'images' => 5, 'accounts' => 1, 'due' => 0, 'waiting' => 0, 'done' => true, 'analyzed' => 4, 'total' => 4];
	}

	public function testTheStatusNamesThePreviousModel() {
		$this->modelTransfer->method('previousModelState')->willReturn($this->state());
		$data = $this->controller->status()->getData();
		$this->assertSame('DlibHog', $data['previous']['name']);
		$this->assertSame(3, $data['previous']['model']);
	}

	public function testWithoutAPreviousModelThereIsNothingToShow() {
		$this->modelTransfer->method('previousModelState')->willReturn(null);
		$this->assertSame(['previous' => null], $this->controller->status()->getData());
	}

	public function testOnlyThePreviousModelIsDeleted() {
		$this->modelTransfer->method('previousModelState')->willReturn($this->state());
		$this->modelTransfer->expects($this->once())->method('deleteModel')->with(3, null)->willReturn(1);
		$response = $this->controller->deletePrevious();
		$this->assertSame(Http::STATUS_OK, $response->getStatus());
		$this->assertSame(['deleted' => 3, 'carried' => 1], $response->getData());
	}

	public function testWithoutAPreviousModelNothingIsDeleted() {
		$this->modelTransfer->method('previousModelState')->willReturn(null);
		$this->modelTransfer->expects($this->never())->method('deleteModel');
		$this->assertSame(Http::STATUS_BAD_REQUEST, $this->controller->deletePrevious()->getStatus());
	}
}
