<?php

declare(strict_types=1);

namespace OCA\FaceRecognition\Migration;

use Closure;

use OCP\DB\ISchemaWrapper;
use OCP\Migration\IOutput;
use OCP\Migration\SimpleMigrationStep;

/**
 * What the faces the user puts on a photo by hand need.
 *
 * is_manual tells them apart from the ones the analysis found, so that
 * processing the file again does not replace them: nothing would produce them
 * a second time. It is nullable, and null means the same as false, which is
 * what every face that existed before is.
 *
 * manual_state keeps how the search for a face in a marked region ended, and
 * is null for every face that is no such marking. box_adjusted says that the
 * search put the box somewhere else than where it was drawn.
 *
 * facerecog_manual_regions holds the regions of a photo the user asked to be
 * searched for faces again. The background job searches them, like everything
 * that runs the model, so they wait there until its next run, and keep what
 * that run found. The user, model and file of a region are the ones of its
 * image, as for a face.
 */
class Version0996Date20261216000000 extends SimpleMigrationStep {

	/**
	 * @param IOutput $output
	 * @param Closure $schemaClosure The `\Closure` returns a `ISchemaWrapper`
	 * @param array $options
	 * @return null|ISchemaWrapper
	 */
	public function changeSchema(IOutput $output, Closure $schemaClosure, array $options): ?ISchemaWrapper {
		/** @var ISchemaWrapper $schema */
		$schema = $schemaClosure();

		$table = $schema->getTable('facerecog_faces');
		if (!$table->hasColumn('is_manual')) {
			$table->addColumn('is_manual', 'boolean', [
				'notnull' => false,
				'default' => false,
			]);
		}
		if (!$table->hasColumn('manual_state')) {
			$table->addColumn('manual_state', 'string', [
				'notnull' => false,
				'length' => 16,
				'default' => null,
			]);
		}
		if (!$table->hasColumn('box_adjusted')) {
			$table->addColumn('box_adjusted', 'boolean', [
				'notnull' => false,
				'default' => false,
			]);
		}

		if (!$schema->hasTable('facerecog_manual_regions')) {
			$table = $schema->createTable('facerecog_manual_regions');
			$table->addColumn('id', 'bigint', [
				'autoincrement' => true,
				'notnull' => true,
				'length' => 8,
			]);
			$table->addColumn('image', 'bigint', [
				'notnull' => true,
				'length' => 8,
			]);
			foreach (['x', 'y', 'width', 'height'] as $column) {
				$table->addColumn($column, 'integer', [
					'notnull' => true,
					'length' => 4,
				]);
			}
			$table->addColumn('state', 'string', [
				'notnull' => true,
				'length' => 16,
				'default' => 'pending',
			]);
			foreach (['found_count', 'too_small_count', 'low_confidence_count'] as $column) {
				$table->addColumn($column, 'integer', [
					'notnull' => true,
					'length' => 4,
					'default' => 0,
				]);
			}
			$table->addColumn('error', 'string', [
				'notnull' => false,
				'length' => 1024,
			]);
			$table->addColumn('creation_time', 'datetime', [
				'notnull' => true,
			]);
			$table->addColumn('processed_time', 'datetime', [
				'notnull' => false,
			]);
			$table->setPrimaryKey(['id']);
			// The background job looks for the pending ones, and the dialog
			// of a photo for the ones of a single image.
			$table->addIndex(['state'], 'manual_regions_state_idx');
			$table->addIndex(['image'], 'manual_regions_image_idx');
		}

		return $schema;
	}
}
