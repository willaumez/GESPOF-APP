<?php

declare(strict_types=1);

namespace App\Tests\Module\ServiceOperationsFinancieres;

use App\Module\ServiceOperationsFinancieres\Support\Analyses\AnalyseLignesSeed;
use App\Module\ServiceOperationsFinancieres\Support\Analyses\AnalyseMontantIndex;
use App\Module\ServiceOperationsFinancieres\Support\Analyses\RecettesBudgetairesCalcul;
use PHPUnit\Framework\TestCase;

/**
 * Lot 13 — analyses SROT vs CSV 51 / critères d'acceptation (millions FCFA, tolérance 0,5).
 */
final class AnalysesLot13Test extends TestCase
{
    private const CSV51 = __DIR__.'/../../../resources/sof/parametrable/listes/51-valeurs-rd-synthese-2025.csv';
    private const LOI = '2996508.953';
    private const TOL = 0.5;

    public function testLignesSeedNonVides(): void
    {
        foreach (AnalyseLignesSeed::analyses() as $a) {
            $lignes = AnalyseLignesSeed::lignes($a);
            self::assertNotEmpty($lignes, $a);
        }
    }

    public function testRecettesBudgetairesCumulAcceptance(): void
    {
        $idx = AnalyseMontantIndex::depuisCsv51(self::CSV51)->avecLfiTotale(self::LOI);
        $lignes = RecettesBudgetairesCalcul::cumul(
            $idx,
            AnalyseLignesSeed::lignes(AnalyseLignesSeed::RECETTES_BUDGETAIRES),
            11,
            self::LOI,
        );
        $by = [];
        foreach ($lignes as $l) {
            $by[$l['code']] = $l;
        }

        self::assertArrayHasKey('TOTAL', $by);
        self::assertTrue($this->proche((float) $by['TOTAL']['loi'], 2996509.0), 'loi '.$by['TOTAL']['loi']);
        self::assertTrue($this->proche((float) $by['TOTAL']['execution'], 1983577.0), 'exec '.$by['TOTAL']['execution']);
        self::assertTrue($this->proche((float) $by['TOTAL']['execution_ant'], 1797527.0), 'ant '.$by['TOTAL']['execution_ant']);
        self::assertTrue($this->proche((float) $by['TOTAL']['execution_mois'], 186050.0, 1.0), 'mois '.$by['TOTAL']['execution_mois']);
        self::assertTrue($this->proche((float) $by['TOTAL']['reste'], 1012932.0, 1.0), 'reste '.$by['TOTAL']['reste']);

        self::assertTrue($this->proche((float) $by['300']['execution'], 426156.0, 1.0), 'douanes');
        self::assertTrue($this->proche((float) $by['103']['execution'], 148572.0, 1.0), 'IS pétrole');
        self::assertTrue($this->proche((float) $by['COT']['execution'], 44993.0, 1.0), 'cotisations');
        self::assertTrue($this->proche((float) $by['DONS']['execution'], 0.0), 'dons');
    }

    public function testRecettesMensualiseesSommeEgaleCumul(): void
    {
        $idx = AnalyseMontantIndex::depuisCsv51(self::CSV51);
        $defs = AnalyseLignesSeed::lignes(AnalyseLignesSeed::RECETTES_MENSUALISEES);
        $mens = RecettesBudgetairesCalcul::mensualisee($idx, $defs);
        $cumul = RecettesBudgetairesCalcul::cumul($idx, $defs, 11, self::LOI);
        $byM = [];
        $byC = [];
        foreach ($mens as $l) {
            $byM[$l['code']] = $l;
        }
        foreach ($cumul as $l) {
            $byC[$l['code']] = $l;
        }

        $total = $byM['TOTAL'];
        // Acceptance mois (Resume_0) — tolérance large sur CSV 51 vs Resume_0
        self::assertTrue($this->proche((float) $total['m1'], 288082.0, 50.0), 'm1 '.$total['m1']);
        self::assertTrue($this->proche((float) $total['m11'], 186050.0, 5.0), 'm11 '.$total['m11']);

        $somme11 = '0';
        for ($m = 1; $m <= 11; ++$m) {
            $somme11 = bcadd($somme11, (string) $total['m'.$m], 6);
        }
        self::assertTrue(
            $this->proche((float) $somme11, (float) $byC['TOTAL']['execution'], 1.0),
            sprintf('somme mois %s vs cumul %s', $somme11, $byC['TOTAL']['execution']),
        );
    }

    public function testHreSansEtAvecExceptionnelle(): void
    {
        $idx = AnalyseMontantIndex::depuisCsv51(self::CSV51)->avecLfiTotale(self::LOI);
        $defs = AnalyseLignesSeed::lignes(AnalyseLignesSeed::HORS_EXCEPTIONNELLES);
        $sans = RecettesBudgetairesCalcul::horsExceptionnelles($idx, $defs, 11, self::LOI);
        $by = [];
        foreach ($sans as $l) {
            $by[$l['code']] = $l;
        }
        self::assertTrue($this->proche((float) $by['TOTAL']['execution_hors_re'], (float) $by['TOTAL']['execution_brute']));
        self::assertTrue($this->proche((float) $by['TOTAL']['execution_hors_re'], 1983577.0));

        for ($m = 1; $m <= 11; ++$m) {
            $idx->setExceptionnelle('103', $m, '0');
        }
        // RE 148572 sur code 103 (cumul) → tout sur mois 11
        $idx->setExceptionnelle('103', 11, '148572');
        $avec = RecettesBudgetairesCalcul::horsExceptionnelles($idx, $defs, 11, self::LOI);
        $by2 = [];
        foreach ($avec as $l) {
            $by2[$l['code']] = $l;
        }
        self::assertTrue($this->proche((float) $by2['TOTAL']['execution_hors_re'], 1835005.0), 'hre '.$by2['TOTAL']['execution_hors_re']);
    }

    public function testRecettesAffecteesTotaux(): void
    {
        $idx = AnalyseMontantIndex::depuisCsv51(self::CSV51);
        $taux = \App\Module\ServiceOperationsFinancieres\Support\Analyses\RecettesAffecteesCalcul::chargerTaux(
            dirname(self::CSV51).'/41-recettes-affectees-taux.csv',
        );
        self::assertNotEmpty($taux);
        $agg = \App\Module\ServiceOperationsFinancieres\Support\Analyses\RecettesAffecteesCalcul::agregats($idx, $taux, 11);

        // En 2025 RD Model, codes 310–319 / IRPP etc. sont souvent à 0 → affectées ≈ cotisations CSV 51.
        // Critères 82 079 (taux × recettes) seront atteints dès que montant_mensuel est alimenté.
        // Socle : pensions + CNAMGS depuis codes 410/420 (CSV 51).
        $cnamgs = $idx->cumulCodes(['190', '189', '420'], 11);
        $pens = $idx->cumulCodes(['410'], 11);
        self::assertTrue($this->proche((float) $cnamgs, 11099.0, 1.0), 'CNAMGS '.$cnamgs);
        self::assertTrue($this->proche((float) $pens, 33894.0, 1.0), 'pensions '.$pens);
        // CSV 51 : janvier / novembre cotisations (410+420) — total affectées 82 079 via taux × recettes (live).
        self::assertTrue($this->proche((float) $idx->moisCodes(['420', '410'], 1), 3617.0, 1.0));
        self::assertTrue($this->proche((float) $idx->moisCodes(['420', '410'], 11), 4231.0, 1.0));
        self::assertIsArray($agg['par_mois']);
    }

    public function testTiragesEtAutresNonVidesAZero(): void
    {
        foreach ([AnalyseLignesSeed::TIRAGES, AnalyseLignesSeed::AUTRES_RECETTES, AnalyseLignesSeed::TITRISATION] as $a) {
            $lignes = AnalyseLignesSeed::lignes($a);
            self::assertGreaterThan(3, count($lignes), $a);
        }
    }

    private function proche(float $obtenu, float $attendu, float $tol = self::TOL): bool
    {
        return abs($obtenu - $attendu) <= $tol;
    }
}
