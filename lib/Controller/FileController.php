<?php
namespace OCA\FaceRecognition\Controller;

use OCP\IRequest;
use OCP\AppFramework\Http\JSONResponse;
use OCP\AppFramework\Controller;

use OCA\FaceRecognition\Db\Image;
use OCA\FaceRecognition\Db\ImageMapper;

use OCA\FaceRecognition\Db\Face;
use OCA\FaceRecognition\Db\FaceMapper;

use OCA\FaceRecognition\Db\Person;
use OCA\FaceRecognition\Db\Cluster;
use OCA\FaceRecognition\Db\ClusterMapper;
use OCA\FaceRecognition\Db\PersonMapper;

use OCA\FaceRecognition\Service\FileService;

use OCA\FaceRecognition\Service\SettingsService;
use OCA\FaceRecognition\Service\SharedFacesService;

use OCA\FaceRecognition\Service\UrlService;

class FileController extends Controller {

	/** @var ImageMapper */
	private $imageMapper;

/** @var ClusterMapper */
	private $clusterMapper;

	/** @var PersonMapper */
	private $personMapper;

	/** @var FaceMapper */
	private $faceMapper;

	/** @var FileService */
	private $fileService;

	/** @var SettingsService */
	private $settingsService;

	/** @var UrlService */
	private $urlService;

	/** @var SharedFacesService */
	private $sharedFacesService;

	/** @var string */
	private $userId;

	public function __construct($AppName,
	                            IRequest        $request,
	                            ImageMapper     $imageMapper,
	                            ClusterMapper   $clusterMapper,
	                            PersonMapper    $personMapper,
	                            FaceMapper      $faceMapper,
	                            FileService     $fileService,
	                            SettingsService $settingsService,
	                            UrlService      $urlService,
	                            SharedFacesService $sharedFacesService,
	                            $UserId)
	{
		parent::__construct($AppName, $request);

		$this->imageMapper     = $imageMapper;
		$this->clusterMapper  = $clusterMapper;
		$this->personMapper    = $personMapper;
		$this->faceMapper      = $faceMapper;
		$this->fileService     = $fileService;
		$this->settingsService = $settingsService;
		$this->urlService      = $urlService;
		$this->sharedFacesService = $sharedFacesService;
		$this->userId          = $UserId;
	}

	/**
	 * @NoAdminRequired
	 *
	 * Get persons on file.
	 *
	 * @param string $fullpath of the file to get persons
	 * @return JSONResponse
	 */
	public function getPersonsFromPath(string $fullpath) {

		$resp = array();
		if (!$this->settingsService->getUserEnabled($this->userId)) {
			$resp['enabled'] = false;
			return new JSONResponse($resp);
		}

		$file = $this->fileService->getFileByPath($fullpath);

		$fileId = $file->getId();
		$modelId = $this->settingsService->getCurrentFaceModel();

		$image = $this->imageMapper->findFromFile($this->userId, $modelId, $fileId);

		$resp['enabled'] = true;
		$resp['is_allowed'] = $this->fileService->isAllowedNode($file);
		$resp['parent_detection'] = !$this->fileService->isUnderNoDetection($file);
		// Shared by another account: analyzed for this one only if it asks.
		$resp['is_shared'] = $this->fileService->isSharedFile($file);
		$resp['image_id'] = $image ? $image->getId() : 0;
		$resp['is_processed'] = $image ? $image->getIsProcessed() : false;
		$resp['error'] = $image ? $image->getError() : null;
		$resp['persons'] = array();

		// What the other accounts have on the photo: the names they gave are
		// proposed for the faces nobody named here, and their persons are
		// listed, since they are all there is on a photo that is shared and
		// not analyzed for this account.
		$others = $this->sharedFacesService->findFacesOfOthers($this->userId, $modelId, $fileId);
		$resp['others'] = [];
		foreach ($others as $otherId => $theirs) {
			$persons = [];
			foreach ($theirs as $their) {
				$persons[] = [
					'name'      => $their['personName'],
					'face_id'   => $their['id'],
					'thumb_url' => $this->urlService->getThumbUrl($their['id'], 50),
				];
			}
			$resp['others'][] = [
				'user'     => (string) $otherId,
				'userName' => $this->sharedFacesService->displayNameOf((string) $otherId),
				'canEdit'  => $this->sharedFacesService->canEdit($this->userId, (string) $otherId, $file),
				'persons'  => $persons,
			];
		}

		$faces = $this->faceMapper->findFromFile($this->userId, $modelId, $fileId);
		$suggestions = empty($others) ? [] : $this->sharedFacesService->suggestNamesForFaces($faces, $others);
		foreach ($faces as $face) {
			// When there are faces but still dont have person, the process is not completed yet.
			// See issue https://github.com/matiasdelellis/facerecognition/issues/255
			if (!$face->getCluster()) {
				// A marking of the user that waits for its search is in no
				// cluster either, and the photo is analyzed all the same.
				if (in_array($face->getManualState(), Face::MANUAL_STATES_WAITING, true)) {
					continue;
				}
				$resp['is_processed'] = false;
				break;
			}

			// The person of a face is the person of its cluster, if the user
			// already said who that cluster is.
			$cluster = $this->clusterMapper->find($this->userId, $face->getCluster());
			$personName = null;
			// A hidden cluster keeps its person, so that showing it again
			// brings the name back, but while hidden it is nobody.
			if (!is_null($cluster->getPerson()) && $cluster->getIsVisible()) {
				$personName = $this->personMapper->find($this->userId, $cluster->getPerson())->getName();
			}

			$facePerson = array();
			$facePerson['name'] = $personName;
			$facePerson['cluster_id'] = $cluster->getId();
			$facePerson['cluster_visible'] = $cluster->getIsVisible();
			$facePerson['face_id'] = $face->getId();
			$facePerson['thumb_url'] = $this->urlService->getThumbUrl($face->getId(), 50);
			$facePerson['photos_url'] = $personName ? $this->urlService->getRedirectToPersonUrl($personName) : null;
			// The name another account gave to the face at the same place.
			$facePerson['suggestion'] = is_null($personName) ? ($suggestions[(int) $face->getId()] ?? null) : null;

			$resp['persons'][] = $facePerson;
		}

		return new JSONResponse($resp);
	}

	/**
	 * @NoAdminRequired
	 *
	 * Get if folder if folder is enabled
	 *
	 * @param string $fullpath of the folder
	 * @return JSONResponse
	 */
	public function getFolderOptions(string $fullpath) {
		$resp = array();

		if (!$this->settingsService->getUserEnabled($this->userId)) {
			$resp['enabled'] = false;
			return new JSONResponse($resp);
		}

		$folder = $this->fileService->getFileByPath($fullpath);

		$resp['enabled'] = 'true';
		$resp['is_allowed'] = $this->fileService->isAllowedNode($folder);
		$resp['parent_detection'] = !$this->fileService->isUnderNoDetection($folder);
		$resp['descendant_detection'] = $this->fileService->getDescendantDetection($folder);

		return new JSONResponse($resp);
	}

	/**
	 * @NoAdminRequired
	 *
	 * Apply option to folder to enabled or disable it.
	 *
	 * @param string $fullpath of the folder.
	 * @param bool $detection
	 * @return JSONResponse
	 */
	public function setFolderOptions(string $fullpath, bool $detection) {
		$folder = $this->fileService->getFileByPath($fullpath);
		$this->fileService->setDescendantDetection($folder, $detection);

		return $this->getFolderOptions($fullpath);
	}

}
