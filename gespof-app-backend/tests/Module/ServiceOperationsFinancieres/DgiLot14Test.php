<?php

declare(strict_types=1);

namespace App\Tests\Module\ServiceOperationsFinancieres;

use App\Module\ServiceOperationsFinancieres\Recettes\Fiscales\Support\DrhpMontantsReference;
use App\Module\ServiceOperationsFinancieres\Recettes\Fiscales\Support\RapprochementDgiMoteur;
use PHPUnit\Framework\TestCase;

/**
 * Lot 14 — DRHP → 200 + moteur rapprochement (sans Suivi xlsm).
 */
final class DgiLot14Test extends TestCase
{
    private const CSV77 = __DIR__.'/../../../resources/sof/parametrable/listes/77-dgi-natures-lignes-impots-PROJET.csv';

    public function testDrhpCumulNovembre2025(): void
    {
        $cumul = '0';
        for ($m = 1; $m <= 11; ++$m) {
            $cumul = bcadd($cumul, DrhpMontantsReference::MILLIONS_2025[$m], 6);
        }
        self::assertEqualsWithDelta(890221.0, (float) $cumul, 0.5);
        self::assertEqualsWithDelta(890221.0, (float) DrhpMontantsReference::CUMUL_NOV_M, 0.5);
        self::assertSame('200', DrhpMontantsReference::CODE_SROT);
        self::assertSame('112577270714.00', DrhpMontantsReference::fcfa(1));
    }

    public function testCsv77ImportActivesInactives(): void
    {
        $corr = RapprochementDgiMoteur::chargerCorrespondancesCsv(self::CSV77);
        self::assertGreaterThan(50, count($corr));
        $actives = array_filter($corr, static fn (array $c): bool => $c['active']);
        $inactives = array_filter($corr, static fn (array $c): bool => !$c['active']);
        self::assertNotEmpty($actives);
        self::assertGreaterThan(40, count($inactives));
    }

    public function testMoteurRegles(): void
    {
        $corr = [
            ['table' => '52', 'nature' => '81', 'code_srot' => '184', 'active' => true],
        ];
        $petrole = ['PETRO1' => true];

        // 1. Pétrolière exclue
        $r = RapprochementDgiMoteur::classer(
            [['n_regl' => 'PETRO1', 'c_it' => '1812-201', 'c_nat' => '81', 'montant' => '100']],
            $petrole,
            $corr,
        );
        self::assertSame([], $r);

        // 2. 4781-12 exclu si option, gardé sinon
        $r2 = RapprochementDgiMoteur::classer(
            [['n_regl' => 'X', 'c_it' => '4781-12', 'c_nat' => '81', 'c_mdr' => '101', 'montant' => '50']],
            [],
            $corr,
            true,
        );
        self::assertSame([], $r2);
        $r2b = RapprochementDgiMoteur::classer(
            [['n_regl' => 'X', 'c_it' => '4781-12', 'c_nat' => '81', 'c_mdr' => '101', 'montant' => '50']],
            [],
            $corr,
            false,
        );
        self::assertCount(1, $r2b);

        // 3. 4781-11 mode 399 poste 6xx exclu
        $r3 = RapprochementDgiMoteur::classer(
            [['n_regl' => 'Y', 'c_it' => '4781-11', 'c_nat' => '81', 'c_mdr' => '399', 'c_pca' => '6001', 'montant' => '10']],
            [],
            $corr,
        );
        self::assertSame([], $r3);

        // 4. 4781-11 mode 101 gardé → 184
        $r4 = RapprochementDgiMoteur::classer(
            [['n_regl' => 'Y', 'c_it' => '4781-11', 'c_nat' => '81', 'c_mdr' => '101', 'c_pca' => '1000', 'montant' => '10']],
            [],
            $corr,
        );
        self::assertSame('184', $r4[0]['code_srot']);

        // 5. 1812-211 précompte TVA
        $r5 = RapprochementDgiMoteur::classer(
            [['n_regl' => 'Z', 'c_it' => '1812-211', 'c_nat' => '', 'montant' => '20']],
            [],
            $corr,
        );
        self::assertSame('185', $r5[0]['code_srot']);

        // 6. 1812-201 → 200
        $r6 = RapprochementDgiMoteur::classer(
            [['n_regl' => 'Z', 'c_it' => '1812-201', 'c_nat' => '', 'montant' => '30']],
            [],
            $corr,
        );
        self::assertSame('200', $r6[0]['code_srot']);

        // 7. nature inconnue → 200
        $r7 = RapprochementDgiMoteur::classer(
            [['n_regl' => 'Z', 'c_it' => '1812-100', 'c_nat' => 'INCONNUE', 'montant' => '5']],
            [],
            $corr,
        );
        self::assertSame('200', $r7[0]['code_srot']);
    }
}
