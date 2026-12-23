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
namespace OCA\FaceRecognition\Command;

use OCP\IUserManager;
use OCP\IUser;

use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;

use Symfony\Component\Console\Helper\ProgressBar;

use OCA\FaceRecognition\Db\ClusterMapper;
use OCA\FaceRecognition\Db\Face;
use OCA\FaceRecognition\Db\FaceMapper;

use OCA\FaceRecognition\Db\Image;
use OCA\FaceRecognition\Db\ImageMapper;

use OCA\FaceRecognition\Model\IModel;
use OCA\FaceRecognition\Model\ModelManager;

use OCA\FaceRecognition\Service\FaceManagementService;
use OCA\FaceRecognition\Service\FileService;

use OCA\FaceRecognition\Helper\CommandLock;
use OCA\FaceRecognition\Helper\ImageMeta;
use OCA\FaceRecognition\Helper\ImageUtil;

class MigrateCommand extends Command {

	/** @var FaceManagementService */
	protected $faceManagementService;

	/** @var FileService */
	protected $fileService;

	/** @var IUserManager */
	protected $userManager;

	/** @var ModelManager */
	protected $modelManager;

	/** @var FaceMapper */
	protected $faceMapper;

	/** @var ImageMapper Image mapper*/
	protected $imageMapper;

	/** @var ClusterMapper */
	protected $clusterMapper;

	/** @var OutputInterface $output */
	protected $output;

	/**
	 * @param FaceManagementService $faceManagementService
	 * @param IUserManager $userManager
	 */
	public function __construct(FaceManagementService $faceManagementService,
	                            FileService           $fileService,
	                            IUserManager          $userManager,
	                            ModelManager          $modelManager,
	                            FaceMapper            $faceMapper,
	                            ImageMapper           $imageMapper,
	                            ClusterMapper         $clusterMapper)
	{
		parent::__construct();

		$this->faceManagementService = $faceManagementService;
		$this->fileService           = $fileService;
		$this->userManager           = $userManager;
		$this->modelManager          = $modelManager;
		$this->faceMapper            = $faceMapper;
		$this->imageMapper           = $imageMapper;
		$this->clusterMapper         = $clusterMapper;
	}

	/**
	 * @return void
	 */
	protected function configure() {
		$this
			->setName('face:migrate')
			->setDescription(
				'Carry the faces of another model over to the current one, with their clusters, names and what was set by hand: ' .
				'only the photos the current model does not have yet, and that did not change since. The others are analyzed as usual, ' .
				'and the background job carries their names over.')
			->addOption(
				'model_id',
				'm',
				InputOption::VALUE_REQUIRED,
				'The identifier number of the model to migrate',
				null
			)
			->addOption(
				'user_id',
				'u',
				InputOption::VALUE_REQUIRED,
				'Migrate data for a given user only. If not given, migrate everything for all users.',
				null
			);
	}

	/**
	 * @param InputInterface $input
	 * @param OutputInterface $output
	 *
	 * @return int
	 *
	 */
	protected function execute(InputInterface $input, OutputInterface $output): int {
		$this->output = $output;

		/**
		 * Check the considerations of the models to migrate.
		 */
		$modelId = $input->getOption('model_id');
		if (is_null($modelId)) {
			$output->writeln("You must indicate the ID of the model to migrate");
			return 1;
		}

		$model = $this->modelManager->getModel($modelId);
		if (is_null($model)) {
			$output->writeln("Invalid model Id");
			return 1;
		}

		if (!$model->isInstalled()) {
			$output->writeln("The model <$modelId> is not installed");
			return 1;
		}

		$currentModel = $this->modelManager->getCurrentModel();
		$currentModelId = (!is_null($currentModel)) ? $currentModel->getId() : -1;

		if ($currentModelId === $modelId) {
			$output->writeln("The proposed model <$modelId> to migrate must be other than the current one <$currentModelId>");
			return 1;
		}

		/**
		 * Check the user if it is provided.
		 */
		$userId = $input->getOption('user_id');
		if ($userId !== null) {
			$user = $this->userManager->get($userId);
			if ($user === null) {
				$output->writeln("User with id <$userId> is unknown.");
				return 1;
			}
		}

		/**
		 * Get user to migrate
		 */
		$userIds = $this->getEligiblesUserId($userId);

		// What the current model has already stays: only the photos it does
		// not have yet are carried over.

		// Get lock to avoid potential errors.
		//
		$lock = CommandLock::Lock("face:migrate");
		if (!$lock) {
			$output->writeln("Another command ('". CommandLock::IsLockedBy().  "') is already running that prevents it from continuing.");
			return 1;
		}

		/**
		 * Open the model and migrate to users.
		 */
		$currentModel->open();

		foreach ($userIds as $mUserId) {
			$this->migrateUser($currentModel, $modelId, $mUserId);
		}

		$output->writeln("The faces migration is done. The next run of face:background_job groups the faces that are in no cluster yet.");

		// Release obtained lock
		//
		CommandLock::Unlock($lock);

		return 0;
	}

	/**
	 * Carries the photos of the user in the old model over to the current one:
	 * those the current model does not have yet, and that are still what the
	 * old model analyzed.
	 */
	private function migrateUser(IModel $currentModel, int $oldModelId, string $userId): void {
		if (!$this->faceManagementService->hasDataForUser($userId, $oldModelId)) {
			$this->output->writeln("User <$userId> has no data in model <$oldModelId> to migrate.");
			return;
		}

		$this->output->writeln("Will be migrated <$userId> from model <$oldModelId>");

		$currentModelId = $currentModel->getId();
		$oldImages = $this->imageMapper->findAll($userId, $oldModelId);
		// Each cluster of the old model becomes one of the current model.
		$clusters = [];
		$skipped = ['there' => 0, 'changed' => 0];

		$progressBar = new ProgressBar($this->output, count($oldImages));
		$progressBar->start();

		foreach ($oldImages as $oldImage) {
			$progressBar->advance(1);
			// The background job lists every photo for the current model
			// soon after the switch: what it has not analyzed yet, and has no
			// face on, is still taken.
			$newImage = $this->imageMapper->findFromFile($userId, $currentModelId, (int) $oldImage->getFile());
			if (!is_null($newImage) && ($newImage->getIsProcessed() ||
			    count($this->faceMapper->findFromFile($userId, $currentModelId, (int) $oldImage->getFile())) > 0)) {
				$skipped['there']++;
				continue;
			}
			$meta = $this->unchangedMeta($oldImage, $userId);
			if (is_null($meta)) {
				// The current model analyzes it, and the background job
				// carries its names over by the rules of an import.
				$skipped['changed']++;
				continue;
			}

			$oldFaces = $this->faceMapper->findFromFile($userId, $oldModelId, (int) $oldImage->getFile());
			$filePath = null;
			if (count($oldFaces) > 0) {
				$filePath = $this->getImageFilePath($oldImage, $userId);
				if ($filePath === null) {
					$skipped['changed']++;
					continue;
				}
			}

			$newImage = $this->migrateImage($oldImage, $newImage, $userId, $currentModelId, $meta);
			foreach ($oldFaces as $oldFace) {
				$this->migrateFace($currentModel, $oldFace, $newImage, $filePath, $userId, $clusters);
			}
			$this->fileService->clean();
		}

		$progressBar->finish();
		$this->output->writeln('');
		if ($skipped['there'] > 0) {
			$this->output->writeln(sprintf('%d photo(s) the current model has already stay as they are.', $skipped['there']));
		}
		if ($skipped['changed'] > 0) {
			$this->output->writeln(sprintf('%d photo(s) changed since, or cannot be read: the current model analyzes them, and the background job carries their names over.', $skipped['changed']));
		}

		$this->output->writeln("Done");
	}

	/**
	 * What the photo is like, when it is still what the old model analyzed:
	 * the same bytes, dimensions and layout. Null otherwise, or when nobody
	 * knows what it was like.
	 */
	private function unchangedMeta(Image $oldImage, string $userId): ?ImageMeta {
		$before = $this->imageMapper->findMeta((int) $oldImage->getId());
		if (is_null($before)) {
			return null;
		}
		$file = $this->fileService->getFileById((int) $oldImage->getFile(), $userId);
		if (empty($file)) {
			return null;
		}
		$localPath = $this->fileService->getLocalFile($file);
		if (is_null($localPath)) {
			return null;
		}
		$now = ImageMeta::measure($localPath, (int) $file->getSize(), $file->getMimeType());
		if (is_null($now) || !$now->sameBytes($before) || !$now->sameSize($before) || $now->sameLayout($before) !== true) {
			return null;
		}
		return $before;
	}

	/**
	 * The image of the current model, as the old model left it: a new one,
	 * or the one the background job listed already.
	 */
	private function migrateImage(Image $oldImage, ?Image $listed, string $userId, int $modelId, ImageMeta $meta): Image {
		$image = $listed ?? new Image();

		if (is_null($listed)) {
			$image->setUser($userId);
			$image->setFile($oldImage->getFile());
			$image->setModel($modelId);
		}
		$image->setIsProcessed($oldImage->getIsProcessed());
		// Its faces are the ones of the old model: a refinement would look
		// for them again, and lose what does not match.
		$image->setIsRefined($oldImage->getIsRefined());
		$image->setError($oldImage->getError());
		$image->setLastProcessedTime($oldImage->getLastProcessedTime());
		$image->setProcessingDuration($oldImage->getProcessingDuration());

		$image = is_null($listed) ? $this->imageMapper->insert($image) : $this->imageMapper->update($image);
		$this->imageMapper->setMeta((int) $image->getId(), $meta);
		return $image;
	}

	/**
	 * @param array<int, int> $clusters the clusters of the current model, by
	 *  the cluster of the old model they stand for
	 */
	private function migrateFace(IModel $model, Face $oldFace, Image $image, ?string $filePath, string $userId, array &$clusters): void {
		$clusterId = $this->clusterFor($oldFace->getCluster(), $userId, $model->getId(), $clusters);

		// A face the user drew that no search found a face in is a box and
		// nothing more: there is no face for the new model to describe, and a
		// descriptor of whatever is in the box would be compared as if there
		// was. It is carried over as the marking it is, and waits for its
		// search with the new model.
		if ($oldFace->getIsManual() && in_array($oldFace->getManualState(), Face::MANUAL_STATES_WITHOUT_DESCRIPTOR, true)) {
			$marking = Face::marked($image->getId(), [
				'x' => (int) $oldFace->getX(),
				'y' => (int) $oldFace->getY(),
				'width' => (int) $oldFace->getWidth(),
				'height' => (int) $oldFace->getHeight(),
			], $clusterId);
			// A search that found nothing made it ungroupable; the new one
			// starts over. Otherwise it stays as the user left it.
			$searchFailed = in_array($oldFace->getManualState(), [Face::MANUAL_STATE_NO_FACE, Face::MANUAL_STATE_FAILED], true);
			$marking->isGroupable = $searchFailed || (bool) $oldFace->getIsGroupable();
			$this->faceMapper->insertFace($marking);
			return;
		}

		// Get the rectangle and the confidence of the original face.
		$faceRect = $this->getFaceRect($oldFace);

		// Get the landmarks and descriptor with the new model.
		$faceAssoc = $model->compute($filePath, $faceRect);

		// Convert the assoc array into an Face object and insert on database.
		$face = Face::fromModel($image->getId(), $faceAssoc);
		// What the user put there by hand stays theirs: without this the next
		// analysis of the photo would replace it like any face of its own.
		if ($oldFace->getIsManual()) {
			$face->isManual    = true;
			$face->manualState = $oldFace->getManualState();
			$face->boxAdjusted = $oldFace->getBoxAdjusted();
		}
		// Where the user put it, and whether the clustering may move it.
		$face->cluster     = $clusterId;
		$face->isGroupable = (bool) $oldFace->getIsGroupable();
		$face->isDetached  = (bool) $oldFace->getIsDetached();
		$this->faceMapper->insertFace($face);
	}

	/**
	 * The cluster of the current model for a cluster of the old one: with
	 * the same person and visibility. Null for a face in no cluster.
	 *
	 * @param array<int, int> $clusters
	 */
	private function clusterFor(?int $oldClusterId, string $userId, int $modelId, array &$clusters): ?int {
		if (is_null($oldClusterId)) {
			return null;
		}
		if (!isset($clusters[$oldClusterId])) {
			$old = $this->clusterMapper->find($userId, $oldClusterId);
			$new = $this->clusterMapper->create($userId, $modelId);
			if (!is_null($old->getPerson())) {
				$this->clusterMapper->setPerson($new, (int) $old->getPerson());
			}
			if (!$old->getIsVisible()) {
				$this->clusterMapper->setVisibility($new, false);
			}
			$clusters[$oldClusterId] = $new;
		}
		return $clusters[$oldClusterId];
	}

	private function getImageFilePath(Image $image, string $userId): ?string {
		$file = $this->fileService->getFileById($image->getFile(), $userId);
		if (empty($file)) {
			return null;
		}

		$localPath = $this->fileService->getLocalFile($file);
		if ($localPath === null) {
			return null;
		}

		// The models only read JPEG and PNG, so any other format has to be
		// written down decoded. It is loaded oriented, the way the backend that
		// analyzed it saw the image, since the faces to migrate were found
		// there and their coordinates have to keep meaning the same.
		if (!in_array($file->getMimeType(), ['image/jpeg', 'image/png'], true)) {
			$loaded = ImageUtil::loadFromPath($localPath);
			if ($loaded === null) {
				return null;
			}

			$tempPath = $this->fileService->getTemporaryFile();
			$loaded->save($tempPath, 'image/png');
			return $tempPath;
		}

		// The model reads this one as it is, so the only reason to copy it is
		// the rotation. The orientation is not fixed on load so we can still
		// ask for it: OCP\Image keeps the EXIF data it read, and does not mark
		// the image as already oriented, so fixing it twice rotates it twice.
		$loaded = ImageUtil::loadFromPath($localPath, false);
		if ($loaded === null) {
			return null;
		}

		if ($loaded->getOrientation() > 1) {
			$tempPath = $this->fileService->getTemporaryFile();
			$loaded->fixOrientation();
			$loaded->save($tempPath, 'image/png');
			return $tempPath;
		}

		return $localPath;
	}

	private function getFaceRect(Face $face): array {
		$rect = [];
		$rect['left']   = (int)$face->getX();
		$rect['right']  = (int)$face->getX() + $face->getWidth();
		$rect['top']    = (int)$face->getY();
		$rect['bottom'] = (int)$face->getY() + $face->getHeight();
		$rect['detection_confidence'] = $face->getConfidence();
		return $rect;
	}

	/**
	 * Get an array with the eligibles users taking into account the user argument,
	 * or all users.
	 */
	private function getEligiblesUserId(?string $userId = null): array {
		$eligible_users = array();
		if (is_null($userId)) {
			$this->userManager->callForAllUsers(function (IUser $user) use (&$eligible_users) {
				$eligible_users[] = $user->getUID();
			});
		} else {
			$eligible_users[] = $userId;
		}
		return $eligible_users;
	}

}
