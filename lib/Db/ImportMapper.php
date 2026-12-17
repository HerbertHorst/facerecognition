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
namespace OCA\FaceRecognition\Db;

use OCP\DB\QueryBuilder\IQueryBuilder;
use OCP\IDBConnection;

/**
 * The imports of backups, the clusters an import created for the groups of
 * the backup, and the hints it left on unnamed clusters.
 */
class ImportMapper {

	/** @var IDBConnection */
	private $db;

	public function __construct(IDBConnection $db) {
		$this->db = $db;
	}

	// --- Imports ----------------------------------------------------------

	public function create(string $userId, string $source, string $scope, int $total, int $skipped, int $now): int {
		$qb = $this->db->getQueryBuilder();
		$qb->insert('facerecog_imports')
			->values([
				'user' => $qb->createNamedParameter($userId),
				'created_at' => $qb->createNamedParameter($now, IQueryBuilder::PARAM_INT),
				'source' => $qb->createNamedParameter(mb_substr($source, 0, 4000)),
				'scope' => $qb->createNamedParameter($scope),
				'total' => $qb->createNamedParameter($total, IQueryBuilder::PARAM_INT),
				'skipped' => $qb->createNamedParameter($skipped, IQueryBuilder::PARAM_INT),
			])
			->executeStatement();
		return $qb->getLastInsertId();
	}

	/**
	 * Counts entries that left the waitlist: applied, or there already.
	 */
	public function count(int $importId, string $column, int $n = 1): void {
		if (!in_array($column, ['applied', 'already'], true)) {
			throw new \InvalidArgumentException('Unknown counter: ' . $column);
		}
		$qb = $this->db->getQueryBuilder();
		$qb->update('facerecog_imports')
			->set($column, $qb->createFunction($qb->getColumnName($column) . ' + ' . (int) $n))
			->where($qb->expr()->eq('id', $qb->createNamedParameter($importId, IQueryBuilder::PARAM_INT)))
			->executeStatement();
	}

	public function finish(int $importId, int $now): void {
		$qb = $this->db->getQueryBuilder();
		$qb->update('facerecog_imports')
			->set('finished_at', $qb->createNamedParameter($now, IQueryBuilder::PARAM_INT))
			->where($qb->expr()->eq('id', $qb->createNamedParameter($importId, IQueryBuilder::PARAM_INT)))
			->andWhere($qb->expr()->isNull('finished_at'))
			->executeStatement();
	}

	/**
	 * The last import of the user, or null.
	 */
	public function findLast(string $userId): ?array {
		$qb = $this->db->getQueryBuilder();
		$qb->select('*')
			->from('facerecog_imports')
			->where($qb->expr()->eq('user', $qb->createNamedParameter($userId)))
			->orderBy('id', 'DESC')
			->setMaxResults(1);
		$result = $qb->executeQuery();
		$row = $result->fetch();
		$result->closeCursor();
		if (!$row) {
			return null;
		}
		foreach (['id', 'created_at', 'finished_at', 'total', 'applied', 'already', 'skipped'] as $column) {
			$row[$column] = is_null($row[$column]) ? null : (int) $row[$column];
		}
		return $row;
	}

	/**
	 * The last import of the user from the given source, or null.
	 */
	public function findLastFrom(string $userId, string $source): ?array {
		$qb = $this->db->getQueryBuilder();
		$qb->select('id')
			->from('facerecog_imports')
			->where($qb->expr()->eq('user', $qb->createNamedParameter($userId)))
			->andWhere($qb->expr()->eq('source', $qb->createNamedParameter($source)))
			->orderBy('id', 'DESC')
			->setMaxResults(1);
		$result = $qb->executeQuery();
		$row = $result->fetch();
		$result->closeCursor();
		return $row ? ['id' => (int) $row['id']] : null;
	}

	/**
	 * The imports that are still being worked on.
	 *
	 * @return int[]
	 */
	public function findRunning(string $userId): array {
		$qb = $this->db->getQueryBuilder();
		$qb->select('id')
			->from('facerecog_imports')
			->where($qb->expr()->eq('user', $qb->createNamedParameter($userId)))
			->andWhere($qb->expr()->isNull('finished_at'));
		$result = $qb->executeQuery();
		$ids = [];
		while ($row = $result->fetch()) {
			$ids[] = (int) $row['id'];
		}
		$result->closeCursor();
		return $ids;
	}

	// --- Groups -----------------------------------------------------------

	/**
	 * The cluster created for a group of a backup, or null.
	 */
	public function findGroupCluster(string $userId, int $importId, string $groupKey, int $modelId): ?int {
		$qb = $this->db->getQueryBuilder();
		$qb->select('cluster')
			->from('facerecog_import_groups')
			->where($qb->expr()->eq('user', $qb->createNamedParameter($userId)))
			->andWhere($qb->expr()->eq('import_id', $qb->createNamedParameter($importId, IQueryBuilder::PARAM_INT)))
			->andWhere($qb->expr()->eq('group_key', $qb->createNamedParameter($groupKey)))
			->andWhere($qb->expr()->eq('model', $qb->createNamedParameter($modelId, IQueryBuilder::PARAM_INT)))
			->orderBy('id', 'DESC')
			->setMaxResults(1);
		$result = $qb->executeQuery();
		$cluster = $result->fetchOne();
		$result->closeCursor();
		return ($cluster === false || is_null($cluster)) ? null : (int) $cluster;
	}

	public function setGroupCluster(string $userId, int $importId, string $groupKey, int $modelId, int $clusterId): void {
		$qb = $this->db->getQueryBuilder();
		$qb->delete('facerecog_import_groups')
			->where($qb->expr()->eq('user', $qb->createNamedParameter($userId)))
			->andWhere($qb->expr()->eq('import_id', $qb->createNamedParameter($importId, IQueryBuilder::PARAM_INT)))
			->andWhere($qb->expr()->eq('group_key', $qb->createNamedParameter($groupKey)))
			->andWhere($qb->expr()->eq('model', $qb->createNamedParameter($modelId, IQueryBuilder::PARAM_INT)))
			->executeStatement();

		$qb = $this->db->getQueryBuilder();
		$qb->insert('facerecog_import_groups')
			->values([
				'user' => $qb->createNamedParameter($userId),
				'import_id' => $qb->createNamedParameter($importId, IQueryBuilder::PARAM_INT),
				'group_key' => $qb->createNamedParameter($groupKey),
				'model' => $qb->createNamedParameter($modelId, IQueryBuilder::PARAM_INT),
				'cluster' => $qb->createNamedParameter($clusterId, IQueryBuilder::PARAM_INT),
			])
			->executeStatement();
	}

	// --- Hints ------------------------------------------------------------

	/**
	 * Counts a face that an import took from an unnamed cluster for a person.
	 */
	public function addHint(string $userId, int $clusterId, string $person): void {
		$qb = $this->db->getQueryBuilder();
		$qb->update('facerecog_cluster_hints')
			->set('faces', $qb->createFunction($qb->getColumnName('faces') . ' + 1'))
			->where($qb->expr()->eq('user', $qb->createNamedParameter($userId)))
			->andWhere($qb->expr()->eq('cluster', $qb->createNamedParameter($clusterId, IQueryBuilder::PARAM_INT)))
			->andWhere($qb->expr()->eq('person', $qb->createNamedParameter($person)));
		if ($qb->executeStatement() > 0) {
			return;
		}

		$qb = $this->db->getQueryBuilder();
		$qb->insert('facerecog_cluster_hints')
			->values([
				'user' => $qb->createNamedParameter($userId),
				'cluster' => $qb->createNamedParameter($clusterId, IQueryBuilder::PARAM_INT),
				'person' => $qb->createNamedParameter($person),
				'faces' => $qb->createNamedParameter(1, IQueryBuilder::PARAM_INT),
			])
			->executeStatement();
	}

	/**
	 * The hints on the given clusters of the user: the person most of their
	 * faces went to.
	 *
	 * @param int[] $clusterIds
	 * @return array<int, array{person: string, faces: int}> [clusterId => hint]
	 */
	public function findHints(string $userId, array $clusterIds): array {
		$hints = [];
		foreach (array_chunk(array_values(array_unique(array_map('intval', $clusterIds))), 1000) as $chunk) {
			$qb = $this->db->getQueryBuilder();
			$qb->select('cluster', 'person', 'faces')
				->from('facerecog_cluster_hints')
				->where($qb->expr()->eq('user', $qb->createNamedParameter($userId)))
				->andWhere($qb->expr()->in('cluster', $qb->createNamedParameter($chunk, IQueryBuilder::PARAM_INT_ARRAY)));
			$result = $qb->executeQuery();
			while ($row = $result->fetch()) {
				$cluster = (int) $row['cluster'];
				if (!isset($hints[$cluster]) || $hints[$cluster]['faces'] < (int) $row['faces']) {
					$hints[$cluster] = ['person' => (string) $row['person'], 'faces' => (int) $row['faces']];
				}
			}
			$result->closeCursor();
		}
		return $hints;
	}

	public function deleteHints(string $userId, int $clusterId): void {
		$qb = $this->db->getQueryBuilder();
		$qb->delete('facerecog_cluster_hints')
			->where($qb->expr()->eq('user', $qb->createNamedParameter($userId)))
			->andWhere($qb->expr()->eq('cluster', $qb->createNamedParameter($clusterId, IQueryBuilder::PARAM_INT)))
			->executeStatement();
	}

	// --- All of a user ----------------------------------------------------

	public function deleteUser(string $userId): void {
		foreach (['facerecog_imports', 'facerecog_import_groups', 'facerecog_cluster_hints'] as $table) {
			$qb = $this->db->getQueryBuilder();
			$qb->delete($table)
				->where($qb->expr()->eq('user', $qb->createNamedParameter($userId)))
				->executeStatement();
		}
	}
}
