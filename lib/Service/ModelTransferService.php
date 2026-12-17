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

namespace OCA\FaceRecognition\Service;

use OCP\IUser;
use OCP\IUserManager;

use OCA\FaceRecognition\Db\ImageMapper;
use OCA\FaceRecognition\Db\ImportMapper;
use OCA\FaceRecognition\Db\PersonMapper;

/**
 * Carries the decisions of the previous model over to the current one after
 * a switch of the model.
 *
 * Nothing of the previous model is deleted: switching back brings back what
 * was there. Its decisions are taken as an import into the current model, of
 * everything, so the rules of an import hold: a decision is applied once the
 * new model analyzed the photo, when the photo is the one the previous model
 * saw and exactly one face is at the place; what the user decided in the new
 * model wins; the rest waits for the user. The image data of the previous
 * model says what the photo was like: unknown, or changed since, the entry
 * waits for the user.
 */
class ModelTransferService {

	/** The source of the import of a transfer: this, and the id of the model */
	public const SOURCE_PREFIX = 'model:';

	/** @var SettingsService */
	private $settingsService;

	/** @var BackupService */
	private $backupService;

	/** @var ImportService */
	private $importService;

	/** @var ImportMapper */
	private $importMapper;

	/** @var ImageMapper */
	private $imageMapper;

	/** @var FaceManagementService */
	private $faceManagementService;

	/** @var IUserManager */
	private $userManager;

	/** @var PersonMapper */
	private $personMapper;

	public function __construct(SettingsService       $settingsService,
	                            BackupService         $backupService,
	                            ImportService         $importService,
	                            ImportMapper          $importMapper,
	                            ImageMapper           $imageMapper,
	                            FaceManagementService $faceManagementService,
	                            IUserManager          $userManager,
	                            PersonMapper          $personMapper)
	{
		$this->settingsService       = $settingsService;
		$this->backupService         = $backupService;
		$this->importService         = $importService;
		$this->importMapper          = $importMapper;
		$this->imageMapper           = $imageMapper;
		$this->faceManagementService = $faceManagementService;
		$this->userManager           = $userManager;
		$this->personMapper          = $personMapper;
	}

	/**
	 * Deletes what a model that is not the current one found, of one user or
	 * of all. When it is the previous model, its decisions are carried over
	 * first for whoever is still due, so nothing is lost: they wait for their
	 * photos on the waitlist, which holds all they need.
	 *
	 * @return int how many accounts had their decisions carried over first
	 */
	public function deleteModel(int $modelId, ?string $userId = null): int {
		if ($modelId === $this->settingsService->getCurrentFaceModel()) {
			throw new \InvalidArgumentException('The current model is not deleted this way');
		}
		$userIds = [];
		if (is_null($userId)) {
			$this->userManager->callForAllUsers(function (IUser $user) use (&$userIds) {
				$userIds[] = $user->getUID();
			});
		} else {
			$userIds[] = $userId;
		}

		$carried = 0;
		foreach ($userIds as $uid) {
			if (!$this->faceManagementService->hasDataForUser($uid, $modelId)) {
				continue;
			}
			if ($modelId === $this->settingsService->getPreviousFaceModel() && !is_null($this->startIfDue($uid))) {
				$carried++;
			}
			$this->faceManagementService->resetModelForUser($uid, $modelId);
		}
		if (is_null($userId) && $modelId === $this->settingsService->getPreviousFaceModel()) {
			// Nothing left to carry over, and nothing to offer to delete.
			$this->settingsService->setPreviousFaceModel(SettingsService::FALLBACK_CURRENT_MODEL);
		}
		return $carried;
	}

	/**
	 * What the previous model still holds, for the administrator, or null
	 * when there is none or it holds nothing any more.
	 *
	 * It is done once every account that has data there and analyzes its
	 * photos had its decisions carried over, and the current model went
	 * through all its photos. Accounts with the analysis switched off do not
	 * hold it up: deleting carries their decisions over too, and they wait
	 * on the waitlist until the analysis is switched on again.
	 *
	 * The previous model is no measure of when the current one is through:
	 * it keeps the photos deleted since the switch, as nothing removes them
	 * there. Its count is only the estimate of how many there are until the
	 * current model found them all.
	 *
	 * @return array{model: int, images: int, accounts: int, due: int, waiting: int, done: bool, analyzed: int, total: int}|null
	 */
	public function previousModelState(): ?array {
		$previous = $this->settingsService->getPreviousFaceModel();
		$current = $this->settingsService->getCurrentFaceModel();
		if ($previous <= 0 || $previous === $current) {
			return null;
		}
		$images = $this->imageMapper->countImages($previous);
		if ($images === 0) {
			return null;
		}
		$refinement = $this->settingsService->getRefinementEnabled();
		$accounts = 0;
		$due = 0;
		$waiting = 0;
		$scanned = true;
		$this->userManager->callForAllUsers(function (IUser $user) use ($previous, $current, $refinement, &$accounts, &$due, &$waiting, &$scanned) {
			$uid = $user->getUID();
			if (!$this->faceManagementService->hasDataForUser($uid, $previous)) {
				return;
			}
			$accounts++;
			$isDue = $this->isDue($uid);
			if ($isDue) {
				$due++;
			}
			if (!$this->settingsService->getUserEnabled($uid)) {
				return;
			}
			$fullScan = $this->settingsService->getUserFullScanDone($uid);
			$scanned = $scanned && $fullScan;
			if ($isDue || !$fullScan || $this->imageMapper->countRemainingImages($current, $refinement, $uid) > 0) {
				$waiting++;
			}
		});
		$known = $this->imageMapper->countImages($current);
		$remaining = $this->imageMapper->countRemainingImages($current, $refinement);
		return [
			'model' => $previous,
			'images' => $images,
			'accounts' => $accounts,
			'due' => $due,
			'waiting' => $waiting,
			'done' => $waiting === 0,
			'analyzed' => $known - $remaining,
			'total' => $scanned ? $known : max($known, $images),
		];
	}

	/**
	 * The switch whose decisions are to be carried over, as a key that is
	 * new with every switch, or null when there is none: the model was never
	 * switched, or was switched back to the one before.
	 */
	public function currentSwitch(): ?string {
		$previous = $this->settingsService->getPreviousFaceModel();
		$current = $this->settingsService->getCurrentFaceModel();
		if ($previous <= 0 || $current <= 0 || $previous === $current) {
			return null;
		}
		return $previous . '>' . $current . '#' . $this->settingsService->getModelSwitch();
	}

	/**
	 * Whether the decisions of the user are still to be carried over.
	 */
	public function isDue(string $userId): bool {
		$switch = $this->currentSwitch();
		return !is_null($switch) && $this->settingsService->getUserModelTransfer($userId) !== $switch;
	}

	/**
	 * Carries the decisions of the user in the previous model over to the
	 * current one, once for each switch.
	 *
	 * @return int|null the id of the import, or null when nothing was due or
	 *  there was nothing to carry over
	 */
	public function startIfDue(string $userId): ?int {
		if (!$this->isDue($userId)) {
			return null;
		}
		$switch = $this->currentSwitch();
		$from = $this->settingsService->getPreviousFaceModel();

		$importId = null;
		$document = $this->backupService->build($userId, $from);
		if (!empty($document['entries'])) {
			// Through the same reading as a file, so that the entries are
			// checked the same way.
			$backup = $this->importService->parse(json_encode($document));
			$importId = $this->importService->start($userId, $backup, ImportService::SCOPE_ALL, [], self::SOURCE_PREFIX . $from);
		}
		// Only once it is all on the waitlist: what fails is tried again.
		$this->settingsService->setUserModelTransfer($userId, $switch);
		return $importId;
	}

	/**
	 * The model an import carried the decisions over from, or null when the
	 * import is of a file.
	 */
	public static function modelOf(string $source): ?int {
		if (strpos($source, self::SOURCE_PREFIX) !== 0) {
			return null;
		}
		$id = substr($source, strlen(self::SOURCE_PREFIX));
		return ctype_digit($id) ? (int) $id : null;
	}

	/**
	 * How far the current model got with the photos of the user, while the
	 * decisions of the previous model are carried over; null otherwise.
	 *
	 * It is over once the current model found all the photos of the user and
	 * analyzed them.
	 *
	 * @return array{from: int, analyzed: int, total: int}|null
	 */
	public function progress(string $userId): ?array {
		$switch = $this->currentSwitch();
		if (is_null($switch)) {
			return null;
		}
		$from = $this->settingsService->getPreviousFaceModel();
		$current = $this->settingsService->getCurrentFaceModel();
		if ($this->settingsService->getUserModelTransfer($userId) !== $switch) {
			// The next run of the background job carries them over. Until
			// then, the user is told where the names went, if there are any.
			if ($this->personMapper->countPersons($userId, $from) === 0) {
				return null;
			}
		} elseif (is_null($this->importMapper->findLastFrom($userId, self::SOURCE_PREFIX . $from))) {
			// Nothing to carry over.
			return null;
		}

		// Counted as the analysis picks its work, see countRemainingImages().
		$known = $this->imageMapper->countUserImages($userId, $current);
		$remaining = $this->imageMapper->countRemainingImages($current, $this->settingsService->getRefinementEnabled(), $userId);
		$fullScan = $this->settingsService->getUserFullScanDone($userId);
		if ($fullScan && $remaining === 0) {
			return null;
		}
		// Until the current model found all the photos, the previous one
		// says how many there are about. Not after: it keeps the photos
		// deleted since the switch.
		$total = $fullScan ? $known : max($known, $this->imageMapper->countUserImages($userId, $from));
		return ['from' => $from, 'analyzed' => $known - $remaining, 'total' => $total];
	}
}
