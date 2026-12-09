<?php

declare(strict_types=1);

namespace App\Tests\Module\ServiceOperationsFinancieres;

use App\Module\ServiceOperationsFinancieres\Commun\Periode\Support\ControlesEquilibre;
use App\Module\ServiceOperationsFinancieres\Enum\StatutControleValidation;
use PHPUnit\Framework\TestCase;

/**
 * Lot 10 — chaque contrôle peut échouer (tests unitaires des règles).
 */
final class ControlesValidationServiceTest extends TestCase
{
    public function testStatutsControle(): void
    {
        self::assertSame('OK', StatutControleValidation::OK->value);
        self::assertSame('BLOQUANT', StatutControleValidation::BLOQUANT->value);
        self::assertSame('AVERTISSEMENT', StatutControleValidation::AVERTISSEMENT->value);
    }

    public function testSoldesEchouentSiDiffNonNulle(): void
    {
        $c = ControlesEquilibre::evaluer(
            '100.00',
            '40.00',
            '80.00',
            '30.00',
            '50.00',
            '20.00',
            '10.00',
            '0.00',
        );
        self::assertFalse($c['ok']);
        self::assertNotSame('0.00', $c['diff_rd_equilibre']);
    }

    public function testSoldesOkSiDiffZero(): void
    {
        $c = ControlesEquilibre::evaluer(
            '100.00',
            '40.00',
            '90.00',
            '30.00',
            '50.00',
            '20.00',
            '10.00',
            '40.00',
        );
        self::assertTrue($c['ok']);
    }

    public function testPointsAttentionCatalogueNeufLignes(): void
    {
        $path = __DIR__.'/../../../resources/sof/parametrable/listes/80-points-attention.csv';
        self::assertFileExists($path);
        $fh = fopen($path, 'rb');
        self::assertNotFalse($fh);
        fgetcsv($fh, 0, ';', '"', '\\');
        $n = 0;
        while (($row = fgetcsv($fh, 0, ';', '"', '\\')) !== false) {
            if (trim((string) ($row[0] ?? '')) !== '') {
                ++$n;
            }
        }
        fclose($fh);
        self::assertSame(9, $n);
    }

    public function testRapReferenceCorrigeeTotaux(): void
    {
        // Valeurs prévalant sur SPEC §17 / ECARTS E-08 (extraction 21/11/2025).
        $ant = '980432108973';
        $cour = '454344874915';
        $total = bcadd($ant, $cour, 0);
        self::assertSame('1434776983888', $total);
    }

    public function testListe60RapSynthesePresente(): void
    {
        $path = __DIR__.'/../../../resources/sof/parametrable/listes/60-rap-synthese-2025-11-30.csv';
        self::assertFileExists($path);
    }
}
