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
 * The import waitlist: decisions that cannot be applied yet, or that need the
 * user. See WaitlistService for what each state means.
 *
 * The rows are plain arrays: they are written in bulk by an import, and read
 * a batch at a time by the background job.
 */
class WaitlistMapper {

	public const TABLE = 'facerecog_waitlist';

	/** Imported, and not looked at yet */
	public const STATE_NEW = 'new';
	/** The photo is not fully analyzed yet, or missing, in the trash, or excluded */
	public const STATE_WAITING = 'waiting';
	/** Same size, but the file changed, lies otherwise, is unknown, or two faces fit */
	public const STATE_REVIEW = 'review';
	/** The face has another decision already */
	public const STATE_CONFLICT = 'conflict';
	/** Same file, but no face where the decision was */
	public const STATE_NOT_FOUND = 'not_found';
	/** The picture has another size: never applied */
	public const STATE_UNUSABLE = 'unusable';

	public const STATES = [self::STATE_NEW, self::STATE_WAITING, self::STATE_REVIEW,
		self::STATE_CONFLICT, self::STATE_NOT_FOUND, self::STATE_UNUSABLE];

	/** The columns an entry is written with */
	private const COLUMNS = [
		'user' => IQueryBuilder::PARAM_STR,
		'import_id' => IQueryBuilder::PARAM_INT,
		'state' => IQueryBuilder::PARAM_STR,
		'decision' => IQueryBuilder::PARAM_STR,
		'person' => IQueryBuilder::PARAM_STR,
		'hidden' => IQueryBuilder::PARAM_BOOL,
		'group_key' => IQueryBuilder::PARAM_STR,
		'file_id' => IQueryBuilder::PARAM_INT,
		'path' => IQueryBuilder::PARAM_STR,
		'file_size' => IQueryBuilder::PARAM_INT,
		'width' => IQueryBuilder::PARAM_INT,
		'height' => IQueryBuilder::PARAM_INT,
		'orientation' => IQueryBuilder::PARAM_INT,
		'rotated' => IQueryBuilder::PARAM_INT,
		'meta_known' => IQueryBuilder::PARAM_BOOL,
		'box_x' => IQueryBuilder::PARAM_STR,
		'box_y' => IQueryBuilder::PARAM_STR,
		'box_w' => IQueryBuilder::PARAM_STR,
		'box_h' => IQueryBuilder::PARAM_STR,
		'px_x' => IQueryBuilder::PARAM_INT,
		'px_y' => IQueryBuilder::PARAM_INT,
		'px_w' => IQueryBuilder::PARAM_INT,
		'px_h' => IQueryBuilder::PARAM_INT,
		'marking' => IQueryBuilder::PARAM_BOOL,
		'candidates' => IQueryBuilder::PARAM_STR,
		'created_at' => IQueryBuilder::PARAM_INT,
		'updated_at' => IQueryBuilder::PARAM_INT,
		'kept_at' => IQueryBuilder::PARAM_INT,
	];

	/** @var IDBConnection */
	private $db;

	public function __construct(IDBConnection $db) {
		$this->db = $db;
	}

	/**
	 * Writes entries, in one transaction.
	 *
	 * @param array<int, array<string, mixed>> $entries
	 */
	public function insertAll(array $entries): void {
		if (empty($entries)) {
			return;
		}
		$this->db->beginTransaction();
		try {
			foreach ($entries as $entry) {
				$this->insert($entry);
			}
			$this->db->commit();
		} catch (\Throwable $e) {
			$this->db->rollBack();
			throw $e;
		}
	}

	/**
	 * @param array<string, mixed> $entry
	 * @return int the id of the entry
	 */
	public function insert(array $entry): int {
		$qb = $this->db->getQueryBuilder();
		$values = [];
		foreach (self::COLUMNS as $column => $type) {
			if (!array_key_exists($column, $entry)) {
				continue;
			}
			$value = $entry[$column];
			if (is_null($value)) {
				$values[$column] = $qb->createNamedParameter(null, IQueryBuilder::PARAM_NULL);
			} else {
				$values[$column] = $qb->createNamedParameter(self::cast($value, $type), $type);
			}
		}
		$qb->insert(self::TABLE)->values($values)->executeStatement();
		return $qb->getLastInsertId();
	}

	/**
	 * Changes some columns of an entry.
	 *
	 * @param array<string, mixed> $changes
	 */
	public function update(int $id, array $changes): void {
		$qb = $this->db->getQueryBuilder();
		$qb->update(self::TABLE);
		foreach ($changes as $column => $value) {
			if (!array_key_exists($column, self::COLUMNS)) {
				throw new \InvalidArgumentException('Unknown column: ' . $column);
			}
			$type = self::COLUMNS[$column];
			$qb->set($column, is_null($value)
				? $qb->createNamedParameter(null, IQueryBuilder::PARAM_NULL)
				: $qb->createNamedParameter(self::cast($value, $type), $type));
		}
		$qb->where($qb->expr()->eq('id', $qb->createNamedParameter($id, IQueryBuilder::PARAM_INT)))
			->executeStatement();
	}

	public function delete(int $id): void {
		$qb = $this->db->getQueryBuilder();
		$qb->delete(self::TABLE)
			->where($qb->expr()->eq('id', $qb->createNamedParameter($id, IQueryBuilder::PARAM_INT)))
			->executeStatement();
	}

	/**
	 * @param int[] $ids
	 */
	public function deleteAll(string $userId, array $ids): void {
		foreach (array_chunk(array_values(array_unique(array_map('intval', $ids))), 1000) as $chunk) {
			$qb = $this->db->getQueryBuilder();
			$qb->delete(self::TABLE)
				->where($qb->expr()->eq('user', $qb->createNamedParameter($userId)))
				->andWhere($qb->expr()->in('id', $qb->createNamedParameter($chunk, IQueryBuilder::PARAM_INT_ARRAY)))
				->executeStatement();
		}
	}

	public function deleteUser(string $userId): void {
		$qb = $this->db->getQueryBuilder();
		$qb->delete(self::TABLE)
			->where($qb->expr()->eq('user', $qb->createNamedParameter($userId)))
			->executeStatement();
	}

	public function find(string $userId, int $id): ?array {
		$qb = $this->db->getQueryBuilder();
		$qb->select('*')
			->from(self::TABLE)
			->where($qb->expr()->eq('user', $qb->createNamedParameter($userId)))
			->andWhere($qb->expr()->eq('id', $qb->createNamedParameter($id, IQueryBuilder::PARAM_INT)));
		$result = $qb->executeQuery();
		$row = $result->fetch();
		$result->closeCursor();
		return $row ? self::normalize($row) : null;
	}

	/**
	 * Entries of the user in one state, oldest first.
	 *
	 * @return array<int, array<string, mixed>>
	 */
	public function findByState(string $userId, string $state, int $limit, int $offset = 0, ?int $olderThan = null): array {
		$qb = $this->db->getQueryBuilder();
		$qb->select('*')
			->from(self::TABLE)
			->where($qb->expr()->eq('user', $qb->createNamedParameter($userId)))
			->andWhere($qb->expr()->eq('state', $qb->createNamedParameter($state)))
			->orderBy('id', 'ASC')
			->setMaxResults($limit)
			->setFirstResult($offset);
		if (!is_null($olderThan)) {
			$this->onlyUnkeptOlderThan($qb, $olderThan);
		}
		return $this->fetchAll($qb);
	}

	/**
	 * Entries of the user in any of the given states, after the given id.
	 *
	 * @param string[] $states
	 * @return array<int, array<string, mixed>>
	 */
	public function findAfter(string $userId, array $states, int $afterId, int $limit): array {
		$qb = $this->db->getQueryBuilder();
		$qb->select('*')
			->from(self::TABLE)
			->where($qb->expr()->eq('user', $qb->createNamedParameter($userId)))
			->andWhere($qb->expr()->in('state', $qb->createNamedParameter($states, IQueryBuilder::PARAM_STR_ARRAY)))
			->andWhere($qb->expr()->gt('id', $qb->createNamedParameter($afterId, IQueryBuilder::PARAM_INT)))
			->orderBy('id', 'ASC')
			->setMaxResults($limit);
		return $this->fetchAll($qb);
	}

	/**
	 * Waiting entries of the user whose photo is now fully analyzed in the
	 * given model: the ones worth looking at again.
	 *
	 * @return array<int, array<string, mixed>>
	 */
	public function findWaitingWithAnalyzedImage(string $userId, int $modelId, bool $refinementEnabled, int $afterId, int $limit): array {
		$qb = $this->db->getQueryBuilder();
		$qb->select('w.*')
			->from(self::TABLE, 'w')
			->innerJoin('w', 'facerecog_images', 'i', $qb->expr()->andX(
				$qb->expr()->eq('i.file', 'w.file_id'),
				$qb->expr()->eq('i.user', 'w.user')
			))
			->where($qb->expr()->eq('w.user', $qb->createNamedParameter($userId)))
			->andWhere($qb->expr()->eq('w.state', $qb->createNamedParameter(self::STATE_WAITING)))
			->andWhere($qb->expr()->eq('i.model', $qb->createNamedParameter($modelId, IQueryBuilder::PARAM_INT)))
			->andWhere($qb->expr()->isNull('i.error'))
			->andWhere($qb->expr()->neq('i.meta_state', $qb->createNamedParameter(0, IQueryBuilder::PARAM_INT)))
			->andWhere($refinementEnabled
				? $qb->expr()->eq('i.is_refined', $qb->createNamedParameter(true, IQueryBuilder::PARAM_BOOL))
				: $qb->expr()->eq('i.is_processed', $qb->createNamedParameter(true, IQueryBuilder::PARAM_BOOL)))
			->andWhere($qb->expr()->gt('w.id', $qb->createNamedParameter($afterId, IQueryBuilder::PARAM_INT)))
			->orderBy('w.id', 'ASC')
			->setMaxResults($limit);
		return $this->fetchAll($qb);
	}

	/**
	 * How many entries of the user there are in each state.
	 *
	 * @return array<string, int>
	 */
	public function countByState(string $userId, ?int $importId = null): array {
		$qb = $this->db->getQueryBuilder();
		$qb->select('state')
			->selectAlias($qb->func()->count('id'), 'n')
			->from(self::TABLE)
			->where($qb->expr()->eq('user', $qb->createNamedParameter($userId)))
			->groupBy('state');
		if (!is_null($importId)) {
			$qb->andWhere($qb->expr()->eq('import_id', $qb->createNamedParameter($importId, IQueryBuilder::PARAM_INT)));
		}
		$counts = array_fill_keys(self::STATES, 0);
		$result = $qb->executeQuery();
		while ($row = $result->fetch()) {
			$counts[$row['state']] = (int) $row['n'];
		}
		$result->closeCursor();
		return $counts;
	}

	/**
	 * How many entries wait for longer than the given time, and were not kept
	 * by the user since.
	 */
	public function countOld(string $userId, int $olderThan): int {
		$qb = $this->db->getQueryBuilder();
		$qb->select($qb->func()->count('id', 'n'))
			->from(self::TABLE)
			->where($qb->expr()->eq('user', $qb->createNamedParameter($userId)))
			->andWhere($qb->expr()->eq('state', $qb->createNamedParameter(self::STATE_WAITING)));
		$this->onlyUnkeptOlderThan($qb, $olderThan);
		$result = $qb->executeQuery();
		$count = (int) $result->fetchOne();
		$result->closeCursor();
		return $count;
	}

	/**
	 * Keeps the old waiting entries: they are not asked about again.
	 */
	public function keepOld(string $userId, int $olderThan, int $now): void {
		$qb = $this->db->getQueryBuilder();
		$qb->update(self::TABLE)
			->set('kept_at', $qb->createNamedParameter($now, IQueryBuilder::PARAM_INT))
			->where($qb->expr()->eq('user', $qb->createNamedParameter($userId)))
			->andWhere($qb->expr()->eq('state', $qb->createNamedParameter(self::STATE_WAITING)));
		$this->onlyUnkeptOlderThan($qb, $olderThan);
		$qb->executeStatement();
	}

	public function deleteOld(string $userId, int $olderThan): void {
		$qb = $this->db->getQueryBuilder();
		$qb->delete(self::TABLE)
			->where($qb->expr()->eq('user', $qb->createNamedParameter($userId)))
			->andWhere($qb->expr()->eq('state', $qb->createNamedParameter(self::STATE_WAITING)));
		$this->onlyUnkeptOlderThan($qb, $olderThan);
		$qb->executeStatement();
	}

	/**
	 * Deletes the entries of the user in the given state.
	 */
	public function deleteState(string $userId, string $state): void {
		$qb = $this->db->getQueryBuilder();
		$qb->delete(self::TABLE)
			->where($qb->expr()->eq('user', $qb->createNamedParameter($userId)))
			->andWhere($qb->expr()->eq('state', $qb->createNamedParameter($state)))
			->executeStatement();
	}

	/**
	 * The files of the given ones that still exist anywhere, the trash
	 * included.
	 *
	 * @param int[] $fileIds
	 * @return int[]
	 */
	public function existingFiles(array $fileIds): array {
		$existing = [];
		foreach (array_chunk(array_values(array_unique(array_map('intval', $fileIds))), 1000) as $chunk) {
			$qb = $this->db->getQueryBuilder();
			$qb->select('fileid')
				->from('filecache')
				->where($qb->expr()->in('fileid', $qb->createNamedParameter($chunk, IQueryBuilder::PARAM_INT_ARRAY)));
			$result = $qb->executeQuery();
			while ($row = $result->fetch()) {
				$existing[] = (int) $row['fileid'];
			}
			$result->closeCursor();
		}
		return $existing;
	}

	/**
	 * The photos of the user with a name on the waitlist that may still come
	 * back by itself or by a look of the user.
	 *
	 * @return int[] file ids
	 */
	public function findFilesWithPendingNames(string $userId): array {
		$qb = $this->db->getQueryBuilder();
		$qb->selectDistinct('file_id')
			->from(self::TABLE)
			->where($qb->expr()->eq('user', $qb->createNamedParameter($userId)))
			->andWhere($qb->expr()->in('state', $qb->createNamedParameter([self::STATE_NEW, self::STATE_WAITING, self::STATE_REVIEW], IQueryBuilder::PARAM_STR_ARRAY)))
			->andWhere($qb->expr()->isNotNull('person'))
			->andWhere($qb->expr()->isNotNull('file_id'));
		$result = $qb->executeQuery();
		$fileIds = [];
		while ($row = $result->fetch()) {
			$fileIds[] = (int) $row['file_id'];
		}
		$result->closeCursor();
		return $fileIds;
	}

	private function onlyUnkeptOlderThan(IQueryBuilder $qb, int $olderThan): void {
		$qb->andWhere($qb->expr()->lt('created_at', $qb->createNamedParameter($olderThan, IQueryBuilder::PARAM_INT)))
			->andWhere($qb->expr()->orX(
				$qb->expr()->isNull('kept_at'),
				$qb->expr()->lt('kept_at', $qb->createNamedParameter($olderThan, IQueryBuilder::PARAM_INT))
			));
	}

	/**
	 * @return array<int, array<string, mixed>>
	 */
	private function fetchAll(IQueryBuilder $qb): array {
		$result = $qb->executeQuery();
		$rows = [];
		while ($row = $result->fetch()) {
			$rows[] = self::normalize($row);
		}
		$result->closeCursor();
		return $rows;
	}

	/**
	 * The row with its types: the databases return everything as strings.
	 */
	public static function normalize(array $row): array {
		$ints = ['id', 'import_id', 'file_id', 'file_size', 'width', 'height', 'orientation', 'rotated',
			'px_x', 'px_y', 'px_w', 'px_h', 'created_at', 'updated_at', 'kept_at'];
		foreach ($ints as $column) {
			if (array_key_exists($column, $row) && !is_null($row[$column])) {
				$row[$column] = (int) $row[$column];
			}
		}
		foreach (['box_x', 'box_y', 'box_w', 'box_h'] as $column) {
			if (array_key_exists($column, $row) && !is_null($row[$column])) {
				$row[$column] = (float) $row[$column];
			}
		}
		foreach (['hidden', 'meta_known', 'marking'] as $column) {
			if (array_key_exists($column, $row)) {
				$row[$column] = in_array($row[$column], [true, 1, '1', 't', 'true'], true);
			}
		}
		$row['candidates'] = (isset($row['candidates']) && $row['candidates'] !== '')
			? array_map('intval', explode(',', (string) $row['candidates'])) : [];
		return $row;
	}

	/**
	 * @param int|string $type an IQueryBuilder::PARAM_*: PARAM_BOOL is a string
	 */
	private static function cast($value, $type) {
		switch ($type) {
			case IQueryBuilder::PARAM_INT:
				return (int) $value;
			case IQueryBuilder::PARAM_BOOL:
				return (bool) $value;
			default:
				if (is_array($value)) {
					return implode(',', array_map('intval', $value));
				}
				return is_float($value) ? sprintf('%.6F', $value) : (string) $value;
		}
	}
}
