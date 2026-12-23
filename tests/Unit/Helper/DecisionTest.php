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

use OCA\FaceRecognition\Helper\Decision;

use Test\TestCase;

/**
 * Which decision a face carries, and when two decisions say the same.
 */
class DecisionTest extends TestCase {

	private static function face(array $values): array {
		return $values + ['cluster' => 7, 'cluster_visible' => 1, 'person' => null, 'is_manual' => 0, 'is_detached' => 0];
	}

	public function testTheClassOfAFace(): void {
		$this->assertNull(Decision::of(self::face(['cluster' => null])), 'In no cluster: no decision');
		$this->assertNull(Decision::of(self::face([])), 'In an unnamed visible cluster: only a suggestion');

		$named = Decision::of(self::face(['person' => 'Anna']));
		$this->assertSame([Decision::NAMED, 'Anna', false], [$named->class, $named->person, $named->hidden]);

		$hidden = Decision::of(self::face(['cluster_visible' => '0']));
		$this->assertSame([Decision::HIDDEN, null, true], [$hidden->class, $hidden->person, $hidden->hidden]);
		$hiddenNamed = Decision::of(self::face(['cluster_visible' => false, 'person' => 'Anna']));
		$this->assertSame([Decision::HIDDEN, 'Anna', true], [$hiddenNamed->class, $hiddenNamed->person, $hiddenNamed->hidden],
			'Hiding keeps the name');

		$manual = Decision::of(self::face(['is_manual' => '1', 'person' => 'Anna']));
		$this->assertSame([Decision::MANUAL, 'Anna', false], [$manual->class, $manual->person, $manual->hidden]);
		$ignored = Decision::of(self::face(['is_manual' => true, 'cluster_visible' => 0]));
		$this->assertSame([Decision::MANUAL, null, true], [$ignored->class, $ignored->person, $ignored->hidden],
			'Set by hand into a hidden cluster: ignored on its own');
		$markedWithoutName = Decision::of(self::face(['is_manual' => 1, 'cluster' => null]));
		$this->assertSame([Decision::MANUAL, null, false], [$markedWithoutName->class, $markedWithoutName->person, $markedWithoutName->hidden]);

		$detached = Decision::of(self::face(['is_detached' => 't', 'is_manual' => 1, 'person' => 'Anna']));
		$this->assertSame([Decision::DETACHED, null], [$detached->class, $detached->person], 'Taken out comes first');
	}

	/**
	 * @dataProvider pairs
	 */
	public function testWhenTwoDecisionsSayTheSame(array $backup, array $current, bool $same): void {
		$this->assertSame($same, (new Decision(...$backup))->sameAs(new Decision(...$current)));
	}

	public function pairs(): array {
		return [
			'same person' => [[Decision::NAMED, 'Anna', false], [Decision::NAMED, 'Anna', false], true],
			'other person' => [[Decision::NAMED, 'Anna', false], [Decision::NAMED, 'Bernd', false], false],
			'by hand and in the cluster' => [[Decision::MANUAL, 'Anna', false], [Decision::NAMED, 'Anna', false], true],
			'in the cluster and by hand' => [[Decision::NAMED, 'Anna', false], [Decision::MANUAL, 'Anna', false], true],
			'named and hidden' => [[Decision::NAMED, 'Anna', false], [Decision::HIDDEN, 'Anna', true], false],
			'hidden without a name, now hidden with one' => [[Decision::HIDDEN, null, true], [Decision::HIDDEN, 'Anna', true], true],
			'hidden with a name, now hidden with another' => [[Decision::HIDDEN, 'Anna', true], [Decision::HIDDEN, 'Bernd', true], false],
			'taken out, now taken out' => [[Decision::DETACHED, null, false], [Decision::DETACHED, null, false], true],
			'taken out, now named' => [[Decision::DETACHED, null, false], [Decision::NAMED, 'Anna', false], false],
			'named, now taken out' => [[Decision::NAMED, 'Anna', false], [Decision::DETACHED, null, false], false],
			'marked without a name, now named' => [[Decision::MANUAL, null, false], [Decision::NAMED, 'Anna', false], true],
			'marked without a name, now hidden' => [[Decision::MANUAL, null, false], [Decision::HIDDEN, null, true], false],
			'ignored on its own, now named' => [[Decision::MANUAL, null, true], [Decision::NAMED, 'Anna', false], false],
		];
	}
}
