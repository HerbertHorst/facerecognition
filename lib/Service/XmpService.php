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
use OCP\Files\File;
use OCP\Files\Folder;
use Psr\Log\LoggerInterface;

use OCA\FaceRecognition\Db\FaceMapper;
use OCA\FaceRecognition\Db\ImageMapper;
use OCA\FaceRecognition\Db\WaitlistMapper;
use OCA\FaceRecognition\Db\XmpMapper;
use OCA\FaceRecognition\Helper\ImageMeta;
use OCA\FaceRecognition\Helper\JpegXmp;
use OCA\FaceRecognition\Helper\XmpRegions;

/**
 * Writes the named faces into the photos of a user as XMP, when the user
 * asked for it: into a sidecar next to the photo (photo.jpg.xmp), or into the
 * JPEG file itself. Others get a sidecar either way.
 *
 * Only the faces of persons that are named and not hidden are written, only
 * into the own files of the user, and only where it is known what picture
 * the faces were found on and how it lay. The background job keeps the files
 * in step with the names, a few at a time: what the app added and is not to
 * be there any more is taken out again, and what others wrote stays.
 *
 * Writing into the JPEG makes a new version of the file, with the same
 * picture: the listener of writes is told so (isOwnWrite()), and the photo
 * is not analyzed again. Its new size in bytes is what is known of it from
 * then on.
 */
class XmpService {

	public const PLACE_SIDECAR = 'sidecar';
	public const PLACE_EMBEDDED = 'embedded';

	public const SIDECAR_SUFFIX = '.xmp';

	/** Why a photo was not written */
	public const ERROR_MISSING = 'missing';
	public const ERROR_NOT_OWN = 'not_own';
	public const ERROR_SIZE = 'size';
	public const ERROR_UNREADABLE = 'unreadable';
	public const ERROR_OTHER_REGIONS = 'other_regions';
	public const ERROR_TOO_BIG = 'too_big';
	public const ERROR_FAILED = 'failed';

	/** How many photos one run writes at most, for each user */
	public const BUDGET = 100;

	/** @var array<int, bool> the files the app writes right now */
	private static $writing = [];

	/** @var SettingsService */
	private $settingsService;

	/** @var FaceMapper */
	private $faceMapper;

	/** @var ImageMapper */
	private $imageMapper;

	/** @var XmpMapper */
	private $xmpMapper;

	/** @var WaitlistMapper */
	private $waitlistMapper;

	/** @var FileService */
	private $fileService;

	/** @var ITimeFactory */
	private $timeFactory;

	/** @var LoggerInterface */
	private $logger;

	public function __construct(SettingsService $settingsService,
	                            FaceMapper      $faceMapper,
	                            ImageMapper     $imageMapper,
	                            XmpMapper       $xmpMapper,
	                            WaitlistMapper  $waitlistMapper,
	                            FileService     $fileService,
	                            ITimeFactory    $timeFactory,
	                            LoggerInterface $logger)
	{
		$this->settingsService = $settingsService;
		$this->faceMapper      = $faceMapper;
		$this->imageMapper     = $imageMapper;
		$this->xmpMapper       = $xmpMapper;
		$this->waitlistMapper  = $waitlistMapper;
		$this->fileService     = $fileService;
		$this->timeFactory     = $timeFactory;
		$this->logger          = $logger;
	}

	/**
	 * Whether the app is writing the file right now: its new version is the
	 * same picture.
	 */
	public static function isOwnWrite(int $fileId): bool {
		return isset(self::$writing[$fileId]);
	}

	/**
	 * What is to be written into each photo of the user, by file id, and the
	 * photos with names that are not written: the ones whose analysis is not
	 * through yet ("later"), and the ones where it cannot be told how the
	 * picture lay ("unknown").
	 *
	 * @return array{files: array<int, array{faces: array, size: array{w: int, h: int}, hash: string}>, later: int[], unknown: int[]}
	 */
	public function wanted(string $userId): array {
		$files = [];
		$later = [];
		$unknown = [];
		$rows = $this->faceMapper->findNamedFaceRows($userId, $this->settingsService->getCurrentFaceModel());
		foreach ($rows as $row) {
			$fileId = (int) $row['file'];
			if ((int) $row['meta_state'] !== ImageMeta::STATE_KNOWN) {
				if ((int) $row['meta_state'] === ImageMeta::STATE_UNKNOWN) {
					$unknown[$fileId] = true;
				} else {
					// Analyzed or measured again soon.
					$later[$fileId] = true;
				}
				continue;
			}
			$meta = ImageMeta::fromRow([
				'width' => $row['image_width'],
				'height' => $row['image_height'],
				'file_size' => $row['file_size'],
				'orientation' => $row['orientation'],
				'rotated' => $row['rotated'],
			]);
			$size = is_null($meta) ? null : XmpRegions::storedSize($meta);
			if (is_null($size)) {
				$unknown[$fileId] = true;
				continue;
			}
			$area = XmpRegions::storedArea($meta, (int) $row['x'], (int) $row['y'], (int) $row['width'], (int) $row['height']);
			if (is_null($area)) {
				continue;
			}
			$files[$fileId] = $files[$fileId] ?? ['faces' => [], 'size' => $size];
			$files[$fileId]['faces'][] = ['name' => (string) $row['person'], 'area' => $area];
		}
		foreach ($files as $fileId => $file) {
			usort($file['faces'], function (array $a, array $b): int {
				return [$a['area']['x'], $a['area']['y'], $a['name']] <=> [$b['area']['x'], $b['area']['y'], $b['name']];
			});
			$file['hash'] = sha1(json_encode([$file['faces'], $file['size']]));
			$files[$fileId] = $file;
		}
		return ['files' => $files, 'later' => array_keys($later), 'unknown' => array_keys(array_diff_key($unknown, $files))];
	}

	/**
	 * What the photos of the user hold and are to hold, for the settings.
	 *
	 * @return array{mode: string, written: int, waiting: int, later: int, unknown: int, failed: array<string, int>, stuck: array<string, int>, removing: int}
	 *  failed: the photos that could not be written, by why; stuck: the
	 *  ones the names could not be taken out of
	 */
	public function status(string $userId): array {
		$mode = $this->settingsService->getUserXmp($userId);
		$rows = $this->rowsOf($userId);
		$status = ['mode' => $mode, 'written' => 0, 'waiting' => 0, 'later' => 0, 'unknown' => 0, 'failed' => [], 'stuck' => [], 'removing' => 0];
		foreach ($rows as $row) {
			if (!is_null($row['error'])) {
				// What could not be written, or not be taken out.
				$kind = self::isStuck($row) ? 'stuck' : 'failed';
				$status[$kind][$row['error']] = ($status[$kind][$row['error']] ?? 0) + 1;
			} elseif (!self::holdsNothing($row)) {
				$status['written']++;
			}
		}
		if ($mode === SettingsService::XMP_REMOVE) {
			$status['removing'] = self::countHolding($rows, false);
		}
		if ($mode === SettingsService::XMP_SIDECAR || $mode === SettingsService::XMP_EMBEDDED) {
			$wanted = $this->wanted($userId);
			foreach ($wanted['files'] as $fileId => $file) {
				$row = $rows[$fileId] ?? null;
				if (($row['hash'] ?? null) !== self::hashOf($file, $mode) && ($row['error'] ?? null) !== self::ERROR_FAILED) {
					// Counted once: what failed for a moment is told as such.
					$status['waiting']++;
				}
			}
			// With the photos that hold names and are analyzed again.
			$later = array_flip($wanted['later']);
			foreach (array_keys($this->leave($userId, $wanted)) as $fileId) {
				if (!isset($wanted['files'][$fileId]) && !self::holdsNothing($rows[$fileId] ?? null)) {
					$later[$fileId] = true;
				}
			}
			$status['later'] = count(array_diff_key($later, array_flip($wanted['unknown'])));
			$status['unknown'] = count($wanted['unknown']);
		}
		return $status;
	}

	/**
	 * How many photos of the user hold something the app wrote.
	 */
	public function holding(string $userId): int {
		return self::countHolding($this->xmpMapper->findByUser($userId), true);
	}

	/**
	 * The user changed the setting: what could not be taken out of the
	 * photos as they were is tried again, they may have been fixed.
	 */
	public function retry(string $userId): void {
		$this->xmpMapper->clearStuck($userId, self::ERROR_FAILED);
	}

	private static function countHolding(array $rows, bool $withStuck): int {
		return count(array_filter($rows, function (array $row) use ($withStuck): bool {
			return !self::holdsNothing($row) && ($withStuck || !self::isStuck($row));
		}));
	}

	/**
	 * Whether what the app wrote into the photo could not be taken out, for
	 * a reason that stays as long as the file does: it is not tried again
	 * by itself, until the user changes the setting.
	 */
	private static function isStuck(array $row): bool {
		return !is_null($row['error']) && is_null($row['hash']) && $row['error'] !== self::ERROR_FAILED;
	}

	/**
	 * Brings the photos of the user in step with the names, a few at a time.
	 *
	 * @return array{written: int, removed: int, failed: int, left: bool} what
	 *  it did, and whether there is more to do
	 */
	public function run(string $userId, int $budget = self::BUDGET): array {
		$done = ['written' => 0, 'removed' => 0, 'failed' => 0, 'left' => false];
		$mode = $this->settingsService->getUserXmp($userId);
		if ($mode === SettingsService::XMP_OFF) {
			return $done;
		}
		$rows = $this->rowsOf($userId);
		$wanted = ['files' => [], 'later' => [], 'unknown' => []];
		$leave = [];
		$scanned = true;
		if ($mode !== SettingsService::XMP_REMOVE) {
			$wanted = $this->wanted($userId);
			$leave = $this->leave($userId, $wanted);
			// Until the current model found all the photos, the ones it
			// does not know yet are left too: right after a switch of the
			// model, that is all of them.
			$scanned = $this->settingsService->getUserFullScanDone($userId);
		}

		$fileIds = array_unique(array_merge(array_keys($wanted['files']), array_keys($rows)));
		sort($fileIds);
		foreach ($fileIds as $fileId) {
			$want = $wanted['files'][$fileId] ?? null;
			$row = $rows[$fileId] ?? null;
			if (is_null($want)) {
				if (isset($leave[$fileId]) || !$scanned) {
					// What the photo holds stays until it is analyzed.
					continue;
				}
				if (self::holdsNothing($row)) {
					if (empty($row['sizes'])) {
						$this->xmpMapper->delete($userId, $fileId);
					}
					continue;
				}
				if (self::isStuck($row)) {
					continue;
				}
				if ($budget-- <= 0) {
					$done['left'] = true;
					break;
				}
				try {
					$this->forget($userId, $fileId, self::withSize($row['sizes'], $this->takeOut($userId, $fileId, $row)));
					$done['removed']++;
				} catch (\Throwable $e) {
					$this->fail($userId, $fileId, $row, null, $e);
					$done['failed']++;
				}
				continue;
			}
			$hash = self::hashOf($want, $mode);
			if (!is_null($row) && $row['hash'] === $hash) {
				continue;
			}
			if ($budget-- <= 0) {
				$done['left'] = true;
				break;
			}
			if ($this->write($userId, $fileId, $want, $row, $mode, $hash)) {
				$done['written']++;
			} else {
				$done['failed']++;
			}
		}

		if ($mode === SettingsService::XMP_REMOVE && !$done['left'] &&
		    self::countHolding($this->xmpMapper->findByUser($userId), false) === 0) {
			// All of it is out again, but for what could not be taken out:
			// that is told in the settings, and tried again when the user
			// asks for it.
			$this->settingsService->setUserXmp($userId, SettingsService::XMP_OFF);
		}
		return $done;
	}

	/**
	 * The photos that are left as they are, by file id: the ones whose
	 * analysis is not through yet, the ones where it cannot be told how the
	 * picture lay, and the ones with names on the waitlist. A photo that is
	 * analyzed again has no faces until then, and its names wait on the
	 * waitlist where it changed, for the user to look at them: the names it
	 * holds stay until it is clear what it shows.
	 *
	 * @return array<int, int>
	 */
	private function leave(string $userId, array $wanted): array {
		$unsettled = $this->imageMapper->findUnsettledFiles($userId, $this->settingsService->getCurrentFaceModel());
		$pending = $this->waitlistMapper->findFilesWithPendingNames($userId);
		return array_flip(array_merge($wanted['later'], $wanted['unknown'], $unsettled, $pending));
	}

	/**
	 * What the app wrote into each photo of the user. A photo whose sidecar
	 * is not next to it any more, because the photo or a folder above it was
	 * moved or renamed, is written again: its sidecar goes along.
	 */
	private function rowsOf(string $userId): array {
		$rows = $this->xmpMapper->findByUser($userId);
		foreach ($this->xmpMapper->findMovedSidecars($userId) as $fileId) {
			if (isset($rows[$fileId])) {
				$rows[$fileId]['hash'] = null;
			}
		}
		return $rows;
	}

	/**
	 * The photo holds nothing of the app any more. What sizes it had before
	 * the app wrote into it are kept: a backup of one of them knows it.
	 *
	 * @param int[] $sizes
	 */
	private function forget(string $userId, int $fileId, array $sizes): void {
		if (empty($sizes)) {
			$this->xmpMapper->delete($userId, $fileId);
			return;
		}
		$this->xmpMapper->save($userId, $fileId, [
			'place' => null, 'sidecar_id' => null, 'created' => false,
			'added' => ['regions' => [], 'names' => []],
			'hash' => null, 'error' => null, 'sizes' => $sizes,
		], $this->timeFactory->getTime());
	}

	/** How many earlier sizes of a photo are kept at most */
	private const SIZES_KEPT = 20;

	/**
	 * @param int[] $sizes
	 * @return int[] with the size the photo had before the app wrote it now
	 */
	private static function withSize(array $sizes, ?int $before): array {
		if (is_null($before) || in_array($before, $sizes, true)) {
			return $sizes;
		}
		$sizes[] = $before;
		return array_slice($sizes, -self::SIZES_KEPT);
	}

	private static function hashOf(array $want, string $mode): string {
		return $want['hash'] . ':' . $mode;
	}

	/** Whether the photo holds nothing of the app, as far as the app knows */
	private static function holdsNothing(?array $row): bool {
		return is_null($row) || is_null($row['place']) ||
			(count($row['added']['regions']) === 0 && count($row['added']['names']) === 0 && !$row['created']);
	}

	/**
	 * Writes one photo, and says what it holds now.
	 */
	private function write(string $userId, int $fileId, array $want, ?array $row, string $mode, string $hash): bool {
		$node = $this->fileService->getFileById($fileId, $userId);
		if (!($node instanceof File)) {
			$this->keep($userId, $fileId, $row, $hash, self::ERROR_MISSING);
			return false;
		}
		if (!$this->fileService->isUserFile($node)) {
			// Shared with the user, or on a storage of others: not theirs.
			$this->keep($userId, $fileId, $row, $hash, self::ERROR_NOT_OWN);
			return false;
		}
		$stored = $this->storedSizeOf($node);
		if (!is_null($stored) && ($stored['w'] !== $want['size']['w'] || $stored['h'] !== $want['size']['h'])) {
			// Not the picture the faces were found on.
			$this->keep($userId, $fileId, $row, $hash, self::ERROR_SIZE);
			return false;
		}
		$place = ($mode === SettingsService::XMP_EMBEDDED && $node->getMimeType() === 'image/jpeg')
			? self::PLACE_EMBEDDED : self::PLACE_SIDECAR;

		try {
			$sizes = $row['sizes'] ?? [];
			if (!is_null($row) && !is_null($row['place']) && $row['place'] !== $place && !self::holdsNothing($row)) {
				// It moves: out of where it was first.
				$sizes = self::withSize($sizes, $this->takeOut($userId, $fileId, $row));
				$row = null;
			}
			$result = ($place === self::PLACE_EMBEDDED)
				? $this->writeEmbedded($node, $want, $row)
				: $this->writeSidecar($userId, $node, $want, $row);
			$sizes = self::withSize($sizes, $result['before'] ?? null);
			unset($result['before']);
			$this->xmpMapper->save($userId, $fileId, $result + ['hash' => $hash, 'error' => null, 'sizes' => $sizes], $this->timeFactory->getTime());
			return true;
		} catch (\Throwable $e) {
			$this->fail($userId, $fileId, $row, $hash, $e);
			return false;
		}
	}

	/**
	 * @return array{place: string, sidecar_id: null, created: bool, added: array, before: int|null}
	 *  with the size the photo had before, when it was written
	 */
	private function writeEmbedded(File $node, array $want, ?array $row): array {
		$mine = (!is_null($row) && $row['place'] === self::PLACE_EMBEDDED) ? $row : null;
		$data = $node->getContent();
		$packet = JpegXmp::read($data);
		$result = XmpRegions::merge($packet, $want['faces'], $want['size'], $mine['added'] ?? []);
		$created = is_null($packet) || ($mine['created'] ?? false);
		$newPacket = ($result['empty'] && $created) ? null : $result['xmp'];
		$newData = JpegXmp::write($data, $newPacket);
		$before = null;
		if ($newData !== $data) {
			$before = strlen($data);
			$this->put($node, $newData);
		}
		return ['place' => self::PLACE_EMBEDDED, 'sidecar_id' => null, 'created' => $created && !is_null($newPacket), 'added' => $result['added'], 'before' => $before];
	}

	/** @return array{place: string, sidecar_id: int, created: bool, added: array} */
	private function writeSidecar(string $userId, File $node, array $want, ?array $row): array {
		$mine = (!is_null($row) && $row['place'] === self::PLACE_SIDECAR) ? $row : null;
		$parent = $node->getParent();
		$name = $node->getName() . self::SIDECAR_SUFFIX;

		$sidecar = null;
		$created = false;
		$added = [];
		$known = is_null($mine['sidecar_id'] ?? null) ? null : $this->fileById($userId, $mine['sidecar_id']);
		if (!is_null($known)) {
			if ($known->getParent()->getId() === $parent->getId() && $known->getName() === $name) {
				$sidecar = $known;
			} elseif ($mine['created'] && !$parent->nodeExists($name)) {
				// The photo was moved or renamed: its sidecar goes along.
				$sidecar = $known->move($parent->getPath() . '/' . $name);
			} else {
				// Another sidecar is next to the photo now, or the photo
				// moved away from a sidecar of another program: what the
				// app put into the old one is taken out, and the app writes
				// next to the photo. A sidecar of others is never moved.
				$this->takeOutOfSidecar($known, $mine);
			}
			if (!is_null($sidecar)) {
				$created = $mine['created'];
				$added = $mine['added'];
			}
		}
		if (is_null($sidecar) && $parent->nodeExists($name)) {
			$sidecar = $parent->get($name);
			if (!($sidecar instanceof File)) {
				throw new \InvalidArgumentException('Not a file: ' . $name, XmpRegions::UNREADABLE);
			}
		}

		$content = is_null($sidecar) ? null : $sidecar->getContent();
		$result = XmpRegions::merge($content, $want['faces'], $want['size'], $added);
		// Never empty: there is a face to write.
		if (is_null($sidecar)) {
			$sidecar = $parent->newFile($name, $result['xmp']);
			$created = true;
		} elseif ($result['xmp'] !== $content) {
			$sidecar->putContent($result['xmp']);
		}
		return ['place' => self::PLACE_SIDECAR, 'sidecar_id' => (int) $sidecar->getId(), 'created' => $created, 'added' => $result['added']];
	}

	/**
	 * Takes out of the photo what the app added: the photo has no names any
	 * more, or they go somewhere else.
	 *
	 * @return int|null the size the photo had before, when it was written
	 */
	private function takeOut(string $userId, int $fileId, array $row): ?int {
		if ($row['place'] === self::PLACE_SIDECAR) {
			$sidecar = is_null($row['sidecar_id']) ? null : $this->fileById($userId, $row['sidecar_id']);
			if (!is_null($sidecar)) {
				$this->takeOutOfSidecar($sidecar, $row);
			}
			return null;
		}
		if ($row['place'] === self::PLACE_EMBEDDED) {
			$node = $this->fileService->getFileById($fileId, $userId);
			if (!($node instanceof File) || !$this->fileService->isUserFile($node)) {
				// Gone, and what it held with it.
				return null;
			}
			$data = $node->getContent();
			$packet = JpegXmp::read($data);
			if (is_null($packet)) {
				return null;
			}
			$result = XmpRegions::merge($packet, [], null, $row['added']);
			$newData = JpegXmp::write($data, ($result['empty'] && $row['created']) ? null : $result['xmp']);
			if ($newData !== $data) {
				$this->put($node, $newData);
				return strlen($data);
			}
		}
		return null;
	}

	private function takeOutOfSidecar(File $sidecar, array $row): void {
		$content = $sidecar->getContent();
		$result = XmpRegions::merge($content, [], null, $row['added']);
		if ($result['empty'] && $row['created']) {
			$sidecar->delete();
		} elseif ($result['xmp'] !== $content) {
			$sidecar->putContent($result['xmp']);
		}
	}

	private function put(File $node, string $data): void {
		$fileId = (int) $node->getId();
		self::$writing[$fileId] = true;
		try {
			$node->putContent($data);
		} finally {
			unset(self::$writing[$fileId]);
		}
	}

	private function fileById(string $userId, int $fileId): ?File {
		$node = $this->fileService->getFileById($fileId, $userId);
		return ($node instanceof File) ? $node : null;
	}

	/**
	 * The size of the picture as stored, from the start of the file, or null
	 * when that does not tell.
	 *
	 * @return array{w: int, h: int}|null
	 */
	private function storedSizeOf(File $node): ?array {
		$handle = $node->fopen('r');
		if ($handle === false) {
			return null;
		}
		$head = '';
		while (!feof($handle) && strlen($head) < 512 * 1024) {
			$chunk = fread($handle, 64 * 1024);
			if ($chunk === false || $chunk === '') {
				break;
			}
			$head .= $chunk;
			$info = @getimagesizefromstring($head);
			if (is_array($info) && $info[0] > 0 && $info[1] > 0) {
				fclose($handle);
				return ['w' => (int) $info[0], 'h' => (int) $info[1]];
			}
		}
		fclose($handle);
		return null;
	}

	/**
	 * The photo stays as it was, and says why it was not written. Nothing is
	 * tried again until the names of the photo change.
	 */
	private function keep(string $userId, int $fileId, ?array $row, ?string $hash, string $error): void {
		$this->xmpMapper->save($userId, $fileId, [
			'place' => $row['place'] ?? null,
			'sidecar_id' => $row['sidecar_id'] ?? null,
			'created' => $row['created'] ?? false,
			'added' => $row['added'] ?? ['regions' => [], 'names' => []],
			'hash' => $hash,
			'error' => $error,
			'sizes' => $row['sizes'] ?? [],
		], $this->timeFactory->getTime());
	}

	private function fail(string $userId, int $fileId, ?array $row, ?string $hash, \Throwable $e): void {
		$codes = [
			XmpRegions::UNREADABLE => self::ERROR_UNREADABLE,
			XmpRegions::OTHER_SIZE => self::ERROR_OTHER_REGIONS,
			JpegXmp::NOT_JPEG => self::ERROR_UNREADABLE,
			JpegXmp::TOO_BIG => self::ERROR_TOO_BIG,
		];
		if ($e instanceof \InvalidArgumentException && isset($codes[$e->getCode()])) {
			$this->keep($userId, $fileId, $row, $hash, $codes[$e->getCode()]);
			return;
		}
		// Locked, or gone for a moment: tried again on the next run.
		$this->logger->warning('Could not write the names into file ' . $fileId . ' of ' . $userId . ': ' . $e->getMessage(), ['exception' => $e]);
		$this->keep($userId, $fileId, $row, null, self::ERROR_FAILED);
	}
}
