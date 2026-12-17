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
use OCA\FaceRecognition\Helper\JpegXmp;
use OCA\FaceRecognition\Helper\XmpRegions;

use Test\TestCase;

/**
 * The faces as MWG regions: measured on the picture as stored, and put into
 * the XMP without touching what others put there.
 */
class XmpRegionsTest extends TestCase {

	private const ANNA = ['name' => 'Anna', 'area' => ['x' => 0.25, 'y' => 0.3, 'w' => 0.1, 'h' => 0.2]];
	private const BERND = ['name' => 'Bernd', 'area' => ['x' => 0.7, 'y' => 0.5, 'w' => 0.12, 'h' => 0.18]];
	private const SIZE = ['w' => 400, 'h' => 300];

	public function testAPictureAsStoredKeepsItsBox(): void {
		$meta = new ImageMeta(1000, 500, 1, 1, true);
		$this->assertSame(['x' => 0.2, 'y' => 0.2, 'w' => 0.2, 'h' => 0.2], XmpRegions::storedArea($meta, 100, 50, 200, 100));
		$this->assertSame(['w' => 1000, 'h' => 500], XmpRegions::storedSize($meta));
	}

	public function testABoxOverTheEdgeIsCutToThePicture(): void {
		$meta = new ImageMeta(100, 100, 1, 1, true);
		$this->assertSame(['x' => 0.1, 'y' => 0.5, 'w' => 0.2, 'h' => 0.2], XmpRegions::storedArea($meta, -20, 40, 40, 20));
		$this->assertNull(XmpRegions::storedArea($meta, 120, 40, 40, 20), 'Not on the picture at all');
	}

	public function testWithoutKnowingHowThePictureLayThereIsNoArea(): void {
		$this->assertNull(XmpRegions::storedArea(new ImageMeta(100, 100, 1, 3, null), 10, 10, 20, 20));
		$this->assertNull(XmpRegions::storedSize(new ImageMeta(100, 100, 1, 3, null)));
		$this->assertNull(XmpRegions::storedArea(new ImageMeta(100, 100, 1, 0, true), 10, 10, 20, 20), 'A HEIC lies as its container says');
	}

	public function testAPictureTheAnalysisDidNotTurnIsTheStoredOne(): void {
		$meta = new ImageMeta(1000, 500, 1, 3, false);
		$this->assertSame(['x' => 0.2, 'y' => 0.2, 'w' => 0.2, 'h' => 0.2], XmpRegions::storedArea($meta, 100, 50, 200, 100));
	}

	/**
	 * For every orientation: a red square at a known place of the picture as
	 * stored, turned by Nextcloud as the analysis turns it, is found back at
	 * that place.
	 *
	 * @dataProvider orientations
	 */
	public function testTheBoxComesBackToWhereItIsStored(int $orientation): void {
		[$width, $height] = [120, 80];
		$square = [70, 10, 30, 20]; // x, y, width, height on the picture as stored
		$jpeg = self::withOrientation(self::pictureWithSquare($width, $height, $square), $orientation);

		$path = tempnam(sys_get_temp_dir(), 'fr-xmp');
		file_put_contents($path, $jpeg);
		$image = new \OCP\Image();
		$image->loadFromFile($path);
		$this->assertSame($orientation, $image->getOrientation(), 'The test picture says its orientation');
		$image->fixOrientation();
		unlink($path);

		$found = self::redBox($image->resource());
		$meta = new ImageMeta($image->width(), $image->height(), null, $orientation, true);
		$area = XmpRegions::storedArea($meta, ...$found);

		$this->assertSame(['w' => $width, 'h' => $height], XmpRegions::storedSize($meta));
		$expected = [
			'x' => ($square[0] + $square[2] / 2) / $width,
			'y' => ($square[1] + $square[3] / 2) / $height,
			'w' => $square[2] / $width,
			'h' => $square[3] / $height,
		];
		foreach ($expected as $key => $value) {
			$this->assertEqualsWithDelta($value, $area[$key], 0.02, $key . ' with orientation ' . $orientation);
		}
	}

	public function orientations(): array {
		return array_map(function (int $o): array {
			return [$o];
		}, array_combine(range(1, 8), range(1, 8)));
	}

	public function testRegionsAndNamesAreWrittenAsMwgAndIptcHaveThem(): void {
		$result = XmpRegions::merge(null, [self::ANNA, self::BERND], self::SIZE, []);
		$this->assertFalse($result['empty']);
		$this->assertSame(['Anna', 'Bernd'], $result['added']['names']);
		$this->assertCount(2, $result['added']['regions']);
		$this->assertStringStartsWith('<?xpacket begin=', $result['xmp']);
		$this->assertStringEndsWith('<?xpacket end="w"?>', $result['xmp']);

		$read = XmpRegions::read($result['xmp']);
		$this->assertSame(self::SIZE, $read['size']);
		$this->assertSame([self::ANNA, self::BERND], $read['regions']);
		$this->assertSame(['Anna', 'Bernd'], $read['names']);
	}

	public function testWritingAgainChangesNothing(): void {
		$first = XmpRegions::merge(null, [self::ANNA], self::SIZE, []);
		$second = XmpRegions::merge($first['xmp'], [self::ANNA], self::SIZE, $first['added']);
		$this->assertSame(XmpRegions::read($first['xmp']), XmpRegions::read($second['xmp']));
		$this->assertSame($first['added'], $second['added']);
	}

	public function testWhatTheAppAddedGoesAndNothingElse(): void {
		$first = XmpRegions::merge(self::foreign(), [self::ANNA], self::SIZE, []);
		$read = XmpRegions::read($first['xmp']);
		$this->assertSame(['Carla', 'Anna'], array_column($read['regions'], 'name'));
		$this->assertSame(['Carla', 'Anna'], $read['names']);

		$gone = XmpRegions::merge($first['xmp'], [], null, $first['added']);
		$this->assertFalse($gone['empty'], 'The rating and Carla stay');
		$read = XmpRegions::read($gone['xmp']);
		$this->assertSame(['Carla'], array_column($read['regions'], 'name'));
		$this->assertSame(['Carla'], $read['names']);
		$this->assertStringContainsString('xmp:Rating', $gone['xmp']);
		$this->assertSame(['w' => 400, 'h' => 300], $read['size'], 'Carla keeps the size she is measured on');
	}

	public function testANameThereAlreadyIsNotAddedNorTakenAway(): void {
		$carla = ['name' => 'Carla', 'area' => ['x' => 0.5, 'y' => 0.5, 'w' => 0.2, 'h' => 0.2]];
		$first = XmpRegions::merge(self::foreign(), [$carla], self::SIZE, []);
		$this->assertSame(['regions' => [], 'names' => []], $first['added'], 'Carla is named there already, on that face');
		$this->assertCount(1, XmpRegions::read($first['xmp'])['regions']);

		$gone = XmpRegions::merge($first['xmp'], [], null, $first['added']);
		$this->assertSame(['Carla'], XmpRegions::read($gone['xmp'])['names']);
	}

	public function testARegionOfOthersWithTheSameNameStays(): void {
		// The app finds Carla on another face too.
		$carla = ['name' => 'Carla', 'area' => ['x' => 0.2, 'y' => 0.3, 'w' => 0.1, 'h' => 0.1]];
		$first = XmpRegions::merge(self::foreign(), [$carla], self::SIZE, []);
		$this->assertCount(2, XmpRegions::read($first['xmp'])['regions']);

		$gone = XmpRegions::merge($first['xmp'], [], null, $first['added']);
		$read = XmpRegions::read($gone['xmp']);
		$this->assertSame([['name' => 'Carla', 'area' => ['x' => 0.5, 'y' => 0.5, 'w' => 0.2, 'h' => 0.2]]], $read['regions'],
			'Only the region of the app goes, the one of the other program stays');
		$this->assertSame(['Carla'], $read['names']);
	}

	public function testANameAnotherProgramGaveARegionTooStays(): void {
		$first = XmpRegions::merge(null, [self::ANNA], self::SIZE, []);
		// Another program marks Anna on another face, and lists her once.
		$theirs = str_replace('</rdf:Bag></mwg-rs:RegionList>',
			'<rdf:li rdf:parseType="Resource" xmlns:stArea="http://ns.adobe.com/xmp/sType/Area#"><mwg-rs:Area stArea:x="0.8" stArea:y="0.2" stArea:w="0.1" stArea:h="0.1" stArea:unit="normalized"/>'
			. '<mwg-rs:Name>Anna</mwg-rs:Name><mwg-rs:Type>Face</mwg-rs:Type></rdf:li></rdf:Bag></mwg-rs:RegionList>', $first['xmp']);
		$this->assertCount(2, XmpRegions::read($theirs)['regions']);

		$gone = XmpRegions::merge($theirs, [], null, $first['added']);
		$read = XmpRegions::read($gone['xmp']);
		$this->assertSame(['Anna'], array_column($read['regions'], 'name'));
		$this->assertSame(['Anna'], $read['names'], 'Their region still names her');
		$this->assertFalse($gone['empty']);
	}

	public function testANameChangedReplacesTheRegionOfTheApp(): void {
		$first = XmpRegions::merge(null, [self::ANNA], self::SIZE, []);
		$renamed = ['name' => 'Anna Maria', 'area' => self::ANNA['area']];
		$second = XmpRegions::merge($first['xmp'], [$renamed], self::SIZE, $first['added']);
		$read = XmpRegions::read($second['xmp']);
		$this->assertSame(['Anna Maria'], array_column($read['regions'], 'name'));
		$this->assertSame(['Anna Maria'], $read['names']);
	}

	public function testAllOfTheAppGoneLeavesAnEmptyDocument(): void {
		$first = XmpRegions::merge(null, [self::ANNA, self::BERND], self::SIZE, []);
		$gone = XmpRegions::merge($first['xmp'], [], null, $first['added']);
		$this->assertTrue($gone['empty']);
		$this->assertSame(['size' => null, 'regions' => [], 'names' => []], XmpRegions::read($gone['xmp']));
	}

	public function testRegionsOfAnotherSizeAreNotMixedWithTheApps(): void {
		$this->expectException(\InvalidArgumentException::class);
		XmpRegions::merge(self::foreign(), [self::ANNA], ['w' => 800, 'h' => 600], []);
	}

	public function testRegionsWrittenAsElementsAreReadToo(): void {
		// As exiftool writes them.
		$xmp = '<x:xmpmeta xmlns:x="adobe:ns:meta/"><rdf:RDF xmlns:rdf="http://www.w3.org/1999/02/22-rdf-syntax-ns#">'
			. '<rdf:Description rdf:about="" xmlns:mwg-rs="http://www.metadataworkinggroup.com/schemas/regions/" '
			. 'xmlns:stArea="http://ns.adobe.com/xmp/sType/Area#" xmlns:stDim="http://ns.adobe.com/xap/1.0/sType/Dimensions#">'
			. '<mwg-rs:Regions rdf:parseType="Resource"><mwg-rs:AppliedToDimensions rdf:parseType="Resource">'
			. '<stDim:h>300</stDim:h><stDim:unit>pixel</stDim:unit><stDim:w>400</stDim:w></mwg-rs:AppliedToDimensions>'
			. '<mwg-rs:RegionList><rdf:Bag><rdf:li><rdf:Description><mwg-rs:Area rdf:parseType="Resource">'
			. '<stArea:h>0.2</stArea:h><stArea:unit>normalized</stArea:unit><stArea:w>0.1</stArea:w><stArea:x>0.25</stArea:x><stArea:y>0.3</stArea:y>'
			. '</mwg-rs:Area><mwg-rs:Name>Anna</mwg-rs:Name><mwg-rs:Type>Face</mwg-rs:Type></rdf:Description></rdf:li></rdf:Bag></mwg-rs:RegionList>'
			. '</mwg-rs:Regions></rdf:Description></rdf:RDF></x:xmpmeta>';
		$read = XmpRegions::read($xmp);
		$this->assertSame(self::SIZE, $read['size']);
		$this->assertSame([self::ANNA], $read['regions']);

		$gone = XmpRegions::merge($xmp, [], null, ['regions' => [self::ANNA], 'names' => []]);
		$this->assertSame([], XmpRegions::read($gone['xmp'])['regions']);
	}

	public function testXmpThatCannotBeReadIsLeftAlone(): void {
		$this->expectException(\InvalidArgumentException::class);
		XmpRegions::merge('<x:xmpmeta xmlns:x="adobe:ns:meta/"><broken', [self::ANNA], self::SIZE, []);
	}

	public function testADocumentTypeIsRefused(): void {
		$this->expectException(\InvalidArgumentException::class);
		XmpRegions::merge('<!DOCTYPE x [<!ENTITY a "aaaa">]><x:xmpmeta xmlns:x="adobe:ns:meta/"/>', [self::ANNA], self::SIZE, []);
	}

	public function testNamesAreEscaped(): void {
		$odd = ['name' => 'Tom & "Jerry" <3', 'area' => self::ANNA['area']];
		$result = XmpRegions::merge(null, [$odd], self::SIZE, []);
		$this->assertSame(['Tom & "Jerry" <3'], XmpRegions::read($result['xmp'])['names']);
	}

	// --- JPEG ---------------------------------------------------------------

	public function testThePacketGoesIntoTheJpegAndBackOut(): void {
		$jpeg = self::withOrientation(self::pictureWithSquare(40, 30, [5, 5, 10, 10]), 6);
		$this->assertNull(JpegXmp::read($jpeg));

		$packet = XmpRegions::merge(null, [self::ANNA], self::SIZE, [])['xmp'];
		$written = JpegXmp::write($jpeg, $packet);
		$this->assertSame($packet, JpegXmp::read($written));
		$this->assertSame(strlen($jpeg) + 4 + strlen(JpegXmp::HEADER) + strlen($packet), strlen($written));
		$this->assertSame(substr($jpeg, -1000), substr($written, -1000), 'The picture stays byte for byte');
		$this->assertNotFalse(@imagecreatefromstring($written), 'It is still a picture');
		$this->assertSame(6, self::orientationOf($written), 'The EXIF data stays, and comes first');

		$again = JpegXmp::write($written, 'x');
		$this->assertSame('x', JpegXmp::read($again));
		$this->assertSame($jpeg, JpegXmp::write($written, null), 'Taking it out gives the file as it was');
	}

	public function testAPacketTooBigIsRefused(): void {
		$this->expectException(\InvalidArgumentException::class);
		JpegXmp::write(self::pictureWithSquare(10, 10, [1, 1, 2, 2]), str_repeat('x', JpegXmp::MAX_PACKET + 1));
	}

	public function testOnlyAJpegIsWritten(): void {
		$this->expectException(\InvalidArgumentException::class);
		JpegXmp::write("\x89PNG\r\n\x1A\n....", 'x');
	}

	// --- Helpers ------------------------------------------------------------

	private static function foreign(): string {
		return '<?xpacket begin="" id="W5M0MpCehiHzreSzNTczkc9d"?>'
			. '<x:xmpmeta xmlns:x="adobe:ns:meta/"><rdf:RDF xmlns:rdf="http://www.w3.org/1999/02/22-rdf-syntax-ns#">'
			. '<rdf:Description rdf:about="" xmlns:xmp="http://ns.adobe.com/xap/1.0/" xmp:Rating="4" '
			. 'xmlns:mwg-rs="http://www.metadataworkinggroup.com/schemas/regions/" xmlns:stArea="http://ns.adobe.com/xmp/sType/Area#" '
			. 'xmlns:stDim="http://ns.adobe.com/xap/1.0/sType/Dimensions#" xmlns:Iptc4xmpExt="http://iptc.org/std/Iptc4xmpExt/2008-02-29/">'
			. '<mwg-rs:Regions rdf:parseType="Resource"><mwg-rs:AppliedToDimensions stDim:w="400" stDim:h="300" stDim:unit="pixel"/>'
			. '<mwg-rs:RegionList><rdf:Bag><rdf:li rdf:parseType="Resource">'
			. '<mwg-rs:Area stArea:x="0.5" stArea:y="0.5" stArea:w="0.2" stArea:h="0.2" stArea:unit="normalized"/>'
			. '<mwg-rs:Name>Carla</mwg-rs:Name><mwg-rs:Type>Face</mwg-rs:Type></rdf:li></rdf:Bag></mwg-rs:RegionList></mwg-rs:Regions>'
			. '<Iptc4xmpExt:PersonInImage><rdf:Bag><rdf:li>Carla</rdf:li></rdf:Bag></Iptc4xmpExt:PersonInImage>'
			. '</rdf:Description></rdf:RDF></x:xmpmeta><?xpacket end="w"?>';
	}

	/** A white JPEG with a red square */
	private static function pictureWithSquare(int $width, int $height, array $square): string {
		$image = imagecreatetruecolor($width, $height);
		imagefill($image, 0, 0, imagecolorallocate($image, 255, 255, 255));
		imagefilledrectangle($image, $square[0], $square[1], $square[0] + $square[2] - 1, $square[1] + $square[3] - 1,
			imagecolorallocate($image, 255, 0, 0));
		ob_start();
		imagejpeg($image, null, 100);
		return ob_get_clean();
	}

	/** The JPEG with an EXIF segment that holds nothing but the orientation */
	private static function withOrientation(string $jpeg, int $orientation): string {
		$tiff = 'MM' . pack('n', 42) . pack('N', 8)
			. pack('n', 1) . pack('n', 0x0112) . pack('n', 3) . pack('N', 1) . pack('n', $orientation) . pack('n', 0)
			. pack('N', 0);
		$payload = "Exif\0\0" . $tiff;
		return substr($jpeg, 0, 2) . "\xFF\xE1" . pack('n', strlen($payload) + 2) . $payload . substr($jpeg, 2);
	}

	private static function orientationOf(string $jpeg): ?int {
		$path = tempnam(sys_get_temp_dir(), 'fr-xmp');
		file_put_contents($path, $jpeg);
		$exif = @exif_read_data($path);
		unlink($path);
		return is_array($exif) ? ($exif['Orientation'] ?? null) : null;
	}

	/** @return int[] x, y, width and height of the red pixels */
	private static function redBox($image): array {
		[$left, $top, $right, $bottom] = [PHP_INT_MAX, PHP_INT_MAX, -1, -1];
		for ($y = 0; $y < imagesy($image); $y++) {
			for ($x = 0; $x < imagesx($image); $x++) {
				$rgb = imagecolorat($image, $x, $y);
				if ((($rgb >> 16) & 0xFF) > 180 && (($rgb >> 8) & 0xFF) < 90 && ($rgb & 0xFF) < 90) {
					[$left, $top, $right, $bottom] = [min($left, $x), min($top, $y), max($right, $x), max($bottom, $y)];
				}
			}
		}
		return [$left, $top, $right - $left + 1, $bottom - $top + 1];
	}
}
