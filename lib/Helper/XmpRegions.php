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
 * The named faces of a photo as XMP, for other programs to read: the image
 * regions of the Metadata Working Group (MWG), which digiKam, Lightroom and
 * Immich read, and the names as the persons shown of IPTC.
 *
 * MWG measures a region on the picture as stored, before its EXIF
 * orientation is applied, from the top left corner: its center, its width and
 * its height as parts of the picture, from 0 to 1. A viewer that turns the
 * picture by the orientation turns the regions with it.
 *
 * What the XMP holds besides is left as it is, and so are the regions and
 * names that others put there: only what the app added itself is taken out
 * again. It knows that by what it says it added.
 */
class XmpRegions {

	public const NS_X = 'adobe:ns:meta/';
	public const NS_RDF = 'http://www.w3.org/1999/02/22-rdf-syntax-ns#';
	public const NS_MWG_RS = 'http://www.metadataworkinggroup.com/schemas/regions/';
	public const NS_ST_DIM = 'http://ns.adobe.com/xap/1.0/sType/Dimensions#';
	public const NS_ST_AREA = 'http://ns.adobe.com/xmp/sType/Area#';
	public const NS_IPTC_EXT = 'http://iptc.org/std/Iptc4xmpExt/2008-02-29/';

	/** Why the XMP was not changed: the codes of the exceptions */
	public const UNREADABLE = 1;
	public const OTHER_SIZE = 2;

	/** How close two areas must be to be the same one, as parts of the picture */
	private const SAME_AREA = 0.0005;

	/** How much a region of others must cover one of the app's to be the same face */
	private const SAME_FACE = 0.5;

	private const EMPTY_PACKET = "<?xpacket begin=\"\u{FEFF}\" id=\"W5M0MpCehiHzreSzNTczkc9d\"?>\n"
		. "<x:xmpmeta xmlns:x=\"adobe:ns:meta/\"><rdf:RDF xmlns:rdf=\"http://www.w3.org/1999/02/22-rdf-syntax-ns#\">"
		. "<rdf:Description rdf:about=\"\"/></rdf:RDF></x:xmpmeta>\n"
		. "<?xpacket end=\"w\"?>";

	/**
	 * The size of the picture as stored, or null when it cannot be told how
	 * the picture the faces were found on lies.
	 *
	 * @return array{w: int, h: int}|null
	 */
	public static function storedSize(ImageMeta $meta): ?array {
		if (!self::knowsLayout($meta)) {
			return null;
		}
		if ($meta->rotated && $meta->orientation >= 5) {
			// The analysis turned it on its side.
			return ['w' => $meta->height, 'h' => $meta->width];
		}
		return ['w' => $meta->width, 'h' => $meta->height];
	}

	/**
	 * Where a face found on the picture of the meta lies on the picture as
	 * stored, or null when that cannot be told, or the box is not on the
	 * picture at all.
	 *
	 * @return array{x: float, y: float, w: float, h: float}|null the center,
	 *  the width and the height, as parts of the picture as stored
	 */
	public static function storedArea(ImageMeta $meta, int $x, int $y, int $width, int $height): ?array {
		if (!self::knowsLayout($meta)) {
			return null;
		}
		// Boxes of the analysis may reach over the edge.
		$left = max(0, $x);
		$top = max(0, $y);
		$right = min($meta->width, $x + $width);
		$bottom = min($meta->height, $y + $height);
		if ($right <= $left || $bottom <= $top) {
			return null;
		}
		// On the picture the analysis looked at.
		$u = ($left + $right) / 2 / $meta->width;
		$v = ($top + $bottom) / 2 / $meta->height;
		$w = ($right - $left) / $meta->width;
		$h = ($bottom - $top) / $meta->height;

		$orientation = $meta->rotated ? $meta->orientation : 1;
		// Back to the picture as stored: the orientation says how the stored
		// picture is turned to be shown, this goes the other way.
		switch ($orientation) {
			case 2: // mirrored left to right
				$area = [1 - $u, $v, $w, $h];
				break;
			case 3: // turned upside down
				$area = [1 - $u, 1 - $v, $w, $h];
				break;
			case 4: // mirrored top to bottom
				$area = [$u, 1 - $v, $w, $h];
				break;
			case 5: // mirrored along the diagonal from the top left
				$area = [$v, $u, $h, $w];
				break;
			case 6: // turned clockwise to be shown
				$area = [$v, 1 - $u, $h, $w];
				break;
			case 7: // mirrored along the other diagonal
				$area = [1 - $v, 1 - $u, $h, $w];
				break;
			case 8: // turned counterclockwise to be shown
				$area = [1 - $v, $u, $h, $w];
				break;
			default:
				$area = [$u, $v, $w, $h];
		}
		return [
			'x' => round($area[0], 6),
			'y' => round($area[1], 6),
			'w' => round($area[2], 6),
			'h' => round($area[3], 6),
		];
	}

	private static function knowsLayout(ImageMeta $meta): bool {
		// Orientation 0: the container of the file says how it lies (HEIC),
		// and programs do not agree on what a region is measured on there.
		return !is_null($meta->rotated) && $meta->orientation >= 1 && $meta->orientation <= 8
			&& $meta->width > 0 && $meta->height > 0;
	}

	/**
	 * Puts the faces into the XMP, and takes out what the app added before
	 * and is not to be there any more.
	 *
	 * @param string|null $xmp the XMP there is, or null for none
	 * @param array<int, array{name: string, area: array{x: float, y: float, w: float, h: float}}> $faces
	 *  what is to be there
	 * @param array{w: int, h: int}|null $size the size of the picture as
	 *  stored; null only when there are no faces
	 * @param array{regions?: array, names?: string[]} $added what the app
	 *  added before
	 * @return array{xmp: string, added: array{regions: array, names: string[]}, empty: bool}
	 *  the XMP, what the app added to it now, and whether it holds nothing
	 *  at all any more
	 * @throws \InvalidArgumentException when the XMP cannot be read, or holds
	 *  regions of others measured on a picture of another size
	 */
	public static function merge(?string $xmp, array $faces, ?array $size, array $added): array {
		$doc = self::load(($xmp === null || trim($xmp) === '') ? self::EMPTY_PACKET : $xmp);
		$rdf = $doc->getElementsByTagNameNS(self::NS_RDF, 'RDF')->item(0);
		if (!($rdf instanceof \DOMElement)) {
			throw new \InvalidArgumentException('No RDF in the XMP', self::UNREADABLE);
		}
		$descriptions = self::children($rdf, self::NS_RDF, 'Description');
		if (count($descriptions) === 0) {
			$description = $doc->createElementNS(self::NS_RDF, 'rdf:Description');
			$description->setAttributeNS(self::NS_RDF, 'rdf:about', '');
			$rdf->appendChild($description);
			$descriptions = [$description];
		}

		$addedRegions = $added['regions'] ?? [];
		$addedNames = $added['names'] ?? [];

		// The regions: the app's of before go, the others stay.
		$others = [];
		$regionsElement = null;
		$bag = null;
		foreach ($descriptions as $description) {
			foreach (self::children($description, self::NS_MWG_RS, 'Regions') as $regions) {
				$regionsElement = $regionsElement ?? $regions;
				foreach (self::regionItems($regions) as $item) {
					$region = self::readRegion($item['li']);
					if (!is_null($region) && self::isListed($region, $addedRegions)) {
						$item['li']->parentNode->removeChild($item['li']);
						continue;
					}
					$bag = $bag ?? $item['li']->parentNode;
					if (!is_null($region)) {
						$others[] = $region;
					}
				}
			}
		}
		if (count($others) > 0 && count($faces) > 0) {
			$theirs = self::appliedSize($regionsElement);
			if (!is_null($theirs) && !is_null($size) && ($theirs['w'] !== $size['w'] || $theirs['h'] !== $size['h'])) {
				throw new \InvalidArgumentException('The regions there are measured on a picture of another size', self::OTHER_SIZE);
			}
		}

		$nowRegions = [];
		foreach ($faces as $face) {
			if (self::isCoveredBy($face, $others)) {
				// Somebody else named this face already.
				continue;
			}
			if (is_null($regionsElement)) {
				$regionsElement = $doc->createElementNS(self::NS_MWG_RS, 'mwg-rs:Regions');
				$regionsElement->setAttributeNS(self::NS_RDF, 'rdf:parseType', 'Resource');
				$descriptions[0]->appendChild($regionsElement);
			}
			if (is_null($bag)) {
				$bag = self::bagOf($doc, $regionsElement);
			}
			$bag->appendChild(self::regionElement($doc, $face));
			$nowRegions[] = ['name' => $face['name'], 'area' => $face['area']];
		}
		if (!is_null($regionsElement)) {
			if (count($nowRegions) > 0 && (count($others) === 0 || is_null(self::appliedSize($regionsElement)))) {
				// The others say nothing else: it is the same picture.
				self::setAppliedSize($doc, $regionsElement, $size);
			}
			if (count($nowRegions) === 0 && count($others) === 0) {
				// Nothing left in it but what the app put there.
				self::removeRegions($regionsElement);
			}
		}

		// The names, the same way. A name a region of others has too stays:
		// it is theirs now as well.
		$names = [];
		$personBag = null;
		$theirNames = array_column($others, 'name');
		foreach ($descriptions as $description) {
			foreach (self::children($description, self::NS_IPTC_EXT, 'PersonInImage') as $persons) {
				foreach (self::listItems($persons) as $li) {
					$name = trim($li->textContent);
					if (in_array($name, $addedNames, true) && !in_array($name, $theirNames, true)) {
						$li->parentNode->removeChild($li);
						continue;
					}
					$personBag = $personBag ?? $li->parentNode;
					$names[] = $name;
				}
				if (count(self::listItems($persons)) === 0) {
					$persons->parentNode->removeChild($persons);
				}
			}
		}
		$nowNames = [];
		foreach ($faces as $face) {
			if (in_array($face['name'], $names, true) || in_array($face['name'], $nowNames, true)) {
				continue;
			}
			if (is_null($personBag) || is_null($personBag->parentNode)) {
				$persons = $doc->createElementNS(self::NS_IPTC_EXT, 'Iptc4xmpExt:PersonInImage');
				$descriptions[0]->appendChild($persons);
				$personBag = $doc->createElementNS(self::NS_RDF, 'rdf:Bag');
				$persons->appendChild($personBag);
			}
			$li = $doc->createElementNS(self::NS_RDF, 'rdf:li');
			$li->appendChild($doc->createTextNode($face['name']));
			$personBag->appendChild($li);
			$nowNames[] = $face['name'];
		}

		return [
			'xmp' => self::save($doc),
			'added' => ['regions' => $nowRegions, 'names' => $nowNames],
			'empty' => self::isEmpty($descriptions),
		];
	}

	/**
	 * The regions in the XMP, for whoever wants to read them: the name and
	 * the area of each, and the size they are measured on.
	 *
	 * @return array{size: array{w: int, h: int}|null, regions: array<int, array{name: string|null, area: array|null}>, names: string[]}
	 */
	public static function read(string $xmp): array {
		$doc = self::load($xmp);
		$regions = [];
		$size = null;
		$names = [];
		foreach ($doc->getElementsByTagNameNS(self::NS_RDF, 'Description') as $description) {
			foreach (self::children($description, self::NS_MWG_RS, 'Regions') as $element) {
				$size = $size ?? self::appliedSize($element);
				foreach (self::regionItems($element) as $item) {
					$regions[] = self::readRegion($item['li']) ?? ['name' => null, 'area' => null];
				}
			}
			foreach (self::children($description, self::NS_IPTC_EXT, 'PersonInImage') as $persons) {
				foreach (self::listItems($persons) as $li) {
					$names[] = trim($li->textContent);
				}
			}
		}
		return ['size' => $size, 'regions' => $regions, 'names' => $names];
	}

	// --- Reading ------------------------------------------------------------

	private static function load(string $xmp): \DOMDocument {
		$previous = libxml_use_internal_errors(true);
		$doc = new \DOMDocument();
		$doc->preserveWhiteSpace = true;
		$loaded = $doc->loadXML($xmp, LIBXML_NONET);
		libxml_clear_errors();
		libxml_use_internal_errors($previous);
		if (!$loaded || !is_null($doc->doctype)) {
			// A document type could declare entities: XMP has none.
			throw new \InvalidArgumentException('The XMP cannot be read', self::UNREADABLE);
		}
		return $doc;
	}

	/** @return \DOMElement[] the child elements of the given name */
	private static function children(\DOMElement $parent, string $ns, string $name): array {
		$found = [];
		foreach ($parent->childNodes as $child) {
			if ($child instanceof \DOMElement && $child->namespaceURI === $ns && $child->localName === $name) {
				$found[] = $child;
			}
		}
		return $found;
	}

	/**
	 * The element that holds the fields of a structure: the element itself,
	 * or the rdf:Description in it.
	 */
	private static function struct(\DOMElement $element): \DOMElement {
		$inner = self::children($element, self::NS_RDF, 'Description');
		return count($inner) > 0 ? $inner[0] : $element;
	}

	/** A simple field of a structure, written as an attribute or as an element */
	private static function field(\DOMElement $struct, string $ns, string $name): ?string {
		if ($struct->hasAttributeNS($ns, $name)) {
			return $struct->getAttributeNS($ns, $name);
		}
		$elements = self::children($struct, $ns, $name);
		return count($elements) > 0 ? trim($elements[0]->textContent) : null;
	}

	/** @return \DOMElement[] the rdf:li of the bag, sequence or alternative in the element */
	private static function listItems(\DOMElement $element): array {
		$items = [];
		foreach (['Bag', 'Seq', 'Alt'] as $kind) {
			foreach (self::children($element, self::NS_RDF, $kind) as $list) {
				$items = array_merge($items, self::children($list, self::NS_RDF, 'li'));
			}
		}
		return $items;
	}

	/** @return array<int, array{li: \DOMElement}> */
	private static function regionItems(\DOMElement $regions): array {
		$items = [];
		foreach (self::children(self::struct($regions), self::NS_MWG_RS, 'RegionList') as $list) {
			foreach (self::listItems($list) as $li) {
				$items[] = ['li' => $li];
			}
		}
		return $items;
	}

	/** @return array{name: string|null, area: array{x: float, y: float, w: float, h: float}}|null */
	private static function readRegion(\DOMElement $li): ?array {
		$struct = self::struct($li);
		$name = self::field($struct, self::NS_MWG_RS, 'Name');
		$areaElements = self::children($struct, self::NS_MWG_RS, 'Area');
		if (count($areaElements) === 0) {
			return null;
		}
		$area = self::struct($areaElements[0]);
		$values = [];
		foreach (['x', 'y', 'w', 'h'] as $key) {
			$value = self::field($area, self::NS_ST_AREA, $key);
			if (is_null($value) || !is_numeric($value)) {
				return null;
			}
			$values[$key] = (float) $value;
		}
		return ['name' => $name, 'area' => $values];
	}

	/** @return array{w: int, h: int}|null */
	private static function appliedSize(?\DOMElement $regions): ?array {
		if (is_null($regions)) {
			return null;
		}
		$elements = self::children(self::struct($regions), self::NS_MWG_RS, 'AppliedToDimensions');
		if (count($elements) === 0) {
			return null;
		}
		$dimensions = self::struct($elements[0]);
		$w = self::field($dimensions, self::NS_ST_DIM, 'w');
		$h = self::field($dimensions, self::NS_ST_DIM, 'h');
		if (!is_numeric($w) || !is_numeric($h)) {
			return null;
		}
		return ['w' => (int) round((float) $w), 'h' => (int) round((float) $h)];
	}

	private static function sameArea(array $a, array $b): bool {
		foreach (['x', 'y', 'w', 'h'] as $key) {
			if (abs($a[$key] - $b[$key]) > self::SAME_AREA) {
				return false;
			}
		}
		return true;
	}

	/** Whether the region is one the app added, by its name and its area */
	private static function isListed(array $region, array $added): bool {
		foreach ($added as $mine) {
			if (($mine['name'] ?? null) === $region['name'] && self::sameArea($mine['area'], $region['area'])) {
				return true;
			}
		}
		return false;
	}

	/** Whether a region of others names the same face by the same name */
	private static function isCoveredBy(array $face, array $others): bool {
		foreach ($others as $other) {
			if ($other['name'] === $face['name'] && self::overlap($other['area'], $face['area']) >= self::SAME_FACE) {
				return true;
			}
		}
		return false;
	}

	/** The intersection over the union of two areas given by their centers */
	private static function overlap(array $a, array $b): float {
		$left = max($a['x'] - $a['w'] / 2, $b['x'] - $b['w'] / 2);
		$right = min($a['x'] + $a['w'] / 2, $b['x'] + $b['w'] / 2);
		$top = max($a['y'] - $a['h'] / 2, $b['y'] - $b['h'] / 2);
		$bottom = min($a['y'] + $a['h'] / 2, $b['y'] + $b['h'] / 2);
		if ($right <= $left || $bottom <= $top) {
			return 0.0;
		}
		$both = ($right - $left) * ($bottom - $top);
		return $both / ($a['w'] * $a['h'] + $b['w'] * $b['h'] - $both);
	}

	/**
	 * Whether no description holds anything any more: no property, as an
	 * element or as an attribute.
	 *
	 * @param \DOMElement[] $descriptions
	 */
	private static function isEmpty(array $descriptions): bool {
		foreach ($descriptions as $description) {
			foreach ($description->childNodes as $child) {
				if ($child instanceof \DOMElement) {
					return false;
				}
			}
			foreach ($description->attributes as $attribute) {
				if ($attribute->namespaceURI !== self::NS_RDF) {
					return false;
				}
			}
		}
		return true;
	}

	// --- Writing ------------------------------------------------------------

	private static function bagOf(\DOMDocument $doc, \DOMElement $regions): \DOMElement {
		$struct = self::struct($regions);
		$lists = self::children($struct, self::NS_MWG_RS, 'RegionList');
		if (count($lists) === 0) {
			$list = $doc->createElementNS(self::NS_MWG_RS, 'mwg-rs:RegionList');
			$struct->appendChild($list);
		} else {
			$list = $lists[0];
		}
		$bags = self::children($list, self::NS_RDF, 'Bag');
		if (count($bags) > 0) {
			return $bags[0];
		}
		$bag = $doc->createElementNS(self::NS_RDF, 'rdf:Bag');
		$list->appendChild($bag);
		return $bag;
	}

	private static function regionElement(\DOMDocument $doc, array $face): \DOMElement {
		$li = $doc->createElementNS(self::NS_RDF, 'rdf:li');
		$li->setAttributeNS(self::NS_RDF, 'rdf:parseType', 'Resource');
		$area = $doc->createElementNS(self::NS_MWG_RS, 'mwg-rs:Area');
		foreach (['x', 'y', 'w', 'h'] as $key) {
			$area->setAttributeNS(self::NS_ST_AREA, 'stArea:' . $key, self::number($face['area'][$key]));
		}
		$area->setAttributeNS(self::NS_ST_AREA, 'stArea:unit', 'normalized');
		$li->appendChild($area);
		$name = $doc->createElementNS(self::NS_MWG_RS, 'mwg-rs:Name');
		$name->appendChild($doc->createTextNode($face['name']));
		$li->appendChild($name);
		$type = $doc->createElementNS(self::NS_MWG_RS, 'mwg-rs:Type');
		$type->appendChild($doc->createTextNode('Face'));
		$li->appendChild($type);
		return $li;
	}

	private static function setAppliedSize(\DOMDocument $doc, \DOMElement $regions, ?array $size): void {
		if (is_null($size)) {
			return;
		}
		$struct = self::struct($regions);
		foreach (self::children($struct, self::NS_MWG_RS, 'AppliedToDimensions') as $old) {
			$struct->removeChild($old);
		}
		$dimensions = $doc->createElementNS(self::NS_MWG_RS, 'mwg-rs:AppliedToDimensions');
		$dimensions->setAttributeNS(self::NS_ST_DIM, 'stDim:w', (string) $size['w']);
		$dimensions->setAttributeNS(self::NS_ST_DIM, 'stDim:h', (string) $size['h']);
		$dimensions->setAttributeNS(self::NS_ST_DIM, 'stDim:unit', 'pixel');
		$struct->insertBefore($dimensions, $struct->firstChild);
	}

	/**
	 * Takes the regions out, unless something else was put into them than
	 * the size and the list.
	 */
	private static function removeRegions(\DOMElement $regions): void {
		$struct = self::struct($regions);
		foreach ($struct->childNodes as $child) {
			if ($child instanceof \DOMElement && !($child->namespaceURI === self::NS_MWG_RS &&
			    in_array($child->localName, ['AppliedToDimensions', 'RegionList'], true))) {
				return;
			}
		}
		foreach (self::children($struct, self::NS_MWG_RS, 'RegionList') as $list) {
			if (count(self::listItems($list)) > 0) {
				return;
			}
		}
		$regions->parentNode->removeChild($regions);
	}

	private static function number(float $value): string {
		return rtrim(rtrim(sprintf('%.6F', $value), '0'), '.') ?: '0';
	}

	/** The document as it is written: its processing instructions too, without an XML declaration */
	private static function save(\DOMDocument $doc): string {
		$parts = [];
		foreach ($doc->childNodes as $node) {
			$parts[] = $doc->saveXML($node);
		}
		return implode("\n", $parts);
	}
}
