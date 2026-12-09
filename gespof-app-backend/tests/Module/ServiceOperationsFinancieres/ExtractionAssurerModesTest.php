<?php

declare(strict_types=1);

namespace App\Tests\Module\ServiceOperationsFinancieres;

use App\Module\ServiceOperationsFinancieres\Commun\Support\PlageDates;
use App\Module\ServiceOperationsFinancieres\Entite\Periode;
use App\Module\ServiceOperationsFinancieres\Enum\StatutPeriode;
use App\Module\ServiceOperationsFinancieres\Imports\Extraction\Service\ExtractionAssurerService;
use App\Module\ServiceOperationsFinancieres\Imports\Extraction\Support\ExtractionRegistry;
use App\Module\ServiceOperationsFinancieres\Imports\Extraction\Support\PeriodeParDefaut;
use PHPUnit\Framework\TestCase;

final class ExtractionAssurerModesTest extends TestCase
{
    public function testOraclePresetStatutFraisSansLot(): void
    {
        $periode = $this->creerPeriode(StatutPeriode::OUVERTE);
        $svc = new ExtractionAssurerService(new ExtractionRegistry());
        $plage = new PlageDates(
            new \DateTimeImmutable('2022-05-01'),
            new \DateTimeImmutable('2022-05-31'),
            $periode,
        );
        $res = $svc->consulter($plage, ['dc-xrav']);
        self::assertSame('frais', $res['presets'][0]['statut']);
        self::assertNull($res['presets'][0]['lot_id']);
        self::assertStringContainsString('Oracle', (string) $res['presets'][0]['message']);
    }

    public function testFichierPresetStatutFichier(): void
    {
        $periode = $this->creerPeriode(StatutPeriode::OUVERTE);
        $svc = new ExtractionAssurerService(new ExtractionRegistry());
        $plage = new PlageDates(
            new \DateTimeImmutable('2022-05-01'),
            new \DateTimeImmutable('2022-05-31'),
            $periode,
        );
        $res = $svc->consulter($plage, ['dc-rap-avant-bop']);
        self::assertSame('fichier', $res['presets'][0]['statut']);
    }

    public function testPlagePartielleModeApercu(): void
    {
        $plage = new PlageDates(
            new \DateTimeImmutable('2025-11-05'),
            new \DateTimeImmutable('2025-11-21'),
        );
        self::assertFalse(
            $plage->estPlageMoisEnregistrable(PeriodeParDefaut::MOIS),
        );
    }

    private function creerPeriode(StatutPeriode $statut): Periode
    {
        $exercice = $this->getMockBuilder(\App\Module\ServiceOperationsFinancieres\Entite\Exercice::class)
            ->disableOriginalConstructor()
            ->getMock();
        $exercice->method('getAnnee')->willReturn(2022);

        $periode = $this->getMockBuilder(Periode::class)
            ->disableOriginalConstructor()
            ->getMock();
        $periode->method('getId')->willReturn(6);
        $periode->method('getMois')->willReturn(5);
        $periode->method('getExercice')->willReturn($exercice);
        $periode->method('getStatut')->willReturn($statut);

        return $periode;
    }
}
