<?php

declare(strict_types=1);

namespace App\Tests\Module\ServiceOperationsFinancieres\Referentiels\Flechage;

use App\Module\ServiceOperationsFinancieres\Enum\VarianteRegle;
use App\Module\ServiceOperationsFinancieres\Referentiels\Parametrable\Support\LecteurCsvParametrable;
use App\Module\ServiceOperationsFinancieres\Referentiels\Parametrable\Support\RegleDecision;
use App\Module\ServiceOperationsFinancieres\Referentiels\Parametrable\Support\TableDecision;
use App\Module\ServiceOperationsFinancieres\Referentiels\Support\Flechage\DiffBrouillonCalcul;
use App\Module\ServiceOperationsFinancieres\Referentiels\Support\Flechage\OrdreReglesCalcul;
use App\Module\ServiceOperationsFinancieres\Referentiels\Support\Flechage\PhraseRegleCalcul;
use App\Module\ServiceOperationsFinancieres\Referentiels\Support\Flechage\SegmentsFlechage;
use PHPUnit\Framework\TestCase;

/**
 * Ordre automatique (brief §4.3), renumérotation minimale et différences d'un brouillon.
 */
final class OrdreReglesCalculTest extends TestCase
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

    public function testLaRegle6131SePlaceAvantLaRegle611PlusGenerale(): void
    {
        $table = self::$csv->compilerTable('REGLEMENTS');
        $place = OrdreReglesCalcul::placer($table, ['TYPE' => '', 'TITRE' => '3', 'NAT4' => '6131']);

        self::assertNotNull($place['avant']);
        self::assertSame(350, $place['avant']->priorite);
        self::assertTrue($place['plus_generale']);
        self::assertSame(345, $place['priorite']);
        self::assertSame(
            "Règlements sur ordonnances de l'exercice, titre 3 · Biens et services, nature commençant par 611",
            PhraseRegleCalcul::phrase($table, $place['avant'], SegmentsFlechage::EXERCICE),
        );
    }

    public function testAnterieurAvantLaRegleDeTitreEtJamaisAvantLesExclusions(): void
    {
        $table = self::$csv->compilerTable('REGLEMENTS');

        // Antérieur, titre 3, nature 611 : avant « antérieur, titre 3 » (140), dans le bloc des antérieurs.
        $ant = OrdreReglesCalcul::placer($table, ['TYPE' => 'ANT', 'TITRE' => '3', 'NAT3' => '611']);
        self::assertSame(140, $ant['avant']?->priorite);
        self::assertGreaterThan(130, $ant['priorite']);
        self::assertLessThan(140, $ant['priorite']);

        // Titre seul : rien de plus général que lui dans son titre, il va en fin de segment,
        // donc avant la règle par défaut.
        $titreSeul = OrdreReglesCalcul::placer($table, ['TYPE' => '', 'TITRE' => '6']);
        self::assertSame(900, $titreSeul['avant']?->priorite);
        self::assertFalse($titreSeul['plus_generale']);
        self::assertGreaterThan(510, $titreSeul['priorite']);
    }

    public function testCorrespondantsAvantLaRegleParDefaut(): void
    {
        $table = self::$csv->compilerTable('CORR_DEPENSES');
        $place = OrdreReglesCalcul::placer($table, ['CATEGORIE' => 'Fonds de Garantie']);

        self::assertSame(900, $place['avant']?->priorite);
        self::assertSame(585, $place['priorite']);

        // Catégorie et compte : plus précise que « Fonds Communs » seul (260).
        $compte = OrdreReglesCalcul::placer($table, ['CATEGORIE' => 'Fonds Communs', 'C_IT' => '4663-999']);
        self::assertSame(100, $compte['avant']?->priorite);
    }

    public function testUneRegleDeVarianteNeSertJamaisDeRepere(): void
    {
        $regles = [
            new RegleDecision(300, VarianteRegle::TOUTES, ['TITRE' => '3', 'NAT4' => '6051', 'CODE' => 'V']),
            new RegleDecision(310, VarianteRegle::COMPAT, ['TITRE' => '3', 'CODE' => 'V']),
            new RegleDecision(320, VarianteRegle::TOUTES, ['TITRE' => '3', 'CODE' => 'Z']),
        ];
        $table = new TableDecision('REGLEMENTS', self::$csv->compilerTable('REGLEMENTS')->colonnes, $regles);

        $place = OrdreReglesCalcul::placer($table, ['TITRE' => '3', 'NAT3' => '612']);
        self::assertSame(320, $place['avant']?->priorite);
    }

    public function testSansPlaceEntreLesVoisinesIlFautRenumeroter(): void
    {
        $colonnes = self::$csv->compilerTable('CORR_DEPENSES')->colonnes;
        $table = new TableDecision('CORR_DEPENSES', $colonnes, [
            new RegleDecision(100, VarianteRegle::TOUTES, ['CATEGORIE' => 'A', 'CODE' => 'AJ']),
            new RegleDecision(101, VarianteRegle::TOUTES, ['CODE' => 'NONE']),
        ]);

        self::assertNull(OrdreReglesCalcul::placer($table, ['CATEGORIE' => 'B'])['priorite']);
    }

    public function testRenumerotationMinimaleGardeLOrdreEtLesPairesDeVariantes(): void
    {
        $regles = [
            new RegleDecision(330, VarianteRegle::TOUTES, [], null, '00330'),
            new RegleDecision(340, VarianteRegle::COMPAT, [], null, '00340'),
            new RegleDecision(341, VarianteRegle::CORRIGEE, [], null, '00341'),
            new RegleDecision(345, VarianteRegle::TOUTES, [], null, '00345'),
            new RegleDecision(347, VarianteRegle::TOUTES, [], null, '00347'),
            new RegleDecision(350, VarianteRegle::TOUTES, [], null, '00350'),
            new RegleDecision(400, VarianteRegle::TOUTES, [], null, '00400'),
            new RegleDecision(900, VarianteRegle::TOUTES, [], null, '00900'),
        ];

        $nouvelles = OrdreReglesCalcul::renumeroter($regles);

        self::assertSame(['00350' => 370, '00347' => 360, '00345' => 350], $nouvelles);
        self::assertSame([], OrdreReglesCalcul::renumeroter(self::$csv->compilerTable('REGLEMENTS')->regles));
    }

    public function testDifferencesDUnBrouillonParContenu(): void
    {
        $base = self::$csv->compilerTable('CORR_DEPENSES');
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
