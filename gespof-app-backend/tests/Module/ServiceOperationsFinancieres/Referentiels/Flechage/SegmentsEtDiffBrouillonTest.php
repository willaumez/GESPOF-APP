<?php

declare(strict_types=1);

namespace App\Tests\Module\ServiceOperationsFinancieres\Referentiels\Flechage;

use App\Module\ServiceOperationsFinancieres\Enum\VarianteRegle;
use App\Module\ServiceOperationsFinancieres\Referentiels\Parametrable\Support\LecteurCsvParametrable;
use App\Module\ServiceOperationsFinancieres\Referentiels\Parametrable\Support\RegleDecision;
use App\Module\ServiceOperationsFinancieres\Referentiels\Parametrable\Support\TableDecision;
use App\Module\ServiceOperationsFinancieres\Referentiels\Support\Flechage\DiffBrouillonCalcul;
use App\Module\ServiceOperationsFinancieres\Referentiels\Support\Flechage\SegmentsFlechage;
use PHPUnit\Framework\TestCase;

/**
 * Segments d'une table de décision (lus d'après le contenu) et différences d'un brouillon.
 */
final class SegmentsEtDiffBrouillonTest extends TestCase
{
    private static LecteurCsvParametrable $csv;

    public static function setUpBeforeClass(): void
    {
        self::$csv = LecteurCsvParametrable::depuisRacineProjet();
    }

    public function testSegmentsLusDApresLeContenu(): void
    {
        $table = self::$csv->compilerTable('REGLEMENTS');
        $parPriorite = array_combine(
            array_map(static fn (RegleDecision $r): int => $r->priorite, $table->regles),
            SegmentsFlechage::segments($table),
        );

        self::assertSame(SegmentsFlechage::EXCLUSION, $parPriorite[10]);
        self::assertSame(SegmentsFlechage::EXCLUSION, $parPriorite[20]);
        self::assertSame(SegmentsFlechage::ANTERIEUR, $parPriorite[100]);
        self::assertSame(SegmentsFlechage::ANTERIEUR, $parPriorite[220]);
        self::assertSame(SegmentsFlechage::EXERCICE, $parPriorite[300]);
        self::assertSame(SegmentsFlechage::DEFAUT, $parPriorite[900]);

        $abcd = self::$csv->compilerTable('ABCD');
        $segAbcd = array_combine(array_map(static fn (RegleDecision $r): int => $r->priorite, $abcd->regles), SegmentsFlechage::segments($abcd));
        self::assertSame(SegmentsFlechage::EXCLUSION, $segAbcd[10]);
        self::assertSame(SegmentsFlechage::EXERCICE, $segAbcd[100]);
        self::assertSame(SegmentsFlechage::ANTERIEUR, $segAbcd[200]);
    }

    public function testDifferencesDUnBrouillonParContenu(): void
    {
        $base = AncienneTableCorrespondants::table();
        $regles = [];
        foreach ($base->regles as $r) {
            $cellules = $r->cellules;
            if ($r->priorite === 130) {
                $cellules['CODE'] = 'AO1';
            }
            // Renumérotées : la priorité seule ne compte pas.
            $regles[] = new RegleDecision($r->priorite + 1, $r->variante, $cellules, $r->motif, sprintf('%05d', $r->priorite + 1));
        }
        $regles[] = new RegleDecision(585, VarianteRegle::TOUTES, ['CATEGORIE' => 'Fonds de Garantie', 'C_IT' => '', 'CODE' => 'AO'], null, '00585');
        $brouillon = new TableDecision('CORR_DEPENSES', $base->colonnes, $regles);

        $diff = DiffBrouillonCalcul::diff($base, $brouillon);
        self::assertSame([DiffBrouillonCalcul::CHANGEMENT, DiffBrouillonCalcul::AJOUT], array_column($diff, 'nature'));
        self::assertSame('AO1', $diff[0]['apres']?->cellules['CODE']);
        self::assertSame(['00131' => 'modifiee', '00585' => 'ajoutee'], DiffBrouillonCalcul::etats($base, $brouillon));
    }
}
