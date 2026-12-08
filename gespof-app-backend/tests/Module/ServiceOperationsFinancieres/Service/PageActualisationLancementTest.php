<?php

declare(strict_types=1);

namespace App\Tests\Module\ServiceOperationsFinancieres\Service;

use App\Module\ServiceOperationsFinancieres\Commun\Oracle\OracleLectureDirecteService;
use App\Module\ServiceOperationsFinancieres\Commun\Oracle\SofPageOracleCatalogue;
use App\Module\ServiceOperationsFinancieres\Commun\Page\Repository\OracleSnapshotRepository;
use App\Module\ServiceOperationsFinancieres\Commun\Page\Repository\PageActualisationRepository;
use App\Module\ServiceOperationsFinancieres\Commun\Page\Repository\PageSnapshotRepository;
use App\Module\ServiceOperationsFinancieres\Commun\Page\Service\PageActualisationService;
use App\Module\ServiceOperationsFinancieres\Commun\Page\Service\PageMetierBridge;
use App\Module\ServiceOperationsFinancieres\Commun\Page\Service\PageSnapshotLecteur;
use App\Module\ServiceOperationsFinancieres\Commun\Support\PlageDates;
use App\Module\ServiceOperationsFinancieres\Entite\Page\PageActualisation;
use App\Module\ServiceOperationsFinancieres\Message\ActualiserPageMessage;
use App\Module\ServiceOperationsFinancieres\Recettes\RapprochementService;
use App\Shared\Config\AppConfig;
use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Lock\LockFactory;
use Symfony\Component\Lock\Store\InMemoryStore;
use Symfony\Component\Messenger\Envelope;
use Symfony\Component\Messenger\MessageBusInterface;

/**
 * Lancement d'une actualisation de page : job créé puis message Messenger (plus de processus
 * détaché), un seul job par page + plage, relance si le job précédent n'a jamais démarré.
 */
final class PageActualisationLancementTest extends TestCase
{
    private PageActualisationRepository&MockObject $repository;
    private EntityManagerInterface&MockObject $em;
    private MessageBusInterface&MockObject $bus;
    private InMemoryStore $store;
    private PlageDates $plage;
    private string $pageCode;

    protected function setUp(): void
    {
        $this->repository = $this->createMock(PageActualisationRepository::class);
        $this->em = $this->createMock(EntityManagerInterface::class);
        $this->bus = $this->createMock(MessageBusInterface::class);
        $this->store = new InMemoryStore();
        $this->plage = new PlageDates(new \DateTimeImmutable('2025-01-01'), new \DateTimeImmutable('2025-01-31'), null);
        $this->pageCode = SofPageOracleCatalogue::RECETTES_DOUANES_RAPPROCHEMENT;
    }

    public function testCreeLeJobEtEnvoieLeMessageSansProcessusDetache(): void
    {
        $this->repository->method('enCoursPourPage')->willReturn(null);
        $this->em->expects(self::once())->method('persist')->willReturnCallback(
            static fn (PageActualisation $job) => (new \ReflectionProperty(PageActualisation::class, 'id'))->setValue($job, 42),
        );
        $this->bus->expects(self::once())->method('dispatch')
            ->with(self::callback(static fn (ActualiserPageMessage $m): bool => $m->actualisationId === 42))
            ->willReturnCallback(static fn (object $m): Envelope => new Envelope($m));

        $reponse = $this->service()->lancer($this->pageCode, $this->plage);

        self::assertSame(42, $reponse['id']);
        self::assertSame(PageActualisation::ETAT_EN_COURS, $reponse['etat']);
        self::assertVerrouLibere();
    }

    public function testRenvoieLeJobDejaEnCoursSansEnCreerUnAutre(): void
    {
        $existant = $this->job(ageSecondes: 10);
        (new \ReflectionProperty(PageActualisation::class, 'id'))->setValue($existant, 7);
        $this->repository->method('enCoursPourPage')->willReturn($existant);
        $this->em->expects(self::never())->method('persist');
        $this->bus->expects(self::never())->method('dispatch');

        $reponse = $this->service()->lancer($this->pageCode, $this->plage);

        self::assertSame(7, $reponse['id']);
        self::assertVerrouLibere();
    }

    public function testJobJamaisDemarreEstEchoueEtRemplace(): void
    {
        $bloque = $this->job(ageSecondes: 120);
        $this->repository->method('enCoursPourPage')->willReturn($bloque);
        $this->em->expects(self::once())->method('persist');
        $this->bus->expects(self::once())->method('dispatch')
            ->willReturnCallback(static fn (object $m): Envelope => new Envelope($m));

        $this->service()->lancer($this->pageCode, $this->plage);

        self::assertSame(PageActualisation::ETAT_ERREUR, $bloque->getEtat());
        self::assertStringContainsString('worker Messenger', (string) $bloque->getMessage());
        self::assertVerrouLibere();
    }

    public function testLeVerrouEstLibereMemeEnCasDErreur(): void
    {
        $this->repository->method('enCoursPourPage')->willThrowException(new \RuntimeException('base indisponible'));

        try {
            $this->service()->lancer($this->pageCode, $this->plage);
            self::fail('Exception attendue');
        } catch (\RuntimeException) {
        }

        self::assertVerrouLibere();
    }

    private function assertVerrouLibere(): void
    {
        $verrou = (new LockFactory($this->store))->createLock(sprintf(
            'sof_page_actualisation:%s:%s:%s',
            $this->pageCode,
            $this->plage->debutIso(),
            $this->plage->finIso(),
        ));
        self::assertTrue($verrou->acquire(false), 'Le verrou page + plage doit être libéré.');
        $verrou->release();
    }

    private function job(int $ageSecondes): PageActualisation
    {
        $job = new PageActualisation($this->pageCode, $this->plage->debut, $this->plage->fin);
        (new \ReflectionProperty(PageActualisation::class, 'creeLe'))
            ->setValue($job, new \DateTimeImmutable(sprintf('-%d seconds', $ageSecondes)));

        return $job;
    }

    private function service(): PageActualisationService
    {
        $sansConstructeur = static fn (string $classe): object => (new \ReflectionClass($classe))->newInstanceWithoutConstructor();

        return new PageActualisationService(
            $this->repository,
            $this->createStub(PageSnapshotRepository::class),
            $this->createStub(OracleSnapshotRepository::class),
            $sansConstructeur(PageSnapshotLecteur::class),
            $sansConstructeur(PageMetierBridge::class),
            $sansConstructeur(OracleLectureDirecteService::class),
            $this->createStub(RapprochementService::class),
            $this->em,
            $this->bus,
            new LockFactory($this->store),
            new AppConfig('/projet', 'test', 'http://localhost', '.*'),
        );
    }
}
