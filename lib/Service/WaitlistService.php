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

use OCP\AppFramework\Db\DoesNotExistException;
use OCP\AppFramework\Utility\ITimeFactory;
use OCP\Files\File;
use OCP\Files\IRootFolder;
use OCP\Files\NotFoundException;
use OCP\IDBConnection;

use OCA\FaceRecognition\Db\ClusterMapper;
use OCA\FaceRecognition\Db\Face;
use OCA\FaceRecognition\Db\FaceMapper;
use OCA\FaceRecognition\Db\ImageMapper;
use OCA\FaceRecognition\Db\ImportMapper;
use OCA\FaceRecognition\Db\PersonMapper;
use OCA\FaceRecognition\Db\WaitlistMapper;
use OCA\FaceRecognition\Db\XmpMapper;
use OCA\FaceRecognition\Helper\Decision;
use OCA\FaceRecognition\Helper\FaceRect;
use OCA\FaceRecognition\Helper\ImageMeta;

/**
 * Applies the decisions of the import waitlist, and fills it.
 *
 * An entry is a decision about one face: on which file, what the picture was
 * like, where the face was, and what the user decided. It is applied only to
 * the same, unchanged file: the same size in bytes, the same size of picture,
 * laid the same way, and only once the photo is fully analyzed. Then the face
 * at the same place gets the decision, if it has none: what the user decided
 * since always wins. Everything else waits, or waits for the user:
 *
 * - waiting: the photo is not fully analyzed, or missing, in the trash or
 *   excluded. Looked at again when that changes.
 * - review: same size of picture, but the file changed, lies otherwise, or
 *   nothing is known of it, or two faces fit. The user confirms each.
 * - conflict: the face has another decision. The current one stays, unless
 *   the user takes the one of the backup.
 * - not found: same file, but no face where the decision was. The user can
 *   take the box as a marking.
 * - unusable: the picture has another size. Never applied.
 *
 * The app puts entries there itself, before it deletes the faces of a photo
 * that changed, was deleted or cannot be reached (rememberImage()), so that a
 * photo that comes back gets its decisions back.
 *
 * A decision keeps its class: a face that was in a named cluster goes to a
 * cluster of that person and is not marked as set by hand. The faces of one
 * cluster of the backup end up in one cluster again. A cluster is never named
 * as a whole: an unnamed cluster that lost faces to a person gets a hint
 * instead, which the user confirms or not.
 */
class WaitlistService {

	public const OUTCOME_APPLIED = 'applied';
	public const OUTCOME_ALREADY = 'already';

	/** How long an entry waits before the user is asked whether to keep it */
	public const KEEP_ASKING_AFTER = 30 * 24 * 3600;

	/** @var IDBConnection */
	private $db;

	/** @var IRootFolder */
	private $rootFolder;

	/** @var ITimeFactory */
	private $timeFactory;

	/** @var WaitlistMapper */
	private $waitlistMapper;

	/** @var ImportMapper */
	private $importMapper;

	/** @var ImageMapper */
	private $imageMapper;

	/** @var FaceMapper */
	private $faceMapper;

	/** @var ClusterMapper */
	private $clusterMapper;

	/** @var PersonMapper */
	private $personMapper;

	/** @var FileService */
	private $fileService;

	/** @var SettingsService */
	private $settingsService;

	/** @var XmpMapper */
	private $xmpMapper;

	public function __construct(IDBConnection   $db,
	                            IRootFolder     $rootFolder,
	                            ITimeFactory    $timeFactory,
	                            WaitlistMapper  $waitlistMapper,
	                            ImportMapper    $importMapper,
	                            ImageMapper     $imageMapper,
	                            FaceMapper      $faceMapper,
	                            ClusterMapper   $clusterMapper,
	                            PersonMapper    $personMapper,
	                            FileService     $fileService,
	                            SettingsService $settingsService,
	                            XmpMapper       $xmpMapper)
	{
		$this->db              = $db;
		$this->rootFolder      = $rootFolder;
		$this->timeFactory     = $timeFactory;
		$this->waitlistMapper  = $waitlistMapper;
		$this->importMapper    = $importMapper;
		$this->imageMapper     = $imageMapper;
		$this->faceMapper      = $faceMapper;
		$this->clusterMapper   = $clusterMapper;
		$this->personMapper    = $personMapper;
		$this->fileService     = $fileService;
		$this->settingsService = $settingsService;
		$this->xmpMapper       = $xmpMapper;
	}

	/**
	 * Whether the photo is the file it was when the entry was taken: the
	 * same bytes, or bytes that differ only by the names the app wrote into
	 * it since.
	 */
	private function sameFile(string $userId, int $fileId, ImageMeta $entryMeta, ImageMeta $currentMeta): bool {
		if ($entryMeta->sameBytes($currentMeta)) {
			return true;
		}
		$row = $this->xmpMapper->find($userId, $fileId);
		return !is_null($row) && $entryMeta->sameFile($currentMeta, $row['sizes']);
	}

	// --- Filling it -------------------------------------------------------

	/**
	 * A waitlist entry from an entry of a backup (see BackupService::entryOf()).
	 *
	 * @param bool $sameServer whether the backup comes from this server: only
	 *  then are its file and cluster ids worth anything here
	 */
	public static function fromBackupEntry(array $entry, string $userId, ?int $importId, string $state, bool $sameServer, int $now): array {
		$image = $entry['image'] ?? null;
		$face = $entry['face'];
		$px = $face['px'] ?? null;
		$group = (string) ($entry['group'] ?? '');

		return [
			'user' => $userId,
			'import_id' => $importId,
			'state' => $state,
			'decision' => $entry['decision'],
			'person' => $entry['person'] ?? null,
			'hidden' => (bool) ($entry['hidden'] ?? false),
			// A cluster id of another server says nothing here.
			'group_key' => ($sameServer || $group === '') ? $group : 'x' . $group,
			'file_id' => $sameServer ? ($entry['file']['id'] ?? null) : null,
			'path' => $entry['file']['path'] ?? null,
			'file_size' => $entry['file']['size'] ?? null,
			'width' => $image['width'] ?? null,
			'height' => $image['height'] ?? null,
			'orientation' => $image['orientation'] ?? null,
			'rotated' => is_null($image) ? null : (['yes' => 1, 'no' => 0][$image['rotated']] ?? null),
			'meta_known' => !is_null($image),
			'box_x' => $face['x'] ?? null,
			'box_y' => $face['y'] ?? null,
			'box_w' => $face['w'] ?? null,
			'box_h' => $face['h'] ?? null,
			'px_x' => is_array($px) ? $px[0] : null,
			'px_y' => is_array($px) ? $px[1] : null,
			'px_w' => is_array($px) ? $px[2] : null,
			'px_h' => is_array($px) ? $px[3] : null,
			'marking' => (bool) ($face['marking'] ?? false),
			'candidates' => null,
			'created_at' => $now,
			'updated_at' => $now,
		];
	}

	/**
	 * Puts the decisions on the faces of an image on the waitlist, before the
	 * app deletes those faces: the photo changed, was deleted, or cannot be
	 * reached any more. When it comes back, the decisions come back with it,
	 * by the same rules as an import.
	 *
	 * @param int[]|null $faceIds only these faces of the image
	 * @param string|null $path where the file is, in the files of the user
	 * @return int how many decisions were kept
	 */
	public function rememberImage(string $userId, int $imageId, ?array $faceIds = null, ?string $path = null): int {
		$modelId = $this->settingsService->getCurrentFaceModel();
		$rows = $this->faceMapper->findDecisionRows($userId, $modelId, [$imageId]);
		$now = $this->timeFactory->getTime();

		$entries = [];
		foreach ($rows as $row) {
			if (!is_null($faceIds) && !in_array((int) $row['id'], $faceIds, true)) {
				continue;
			}
			$entry = BackupService::entryOf($row, $path);
			if (is_null($entry)) {
				continue;
			}
			$entries[] = self::fromBackupEntry($entry, $userId, null, WaitlistMapper::STATE_WAITING, true, $now);
		}
		$this->waitlistMapper->insertAll($entries);
		return count($entries);
	}

	/**
	 * Empties the waitlist of the user, and forgets the imports and hints.
	 */
	public function clearUser(string $userId): void {
		$this->waitlistMapper->deleteUser($userId);
		$this->importMapper->deleteUser($userId);
	}

	// --- Applying it ------------------------------------------------------

	/**
	 * Looks at an entry, and applies it when it can. The entry leaves the
	 * waitlist when it was applied, or when the face had that decision
	 * already; otherwise it is left in the state it is in now.
	 *
	 * @return string the outcome: one of the OUTCOME_* or a waitlist state
	 */
	public function evaluate(array $entry): string {
		$userId = $entry['user'];
		$modelId = $this->settingsService->getCurrentFaceModel();

		$file = $this->resolveFile($entry);
		if (is_null($file)) {
			return $this->leave($entry, WaitlistMapper::STATE_WAITING);
		}
		$changes = ['file_id' => (int) $file->getId()];

		$image = $this->imageMapper->findFromFile($userId, $modelId, (int) $file->getId());
		if (is_null($image) || !$this->isAnalyzed($image)) {
			return $this->leave($entry, WaitlistMapper::STATE_WAITING, $changes);
		}
		$imageId = (int) $image->getId();

		$current = $this->imageMapper->findMetaState($imageId);
		if (is_null($current) || $current['state'] === ImageMeta::STATE_PENDING) {
			// Analyzed before the app recorded what on: the backfill will.
			return $this->leave($entry, WaitlistMapper::STATE_WAITING, $changes);
		}
		$currentMeta = ($current['state'] === ImageMeta::STATE_KNOWN) ? $current['meta'] : null;
		$entryMeta = self::metaOf($entry);

		$box = $this->boxOn($entry, $currentMeta ?? $current['meta']);
		$faces = $this->faceMapper->findFacesWithDecisionOfImage($imageId);
		$candidates = is_null($box) ? [] : self::facesAt($box, $faces);
		$changes['candidates'] = array_map(function (array $face): int {
			return (int) $face['id'];
		}, $candidates);

		if (!is_null($currentMeta) && !is_null($entryMeta) && !$entryMeta->sameSize($currentMeta)) {
			return $this->leave($entry, WaitlistMapper::STATE_UNUSABLE, ['candidates' => null] + $changes);
		}
		if (is_null($currentMeta) || is_null($entryMeta) ||
		    !$this->sameFile($userId, (int) $file->getId(), $entryMeta, $currentMeta) ||
		    ($entryMeta->sameLayout($currentMeta) !== true)) {
			// Only the user can tell. A face that has the decision already
			// needs nobody, though: the clustering may have put it there.
			if (count($candidates) === 1 && $this->hasDecisionOf($entry, $candidates[0])) {
				return $this->done($entry, self::OUTCOME_ALREADY);
			}
			return $this->leave($entry, WaitlistMapper::STATE_REVIEW, $changes);
		}

		if (count($candidates) > 1) {
			return $this->leave($entry, WaitlistMapper::STATE_REVIEW, $changes);
		}
		if (count($candidates) === 0) {
			if ($entry['decision'] === Decision::MANUAL) {
				$this->db->beginTransaction();
				try {
					$this->addMarking($entry, $imageId, $box, $currentMeta, $modelId);
					$this->db->commit();
				} catch (\Throwable $e) {
					$this->db->rollBack();
					throw $e;
				}
				return $this->done($entry, self::OUTCOME_APPLIED);
			}
			return $this->leave($entry, WaitlistMapper::STATE_NOT_FOUND, $changes);
		}

		$face = $candidates[0];
		$currentDecision = Decision::of($face);
		if (!is_null($currentDecision)) {
			if (self::decisionOf($entry)->sameAs($currentDecision)) {
				if ($entry['decision'] === Decision::MANUAL && $currentDecision->class === Decision::NAMED) {
					// The backup knows it was set by hand: that is only more.
					$this->faceMapper->markFaceManual((int) $face['id']);
				}
				return $this->done($entry, self::OUTCOME_ALREADY);
			}
			return $this->leave($entry, WaitlistMapper::STATE_CONFLICT, $changes);
		}

		$this->db->beginTransaction();
		try {
			$this->apply($entry, $face, $modelId, false);
			$this->db->commit();
		} catch (\Throwable $e) {
			$this->db->rollBack();
			throw $e;
		}
		return $this->done($entry, self::OUTCOME_APPLIED);
	}

	/**
	 * The user confirms an entry: the decision goes to the given face, or,
	 * without one, a marking with the decision is drawn where the face was.
	 * What the user confirms is set by hand, whatever face it lands on.
	 */
	public function accept(string $userId, int $entryId, ?int $faceId): void {
		$entry = $this->waitlistMapper->find($userId, $entryId);
		if (is_null($entry)) {
			throw new DoesNotExistException('No such entry');
		}
		if (in_array($entry['state'], [WaitlistMapper::STATE_NEW, WaitlistMapper::STATE_WAITING, WaitlistMapper::STATE_UNUSABLE], true)) {
			throw new \InvalidArgumentException('This entry cannot be applied');
		}

		$modelId = $this->settingsService->getCurrentFaceModel();
		$file = $this->resolveFile($entry);
		$image = is_null($file) ? null : $this->imageMapper->findFromFile($userId, $modelId, (int) $file->getId());
		if (is_null($image)) {
			throw new \InvalidArgumentException('The photo is not there');
		}
		$imageId = (int) $image->getId();

		$face = null;
		if (!is_null($faceId)) {
			foreach ($this->faceMapper->findFacesWithDecisionOfImage($imageId) as $row) {
				if ((int) $row['id'] === $faceId) {
					$face = $row;
				}
			}
			if (is_null($face)) {
				throw new \InvalidArgumentException('The face is not on the photo');
			}
		}

		$this->db->beginTransaction();
		try {
			if (is_null($face)) {
				if ($entry['decision'] === Decision::DETACHED) {
					throw new \InvalidArgumentException('A face taken out of a person is not drawn again');
				}
				$current = $this->imageMapper->findMetaState($imageId);
				$this->addMarking($entry, $imageId, $this->boxOn($entry, $current['meta'] ?? null), $current['meta'] ?? null, $modelId);
			} else {
				$this->apply($entry, $face, $modelId, true);
			}
			$this->done($entry, self::OUTCOME_APPLIED);
			$this->db->commit();
		} catch (\Throwable $e) {
			$this->db->rollBack();
			throw $e;
		}
	}

	/**
	 * The user takes, at once, every entry to look at for which one face is
	 * at the place: each gets its decision as if confirmed one by one. An
	 * entry with no face or with several there is left for the user.
	 *
	 * @return array{looked: int, accepted: int, last: int, done: bool}
	 */
	public function acceptAllSingle(string $userId, string $state, int $afterId, int $limit): array {
		if (!in_array($state, [WaitlistMapper::STATE_REVIEW], true)) {
			throw new \InvalidArgumentException('Only entries to look at are taken at once');
		}
		$entries = $this->waitlistMapper->findAfter($userId, [$state], $afterId, $limit);
		$accepted = 0;
		$last = $afterId;
		foreach ($entries as $entry) {
			$last = (int) $entry['id'];
			// What settled itself since is not confirmed again.
			if ($this->evaluate($entry) !== $state) {
				continue;
			}
			$entry = $this->waitlistMapper->find($userId, (int) $entry['id']);
			if (is_null($entry) || count($entry['candidates'] ?? []) !== 1) {
				continue;
			}
			try {
				$this->accept($userId, (int) $entry['id'], (int) $entry['candidates'][0]);
				$accepted++;
			} catch (\InvalidArgumentException | DoesNotExistException $e) {
				// Changed under the hands: left for the user.
			}
		}
		$this->finishImports($userId);
		return ['looked' => count($entries), 'accepted' => $accepted, 'last' => $last, 'done' => count($entries) < $limit];
	}

	/**
	 * The user discards entries.
	 *
	 * @param int[] $entryIds
	 */
	public function discard(string $userId, array $entryIds): void {
		$this->waitlistMapper->deleteAll($userId, $entryIds);
		$this->finishImports($userId);
	}

	/**
	 * Says that the imports of the user that have nothing left to look at are
	 * done.
	 */
	public function finishImports(string $userId): void {
		foreach ($this->importMapper->findRunning($userId) as $importId) {
			if ($this->waitlistMapper->countByState($userId, $importId)[WaitlistMapper::STATE_NEW] === 0) {
				$this->importMapper->finish($importId, $this->timeFactory->getTime());
			}
		}
	}

	/**
	 * What the user needs to decide about an entry: the photo as it is now,
	 * where the face was on it, the faces that are there now with what they
	 * carry, and why the app did not decide itself. Boxes are parts of the
	 * picture (left, top, width, height between 0 and 1), so that they fit a
	 * preview of any size.
	 *
	 * @return array<string, mixed>
	 */
	public function describe(array $entry): array {
		$userId = $entry['user'];
		$described = [
			'id' => (int) $entry['id'],
			'state' => $entry['state'],
			'decision' => $entry['decision'],
			'person' => $entry['person'],
			'hidden' => (bool) $entry['hidden'],
			'created' => (int) $entry['created_at'],
			'path' => $entry['path'],
			'fileId' => null,
			'etag' => null,
			'box' => null,
			'candidates' => [],
			'reasons' => [],
			'canMark' => false,
		];

		$file = $this->resolveFile($entry);
		if (is_null($file)) {
			return $described;
		}
		$userFolder = $this->rootFolder->getUserFolder($userId);
		$described['fileId'] = (int) $file->getId();
		$described['etag'] = $file->getEtag();
		$described['path'] = ltrim((string) $userFolder->getRelativePath($file->getPath()), '/');

		$modelId = $this->settingsService->getCurrentFaceModel();
		$image = $this->imageMapper->findFromFile($userId, $modelId, (int) $file->getId());
		$current = is_null($image) ? null : $this->imageMapper->findMetaState((int) $image->getId());
		$currentMeta = $current['meta'] ?? null;
		$entryMeta = self::metaOf($entry);

		if ($entry['state'] === WaitlistMapper::STATE_UNUSABLE) {
			// The picture is another: a box would be in the wrong place.
			return $described;
		}

		// The frame the boxes are drawn on: the picture as analyzed now, or
		// as the backup knew it.
		$frame = $currentMeta ?? $entryMeta;
		$pixels = $this->boxOn($entry, $currentMeta);
		if (!is_null($frame) && !is_null($pixels)) {
			$described['box'] = self::partsOf($pixels, $frame);
		} elseif (!is_null($entry['box_x'])) {
			$described['box'] = [
				'left' => $entry['box_x'] - $entry['box_w'] / 2,
				'top' => $entry['box_y'] - $entry['box_h'] / 2,
				'width' => $entry['box_w'],
				'height' => $entry['box_h'],
			];
		}

		if (!is_null($image)) {
			$faces = $this->faceMapper->findFacesWithDecisionOfImage((int) $image->getId());
			$at = is_null($pixels) ? [] : self::facesAt($pixels, $faces);
			$ids = array_map('intval', $entry['candidates'] ?? []);
			foreach ($at as $face) {
				$ids[] = (int) $face['id'];
			}
			foreach ($faces as $face) {
				if (!in_array((int) $face['id'], $ids, true)) {
					continue;
				}
				$decision = Decision::of($face);
				$described['candidates'][] = [
					'id' => (int) $face['id'],
					'box' => is_null($frame) ? null : self::partsOf($face, $frame),
					'current' => is_null($decision) ? null : $decision->toArray(),
				];
			}
			$described['canMark'] = ($entry['decision'] !== Decision::DETACHED) && !is_null($pixels ?? $described['box']);
		}

		if ($entry['state'] === WaitlistMapper::STATE_REVIEW) {
			$state = $current['state'] ?? null;
			if (is_null($entryMeta) || $state !== ImageMeta::STATE_KNOWN) {
				$described['reasons'][] = 'unknown';
			} else {
				if (!$this->sameFile($userId, (int) $file->getId(), $entryMeta, $currentMeta)) {
					$described['reasons'][] = 'changed';
				}
				if ($entryMeta->sameLayout($currentMeta) !== true) {
					$described['reasons'][] = 'layout';
				}
			}
			if (count($described['candidates']) > 1) {
				$described['reasons'][] = 'several';
			}
		}
		return $described;
	}

	/**
	 * A box in pixels as parts of the picture.
	 *
	 * @param array{x: int|string, y: int|string, width: int|string, height: int|string} $box
	 * @return array{left: float, top: float, width: float, height: float}
	 */
	public static function partsOf(array $box, ImageMeta $frame): array {
		return [
			'left' => round((int) $box['x'] / $frame->width, 4),
			'top' => round((int) $box['y'] / $frame->height, 4),
			'width' => round((int) $box['width'] / $frame->width, 4),
			'height' => round((int) $box['height'] / $frame->height, 4),
		];
	}

	/**
	 * Gives the face the decision of the entry.
	 *
	 * @param bool $confirmed whether the user confirmed it, which makes it a
	 *  decision set by hand, and overrides what the face had
	 */
	private function apply(array $entry, array $face, int $modelId, bool $confirmed): void {
		$userId = $entry['user'];
		$faceId = (int) $face['id'];
		$oldCluster = is_null($face['cluster']) ? null : (int) $face['cluster'];
		$oldNamed = !is_null($face['person'] ?? null) || !self::truthy($face['cluster_visible'] ?? true);
		$person = $entry['person'];
		$class = $entry['decision'];
		if ($confirmed && in_array($class, [Decision::NAMED, Decision::HIDDEN], true)) {
			$class = Decision::MANUAL;
		}

		$newCluster = $oldCluster;
		switch ($class) {
			case Decision::DETACHED:
				$newCluster = $this->clusterMapper->create($userId, $modelId);
				$this->faceMapper->moveToCluster($faceId, $newCluster);
				$this->faceMapper->markDetached($faceId);
				break;
			case Decision::HIDDEN:
				$newCluster = $this->groupCluster($entry, $modelId, false);
				$this->faceMapper->moveToCluster($faceId, $newCluster);
				break;
			case Decision::NAMED:
				$newCluster = $this->groupCluster($entry, $modelId, true);
				$this->faceMapper->moveToCluster($faceId, $newCluster);
				break;
			case Decision::MANUAL:
			default:
				if ($entry['hidden']) {
					$newCluster = $this->groupCluster($entry, $modelId, false);
					$this->faceMapper->placeFace($faceId, $newCluster, false);
				} elseif (!is_null($person)) {
					$newCluster = $this->groupCluster($entry, $modelId, true);
					$this->faceMapper->placeFace($faceId, $newCluster, self::truthy($face['is_groupable'] ?? true));
				} else {
					$this->faceMapper->markFaceManual($faceId);
				}
				break;
		}

		if ($confirmed && $class !== Decision::DETACHED && self::truthy($face['is_detached'] ?? false)) {
			$this->clearDetached($faceId);
		}

		if (!is_null($oldCluster) && $oldCluster !== $newCluster) {
			if (!$oldNamed && !is_null($person) && !$entry['hidden']) {
				// The rest of the unnamed cluster may be that person too, but
				// only the user can say so.
				$this->importMapper->addHint($userId, $oldCluster, $person);
			}
			$this->clusterMapper->removeIfEmpty($oldCluster);
		}
	}

	/**
	 * Draws a marking with the decision of the entry where the face was: a
	 * face set by hand that the analysis did not find again.
	 */
	private function addMarking(array $entry, int $imageId, ?array $box, ?ImageMeta $meta, int $modelId): void {
		if (is_null($box)) {
			throw new \InvalidArgumentException('Nothing says where the face was');
		}
		if (!is_null($meta)) {
			$box = self::clamp($box, $meta);
		}

		$clusterId = null;
		if ($entry['hidden']) {
			$clusterId = $this->groupCluster($entry, $modelId, false);
		} elseif (!is_null($entry['person'])) {
			$clusterId = $this->groupCluster($entry, $modelId, true);
		}

		$marking = Face::marked($imageId, $box, $clusterId);
		if ($entry['hidden']) {
			$marking->setIsGroupable(false);
		}
		$this->faceMapper->insertFace($marking);
	}

	/**
	 * The cluster the faces of the group of the entry go to: the one created
	 * for the group before, the cluster the group was on this server if it is
	 * still the same, or a new one.
	 */
	private function groupCluster(array $entry, int $modelId, bool $visible): int {
		$userId = $entry['user'];
		$scope = $entry['import_id'] ?? 0;
		$key = ($entry['group_key'] === '') ? 'w' . $entry['id'] : $entry['group_key'];
		$person = $entry['person'];

		$known = $this->importMapper->findGroupCluster($userId, $scope, $key, $modelId);
		if (!is_null($known) && $this->clusterIs($userId, $known, $modelId, $person, $visible)) {
			return $known;
		}

		if (preg_match('/^c(\d+)$/', $key, $matches) && $this->clusterIs($userId, (int) $matches[1], $modelId, $person, $visible)) {
			$this->importMapper->setGroupCluster($userId, $scope, $key, $modelId, (int) $matches[1]);
			return (int) $matches[1];
		}

		$clusterId = $this->clusterMapper->create($userId, $modelId);
		if (!$visible) {
			$this->clusterMapper->setVisibility($clusterId, false);
		}
		if (!is_null($person)) {
			$this->clusterMapper->setPerson($clusterId, $this->personMapper->findOrCreateByName($userId, $person)->getId());
		}
		$this->importMapper->setGroupCluster($userId, $scope, $key, $modelId, $clusterId);
		return $clusterId;
	}

	/**
	 * Whether the cluster is there, of the user and model, with that person
	 * and that visibility.
	 */
	private function clusterIs(string $userId, int $clusterId, int $modelId, ?string $person, bool $visible): bool {
		try {
			$cluster = $this->clusterMapper->find($userId, $clusterId);
		} catch (DoesNotExistException $e) {
			return false;
		}
		if ((int) $cluster->getModel() !== $modelId || (bool) $cluster->getIsVisible() !== $visible) {
			return false;
		}
		$name = null;
		if (!is_null($cluster->getPerson())) {
			try {
				$name = $this->personMapper->find($userId, (int) $cluster->getPerson())->getName();
			} catch (DoesNotExistException $e) {
				$name = null;
			}
		}
		return $name === $person;
	}

	private function clearDetached(int $faceId): void {
		$qb = $this->db->getQueryBuilder();
		$qb->update('facerecog_faces')
			->set('is_detached', $qb->createNamedParameter(false, \OCP\DB\QueryBuilder\IQueryBuilder::PARAM_BOOL))
			->where($qb->expr()->eq('id', $qb->createNamedParameter($faceId, \OCP\DB\QueryBuilder\IQueryBuilder::PARAM_INT)))
			->executeStatement();
	}

	/**
	 * Whether the face says what the entry says already.
	 */
	private function hasDecisionOf(array $entry, array $face): bool {
		$current = Decision::of($face);
		return !is_null($current) && self::decisionOf($entry)->sameAs($current);
	}

	/**
	 * The entry leaves the waitlist: it was applied, or it was there already.
	 */
	private function done(array $entry, string $outcome): string {
		if (isset($entry['id'])) {
			$this->waitlistMapper->delete((int) $entry['id']);
		}
		if (!is_null($entry['import_id'] ?? null)) {
			$this->importMapper->count((int) $entry['import_id'], $outcome === self::OUTCOME_ALREADY ? 'already' : 'applied');
		}
		return $outcome;
	}

	/**
	 * The entry stays on the waitlist, in the given state.
	 */
	private function leave(array $entry, string $state, array $changes = []): string {
		if (isset($entry['id'])) {
			$this->waitlistMapper->update((int) $entry['id'], ['state' => $state, 'updated_at' => $this->timeFactory->getTime()] + $changes);
		}
		return $state;
	}

	/**
	 * The file of the entry: by its id, which only an entry of this server
	 * has, and else by its path. Null when it is not there, or is excluded
	 * from the analysis.
	 */
	private function resolveFile(array $entry): ?File {
		$userFolder = $this->rootFolder->getUserFolder($entry['user']);
		$file = null;
		if (!is_null($entry['file_id'])) {
			$nodes = $userFolder->getById((int) $entry['file_id']);
			$file = empty($nodes) ? null : $nodes[0];
		}
		if (!($file instanceof File) && !is_null($entry['path']) && $entry['path'] !== '') {
			try {
				$file = $userFolder->get($entry['path']);
			} catch (NotFoundException $e) {
				$file = null;
			}
		}
		if (!($file instanceof File)) {
			return null;
		}
		if (!$this->fileService->isAllowedNode($file, (string) $entry['user']) || $this->fileService->isUnderNoDetection($file)) {
			return null;
		}
		return $file;
	}

	/**
	 * Whether the photo is analyzed for good: refined, or processed when
	 * there is no refinement, and without an error.
	 */
	private function isAnalyzed($image): bool {
		if (!is_null($image->getError())) {
			return false;
		}
		return $this->settingsService->getRefinementEnabled() ? (bool) $image->getIsRefined() : (bool) $image->getIsProcessed();
	}

	/**
	 * What the entry says the picture was like, or null when it does not
	 * know.
	 */
	public static function metaOf(array $entry): ?ImageMeta {
		if (!$entry['meta_known']) {
			return null;
		}
		return ImageMeta::fromRow($entry);
	}

	/**
	 * Where the face of the entry is on the picture: from the parts of the
	 * picture when the size of the picture is known, else the pixels as they
	 * were stored.
	 *
	 * @return array{x: int, y: int, width: int, height: int}|null
	 */
	public function boxOn(array $entry, ?ImageMeta $meta): ?array {
		if (!is_null($meta) && !is_null($entry['box_x'])) {
			return $meta->pixelBox(['x' => $entry['box_x'], 'y' => $entry['box_y'], 'w' => $entry['box_w'], 'h' => $entry['box_h']]);
		}
		if (!is_null($entry['px_x'])) {
			return ['x' => $entry['px_x'], 'y' => $entry['px_y'], 'width' => $entry['px_w'], 'height' => $entry['px_h']];
		}
		return null;
	}

	/**
	 * The faces at the place of the box, the one that overlaps most first.
	 *
	 * @param array<int, array<string, mixed>> $faces
	 * @return array<int, array<string, mixed>>
	 */
	public static function facesAt(array $box, array $faces): array {
		$edges = FaceRect::edges($box);
		$found = [];
		foreach ($faces as $face) {
			$overlap = FaceRect::overlapPercent($edges, FaceRect::edges($face));
			if ($overlap >= FaceRect::SAME_FACE_MIN_OVERLAP) {
				$face['overlap'] = $overlap;
				$found[] = $face;
			}
		}
		usort($found, function (array $a, array $b): int {
			return $b['overlap'] <=> $a['overlap'];
		});
		return $found;
	}

	private static function decisionOf(array $entry): Decision {
		return new Decision($entry['decision'], $entry['person'], (bool) $entry['hidden']);
	}

	/**
	 * @return array{x: int, y: int, width: int, height: int}
	 */
	private static function clamp(array $box, ImageMeta $meta): array {
		$x = max(0, min($box['x'], $meta->width - 1));
		$y = max(0, min($box['y'], $meta->height - 1));
		return [
			'x' => $x,
			'y' => $y,
			'width' => max(1, min($box['width'], $meta->width - $x)),
			'height' => max(1, min($box['height'], $meta->height - $y)),
		];
	}

	private static function truthy($value): bool {
		return $value === true || $value === 1 || $value === '1' || $value === 't' || $value === 'true';
	}
}
