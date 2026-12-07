<?php

declare(strict_types=1);

namespace App\Tests\Module\ServiceOperationsFinancieres;

use App\Module\ServiceOperationsFinancieres\Execution\Support\RapSyntheseBuilder;
use PHPUnit\Framework\TestCase;

/**
 * Lot 11 — RAP Synthèse vs CSV 60 / RAP Global (30/11/2025).
 */
final class RapSyntheseCsv60Test extends TestCase
{
    private const CSV60 = __DIR__.'/../../../resources/sof/parametrable/listes/60-rap-synthese-2025-11-30.csv';

    public function testConstantesReferenceCorrigees(): void
    {
        self::assertSame('980432108973', RapSyntheseBuilder::REF_ANT);
        self::assertSame('454344874915', RapSyntheseBuilder::REF_CRN);
        self::assertSame('1434776983888', RapSyntheseBuilder::REF_TOTAL);
        self::assertSame(
            RapSyntheseBuilder::REF_TOTAL,
            bcadd(RapSyntheseBuilder::REF_ANT, RapSyntheseBuilder::REF_CRN, 0),
        );
    }

    public function testCsv60TotauxEtMatrice(): void
    {
        $ref = $this->lireMatriceCsv60();
        self::assertSame(RapSyntheseBuilder::REF_ANT, $ref['ANT']['TOTAL']['total']);
        self::assertSame(RapSyntheseBuilder::REF_CRN, $ref['CRN']['TOTAL']['total']);
        self::assertSame(RapSyntheseBuilder::REF_TOTAL, $ref['TOTAL']['TOTAL']['total']);

        $lignes = [];
        foreach (['ANT', 'CRN'] as $ex) {
            foreach (['ENT', 'AGC', 'TPG', 'CDEL'] as $cat) {
                $cell = $ref[$ex][$cat] ?? null;
                self::assertNotNull($cell, "$ex/$cat");
                if (bccomp($cell['fct'], '0', 0) !== 0) {
                    $lignes[] = $this->fakeLigne($cat, 'FCT', $ex, $cell['fct']);
                }
                if (bccomp($cell['inv'], '0', 0) !== 0) {
                    $lignes[] = $this->fakeLigne($cat, 'INV', $ex, $cell['inv']);
                }
            }
        }

        $out = RapSyntheseBuilder::depuisLignes($lignes);
        self::assertSame(RapSyntheseBuilder::REF_ANT, explode('.', $out['totaux']['antérieurs'])[0]);
        self::assertSame(RapSyntheseBuilder::REF_CRN, explode('.', $out['totaux']['exercice'])[0]);
        self::assertSame(RapSyntheseBuilder::REF_TOTAL, explode('.', $out['totaux']['total'])[0]);

        foreach ($out['matrice'] as $row) {
            if ($row['c_categ'] === 'TOTAL') {
                continue;
            }
            $attendu = $ref[$row['bloc']][$row['c_categ']];
            self::assertSame($attendu['fct'], explode('.', (string) $row['fct'])[0], $row['bloc'].'/'.$row['c_categ'].'/FCT');
            self::assertSame($attendu['inv'], explode('.', (string) $row['inv'])[0], $row['bloc'].'/'.$row['c_categ'].'/INV');
            self::assertSame($attendu['total'], explode('.', (string) $row['total'])[0], $row['bloc'].'/'.$row['c_categ'].'/T');
        }
    }

    public function testNegatifsConservesDansSynthese(): void
    {
        $out = RapSyntheseBuilder::depuisLignes([
            $this->fakeLigne('ENT', 'FCT', 'ANT', '-150.00'),
            $this->fakeLigne('ENT', 'FCT', 'ANT', '200.00'),
        ]);
        self::assertSame('50.00', $out['totaux']['antérieurs']);
        self::assertSame('50.00', $out['totaux']['total']);
    }

    /**
     * @return array<string, mixed>
     */
    private function fakeLigne(string $categ, string $type, string $ex, string $rap): array
    {
        return [
            'source' => $categ === 'CDEL' ? 'cdel' : 'xrav',
            'c_categ' => $categ,
            'type' => $type,
            'exercice_label' => $ex,
            'rap' => str_contains($rap, '.') ? $rap : $rap.'.00',
        ];
    }

    /**
     * @return array<string, array<string, array{fct: string, inv: string, total: string}>>
     */
    private function lireMatriceCsv60(): array
    {
        self::assertFileExists(self::CSV60);
        $fh = fopen(self::CSV60, 'rb');
        self::assertNotFalse($fh);
        $header = fgetcsv($fh, 0, ';', '"', '\\');
        self::assertNotFalse($header);

        $out = [];
        $bloc = null;
        while (($row = fgetcsv($fh, 0, ';', '"', '\\')) !== false) {
            $lib = trim((string) ($row[1] ?? ''));
            $code = strtoupper(trim((string) ($row[2] ?? '')));
            if (str_contains($lib, 'Exercices Antérieurs')) {
                $bloc = 'ANT';
                continue;
            }
            if (str_contains($lib, 'Exercice 2025')) {
                $bloc = 'CRN';
                continue;
            }
            if (str_contains($lib, 'Restes à Payer Totaux')) {
                $bloc = 'TOTAL';
                continue;
            }
            if ($bloc === null) {
                continue;
            }
            $map = [
                'Entreprises' => 'ENT',
                'Agences Comptables' => 'AGC',
                'Mises à Disposition' => 'TPG',
                'Crédits Délégués' => 'CDEL',
                'Total Général' => 'TOTAL',
            ];
            $cle = $map[$lib] ?? ($code !== '' ? $code : null);
            if ($cle === null) {
                continue;
            }
            $fct = preg_replace('/\D+/', '', (string) ($row[3] ?? '0')) ?: '0';
            $inv = preg_replace('/\D+/', '', (string) ($row[4] ?? '0')) ?: '0';
            $tot = preg_replace('/\D+/', '', (string) ($row[5] ?? '0')) ?: '0';
            // CSV peut omettre code pour CDEL / Total — montants toujours en C/D/E.
            if ($fct === '0' && $inv === '0' && $tot === '0' && $cle !== 'CDEL') {
                continue;
            }
            $out[$bloc][$cle] = ['fct' => $fct, 'inv' => $inv, 'total' => $tot];
        }
        fclose($fh);

        return $out;
    }
}
