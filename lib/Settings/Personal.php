<?php

namespace OCA\FaceRecognition\Settings;

use OCA\Viewer\Event\LoadViewer;

use OCP\EventDispatcher\IEventDispatcher;
use OCP\AppFramework\Http\TemplateResponse;
use OCP\AppFramework\Services\IInitialState;
use OCP\Settings\ISettings;

use OCA\FaceRecognition\Db\ClusterMapper;
use OCA\FaceRecognition\Db\ImportMapper;

use OCA\FaceRecognition\Service\ModelTransferService;
use OCA\FaceRecognition\Service\SettingsService;

class Personal implements ISettings {

	/** @var IEventDispatcher */
	private $eventDispatcher;

	/** @var \OCP\AppFramework\Services\IInitialState **/
	protected IInitialState $initialState;

	/** @var ClusterMapper */
	protected $clusterMapper;

	/** @var SettingsService */
	protected $settingsService;

	/** @var ImportMapper */
	protected $importMapper;

	protected ?string $userId;

	/** @var ModelTransferService */
	protected $modelTransfer;

	public function __construct(IEventDispatcher $eventDispatcher,
	                            IInitialState    $initialState,
	                            ClusterMapper    $clusterMapper,
	                            SettingsService  $settingsService,
	                            ImportMapper     $importMapper,
	                            ModelTransferService $modelTransfer,
	                            string           $userId)
	{
		$this->modelTransfer = $modelTransfer;
		$this->eventDispatcher = $eventDispatcher;
		$this->initialState = $initialState;
		$this->clusterMapper = $clusterMapper;
		$this->settingsService = $settingsService;
		$this->importMapper = $importMapper;
		$this->userId = $userId;
	}

	public function getPriority()
	{
		return 20;
	}

	public function getSection()
	{
		return 'facerecognition';
	}

	public function getSectionID(): string
	{
		return 'facerecognition';
	}

	public function getForm()
	{
		$userEnabled = $this->settingsService->getUserEnabled($this->userId);
		$unamedCount = 0;
		$hiddenCount = 0;

		if ($userEnabled) {
			$modelId = $this->settingsService->getCurrentFaceModel();
			$minClusterSize = $this->settingsService->getMinimumFacesInCluster();

			$clusters = $this->clusterMapper->findUnassigned($this->userId, $modelId);
			// A cluster with the hint of a backup counts whatever its size,
			// as in the review of the unnamed clusters.
			$hints = $this->importMapper->findHints($this->userId, array_map(function ($cluster): int {
				return (int) $cluster->getId();
			}, $clusters));
			foreach ($clusters as $cluster) {
				$clusterSize = $this->clusterMapper->countClusterFaces($cluster->getId());
				if ($clusterSize >= $minClusterSize || isset($hints[(int) $cluster->getId()]))
					$unamedCount++;
			}

			// A hidden person counts whatever its size, as in the review of
			// the hidden clusters: it is the only place to show it again.
			$clusters = $this->clusterMapper->findIgnored($this->userId, $modelId);
			foreach ($clusters as $cluster) {
				$clusterSize = $this->clusterMapper->countClusterFaces($cluster->getId());
				if ($clusterSize >= $minClusterSize || !is_null($cluster->getPerson()))
					$hiddenCount++;
			}
		}

		$this->initialState->provideInitialState('user-enabled', $userEnabled);
		$this->initialState->provideInitialState('has-unamed', $unamedCount > 0);
		// The names of the previous model come along, photo by photo.
		$this->initialState->provideInitialState('model-transfer', $userEnabled ? $this->modelTransfer->progress($this->userId) : null);
		$this->initialState->provideInitialState('has-hidden', $hiddenCount > 0);

		$this->eventDispatcher->dispatch(LoadViewer::class, new LoadViewer());
		return new TemplateResponse('facerecognition', 'settings/personal');
	}

	public function getPanel(): TemplateResponse
	{
		return $this->getForm();
	}

}