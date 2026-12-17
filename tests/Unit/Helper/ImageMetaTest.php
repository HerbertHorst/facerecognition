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
namespace OCA\FaceRecognition\Tests\Unit\Helper;

use OCA\FaceRecognition\Helper\ImageMeta;

use Test\TestCase;

/**
 * What the app records of the picture a face was found on, and when two of
 * those are the same picture.
 */
class ImageMetaTest extends TestCase {

	public function testAnUnturnedPictureLiesAsStoredWhateverTheCallerSays(): void {
		$meta = new ImageMeta(100, 80, 1234, 1, false);
		$this->assertTrue($meta->rotated, 'Orientation 1 needs no turning: that is turned already');

		$unknown = new ImageMeta(100, 80, 1234, 0, null);
		$this->assertNull($unknown->rotated, 'A picture that cannot tell stays unknown');
	}

	public function testTheLayoutIsOnlyTheSameWhenBothKnowIt(): void {
		$upright = new ImageMeta(100, 80, 1, 6, true);
		$this->assertTrue($upright->sameLayout(new ImageMeta(100, 80, 1, 6, true)));
		$this->assertFalse($upright->sameLayout(new ImageMeta(100, 80, 1, 6, false)), 'Turned and not turned');
		$this->assertFalse($upright->sameLayout(new ImageMeta(100, 80, 1, 8, true)), 'Another orientation');
		$this->assertNull($upright->sameLayout(new ImageMeta(100, 80, 1, 3, null)), 'One cannot tell');
		$this->assertNull((new ImageMeta(100, 80, 1, 3, null))->sameLayout($upright));
	}

	public function testSizeAndBytes(): void {
		$meta = new ImageMeta(100, 80, 5000, 1, true);
		$this->assertTrue($meta->sameSize(new ImageMeta(100, 80, 1, 1, true)));
		$this->assertFalse($meta->sameSize(new ImageMeta(80, 100, 5000, 1, true)), 'Turned by 90 degrees is another size');
		$this->assertTrue($meta->sameBytes(new ImageMeta(1, 1, 5000, 1, true)));
		$this->assertFalse($meta->sameBytes(new ImageMeta(100, 80, 5001, 1, true)));
		$this->assertFalse((new ImageMeta(100, 80, null, 1, true))->sameBytes(new ImageMeta(100, 80, null, 1, true)),
			'Without a size in bytes nothing says the file is the same');
	}

	public function testTheLayoutOfADecodedPicture(): void {
		$this->assertSame(['orientation' => 1, 'rotated' => true], ImageMeta::layout(1, false));
		$this->assertSame(['orientation' => 6, 'rotated' => true], ImageMeta::layout(6, true));
		$this->assertSame(['orientation' => 3, 'rotated' => false], ImageMeta::layout(3, false), 'Imaginary leaves 2 to 4 as they are');
		$this->assertSame(['orientation' => 1, 'rotated' => true], ImageMeta::layout(0, false), 'No orientation is orientation 1');
		$this->assertSame(['orientation' => 1, 'rotated' => true], ImageMeta::layout(9, false));
		$this->assertSame(['orientation' => 0, 'rotated' => true], ImageMeta::layout(6, false, true), 'A HEIC lies as its container says');
	}

	/**
	 * @dataProvider guesses
	 */
	public function testTheGuessForPhotosAnalyzedBefore(?int $orientation, string $mime, array $expected): void {
		$this->assertSame($expected, ImageMeta::guessedLayout($orientation, $mime));
	}

	public function guesses(): array {
		return [
			'upright' => [1, 'image/jpeg', ['orientation' => 1, 'rotated' => true]],
			'no orientation read' => [null, 'image/jpeg', ['orientation' => 0, 'rotated' => null]],
			'out of range is upright' => [0, 'image/jpeg', ['orientation' => 1, 'rotated' => true]],
			'mirrored: depends on Imaginary' => [2, 'image/jpeg', ['orientation' => 2, 'rotated' => null]],
			'upside down: depends on Imaginary' => [3, 'image/jpeg', ['orientation' => 3, 'rotated' => null]],
			'4' => [4, 'image/jpeg', ['orientation' => 4, 'rotated' => null]],
			'5 is turned by every decoder' => [5, 'image/jpeg', ['orientation' => 5, 'rotated' => true]],
			'6' => [6, 'image/jpeg', ['orientation' => 6, 'rotated' => true]],
			'8' => [8, 'image/jpeg', ['orientation' => 8, 'rotated' => true]],
			'HEIC cannot be told' => [1, 'image/heic', ['orientation' => 0, 'rotated' => null]],
			'AVIF cannot be told' => [6, 'image/AVIF', ['orientation' => 0, 'rotated' => null]],
		];
	}

	public function testBoxesGoToPartsOfThePictureAndBack(): void {
		$meta = new ImageMeta(400, 300, 1, 1, true);
		$relative = $meta->relativeBox(100, 30, 80, 60);
		$this->assertSame(['x' => 0.35, 'y' => 0.2, 'w' => 0.2, 'h' => 0.2], $relative, 'The center, as MWG regions have it');
		$this->assertSame(['x' => 100, 'y' => 30, 'width' => 80, 'height' => 60], $meta->pixelBox($relative));

		$bigger = new ImageMeta(800, 600, 1, 1, true);
		$this->assertSame(['x' => 200, 'y' => 60, 'width' => 160, 'height' => 120], $bigger->pixelBox($relative),
			'Parts of the picture fit any size of it');
	}

	public function testARowWithoutSizeIsNoMeta(): void {
		$this->assertNull(ImageMeta::fromRow(['width' => null, 'height' => 10]));
		$this->assertNull(ImageMeta::fromRow(['width' => 0, 'height' => 10]));
		$meta = ImageMeta::fromRow(['width' => '40', 'height' => '30', 'file_size' => '99', 'orientation' => '6', 'rotated' => '0']);
		$this->assertSame([40, 30, 99, 6, false], [$meta->width, $meta->height, $meta->fileSize, $meta->orientation, $meta->rotated]);
		$this->assertNull(ImageMeta::fromRow(['width' => 4, 'height' => 3, 'orientation' => 3, 'rotated' => null])->rotated);
	}

	public function testColumnsGoBackToTheSameMeta(): void {
		$meta = new ImageMeta(40, 30, 99, 3, false);
		$columns = $meta->columns(ImageMeta::STATE_KNOWN);
		$this->assertSame(ImageMeta::STATE_KNOWN, $columns['meta_state']);
		$this->assertSame(0, $columns['meta_rotated']);
		$this->assertSame(array_merge(['meta_state'], array_values(ImageMeta::IMAGE_COLUMNS)), array_keys($columns),
			'Prefixed: the faces have a width and a height too');
		$back = ImageMeta::fromImageRow($columns);
		$this->assertTrue($meta->sameSize($back) && $meta->sameBytes($back) && $meta->sameLayout($back));
	}

	public function testTheOrientationOfAFile(): void {
		$path = tempnam(sys_get_temp_dir(), 'fr-meta');
		$image = imagecreatetruecolor(20, 10);
		imagepng($image, $path);
		$this->assertSame(1, ImageMeta::readOrientation($path, 'image/png'), 'GD applies no orientation to a PNG');
		imagejpeg($image, $path);
		$this->assertSame(1, ImageMeta::readOrientation($path, 'image/jpeg'), 'A JPEG without EXIF lies as stored');
		$this->assertSame(0, ImageMeta::readOrientation($path, 'image/heic'));
		unlink($path);
	}
}
