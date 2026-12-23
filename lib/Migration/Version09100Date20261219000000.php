<?php

declare(strict_types=1);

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

namespace OCA\FaceRecognition\Migration;

use Closure;

use OCP\DB\ISchemaWrapper;
use OCP\DB\Types;
use OCP\Migration\IOutput;
use OCP\Migration\SimpleMigrationStep;

/**
 * What the app wrote into each photo as XMP, so that it takes out only that
 * again, and writes a photo again only when its names changed.
 */
class Version09100Date20261219000000 extends SimpleMigrationStep {

	public function changeSchema(IOutput $output, Closure $schemaClosure, array $options): ?ISchemaWrapper {
		/** @var ISchemaWrapper $schema */
		$schema = $schemaClosure();

		if (!$schema->hasTable('facerecog_xmp')) {
			$table = $schema->createTable('facerecog_xmp');
			$table->addColumn('id', Types::BIGINT, ['autoincrement' => true, 'notnull' => true]);
			$table->addColumn('user', Types::STRING, ['notnull' => true, 'length' => 64]);
			$table->addColumn('file_id', Types::BIGINT, ['notnull' => true]);
			// sidecar or embedded, or null when nothing of the app is there.
			$table->addColumn('place', Types::STRING, ['notnull' => false, 'length' => 16]);
			// The file id of the sidecar, to follow the photo when it moves.
			$table->addColumn('sidecar_id', Types::BIGINT, ['notnull' => false]);
			// Whether the app made the sidecar or the packet: it goes again
			// when nothing else is in it.
			$table->addColumn('created', Types::BOOLEAN, ['notnull' => false, 'default' => false]);
			// The regions and names the app added, as JSON.
			$table->addColumn('added', Types::TEXT, ['notnull' => false]);
			// What was to be written the last time, to tell a change.
			$table->addColumn('hash', Types::STRING, ['notnull' => false, 'length' => 64]);
			// Why it could not be written, or null.
			$table->addColumn('error', Types::STRING, ['notnull' => false, 'length' => 32]);
			// The sizes in bytes the photo had before the app wrote into it,
			// as JSON: the same picture, only the XMP differed. A backup of
			// one of them still knows the photo. Forgotten when someone else
			// writes the file.
			$table->addColumn('sizes', Types::TEXT, ['notnull' => false]);
			$table->addColumn('updated_at', Types::BIGINT, ['notnull' => true, 'default' => 0]);
			$table->setPrimaryKey(['id']);
			$table->addUniqueIndex(['user', 'file_id'], 'facerecog_xmp_file');
			// A write of the photo by anyone forgets its sizes.
			$table->addIndex(['file_id'], 'facerecog_xmp_fid');
		}

		return $schema;
	}
}
