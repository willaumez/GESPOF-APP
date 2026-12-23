<?php

declare(strict_types=1);

namespace App\Tests\Module\ServiceOperationsFinancieres\Commun\Page;

use App\Module\ServiceOperationsFinancieres\Commun\Oracle\AnnulationChargements;
use Symfony\Component\Cache\Adapter\ArrayAdapter;
use App\Module\ServiceOperationsFinancieres\Commun\Oracle\OracleLectureDirecteService;
use App\Module\ServiceOperationsFinancieres\Commun\Oracle\SofPageOracleCatalogue;
use App\Module\ServiceOperationsFinancieres\Commun\Page\Repository\OracleSnapshotRepository;
use App\Module\ServiceOperationsFinancieres\Commun\Page\Repository\PageActualisationRepository;
use App\Module\ServiceOperationsFinancieres\Commun\Page\Repository\PageSnapshotRepository;
use App\Module\ServiceOperationsFinancieres\Commun\Page\Service\PageActualisationService;
use App\Module\ServiceOperationsFinancieres\Commun\Page\Service\PageMetierBridge;
use App\Module\ServiceOperationsFinancieres\Commun\Page\Service\PageSnapshotLecteur;
use App\Module\ServiceOperationsFinancieres\Commun\Page\Service\SynchronisationAutomatiquePageService;
use App\Module\ServiceOperationsFinancieres\Commun\Support\PlageDates;
use App\Module\ServiceOperationsFinancieres\Entite\Page\PageActualisation;
use App\Module\ServiceOperationsFinancieres\Entite\Periode;
use App\Module\ServiceOperationsFinancieres\Enum\StatutPeriode;
use App\Module\ServiceOperationsFinancieres\Recettes\RapprochementService;
use App\Module\ServiceOperationsFinancieres\Referentiels\Service\ComptesExtractionPrerequis;
use App\Module\ServiceOperationsFinancieres\Referentiels\Service\ComptesExtractionProvider;
use App\Shared\Config\AppConfig;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\Persistence\ManagerRegistry;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Log\NullLogger;
use Symfony\Component\Lock\LockFactory;
use Symfony\Component\Lock\Store\InMemoryStore;
use Symfony\Component\Messenger\MessageBusInterface;

/**
 * Cas où la synchronisation automatique ne touche à rien : période non ouverte, actualisation
 * déjà ouverte sur la page. Aucune lecture Oracle, aucune écriture, aucun message.
 */
final class SynchronisationAutomatiquePageServiceTest extends TestCase
{
    private PageActualisationRepository&MockObject $repository;
    private EntityManagerInterface&MockObject $em;
    private MessageBusInterface&MockObject $bus;

    protected function setUp(): void
    {
        $this->repository = $this->createMock(PageActualisationRepository::class);
        $this->em = $this->createMock(EntityManagerInterface::class);
        $this->bus = $this->createMock(MessageBusInterface::class);
        $this->bus->expects(self::never())->method('dispatch');
    }

    public function testUnePeriodeValideeEstSauteeSansCreerDeJob(): void
    {
        $this->repository->expects(self::never())->method('enCoursPourPage');
        $this->em->expects(self::never())->method('persist');

        $resultat = $this->service()->synchroniser(
            SofPageOracleCatalogue::DEPENSES_PERSONNEL_RCDD,
            $this->plage(StatutPeriode::VALIDEE),
        );

        self::assertSame(SynchronisationAutomatiquePageService::SAUTE, $resultat['statut']);
        self::assertStringContainsString('Validée', $resultat['message']);
        self::assertNull($resultat['job_id']);
    }

    public function testUnePlageSansPeriodeEstSautee(): void
    {
        $this->em->expects(self::never())->method('persist');

        $resultat = $this->service()->synchroniser(
            SofPageOracleCatalogue::DEPENSES_PERSONNEL_RCDD,
            new PlageDates(new \DateTimeImmutable('2022-03-01'), new \DateTimeImmutable('2022-03-31')),
        );

        self::assertSame(SynchronisationAutomatiquePageService::SAUTE, $resultat['statut']);
    }

    public function testUneActualisationDejaOuverteEstLaissee(): void
    {
        $plage = $this->plage(StatutPeriode::OUVERTE);
        $ouverte = new PageActualisation(SofPageOracleCatalogue::DEPENSES_PERSONNEL_RCDD, $plage->debut, $plage->fin);
        $this->repository->method('enCoursPourPage')->willReturn($ouverte);
        $this->em->expects(self::never())->method('persist');

        $resultat = $this->service()->synchroniser(SofPageOracleCatalogue::DEPENSES_PERSONNEL_RCDD, $plage);

        self::assertSame(SynchronisationAutomatiquePageService::SAUTE, $resultat['statut']);
        self::assertSame(PageActualisation::ETAT_EN_COURS, $ouverte->getEtat());
    }

    private function plage(StatutPeriode $statut): PlageDates
    {
        $periode = (new \ReflectionClass(Periode::class))->newInstanceWithoutConstructor();
        $periode->setStatut($statut);

        return new PlageDates(new \DateTimeImmutable('2022-03-01'), new \DateTimeImmutable('2022-03-31'), $periode);
    }

    private function service(): SynchronisationAutomatiquePageService
    {
        $sansConstructeur = static fn (string $classe): object => (new \ReflectionClass($classe))->newInstanceWithoutConstructor();
        $pageSnapshots = $this->createStub(PageSnapshotRepository::class);

        $actualisations = new PageActualisationService(
            $this->repository,
            $pageSnapshots,
            $this->createStub(OracleSnapshotRepository::class),
            $sansConstructeur(PageSnapshotLecteur::class),
            $sansConstructeur(PageMetierBridge::class),
            $sansConstructeur(OracleLectureDirecteService::class),
            $this->createStub(RapprochementService::class),
            new ComptesExtractionPrerequis($this->createStub(ComptesExtractionProvider::class)),
            $this->em,
            $this->bus,
            new LockFactory(new InMemoryStore()),
            new AppConfig('/projet', 'test', 'http://localhost', '.*'),
            new AnnulationChargements(new ArrayAdapter()),
        );

        return new SynchronisationAutomatiquePageService(
            $actualisations,
            $pageSnapshots,
            new ComptesExtractionPrerequis($this->createStub(ComptesExtractionProvider::class)),
            $this->em,
            $this->createStub(ManagerRegistry::class),
            new NullLogger(),
        );
    }
}
