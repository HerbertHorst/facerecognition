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
namespace OCA\FaceRecognition\Helper;

/**
 * What a file was like when its faces were found: the size in bytes, the size
 * of the picture the boxes of the faces are measured on, and how that picture
 * lay (the "layout"): the EXIF orientation of the file, and whether the
 * analysis turned the picture by it.
 *
 * A decision is only ever taken over to the same picture, laid the same way.
 * Two pictures of the same size may still differ in how they lie: a photo
 * turned upside down, or mirrored, has the same size, and its faces are
 * somewhere else. That is what the layout is for.
 *
 * Whether the analysis turned the picture depends on what decoded it. GD and
 * Imagick turn every orientation, Imaginary only the ones from 5 on (see
 * Imaginary::getInfo), and nobody turns a HEIC by its EXIF data: its own
 * container says how it lies, and the decoder applies that. A HEIC reports
 * orientation 0 for that reason, whoever decoded it.
 */
class ImageMeta {

	/** Not measured yet: the analysis or the backfill will */
	public const STATE_PENDING = 0;

	/** Measured, and it is what the faces were found on */
	public const STATE_KNOWN = 1;

	/** Nobody can tell any more what the faces were found on */
	public const STATE_UNKNOWN = 2;

	/** The file changed after its faces were found */
	public const STATE_CHANGED = 3;

	/** The formats whose container says how they lie, and not EXIF */
	private const SELF_ORIENTED_MIMETYPES = ['image/heic', 'image/heif', 'image/avif'];

	/** @var int */
	public $width;

	/** @var int */
	public $height;

	/** @var int|null */
	public $fileSize;

	/** @var int EXIF orientation, from 1 to 8; 0 when the container decides */
	public $orientation;

	/** @var bool|null Whether the faces are on the picture turned by the orientation; null when nobody can tell */
	public $rotated;

	public function __construct(int $width, int $height, ?int $fileSize, int $orientation, ?bool $rotated) {
		$this->width = $width;
		$this->height = $height;
		$this->fileSize = $fileSize;
		$this->orientation = $orientation;
		// A picture that is not turned lies the same either way.
		$this->rotated = ($orientation === 1) ? true : $rotated;
	}

	/**
	 * Whether the two lie the same way, or null when one of them cannot tell.
	 */
	public function sameLayout(ImageMeta $other): ?bool {
		if (is_null($this->rotated) || is_null($other->rotated)) {
			return null;
		}
		return ($this->orientation === $other->orientation) && ($this->rotated === $other->rotated);
	}

	public function sameSize(ImageMeta $other): bool {
		return ($this->width === $other->width) && ($this->height === $other->height);
	}

	public function sameBytes(ImageMeta $other): bool {
		return !is_null($this->fileSize) && ($this->fileSize === $other->fileSize);
	}

	/**
	 * Whether this is the file as it is now: the same bytes, or one of the
	 * sizes the file had before the app wrote only the names into it.
	 *
	 * @param int[] $earlierSizes see XmpService
	 */
	public function sameFile(ImageMeta $current, array $earlierSizes): bool {
		return $this->sameBytes($current) ||
			(!is_null($this->fileSize) && in_array($this->fileSize, $earlierSizes, true));
	}

	/**
	 * Whether a file of this type lies the way its container says, and not by
	 * its EXIF orientation.
	 */
	public static function isSelfOriented(?string $mimeType): bool {
		return in_array(strtolower((string) $mimeType), self::SELF_ORIENTED_MIMETYPES, true);
	}

	/**
	 * The layout of a picture that was decoded: its EXIF orientation as the
	 * decoder read it, and whether it turned the picture by it.
	 *
	 * @param int $orientation what the decoder reports; anything outside 1 to
	 *                         8 is no orientation at all
	 * @param bool $turned whether the decoder applied it
	 * @return array{orientation: int, rotated: bool}
	 */
	public static function layout(int $orientation, bool $turned, bool $selfOriented = false): array {
		if ($selfOriented) {
			return ['orientation' => 0, 'rotated' => true];
		}
		if ($orientation < 1 || $orientation > 8) {
			$orientation = 1;
		}
		return ['orientation' => $orientation, 'rotated' => ($orientation === 1) || $turned];
	}

	/**
	 * The layout of a photo analyzed before the app recorded it, as far as it
	 * can be told from the file: the orientation is what it is now, and
	 * whether the analysis turned the picture depends on how it was decoded
	 * back then.
	 *
	 * From orientation 5 on every decoder turns it. From 2 to 4 GD and
	 * Imagick do, and Imaginary does not, and nothing says whether Imaginary
	 * was used. A HEIC may have been turned by an older version of the app,
	 * which asked Imaginary to apply its EXIF orientation too.
	 *
	 * @param int|null $orientation the EXIF orientation of the file, or null
	 *                              when it cannot be read
	 * @return array{orientation: int, rotated: bool|null}
	 */
	public static function guessedLayout(?int $orientation, ?string $mimeType): array {
		if (self::isSelfOriented($mimeType)) {
			return ['orientation' => 0, 'rotated' => null];
		}
		if (is_null($orientation)) {
			return ['orientation' => 0, 'rotated' => null];
		}
		if ($orientation < 1 || $orientation > 8) {
			$orientation = 1;
		}
		if ($orientation === 1) {
			return ['orientation' => 1, 'rotated' => true];
		}
		return ['orientation' => $orientation, 'rotated' => ($orientation >= 5) ? true : null];
	}

	/**
	 * What a local file is like now, measured without decoding it, or null
	 * when it cannot be measured. The layout is the one the analysis gives it
	 * as far as that can be told from the file (see guessedLayout()).
	 */
	public static function measure(string $path, int $fileSize, ?string $mimeType): ?ImageMeta {
		$size = ImageUtil::sourceSize($path);
		if (is_null($size)) {
			return null;
		}
		$layout = self::guessedLayout(self::readOrientation($path, $mimeType), $mimeType);
		return new ImageMeta((int) $size[0], (int) $size[1], $fileSize, $layout['orientation'], $layout['rotated']);
	}

	/**
	 * The EXIF orientation of a local file, without decoding it, or null when
	 * it cannot be read. A file that has none lies as stored: 1.
	 */
	public static function readOrientation(string $path, ?string $mimeType): ?int {
		if (self::isSelfOriented($mimeType)) {
			return 0;
		}

		$info = @getimagesize($path);
		if (is_array($info) && ($info[2] === IMAGETYPE_JPEG)) {
			if (!is_callable('exif_read_data')) {
				return null;
			}
			$exif = @exif_read_data($path, 'IFD0');
			return is_array($exif) ? (int) ($exif['Orientation'] ?? 1) : 1;
		}
		if (is_array($info) && in_array($info[2], [IMAGETYPE_PNG, IMAGETYPE_GIF, IMAGETYPE_BMP, IMAGETYPE_WEBP], true)) {
			// GD decodes these, and it applies no orientation to them.
			return 1;
		}

		if (!extension_loaded('imagick')) {
			return null;
		}
		try {
			$imagick = new \Imagick();
			$imagick->pingImage($path);
			$orientation = $imagick->getImageOrientation();
			$imagick->clear();
			return ($orientation >= 1 && $orientation <= 8) ? $orientation : 1;
		} catch (\Exception $e) {
			return null;
		}
	}

	/**
	 * The box of a face as parts of the picture, from 0 to 1, as the MWG
	 * regions of XMP have it: the center, the width and the height.
	 *
	 * @return array{x: float, y: float, w: float, h: float}
	 */
	public function relativeBox(int $x, int $y, int $width, int $height): array {
		return [
			'x' => round(($x + $width / 2) / $this->width, 6),
			'y' => round(($y + $height / 2) / $this->height, 6),
			'w' => round($width / $this->width, 6),
			'h' => round($height / $this->height, 6),
		];
	}

	/**
	 * The box of a face in pixels of this picture, from a box given as parts
	 * of the picture (see relativeBox()).
	 *
	 * @param array{x: float, y: float, w: float, h: float} $box
	 * @return array{x: int, y: int, width: int, height: int}
	 */
	public function pixelBox(array $box): array {
		$width = (int) round($box['w'] * $this->width);
		$height = (int) round($box['h'] * $this->height);
		return [
			'x' => (int) round($box['x'] * $this->width - $width / 2),
			'y' => (int) round($box['y'] * $this->height - $height / 2),
			'width' => $width,
			'height' => $height,
		];
	}

	/**
	 * The columns of facerecog_images that hold it, by the keys of a row of
	 * the waitlist. They have a prefix: facerecog_faces has a width and a
	 * height too, and a query that joins both would not know which is meant.
	 */
	public const IMAGE_COLUMNS = [
		'width' => 'meta_width',
		'height' => 'meta_height',
		'file_size' => 'meta_file_size',
		'orientation' => 'meta_orientation',
		'rotated' => 'meta_rotated',
	];

	/**
	 * @return array<string, mixed> the columns of facerecog_images
	 */
	public function columns(int $state = self::STATE_KNOWN): array {
		return [
			'meta_state' => $state,
			'meta_width' => $this->width,
			'meta_height' => $this->height,
			'meta_file_size' => $this->fileSize,
			'meta_orientation' => $this->orientation,
			'meta_rotated' => is_null($this->rotated) ? null : ($this->rotated ? 1 : 0),
		];
	}

	/**
	 * From a row of facerecog_images, or null when it has no size.
	 */
	public static function fromImageRow(array $row): ?ImageMeta {
		$values = [];
		foreach (self::IMAGE_COLUMNS as $key => $column) {
			$values[$key] = $row[$column] ?? null;
		}
		return self::fromRow($values);
	}

	/**
	 * From a row of the waitlist, or anything with its keys. Null when the
	 * row has no size.
	 */
	public static function fromRow(array $row): ?ImageMeta {
		if (!isset($row['width'], $row['height']) || (int) $row['width'] <= 0 || (int) $row['height'] <= 0) {
			return null;
		}
		return new ImageMeta((int) $row['width'], (int) $row['height'],
			isset($row['file_size']) ? (int) $row['file_size'] : null,
			(int) ($row['orientation'] ?? 0),
			isset($row['rotated']) ? ((int) $row['rotated'] === 1) : null);
	}
}
