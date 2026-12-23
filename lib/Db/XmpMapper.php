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
 * What the app wrote into each photo of a user as XMP, see XmpService.
 */
class XmpMapper {

	private const TABLE = 'facerecog_xmp';

	/** @var IDBConnection */
	private $db;

	public function __construct(IDBConnection $db) {
		$this->db = $db;
	}

	/**
	 * @return array<int, array{file_id: int, place: string|null, sidecar_id: int|null, created: bool, added: array, hash: string|null, error: string|null, sizes: int[], updated_at: int}>
	 *  by file id
	 */
	public function findByUser(string $userId): array {
		$qb = $this->db->getQueryBuilder();
		$qb->select('*')
			->from(self::TABLE)
			->where($qb->expr()->eq('user', $qb->createNamedParameter($userId)));
		$result = $qb->executeQuery();
		$rows = [];
		while ($row = $result->fetch()) {
			$rows[(int) $row['file_id']] = self::typed($row);
		}
		$result->closeCursor();
		return $rows;
	}

	public function find(string $userId, int $fileId): ?array {
		$qb = $this->db->getQueryBuilder();
		$qb->select('*')
			->from(self::TABLE)
			->where($qb->expr()->eq('user', $qb->createNamedParameter($userId)))
			->andWhere($qb->expr()->eq('file_id', $qb->createNamedParameter($fileId, IQueryBuilder::PARAM_INT)));
		$result = $qb->executeQuery();
		$row = $result->fetch();
		$result->closeCursor();
		return $row ? self::typed($row) : null;
	}

	/**
	 * Says what the photo holds of the app now.
	 *
	 * @param array{place: string|null, sidecar_id: int|null, created: bool, added: array, hash: string|null, error: string|null, sizes: int[]} $values
	 */
	public function save(string $userId, int $fileId, array $values, int $now): void {
		$columns = [
			'place' => [$values['place'], IQueryBuilder::PARAM_STR],
			'sidecar_id' => [$values['sidecar_id'], IQueryBuilder::PARAM_INT],
			'created' => [(bool) $values['created'], IQueryBuilder::PARAM_BOOL],
			'added' => [json_encode($values['added']), IQueryBuilder::PARAM_STR],
			'hash' => [$values['hash'], IQueryBuilder::PARAM_STR],
			'error' => [$values['error'], IQueryBuilder::PARAM_STR],
			'sizes' => [empty($values['sizes']) ? null : json_encode(array_values($values['sizes'])), IQueryBuilder::PARAM_STR],
			'updated_at' => [$now, IQueryBuilder::PARAM_INT],
		];
		$qb = $this->db->getQueryBuilder();
		$qb->update(self::TABLE)
			->where($qb->expr()->eq('user', $qb->createNamedParameter($userId)))
			->andWhere($qb->expr()->eq('file_id', $qb->createNamedParameter($fileId, IQueryBuilder::PARAM_INT)));
		foreach ($columns as $column => [$value, $type]) {
			$qb->set($column, is_null($value) ? $qb->createNamedParameter(null, IQueryBuilder::PARAM_NULL) : $qb->createNamedParameter($value, $type));
		}
		if ($qb->executeStatement() > 0) {
			return;
		}
		$qb = $this->db->getQueryBuilder();
		$insert = [
			'user' => $qb->createNamedParameter($userId),
			'file_id' => $qb->createNamedParameter($fileId, IQueryBuilder::PARAM_INT),
		];
		foreach ($columns as $column => [$value, $type]) {
			$insert[$column] = is_null($value) ? $qb->createNamedParameter(null, IQueryBuilder::PARAM_NULL) : $qb->createNamedParameter($value, $type);
		}
		$qb->insert(self::TABLE)->values($insert)->executeStatement();
	}

	/**
	 * The photos whose sidecar of the app is not next to them any more, by
	 * the name the photo has now: the photo was moved or renamed, or the
	 * sidecar was.
	 *
	 * @return int[] file ids
	 */
	public function findMovedSidecars(string $userId): array {
		$qb = $this->db->getQueryBuilder();
		$qb->select('x.file_id')
			->from(self::TABLE, 'x')
			->innerJoin('x', 'filecache', 'f', $qb->expr()->eq('f.fileid', 'x.file_id'))
			->leftJoin('x', 'filecache', 's', $qb->expr()->eq('s.fileid', 'x.sidecar_id'))
			->where($qb->expr()->eq('x.user', $qb->createNamedParameter($userId)))
			->andWhere($qb->expr()->eq('x.place', $qb->createNamedParameter('sidecar')))
			->andWhere($qb->expr()->isNotNull('x.sidecar_id'))
			->andWhere($qb->expr()->isNull('x.error'))
			->andWhere($qb->expr()->orX(
				$qb->expr()->isNull('s.fileid'),
				$qb->expr()->neq('s.parent', 'f.parent'),
				$qb->expr()->neq('s.name', $qb->func()->concat('f.name', $qb->createNamedParameter('.xmp')))
			));
		$result = $qb->executeQuery();
		$fileIds = [];
		while ($row = $result->fetch()) {
			$fileIds[] = (int) $row['file_id'];
		}
		$result->closeCursor();
		return $fileIds;
	}

	/**
	 * The sizes in bytes each photo of the user had before the app wrote into
	 * it, by file id: the same picture as now.
	 *
	 * @return array<int, int[]>
	 */
	public function findSizesByUser(string $userId): array {
		$qb = $this->db->getQueryBuilder();
		$qb->select('file_id', 'sizes')
			->from(self::TABLE)
			->where($qb->expr()->eq('user', $qb->createNamedParameter($userId)))
			->andWhere($qb->expr()->isNotNull('sizes'));
		$result = $qb->executeQuery();
		$sizes = [];
		while ($row = $result->fetch()) {
			$sizes[(int) $row['file_id']] = self::sizesOf($row['sizes']);
		}
		$result->closeCursor();
		return $sizes;
	}

	/**
	 * Someone else wrote the photo, whoever it was: the sizes it had before
	 * are not known to be the same picture any more.
	 */
	public function forgetSizes(int $fileId): void {
		$qb = $this->db->getQueryBuilder();
		$qb->update(self::TABLE)
			->set('sizes', $qb->createNamedParameter(null, IQueryBuilder::PARAM_NULL))
			->where($qb->expr()->eq('file_id', $qb->createNamedParameter($fileId, IQueryBuilder::PARAM_INT)))
			->andWhere($qb->expr()->isNotNull('sizes'))
			->executeStatement();
		// A row that only remembered them has nothing left to say.
		$qb = $this->db->getQueryBuilder();
		$qb->delete(self::TABLE)
			->where($qb->expr()->eq('file_id', $qb->createNamedParameter($fileId, IQueryBuilder::PARAM_INT)))
			->andWhere($qb->expr()->isNull('place'))
			->andWhere($qb->expr()->isNull('error'))
			->executeStatement();
	}

	/**
	 * Forgets why photos could not be changed, except for what fails only
	 * for a moment, so that they are tried again.
	 */
	public function clearStuck(string $userId, string $momentary): void {
		$qb = $this->db->getQueryBuilder();
		$qb->update(self::TABLE)
			->set('error', $qb->createNamedParameter(null, IQueryBuilder::PARAM_NULL))
			->where($qb->expr()->eq('user', $qb->createNamedParameter($userId)))
			->andWhere($qb->expr()->isNull('hash'))
			->andWhere($qb->expr()->isNotNull('error'))
			->andWhere($qb->expr()->neq('error', $qb->createNamedParameter($momentary)))
			->executeStatement();
	}

	public function delete(string $userId, int $fileId): void {
		$qb = $this->db->getQueryBuilder();
		$qb->delete(self::TABLE)
			->where($qb->expr()->eq('user', $qb->createNamedParameter($userId)))
			->andWhere($qb->expr()->eq('file_id', $qb->createNamedParameter($fileId, IQueryBuilder::PARAM_INT)))
			->executeStatement();
	}

	public function deleteUser(string $userId): void {
		$qb = $this->db->getQueryBuilder();
		$qb->delete(self::TABLE)
			->where($qb->expr()->eq('user', $qb->createNamedParameter($userId)))
			->executeStatement();
	}

	private static function typed(array $row): array {
		$added = is_null($row['added']) ? null : json_decode((string) $row['added'], true);
		return [
			'file_id' => (int) $row['file_id'],
			'place' => $row['place'],
			'sidecar_id' => is_null($row['sidecar_id']) ? null : (int) $row['sidecar_id'],
			'created' => in_array($row['created'], [true, 1, '1', 't', 'true'], true),
			'added' => is_array($added) ? $added + ['regions' => [], 'names' => []] : ['regions' => [], 'names' => []],
			'hash' => $row['hash'],
			'error' => $row['error'],
			'sizes' => self::sizesOf($row['sizes'] ?? null),
			'updated_at' => (int) $row['updated_at'],
		];
	}

	/** @return int[] */
	private static function sizesOf($json): array {
		$sizes = is_null($json) ? null : json_decode((string) $json, true);
		return is_array($sizes) ? array_values(array_map('intval', $sizes)) : [];
	}
}
