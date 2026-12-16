<?php
/**
 * @copyright Copyright (c) 2026, Matias De lellis <mati86dl@gmail.com>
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
 *
 */
namespace OCA\FaceRecognition\Helper;

/**
 * A region of a photo cannot be searched because of the photo or the region
 * itself: the file is damaged or of a format that cannot be read, or the
 * region is not on the photo. Searching it again gives the same answer.
 *
 * The message is written for the user and carries nothing of the server: it
 * is shown with the region. Anything else that goes wrong during a search,
 * like a model or a storage that does not answer, is not one of these, and
 * its message stays in the log.
 */
class UnusableRegionException extends \RuntimeException {
}
