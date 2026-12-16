<?php
/**
 * @copyright Copyright (c) 2020, Matias De lellis <mati86dl@gmail.com>
 * @copyright Copyright (c) 2018, Branko Kokanovic <branko@kokanovic.org>
 *
 * @author Branko Kokanovic <branko@kokanovic.org>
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
namespace OCA\FaceRecognition\Tests\Unit;

use OCP\Image as OCP_Image;
use OCP\ITempManager;

use OCA\FaceRecognition\Helper\ImageUtil;

use Test\TestCase;

/**
 * The size of a photo as the clients are told it: the one the image has once
 * it is loaded and oriented, which is the frame its faces are stored in. It
 * is found out without decoding the photo where its header is enough, so it
 * is held here against what loading the photo gives.
 */
class ImageUtilSourceSizeTest extends TestCase {

	/** @var ITempManager */
	private $tempManager;

	public function setUp(): void {
		parent::setUp();
		$this->tempManager = \OC::$server->get(ITempManager::class);
	}

	public function tearDown(): void {
		$this->tempManager->clean();
		parent::tearDown();
	}

	/** A JPEG of 60 x 40 pixels as it is stored, with the given EXIF orientation. */
	private function jpeg(?int $orientation): string {
		$image = imagecreatetruecolor(60, 40);
		ob_start();
		imagejpeg($image, null, 90);
		$data = ob_get_clean();

		if (!is_null($orientation)) {
			// A TIFF header and one directory with the orientation, and nothing else.
			$tiff = "II*\x00" . pack('V', 8) . pack('v', 1)
				. pack('vvVvv', 0x0112, 3, 1, $orientation, 0)
				. pack('V', 0);
			$payload = "Exif\x00\x00" . $tiff;
			$app1 = "\xFF\xE1" . pack('n', strlen($payload) + 2) . $payload;
			// Right after the start of the image.
			$data = substr($data, 0, 2) . $app1 . substr($data, 2);
		}

		$path = $this->tempManager->getTemporaryFile('.jpg');
		file_put_contents($path, $data);
		return $path;
	}

	/** What loading the photo gives, which is what the analysis and the search work on. */
	private function loadedSize(string $path): array {
		$size = ImageUtil::loadInto(new OCP_Image(), $path);
		$this->assertNotNull($size, 'The photo can be loaded');
		return $size;
	}

	public function testAPhotoAsItIsStored() {
		$this->assertEquals([158, 158], ImageUtil::sourceSize(\OC::$SERVERROOT . '/apps/facerecognition/tests/assets/lenna.jpg'));

		$path = $this->jpeg(null);
		$this->assertEquals([60, 40], ImageUtil::sourceSize($path));
		$this->assertEquals($this->loadedSize($path), ImageUtil::sourceSize($path));
	}

	/**
	 * @dataProvider orientationProvider
	 */
	public function testAPhotoThatIsTurnedByItsOrientation(int $orientation, array $expected) {
		if (!is_callable('exif_read_data')) {
			$this->markTestSkipped('Without the exif extension no photo is turned.');
		}

		$path = $this->jpeg($orientation);

		$this->assertEquals($expected, ImageUtil::sourceSize($path));
		$this->assertEquals($this->loadedSize($path), ImageUtil::sourceSize($path), 'The same as the loaded photo');
	}

	public static function orientationProvider(): array {
		return [
			'upright' => [1, [60, 40]],
			'mirrored' => [2, [60, 40]],
			'upside down' => [3, [60, 40]],
			'mirrored, on its side' => [5, [40, 60]],
			'on its right side' => [6, [40, 60]],
			'on its left side' => [8, [40, 60]],
		];
	}

	public function testAFileThatIsNoPhotoHasNoSize() {
		$path = $this->tempManager->getTemporaryFile('.jpg');
		file_put_contents($path, 'This is no photo at all.');

		$this->assertNull(ImageUtil::sourceSize($path));
	}
}
