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

use OCP\App\IAppManager;
use OCP\AppFramework\Utility\ITimeFactory;
use OCP\DB\QueryBuilder\IQueryBuilder;
use OCP\Files\File;
use OCP\Files\Folder;
use OCP\Files\IRootFolder;
use OCP\Files\NotFoundException;
use OCP\IConfig;
use OCP\IDBConnection;

use OCA\FaceRecognition\Db\FaceMapper;
use OCA\FaceRecognition\Helper\Decision;
use OCA\FaceRecognition\Helper\ImageMeta;

/**
 * The backup of the decisions of a user: a JSON file in the files of the
 * user, with one entry per face that carries a decision (see Decision).
 *
 * An entry says what the decision is, which file the face is on, what the
 * picture was like when the face was found, and where the face is on it, as
 * parts of the picture. It carries no descriptor: that is biometric data, and
 * only good for one model.
 *
 * The automatic backup is off unless the user switches it on. It writes only
 * when the decisions changed since the last backup, or when the file of the
 * last backup is gone, and it keeps the last seven of its own files. "Export
 * now" always writes. The backups written before something deletes names (the
 * checkbox of the dialogs, `occ face:reset --backup`) write only when needed,
 * like the automatic one, and are never deleted by it.
 */
class BackupService {

	public const FORMAT = 'nextcloud-facerecognition-decisions';
	public const VERSION = 1;

	/** Folder of the backups, in the files of the user */
	public const FOLDER = 'Face Recognition';

	/** Automatic backups kept */
	public const KEEP_AUTOMATIC = 7;

	public const KIND_EXPORT = 'export';
	public const KIND_AUTOMATIC = 'auto';
	public const KIND_SAFETY = 'safety';

	/** @var IDBConnection */
	private $db;

	/** @var IRootFolder */
	private $rootFolder;

	/** @var IConfig */
	private $config;

	/** @var IAppManager */
	private $appManager;

	/** @var ITimeFactory */
	private $timeFactory;

	/** @var FaceMapper */
	private $faceMapper;

	/** @var SettingsService */
	private $settingsService;

	public function __construct(IDBConnection   $db,
	                            IRootFolder     $rootFolder,
	                            IConfig         $config,
	                            IAppManager     $appManager,
	                            ITimeFactory    $timeFactory,
	                            FaceMapper      $faceMapper,
	                            SettingsService $settingsService)
	{
		$this->db              = $db;
		$this->rootFolder      = $rootFolder;
		$this->config          = $config;
		$this->appManager      = $appManager;
		$this->timeFactory     = $timeFactory;
		$this->faceMapper      = $faceMapper;
		$this->settingsService = $settingsService;
	}

	/**
	 * The backup of the decisions of the user in the current model, or in
	 * the given one, as the document that is written to the file.
	 */
	public function build(string $userId, ?int $modelId = null): array {
		$modelId = $modelId ?? $this->settingsService->getCurrentFaceModel();
		$rows = $this->faceMapper->findDecisionRows($userId, $modelId);
		$paths = $this->pathsOf($userId, array_map(function (array $row): int {
			return (int) $row['file'];
		}, $rows));

		$entries = [];
		foreach ($rows as $row) {
			$entry = self::entryOf($row, $paths[(int) $row['file']] ?? null);
			if (!is_null($entry)) {
				$entries[] = $entry;
			}
		}

		return [
			'format' => self::FORMAT,
			'version' => self::VERSION,
			'instance' => (string) $this->config->getSystemValue('instanceid', ''),
			'user' => $userId,
			'model' => $modelId,
			'created' => date(DATE_ATOM, $this->timeFactory->getTime()),
			'app' => (string) $this->appManager->getAppVersion('facerecognition'),
			'entries' => $entries,
		];
	}

	/**
	 * One entry of the backup, from a row of FaceMapper::findDecisionRows(),
	 * or null when the face carries no decision.
	 */
	public static function entryOf(array $row, ?string $path): ?array {
		$decision = Decision::of($row);
		if (is_null($decision)) {
			return null;
		}

		$meta = ((int) $row['meta_state'] === ImageMeta::STATE_KNOWN) ? ImageMeta::fromRow([
			'width' => $row['image_width'],
			'height' => $row['image_height'],
			'file_size' => $row['file_size'],
			'orientation' => $row['orientation'],
			'rotated' => $row['rotated'],
		]) : null;

		$x = (int) $row['x'];
		$y = (int) $row['y'];
		$width = (int) $row['width'];
		$height = (int) $row['height'];

		$face = is_null($meta) ? [] : $meta->relativeBox($x, $y, $width, $height);
		$face['px'] = [$x, $y, $width, $height];
		$face['marking'] = Decision::isMarkingOnly($row);

		return [
			'decision' => $decision->class,
			'person' => $decision->person,
			'hidden' => $decision->hidden,
			// The faces of one cluster come back in one cluster.
			'group' => is_null($row['cluster']) ? '' : 'c' . $row['cluster'],
			'file' => [
				'id' => (int) $row['file'],
				'path' => $path,
				'size' => is_null($meta) ? null : $meta->fileSize,
			],
			'image' => is_null($meta) ? null : [
				'width' => $meta->width,
				'height' => $meta->height,
				'orientation' => $meta->orientation,
				'rotated' => is_null($meta->rotated) ? 'unknown' : ($meta->rotated ? 'yes' : 'no'),
			],
			'face' => $face,
		];
	}

	/**
	 * What a backup holds, without when it was written: two backups with the
	 * same decisions have the same hash.
	 */
	public static function hashOf(array $document): string {
		$content = $document;
		unset($content['created'], $content['app']);
		return hash('sha256', json_encode($content));
	}

	/**
	 * Writes a backup, always: "Export now".
	 *
	 * @return array{written: bool, path: string, entries: int}
	 */
	public function export(string $userId): array {
		return $this->write($userId, $this->build($userId), self::KIND_EXPORT);
	}

	/**
	 * Writes a backup when the decisions changed since the last one, or when
	 * the file of the last one is gone.
	 *
	 * @param string $kind KIND_AUTOMATIC or KIND_SAFETY
	 * @return array{written: bool, path: string, entries: int}
	 */
	public function backupIfChanged(string $userId, string $kind = self::KIND_SAFETY): array {
		$document = $this->build($userId);
		$last = $this->settingsService->getLastBackup($userId);
		if (!is_null($last) && ($last['hash'] === self::hashOf($document)) && $this->exists($userId, $last['path'])) {
			return ['written' => false, 'path' => $last['path'], 'entries' => count($document['entries'])];
		}
		return $this->write($userId, $document, $kind);
	}

	/**
	 * The automatic backup of one user, as the nightly job runs it.
	 *
	 * @return array{written: bool, path: string, entries: int}|null null when the user does not want it
	 */
	public function runAutomatic(string $userId): ?array {
		if (!$this->settingsService->getUserAutoBackup($userId) ||
		    !$this->settingsService->getUserEnabled($userId)) {
			return null;
		}
		$result = $this->backupIfChanged($userId, self::KIND_AUTOMATIC);
		$this->deleteOldAutomatic($userId);
		return $result;
	}

	/**
	 * Whether the last backup holds what the user has now, and its file is
	 * there.
	 */
	public function isUpToDate(string $userId): bool {
		$last = $this->settingsService->getLastBackup($userId);
		return !is_null($last) && ($last['hash'] === self::hashOf($this->build($userId))) && $this->exists($userId, $last['path']);
	}

	/**
	 * @return array{written: bool, path: string, entries: int}
	 */
	private function write(string $userId, array $document, string $kind): array {
		$folder = $this->backupFolder($userId);
		$name = $this->fileName($userId, $folder, $kind);
		$folder->newFile($name, json_encode($document, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE));

		$path = self::FOLDER . '/' . $name;
		$this->settingsService->setLastBackup($userId, self::hashOf($document), $path, $this->timeFactory->getTime());

		return ['written' => true, 'path' => $path, 'entries' => count($document['entries'])];
	}

	private function backupFolder(string $userId): Folder {
		$userFolder = $this->rootFolder->getUserFolder($userId);
		try {
			$folder = $userFolder->get(self::FOLDER);
			if ($folder instanceof Folder) {
				return $folder;
			}
		} catch (NotFoundException $e) {
		}
		return $userFolder->newFolder(self::FOLDER);
	}

	/**
	 * The name of a new backup: the date and time in the time zone of the
	 * user, and "auto" for the automatic ones, which are the only ones that
	 * are deleted again.
	 */
	private function fileName(string $userId, Folder $folder, string $kind): string {
		$timeZone = $this->config->getUserValue($userId, 'core', 'timezone', '');
		try {
			$zone = new \DateTimeZone($timeZone !== '' ? $timeZone : 'UTC');
		} catch (\Exception $e) {
			$zone = new \DateTimeZone('UTC');
		}
		$date = (new \DateTime('@' . $this->timeFactory->getTime()))->setTimezone($zone)->format('Y-m-d-His');
		$base = 'face-backup-' . ($kind === self::KIND_AUTOMATIC ? 'auto-' : '') . $date;

		$name = $base . '.json';
		for ($i = 2; $folder->nodeExists($name); $i++) {
			$name = $base . '-' . $i . '.json';
		}
		return $name;
	}

	private function deleteOldAutomatic(string $userId): void {
		$folder = $this->backupFolder($userId);
		$automatic = [];
		foreach ($folder->getDirectoryListing() as $node) {
			if ($node instanceof File && preg_match('/^face-backup-auto-\d{4}-\d{2}-\d{2}-\d{6}(-\d+)?\.json$/', $node->getName())) {
				$automatic[] = $node;
			}
		}
		// Newest first, by the id of the file: two backups of the same
		// second have names that do not sort by time.
		usort($automatic, function (File $a, File $b): int {
			return $b->getId() <=> $a->getId();
		});
		foreach (array_slice($automatic, self::KEEP_AUTOMATIC) as $old) {
			$old->delete();
		}
	}

	private function exists(string $userId, string $path): bool {
		try {
			return $this->rootFolder->getUserFolder($userId)->nodeExists($path);
		} catch (\Exception $e) {
			return false;
		}
	}

	/**
	 * Where each file is in the files of the user, relative to them. The
	 * files of the home storage are read from the file cache in one go; the
	 * others (shared, external, group folders) are asked one by one.
	 *
	 * @param int[] $fileIds
	 * @return array<int, string|null> [fileId => path]
	 */
	public function pathsOf(string $userId, array $fileIds): array {
		$fileIds = array_values(array_unique(array_map('intval', $fileIds)));
		if (empty($fileIds)) {
			return [];
		}

		$userFolder = $this->rootFolder->getUserFolder($userId);
		$homeStorage = $userFolder->getStorage()->getCache()->getNumericStorageId();

		$paths = [];
		$qb = $this->db->getQueryBuilder();
		$qb->select('fileid', 'storage', 'path')
			->from('filecache')
			->where($qb->expr()->in('fileid', $qb->createParameter('ids')));
		foreach (array_chunk($fileIds, 1000) as $chunk) {
			$qb->setParameter('ids', $chunk, IQueryBuilder::PARAM_INT_ARRAY);
			$result = $qb->executeQuery();
			while ($row = $result->fetch()) {
				if ((int) $row['storage'] === $homeStorage && strpos((string) $row['path'], 'files/') === 0) {
					$paths[(int) $row['fileid']] = substr((string) $row['path'], strlen('files/'));
				}
			}
			$result->closeCursor();
		}

		foreach ($fileIds as $fileId) {
			if (array_key_exists($fileId, $paths)) {
				continue;
			}
			$nodes = $userFolder->getById($fileId);
			$paths[$fileId] = empty($nodes) ? null : ltrim((string) $userFolder->getRelativePath($nodes[0]->getPath()), '/');
		}

		return $paths;
	}
}
