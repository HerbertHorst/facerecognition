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
namespace OCA\FaceRecognition\Tests\Unit\Service;

use OCA\FaceRecognition\Helper\Decision;
use OCA\FaceRecognition\Helper\ImageMeta;
use OCA\FaceRecognition\Service\BackupService;
use OCA\FaceRecognition\Service\ImportService;
use OCA\FaceRecognition\Service\WaitlistService;

use Test\TestCase;

/**
 * The backup file: what an entry holds, which entries an import takes, how
 * an entry would fare against the photo as it is now, and where its face is.
 */
class BackupFormatTest extends TestCase {

	/** A row of FaceMapper::findDecisionRows() */
	private static function row(array $values = []): array {
		return $values + [
			'id' => 1, 'image' => 10, 'x' => 100, 'y' => 30, 'width' => 80, 'height' => 60,
			'cluster' => 5, 'cluster_visible' => 1, 'person' => 'Anna', 'is_manual' => 0, 'is_detached' => 0,
			'manual_state' => null, 'file' => 42, 'meta_state' => ImageMeta::STATE_KNOWN,
			'image_width' => 400, 'image_height' => 300, 'file_size' => 5000, 'orientation' => 1, 'rotated' => 1,
		];
	}

	private static function entry(array $values = []): array {
		return array_replace_recursive([
			'decision' => 'named', 'person' => 'Anna', 'hidden' => false, 'group' => 'c5',
			'file' => ['id' => 42, 'path' => 'Photos/a.jpg', 'size' => 5000],
			'image' => ['width' => 400, 'height' => 300, 'orientation' => 1, 'rotated' => 'yes'],
			'face' => ['x' => 0.35, 'y' => 0.2, 'w' => 0.2, 'h' => 0.2, 'px' => [100, 30, 80, 60], 'marking' => false],
		], $values);
	}

	// --- Writing ------------------------------------------------------------

	public function testAnEntryHoldsDecisionFileImageAndFace(): void {
		$entry = BackupService::entryOf(self::row(), 'Photos/a.jpg');
		$this->assertSame(self::entry(), $entry);
		$this->assertSame($entry, ImportService::validEntry($entry), 'What is written is read back as it is');
	}

	public function testAFaceWithoutADecisionIsNotWritten(): void {
		$this->assertNull(BackupService::entryOf(self::row(['person' => null]), 'a.jpg'));
	}

	public function testWhatIsNotKnownOfThePictureIsNotWritten(): void {
		$entry = BackupService::entryOf(self::row(['meta_state' => ImageMeta::STATE_UNKNOWN]), 'a.jpg');
		$this->assertNull($entry['image']);
		$this->assertNull($entry['file']['size']);
		$this->assertSame(['px' => [100, 30, 80, 60], 'marking' => false], $entry['face'], 'Only the pixels as they were stored');

		$turned = BackupService::entryOf(self::row(['orientation' => 3, 'rotated' => null]), 'a.jpg');
		$this->assertSame('unknown', $turned['image']['rotated']);
	}

	public function testClassesAndGroups(): void {
		$detached = BackupService::entryOf(self::row(['is_detached' => 1, 'is_manual' => 1, 'cluster' => 9, 'person' => null]), 'a.jpg');
		$this->assertSame(['detached', null, 'c9'], [$detached['decision'], $detached['person'], $detached['group']]);
		$marking = BackupService::entryOf(self::row(['is_manual' => 1, 'cluster' => null, 'person' => null, 'manual_state' => 'pending']), 'a.jpg');
		$this->assertSame(['manual', '', true], [$marking['decision'], $marking['group'], $marking['face']['marking']]);
	}

	public function testTheHashDoesNotSeeWhenItWasWritten(): void {
		$document = ['format' => BackupService::FORMAT, 'version' => 1, 'created' => '2026-12-17T00:00:00+00:00', 'app' => '0.9.99',
			'entries' => [self::entry()]];
		$later = ['created' => '2026-12-18T00:00:00+00:00', 'app' => '1.0.0'] + $document;
		$this->assertSame(BackupService::hashOf($document), BackupService::hashOf($later));

		$changed = $document;
		$changed['entries'][0]['person'] = 'Bernd';
		$this->assertNotSame(BackupService::hashOf($document), BackupService::hashOf($changed), 'Another name is another backup');
	}

	// --- Reading ------------------------------------------------------------

	/**
	 * @dataProvider nonsense
	 */
	public function testAnEntryThatMakesNoSenseIsLeftOut(array $entry): void {
		$this->assertNull(ImportService::validEntry($entry));
	}

	public function nonsense(): array {
		$entry = self::entry();
		$without = function (array $entry, string $key, ?string $sub = null): array {
			if (is_null($sub)) {
				unset($entry[$key]);
			} else {
				unset($entry[$key][$sub]);
			}
			return $entry;
		};
		return [
			'no class' => [self::entry(['decision' => 'friend'])],
			'named without a name' => [self::entry(['person' => null])],
			'a name of blanks' => [self::entry(['person' => '   '])],
			'a name too long' => [self::entry(['person' => str_repeat('a', 257)])],
			'no file' => [$without($entry, 'file')],
			'neither id nor path' => [self::entry(['file' => ['id' => null, 'path' => '']])],
			'a path out of the files' => [self::entry(['file' => ['path' => 'Photos/../../other/a.jpg']])],
			'a path that is only ..' => [self::entry(['file' => ['id' => null, 'path' => '..']])],
			'an id that is no number' => [self::entry(['file' => ['id' => '42']])],
			'a picture of no size' => [self::entry(['image' => ['width' => 0]])],
			'an orientation out of range' => [self::entry(['image' => ['orientation' => 9]])],
			'turned maybe' => [self::entry(['image' => ['rotated' => 'maybe']])],
			'no face' => [$without($entry, 'face')],
			'half a box' => [$without($entry, 'face', 'h')],
			'a box out of the picture' => [self::entry(['face' => ['x' => 1.5]])],
			'a box of no width' => [self::entry(['face' => ['w' => 0]])],
			'pixels that are not four' => [array_replace(self::entry(), ['face' => ['x' => 0.5, 'y' => 0.5, 'w' => 0.1, 'h' => 0.1, 'px' => [1, 2, 3]]])],
			'pixels of no width' => [array_replace(self::entry(), ['face' => ['x' => 0.5, 'y' => 0.5, 'w' => 0.1, 'h' => 0.1, 'px' => [1, 2, 0, 4]]])],
			'a known picture without a box' => [array_replace(self::entry(), ['face' => ['px' => [1, 2, 3, 4]]])],
			'nothing says where' => [array_replace(self::entry(['image' => null]), ['image' => null, 'face' => ['marking' => true]])],
		];
	}

	public function testATakenOutFaceHasNoName(): void {
		$entry = ImportService::validEntry(self::entry(['decision' => 'detached', 'person' => 'Anna']));
		$this->assertNull($entry['person']);
	}

	public function testAnEntryWithOnlyPixelsIsTaken(): void {
		$entry = array_replace(self::entry(), ['image' => null, 'face' => ['px' => [1, 2, 3, 4]]]);
		$this->assertSame(['px' => [1, 2, 3, 4], 'marking' => false], ImportService::validEntry($entry)['face']);
	}

	// --- How an entry fares ---------------------------------------------------

	private static function image(array $values = []): array {
		$columns = [];
		foreach (['width' => 400, 'height' => 300, 'file_size' => 5000, 'orientation' => 1, 'rotated' => 1] as $key => $value) {
			$columns[ImageMeta::IMAGE_COLUMNS[$key]] = $values[$key] ?? $value;
			unset($values[$key]);
		}
		return $values + $columns + ['error' => null, 'is_processed' => 1, 'is_refined' => 1, 'meta_state' => ImageMeta::STATE_KNOWN];
	}

	public function testHowAnEntryFares(): void {
		$entry = self::entry();
		$this->assertSame('ready', ImportService::fitOf($entry, self::image(), true));
		$this->assertSame('waiting', ImportService::fitOf($entry, null, true), 'No photo');
		$this->assertSame('waiting', ImportService::fitOf($entry, self::image(['is_refined' => 0]), true), 'Only the fast pass');
		$this->assertSame('ready', ImportService::fitOf($entry, self::image(['is_refined' => 0]), false), 'Without refinement, processed is enough');
		$this->assertSame('waiting', ImportService::fitOf($entry, self::image(['error' => 'broken']), true));
		$this->assertSame('waiting', ImportService::fitOf($entry, self::image(['meta_state' => ImageMeta::STATE_PENDING]), true));
		$this->assertSame('unusable', ImportService::fitOf($entry, self::image(['width' => 300, 'height' => 400]), true), 'Turned by 90 degrees');
		$this->assertSame('unusable', ImportService::fitOf($entry, self::image(['width' => 200, 'height' => 150]), true), 'Scaled');
		$this->assertSame('review', ImportService::fitOf($entry, self::image(['file_size' => 5001]), true), 'Other bytes');
		$this->assertSame('review', ImportService::fitOf($entry, self::image(['orientation' => 6]), true), 'Another layout');
		$this->assertSame('review', ImportService::fitOf($entry, self::image(['meta_state' => ImageMeta::STATE_CHANGED]), true));
		$this->assertSame('review', ImportService::fitOf(self::entry(['image' => ['orientation' => 3, 'rotated' => 'unknown']]),
			self::image(['orientation' => 3]), true), 'Nobody knows whether it was turned');
		$this->assertSame('ready', ImportService::fitOf(self::entry(['image' => ['rotated' => 'unknown']]), self::image(), true),
			'Upright needs no turning: there is nothing not to know');
		$this->assertSame('review', ImportService::fitOf(array_replace($entry, ['image' => null]), self::image(), true));
	}

	// --- The waitlist ---------------------------------------------------------

	public function testAnEntryOfAnotherServerKeepsNoIds(): void {
		$here = WaitlistService::fromBackupEntry(self::entry(), 'alice', 3, 'new', true, 1000);
		$this->assertSame([42, 'c5', 1, true], [$here['file_id'], $here['group_key'], $here['rotated'], $here['meta_known']]);

		$there = WaitlistService::fromBackupEntry(self::entry(), 'alice', 3, 'new', false, 1000);
		$this->assertNull($there['file_id'], 'A file id of another server is another file here');
		$this->assertSame('xc5', $there['group_key'], 'A cluster id of another server is another cluster here');
		$this->assertSame('Photos/a.jpg', $there['path']);

		$unknown = WaitlistService::fromBackupEntry(self::entry(['image' => ['rotated' => 'unknown']]), 'alice', 3, 'new', true, 1000);
		$this->assertNull($unknown['rotated']);
	}

	public function testTheFacesAtThePlaceComeMostOverlappingFirst(): void {
		$box = ['x' => 100, 'y' => 100, 'width' => 100, 'height' => 100];
		$faces = [
			['id' => 1, 'x' => 500, 'y' => 500, 'width' => 100, 'height' => 100],
			['id' => 2, 'x' => 130, 'y' => 100, 'width' => 100, 'height' => 100],
			['id' => 3, 'x' => 105, 'y' => 105, 'width' => 100, 'height' => 100],
		];
		$this->assertSame([3, 2], array_column(WaitlistService::facesAt($box, $faces), 'id'));
		$this->assertSame([], WaitlistService::facesAt($box, [['id' => 4, 'x' => 150, 'y' => 100, 'width' => 100, 'height' => 100]]),
			'A face that only half covers the place is another face: the app counts the same face from 35 percent');
	}

	public function testPartsOfThePicture(): void {
		$frame = new ImageMeta(400, 200, null, 1, true);
		$this->assertSame(['left' => 0.25, 'top' => 0.5, 'width' => 0.1, 'height' => 0.2],
			WaitlistService::partsOf(['x' => 100, 'y' => 100, 'width' => 40, 'height' => 40], $frame));
	}
}
