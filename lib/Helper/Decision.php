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

use OCA\FaceRecognition\Db\Face;

/**
 * What the user decided about a face, in the four classes of the concept:
 *
 *  1. detached: taken out of a person and given to nobody
 *  2. manual: set by hand (marked, moved to a person, or ignored on its own)
 *  3. hidden: in a cluster the user hid as a whole
 *  4. named: in a cluster the user named
 *
 * A face falls in the first class that fits it. A face in an unnamed, visible
 * cluster, or in none, carries no decision: that is only what the clustering
 * suggests.
 */
class Decision {

	public const DETACHED = 'detached';
	public const MANUAL = 'manual';
	public const HIDDEN = 'hidden';
	public const NAMED = 'named';

	/** The classes an import of only what was set by hand takes */
	public const BY_HAND = [self::DETACHED, self::MANUAL];

	public const ALL = [self::DETACHED, self::MANUAL, self::HIDDEN, self::NAMED];

	/** @var string one of the constants */
	public $class;

	/** @var string|null */
	public $person;

	/** @var bool in a hidden cluster; for a manual face, ignored on its own */
	public $hidden;

	public function __construct(string $class, ?string $person, bool $hidden) {
		$this->class = $class;
		$this->person = $person;
		$this->hidden = $hidden;
	}

	/**
	 * The decision a face carries, from a row with is_manual, is_detached, the
	 * visibility of its cluster (cluster_visible) and the name of its person,
	 * or null when it carries none.
	 */
	public static function of(array $row): ?Decision {
		$person = (isset($row['person']) && $row['person'] !== '') ? (string) $row['person'] : null;
		$inCluster = isset($row['cluster']) && !is_null($row['cluster']);
		$hidden = $inCluster && isset($row['cluster_visible']) && !self::truthy($row['cluster_visible']);

		if (self::truthy($row['is_detached'] ?? false)) {
			return new Decision(self::DETACHED, null, false);
		}
		if (self::truthy($row['is_manual'] ?? false)) {
			return new Decision(self::MANUAL, $person, $hidden);
		}
		if ($hidden) {
			return new Decision(self::HIDDEN, $person, true);
		}
		if (!is_null($person)) {
			return new Decision(self::NAMED, $person, false);
		}
		return null;
	}

	/**
	 * Whether a face whose box is all there is: marked by hand, and no face
	 * found in it (yet).
	 */
	public static function isMarkingOnly(array $row): bool {
		return in_array($row['manual_state'] ?? null, Face::MANUAL_STATES_WITHOUT_DESCRIPTOR, true);
	}

	/**
	 * Whether this decision says the same about a face as the given one: the
	 * same person, laid out the same way. A face set by hand to a person
	 * already says what a face in that person's cluster says, and the other
	 * way round.
	 */
	public function sameAs(Decision $current): bool {
		if ($this->class === self::DETACHED || $current->class === self::DETACHED) {
			return $this->class === $current->class;
		}
		if ($this->class === self::MANUAL && is_null($this->person) && !$this->hidden && !$current->hidden) {
			// Set by hand without a name: whoever the face is now, that is
			// only more than the backup knew.
			return true;
		}
		if ($this->hidden !== $current->hidden) {
			return false;
		}
		if ($this->hidden && is_null($this->person)) {
			// Hidden, and the backup does not say who it is.
			return true;
		}
		return $this->person === $current->person;
	}

	public function toArray(): array {
		return ['class' => $this->class, 'person' => $this->person, 'hidden' => $this->hidden];
	}

	private static function truthy($value): bool {
		return $value === true || $value === 1 || $value === '1' || $value === 't' || $value === 'true';
	}
}
