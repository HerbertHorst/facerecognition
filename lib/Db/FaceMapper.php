<?php
/**
 * @copyright Copyright (c) 2017-2020, Matias De lellis <mati86dl@gmail.com>
 * @copyright Copyright (c) 2018-2019, Branko Kokanovic <branko@kokanovic.org>
 *
 * @author Matias De lellis <mati86dl@gmail.com>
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

namespace OCA\FaceRecognition\Db;

use OC\DB\QueryBuilder\Literal;

use OCP\IDBConnection;
use OCP\AppFramework\Db\QBMapper;
use OCP\AppFramework\Db\DoesNotExistException;
use OCP\DB\QueryBuilder\IQueryBuilder;

class FaceMapper extends QBMapper {

	public function __construct(IDBConnection $db) {
		parent::__construct($db, 'facerecog_faces', '\OCA\FaceRecognition\Db\Face');
	}

	public function find (int $faceId): ?Face {
		$qb = $this->db->getQueryBuilder();
		$qb->select('id', 'image', 'cluster', 'x', 'y', 'width', 'height', 'landmarks', 'descriptor', 'confidence', 'is_groupable', 'is_manual', 'manual_state')
			->from($this->getTableName(), 'f')
			->where($qb->expr()->eq('id', $qb->createNamedParameter($faceId)));
		try {
			return $this->findEntity($qb);
		} catch (DoesNotExistException $e) {
			return null;
		}
	}

	public function findDescriptorsBathed (array $faceIds): array {
		$qb = $this->db->getQueryBuilder();
		$qb->select('id', 'descriptor')
			->from($this->getTableName(), 'f')
			->where($qb->expr()->in('id', $qb->createParameter('face_ids')));

		$descriptors = array_fill(0, sizeof($faceIds), 0);
		$arrayindex = 0;
		foreach (array_chunk($faceIds, 1000) as $chunk) {
			$qb->setParameter('face_ids', $chunk, IQueryBuilder::PARAM_INT_ARRAY);

			$result = $qb->executeQuery();
			while ($row = $result->fetch()) {
				$descriptors[$arrayindex] = [
					'id' => $row['id'],
					'descriptor' => json_decode($row['descriptor'])
				];
				$arrayindex++;
			}
			$result->closeCursor();
		}

		return $descriptors;
	}

	/**
	 * Based on a given fileId, takes all faces that belong to that file
	 * and return an array with that.
	 *
	 * @param string $userId ID of the user that faces belong to
	 * @param int $modelId ID of the model that faces belgon to
	 * @param int $fileId ID of file for which to search faces.
	 *
	 * @return Face[]
	 */
	public function findFromFile(string $userId, int $modelId, int $fileId): array {
		// Whether a face takes part in the clustering is derived from is_groupable
		// and the state of a marking, so that it cannot disagree with what the
		// clustering really does.
		$qb = $this->db->getQueryBuilder();
		$qb->select('f.id', 'x', 'y', 'width', 'height', 'cluster', 'confidence', 'is_groupable', 'is_manual', 'is_detached', 'manual_state', 'box_adjusted', 'creation_time')
			->from($this->getTableName(), 'f')
			->innerJoin('f', 'facerecog_images' ,'i', $qb->expr()->eq('f.image', 'i.id'))
			->where($qb->expr()->eq('i.user', $qb->createParameter('user_id')))
			->andWhere($qb->expr()->eq('model', $qb->createParameter('model_id')))
			->andWhere($qb->expr()->eq('file', $qb->createParameter('file_id')))
			->setParameter('user_id', $userId)
			->setParameter('model_id', $modelId)
			->setParameter('file_id', $fileId)
			->orderBy('confidence', 'DESC');
		return $this->findEntities($qb);
	}

	/**
	 * Counts all the faces that belong to images of a given user, created using given model
	 *
	 * @param string $userId User to which faces and associated images belongs to
	 * @param int $model Model ID
	 * @param bool $onlyWithoutClusters True if we need to count only faces which are not in a cluster yet.
	 * If false, all faces are counted.
	 */
	public function countFaces(string $userId, int $model, bool $onlyWithoutClusters=false): int {
		$qb = $this->db->getQueryBuilder();
		$qb = $qb
			->select($qb->createFunction('COUNT(' . $qb->getColumnName('f.id') . ')'))
			->from($this->getTableName(), 'f')
			->innerJoin('f', 'facerecog_images' ,'i', $qb->expr()->eq('f.image', 'i.id'))
			->where($qb->expr()->eq('user', $qb->createParameter('user')))
			->andWhere($qb->expr()->eq('model', $qb->createParameter('model')));
		if ($onlyWithoutClusters) {
			$qb = $qb->andWhere($qb->expr()->isNull('cluster'));
		}
		$query = $qb
			->setParameter('user', $userId)
			->setParameter('model', $model);
		$resultStatement = $query->executeQuery();
		$data = $resultStatement->fetch(\PDO::FETCH_NUM);
		$resultStatement->closeCursor();

		return (int)$data[0];
	}

	/**
	 * Gets oldest created face from database, for a given user and model, that is not in any cluster yet.
	 *
	 * @param string $userId User to which faces and associated images belongs to
	 * @param int $model Model ID
	 *
	 * @return Face Oldest face, if any is found
	 * @throws DoesNotExistException If there is no faces in database without cluster for a given user and model.
	 */
	public function getOldestCreatedFaceWithoutCluster(string $userId, int $model) {
		$qb = $this->db->getQueryBuilder();
		$qb
			->select('f.id', 'f.creation_time')
			->from($this->getTableName(), 'f')
			->innerJoin('f', 'facerecog_images' ,'i', $qb->expr()->eq('f.image', 'i.id'))
			->where($qb->expr()->eq('user', $qb->createNamedParameter($userId)))
			->andWhere($qb->expr()->eq('model', $qb->createNamedParameter($model)))
			->andWhere($qb->expr()->isNull('cluster'))
			->orderBy('f.creation_time', 'ASC');
		$cursor = $qb->executeQuery();
		$row = $cursor->fetch();
		if($row === false) {
			$cursor->closeCursor();
			throw new DoesNotExistException("No faces found and we should have at least one");
		}
		$face = $this->mapRowToEntity($row);
		$cursor->closeCursor();
		return $face;
	}

	public function getFaces(string $userId, int $model): array {
		$qb = $this->db->getQueryBuilder();
		$qb->select('f.id', 'f.cluster', 'f.x', 'f.y', 'f.width', 'f.height', 'f.confidence', 'f.descriptor', 'f.is_groupable')
			->from($this->getTableName(), 'f')
			->innerJoin('f', 'facerecog_images' ,'i', $qb->expr()->eq('f.image', 'i.id'))
			->where($qb->expr()->eq('user', $qb->createParameter('user')))
			->andWhere($qb->expr()->eq('model', $qb->createParameter('model')))
			->setParameter('user', $userId)
			->setParameter('model', $model);
		return $this->findEntities($qb);
	}

	public function getGroupableFaces(string $userId, int $model, int $minSize, float $minConfidence): array {
		$qb = $this->db->getQueryBuilder();
		$qb->select('f.id', 'f.cluster')
			->from($this->getTableName(), 'f')
			->innerJoin('f', 'facerecog_images' ,'i', $qb->expr()->eq('f.image', 'i.id'))
			->where($qb->expr()->eq('user', $qb->createParameter('user')))
			->andWhere($qb->expr()->eq('model', $qb->createParameter('model')))
			->andWhere($qb->expr()->gte('width', $qb->createParameter('min_size')))
			->andWhere($qb->expr()->gte('height', $qb->createParameter('min_size')))
			->andWhere($qb->expr()->gte('confidence', $qb->createParameter('min_confidence')))
			->andWhere($qb->expr()->eq('is_groupable', $qb->createParameter('is_groupable')))
			->setParameter('user', $userId)
			->setParameter('model', $model)
			->setParameter('min_size', $minSize)
			->setParameter('min_confidence', $minConfidence)
			->setParameter('is_groupable', true, IQueryBuilder::PARAM_BOOL);

		$result = $qb->executeQuery();
		$rows = $result->fetchAll();
		$result->closeCursor();

		return $rows;
	}

	/**
	 * Faces that can be grouped and do not belong to any cluster yet, which are
	 * the ones the clustering has to place. They are returned oldest first, so
	 * that repeated runs walk the backlog in a defined order.
	 *
	 * @return int[] IDs of the faces
	 */
	public function findUnassignedGroupableFaces(string $userId, int $model, int $minSize, float $minConfidence, int $limit): array {
		$qb = $this->db->getQueryBuilder();
		$qb->select('f.id')
			->from($this->getTableName(), 'f')
			->innerJoin('f', 'facerecog_images' ,'i', $qb->expr()->eq('f.image', 'i.id'))
			->where($qb->expr()->eq('user', $qb->createParameter('user')))
			->andWhere($qb->expr()->eq('model', $qb->createParameter('model')))
			->andWhere($qb->expr()->isNull('f.cluster'))
			->andWhere($qb->expr()->gte('width', $qb->createParameter('min_size')))
			->andWhere($qb->expr()->gte('height', $qb->createParameter('min_size')))
			->andWhere($qb->expr()->gte('confidence', $qb->createParameter('min_confidence')))
			->andWhere($qb->expr()->eq('is_groupable', $qb->createParameter('is_groupable')))
			// A manually added face has no descriptor until the model finds one
			// in the marked region, and there is nothing to compare it with
			// until then.
			->andWhere($this->withDescriptor($qb, 'f'))
			->setParameter('user', $userId)
			->setParameter('model', $model)
			->setParameter('min_size', $minSize)
			->setParameter('min_confidence', $minConfidence)
			->setParameter('is_groupable', true, IQueryBuilder::PARAM_BOOL)
			->orderBy('f.id', 'ASC')
			->setMaxResults($limit);

		$result = $qb->executeQuery();
		$ids = [];
		while ($row = $result->fetch()) {
			$ids[] = (int) $row['id'];
		}
		$result->closeCursor();

		return $ids;
	}

	/**
	 * Faces that cannot be grouped and do not belong to any cluster yet. Each
	 * one of these ends up in a cluster of its own.
	 *
	 * A marking that still waits for its descriptor is not one of them, even
	 * though it has no descriptor and may be drawn smaller than the minimum
	 * size, and neither is one whose search failed and can be asked for again. Taking it here would put it in a cluster of its own before the
	 * search ran, and once in a cluster it is never unassigned again, so the
	 * descriptor found afterwards would never be compared with anything. It
	 * comes here once the search is done, if it still cannot be grouped then.
	 *
	 * @return int[] IDs of the faces
	 */
	public function findUnassignedNonGroupableFaces(string $userId, int $model, int $minSize, float $minConfidence, int $limit): array {
		$qb = $this->db->getQueryBuilder();
		$qb->select('f.id')
			->from($this->getTableName(), 'f')
			->innerJoin('f', 'facerecog_images' ,'i', $qb->expr()->eq('f.image', 'i.id'))
			->where($qb->expr()->eq('user', $qb->createParameter('user')))
			->andWhere($qb->expr()->eq('model', $qb->createParameter('model')))
			->andWhere($qb->expr()->isNull('f.cluster'))
			->andWhere($qb->expr()->orX(
				$qb->expr()->lt('width', $qb->createParameter('min_size')),
				$qb->expr()->lt('height', $qb->createParameter('min_size')),
				$qb->expr()->lt('confidence', $qb->createParameter('min_confidence')),
				$qb->expr()->eq('is_groupable', $qb->createParameter('is_groupable'))
			))
			->andWhere($this->notWaitingMarking($qb, 'f'))
			->setParameter('user', $userId)
			->setParameter('model', $model)
			->setParameter('min_size', $minSize)
			->setParameter('min_confidence', $minConfidence)
			->setParameter('is_groupable', false, IQueryBuilder::PARAM_BOOL)
			->orderBy('f.id', 'ASC')
			->setMaxResults($limit);

		$result = $qb->executeQuery();
		$ids = [];
		while ($row = $result->fetch()) {
			$ids[] = (int) $row['id'];
		}
		$result->closeCursor();

		return $ids;
	}

	/**
	 * A few faces of each existing cluster, and the size of every cluster.
	 *
	 * The samples are what lets an arriving face find the cluster it belongs
	 * to without putting the whole cluster in the clustering: chinese whispers
	 * only ever looks at the neighbours of a node, so one neighbour in the
	 * sample is enough to join. The oldest faces of the cluster are taken,
	 * which is deterministic and needs no extra state.
	 *
	 * Only the faces that could be grouped are sampled. A face that is too
	 * small, too uncertain, or that the user detached, was put in a cluster
	 * without ever being compared with anything, and it must not become the
	 * reason for another face to join that cluster.
	 *
	 * Only ids are read, and only the samples are kept in memory, so this
	 * costs one query and holds clusters * $samples entries.
	 *
	 * @return array [faceId => clusterId], [clusterId => size]
	 */
	public function findClusterSamples(string $userId, int $model, int $minSize, float $minConfidence, int $samples): array {
		$qb = $this->db->getQueryBuilder();
		$qb->select('f.id', 'f.cluster')
			->from($this->getTableName(), 'f')
			->innerJoin('f', 'facerecog_images' ,'i', $qb->expr()->eq('f.image', 'i.id'))
			->where($qb->expr()->eq('user', $qb->createParameter('user')))
			->andWhere($qb->expr()->eq('model', $qb->createParameter('model')))
			->andWhere($qb->expr()->isNotNull('f.cluster'))
			->andWhere($qb->expr()->gte('width', $qb->createParameter('min_size')))
			->andWhere($qb->expr()->gte('height', $qb->createParameter('min_size')))
			->andWhere($qb->expr()->gte('confidence', $qb->createParameter('min_confidence')))
			->andWhere($qb->expr()->eq('is_groupable', $qb->createParameter('is_groupable')))
			// A manually added face has no descriptor until the model finds one
			// in the marked region, and there is nothing to compare it with
			// until then.
			->andWhere($this->withDescriptor($qb, 'f'))
			->setParameter('user', $userId)
			->setParameter('model', $model)
			->setParameter('min_size', $minSize)
			->setParameter('min_confidence', $minConfidence)
			->setParameter('is_groupable', true, IQueryBuilder::PARAM_BOOL)
			->orderBy('f.cluster', 'ASC')
			->addOrderBy('f.id', 'ASC');

		$result = $qb->executeQuery();
		$sampleOf = [];
		$sizes = [];
		while ($row = $result->fetch()) {
			$cluster = (int) $row['cluster'];
			$sizes[$cluster] = ($sizes[$cluster] ?? 0) + 1;
			if ($sizes[$cluster] <= $samples) {
				$sampleOf[(int) $row['id']] = $cluster;
			}
		}
		$result->closeCursor();

		return [$sampleOf, $sizes];
	}

	/**
	 * Images each of the given clusters has faces in.
	 *
	 * Two faces of one image are two people, so two clusters that share an image
	 * cannot be the same person. That is the one thing that can be said for sure
	 * without looking at a descriptor.
	 *
	 * @param int[] $clusterIds
	 *
	 * @return array [clusterId => [imageId => true]]
	 */
	public function findClustersImages(array $clusterIds): array {
		if (empty($clusterIds)) {
			return [];
		}

		$qb = $this->db->getQueryBuilder();
		$qb->selectDistinct('cluster')
			->addSelect('image')
			->from($this->getTableName())
			->where($qb->expr()->in('cluster', $qb->createParameter('cluster_ids')));

		$images = [];
		foreach (array_chunk($clusterIds, 1000) as $chunk) {
			$qb->setParameter('cluster_ids', $chunk, IQueryBuilder::PARAM_INT_ARRAY);
			$result = $qb->executeQuery();
			while ($row = $result->fetch()) {
				$images[(int) $row['cluster']][(int) $row['image']] = true;
			}
			$result->closeCursor();
		}

		return $images;
	}

	public function getNonGroupableFaces(string $userId, int $model, int $minSize, float $minConfidence): array {
		$qb = $this->db->getQueryBuilder();
		$qb->select('f.id', 'f.cluster')
			->from($this->getTableName(), 'f')
			->innerJoin('f', 'facerecog_images' ,'i', $qb->expr()->eq('f.image', 'i.id'))
			->where($qb->expr()->eq('user', $qb->createParameter('user')))
			->andWhere($qb->expr()->eq('model', $qb->createParameter('model')))
			->andWhere($qb->expr()->orX(
				$qb->expr()->lt('width', $qb->createParameter('min_size')),
				$qb->expr()->lt('height', $qb->createParameter('min_size')),
				$qb->expr()->lt('confidence', $qb->createParameter('min_confidence')),
				$qb->expr()->eq('is_groupable', $qb->createParameter('is_groupable'))
			))
			->setParameter('user', $userId)
			->setParameter('model', $model)
			->setParameter('min_size', $minSize)
			->setParameter('min_confidence', $minConfidence)
			->setParameter('is_groupable', false, IQueryBuilder::PARAM_BOOL);

		$result = $qb->executeQuery();
		$rows = $result->fetchAll();
		$result->closeCursor();

		return $rows;
	}

	/**
	 * @param int|null $limit
	 */
	public function findFromCluster(string $userId, int $clusterId, int $model, ?int $limit = null, $offset = null): array {
		$qb = $this->db->getQueryBuilder();
		$qb->select('f.id', 'f.image', 'f.cluster')
			->from($this->getTableName(), 'f')
			->innerJoin('f', 'facerecog_images' ,'i', $qb->expr()->eq('f.image', 'i.id'))
			->where($qb->expr()->eq('user', $qb->createNamedParameter($userId)))
			->andWhere($qb->expr()->eq('cluster', $qb->createNamedParameter($clusterId)))
			->andWhere($qb->expr()->eq('model', $qb->createNamedParameter($model)));

		$qb->setMaxResults($limit);
		$qb->setFirstResult($offset);

		$faces = $this->findEntities($qb);
		return $faces;
	}

	/**
	 * @param int|null $limit
	 */
	public function findFromPerson(string $userId, string $personId, int $model, ?int $limit = null, $offset = null): array {
		$qb = $this->db->getQueryBuilder();
		$qb->select('f.id')
			->from($this->getTableName(), 'f')
			->innerJoin('f', 'facerecog_images' ,'i', $qb->expr()->eq('f.image', 'i.id'))
			->innerJoin('f', 'facerecog_clusters' ,'c', $qb->expr()->eq('f.cluster', 'c.id'))
			->innerJoin('c', 'facerecog_persons' ,'p', $qb->expr()->eq('c.person', 'p.id'))
			->where($qb->expr()->eq('p.user', $qb->createNamedParameter($userId)))
			->andWhere($qb->expr()->eq('c.is_visible', $qb->createNamedParameter(true, IQueryBuilder::PARAM_BOOL)))
			->andWhere($qb->expr()->eq('p.name', $qb->createNamedParameter($personId)))
			->andWhere($qb->expr()->eq('i.model', $qb->createNamedParameter($model)))
			->orderBy('i.file', 'DESC');

		$qb->setMaxResults($limit);
		$qb->setFirstResult($offset);

		$faces = $this->findEntities($qb);

		return $faces;
	}

	/**
	 * Finds all faces contained in one image
	 * Note that this is independent of any Model
	 *
	 * @param int $imageId Image for which to find all faces for
	 *
	 */
	public function findByImage(int $imageId): array {
		$qb = $this->db->getQueryBuilder();
		$qb->select('id', 'image', 'cluster', 'x', 'y', 'width', 'height', 'is_groupable')
			->from($this->getTableName())
			->where($qb->expr()->eq('image', $qb->createNamedParameter($imageId)));
		$faces = $this->findEntities($qb);
		return $faces;
	}

	/**
	 * Copies the faces of one image to another, so that the analysis of a file
	 * can be reused for the same file of another user (a shared photo keeps its
	 * file id in every account).
	 *
	 * The faces are not inserted: the caller passes them to imageProcessed(),
	 * which replaces the faces of the image and can carry the clusters of the
	 * old ones over the new ones, as it does with the faces the model finds.
	 *
	 * Only the geometry and the descriptor are copied. The cluster is left
	 * unassigned and the face is made groupable again: the clusters, persons
	 * and detached faces are decisions of the user that made them, and must not
	 * leak to the user that reuses the analysis.
	 *
	 * @param int $fromImageId Image to copy the faces of
	 * @param int $toImageId Image to copy the faces to
	 *
	 * @return Face[] The copied faces
	 */
	public function copyFaces(int $fromImageId, int $toImageId): array {
		$qb = $this->db->getQueryBuilder();
		$qb->select('x', 'y', 'width', 'height', 'confidence', 'landmarks', 'descriptor')
			->from($this->getTableName())
			->where($qb->expr()->eq('image', $qb->createNamedParameter($fromImageId)))
			// Only what the analysis found there. What the other user marked
			// by hand is theirs: it is no result of the analysis, a marking
			// that waits has no descriptor at all, and none of it is anything
			// this user asked for.
			->andWhere($qb->expr()->orX(
				$qb->expr()->isNull('manual_state'),
				$qb->expr()->eq('manual_state', $qb->createNamedParameter(Face::MANUAL_STATE_CONFIRMED))
			));

		$result = $qb->executeQuery();
		$rows = $result->fetchAll();
		$result->closeCursor();

		$faces = [];
		foreach ($rows as $row) {
			$face = new Face();
			$face->image       = $toImageId;
			$face->cluster     = null;
			$face->isGroupable = true;
			$face->x           = (int)$row['x'];
			$face->y           = (int)$row['y'];
			$face->width       = (int)$row['width'];
			$face->height      = (int)$row['height'];
			$face->confidence  = (float)$row['confidence'];
			$face->landmarks   = json_decode($row['landmarks'], true);
			$face->descriptor  = json_decode($row['descriptor'], true);
			$face->setCreationTime(new \DateTime());
			$faces[] = $face;
		}

		return $faces;
	}

	/**
	 * Removes all faces contained in one image.
	 * Note that this is independent of any Model
	 *
	 * @param int $imageId Image for which to delete faces for
	 *
	 * @return void
	 */
	public function removeFromImage(int $imageId): void {
		$qb = $this->db->getQueryBuilder();
		$qb->delete($this->getTableName())
			->where($qb->expr()->eq('image', $qb->createNamedParameter($imageId)))
			->executeStatement();
	}

	/**
	 * Removes the faces of an image that the analysis found, and keeps the
	 * ones the user put there: the markings, the faces found in a region the
	 * user had searched, and the faces the user moved to another person. The
	 * analysis finds its own faces again, and nothing brings those back.
	 *
	 * @return Face[] the faces that were removed
	 */
	public function removeAnalysisFacesFromImage(int $imageId): array {
		$kept = [];
		foreach ($this->findManualFacesOfImage($imageId) as $face) {
			$kept[(int) $face->getId()] = true;
		}

		$removed = [];
		foreach ($this->findByImage($imageId) as $face) {
			if (!isset($kept[(int) $face->getId()])) {
				$removed[] = $face;
			}
		}
		$this->deleteFaces(array_map(function (Face $face): int {
			return (int) $face->getId();
		}, $removed));

		return $removed;
	}

	/**
	 * Deletes all faces from that user.
	 *
	 * @param string $userId User to drop faces from table.
	 *
	 * @return void
	 */
	public function deleteUserFaces(string $userId): void {
		$sub = $this->db->getQueryBuilder();
		$sub->select(new Literal('1'));
		$sub->from('facerecog_images', 'i')
			->where($sub->expr()->eq('i.id', '*PREFIX*' . $this->getTableName() .'.image'))
			->andWhere($sub->expr()->eq('i.user', $sub->createParameter('user')));

		$qb = $this->db->getQueryBuilder();
		$qb->delete($this->getTableName())
			->where('EXISTS (' . $sub->getSQL() . ')')
			->setParameter('user', $userId)
			->executeStatement();
	}

	/**
	 * Deletes all faces from that user and model
	 *
	 * @param string $userId User to drop faces from table.
	 * @param int $modelId model to drop faces from table.
	 *
	 * @return void
	 */
	public function deleteUserModel(string $userId, $modelId): void {
		$sub = $this->db->getQueryBuilder();
		$sub->select(new Literal('1'));
		$sub->from('facerecog_images', 'i')
			->where($sub->expr()->eq('i.id', '*PREFIX*' . $this->getTableName() .'.image'))
			->andWhere($sub->expr()->eq('i.user', $sub->createParameter('user')))
			->andWhere($sub->expr()->eq('i.model', $sub->createParameter('model')));

		$qb = $this->db->getQueryBuilder();
		$qb->delete($this->getTableName())
			->where('EXISTS (' . $sub->getSQL() . ')')
			->setParameter('user', $userId)
			->setParameter('model', $modelId)
			->executeStatement();
	}

	/**
	 * Unset the relation between the faces and their clusters, to cluster again
	 *
	 * @param string $userId User to unset the relation for.
	 *
	 * @return void
	 */
	public function unsetClustersRelationForUser(string $userId, int $model): void {
		$sub = $this->db->getQueryBuilder();
		$sub->select(new Literal('1'));
		$sub->from('facerecog_images', 'i')
			->where($sub->expr()->eq('i.id', '*PREFIX*' . $this->getTableName() .'.image'))
			->andWhere($sub->expr()->eq('i.model', $sub->createParameter('model')))
			->andWhere($sub->expr()->eq('i.user', $sub->createParameter('user')));

		$qb = $this->db->getQueryBuilder();
		$qb->update($this->getTableName())
			->set("cluster", $qb->createNamedParameter(null))
			->where('EXISTS (' . $sub->getSQL() . ')')
			->setParameter('model', $model)
			->setParameter('user', $userId)
			->executeStatement();
	}

	/**
	 * The faces of the image the analysis found that are in a cluster the user
	 * named or hid, which are the faces a new analysis must not lose just
	 * because it does not find them again. The faces the user set by hand are
	 * not among them: those are kept by being manual.
	 *
	 * @return int[]
	 */
	public function findDecidedFaceIdsOfImage(int $imageId): array {
		$qb = $this->db->getQueryBuilder();
		$qb->select('f.id')
			->from($this->getTableName(), 'f')
			->innerJoin('f', 'facerecog_clusters', 'c', $qb->expr()->eq('f.cluster', 'c.id'))
			->where($qb->expr()->eq('f.image', $qb->createNamedParameter($imageId, IQueryBuilder::PARAM_INT)))
			->andWhere($qb->expr()->orX(
				$qb->expr()->isNull('f.is_manual'),
				$qb->expr()->eq('f.is_manual', $qb->createNamedParameter(false, IQueryBuilder::PARAM_BOOL))
			))
			->andWhere($qb->expr()->orX(
				$qb->expr()->isNotNull('c.person'),
				$qb->expr()->eq('c.is_visible', $qb->createNamedParameter(false, IQueryBuilder::PARAM_BOOL))
			));

		$result = $qb->executeQuery();
		$ids = [];
		while ($row = $result->fetch()) {
			$ids[] = (int) $row['id'];
		}
		$result->closeCursor();

		return $ids;
	}

	/**
	 * Takes out of their clusters the faces of the clusters of the model that
	 * nobody named or hid, so that they are grouped again. A face the user
	 * took out of a person stays where it is: it is alone by decision.
	 */
	public function unsetClustersOfUndecided(string $userId, int $model): void {
		$sub = $this->db->getQueryBuilder();
		$sub->select('c.id')
			->from('facerecog_clusters', 'c')
			->where($sub->expr()->eq('c.user', $sub->createParameter('user')))
			->andWhere($sub->expr()->eq('c.model', $sub->createParameter('model')))
			->andWhere($sub->expr()->isNull('c.person'))
			->andWhere($sub->expr()->eq('c.is_visible', $sub->createParameter('visible')));

		$qb = $this->db->getQueryBuilder();
		$qb->update($this->getTableName())
			->set('cluster', $qb->createNamedParameter(null))
			->where('cluster IN (' . $sub->getSQL() . ')')
			->andWhere($this->notDetached($qb))
			->setParameter('user', $userId)
			->setParameter('model', $model)
			->setParameter('visible', true, IQueryBuilder::PARAM_BOOL)
			->executeStatement();
	}

	/**
	 * Takes out of their clusters every face of the model that the user did
	 * not set by hand, named and hidden clusters included. The faces the user
	 * set one by one keep their cluster, and with it the person.
	 */
	public function unsetClustersKeepingManual(string $userId, int $model): void {
		$sub = $this->db->getQueryBuilder();
		$sub->select(new Literal('1'));
		$sub->from('facerecog_images', 'i')
			->where($sub->expr()->eq('i.id', '*PREFIX*' . $this->getTableName() .'.image'))
			->andWhere($sub->expr()->eq('i.model', $sub->createParameter('model')))
			->andWhere($sub->expr()->eq('i.user', $sub->createParameter('user')));

		$qb = $this->db->getQueryBuilder();
		$qb->update($this->getTableName())
			->set('cluster', $qb->createNamedParameter(null))
			->where('EXISTS (' . $sub->getSQL() . ')')
			->andWhere($qb->expr()->isNotNull('cluster'))
			->andWhere($qb->expr()->orX(
				$qb->expr()->isNull('is_manual'),
				$qb->expr()->eq('is_manual', $qb->createParameter('no'))
			))
			->andWhere($this->notDetached($qb))
			->setParameter('model', $model)
			->setParameter('user', $userId)
			->setParameter('no', false, IQueryBuilder::PARAM_BOOL)
			->executeStatement();
	}

	/**
	 * Deletes the faces that are only there because the user put them there,
	 * in every model: the markings, whatever their search found, and the faces
	 * the search of a marked region found. A marking the analysis found by
	 * itself as well is a face of the analysis, and stays.
	 */
	public function deleteMarkingsOfUser(string $userId): void {
		$qb = $this->db->getQueryBuilder();
		$qb->delete($this->getTableName())
			->where('EXISTS (' . $this->imageOfUser($qb) . ')')
			->andWhere($qb->expr()->in('manual_state', $qb->createParameter('states')))
			->setParameter('user', $userId)
			->setParameter('states', [
				Face::MANUAL_STATE_PENDING,
				Face::MANUAL_STATE_FOUND,
				Face::MANUAL_STATE_NO_FACE,
				Face::MANUAL_STATE_FAILED,
			], IQueryBuilder::PARAM_STR_ARRAY)
			->executeStatement();
	}

	/**
	 * Clears every decision of the user from their faces, in every model: no
	 * face is manual, taken out, or kept out of the clustering any more, and
	 * none is in a cluster. Meant to run after deleteMarkingsOfUser().
	 */
	public function forgetDecisionsOfUser(string $userId): void {
		$qb = $this->db->getQueryBuilder();
		$qb->update($this->getTableName())
			->set('cluster', $qb->createNamedParameter(null))
			->set('is_manual', $qb->createNamedParameter(false, IQueryBuilder::PARAM_BOOL))
			->set('is_detached', $qb->createNamedParameter(false, IQueryBuilder::PARAM_BOOL))
			->set('is_groupable', $qb->createNamedParameter(true, IQueryBuilder::PARAM_BOOL))
			->set('manual_state', $qb->createNamedParameter(null))
			->where('EXISTS (' . $this->imageOfUser($qb) . ')')
			->setParameter('user', $userId)
			->executeStatement();
	}

	/**
	 * The faces of the user that show a named person who is not hidden, with
	 * what their photo was like when they were found: what is written into
	 * the photos as XMP. By file.
	 *
	 * @return array<int, array<string, mixed>>
	 */
	public function findNamedFaceRows(string $userId, int $modelId): array {
		$qb = $this->db->getQueryBuilder();
		$qb->select('f.x', 'f.y', 'f.width', 'f.height')
			->selectAlias('p.name', 'person')
			->selectAlias('i.file', 'file')
			->selectAlias('i.meta_state', 'meta_state')
			->selectAlias('i.meta_width', 'image_width')
			->selectAlias('i.meta_height', 'image_height')
			->selectAlias('i.meta_file_size', 'file_size')
			->selectAlias('i.meta_orientation', 'orientation')
			->selectAlias('i.meta_rotated', 'rotated')
			->from($this->getTableName(), 'f')
			->innerJoin('f', 'facerecog_images', 'i', $qb->expr()->eq('f.image', 'i.id'))
			->innerJoin('f', 'facerecog_clusters', 'c', $qb->expr()->eq('f.cluster', 'c.id'))
			->innerJoin('c', 'facerecog_persons', 'p', $qb->expr()->eq('c.person', 'p.id'))
			->where($qb->expr()->eq('i.user', $qb->createNamedParameter($userId)))
			->andWhere($qb->expr()->eq('i.model', $qb->createNamedParameter($modelId, IQueryBuilder::PARAM_INT)))
			->andWhere($qb->expr()->eq('c.is_visible', $qb->createNamedParameter(true, IQueryBuilder::PARAM_BOOL)))
			->orderBy('i.file', 'ASC')
			->addOrderBy('f.x', 'ASC')
			->addOrderBy('f.id', 'ASC');
		$result = $qb->executeQuery();
		$rows = $result->fetchAll();
		$result->closeCursor();
		return $rows;
	}

	/**
	 * The faces of the user, in one model, that carry a decision of the user:
	 * taken out of a person, set by hand, in a hidden cluster, or in a cluster
	 * with a person. With what is needed to find them again: the box, the
	 * file, and what the picture was like when they were found.
	 *
	 * @param int[]|null $imageIds only the faces of these images
	 *
	 * @return array<int, array<string, mixed>> one row per face, ordered by file
	 */
	public function findDecisionRows(string $userId, int $modelId, ?array $imageIds = null): array {
		$qb = $this->db->getQueryBuilder();
		$qb->select('f.id', 'f.image', 'f.x', 'f.y', 'f.width', 'f.height', 'f.cluster',
				'f.is_manual', 'f.is_detached', 'f.is_groupable', 'f.manual_state')
			->selectAlias('c.is_visible', 'cluster_visible')
			->selectAlias('p.name', 'person')
			->selectAlias('i.file', 'file')
			->selectAlias('i.meta_state', 'meta_state')
			->selectAlias('i.meta_width', 'image_width')
			->selectAlias('i.meta_height', 'image_height')
			->selectAlias('i.meta_file_size', 'file_size')
			->selectAlias('i.meta_orientation', 'orientation')
			->selectAlias('i.meta_rotated', 'rotated')
			->from($this->getTableName(), 'f')
			->innerJoin('f', 'facerecog_images', 'i', $qb->expr()->eq('f.image', 'i.id'))
			->leftJoin('f', 'facerecog_clusters', 'c', $qb->expr()->eq('f.cluster', 'c.id'))
			->leftJoin('c', 'facerecog_persons', 'p', $qb->expr()->eq('c.person', 'p.id'))
			->where($qb->expr()->eq('i.user', $qb->createNamedParameter($userId)))
			->andWhere($qb->expr()->eq('i.model', $qb->createNamedParameter($modelId, IQueryBuilder::PARAM_INT)))
			->andWhere($qb->expr()->orX(
				$qb->expr()->eq('f.is_manual', $qb->createNamedParameter(true, IQueryBuilder::PARAM_BOOL)),
				$qb->expr()->eq('f.is_detached', $qb->createNamedParameter(true, IQueryBuilder::PARAM_BOOL)),
				$qb->expr()->eq('c.is_visible', $qb->createNamedParameter(false, IQueryBuilder::PARAM_BOOL)),
				$qb->expr()->isNotNull('c.person')
			))
			->orderBy('i.file', 'ASC')
			->addOrderBy('f.id', 'ASC');

		if (is_null($imageIds)) {
			$result = $qb->executeQuery();
			$rows = $result->fetchAll();
			$result->closeCursor();
			return $rows;
		}

		$rows = [];
		$qb->andWhere($qb->expr()->in('f.image', $qb->createParameter('images')));
		foreach (array_chunk(array_values(array_unique(array_map('intval', $imageIds))), 1000) as $chunk) {
			$qb->setParameter('images', $chunk, IQueryBuilder::PARAM_INT_ARRAY);
			$result = $qb->executeQuery();
			foreach ($result->fetchAll() as $row) {
				$rows[] = $row;
			}
			$result->closeCursor();
		}
		return $rows;
	}

	/**
	 * The faces of an image with what tells their decision: the cluster, its
	 * person and visibility, and the marks of the face.
	 *
	 * @return array<int, array<string, mixed>> one row per face
	 */
	public function findFacesWithDecisionOfImage(int $imageId): array {
		$qb = $this->db->getQueryBuilder();
		$qb->select('f.id', 'f.x', 'f.y', 'f.width', 'f.height', 'f.cluster',
				'f.is_manual', 'f.is_detached', 'f.is_groupable', 'f.manual_state')
			->selectAlias('c.is_visible', 'cluster_visible')
			->selectAlias('c.person', 'person_id')
			->selectAlias('p.name', 'person')
			->from($this->getTableName(), 'f')
			->leftJoin('f', 'facerecog_clusters', 'c', $qb->expr()->eq('f.cluster', 'c.id'))
			->leftJoin('c', 'facerecog_persons', 'p', $qb->expr()->eq('c.person', 'p.id'))
			->where($qb->expr()->eq('f.image', $qb->createNamedParameter($imageId, IQueryBuilder::PARAM_INT)))
			->orderBy('f.id', 'ASC');
		$result = $qb->executeQuery();
		$rows = $result->fetchAll();
		$result->closeCursor();
		return $rows;
	}

	/**
	 * Marks a face as taken out of every person: set by hand, out of the
	 * clustering, and detached, as ClusterMapper::detachFace() leaves it.
	 */
	public function markDetached(int $faceId): void {
		$qb = $this->db->getQueryBuilder();
		$qb->update($this->getTableName())
			->set('is_manual', $qb->createNamedParameter(true, IQueryBuilder::PARAM_BOOL))
			->set('is_detached', $qb->createNamedParameter(true, IQueryBuilder::PARAM_BOOL))
			->set('is_groupable', $qb->createNamedParameter(false, IQueryBuilder::PARAM_BOOL))
			->where($qb->expr()->eq('id', $qb->createNamedParameter($faceId, IQueryBuilder::PARAM_INT)))
			->executeStatement();
	}

	/**
	 * Puts a face in a cluster without marking it manual: the decision it
	 * carries is the one of the cluster.
	 */
	public function moveToCluster(int $faceId, ?int $clusterId): void {
		$qb = $this->db->getQueryBuilder();
		$qb->update($this->getTableName())
			->set('cluster', is_null($clusterId)
				? $qb->createNamedParameter(null, IQueryBuilder::PARAM_NULL)
				: $qb->createNamedParameter($clusterId, IQueryBuilder::PARAM_INT))
			->where($qb->expr()->eq('id', $qb->createNamedParameter($faceId, IQueryBuilder::PARAM_INT)))
			->executeStatement();
	}

	/**
	 * How many faces of the user, in every model, were set by hand.
	 */
	public function countManualFacesOfUser(string $userId): int {
		$qb = $this->db->getQueryBuilder();
		$qb->select($qb->func()->count('f.id', 'n'))
			->from($this->getTableName(), 'f')
			->innerJoin('f', 'facerecog_images', 'i', $qb->expr()->eq('f.image', 'i.id'))
			->where($qb->expr()->eq('i.user', $qb->createNamedParameter($userId)))
			->andWhere($qb->expr()->eq('f.is_manual', $qb->createNamedParameter(true, IQueryBuilder::PARAM_BOOL)));

		$result = $qb->executeQuery();
		$count = (int) $result->fetchOne();
		$result->closeCursor();

		return $count;
	}

	/**
	 * A subquery that is true for a face of an image of the user given as
	 * the parameter "user", for a statement on the faces table itself.
	 */
	private function imageOfUser(IQueryBuilder $qb): string {
		$sub = $this->db->getQueryBuilder();
		$sub->select(new Literal('1'))
			->from('facerecog_images', 'i')
			->where($sub->expr()->eq('i.id', '*PREFIX*' . $this->getTableName() .'.image'))
			->andWhere($sub->expr()->eq('i.user', $qb->createParameter('user')));

		return $sub->getSQL();
	}

	/**
	 * A condition that is true for a face the user did not take out of a
	 * person. The column is null on the rows from before it existed.
	 */
	private function notDetached(IQueryBuilder $qb, ?string $alias = null) {
		$column = is_null($alias) ? 'is_detached' : $alias . '.is_detached';
		return $qb->expr()->orX(
			$qb->expr()->isNull($column),
			$qb->expr()->eq($column, $qb->createNamedParameter(false, IQueryBuilder::PARAM_BOOL))
		);
	}

	/**
	 * Insert one face to database.
	 * Note: only reason we are not using (idiomatic) QBMapper method is
	 * because "QueryBuilder::PARAM_DATE" cannot be set there
	 *
	 * @param Face $face Face to insert
	 * @param IDBConnection $db Existing connection, if we need to reuse it. Null if we commit immediatelly.
	 *
	 * @return Face
	 */
	public function insertFace(Face $face, ?IDBConnection $db = null): Face {
		if ($db !== null) {
			$qb = $db->getQueryBuilder();
		} else {
			$qb = $this->db->getQueryBuilder();
		}

		$qb->insert($this->getTableName())
			->values([
				'image' => $qb->createNamedParameter($face->image),
				'cluster' => $qb->createNamedParameter($face->cluster),
				'is_groupable' => $qb->createNamedParameter($face->isGroupable, IQueryBuilder::PARAM_BOOL),
				'x' => $qb->createNamedParameter($face->x),
				'y' => $qb->createNamedParameter($face->y),
				'width' => $qb->createNamedParameter($face->width),
				'height' => $qb->createNamedParameter($face->height),
				'confidence' => $qb->createNamedParameter($face->confidence),
				'landmarks' => $qb->createNamedParameter(json_encode($face->landmarks)),
				'descriptor' => $qb->createNamedParameter(json_encode($face->descriptor)),
				'creation_time' => $qb->createNamedParameter($face->creationTime, IQueryBuilder::PARAM_DATE),
				// What says the user put the face there, see Face::marked()
				// and Face::foundInRegion(). A face of the analysis has none.
				'is_manual' => $qb->createNamedParameter((bool) $face->isManual, IQueryBuilder::PARAM_BOOL),
				// Taken out of a person by the user: only face:migrate carries it over.
				'is_detached' => $qb->createNamedParameter((bool) $face->isDetached, IQueryBuilder::PARAM_BOOL),
				'manual_state' => $qb->createNamedParameter($face->manualState),
				'box_adjusted' => is_null($face->boxAdjusted)
					? $qb->createNamedParameter(null, IQueryBuilder::PARAM_NULL)
					: $qb->createNamedParameter($face->boxAdjusted, IQueryBuilder::PARAM_BOOL),
			])
			->executeStatement();

		$face->setId($qb->getLastInsertId());

		return $face;
	}

	/**
	 * Puts a face in a cluster, or in none, and says whether the clustering may
	 * group it. It is marked manual as well, so that analyzing the photo again
	 * keeps where the user put it.
	 */
	public function placeFace(int $faceId, ?int $clusterId, bool $groupable): void {
		$qb = $this->db->getQueryBuilder();
		$qb->update($this->getTableName())
			->set('cluster', is_null($clusterId)
				? $qb->createNamedParameter(null, IQueryBuilder::PARAM_NULL)
				: $qb->createNamedParameter($clusterId, IQueryBuilder::PARAM_INT))
			->set('is_groupable', $qb->createNamedParameter($groupable, IQueryBuilder::PARAM_BOOL))
			->set('is_manual', $qb->createNamedParameter(true, IQueryBuilder::PARAM_BOOL))
			->where($qb->expr()->eq('id', $qb->createNamedParameter($faceId, IQueryBuilder::PARAM_INT)))
			->executeStatement();
	}

	/**
	 * Deletes the given faces. Their clusters are left to the caller, which
	 * knows which of them may have become empty.
	 *
	 * @param int[] $faceIds
	 */
	public function deleteFaces(array $faceIds): void {
		foreach (array_chunk(array_values(array_unique(array_map('intval', $faceIds))), 1000) as $chunk) {
			$qb = $this->db->getQueryBuilder();
			$qb->delete($this->getTableName())
				->where($qb->expr()->in('id', $qb->createNamedParameter($chunk, IQueryBuilder::PARAM_INT_ARRAY)))
				->executeStatement();
		}
	}

	/**
	 * The faces of an image that a find can be compared with: the ones with a
	 * descriptor. The markings still waiting for their search, and the ones it
	 * found nothing for, have none and are left out.
	 *
	 * @return Face[]
	 */
	public function findComparableFacesOfImage(int $imageId): array {
		$qb = $this->db->getQueryBuilder();
		$qb->select('f.id', 'f.image', 'f.cluster', 'f.x', 'f.y', 'f.width', 'f.height', 'f.is_groupable', 'f.is_manual', 'f.manual_state')
			->from($this->getTableName(), 'f')
			->where($qb->expr()->eq('f.image', $qb->createNamedParameter($imageId, IQueryBuilder::PARAM_INT)))
			->andWhere($this->withDescriptor($qb, 'f'))
			->orderBy('f.id', 'ASC');

		return $this->findEntities($qb);
	}

	/**
	 * A face that has a descriptor: every face but the markings whose search
	 * did not run yet, found nothing, or failed.
	 *
	 * It is told by the state of the marking and not by the descriptor itself.
	 * The column is JSON, and comparing it with a string means something else
	 * on every database: on MySQL a string never equals an array, so every
	 * face would pass. The state is also what the rest of the app goes by, and
	 * a marking that is searched again still carries the descriptor of its
	 * last search while it waits.
	 *
	 * @return \OCP\DB\QueryBuilder\ICompositeExpression
	 */
	private function withDescriptor(IQueryBuilder $qb, string $alias) {
		return $qb->expr()->orX(
			$qb->expr()->isNull($alias . '.manual_state'),
			$qb->expr()->notIn($alias . '.manual_state', $qb->createNamedParameter(
				Face::MANUAL_STATES_WITHOUT_DESCRIPTOR, IQueryBuilder::PARAM_STR_ARRAY))
		);
	}

	/**
	 * The faces of an image that the user ignored: the ones in a hidden
	 * cluster.
	 *
	 * @return int[]
	 */
	public function findIgnoredFaceIdsOfImage(int $imageId): array {
		$qb = $this->db->getQueryBuilder();
		$qb->select('f.id')
			->from($this->getTableName(), 'f')
			->innerJoin('f', 'facerecog_clusters', 'c', $qb->expr()->eq('f.cluster', 'c.id'))
			->where($qb->expr()->eq('f.image', $qb->createNamedParameter($imageId, IQueryBuilder::PARAM_INT)))
			->andWhere($qb->expr()->eq('c.is_visible', $qb->createNamedParameter(false, IQueryBuilder::PARAM_BOOL)));

		$result = $qb->executeQuery();
		$ids = [];
		while ($row = $result->fetch()) {
			$ids[] = (int) $row['id'];
		}
		$result->closeCursor();

		return $ids;
	}

	/**
	 * Puts a face that is in no cluster into the given one. Only if it is still
	 * in none: the clustering may have placed it since it was looked at.
	 *
	 * @return bool whether the face was put there
	 */
	public function assignClusterIfNone(int $faceId, int $clusterId): bool {
		$qb = $this->db->getQueryBuilder();
		$changed = $qb->update($this->getTableName())
			->set('cluster', $qb->createNamedParameter($clusterId, IQueryBuilder::PARAM_INT))
			->where($qb->expr()->eq('id', $qb->createNamedParameter($faceId, IQueryBuilder::PARAM_INT)))
			->andWhere($qb->expr()->isNull('cluster'))
			->executeStatement();
		return $changed > 0;
	}

	/**
	 * Marks a face as one the user put there by hand, which is what keeps the
	 * analysis from replacing it: `imageProcessed()` deletes the faces the
	 * model found last time, and a manual face is not something it can find
	 * again.
	 */
	public function markFaceManual(int $faceId): void {
		$qb = $this->db->getQueryBuilder();
		$qb->update($this->getTableName())
			->set('is_manual', $qb->createNamedParameter(true, IQueryBuilder::PARAM_BOOL))
			->where($qb->expr()->eq('id', $qb->createNamedParameter($faceId)))
			->executeStatement();
	}

	/**
	 * Markings whose search for a descriptor did not run yet. These are what
	 * ManualFaceDescriptorTask works on.
	 *
	 * They are told by their state, and neither by a missing descriptor nor by
	 * is_groupable: a marking the search already measured may have to be
	 * measured again, and a marking left non-groupable was either one the
	 * search gave up on or one that was never searched, which that column
	 * cannot tell apart.
	 *
	 * @return array<int, array<string, mixed>> rows with id, image, cluster, file, x, y, width, height
	 */
	public function findManualFacesPendingDescriptor(string $userId, int $modelId): array {
		$qb = $this->db->getQueryBuilder();
		$qb->select('f.id', 'f.image', 'f.cluster', 'i.file', 'f.x', 'f.y', 'f.width', 'f.height')
			->from($this->getTableName(), 'f')
			->innerJoin('f', 'facerecog_images', 'i', $qb->expr()->eq('f.image', 'i.id'))
			->where($qb->expr()->eq('i.user', $qb->createNamedParameter($userId)))
			->andWhere($qb->expr()->eq('i.model', $qb->createNamedParameter($modelId)))
			->andWhere($qb->expr()->eq('f.is_manual', $qb->createNamedParameter(true, IQueryBuilder::PARAM_BOOL)))
			->andWhere($qb->expr()->eq('f.manual_state', $qb->createNamedParameter(Face::MANUAL_STATE_PENDING)))
			->orderBy('f.id', 'ASC');

		$result = $qb->executeQuery();
		$rows = $result->fetchAll();
		$result->closeCursor();

		return $rows;
	}

	/**
	 * A face that is not a marking still waiting to be searched: for the
	 * search to run, or, after it failed, for the user to ask for it again.
	 * Written out so that a null in either column, which is what every face
	 * that is not a marking has, counts as not waiting instead of dropping the
	 * face from the result.
	 *
	 * @return \OCP\DB\QueryBuilder\ICompositeExpression
	 */
	private function notWaitingMarking(IQueryBuilder $qb, string $alias) {
		return $qb->expr()->orX(
			$qb->expr()->isNull($alias . '.is_manual'),
			$qb->expr()->eq($alias . '.is_manual', $qb->createNamedParameter(false, IQueryBuilder::PARAM_BOOL)),
			$qb->expr()->isNull($alias . '.manual_state'),
			$qb->expr()->notIn($alias . '.manual_state', $qb->createNamedParameter(
				Face::MANUAL_STATES_WAITING, IQueryBuilder::PARAM_STR_ARRAY))
		);
	}

	/**
	 * Stores the descriptor found for a manual face, together with the box it
	 * was actually computed from and the confidence the detector gave it. The
	 * box replaces the rectangle the user drew, so that what the frontend shows
	 * and what the clustering compares are the same face: the detection can
	 * land on a face sitting in the margin of the marked region, and then the
	 * two would describe different people. $boxAdjusted records that it landed
	 * somewhere else than where it was drawn.
	 *
	 * The confidence is the one of the detection, and it is held against the
	 * minimum confidence like the one of any other face: a face the detector
	 * itself finds bad to compare stays out of the clustering, even if the
	 * user marked it.
	 */
	public function setManualFaceDescriptor(int $faceId, array $descriptor, int $x, int $y, int $width, int $height, float $confidence, bool $boxAdjusted = false): void {
		$qb = $this->db->getQueryBuilder();
		$qb->update($this->getTableName())
			->set('descriptor', $qb->createNamedParameter(json_encode($descriptor)))
			->set('x', $qb->createNamedParameter($x))
			->set('y', $qb->createNamedParameter($y))
			->set('width', $qb->createNamedParameter($width))
			->set('height', $qb->createNamedParameter($height))
			->set('confidence', $qb->createNamedParameter($confidence))
			->set('manual_state', $qb->createNamedParameter(Face::MANUAL_STATE_FOUND))
			->set('box_adjusted', $qb->createNamedParameter($boxAdjusted, IQueryBuilder::PARAM_BOOL))
			->where($qb->expr()->eq('id', $qb->createNamedParameter($faceId)))
			->executeStatement();
	}

	/**
	 * Gives up on using a manual face for the clustering, because no face could
	 * be found in the marked region, or the region could not be read at all.
	 * It keeps the cluster, and therefore the person, the user gave it, and the
	 * box they drew; it is only left out of the comparisons, and it is not
	 * picked up as pending again.
	 */
	public function markManualFaceNotGroupable(int $faceId): void {
		$qb = $this->db->getQueryBuilder();
		$qb->update($this->getTableName())
			->set('is_groupable', $qb->createNamedParameter(false, IQueryBuilder::PARAM_BOOL))
			->set('manual_state', $qb->createNamedParameter(Face::MANUAL_STATE_NO_FACE))
			->where($qb->expr()->eq('id', $qb->createNamedParameter($faceId)))
			->executeStatement();
	}

	/**
	 * Records that the search of a marking could not run, for a reason that is
	 * not about the marking. It keeps everything it has, and is not taken
	 * again until requeueMarking() puts it back.
	 */
	public function markManualFaceFailed(int $faceId): void {
		$qb = $this->db->getQueryBuilder();
		$qb->update($this->getTableName())
			->set('manual_state', $qb->createNamedParameter(Face::MANUAL_STATE_FAILED))
			->where($qb->expr()->eq('id', $qb->createNamedParameter($faceId, IQueryBuilder::PARAM_INT)))
			->executeStatement();
	}

	/**
	 * Puts a marking back to wait for its search, after it failed or found no
	 * face. Only a marking in one of those states: one that is waiting already,
	 * or has its face, is left as it is.
	 *
	 * @param bool|null $groupable whether the clustering may group it once it
	 * has a descriptor, or null to leave that as it is
	 *
	 * @return bool whether the marking was put back
	 */
	public function requeueMarking(int $faceId, ?bool $groupable = null): bool {
		$qb = $this->db->getQueryBuilder();
		$qb->update($this->getTableName())
			->set('manual_state', $qb->createNamedParameter(Face::MANUAL_STATE_PENDING));
		if (!is_null($groupable)) {
			$qb->set('is_groupable', $qb->createNamedParameter($groupable, IQueryBuilder::PARAM_BOOL));
		}
		$changed = $qb->where($qb->expr()->eq('id', $qb->createNamedParameter($faceId, IQueryBuilder::PARAM_INT)))
			->andWhere($qb->expr()->eq('is_manual', $qb->createNamedParameter(true, IQueryBuilder::PARAM_BOOL)))
			->andWhere($qb->expr()->in('manual_state', $qb->createNamedParameter(
				[Face::MANUAL_STATE_FAILED, Face::MANUAL_STATE_NO_FACE], IQueryBuilder::PARAM_STR_ARRAY)))
			->executeStatement();
		return $changed > 0;
	}

	/**
	 * The faces of an image that the analysis must not replace: the ones the
	 * user marked, the ones the search of a region found, and the ones the user
	 * moved to another person. Only the markings carry a manual state.
	 *
	 * @return Face[]
	 */
	public function findManualFacesOfImage(int $imageId): array {
		$qb = $this->db->getQueryBuilder();
		$qb->select('id', 'image', 'cluster', 'x', 'y', 'width', 'height', 'confidence', 'is_groupable', 'is_manual', 'manual_state', 'box_adjusted')
			->from($this->getTableName())
			->where($qb->expr()->eq('image', $qb->createNamedParameter($imageId)))
			->andWhere($qb->expr()->eq('is_manual', $qb->createNamedParameter(true, IQueryBuilder::PARAM_BOOL)))
			->orderBy('id', 'ASC');

		return $this->findEntities($qb);
	}

	/**
	 * Writes what the analysis found into the rows of faces the user put
	 * there, for the ones it found by itself in the same place. The row is
	 * overwritten and not replaced: it keeps its id, its cluster, and is_manual,
	 * so the person the user gave it stays, and so does the protection from
	 * being replaced. Box, landmarks, descriptor and confidence are the ones of
	 * the analysis from now on.
	 *
	 * 'confirm' records in the state of a marking that the analysis found it,
	 * and 'regroup' gives the clustering back a face that had been left out of
	 * it; which faces get either is up to the caller.
	 *
	 * All of them are written in one transaction, so a failure leaves every one
	 * of them as it was.
	 *
	 * @param array<int, array{face: Face, confirm: bool, regroup: bool}> $overwrites [faceId => overwrite]
	 */
	public function overwriteWithAnalysis(array $overwrites): void {
		if (empty($overwrites)) {
			return;
		}

		$this->db->beginTransaction();
		try {
			foreach ($overwrites as $faceId => $overwrite) {
				$found = $overwrite['face'];

				$qb = $this->db->getQueryBuilder();
				$qb->update($this->getTableName())
					->set('x', $qb->createNamedParameter($found->x))
					->set('y', $qb->createNamedParameter($found->y))
					->set('width', $qb->createNamedParameter($found->width))
					->set('height', $qb->createNamedParameter($found->height))
					->set('confidence', $qb->createNamedParameter($found->confidence))
					->set('landmarks', $qb->createNamedParameter(json_encode($found->landmarks)))
					->set('descriptor', $qb->createNamedParameter(json_encode($found->descriptor)));
				if ($overwrite['confirm']) {
					// The box is the one of the analysis from now on, so it
					// was not moved away from anything the user drew.
					$qb->set('manual_state', $qb->createNamedParameter(Face::MANUAL_STATE_CONFIRMED));
					$qb->set('box_adjusted', $qb->createNamedParameter(false, IQueryBuilder::PARAM_BOOL));
				}
				if ($overwrite['regroup']) {
					$qb->set('is_groupable', $qb->createNamedParameter(true, IQueryBuilder::PARAM_BOOL));
				}
				$qb->where($qb->expr()->eq('id', $qb->createNamedParameter($faceId)))
					->executeStatement();
			}
			$this->db->commit();
		} catch (\Throwable $e) {
			$this->db->rollBack();
			throw $e;
		}
	}

	/**
	 * The number of faces of each of the given clusters, in one query however
	 * many clusters there are. A cluster without faces is left out.
	 *
	 * @param int[] $clusterIds
	 *
	 * @return array<int, int> [clusterId => number of faces]
	 */
	public function countFacesInClusters(array $clusterIds): array {
		$counts = [];
		$clusterIds = array_values(array_unique(array_map('intval', $clusterIds)));
		if (empty($clusterIds)) {
			return $counts;
		}

		$qb = $this->db->getQueryBuilder();
		$qb->select('cluster')
			->selectAlias($qb->func()->count('id'), 'faces')
			->from($this->getTableName())
			->where($qb->expr()->in('cluster', $qb->createParameter('cluster_ids')))
			->groupBy('cluster');

		foreach (array_chunk($clusterIds, 1000) as $chunk) {
			$qb->setParameter('cluster_ids', $chunk, IQueryBuilder::PARAM_INT_ARRAY);
			$result = $qb->executeQuery();
			while ($row = $result->fetch()) {
				$counts[(int) $row['cluster']] = (int) $row['faces'];
			}
			$result->closeCursor();
		}

		return $counts;
	}
}
