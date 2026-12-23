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
namespace OCA\FaceRecognition\Controller;

use OCP\AppFramework\Controller;
use OCP\AppFramework\Db\DoesNotExistException;
use OCP\AppFramework\Http;
use OCP\AppFramework\Http\Attribute\NoAdminRequired;
use OCP\AppFramework\Http\JSONResponse;
use OCP\AppFramework\Utility\ITimeFactory;
use OCP\Files\File;
use OCP\Files\IRootFolder;
use OCP\IL10N;
use OCP\IRequest;
use OCP\IURLGenerator;

use OCA\FaceRecognition\Db\ImportMapper;
use OCA\FaceRecognition\Db\WaitlistMapper;
use OCA\FaceRecognition\Service\BackupService;
use OCA\FaceRecognition\Service\ImportService;
use OCA\FaceRecognition\Service\ModelTransferService;
use OCA\FaceRecognition\Service\SettingsService;
use OCA\FaceRecognition\Service\WaitlistService;

/**
 * The backup of the own account: export, automatic backup, import, and the
 * waitlist of what the user has to look at.
 */
class BackupController extends Controller {

	/** Entries of the waitlist per page */
	private const PAGE = 20;

	/** Entries taken at once per request */
	private const ACCEPT_AT_ONCE = 200;

	/** @var BackupService */
	private $backupService;

	/** @var ImportService */
	private $importService;

	/** @var WaitlistService */
	private $waitlistService;

	/** @var WaitlistMapper */
	private $waitlistMapper;

	/** @var ImportMapper */
	private $importMapper;

	/** @var SettingsService */
	private $settingsService;

	/** @var IRootFolder */
	private $rootFolder;

	/** @var ModelTransferService */
	private $modelTransfer;

	/** @var IURLGenerator */
	private $urlGenerator;

	/** @var ITimeFactory */
	private $timeFactory;

	/** @var IL10N */
	private $l10n;

	/** @var string|null */
	private $userId;

	public function __construct($appName,
	                            IRequest        $request,
	                            BackupService   $backupService,
	                            ImportService   $importService,
	                            WaitlistService $waitlistService,
	                            WaitlistMapper  $waitlistMapper,
	                            ImportMapper    $importMapper,
	                            SettingsService $settingsService,
	                            IRootFolder     $rootFolder,
	                            IURLGenerator   $urlGenerator,
	                            ITimeFactory    $timeFactory,
	                            IL10N           $l10n,
	                            ModelTransferService $modelTransfer,
	                            $userId)
	{
		parent::__construct($appName, $request);

		$this->modelTransfer   = $modelTransfer;

		$this->backupService   = $backupService;
		$this->importService   = $importService;
		$this->waitlistService = $waitlistService;
		$this->waitlistMapper  = $waitlistMapper;
		$this->importMapper    = $importMapper;
		$this->settingsService = $settingsService;
		$this->rootFolder      = $rootFolder;
		$this->urlGenerator    = $urlGenerator;
		$this->timeFactory     = $timeFactory;
		$this->l10n            = $l10n;
		$this->userId          = $userId;
	}

	/**
	 * Where the backup of the account stands: the automatic backup, the last
	 * backup, the last import and the waitlist.
	 */
	#[NoAdminRequired]
	public function status(): JSONResponse {
		$last = $this->settingsService->getLastBackup($this->userId);
		$import = $this->importMapper->findLast($this->userId);
		if (!is_null($import)) {
			$import['waitlist'] = $this->waitlistMapper->countByState($this->userId, $import['id']);
			// Carried over from the previous model, not imported from a file.
			$import['model'] = ModelTransferService::modelOf((string) $import['source']);
		}
		// While the names of the previous model come along, what waits for
		// its photo waits for the analysis, which is still going on: nothing
		// to ask about yet.
		$transfer = $this->modelTransfer->progress($this->userId);

		return new JSONResponse([
			'enabled' => $this->settingsService->getUserEnabled($this->userId),
			'autoBackup' => $this->settingsService->getUserAutoBackup($this->userId),
			'last' => is_null($last) ? null : [
				'path' => $last['path'],
				'time' => $last['time'],
				'url' => $this->fileUrl($last['path']),
			],
			'folder' => BackupService::FOLDER,
			'import' => $import,
			'transfer' => $transfer,
			'waitlist' => $this->waitlistMapper->countByState($this->userId),
			'old' => is_null($transfer)
				? $this->waitlistMapper->countOld($this->userId, $this->timeFactory->getTime() - WaitlistService::KEEP_ASKING_AFTER)
				: 0,
		]);
	}

	#[NoAdminRequired]
	public function setAutoBackup(bool $enabled): JSONResponse {
		$this->settingsService->setUserAutoBackup($enabled, $this->userId);
		return new JSONResponse(['autoBackup' => $enabled]);
	}

	/**
	 * "Export now": always writes a backup.
	 */
	#[NoAdminRequired]
	public function export(): JSONResponse {
		$result = $this->backupService->export($this->userId);
		$result['url'] = $this->fileUrl($result['path']);
		return new JSONResponse($result);
	}

	/**
	 * The backup before something deletes names: written only when the last
	 * one does not hold the decisions of now, or is gone.
	 */
	#[NoAdminRequired]
	public function safety(): JSONResponse {
		$result = $this->backupService->backupIfChanged($this->userId, BackupService::KIND_SAFETY);
		$result['url'] = $this->fileUrl($result['path']);
		return new JSONResponse($result);
	}

	/**
	 * What a backup holds and what of it fits, before anything is imported.
	 */
	#[NoAdminRequired]
	public function preview(string $path): JSONResponse {
		try {
			$backup = $this->importService->readFile($this->userId, $path);
		} catch (\InvalidArgumentException $e) {
			return new JSONResponse(['message' => $this->messageOf($e)], Http::STATUS_BAD_REQUEST);
		}
		return new JSONResponse($this->importService->preview($this->userId, $backup) + ['path' => $path]);
	}

	/**
	 * Imports a backup: puts it on the waitlist, from where the background
	 * job applies it.
	 *
	 * @param array<string, array{skip?: bool, to?: string}> $persons
	 */
	#[NoAdminRequired]
	public function import(string $path, string $scope, array $persons = []): JSONResponse {
		if (!$this->settingsService->getUserEnabled($this->userId)) {
			return new JSONResponse(['message' => $this->l10n->t('The analysis is switched off')], Http::STATUS_BAD_REQUEST);
		}
		try {
			$backup = $this->importService->readFile($this->userId, $path);
			$importId = $this->importService->start($this->userId, $backup, $scope, $persons, $path);
		} catch (\InvalidArgumentException $e) {
			return new JSONResponse(['message' => $this->messageOf($e)], Http::STATUS_BAD_REQUEST);
		}
		return new JSONResponse(['import' => $this->importMapper->findLast($this->userId), 'id' => $importId]);
	}

	/**
	 * A page of the waitlist entries in one state, with what the user needs
	 * to decide about each: the photo, where the face was, and the faces that
	 * are there now.
	 */
	#[NoAdminRequired]
	public function waitlist(string $state, int $offset = 0, bool $old = false): JSONResponse {
		if (!in_array($state, WaitlistMapper::STATES, true)) {
			return new JSONResponse(['message' => 'Unknown state'], Http::STATUS_BAD_REQUEST);
		}
		$olderThan = $old ? $this->timeFactory->getTime() - WaitlistService::KEEP_ASKING_AFTER : null;
		$recheck = !$old && in_array($state, [WaitlistMapper::STATE_REVIEW, WaitlistMapper::STATE_CONFLICT, WaitlistMapper::STATE_NOT_FOUND], true);
		$entries = [];
		foreach ($this->waitlistMapper->findByState($this->userId, $state, self::PAGE, max(0, $offset), $olderThan) as $entry) {
			if ($recheck) {
				// What the clustering or the user settled since the last look
				// is not shown again.
				try {
					$this->waitlistService->evaluate($entry);
				} catch (\Throwable $e) {
					// Shown as it was.
				}
				$entry = $this->waitlistMapper->find($this->userId, (int) $entry['id']);
				if (is_null($entry) || $entry['state'] !== $state) {
					continue;
				}
			}
			$entries[] = $this->describe($entry);
		}
		if ($recheck) {
			$this->waitlistService->finishImports($this->userId);
		}
		return new JSONResponse([
			'entries' => $entries,
			'total' => $old ? $this->waitlistMapper->countOld($this->userId, (int) $olderThan)
				: $this->waitlistMapper->countByState($this->userId)[$state],
			'offset' => $offset,
			'page' => self::PAGE,
		]);
	}

	/**
	 * The user takes the decision of an entry: on the given face, or as a
	 * marking where the face was.
	 */
	#[NoAdminRequired]
	public function accept(int $id, ?int $face = null): JSONResponse {
		try {
			$this->waitlistService->accept($this->userId, $id, $face);
		} catch (DoesNotExistException $e) {
			return new JSONResponse(['message' => $this->messageOf($e)], Http::STATUS_NOT_FOUND);
		} catch (\InvalidArgumentException $e) {
			return new JSONResponse(['message' => $this->messageOf($e)], Http::STATUS_BAD_REQUEST);
		}
		return new JSONResponse(['waitlist' => $this->waitlistMapper->countByState($this->userId)]);
	}

	/**
	 * Takes the entries to look at for which one face is at the place, a
	 * part at a time: the page asks again with the last id until done.
	 */
	#[NoAdminRequired]
	public function acceptAll(string $state, int $after = 0): JSONResponse {
		try {
			$result = $this->waitlistService->acceptAllSingle($this->userId, $state, $after, self::ACCEPT_AT_ONCE);
		} catch (\InvalidArgumentException $e) {
			return new JSONResponse(['message' => $this->messageOf($e)], Http::STATUS_BAD_REQUEST);
		}
		$result['waitlist'] = $this->waitlistMapper->countByState($this->userId);
		return new JSONResponse($result);
	}

	/**
	 * The user discards entries: the given ones, or all of a state.
	 *
	 * @param int[] $ids
	 */
	#[NoAdminRequired]
	public function discard(array $ids = [], ?string $state = null): JSONResponse {
		if (!is_null($state)) {
			if (!in_array($state, [WaitlistMapper::STATE_UNUSABLE, WaitlistMapper::STATE_NOT_FOUND,
				WaitlistMapper::STATE_CONFLICT, WaitlistMapper::STATE_REVIEW], true)) {
				return new JSONResponse(['message' => 'These cannot be discarded all at once'], Http::STATUS_BAD_REQUEST);
			}
			$this->waitlistMapper->deleteState($this->userId, $state);
		} else {
			$this->waitlistService->discard($this->userId, array_map('intval', $ids));
		}
		$this->waitlistService->finishImports($this->userId);
		return new JSONResponse(['waitlist' => $this->waitlistMapper->countByState($this->userId)]);
	}

	/**
	 * What waits for longer than 30 days: kept, and not asked about again,
	 * or discarded.
	 */
	#[NoAdminRequired]
	public function old(bool $keep): JSONResponse {
		$now = $this->timeFactory->getTime();
		$olderThan = $now - WaitlistService::KEEP_ASKING_AFTER;
		if ($keep) {
			$this->waitlistMapper->keepOld($this->userId, $olderThan, $now);
		} else {
			$this->waitlistMapper->deleteOld($this->userId, $olderThan);
		}
		return new JSONResponse(['waitlist' => $this->waitlistMapper->countByState($this->userId), 'old' => 0]);
	}

	/**
	 * An entry for the page: what the service says, and where to see it.
	 */
	private function describe(array $entry): array {
		$described = $this->waitlistService->describe($entry);
		$described['name'] = is_null($described['path']) ? null : basename($described['path']);
		$described['preview'] = null;
		$described['file'] = null;
		if (!is_null($described['fileId'])) {
			// By file id: core.Preview.getPreview wants a path and answers 400.
			$described['preview'] = $this->urlGenerator->linkToRoute('core.Preview.getPreviewByFileId', [
				'fileId' => $described['fileId'],
				'x' => 1024,
				'y' => 1024,
				'a' => 1,
				'v' => $described['etag'],
			]);
			$described['file'] = $this->urlGenerator->linkToRoute('files.view.index', [
				'dir' => dirname('/' . $described['path']),
				'scrollto' => basename($described['path']),
			]);
		}
		foreach ($described['candidates'] as &$candidate) {
			$candidate['thumb'] = $this->urlGenerator->linkToRoute('facerecognition.face.getThumb', ['id' => $candidate['id'], 'size' => 64]);
		}
		unset($candidate);
		return $described;
	}

	/**
	 * The message of a refusal of the services, in the language of the user.
	 * They are written in English for occ.
	 */
	private function messageOf(\Exception $e): string {
		return $this->l10n->t($e->getMessage());
	}

	private function fileUrl(string $path): ?string {
		try {
			$file = $this->rootFolder->getUserFolder($this->userId)->get($path);
		} catch (\Exception $e) {
			return null;
		}
		if (!($file instanceof File)) {
			return null;
		}
		return $this->urlGenerator->linkToRoute('files.view.index', [
			'dir' => dirname('/' . $path),
			'scrollto' => $file->getName(),
		]);
	}
}
