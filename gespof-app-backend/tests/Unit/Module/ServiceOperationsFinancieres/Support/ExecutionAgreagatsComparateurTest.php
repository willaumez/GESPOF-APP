<?php

declare(strict_types=1);

namespace App\Tests\Unit\Module\ServiceOperationsFinancieres\Support;

use App\Module\ServiceOperationsFinancieres\Execution\Support\ExecutionAgreagatsComparateur;
use App\Module\ServiceOperationsFinancieres\Execution\Support\ExecutionDepensesCalcul;
use PHPUnit\Framework\TestCase;

final class ExecutionAgreagatsComparateurTest extends TestCase
{
    public function testFiltresMetierRegEtTitre2(): void
    {
        $lignes = [
            $this->xrgv('A', '3', '605200', '100', 'EX', 'REG'),
            $this->xrgv('B', '3', '605200', '50', 'EX', 'AGC'), // exclu CATEG
            $this->xrgv('C', '2', '669101', '200', 'EX', 'REG'), // titre 2 classeur OK
            $this->xrgv('D', '2', '605200', '80', 'EX', 'REG'), // titre 2 exclu
            $this->xrgv('E', '2', '605200', '30', 'ANT', 'REG'), // titre 2 ANT OK
        ];

        $buckets = ExecutionAgreagatsComparateur::bucketsXrgvTitreGnatDepuisDetail(
            $lignes,
            2025,
            'classeur',
            true,
        );

        self::assertSame('100.00', $buckets['3|60']['regl_ex']);
        self::assertSame('200.00', $buckets['2|66']['regl_ex']);
        self::assertSame('30.00', $buckets['2|60']['regl_ant']);
        // Ligne D (titre 2 EX hors natures autorisées) exclue → pas de regl_ex sur 2|60
        self::assertSame('0.00', $buckets['2|60']['regl_ex']);
    }

    public function testTitre2ModeScriptExclutCourant(): void
    {
        $lignes = [
            $this->xrgv('C', '2', '669101', '200', 'EX', 'REG'),
            $this->xrgv('E', '2', '669101', '30', 'ANT', 'REG'),
        ];
        $buckets = ExecutionAgreagatsComparateur::bucketsXrgvTitreGnatDepuisDetail(
            $lignes,
            2025,
            'script',
            true,
        );
        self::assertSame('0.00', $buckets['2|66']['regl_ex'] ?? '0.00');
        self::assertSame('30.00', $buckets['2|66']['regl_ant']);
    }

    public function testDedupCleDoublon(): void
    {
        $a = $this->xrgv('ORD', '3', '605200', '100', 'EX', 'REG');
        $b = $a; // doublon strict
        $lignes = [$a, $b];

        $avec = ExecutionAgreagatsComparateur::bucketsXrgvTitreGnatDepuisDetail($lignes, 2025, 'classeur', true);
        $sans = ExecutionAgreagatsComparateur::bucketsXrgvTitreGnatDepuisDetail($lignes, 2025, 'classeur', false);

        self::assertSame('100.00', $avec['3|60']['regl_ex']);
        self::assertSame(1, $avec['3|60']['nb_lignes']);
        self::assertSame('200.00', $sans['3|60']['regl_ex']);
        self::assertSame(2, $sans['3|60']['nb_lignes']);
    }

    public function testOracleIndexEtDiffIdentiques(): void
    {
        $detail = [
            $this->xrgv('A', '3', '605200', '100', 'EX', 'REG'),
            $this->xrgv('B', '3', '605200', '40', 'ANT', 'REG'),
        ];
        $ref = ExecutionAgreagatsComparateur::bucketsXrgvTitreGnatDepuisDetail($detail, 2025, 'classeur', true);
        $ora = ExecutionAgreagatsComparateur::indexerBucketsOracle(
            [['titre' => 3, 'g_nat' => 60, 'regl_ex' => '100', 'regl_ant' => '40', 'nb_lignes' => 2]],
            ['titre', 'g_nat'],
            ['regl_ex', 'regl_ant'],
        );
        $ecarts = ExecutionAgreagatsComparateur::diffMontants($ref, $ora, ['regl_ex', 'regl_ant']);
        self::assertSame([], $ecarts);
    }

    public function testXlopTitreGnatEtMission(): void
    {
        $ordo = [
            [
                'ordonnance' => 'O1',
                'ex' => '2025',
                'tit' => '3',
                'titre' => '3',
                'nat' => '605200',
                'm_brut' => '250',
                'mis' => '10',
                'prog' => '100',
            ],
            [
                'ordonnance' => 'O2',
                'ex' => '2025',
                'tit' => '7', // hors 1–6 → exclu titre×g_nat
                'titre' => '7',
                'nat' => '100000',
                'm_brut' => '999',
                'mis' => '10',
                'prog' => '100',
            ],
        ];
        $tg = ExecutionAgreagatsComparateur::bucketsXlopTitreGnatDepuisDetail($ordo);
        $mp = ExecutionAgreagatsComparateur::bucketsXlopMissionProgDepuisDetail($ordo);

        self::assertSame('250.00', $tg['3|60']['ordonne']);
        self::assertArrayNotHasKey('7|10', $tg);
        self::assertSame('1249.00', $mp['10|100']['ordonne']); // 250+999
    }

    public function testGNatAlignement(): void
    {
        self::assertSame(60, ExecutionDepensesCalcul::gNat('605200'));
        self::assertSame(66, ExecutionDepensesCalcul::gNat('669101'));
        self::assertSame(0, ExecutionDepensesCalcul::gNat(''));
        self::assertTrue(ExecutionDepensesCalcul::garderTitre2Courant('669101', 'classeur'));
        self::assertFalse(ExecutionDepensesCalcul::garderTitre2Courant('605200', 'classeur'));
        self::assertFalse(ExecutionDepensesCalcul::garderTitre2Courant('669101', 'script'));
    }

    /**
     * @return array<string, mixed>
     */
    private function xrgv(
        string $ordo,
        string $titre,
        string $nat,
        string $mt,
        string $type,
        string $categ,
    ): array {
        return [
            'type' => $type,
            'type_1' => $type === 'ANT' ? 'FCT' : 'FCT',
            'categ' => $categ,
            'ex' => $type === 'ANT' ? '2024' : '2025',
            'dat_regl' => '2025-06-01',
            'ordonnance' => $ordo,
            'n_regl' => $ordo,
            'd_emis' => '2025-05-01',
            'min' => '1',
            'mission' => '10',
            'prog' => '100',
            'action' => '1',
            'titre' => $titre,
            'bop' => '1',
            'uo' => '1',
            'nat' => $nat,
            'matric' => '',
            'nom' => 'T',
            'm_regl' => $mt,
            'd_eche' => null,
        ];
    }
}
