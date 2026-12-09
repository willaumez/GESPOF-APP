<?php

declare(strict_types=1);

namespace App\Tests\Module\ServiceOperationsFinancieres\Commun\Periode;

use App\Module\ServiceOperationsFinancieres\Commun\Consolidation\MontantMensuelRepository;
use App\Module\ServiceOperationsFinancieres\Commun\Periode\Repository\ExerciceRepository;
use App\Module\ServiceOperationsFinancieres\Commun\Periode\Repository\PeriodeRepository;
use App\Module\ServiceOperationsFinancieres\Commun\Periode\Service\ExerciceClotureOuvertureService;
use App\Module\ServiceOperationsFinancieres\Commun\Periode\Service\PeriodeService;
use App\Module\ServiceOperationsFinancieres\Entite\Exercice;
use App\Module\ServiceOperationsFinancieres\Enum\LoiEnVigueur;
use App\Module\ServiceOperationsFinancieres\Enum\StatutExercice;
use App\Module\ServiceOperationsFinancieres\Parametrage\Service\RapParametreService;
use App\Module\ServiceOperationsFinancieres\Srot\Service\FicheDepotsService;
use App\Shared\Exception\DonneesInvalidesException;
use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Lock\LockFactory;
use Symfony\Component\Lock\Store\InMemoryStore;

/**
 * « Définir l'exercice » (barre du haut) : exercice + 12 mois ouverts, paramètres repris de
 * l'exercice le plus proche, sans clôture ni recopie de l'exécution N-1.
 */
final class ExerciceCreationTest extends TestCase
{
    private ExerciceRepository&MockObject $exercices;
    private PeriodeService&MockObject $periodes;
    private EntityManagerInterface&MockObject $em;
    /** @var list<Exercice> */
    private array $existants = [];
    private ?Exercice $cree = null;

    protected function setUp(): void
    {
        $this->exercices = $this->createMock(ExerciceRepository::class);
        $this->exercices->method('findAll')->willReturnCallback(fn (): array => $this->existants);
        $this->exercices->method('findByAnnee')->willReturnCallback(function (int $annee): ?Exercice {
            foreach ($this->existants as $e) {
                if ($e->getAnnee() === $annee) {
                    return $e;
                }
            }

            return null;
        });
        $this->periodes = $this->createMock(PeriodeService::class);
        $this->em = $this->createMock(EntityManagerInterface::class);
        $this->em->method('wrapInTransaction')->willReturnCallback(static fn (callable $f): mixed => $f());
        $this->em->method('persist')->willReturnCallback(function (object $o): void {
            if ($o instanceof Exercice) {
                $this->cree = $o;
            }
        });
    }

    public function testCreeLExerciceEtSesDouzeMoisAvecLesParametresDuPrecedent(): void
    {
        $this->existants = [
            new Exercice(2022, '0.00', LoiEnVigueur::LFR, 22, 120),
            new Exercice(2026, '0.00', LoiEnVigueur::LFI, 26, 90),
        ];
        $mois = [];
        $this->periodes->expects(self::exactly(12))->method('ouvrir')
            ->willReturnCallback(function (int $annee, int $m) use (&$mois): array {
                $mois[] = [$annee, $m];

                return [];
            });

        $resultat = $this->service()->creer(2024);

        self::assertInstanceOf(Exercice::class, $this->cree);
        self::assertSame(2024, $this->cree->getAnnee());
        self::assertSame(StatutExercice::OUVERT, $this->cree->getStatut());
        self::assertSame(LoiEnVigueur::LFR, $this->cree->getLoiEnVigueur(), 'Loi reprise de 2022.');
        self::assertSame(120, $this->cree->getDelaiArriereJours(), 'Délai repris de 2022.');
        self::assertSame(24, (int) $this->cree->getPrefixeAd());
        self::assertSame(range(1, 12), array_column($mois, 1));
        self::assertSame(2022, $resultat['parametres_repris_de']);
        self::assertSame(12, $resultat['periodes_creees']);
    }

    public function testRefuseUneAnneeQuiExisteDeja(): void
    {
        $this->existants = [new Exercice(2022)];
        $this->periodes->expects(self::never())->method('ouvrir');

        $this->expectException(DonneesInvalidesException::class);
        $this->expectExceptionMessage('existe déjà');
        $this->service()->creer(2022);
    }

    public function testRefuseUneAnneeHorsPlage(): void
    {
        $this->expectException(DonneesInvalidesException::class);
        $this->service()->creer(1850);
    }

    private function service(): ExerciceClotureOuvertureService
    {
        $fiche = $this->createStub(FicheDepotsService::class);
        $fiche->method('balanceInitialeCalculee')->willReturn('0.00');

        return new ExerciceClotureOuvertureService(
            $this->exercices,
            $this->createStub(PeriodeRepository::class),
            $this->createStub(MontantMensuelRepository::class),
            $fiche,
            $this->periodes,
            (new \ReflectionClass(RapParametreService::class))->newInstanceWithoutConstructor(),
            $this->em,
            new LockFactory(new InMemoryStore()),
        );
    }
}
