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
namespace OCA\FaceRecognition\BackgroundJob\Tasks;

use OCP\Files\File;

use OCA\FaceRecognition\BackgroundJob\FaceRecognitionBackgroundTask;
use OCA\FaceRecognition\BackgroundJob\FaceRecognitionContext;

use OCA\FaceRecognition\Db\ImageMapper;

use OCA\FaceRecognition\Helper\ImageMeta;
use OCA\FaceRecognition\Helper\ImageUtil;

use OCA\FaceRecognition\Service\FileService;
use OCA\FaceRecognition\Service\SettingsService;

/**
 * Records what the photos analyzed before this version had their faces found
 * on: the size of the file and of the picture, and how it lay. It runs once
 * per photo, and from then on the analysis records it itself.
 *
 * It can only measure the file as it is now, which is right only when the
 * file did not change since it was analyzed. A file that Nextcloud says was
 * changed after its analysis gets "unknown". That mostly concerns what older
 * models found: a change of the file only resets the analysis of the current
 * one.
 *
 * Whether the analysis turned the picture by its EXIF orientation cannot
 * always be told any more, see ImageMeta::guessedLayout().
 */
class ImageMetaBackfillTask extends FaceRecognitionBackgroundTask {

	/** Images measured per query */
	private const BATCH = 100;

	/** @var ImageMapper */
	private $imageMapper;

	/** @var FileService */
	private $fileService;

	/** @var SettingsService */
	private $settingsService;

	public function __construct(ImageMapper     $imageMapper,
	                            FileService     $fileService,
	                            SettingsService $settingsService)
	{
		parent::__construct();

		$this->imageMapper     = $imageMapper;
		$this->fileService     = $fileService;
		$this->settingsService = $settingsService;
	}

	/**
	 * @inheritdoc
	 */
	public function description() {
		return "Record what the photos analyzed before were like";
	}

	/**
	 * @inheritdoc
	 */
	public function execute(FaceRecognitionContext $context) {
		$this->setContext($context);

		$measured = 0;
		foreach ($this->context->getEligibleUsers() as $userId) {
			if (!$this->settingsService->getUserEnabled($userId)) {
				continue;
			}

			$this->fileService->setupFS($userId);
			while (true) {
				$rows = $this->imageMapper->findUnmeasured($userId, self::BATCH);
				if (empty($rows)) {
					break;
				}

				// The images of one file are next to each other: the file is
				// read once for all the models that analyzed it.
				$byFile = [];
				foreach ($rows as $row) {
					$byFile[$row['file']][] = $row;
				}
				foreach ($byFile as $fileId => $images) {
					$this->measure($userId, (int) $fileId, $images);
					$measured += count($images);
					yield;
				}
				$this->fileService->clean();
			}
		}

		$this->logInfo(sprintf('Recorded what %d images were analyzed on', $measured));
		$this->context->propertyBag['ImageMetaBackfillTask_measured'] = $measured;
		return true;
	}

	/**
	 * @param array<int, array{id: int, last_processed_time: string|null}> $images the images of one file
	 */
	private function measure(string $userId, int $fileId, array $images): void {
		try {
			$file = $this->fileService->getFileById($fileId, $userId);
		} catch (\Throwable $e) {
			// Not reachable now. Unknown is the safe side: what the backup
			// has for the photo is then shown to the user instead of applied.
			// Left pending, it would be picked again and again.
			$this->logDebug('Cannot reach the file ' . $fileId . ': ' . $e->getMessage());
			$file = null;
		}
		$meta = null;
		$modifiedAt = null;
		if ($file instanceof File) {
			$modifiedAt = (int) $file->getMTime();
			$meta = $this->metaOf($file);
		}

		foreach ($images as $image) {
			$analyzedAt = $this->timestamp($image['last_processed_time']);
			if (is_null($meta) || is_null($analyzedAt) || ($modifiedAt > $analyzedAt)) {
				$this->imageMapper->setMetaState($image['id'], ImageMeta::STATE_UNKNOWN);
			} else {
				$this->imageMapper->setMeta($image['id'], $meta);
			}
		}
	}

	private function metaOf(File $file): ?ImageMeta {
		try {
			$path = $this->fileService->getLocalFile($file);
			if (is_null($path)) {
				return null;
			}
			$size = ImageUtil::sourceSize($path);
			if (is_null($size)) {
				return null;
			}
			$layout = ImageMeta::guessedLayout(ImageMeta::readOrientation($path, $file->getMimeType()), $file->getMimeType());
			return new ImageMeta((int) $size[0], (int) $size[1], (int) $file->getSize(), $layout['orientation'], $layout['rotated']);
		} catch (\Throwable $e) {
			$this->logDebug('Cannot measure the file ' . $file->getId() . ': ' . $e->getMessage());
			return null;
		}
	}

	private function timestamp(?string $dateTime): ?int {
		if (is_null($dateTime) || $dateTime === '') {
			return null;
		}
		try {
			return (new \DateTime($dateTime, new \DateTimeZone('UTC')))->getTimestamp();
		} catch (\Exception $e) {
			return null;
		}
	}
}
