<?php

declare(strict_types=1);

namespace App\Tests\Module\ServiceOperationsFinancieres;

use App\Module\ServiceOperationsFinancieres\Entite\Import\LotImport;
use App\Module\ServiceOperationsFinancieres\Entite\Periode;
use App\Module\ServiceOperationsFinancieres\Enum\FormatImport;
use App\Module\ServiceOperationsFinancieres\Enum\StatutLotImport;
use App\Module\ServiceOperationsFinancieres\Enum\StatutPeriode;
use App\Module\ServiceOperationsFinancieres\Extraction\ExtractionRegistry;
use App\Module\ServiceOperationsFinancieres\Repository\LotImportRepository;
use App\Module\ServiceOperationsFinancieres\Service\ExtractionAssurerService;
use App\Module\ServiceOperationsFinancieres\Service\ExtractionOrchestrateurService;
use App\Module\ServiceOperationsFinancieres\Service\LotAffichageResolver;
use App\Module\ServiceOperationsFinancieres\Support\PlageDates;
use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\TestCase;
use Psr\Log\NullLogger;

/**
 * Lot 18 — modes assurer (excel / figé / frais) sans appeler Oracle.
 */
final class ExtractionAssurerModesTest extends TestCase
{
    public function testLotExcelActifBloqueExtraction(): void
    {
        $periode = $this->creerPeriode(StatutPeriode::OUVERTE);
        $lotExcel = new LotImport($periode, FormatImport::F1, [
            'source' => 'ig-douanes',
            'mode' => 'excel',
            'compte' => '4784-101',
            'etape' => 'ig_operation',
        ]);
        $this->setId($lotExcel, 42);
        $lotExcel->setFichierNom('douanes.xlsx');
        $lotExcel->setStatut(StatutLotImport::ACTIF);

        $svc = $this->creerService([$lotExcel], neverOrchestrateur: true);
        $plage = new PlageDates(
            new \DateTimeImmutable('2025-11-01'),
            new \DateTimeImmutable('2025-11-21'),
            $periode,
        );
        $res = $svc->assurer($plage, ['ig-douanes'], false);
        self::assertSame('excel', $res['presets'][0]['statut']);
        self::assertSame(42, $res['presets'][0]['lot_id']);
    }

    public function testPeriodePublieeFigeSansExtraction(): void
    {
        $periode = $this->creerPeriode(StatutPeriode::PUBLIEE);
        $lot = new LotImport($periode, FormatImport::F1, [
            'source' => 'ig-douanes',
            'mode' => 'oracle',
            'compte' => '4784-101',
            'etape' => 'ig_operation',
            'date_debut' => '2025-11-01',
            'date_fin' => '2025-11-30',
        ]);
        $this->setId($lot, 7);
        $lot->setStatut(StatutLotImport::ACTIF);

        $svc = $this->creerService([$lot], neverOrchestrateur: true);
        $plage = new PlageDates(
            new \DateTimeImmutable('2025-11-01'),
            new \DateTimeImmutable('2025-11-30'),
            $periode,
        );
        $res = $svc->assurer($plage, ['ig-douanes'], false);
        self::assertSame('fige', $res['presets'][0]['statut']);
    }

    public function testFraicheurReutiliseLotSansRappelerOracle(): void
    {
        $periode = $this->creerPeriode(StatutPeriode::OUVERTE);
        $lot = new LotImport($periode, FormatImport::F1, [
            'source' => 'ig-douanes',
            'mode' => 'oracle',
            'compte' => '4784-101',
            'etape' => 'ig_operation',
            'date_debut' => '2025-11-01',
            'date_fin' => '2025-11-21',
        ]);
        $this->setId($lot, 9);
        $lot->setStatut(StatutLotImport::ACTIF);

        $svc = $this->creerService([$lot], neverOrchestrateur: true);
        $plage = new PlageDates(
            new \DateTimeImmutable('2025-11-01'),
            new \DateTimeImmutable('2025-11-21'),
            $periode,
        );
        $res = $svc->assurer($plage, ['ig-douanes'], false);
        self::assertSame('frais', $res['presets'][0]['statut']);
        self::assertSame('enregistre', $res['presets'][0]['mode']);
    }

    public function testPlagePartielleModeApercu(): void
    {
        $plage = new PlageDates(
            new \DateTimeImmutable('2025-11-05'),
            new \DateTimeImmutable('2025-11-21'),
        );
        self::assertFalse(
            $plage->estPlageMoisEnregistrable(
                \App\Module\ServiceOperationsFinancieres\Extraction\PeriodeParDefaut::MOIS,
            ),
        );
    }

    /**
     * @param list<LotImport> $lots
     */
    private function creerService(array $lots, bool $neverOrchestrateur): ExtractionAssurerService
    {
        $repo = $this->createMock(LotImportRepository::class);
        $repo->method('listerActifsParPeriode')->willReturn($lots);

        $orch = $this->createMock(ExtractionOrchestrateurService::class);
        if ($neverOrchestrateur) {
            $orch->expects(self::never())->method('creerLancement');
        }

        $em = $this->createMock(EntityManagerInterface::class);

        return new ExtractionAssurerService(
            new ExtractionRegistry(),
            $orch,
            $repo,
            new LotAffichageResolver($repo),
            $em,
            new NullLogger(),
            30,
        );
    }

    private function creerPeriode(StatutPeriode $statut): Periode
    {
        $exercice = $this->getMockBuilder(\App\Module\ServiceOperationsFinancieres\Entite\Exercice::class)
            ->disableOriginalConstructor()
            ->getMock();
        $exercice->method('getAnnee')->willReturn(2025);

        $periode = $this->getMockBuilder(Periode::class)
            ->disableOriginalConstructor()
            ->getMock();
        $periode->method('getId')->willReturn(1);
        $periode->method('getMois')->willReturn(11);
        $periode->method('getStatut')->willReturn($statut);
        $periode->method('getExercice')->willReturn($exercice);
        $periode->method('getDateSituation')->willReturn(new \DateTimeImmutable('2025-11-30'));

        return $periode;
    }

    private function setId(LotImport $lot, int $id): void
    {
        $ref = new \ReflectionProperty(LotImport::class, 'id');
        $ref->setValue($lot, $id);
    }
}
