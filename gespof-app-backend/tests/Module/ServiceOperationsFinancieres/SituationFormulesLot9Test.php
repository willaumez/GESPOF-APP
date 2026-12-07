<?php

declare(strict_types=1);

namespace App\Tests\Module\ServiceOperationsFinancieres;

use App\Module\ServiceOperationsFinancieres\Commun\Periode\Support\ControlesEquilibre;
use App\Module\ServiceOperationsFinancieres\Referentiels\Parametrable\Support\CompositionNomenclature;
use PHPUnit\Framework\TestCase;

/**
 * Lot 9 — identités §8.2 / CSV 55–56 (hors données DB).
 */
final class SituationFormulesLot9Test extends TestCase
{
    private const LISTES = __DIR__.'/../../../resources/sof/parametrable/listes';

    public function testIdentiteJToujoursZero(): void
    {
        self::assertTrue(ControlesEquilibre::identiteJ('100.00', '40.00', '-60.00'));
        self::assertTrue(ControlesEquilibre::identiteJ('0.00', '0.00', '0.00'));
        self::assertFalse(ControlesEquilibre::identiteJ('10.00', '5.00', '0.00'));
    }

    public function testIdentiteE(): void
    {
        self::assertTrue(ControlesEquilibre::identiteE(
            '100.00',
            '50.00',
            '30.00',
            '20.00',
            '100.00',
        ));
        self::assertFalse(ControlesEquilibre::identiteE(
            '100.00',
            '50.00',
            '30.00',
            '20.00',
            '0.00',
        ));
    }

    public function testCsv55IdentiteEEtDisponible(): void
    {
        $lignes = $this->lireCsv55();
        $a = $lignes['A. Balance d\'entrée'] ?? null;
        $b = $lignes['B. Recettes budgétaires'] ?? null;
        $c = $lignes['C. Dépenses budgétaires'] ?? null;
        $d = $lignes['D. Dépenses nettes de trésorerie'] ?? null;
        $e = $lignes['E. Solde (A+B-C-D)'] ?? null;
        $fin = $lignes['Financement'] ?? null;
        $dispo = $lignes['Disponible'] ?? null;

        self::assertNotNull($a);
        self::assertNotNull($b);
        self::assertNotNull($c);
        self::assertNotNull($d);
        self::assertNotNull($e);
        self::assertNotNull($fin);
        self::assertNotNull($dispo);

        $eCalc = bcsub(bcsub(bcadd($a['e'], $b['e'], 6), $c['e'], 6), $d['e'], 6);
        self::assertTrue(
            CompositionNomenclature::egauxATolerance($eCalc, $e['e'], 6),
            sprintf('E CSV=%s calculé=%s', $e['e'], $eCalc),
        );

        $dispoCalc = bcadd($e['e'], $fin['e'], 6);
        self::assertTrue(
            CompositionNomenclature::egauxATolerance($dispoCalc, $dispo['e'], 6),
            sprintf('Disponible CSV=%s calculé=%s', $dispo['e'], $dispoCalc),
        );
    }

    public function testCsv56SoldeAntEtCourant(): void
    {
        $lignes = $this->lireCsv56();
        $ouv = $lignes['A. Solde d\'ouverture'] ?? null;
        $excep = $lignes['B. Recettes exceptionnelles'] ?? null;
        $depAnt = $lignes['C. Dépenses sur exercices antérieurs'] ?? null;
        $soldeAnt = $lignes['SOLDE SUR EXERCICES ANTERIEURS (A+B-C)'] ?? null;
        $rec = $lignes['C. Recettes'] ?? null;
        $dep = $lignes['D. Dépenses'] ?? null;
        $soldeCour = $lignes['SOLDE SUR EXERCICE COURANT (C-D)'] ?? null;

        self::assertNotNull($ouv);
        self::assertNotNull($depAnt);
        self::assertNotNull($soldeAnt);
        self::assertNotNull($rec);
        self::assertNotNull($dep);
        self::assertNotNull($soldeCour);

        $excepVal = $excep['c'] ?? '0';
        $antCalc = bcsub(bcadd($ouv['c'], $excepVal, 6), $depAnt['c'], 6);
        self::assertTrue(CompositionNomenclature::egauxATolerance($antCalc, $soldeAnt['c'], 6));

        $courCalc = bcsub($rec['c'], $dep['c'], 6);
        self::assertTrue(CompositionNomenclature::egauxATolerance($courCalc, $soldeCour['c'], 6));
    }

    /**
     * @return array<string, array{c: string, d: string, e: string}>
     */
    private function lireCsv55(): array
    {
        $path = self::LISTES.'/55-resume-srot-2025-11-30.csv';
        $fh = fopen($path, 'rb');
        self::assertNotFalse($fh);
        fgetcsv($fh, 0, ';', '"', '\\'); // header
        $out = [];
        while (($row = fgetcsv($fh, 0, ';', '"', '\\')) !== false) {
            $lib = trim((string) ($row[1] ?? ''));
            if ($lib === '') {
                continue;
            }
            $out[$lib] = [
                'c' => CompositionNomenclature::normaliserMontant($row[2] ?? '0', 6),
                'd' => CompositionNomenclature::normaliserMontant($row[3] ?? '0', 6),
                'e' => CompositionNomenclature::normaliserMontant($row[4] ?? '0', 6),
            ];
        }
        fclose($fh);

        return $out;
    }

    /**
     * @return array<string, array{c: string}>
     */
    private function lireCsv56(): array
    {
        $path = self::LISTES.'/56-soldes-gestion-2025-11-30.csv';
        $fh = fopen($path, 'rb');
        self::assertNotFalse($fh);
        fgetcsv($fh, 0, ';', '"', '\\');
        $out = [];
        while (($row = fgetcsv($fh, 0, ';', '"', '\\')) !== false) {
            $lib = trim((string) ($row[1] ?? ''));
            if ($lib === '') {
                continue;
            }
            $out[$lib] = [
                'c' => CompositionNomenclature::normaliserMontant($row[2] ?? '0', 6),
            ];
        }
        fclose($fh);

        return $out;
    }
}
