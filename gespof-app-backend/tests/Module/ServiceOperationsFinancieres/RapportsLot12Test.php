<?php

declare(strict_types=1);

namespace App\Tests\Module\ServiceOperationsFinancieres;

use App\Module\ServiceOperationsFinancieres\Support\Rapports\DgbfipCsvLoader;
use App\Module\ServiceOperationsFinancieres\Support\Rapports\Resume0Grille;
use App\Module\ServiceOperationsFinancieres\Support\Rapports\TableRapportFiche;
use App\Module\ServiceOperationsFinancieres\Support\Rapports\TdbReferenceLoader;
use PHPUnit\Framework\TestCase;

/**
 * Lot 12 — Table Rapport / Résumé_0 / TDB / DGBFiP vs listes 65–76.
 */
final class RapportsLot12Test extends TestCase
{
    private const LISTES = __DIR__.'/../../../resources/sof/parametrable/listes';

    public function testTableRapportCompte115Variables(): void
    {
        $table = TableRapportFiche::depuisCsv(self::LISTES.'/'.TableRapportFiche::LISTE65);
        self::assertGreaterThanOrEqual(110, $table->count());
        self::assertLessThanOrEqual(120, $table->count());
    }

    public function testColonneIndexNovembre(): void
    {
        // mois=11, exécution cumul → col 65 ; taux cumul → 66 ; prévision cumul → 64 ; mois → 62
        self::assertSame(65, TableRapportFiche::colonneIndex(11, false, false, true));
        self::assertSame(66, TableRapportFiche::colonneIndex(11, false, true, true));
        self::assertSame(64, TableRapportFiche::colonneIndex(11, true, false, true));
        self::assertSame(62, TableRapportFiche::colonneIndex(11, false, false, false));
        self::assertSame(61, TableRapportFiche::colonneIndex(11, true, false, false));
    }

    public function testIndexResume0RecettesBrutesNovembre(): void
    {
        $grille = Resume0Grille::depuisCsv(self::LISTES.'/'.TableRapportFiche::LISTE76);
        $table = TableRapportFiche::depuisCsv(self::LISTES.'/'.TableRapportFiche::LISTE65);
        $vars = $table->resoudre($grille, 11, 2025);
        $byNom = [];
        foreach ($vars as $v) {
            $byNom[$v['nom']] = $v;
        }

        self::assertArrayHasKey('recettes_brutes', $byNom);
        self::assertSame(6, $byNom['recettes_brutes']['ligne']);
        self::assertSame(65, $byNom['recettes_brutes']['colonne']);
        // 1 983 577 M FCFA / 1000 → 1 983,58
        self::assertStringContainsString('1 983,58', $byNom['recettes_brutes']['valeur']);

        self::assertArrayHasKey('pétrole', $byNom);
        self::assertStringContainsString('622,21', $byNom['pétrole']['valeur']);

        self::assertArrayHasKey('taux_recettes_brutes', $byNom);
        self::assertStringContainsString('105,5', $byNom['taux_recettes_brutes']['valeur']);
    }

    public function testTdbReferenceRecettesGlobales(): void
    {
        $tdb = TdbReferenceLoader::charger(self::LISTES);
        self::assertNotEmpty($tdb['recettes']);
        $total = null;
        foreach ($tdb['recettes'] as $l) {
            if ($l['libelle'] === 'Total général') {
                $total = $l['valeur'];
            }
        }
        self::assertNotNull($total);
        self::assertSame('1938583.804539', $total);
    }

    public function testDgbfipMappingEtCasAdp(): void
    {
        $map = DgbfipCsvLoader::mappingArticlesRd(self::LISTES.'/75-dgbfip-rd-recettes.csv');
        self::assertGreaterThanOrEqual(10, count($map));
        self::assertArrayHasKey('11A1000', $map);

        $cas = DgbfipCsvLoader::casMai(self::LISTES.'/73-dgbfip-cas-mai-2025.csv');
        $adp = DgbfipCsvLoader::adpMai(self::LISTES.'/74-dgbfip-adp-mai-2025.csv');
        self::assertNotEmpty($cas);
        self::assertNotEmpty($adp);
    }
}
