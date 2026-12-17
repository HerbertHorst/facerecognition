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
 */
namespace OCA\FaceRecognition\Tests\Integration;

use OC\Files\View;

use OCA\FaceRecognition\BackgroundJob\Tasks\WaitlistTask;
use OCA\FaceRecognition\Command\MigrateCommand;
use OCA\FaceRecognition\Command\ResetCommand;
use OCA\FaceRecognition\Db\ClusterMapper;
use OCA\FaceRecognition\Db\Face;
use OCA\FaceRecognition\Db\FaceMapper;
use OCA\FaceRecognition\Db\ImageMapper;
use OCA\FaceRecognition\Db\PersonMapper;
use OCA\FaceRecognition\Db\WaitlistMapper;
use OCA\FaceRecognition\Helper\ImageMeta;
use OCA\FaceRecognition\Model\DlibCnnModel\DlibCnn5Model;
use OCA\FaceRecognition\Model\DlibHogModel\DlibHogModel;
use OCA\FaceRecognition\Model\ModelManager;
use OCA\FaceRecognition\Service\FileService;
use OCA\FaceRecognition\Service\ModelTransferService;
use OCA\FaceRecognition\Service\SettingsService;
use Symfony\Component\Console\Input\ArrayInput;
use Symfony\Component\Console\Output\BufferedOutput;

/**
 * A switch of the model deletes nothing, and the names come along: photo by
 * photo, as the new model analyzes them, by the rules of an import. The HOG
 * model analyzes first, and the CNN model takes over, both for real.
 *
 * @group DB
 */
class ModelTransferTest extends ManualFaceIntegrationTestCase {

	private const OLD = DlibHogModel::FACE_MODEL_ID;
	private const NEW = DlibCnn5Model::FACE_MODEL_ID;

	/** @var array<string, int> file ids by name */
	private $files = [];

	public function setUp(): void {
		parent::setUp();
		$this->setAppValue(SettingsService::REFINEMENT_ENABLED_KEY, 'false');
		$this->setAppValue(SettingsService::PREVIOUS_MODEL_KEY, '-1');
		$this->setAppValue(SettingsService::MODEL_SWITCH_KEY, '0');
		// The events of the files come from the hooks, which the bootstrap
		// of the tests clears.
		\OC::$server->get(\OC\Files\Node\HookConnector::class)->viewToNode();
		$this->loginAsUser($this->uid());
		// Through setAppValue(), so that the model is set back afterwards:
		// the tests that follow expect the default one.
		$this->setAppValue(SettingsService::CURRENT_MODEL_KEY, (string) self::OLD);

		// What the administrator sees counts every account of the server.
		$others = [];
		$this->container->query(\OCP\IUserManager::class)->callForAllUsers(function ($user) use (&$others) {
			if ($user->getUID() !== $this->uid() && $this->images()->countUserImages($user->getUID(), self::OLD) > 0) {
				$others[] = $user->getUID();
			}
		});
		$this->assertSame([], $others, 'Other accounts of the test server have photos in model ' . self::OLD . ': remove them first');
	}

	public function tearDown(): void {
		\OC_Hook::clear();
		parent::tearDown();
	}

	public function testTheNamesComeAlongPhotoByPhoto(): void {
		$this->decisionsOfTheOldModel();

		$this->assertTrue($this->container->query(ModelManager::class)->setDefault(self::NEW));
		$this->assertSame(self::OLD, $this->settings()->getPreviousFaceModel());
		$this->assertSame(['from' => self::OLD, 'analyzed' => 0, 'total' => 5], $this->transfer()->progress($this->uid()),
			'Before the background job ran, the user is told where the names went');

		// The new model knows the photos, and has not analyzed them yet.
		$this->scanImages();
		$this->runWaitlist();
		$this->assertSame(4, $this->waitlist()->countByState($this->uid())[WaitlistMapper::STATE_WAITING],
			'Every decision waits for its photo');
		$this->assertSame([], $this->names(self::NEW));
		$this->assertSame(['from' => self::OLD, 'analyzed' => 0, 'total' => 5], $this->transfer()->progress($this->uid()));

		$this->analyze(false);
		$this->runWaitlist();
		$this->assertSame(0, array_sum($this->waitlist()->countByState($this->uid())), 'Nothing is left to look at');

		$anna = $this->clustersOfFiles(['anna-1.jpg', 'anna-2.jpg']);
		$this->assertSame($anna[0], $anna[1], 'The faces of one cluster come along in one cluster');
		$this->assertSame('Anna', $this->nameOfCluster($anna[0]));
		$this->assertFalse((bool) $this->faceRow('anna-1.jpg')['is_manual'], 'A face named with its cluster stays one');

		$bernd = $this->faceRow('bernd.jpg');
		$this->assertSame('Bernd', $this->nameOfCluster((int) $bernd['cluster']));
		$this->assertTrue((bool) $bernd['is_manual'], 'What was set by hand stays set by hand');

		$hidden = $this->faceRow('hidden.jpg');
		$this->assertFalse($this->clusters()->find($this->uid(), (int) $hidden['cluster'])->getIsVisible());

		$this->runClustering();
		$this->assertSame(['Anna', 'Bernd'], $this->names(self::NEW));
		$this->assertNull($this->transfer()->progress($this->uid()), 'Done: nothing to show any more');

		// The old model keeps everything: switching back finds it.
		$this->assertSame(['Anna', 'Bernd'], $this->names(self::OLD));
		$this->assertTrue($this->container->query(ModelManager::class)->setDefault(self::OLD));
		$this->runWaitlist();
		$counts = $this->waitlist()->countByState($this->uid());
		$this->assertSame(0, array_sum($counts), 'Back in the old model, everything is there already: ' . json_encode($counts));
		$this->assertSame(['Anna', 'Bernd'], $this->names(self::OLD));
	}

	public function testWithoutNamesInTheOldModelThereIsNothingToTell(): void {
		$this->rewrite('carla.jpg', $this->lennaAt(6));
		$this->scanImages();
		$this->analyze(false);
		$this->container->query(ModelManager::class)->setDefault(self::NEW);
		$this->assertNull($this->transfer()->progress($this->uid()));
		$this->runWaitlist();
		$this->assertNull($this->transfer()->progress($this->uid()));
	}

	public function testOnlyOnceASwitch(): void {
		$this->decisionsOfTheOldModel();
		$this->container->query(ModelManager::class)->setDefault(self::NEW);
		$this->assertNotNull($this->transfer()->startIfDue($this->uid()));
		$this->assertNull($this->transfer()->startIfDue($this->uid()), 'The decisions are carried over once');
		$this->assertSame(4, array_sum($this->waitlist()->countByState($this->uid())));
	}

	/**
	 * Every switch carries the names over once: back and forth again too.
	 */
	public function testEverySwitchCarriesOverAgain(): void {
		$this->decisionsOfTheOldModel();
		$models = $this->container->query(ModelManager::class);
		$models->setDefault(self::NEW);
		$this->assertNotNull($this->transfer()->startIfDue($this->uid()));
		// Back and forth again, with no run of the background job in
		// between: a new switch all the same, carried over again.
		$models->setDefault(self::OLD);
		$models->setDefault(self::NEW);
		$this->assertTrue($this->transfer()->isDue($this->uid()), 'A new switch, though between the same models');
		$this->assertNotNull($this->transfer()->startIfDue($this->uid()));
	}

	public function testAPhotoChangedAfterTheSwitchWaitsForTheUser(): void {
		$this->decisionsOfTheOldModel();
		$this->container->query(ModelManager::class)->setDefault(self::NEW);

		// Changed before the new model even knows it: the old model's data
		// of it is from before.
		$this->rewrite('anna-2.jpg', $this->lennaAt(3, 80));
		$state = $this->images()->findMetaState($this->images()->findFromFile($this->uid(), self::OLD, $this->files['anna-2.jpg'])->getId());
		$this->assertSame(ImageMeta::STATE_CHANGED, $state['state']);

		$this->scanImages();
		$this->analyze(false);
		$this->runWaitlist();

		$this->assertSame('Anna', $this->nameOfCluster((int) $this->faceRow('anna-1.jpg')['cluster']));
		$this->assertNotSame('Anna', $this->nameOfCluster($this->faceRow('anna-2.jpg')['cluster'] ?? null),
			'Never by itself on a photo that changed');
		$review = $this->waitlist()->findByState($this->uid(), WaitlistMapper::STATE_REVIEW, 10);
		$this->assertCount(1, $review);
		$this->assertSame('anna-2.jpg', basename($review[0]['path']));
	}

	public function testMigrateCarriesClustersNamesAndWhatWasSetByHand(): void {
		$this->decisionsOfTheOldModel();
		$this->container->query(ModelManager::class)->setDefault(self::NEW);
		// The new model analyzed one photo already: it keeps it. The others
		// it only listed, as the background job does soon after a switch.
		$this->rewrite('carla.jpg', $this->lennaAt(6));
		$this->scanImages();
		$this->unlist(['anna-1.jpg', 'anna-2.jpg', 'bernd.jpg', 'hidden.jpg']);
		$this->analyze(false);
		$this->scanImages();
		$carlaFaces = $this->facesOf('carla.jpg', self::NEW);
		$this->assertCount(1, $carlaFaces);
		// And one photo changed since the old model analyzed it.
		$this->rewrite('anna-2.jpg', $this->lennaAt(3, 80));

		$this->container->query(FileService::class)->setupFS($this->uid());
		$output = new BufferedOutput();
		$status = $this->container->query(MigrateCommand::class)->run(new ArrayInput([
			'--model_id' => (string) self::OLD,
			'--user_id' => $this->uid(),
		]), $output);
		$text = $output->fetch();
		$this->assertSame(0, $status, $text);
		$this->assertStringContainsString('1 photo(s) changed since', $text);

		$this->assertStringContainsString('1 photo(s) the current model has already stay', $text);
		$this->assertSame($carlaFaces, $this->facesOf('carla.jpg', self::NEW), 'What the new model has stays');
		$this->assertFalse((bool) $this->images()->findFromFile($this->uid(), self::NEW, $this->files['anna-2.jpg'])->getIsProcessed(),
			'A changed photo is analyzed by the new model, not carried over');
		$this->assertSame([], $this->facesOf('anna-2.jpg', self::NEW));

		$anna = $this->faceRow('anna-1.jpg');
		$this->assertSame('Anna', $this->nameOfCluster((int) $anna['cluster']));
		$this->assertCount(128, $anna['descriptor'], 'Described by the new model');
		$bernd = $this->faceRow('bernd.jpg');
		$this->assertSame('Bernd', $this->nameOfCluster((int) $bernd['cluster']));
		$this->assertTrue((bool) $bernd['is_manual']);
		$this->assertFalse((bool) $bernd['is_groupable']);
		$hidden = $this->faceRow('hidden.jpg');
		$this->assertFalse($this->clusters()->find($this->uid(), (int) $hidden['cluster'])->getIsVisible());

		$image = $this->images()->findFromFile($this->uid(), self::NEW, $this->files['anna-1.jpg']);
		$this->assertNotNull($this->images()->findMeta($image->getId()), 'What the photo is like comes along');
		$this->assertTrue((bool) $image->getIsProcessed());
	}

	/**
	 * Migrating after a switch, while the names come along by themselves:
	 * they meet in the same clusters, and nothing is there twice.
	 */
	/**
	 * A photo changed where nobody saw it, such as on the disk, is told by
	 * its bytes: it is not carried over, the new model analyzes it.
	 */
	public function testMigrateTellsAChangeByTheBytesAlone(): void {
		$this->decisionsOfTheOldModel();
		$this->container->query(ModelManager::class)->setDefault(self::NEW);
		$this->rewrite('anna-1.jpg', $this->lennaAt(2, 80));
		// As if the change went by unseen: the old model still says it knows.
		$db = $this->container->query(\OCP\IDBConnection::class);
		$qb = $db->getQueryBuilder();
		$qb->update('facerecog_images')
			->set('meta_state', $qb->createNamedParameter(ImageMeta::STATE_KNOWN))
			->where($qb->expr()->eq('model', $qb->createNamedParameter(self::OLD)))
			->andWhere($qb->expr()->eq('file', $qb->createNamedParameter($this->files['anna-1.jpg'])))
			->executeStatement();

		$this->container->query(FileService::class)->setupFS($this->uid());
		$output = new BufferedOutput();
		$status = $this->container->query(MigrateCommand::class)->run(new ArrayInput([
			'--model_id' => (string) self::OLD,
			'--user_id' => $this->uid(),
		]), $output);
		$text = $output->fetch();
		$this->assertSame(0, $status, $text);
		$this->assertStringContainsString('1 photo(s) changed since', $text);
		$this->assertSame([], $this->facesOf('anna-1.jpg', self::NEW), 'Not carried over');
		$this->assertCount(1, $this->facesOf('anna-2.jpg', self::NEW), 'The others are');
	}

	public function testMigrateAndTheTransferTogetherMakeNothingTwice(): void {
		$this->decisionsOfTheOldModel();
		// And Carla's face was taken out of every person.
		$this->faces()->markDetached($this->facesOf('carla.jpg', self::OLD)[0]);
		$this->container->query(ModelManager::class)->setDefault(self::NEW);
		$this->scanImages();

		$this->container->query(FileService::class)->setupFS($this->uid());
		$output = new BufferedOutput();
		$status = $this->container->query(MigrateCommand::class)->run(new ArrayInput([
			'--model_id' => (string) self::OLD,
			'--user_id' => $this->uid(),
		]), $output);
		$this->assertSame(0, $status, $output->fetch());

		$this->runWaitlist();
		$counts = $this->waitlist()->countByState($this->uid());
		$this->assertSame(0, array_sum($counts), 'Everything was there already: ' . json_encode($counts));
		$import = $this->container->query(\OCA\FaceRecognition\Db\ImportMapper::class)->findLast($this->uid());
		$this->assertSame(ModelTransferService::SOURCE_PREFIX . self::OLD, $import['source']);
		$this->assertSame(0, (int) $import['applied']);
		$this->assertSame(5, (int) $import['already']);

		$anna = $this->clustersOfFiles(['anna-1.jpg', 'anna-2.jpg']);
		$this->assertSame($anna[0], $anna[1]);
		$named = array_filter($this->clusters()->findAll($this->uid(), self::NEW), function ($cluster) {
			return !is_null($cluster->getPerson());
		});
		$this->assertCount(2, $named, 'Anna and Bernd, once each');
		$hidden = array_filter($this->clusters()->findAll($this->uid(), self::NEW), function ($cluster) {
			return !$cluster->getIsVisible();
		});
		$this->assertCount(1, $hidden, 'The hidden one, once');
		$this->assertSame(['Anna', 'Bernd'], $this->names(self::NEW));
		$carla = $this->faceRow('carla.jpg');
		$this->assertTrue((bool) $carla['is_detached'], 'A face taken out of every person stays out');
		$this->assertNull($carla['cluster']);
	}

	public function testDeletingThePreviousModelCarriesItsNamesOverFirst(): void {
		$this->decisionsOfTheOldModel();
		$this->container->query(ModelManager::class)->setDefault(self::NEW);

		// Right away, before any run of the background job.
		$output = new BufferedOutput();
		$command = $this->container->query(ResetCommand::class);
		$input = new ArrayInput(['--model' => true, '--model_id' => (string) self::OLD, '--user_id' => $this->uid()]);
		$input->setInteractive(false);
		$this->answerYes($input);
		$status = $command->run($input, $output);
		$text = $output->fetch();
		$this->assertSame(0, $status, $text);
		$this->assertStringContainsString('carried over to the current model first', $text);
		$this->assertSame([], $this->names(self::OLD), 'The old model is gone');
		$this->assertSame(0, $this->images()->countUserImages($this->uid(), self::OLD));

		$this->scanImages();
		$this->analyze(false);
		$this->runWaitlist();
		$this->assertSame(['Anna', 'Bernd'], $this->names(self::NEW), 'Nothing was lost');
	}

	/**
	 * The previous model keeps the photos deleted after the switch, as
	 * nothing removes them there: they hold up neither the notice of the
	 * user nor the button of the administrator.
	 */
	public function testAPhotoDeletedAfterTheSwitchHoldsNothingUp(): void {
		$this->decisionsOfTheOldModel();
		$this->container->query(ModelManager::class)->setDefault(self::NEW);
		$this->scanImages();
		$this->runWaitlist();

		$state = $this->transfer()->previousModelState();
		$this->assertFalse($state['done'], 'Nothing is analyzed yet: ' . json_encode($state));
		$this->assertSame(1, $state['waiting']);

		(new View('/' . $this->uid() . '/files'))->unlink('carla.jpg');
		$this->assertSame(4, $this->images()->countUserImages($this->uid(), self::NEW));
		$this->assertSame(5, $this->images()->countUserImages($this->uid(), self::OLD), 'The old model keeps it');

		$this->scanImages();
		$this->analyze(false);
		$this->runWaitlist();

		$this->assertNull($this->transfer()->progress($this->uid()), 'Done, though the old model had one photo more');
		$state = $this->transfer()->previousModelState();
		$this->assertTrue($state['done'], json_encode($state));
		$this->assertSame(5, $state['images']);
		// Counted over all accounts: the others of the server are analyzed.
		$others = $this->images()->countImages(self::NEW) - 4;
		$this->assertSame($others + 4, $state['analyzed']);
		$this->assertSame($others + 4, $state['total'], 'Once the new model found all photos, it is the count');
	}

	/**
	 * An account with the analysis switched off never gets through: it does
	 * not hold up the deleting, which carries its names over first.
	 */
	public function testAnAccountWithTheAnalysisOffHoldsNothingUp(): void {
		$this->decisionsOfTheOldModel();
		$this->container->query(ModelManager::class)->setDefault(self::NEW);
		$this->settings()->setUserEnabled(false, $this->uid());

		$this->runWaitlist();
		$state = $this->transfer()->previousModelState();
		$this->assertTrue($state['done'], json_encode($state));
		$this->assertSame(1, $state['due'], 'The background job does not carry over for it');

		$this->assertSame(1, $this->transfer()->deleteModel(self::OLD));
		$this->assertSame(4, array_sum($this->waitlist()->countByState($this->uid())),
			'Its names wait for the analysis to be switched on');
		$this->assertSame([], $this->names(self::OLD));
		$this->assertNull($this->transfer()->previousModelState(), 'Nothing is left to offer');
		$this->assertSame(SettingsService::FALLBACK_CURRENT_MODEL, $this->settings()->getPreviousFaceModel());
	}

	public function testTheCurrentModelIsNotDeletedByItsNumber(): void {
		$this->expectException(\InvalidArgumentException::class);
		$this->transfer()->deleteModel(self::OLD);
	}

	// --- Helpers ------------------------------------------------------------

	/**
	 * Five photos of the same face, analyzed by the old model: two named Anna
	 * with their cluster, one set by hand to Bernd, one hidden, and Carla's,
	 * which nobody named.
	 */
	private function decisionsOfTheOldModel(): void {
		foreach (['anna-1.jpg' => 2, 'anna-2.jpg' => 3, 'bernd.jpg' => 4, 'hidden.jpg' => 5, 'carla.jpg' => 6] as $name => $factor) {
			$this->rewrite($name, $this->lennaAt($factor));
		}
		$this->scanImages();
		$this->analyze(false);
		$this->runClustering();
		foreach (array_keys($this->files) as $name) {
			$this->assertCount(1, $this->facesOf($name, self::OLD), 'The old model finds the face of ' . $name);
		}

		$cluster = (int) $this->faceRow('anna-1.jpg', self::OLD)['cluster'];
		$this->assertSame($cluster, (int) $this->faceRow('anna-2.jpg', self::OLD)['cluster']);
		$this->clusters()->setPerson($cluster, $this->persons()->findOrCreateByName($this->uid(), 'Anna')->getId());

		$bernd = $this->clusters()->create($this->uid(), self::OLD);
		$this->clusters()->setPerson($bernd, $this->persons()->findOrCreateByName($this->uid(), 'Bernd')->getId());
		$this->faces()->placeFace($this->facesOf('bernd.jpg', self::OLD)[0], $bernd, false);

		$hidden = $this->clusters()->create($this->uid(), self::OLD);
		$this->clusters()->attachFaces($this->facesOf('hidden.jpg', self::OLD), $hidden);
		$this->clusters()->setVisibility($hidden, false);

		// Carla's face goes with nobody.
		$this->faces()->placeFace($this->facesOf('carla.jpg', self::OLD)[0], null, true);
		$this->setColumns($this->facesOf('carla.jpg', self::OLD)[0], ['is_manual' => false]);
	}

	/** Takes the photos off the list of the new model, as if it did not know them yet. */
	private function unlist(array $names): void {
		$db = $this->container->query(\OCP\IDBConnection::class);
		$qb = $db->getQueryBuilder();
		$qb->delete('facerecog_images')
			->where($qb->expr()->eq('model', $qb->createNamedParameter(self::NEW)))
			->andWhere($qb->expr()->in('file', $qb->createNamedParameter(array_map(function (string $name): int {
				return $this->files[$name];
			}, $names), \OCP\DB\QueryBuilder\IQueryBuilder::PARAM_INT_ARRAY)))
			->executeStatement();
	}

	/** lenna.jpg scaled, with the given JPEG quality: other bytes, the same picture */
	private function lennaAt(int $factor, int $quality = 95): string {
		$source = imagecreatefromstring($this->lenna());
		$scaled = imagescale($source, 158 * $factor, 158 * $factor);
		ob_start();
		imagejpeg($scaled, null, $quality);
		return ob_get_clean();
	}

	private function rewrite(string $name, string $data): void {
		$view = new View('/' . $this->uid() . '/files');
		$view->file_put_contents($name, $data);
		$this->files[$name] = (int) $view->getFileInfo($name)->getId();
	}

	/** @return int[] the faces of the photo in the model */
	private function facesOf(string $name, int $modelId): array {
		return array_map(function (Face $face): int {
			return (int) $face->getId();
		}, $this->faces()->findFromFile($this->uid(), $modelId, $this->files[$name]));
	}

	/** The row of the one face of the photo in the model, the new one by default */
	private function faceRow(string $name, int $modelId = self::NEW): ?array {
		$faces = $this->facesOf($name, $modelId);
		$this->assertCount(1, $faces, 'One face on ' . $name . ' in model ' . $modelId);
		return $this->row($faces[0]);
	}

	/** @return int[] */
	private function clustersOfFiles(array $names): array {
		return array_map(function (string $name): int {
			return (int) $this->faceRow($name)['cluster'];
		}, $names);
	}

	/** @return string[] the names of the persons of the model */
	private function names(int $modelId): array {
		$names = array_map(function ($person) {
			return $person->getName();
		}, $this->persons()->findAll($this->uid(), $modelId));
		sort($names);
		return array_values(array_unique($names));
	}

	private function runWaitlist(): void {
		$this->context->user = $this->user;
		$generator = $this->container->query(WaitlistTask::class)->execute($this->context);
		foreach ($generator as $_) {
		}
		$this->assertTrue($generator->getReturn());
	}

	private function answerYes(ArrayInput $input): void {
		$stream = fopen('php://memory', 'r+');
		fwrite($stream, "y\n");
		rewind($stream);
		$input->setStream($stream);
		$input->setInteractive(true);
	}

	private function uid(): string {
		return $this->user->getUID();
	}

	private function settings(): SettingsService {
		return $this->container->query(SettingsService::class);
	}

	private function transfer(): ModelTransferService {
		return $this->container->query(ModelTransferService::class);
	}

	private function clusters(): ClusterMapper {
		return $this->container->query(ClusterMapper::class);
	}

	private function persons(): PersonMapper {
		return $this->container->query(PersonMapper::class);
	}

	private function faces(): FaceMapper {
		return $this->container->query(FaceMapper::class);
	}

	private function images(): ImageMapper {
		return $this->container->query(ImageMapper::class);
	}

	private function waitlist(): WaitlistMapper {
		return $this->container->query(WaitlistMapper::class);
	}
}
