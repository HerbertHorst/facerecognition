<?php

declare(strict_types=1);

namespace OCA\FaceRecognition\Migration;

use Closure;

use OCP\DB\ISchemaWrapper;
use OCP\DB\QueryBuilder\IQueryBuilder;
use OCP\IDBConnection;
use OCP\Migration\IOutput;
use OCP\Migration\SimpleMigrationStep;

/**
 * Marks the faces the user took out of a person.
 *
 * Until now such a face was only not groupable, and nothing told it apart from
 * a face the analysis found and nobody touched once the face was refound by a
 * new analysis. From now on taking a face out marks it manual, which keeps it
 * when the photo is analyzed again, and detached when it was given to nobody.
 *
 * The faces already taken out are found by what only taking out leaves behind:
 * a face that is not groupable and not manual. If its cluster has a person, the
 * user moved it there and it becomes manual; otherwise it was given to nobody,
 * and it becomes manual and detached.
 */
class Version0998Date20261217000000 extends SimpleMigrationStep {

	/** @var IDBConnection */
	private $db;

	public function __construct(IDBConnection $db) {
		$this->db = $db;
	}

	public function changeSchema(IOutput $output, Closure $schemaClosure, array $options): ?ISchemaWrapper {
		/** @var ISchemaWrapper $schema */
		$schema = $schemaClosure();

		$table = $schema->getTable('facerecog_faces');
		if ($table->hasColumn('is_detached')) {
			return null;
		}
		$table->addColumn('is_detached', 'boolean', [
			'notnull' => false,
			'default' => false,
		]);

		return $schema;
	}

	public function postSchemaChange(IOutput $output, Closure $schemaClosure, array $options): void {
		$takenOut = $this->findTakenOutFaces();
		if (empty($takenOut)) {
			return;
		}

		$moved = [];
		$detached = [];
		foreach ($takenOut as $faceId => $hasPerson) {
			if ($hasPerson) {
				$moved[] = $faceId;
			} else {
				$detached[] = $faceId;
			}
		}

		$this->mark($moved, false);
		$this->mark($detached, true);

		$output->info(sprintf('Marked %d faces moved to another person as set by hand, and %d faces taken out of a person as detached',
		                      count($moved), count($detached)));
	}

	/**
	 * @return array<int, bool> [faceId => whether its cluster has a person]
	 */
	private function findTakenOutFaces(): array {
		$qb = $this->db->getQueryBuilder();
		$qb->select('f.id', 'c.person')
			->from('facerecog_faces', 'f')
			->leftJoin('f', 'facerecog_clusters', 'c', $qb->expr()->eq('f.cluster', 'c.id'))
			->where($qb->expr()->eq('f.is_groupable', $qb->createNamedParameter(false, IQueryBuilder::PARAM_BOOL)))
			->andWhere($qb->expr()->orX(
				$qb->expr()->isNull('f.is_manual'),
				$qb->expr()->eq('f.is_manual', $qb->createNamedParameter(false, IQueryBuilder::PARAM_BOOL))
			));

		$faces = [];
		$result = $qb->executeQuery();
		while ($row = $result->fetch()) {
			$faces[(int) $row['id']] = !is_null($row['person']);
		}
		$result->closeCursor();

		return $faces;
	}

	/**
	 * @param int[] $faceIds
	 */
	private function mark(array $faceIds, bool $detached): void {
		$qb = $this->db->getQueryBuilder();
		$qb->update('facerecog_faces')
			->set('is_manual', $qb->createNamedParameter(true, IQueryBuilder::PARAM_BOOL))
			->set('is_detached', $qb->createNamedParameter($detached, IQueryBuilder::PARAM_BOOL))
			->where($qb->expr()->in('id', $qb->createParameter('ids')));

		foreach (array_chunk($faceIds, 1000) as $chunk) {
			$qb->setParameter('ids', $chunk, IQueryBuilder::PARAM_INT_ARRAY);
			$qb->executeStatement();
		}
	}
}
