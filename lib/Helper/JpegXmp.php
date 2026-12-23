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
 * The XMP in a JPEG file: the APP1 segment that starts with the namespace of
 * XMP. Everything else of the file stays byte for byte, the picture too.
 *
 * Only the main packet is read and written, which holds at most about 64 KB.
 * An extended packet, which programs put in further segments when the main
 * one is full, is left as it is.
 */
class JpegXmp {

	public const HEADER = "http://ns.adobe.com/xap/1.0/\0";

	/** The most a packet can hold: a segment holds 65533 bytes after its length */
	public const MAX_PACKET = 65533 - 29;

	/** Why the file was not changed: the codes of the exceptions */
	public const NOT_JPEG = 3;
	public const TOO_BIG = 4;

	public static function isJpeg(string $data): bool {
		return strlen($data) > 4 && substr($data, 0, 2) === "\xFF\xD8";
	}

	/**
	 * The XMP packet of the file, or null when it has none.
	 *
	 * @throws \InvalidArgumentException when the data is no JPEG
	 */
	public static function read(string $data): ?string {
		foreach (self::segments($data) as $segment) {
			if (self::isXmp($data, $segment)) {
				return substr($data, $segment['start'] + 4 + strlen(self::HEADER), $segment['length'] - 2 - strlen(self::HEADER));
			}
		}
		return null;
	}

	/**
	 * The file with the given packet as its XMP, or with none when the packet
	 * is null. A new packet goes after the segments of JFIF and EXIF, where
	 * programs look for it.
	 *
	 * @throws \InvalidArgumentException when the data is no JPEG, or the
	 *  packet is too big for a segment
	 */
	public static function write(string $data, ?string $packet): string {
		$new = '';
		if (!is_null($packet)) {
			if (strlen($packet) > self::MAX_PACKET) {
				throw new \InvalidArgumentException('The XMP does not fit into a JPEG segment', self::TOO_BIG);
			}
			$payload = self::HEADER . $packet;
			$new = "\xFF\xE1" . pack('n', strlen($payload) + 2) . $payload;
		}

		$segments = self::segments($data);
		foreach ($segments as $segment) {
			if (self::isXmp($data, $segment)) {
				return substr($data, 0, $segment['start']) . $new . substr($data, $segment['start'] + 2 + $segment['length']);
			}
		}
		if ($new === '') {
			return $data;
		}
		$at = 2;
		foreach ($segments as $segment) {
			if ($segment['marker'] !== 0xE0 && $segment['marker'] !== 0xE1) {
				break;
			}
			$at = $segment['start'] + 2 + $segment['length'];
		}
		return substr($data, 0, $at) . $new . substr($data, $at);
	}

	private static function isXmp(string $data, array $segment): bool {
		return $segment['marker'] === 0xE1 && $segment['length'] - 2 >= strlen(self::HEADER) &&
			substr($data, $segment['start'] + 4, strlen(self::HEADER)) === self::HEADER;
	}

	/**
	 * The segments before the picture data: where each starts (at its
	 * marker), its marker, and its length as the file gives it.
	 *
	 * @return array<int, array{start: int, marker: int, length: int}>
	 * @throws \InvalidArgumentException when the data is no JPEG or broken
	 */
	private static function segments(string $data): array {
		if (!self::isJpeg($data)) {
			throw new \InvalidArgumentException('Not a JPEG file', self::NOT_JPEG);
		}
		$segments = [];
		$size = strlen($data);
		$offset = 2;
		while ($offset + 4 <= $size) {
			if ($data[$offset] !== "\xFF") {
				throw new \InvalidArgumentException('Broken JPEG file at ' . $offset, self::NOT_JPEG);
			}
			$marker = ord($data[$offset + 1]);
			if ($marker === 0xFF) {
				// Fill byte before a marker.
				$offset++;
				continue;
			}
			if ($marker === 0xDA || $marker === 0xD9) {
				// The picture data, or the end: no metadata after it.
				break;
			}
			if ($marker === 0x01 || ($marker >= 0xD0 && $marker <= 0xD7)) {
				$offset += 2;
				continue;
			}
			$length = unpack('n', substr($data, $offset + 2, 2))[1];
			if ($length < 2 || $offset + 2 + $length > $size) {
				throw new \InvalidArgumentException('Broken JPEG file at ' . $offset, self::NOT_JPEG);
			}
			$segments[] = ['start' => $offset, 'marker' => $marker, 'length' => $length];
			$offset += 2 + $length;
		}
		return $segments;
	}
}
