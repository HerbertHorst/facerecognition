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

use OCP\AppFramework\Utility\ITimeFactory;
use OCP\DB\QueryBuilder\IQueryBuilder;
use OCP\Files\File;
use OCP\Files\IRootFolder;
use OCP\Files\NotFoundException;
use OCP\IConfig;
use OCP\IDBConnection;

use OCA\FaceRecognition\Db\ImportMapper;
use OCA\FaceRecognition\Db\PersonMapper;
use OCA\FaceRecognition\Db\WaitlistMapper;
use OCA\FaceRecognition\Db\XmpMapper;
use OCA\FaceRecognition\Helper\Decision;
use OCA\FaceRecognition\Helper\ImageMeta;

/**
 * Reads a backup, says what of it fits, and puts it on the waitlist, from
 * where the background job applies it (see WaitlistService).
 *
 * Persons are matched by name: a person of the backup is the person of the
 * same name here, or a new one. The user can give a person of the backup
 * another name of this account, or leave it out.
 */
class ImportService {

	public const SCOPE_MANUAL = 'manual';
	public const SCOPE_ALL = 'all';

	/** Biggest backup that is read, in bytes */
	public const MAX_SIZE = 256 * 1024 * 1024;

	/** @var IDBConnection */
	private $db;

	/** @var IRootFolder */
	private $rootFolder;

	/** @var IConfig */
	private $config;

	/** @var ITimeFactory */
	private $timeFactory;

	/** @var WaitlistMapper */
	private $waitlistMapper;

	/** @var ImportMapper */
	private $importMapper;

	/** @var PersonMapper */
	private $personMapper;

	/** @var SettingsService */
	private $settingsService;

	/** @var XmpMapper */
	private $xmpMapper;

	public function __construct(IDBConnection   $db,
	                            IRootFolder     $rootFolder,
	                            IConfig         $config,
	                            ITimeFactory    $timeFactory,
	                            WaitlistMapper  $waitlistMapper,
	                            ImportMapper    $importMapper,
	                            PersonMapper    $personMapper,
	                            SettingsService $settingsService,
	                            XmpMapper       $xmpMapper)
	{
		$this->db              = $db;
		$this->rootFolder      = $rootFolder;
		$this->config          = $config;
		$this->timeFactory     = $timeFactory;
		$this->waitlistMapper  = $waitlistMapper;
		$this->importMapper    = $importMapper;
		$this->personMapper    = $personMapper;
		$this->settingsService = $settingsService;
		$this->xmpMapper       = $xmpMapper;
	}

	/**
	 * Reads a backup from the files of the user.
	 *
	 * @throws \InvalidArgumentException when it is no backup
	 */
	public function readFile(string $userId, string $path): array {
		try {
			$file = $this->rootFolder->getUserFolder($userId)->get($path);
		} catch (NotFoundException $e) {
			throw new \InvalidArgumentException('The file is not there');
		}
		if (!($file instanceof File)) {
			throw new \InvalidArgumentException('That is no file');
		}
		if ($file->getSize() > self::MAX_SIZE) {
			throw new \InvalidArgumentException('The file is too big for a backup');
		}
		return $this->parse($file->getContent());
	}

	/**
	 * Reads a backup. The entries that make no sense are left out and
	 * counted.
	 *
	 * @return array{header: array, entries: array, invalid: int}
	 * @throws \InvalidArgumentException when it is no backup
	 */
	public function parse(string $content): array {
		$document = json_decode($content, true);
		if (!is_array($document) || ($document['format'] ?? null) !== BackupService::FORMAT) {
			throw new \InvalidArgumentException('This is no backup of Face Recognition');
		}
		if (!is_int($document['version'] ?? null) || $document['version'] > BackupService::VERSION) {
			throw new \InvalidArgumentException('This backup was written by a newer version of Face Recognition');
		}
		if (!is_array($document['entries'] ?? null)) {
			throw new \InvalidArgumentException('This backup has no entries');
		}

		$entries = [];
		$invalid = 0;
		foreach ($document['entries'] as $entry) {
			$valid = is_array($entry) ? self::validEntry($entry) : null;
			if (is_null($valid)) {
				$invalid++;
			} else {
				$entries[] = $valid;
			}
		}

		$header = $document;
		unset($header['entries']);
		return ['header' => $header, 'entries' => $entries, 'invalid' => $invalid];
	}

	/**
	 * The entry, cleaned up, or null when it makes no sense.
	 */
	public static function validEntry(array $entry): ?array {
		$decision = $entry['decision'] ?? null;
		if (!in_array($decision, Decision::ALL, true)) {
			return null;
		}

		$person = $entry['person'] ?? null;
		if (!is_null($person)) {
			if (!is_string($person) || trim($person) === '' || mb_strlen(trim($person)) > 256) {
				return null;
			}
			$person = trim($person);
		}
		if (in_array($decision, [Decision::NAMED], true) && is_null($person)) {
			return null;
		}
		if ($decision === Decision::DETACHED) {
			$person = null;
		}

		$group = $entry['group'] ?? '';
		if (!is_string($group) || strlen($group) > 60) {
			return null;
		}

		$file = $entry['file'] ?? null;
		if (!is_array($file)) {
			return null;
		}
		$fileId = $file['id'] ?? null;
		$path = $file['path'] ?? null;
		$size = $file['size'] ?? null;
		if ((!is_null($fileId) && !is_int($fileId)) || (!is_null($path) && !is_string($path)) || (!is_null($size) && !is_int($size))) {
			return null;
		}
		if (is_null($fileId) && (is_null($path) || $path === '')) {
			return null;
		}
		if (!is_null($path) && (strpos('/' . $path . '/', '/../') !== false || mb_strlen($path) > 4000)) {
			return null;
		}

		$image = $entry['image'] ?? null;
		if (!is_null($image)) {
			if (!is_array($image) || !is_int($image['width'] ?? null) || !is_int($image['height'] ?? null) ||
			    $image['width'] <= 0 || $image['height'] <= 0 ||
			    !is_int($image['orientation'] ?? null) || $image['orientation'] < 0 || $image['orientation'] > 8 ||
			    !in_array($image['rotated'] ?? null, ['yes', 'no', 'unknown'], true)) {
				return null;
			}
			$image = [
				'width' => $image['width'],
				'height' => $image['height'],
				'orientation' => $image['orientation'],
				'rotated' => $image['rotated'],
			];
		}

		$face = $entry['face'] ?? null;
		if (!is_array($face)) {
			return null;
		}
		$box = [];
		foreach (['x', 'y', 'w', 'h'] as $key) {
			if (array_key_exists($key, $face)) {
				if (!is_int($face[$key]) && !is_float($face[$key])) {
					return null;
				}
				$box[$key] = (float) $face[$key];
			}
		}
		if (count($box) !== 0 && count($box) !== 4) {
			return null;
		}
		if (count($box) === 4 && ($box['w'] <= 0 || $box['h'] <= 0 || $box['w'] > 1 || $box['h'] > 1 ||
		    $box['x'] < 0 || $box['x'] > 1 || $box['y'] < 0 || $box['y'] > 1)) {
			return null;
		}
		$px = $face['px'] ?? null;
		if (!is_null($px)) {
			if (!is_array($px) || count($px) !== 4 || count(array_filter($px, 'is_int')) !== 4 || $px[2] <= 0 || $px[3] <= 0) {
				return null;
			}
			$px = array_values($px);
		}
		if (count($box) === 0 && is_null($px)) {
			return null;
		}
		if (!is_null($image) && count($box) === 0) {
			return null;
		}

		return [
			'decision' => $decision,
			'person' => $person,
			'hidden' => (bool) ($entry['hidden'] ?? false),
			'group' => $group,
			'file' => ['id' => $fileId, 'path' => $path, 'size' => $size],
			'image' => $image,
			'face' => $box + ['px' => $px, 'marking' => (bool) ($face['marking'] ?? false)],
		];
	}

	/**
	 * Whether the backup was written on this server, which is when its file
	 * ids mean something here.
	 */
	public function isSameServer(array $backup): bool {
		$instance = (string) ($backup['header']['instance'] ?? '');
		return $instance !== '' && $instance === (string) $this->config->getSystemValue('instanceid', '');
	}

	/**
	 * What the backup holds and what of it fits, before anything is imported:
	 * persons, entries by class, and how many could be applied now, will
	 * wait, need the user, or will never be applied. That last part is an
	 * estimate: whether a face is at the place is only seen when it is
	 * applied.
	 */
	public function preview(string $userId, array $backup): array {
		$classes = array_fill_keys(Decision::ALL, 0);
		$persons = [];
		foreach ($backup['entries'] as $entry) {
			$classes[$entry['decision']]++;
			if (!is_null($entry['person'])) {
				$name = $entry['person'];
				if (!isset($persons[$name])) {
					$persons[$name] = ['name' => $name, 'entries' => 0, 'manual' => 0, 'exists' => false];
				}
				$persons[$name]['entries']++;
				if (in_array($entry['decision'], Decision::BY_HAND, true)) {
					$persons[$name]['manual']++;
				}
			}
		}
		foreach ($persons as $name => $person) {
			$persons[$name]['exists'] = !is_null($this->personMapper->findByName($userId, (string) $name));
		}
		usort($persons, function (array $a, array $b): int {
			return strcasecmp($a['name'], $b['name']);
		});

		$fit = [
			self::SCOPE_MANUAL => ['ready' => 0, 'waiting' => 0, 'review' => 0, 'unusable' => 0],
			self::SCOPE_ALL => ['ready' => 0, 'waiting' => 0, 'review' => 0, 'unusable' => 0],
		];
		$images = $this->imagesOf($userId, $backup);
		// The photos the app wrote the names into since are the same.
		$sizes = $this->xmpMapper->findSizesByUser($userId);
		foreach ($backup['entries'] as $index => $entry) {
			$image = $images[$index] ?? null;
			$fitOf = self::fitOf($entry, $image, $this->settingsService->getRefinementEnabled(),
				is_null($image) ? [] : ($sizes[(int) $image['file']] ?? []));
			$fit[self::SCOPE_ALL][$fitOf]++;
			if (in_array($entry['decision'], Decision::BY_HAND, true)) {
				$fit[self::SCOPE_MANUAL][$fitOf]++;
			}
		}

		return [
			'created' => $backup['header']['created'] ?? null,
			'user' => $backup['header']['user'] ?? null,
			'sameServer' => $this->isSameServer($backup),
			'entries' => count($backup['entries']),
			'invalid' => $backup['invalid'],
			'classes' => $classes,
			'manual' => $classes[Decision::DETACHED] + $classes[Decision::MANUAL],
			'persons' => array_values($persons),
			// The persons there are, to give a person of the backup to.
			'known' => array_map(function ($person): string {
				return $person->getName();
			}, $this->personMapper->findAll($userId, $this->settingsService->getCurrentFaceModel())),
			'fit' => $fit,
		];
	}

	/**
	 * How an entry would fare against the image of its file: ready, waiting,
	 * review or unusable.
	 */
	public static function fitOf(array $entry, ?array $image, bool $refinementEnabled, array $earlierSizes = []): string {
		if (is_null($image) || !is_null($image['error']) ||
		    !self::truthy($refinementEnabled ? $image['is_refined'] : $image['is_processed']) ||
		    (int) $image['meta_state'] === ImageMeta::STATE_PENDING) {
			return 'waiting';
		}
		$current = ((int) $image['meta_state'] === ImageMeta::STATE_KNOWN) ? ImageMeta::fromImageRow($image) : null;
		$backup = is_null($entry['image']) ? null : new ImageMeta($entry['image']['width'], $entry['image']['height'],
			$entry['file']['size'], $entry['image']['orientation'],
			['yes' => true, 'no' => false][$entry['image']['rotated']] ?? null);
		if (is_null($current) || is_null($backup)) {
			return 'review';
		}
		if (!$backup->sameSize($current)) {
			return 'unusable';
		}
		if (!$backup->sameFile($current, $earlierSizes) || $backup->sameLayout($current) !== true) {
			return 'review';
		}
		return 'ready';
	}

	/**
	 * Puts the backup on the waitlist, in the given scope and with the given
	 * persons. The background job applies it from there.
	 *
	 * @param array<string, array{skip?: bool, to?: string|null}> $persons what to do
	 *  with each person of the backup, by name: leave it out, or give it to
	 *  the person of another name. The others are matched by their name.
	 * @return int the id of the import
	 */
	public function start(string $userId, array $backup, string $scope, array $persons, string $source): int {
		if (!in_array($scope, [self::SCOPE_MANUAL, self::SCOPE_ALL], true)) {
			throw new \InvalidArgumentException('Unknown scope: ' . $scope);
		}

		$now = $this->timeFactory->getTime();
		$sameServer = $this->isSameServer($backup);
		$taken = [];
		$skipped = 0;
		foreach ($backup['entries'] as $entry) {
			if ($scope === self::SCOPE_MANUAL && !in_array($entry['decision'], Decision::BY_HAND, true)) {
				continue;
			}
			if (!is_null($entry['person'])) {
				$choice = $persons[$entry['person']] ?? [];
				if (!empty($choice['skip'])) {
					$skipped++;
					continue;
				}
				$to = isset($choice['to']) ? trim((string) $choice['to']) : '';
				if ($to !== '') {
					$entry['person'] = mb_substr($to, 0, 256);
				}
			}
			$taken[] = $entry;
		}

		$this->db->beginTransaction();
		try {
			$importId = $this->importMapper->create($userId, $source, $scope, count($taken), $skipped, $now);
			$rows = [];
			foreach ($taken as $entry) {
				$rows[] = WaitlistService::fromBackupEntry($entry, $userId, $importId, WaitlistMapper::STATE_NEW, $sameServer, $now);
			}
			foreach ($rows as $row) {
				$this->waitlistMapper->insert($row);
			}
			$this->db->commit();
		} catch (\Throwable $e) {
			$this->db->rollBack();
			throw $e;
		}

		if (empty($taken)) {
			$this->importMapper->finish($importId, $now);
		}
		return $importId;
	}

	/**
	 * The image of the current model of the file of each entry, by the index
	 * of the entry: by the file id when the backup is of this server, and by
	 * the path in the home storage of the user otherwise. An entry whose file
	 * is not found that way has none.
	 *
	 * @return array<int, array<string, mixed>>
	 */
	private function imagesOf(string $userId, array $backup): array {
		$entries = $backup['entries'];
		$fileOf = [];
		if ($this->isSameServer($backup)) {
			foreach ($entries as $index => $entry) {
				if (!is_null($entry['file']['id'])) {
					$fileOf[$index] = $entry['file']['id'];
				}
			}
			// A file id that is gone here (the photo deleted and uploaded
			// again) is looked for by its path, as when it is applied.
			$there = $this->homeFileIdsThere($userId, array_values(array_unique($fileOf)));
			foreach ($fileOf as $index => $fileId) {
				if (!isset($there[$fileId])) {
					unset($fileOf[$index]);
				}
			}
		}

		$missing = [];
		foreach ($entries as $index => $entry) {
			if (!isset($fileOf[$index]) && !is_null($entry['file']['path'])) {
				$missing[$index] = 'files/' . ltrim($entry['file']['path'], '/');
			}
		}
		if (!empty($missing)) {
			$byPath = $this->homeFileIds($userId, array_values(array_unique($missing)));
			foreach ($missing as $index => $path) {
				if (isset($byPath[$path])) {
					$fileOf[$index] = $byPath[$path];
				}
			}
		}

		$rows = [];
		$modelId = $this->settingsService->getCurrentFaceModel();
		$qb = $this->db->getQueryBuilder();
		$qb->select('file', 'is_processed', 'is_refined', 'error', 'meta_state', ...array_values(ImageMeta::IMAGE_COLUMNS))
			->from('facerecog_images')
			->where($qb->expr()->eq('user', $qb->createNamedParameter($userId)))
			->andWhere($qb->expr()->eq('model', $qb->createNamedParameter($modelId, IQueryBuilder::PARAM_INT)))
			->andWhere($qb->expr()->in('file', $qb->createParameter('files')));
		foreach (array_chunk(array_values(array_unique($fileOf)), 1000) as $chunk) {
			$qb->setParameter('files', $chunk, IQueryBuilder::PARAM_INT_ARRAY);
			$result = $qb->executeQuery();
			while ($row = $result->fetch()) {
				$rows[(int) $row['file']] = $row;
			}
			$result->closeCursor();
		}

		$images = [];
		foreach ($fileOf as $index => $fileId) {
			if (isset($rows[$fileId])) {
				$images[$index] = $rows[$fileId];
			}
		}
		return $images;
	}

	/**
	 * The ids of the files at the given paths of the home storage of the
	 * user, by path.
	 *
	 * @param string[] $paths paths in the storage, "files/..."
	 * @return array<string, int>
	 */
	private function homeFileIds(string $userId, array $paths): array {
		$storage = $this->rootFolder->getUserFolder($userId)->getStorage()->getCache()->getNumericStorageId();
		$ids = [];
		foreach (array_chunk($paths, 500) as $chunk) {
			$hashes = array_map('md5', $chunk);
			$qb = $this->db->getQueryBuilder();
			$qb->select('fileid', 'path')
				->from('filecache')
				->where($qb->expr()->eq('storage', $qb->createNamedParameter($storage, IQueryBuilder::PARAM_INT)))
				->andWhere($qb->expr()->in('path_hash', $qb->createNamedParameter($hashes, IQueryBuilder::PARAM_STR_ARRAY)));
			$result = $qb->executeQuery();
			while ($row = $result->fetch()) {
				$ids[(string) $row['path']] = (int) $row['fileid'];
			}
			$result->closeCursor();
		}
		return $ids;
	}

	/**
	 * Which of the given file ids are files in the files of the user (not in
	 * the trash), as a set.
	 *
	 * @param int[] $fileIds
	 * @return array<int, true>
	 */
	private function homeFileIdsThere(string $userId, array $fileIds): array {
		$storage = $this->rootFolder->getUserFolder($userId)->getStorage()->getCache()->getNumericStorageId();
		$there = [];
		foreach (array_chunk($fileIds, 1000) as $chunk) {
			$qb = $this->db->getQueryBuilder();
			$qb->select('fileid')
				->from('filecache')
				->where($qb->expr()->eq('storage', $qb->createNamedParameter($storage, IQueryBuilder::PARAM_INT)))
				->andWhere($qb->expr()->in('fileid', $qb->createNamedParameter($chunk, IQueryBuilder::PARAM_INT_ARRAY)))
				->andWhere($qb->expr()->like('path', $qb->createNamedParameter('files/%')));
			$result = $qb->executeQuery();
			while ($row = $result->fetch()) {
				$there[(int) $row['fileid']] = true;
			}
			$result->closeCursor();
		}
		return $there;
	}

	private static function truthy($value): bool {
		return $value === true || $value === 1 || $value === '1' || $value === 't' || $value === 'true';
	}
}
