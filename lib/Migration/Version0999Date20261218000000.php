<?php

declare(strict_types=1);

namespace OCA\FaceRecognition\Migration;

use Closure;

use OCP\DB\ISchemaWrapper;
use OCP\DB\Types;
use OCP\Migration\IOutput;
use OCP\Migration\SimpleMigrationStep;

/**
 * What a backup of the decisions of the user needs.
 *
 * The images keep what the file was like when it was analyzed: its size in
 * bytes, the size of the picture the faces were found on, the EXIF orientation
 * and whether the analysis turned the picture by it. A decision is only ever
 * taken over to the same, unchanged file, and this is what tells.
 *
 * The import waitlist holds the decisions that cannot be applied yet: the ones
 * of an import whose photo is not analyzed yet or is missing, and the ones the
 * app itself puts there before it deletes the faces of a photo that changed,
 * was deleted or cannot be reached. The imports table keeps each import and
 * its counts, and the groups table which cluster an import created for each
 * group of the backup, so that the faces of one group end in one cluster.
 *
 * The hints are what an import left on the unnamed clusters it took faces
 * from: "35 faces of this cluster were Anna according to the backup".
 */
class Version0999Date20261218000000 extends SimpleMigrationStep {

	public function changeSchema(IOutput $output, Closure $schemaClosure, array $options): ?ISchemaWrapper {
		/** @var ISchemaWrapper $schema */
		$schema = $schemaClosure();

		$images = $schema->getTable('facerecog_images');
		if (!$images->hasColumn('meta_state')) {
			// 0: not measured yet, 1: known, 2: unknown, 3: the file changed
			// since. A new row is not measured: the analysis measures it.
			$images->addColumn('meta_state', Types::SMALLINT, [
				'notnull' => true,
				'default' => 0,
			]);
			$images->addColumn('meta_width', Types::INTEGER, ['notnull' => false]);
			$images->addColumn('meta_height', Types::INTEGER, ['notnull' => false]);
			$images->addColumn('meta_file_size', Types::BIGINT, ['notnull' => false]);
			$images->addColumn('meta_orientation', Types::SMALLINT, ['notnull' => false]);
			// 1: the faces are on the picture turned by the orientation, 0: on
			// the picture as stored, null: nobody can tell any more.
			$images->addColumn('meta_rotated', Types::SMALLINT, ['notnull' => false]);
		}

		if (!$schema->hasTable('facerecog_imports')) {
			$table = $schema->createTable('facerecog_imports');
			$table->addColumn('id', Types::INTEGER, ['autoincrement' => true, 'notnull' => true, 'length' => 4]);
			$table->addColumn('user', Types::STRING, ['notnull' => true, 'length' => 64]);
			$table->addColumn('created_at', Types::BIGINT, ['notnull' => true]);
			$table->addColumn('finished_at', Types::BIGINT, ['notnull' => false]);
			$table->addColumn('source', Types::STRING, ['notnull' => true, 'length' => 4000]);
			$table->addColumn('scope', Types::STRING, ['notnull' => true, 'length' => 16]);
			// The entries of the file in the chosen scope, and what became of
			// the ones that are no longer on the waitlist. The rest is counted
			// from the waitlist itself.
			$table->addColumn('total', Types::INTEGER, ['notnull' => true, 'default' => 0]);
			$table->addColumn('applied', Types::INTEGER, ['notnull' => true, 'default' => 0]);
			$table->addColumn('already', Types::INTEGER, ['notnull' => true, 'default' => 0]);
			$table->addColumn('skipped', Types::INTEGER, ['notnull' => true, 'default' => 0]);
			$table->setPrimaryKey(['id']);
			$table->addIndex(['user'], 'facerecog_imports_user');
		}

		if (!$schema->hasTable('facerecog_waitlist')) {
			$table = $schema->createTable('facerecog_waitlist');
			$table->addColumn('id', Types::BIGINT, ['autoincrement' => true, 'notnull' => true]);
			$table->addColumn('user', Types::STRING, ['notnull' => true, 'length' => 64]);
			// The import, or null when the app put it there itself.
			$table->addColumn('import_id', Types::INTEGER, ['notnull' => false]);
			$table->addColumn('state', Types::STRING, ['notnull' => true, 'length' => 16]);
			$table->addColumn('decision', Types::STRING, ['notnull' => true, 'length' => 16]);
			$table->addColumn('person', Types::STRING, ['notnull' => false, 'length' => 256]);
			$table->addColumn('hidden', Types::BOOLEAN, ['notnull' => false, 'default' => false]);
			$table->addColumn('group_key', Types::STRING, ['notnull' => true, 'length' => 64]);
			$table->addColumn('file_id', Types::BIGINT, ['notnull' => false]);
			$table->addColumn('path', Types::STRING, ['notnull' => false, 'length' => 4000]);
			$table->addColumn('file_size', Types::BIGINT, ['notnull' => false]);
			$table->addColumn('width', Types::INTEGER, ['notnull' => false]);
			$table->addColumn('height', Types::INTEGER, ['notnull' => false]);
			$table->addColumn('orientation', Types::SMALLINT, ['notnull' => false]);
			$table->addColumn('rotated', Types::SMALLINT, ['notnull' => false]);
			$table->addColumn('meta_known', Types::BOOLEAN, ['notnull' => false, 'default' => false]);
			// The box of the face, as parts of the picture, from 0 to 1 (the
			// center, the width and the height, as XMP has it), when the size
			// of the picture is known.
			$table->addColumn('box_x', Types::FLOAT, ['notnull' => false]);
			$table->addColumn('box_y', Types::FLOAT, ['notnull' => false]);
			$table->addColumn('box_w', Types::FLOAT, ['notnull' => false]);
			$table->addColumn('box_h', Types::FLOAT, ['notnull' => false]);
			// And in pixels, as it was stored, whatever is known.
			$table->addColumn('px_x', Types::INTEGER, ['notnull' => false]);
			$table->addColumn('px_y', Types::INTEGER, ['notnull' => false]);
			$table->addColumn('px_w', Types::INTEGER, ['notnull' => false]);
			$table->addColumn('px_h', Types::INTEGER, ['notnull' => false]);
			$table->addColumn('marking', Types::BOOLEAN, ['notnull' => false, 'default' => false]);
			// The faces that may be the one, for the user to choose from, and
			// the face of a conflict.
			$table->addColumn('candidates', Types::STRING, ['notnull' => false, 'length' => 255]);
			$table->addColumn('created_at', Types::BIGINT, ['notnull' => true]);
			$table->addColumn('updated_at', Types::BIGINT, ['notnull' => true]);
			$table->addColumn('kept_at', Types::BIGINT, ['notnull' => false]);
			$table->setPrimaryKey(['id']);
			$table->addIndex(['user', 'state'], 'facerecog_waitlist_state');
			$table->addIndex(['file_id'], 'facerecog_waitlist_file');
			$table->addIndex(['import_id'], 'facerecog_waitlist_import');
		}

		if (!$schema->hasTable('facerecog_import_groups')) {
			$table = $schema->createTable('facerecog_import_groups');
			$table->addColumn('id', Types::INTEGER, ['autoincrement' => true, 'notnull' => true, 'length' => 4]);
			$table->addColumn('user', Types::STRING, ['notnull' => true, 'length' => 64]);
			// The import, or 0 for what the app put on the waitlist itself.
			$table->addColumn('import_id', Types::INTEGER, ['notnull' => true]);
			$table->addColumn('group_key', Types::STRING, ['notnull' => true, 'length' => 64]);
			$table->addColumn('model', Types::INTEGER, ['notnull' => true]);
			$table->addColumn('cluster', Types::INTEGER, ['notnull' => true]);
			$table->setPrimaryKey(['id']);
			$table->addIndex(['user', 'import_id', 'group_key'], 'facerecog_igroups_key');
		}

		if (!$schema->hasTable('facerecog_cluster_hints')) {
			$table = $schema->createTable('facerecog_cluster_hints');
			$table->addColumn('id', Types::INTEGER, ['autoincrement' => true, 'notnull' => true, 'length' => 4]);
			$table->addColumn('user', Types::STRING, ['notnull' => true, 'length' => 64]);
			$table->addColumn('cluster', Types::INTEGER, ['notnull' => true]);
			$table->addColumn('person', Types::STRING, ['notnull' => true, 'length' => 256]);
			$table->addColumn('faces', Types::INTEGER, ['notnull' => true, 'default' => 0]);
			$table->setPrimaryKey(['id']);
			$table->addIndex(['user', 'cluster'], 'facerecog_hints_cluster');
		}

		return $schema;
	}
}
