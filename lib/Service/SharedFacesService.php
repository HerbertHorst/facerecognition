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

namespace OCA\FaceRecognition\Service;

use OCP\DB\QueryBuilder\IQueryBuilder;
use OCP\Files\File;
use OCP\Files\IRootFolder;
use OCP\Files\Node;
use OCP\IDBConnection;
use OCP\IUserManager;

use Psr\Log\LoggerInterface;

use OCA\FaceRecognition\Db\ClusterMapper;
use OCA\FaceRecognition\Db\Face;
use OCA\FaceRecognition\Db\FaceMapper;
use OCA\FaceRecognition\Db\ImageMapper;
use OCA\FaceRecognition\Db\PersonMapper;
use OCA\FaceRecognition\Helper\FaceRect;

/**
 * What one account has to do with the faces of another one, on a photo both
 * of them can see.
 *
 * The persons of an account are its own: nobody else names them, joins them
 * or takes them apart. Two things cross that line, and both stay on the
 * single photo:
 *
 *  - the names the other account gave to the faces of a photo are proposed
 *    to an account that has faces of its own on the same photo, and never
 *    applied by themselves;
 *  - an account can allow whoever may change a photo to correct the name of
 *    a face of its own on that photo. That is off unless the account asks
 *    for it, and it moves one face, never a whole person.
 */
class SharedFacesService {

	/** How many names are proposed for one cluster at most */
	public const MAX_SUGGESTIONS = 3;

	/** How many clusters are asked about in one statement */
	private const CLUSTERS_PER_CHUNK = 500;

	/** @var IDBConnection */
	private $db;

	/** @var FaceMapper */
	private $faceMapper;

	/** @var ImageMapper */
	private $imageMapper;

	/** @var ClusterMapper */
	private $clusterMapper;

	/** @var PersonMapper */
	private $personMapper;

	/** @var SettingsService */
	private $settingsService;

	/** @var IRootFolder */
	private $rootFolder;

	/** @var IUserManager */
	private $userManager;

	/** @var LoggerInterface */
	private $logger;

	public function __construct(IDBConnection   $db,
	                            FaceMapper      $faceMapper,
	                            ImageMapper     $imageMapper,
	                            ClusterMapper   $clusterMapper,
	                            PersonMapper    $personMapper,
	                            SettingsService $settingsService,
	                            IRootFolder     $rootFolder,
	                            IUserManager    $userManager,
	                            LoggerInterface $logger)
	{
		$this->db              = $db;
		$this->faceMapper      = $faceMapper;
		$this->imageMapper     = $imageMapper;
		$this->clusterMapper   = $clusterMapper;
		$this->personMapper    = $personMapper;
		$this->settingsService = $settingsService;
		$this->rootFolder      = $rootFolder;
		$this->userManager     = $userManager;
		$this->logger          = $logger;
	}

	/**
	 * The file as the user reaches it, or null when they cannot: it is not
	 * theirs, not shared with them, or gone.
	 */
	public function nodeOf(string $userId, int $fileId): ?File {
		try {
			$nodes = $this->rootFolder->getUserFolder($userId)->getById($fileId);
		} catch (\Exception $e) {
			return null;
		}
		foreach ($nodes as $node) {
			if ($node instanceof File) {
				return $node;
			}
		}
		return null;
	}

	/**
	 * The name an account goes by, for the people it shares photos with.
	 */
	public function displayNameOf(string $userId): string {
		$name = $this->userManager->getDisplayName($userId);
		return (is_null($name) || $name === '') ? $userId : $name;
	}

	/**
	 * Whether $editor may correct the faces of $owner on the photo.
	 *
	 * The owner of the faces has to have asked for it, and the editor has to
	 * be allowed to change the photo itself: a name can end up written into
	 * the file, so correcting it is no less than changing the file.
	 *
	 * @param Node $node The photo as the editor reaches it
	 */
	public function canEdit(string $editor, string $owner, Node $node): bool {
		return is_null($this->whyNotEditable($editor, $owner, $node));
	}

	/**
	 * Why $editor may not correct the faces of $owner on the photo, or null
	 * when they may: 'own' (they are the editor's own, and are edited as
	 * such), 'not_allowed' (the owner did not ask for it), 'read_only' (the
	 * editor cannot change the photo).
	 *
	 * @param Node $node The photo as the editor reaches it
	 */
	public function whyNotEditable(string $editor, string $owner, Node $node): ?string {
		if ($editor === $owner) {
			return 'own';
		}
		if (!$this->settingsService->getUserEnabled($owner) ||
		    !$this->settingsService->getUserSharedEdit($owner)) {
			return 'not_allowed';
		}
		if (!$node->isUpdateable()) {
			return 'read_only';
		}
		return null;
	}

	/**
	 * The faces the other accounts have on a file, account by account. Only
	 * what is somebody there: a face in a hidden cluster is ignored by its
	 * account, and one in no cluster at all is not placed yet.
	 *
	 * Whoever asks has to be able to see the file; that is for the caller to
	 * check, with nodeOf().
	 *
	 * @return array<string, array<int, array{id: int, x: int, y: int, width: int, height: int, cluster: int, personName: string|null}>>
	 *  [userId => faces]
	 */
	public function findFacesOfOthers(string $userId, int $modelId, int $fileId): array {
		$qb = $this->db->getQueryBuilder();
		$qb->select('f.id', 'f.x', 'f.y', 'f.width', 'f.height', 'f.cluster', 'i.user', 'p.name')
			->from('facerecog_faces', 'f')
			->innerJoin('f', 'facerecog_images', 'i', $qb->expr()->eq('i.id', 'f.image'))
			->innerJoin('f', 'facerecog_clusters', 'c', $qb->expr()->eq('c.id', 'f.cluster'))
			->leftJoin('c', 'facerecog_persons', 'p', $qb->expr()->eq('p.id', 'c.person'))
			->where($qb->expr()->eq('i.file', $qb->createNamedParameter($fileId, IQueryBuilder::PARAM_INT)))
			->andWhere($qb->expr()->eq('i.model', $qb->createNamedParameter($modelId, IQueryBuilder::PARAM_INT)))
			->andWhere($qb->expr()->neq('i.user', $qb->createNamedParameter($userId)))
			->andWhere($qb->expr()->eq('c.is_visible', $qb->createNamedParameter(true, IQueryBuilder::PARAM_BOOL)))
			->orderBy('i.user')
			->addOrderBy('f.id');

		$result = $qb->executeQuery();
		$others = [];
		while ($row = $result->fetch()) {
			$others[(string) $row['user']][] = [
				'id'         => (int) $row['id'],
				'x'          => (int) $row['x'],
				'y'          => (int) $row['y'],
				'width'      => (int) $row['width'],
				'height'     => (int) $row['height'],
				'cluster'    => (int) $row['cluster'],
				'personName' => is_null($row['name']) ? null : (string) $row['name'],
			];
		}
		$result->closeCursor();

		return $others;
	}

	/**
	 * For each of the given faces of the user, the name another account gave
	 * to the face at the same place of the same photo. Of several, the one
	 * that overlaps most.
	 *
	 * @param Face[] $faces Faces of one file
	 * @param array $others What findFacesOfOthers() gave for that file
	 *
	 * @return array<int, array{name: string, user: string, userName: string}> [faceId => proposal]
	 */
	public function suggestNamesForFaces(array $faces, array $others): array {
		$suggestions = [];
		foreach ($faces as $face) {
			$edges = FaceRect::edgesOf($face);
			$best = null;
			$bestOverlap = 0.0;
			foreach ($others as $user => $theirs) {
				foreach ($theirs as $their) {
					if (is_null($their['personName'])) {
						continue;
					}
					$overlap = FaceRect::overlapPercent($edges, FaceRect::edges($their));
					if ($overlap >= FaceRect::SAME_FACE_MIN_OVERLAP && $overlap > $bestOverlap) {
						$best = ['name' => $their['personName'], 'user' => (string) $user];
						$bestOverlap = $overlap;
					}
				}
			}
			if (!is_null($best)) {
				$best['userName'] = $this->displayNameOf($best['user']);
				$suggestions[(int) $face->getId()] = $best;
			}
		}
		return $suggestions;
	}

	/**
	 * For each of the given clusters of the user, the names other accounts
	 * gave to its faces: the same photo, the face at the same place. The
	 * names most faces carry come first.
	 *
	 * Nothing is asked of the other accounts for it: an account sees their
	 * persons on the photos it can see anyway, which is where these faces
	 * are.
	 *
	 * @param int[] $clusterIds
	 *
	 * @return array<int, array<int, array{name: string, user: string, userName: string, faces: int}>>
	 *  [clusterId => proposals]
	 */
	public function suggestNamesForClusters(string $userId, int $modelId, array $clusterIds): array {
		$counts = [];
		foreach (array_chunk(array_values(array_unique($clusterIds)), self::CLUSTERS_PER_CHUNK) as $chunk) {
			$qb = $this->db->getQueryBuilder();
			$qb->select('f.id', 'f.cluster', 'f.x', 'f.y', 'f.width', 'f.height', 'p.name')
				->selectAlias('o.x', 'ox')
				->selectAlias('o.y', 'oy')
				->selectAlias('o.width', 'ow')
				->selectAlias('o.height', 'oh')
				->selectAlias('oi.user', 'other')
				->from('facerecog_faces', 'f')
				->innerJoin('f', 'facerecog_images', 'i', $qb->expr()->eq('i.id', 'f.image'))
				->innerJoin('i', 'facerecog_images', 'oi', $qb->expr()->andX(
					$qb->expr()->eq('oi.file', 'i.file'),
					$qb->expr()->eq('oi.model', 'i.model'),
					$qb->expr()->neq('oi.user', 'i.user')
				))
				->innerJoin('oi', 'facerecog_faces', 'o', $qb->expr()->eq('o.image', 'oi.id'))
				->innerJoin('o', 'facerecog_clusters', 'c', $qb->expr()->andX(
					$qb->expr()->eq('c.id', 'o.cluster'),
					$qb->expr()->eq('c.is_visible', $qb->createNamedParameter(true, IQueryBuilder::PARAM_BOOL))
				))
				->innerJoin('c', 'facerecog_persons', 'p', $qb->expr()->eq('p.id', 'c.person'))
				->where($qb->expr()->eq('i.user', $qb->createNamedParameter($userId)))
				->andWhere($qb->expr()->eq('i.model', $qb->createNamedParameter($modelId, IQueryBuilder::PARAM_INT)))
				->andWhere($qb->expr()->in('f.cluster', $qb->createNamedParameter($chunk, IQueryBuilder::PARAM_INT_ARRAY)));

			$result = $qb->executeQuery();
			// One face counts once for a name of an account, however many
			// faces of that account overlap it.
			$seen = [];
			while ($row = $result->fetch()) {
				$mine = ['x' => (int) $row['x'], 'y' => (int) $row['y'], 'width' => (int) $row['width'], 'height' => (int) $row['height']];
				$theirs = ['x' => (int) $row['ox'], 'y' => (int) $row['oy'], 'width' => (int) $row['ow'], 'height' => (int) $row['oh']];
				if (FaceRect::overlapPercent(FaceRect::edges($mine), FaceRect::edges($theirs)) < FaceRect::SAME_FACE_MIN_OVERLAP) {
					continue;
				}
				$key = $row['id'] . "\0" . $row['other'] . "\0" . $row['name'];
				if (isset($seen[$key])) {
					continue;
				}
				$seen[$key] = true;

				$cluster = (int) $row['cluster'];
				$who = $row['other'] . "\0" . $row['name'];
				if (!isset($counts[$cluster][$who])) {
					$counts[$cluster][$who] = ['name' => (string) $row['name'], 'user' => (string) $row['other'], 'faces' => 0];
				}
				$counts[$cluster][$who]['faces']++;
			}
			$result->closeCursor();
		}

		$suggestions = [];
		foreach ($counts as $cluster => $names) {
			$names = array_values($names);
			usort($names, function (array $a, array $b): int {
				return [$b['faces'], $a['name'], $a['user']] <=> [$a['faces'], $b['name'], $b['user']];
			});
			$names = array_slice($names, 0, self::MAX_SUGGESTIONS);
			foreach ($names as &$name) {
				$name['userName'] = $this->displayNameOf($name['user']);
			}
			unset($name);
			$suggestions[$cluster] = $names;
		}

		return $suggestions;
	}

	/**
	 * Says who a face of another account is, for that account, or with no
	 * name that it is not who its group says.
	 *
	 * Only that face moves: it gets a cluster of its own for the person of
	 * that name in the account of the face, as it does when that account
	 * says so itself. The rest of its group stays as it is.
	 *
	 * @param string $editor Who asks
	 * @param int $faceId A face of another account
	 * @param string|null $name The name, or null or '' to take the name away
	 *
	 * @return array{status: int, error?: string, faceId?: int, user?: string, cluster?: int, personName?: string|null}
	 *  status is the HTTP status the request deserves
	 */
	public function nameFaceOfOther(string $editor, int $faceId, ?string $name): array {
		$name = trim($name ?? '');

		$face = $this->faceMapper->find($faceId);
		if (is_null($face)) {
			return ['status' => 404];
		}
		$image = $this->imageMapper->findById((int) $face->getImage());
		if (is_null($image)) {
			return ['status' => 404];
		}
		$owner = (string) $image->getUser();

		// The photo has to be one the editor reaches. A face of a photo they
		// cannot see is answered like one that is not there.
		$node = $this->nodeOf($editor, (int) $image->getFile());
		if (is_null($node)) {
			return ['status' => 404];
		}

		$why = $this->whyNotEditable($editor, $owner, $node);
		if ($why === 'own') {
			return ['status' => 400, 'error' => 'the face is your own'];
		}
		if (!is_null($why)) {
			return ['status' => 403, 'error' => $why];
		}
		if ((int) $image->getModel() !== $this->settingsService->getCurrentFaceModel()) {
			return ['status' => 409, 'error' => 'the face is of another model'];
		}

		$clusterId = $face->getCluster();
		if (!is_null($clusterId)) {
			try {
				$cluster = $this->clusterMapper->find($owner, (int) $clusterId);
			} catch (\Exception $e) {
				return ['status' => 409, 'error' => 'the face has changed in the meantime'];
			}
			if (!$cluster->getIsVisible()) {
				// Ignored by its account: that is its decision, and stays.
				return ['status' => 409, 'error' => 'the face is ignored by its account'];
			}
		}

		$personId = null;
		if ($name !== '') {
			$personId = (int) $this->personMapper->findOrCreateByName($owner, $name)->getId();
		}

		if (is_null($clusterId)) {
			if (is_null($personId)) {
				// Nobody yet, and nobody afterwards.
				return ['status' => 200, 'faceId' => $faceId, 'user' => $owner, 'personName' => null];
			}
			$newClusterId = $this->clusterMapper->create($owner, (int) $image->getModel());
			$this->clusterMapper->setPerson($newClusterId, $personId);
			if (!$this->faceMapper->assignClusterIfNone($faceId, $newClusterId)) {
				$this->clusterMapper->removeIfEmpty($newClusterId);
				$this->personMapper->deleteOrphaned($owner);
				return ['status' => 409, 'error' => 'the face has changed in the meantime'];
			}
			$this->faceMapper->markFaceManual($faceId);
			$resultCluster = $newClusterId;
		} else {
			$resultCluster = (int) $this->clusterMapper->detachFace((int) $clusterId, $faceId, $personId)->getId();
			// Kept when the photo is analyzed again, as a decision is.
			$this->faceMapper->markFaceManual($faceId);
		}

		// A person nobody points at any more is not a person.
		$this->personMapper->deleteOrphaned($owner);

		$this->logger->info('Face Recognition: ' . $editor . ' said that the face ' . $faceId . ' of ' . $owner
			. ($name === '' ? ' is not who its group says' : ' is somebody else') . ', as ' . $owner . ' allows');

		return [
			'status'     => 200,
			'faceId'     => $faceId,
			'user'       => $owner,
			'cluster'    => $resultCluster,
			'personName' => $name === '' ? null : $name,
		];
	}

}
