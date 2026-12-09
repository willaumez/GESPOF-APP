<?php

declare(strict_types=1);

namespace App\Tests\Unit\Module\ServiceOperationsFinancieres\Support;

use App\Module\ServiceOperationsFinancieres\Execution\Support\ExecutionDepensesCalcul;
use App\Module\ServiceOperationsFinancieres\Execution\Support\ExecutionDepensesParametres;
use PHPUnit\Framework\TestCase;

final class ExecutionDepensesCalculTest extends TestCase
{
    public function testGarderTitre2Classeur(): void
    {
        self::assertTrue(ExecutionDepensesCalcul::garderTitre2Courant('669100', 'classeur'));
        self::assertTrue(ExecutionDepensesCalcul::garderTitre2Courant('663200', 'classeur'));
        self::assertTrue(ExecutionDepensesCalcul::garderTitre2Courant('661103', 'classeur'));
        self::assertFalse(ExecutionDepensesCalcul::garderTitre2Courant('661909', 'classeur'));
        self::assertFalse(ExecutionDepensesCalcul::garderTitre2Courant('661909', 'script'));
        self::assertFalse(ExecutionDepensesCalcul::garderTitre2Courant('669100', 'script'));
    }

    public function testGNat(): void
    {
        self::assertSame(67, ExecutionDepensesCalcul::gNat('671111'));
        self::assertSame(66, ExecutionDepensesCalcul::gNat('661801'));
        self::assertSame(0, ExecutionDepensesCalcul::gNat(''));
    }

    public function testIgnoreLigneTotalLf(): void
    {
        self::assertTrue(ExecutionDepensesCalcul::estLigneTotalLf(['l_titre' => 'Total']));
        self::assertFalse(ExecutionDepensesCalcul::estLigneTotalLf(['titre' => '1', 'montant' => '10']));
    }

    public function testDedoublonnageEtCategReg(): void
    {
        $reglements = [
            $this->regl('ORD-1', '3', '605200', '100', 'EX'),
            $this->regl('ORD-1', '3', '605200', '100', 'EX'), // doublon
            $this->regl('ORD-2', '3', '605200', '50', 'EX', 'AUTRE'), // hors REG
        ];
        $ordo = [[
            'ordonnance' => 'ORD-1',
            'ex' => '2025',
            'tit' => '3',
            'nat' => '605200',
            'm_brut' => '200',
            'mis' => '10',
            'prog' => '100',
        ]];
        $lf = [[
            'titre' => '3',
            'nat' => '0',
            'montant' => '1000',
            'mission' => '10',
            'prog' => '100',
        ]];
        $r = ExecutionDepensesCalcul::calculer(2025, $reglements, $ordo, [], $lf);
        self::assertSame(1, $r['stats']['reglements_retenus']);
        self::assertFalse($r['blocage_publication']);
    }

    public function testTitre2ScriptVsClasseur(): void
    {
        $reglements = [
            $this->regl('A', '2', '669100', '10', 'EX'),
            $this->regl('B', '2', '661909', '20', 'EX'),
        ];
        $params = ExecutionDepensesParametres::defaut();
        $params->titre2Courant = 'classeur';
        $r1 = ExecutionDepensesCalcul::calculer(2025, $reglements, [], [], [
            ['titre' => '2', 'nat' => '0', 'montant' => '100', 'mission' => '1', 'prog' => '1'],
        ], [], [], null, $params);
        self::assertSame(1, $r1['stats']['reglements_retenus']);

        $params->titre2Courant = 'script';
        $r2 = ExecutionDepensesCalcul::calculer(2025, $reglements, [], [], [
            ['titre' => '2', 'nat' => '0', 'montant' => '100', 'mission' => '1', 'prog' => '1'],
        ], [], [], null, $params);
        self::assertSame(0, $r2['stats']['reglements_retenus']);
    }

    public function testHorsRapEtOrdonnancesComptes(): void
    {
        $reglements = [
            $this->regl('HORS', '3', '605200', '41', 'ANT'),
            $this->regl('IN', '3', '605200', '10', 'EX'),
        ];
        $ordo = [[
            'ordonnance' => 'IN',
            'ex' => '2025',
            'tit' => '3',
            'nat' => '605200',
            'm_brut' => '10',
            'mis' => '1',
            'prog' => '1',
        ]];
        $rap = [[
            'ordonnance' => 'RAP1',
            'titre' => '3',
            'nature' => '605200',
            'rap' => '5',
            'mis' => '1',
            'prog' => '1',
        ]];
        $r = ExecutionDepensesCalcul::calculer(2025, $reglements, $ordo, $rap, [
            ['titre' => '3', 'nat' => '0', 'montant' => '100', 'mission' => '1', 'prog' => '1'],
        ]);
        self::assertSame(1, $r['stats']['hors_nb']);
        self::assertSame('41.00', $r['stats']['hors_total']);
        self::assertSame(2, $r['stats']['reglements_retenus']);
    }

    public function testManuelsAjoutesAOrdonneEtReglEx(): void
    {
        $manuels = [[
            'categ' => 'REG',
            'type' => 'EX',
            'ex' => '2025',
            'titre' => '1',
            'nat' => '671111',
            'm_regl' => '373.00',
            'ordonnance' => 'MANUEL-interets',
            'manuel' => true,
            'mission' => '35',
            'prog' => '556',
            'mis' => '35',
        ]];
        $r = ExecutionDepensesCalcul::calculer(
            2025,
            [],
            [],
            [],
            [['titre' => '1', 'nat' => '0', 'montant' => '1000', 'mission' => '35', 'prog' => '556']],
            $manuels,
        );
        $ligne67 = null;
        foreach ($r['titres_natures'] as $l) {
            if (($l['code'] ?? '') === '1|67') {
                $ligne67 = $l;
                break;
            }
        }
        self::assertNotNull($ligne67);
        self::assertSame('373.00', $ligne67['ordonne']);
        self::assertSame('373.00', $ligne67['regl_ex']);
        self::assertSame(0, $r['stats']['hors_nb']);
        self::assertSame('0.00', $r['stats']['hors_total']);
        self::assertSame(0, $r['stats']['reglements_retenus']);
        self::assertSame(1, $r['stats']['reglements_retenus_avec_manuels']);
    }

    public function testPartHorsSansManuelsDansDenominateur(): void
    {
        $reglements = [
            $this->regl('HORS', '3', '605200', '50', 'ANT'),
            $this->regl('IN', '3', '605200', '50', 'EX'),
        ];
        $ordo = [[
            'ordonnance' => 'IN',
            'ex' => '2025',
            'tit' => '3',
            'nat' => '605200',
            'm_brut' => '50',
            'mis' => '1',
            'prog' => '1',
        ]];
        $manuels = [[
            'categ' => 'REG',
            'type' => 'EX',
            'ex' => '2025',
            'titre' => '1',
            'nat' => '671111',
            'm_regl' => '900',
            'ordonnance' => 'MANUEL-x',
            'manuel' => true,
            'mission' => '35',
            'prog' => '556',
            'mis' => '35',
        ]];
        $r = ExecutionDepensesCalcul::calculer(2025, $reglements, $ordo, [], [
            ['titre' => '3', 'nat' => '0', 'montant' => '100', 'mission' => '1', 'prog' => '1'],
            ['titre' => '1', 'nat' => '0', 'montant' => '100', 'mission' => '35', 'prog' => '556'],
        ], $manuels);
        // Part = 50 / 100 (oracle) = 50 %, pas 50/1000 avec manuels
        self::assertSame('50.00', $r['stats']['hors_total']);
        self::assertSame('50.00', $r['stats']['hors_part_pct']);
        self::assertSame('100.00', $r['stats']['total_reglements_oracle']);
    }

    public function testResteNegatifSansBlocage(): void
    {
        $reglements = [$this->regl('X', '3', '605200', '500', 'EX')];
        $ordo = [[
            'ordonnance' => 'X',
            'ex' => '2025',
            'tit' => '3',
            'nat' => '605200',
            'm_brut' => '100',
            'mis' => '1',
            'prog' => '1',
        ]];
        $r = ExecutionDepensesCalcul::calculer(2025, $reglements, $ordo, [], [
            ['titre' => '3', 'nat' => '0', 'montant' => '1000', 'mission' => '1', 'prog' => '1'],
        ]);
        self::assertFalse($r['blocage_publication']);
        self::assertGreaterThan(0, $r['nb_restes_negatifs']);
    }

    public function testDepuisAgregatsOracleAligneTotauxTitreNature(): void
    {
        $reglements = [
            $this->regl('ORD-1', '3', '605200', '100', 'EX'),
            $this->regl('ORD-2', '3', '605200', '40', 'ANT'),
        ];
        $ordo = [[
            'ordonnance' => 'ORD-1',
            'ex' => '2025',
            'tit' => '3',
            'nat' => '605200',
            'm_brut' => '200',
            'mis' => '10',
            'prog' => '100',
        ]];
        $lf = [[
            'titre' => '3',
            'nat' => '0',
            'montant' => '1000',
            'mission' => '10',
            'prog' => '100',
        ]];
        $detail = ExecutionDepensesCalcul::calculer(2025, $reglements, $ordo, [], $lf);

        $agreg = ExecutionDepensesCalcul::depuisAgregatsOracle(
            2025,
            [['titre' => '3', 'g_nat' => 60, 'regl_ex' => '100', 'regl_ant' => '40', 'nb_lignes' => 2]],
            [['mission' => '10', 'prog' => '100', 'regl_ex' => '100', 'regl_ant' => '40', 'nb_lignes' => 2]],
            [['titre' => '3', 'g_nat' => 60, 'ordonne' => '200', 'nb_lignes' => 1]],
            [['mission' => '10', 'prog' => '100', 'ordonne' => '200', 'nb_lignes' => 1]],
            [],
            $lf,
            [],
            [],
            [],
        );

        self::assertSame('agregat_oracle', $agreg['mode']);
        $cle = '3|60';
        $dLigne = null;
        $aLigne = null;
        foreach ($detail['titres_natures'] as $l) {
            if (($l['code'] ?? '') === $cle) {
                $dLigne = $l;
            }
        }
        foreach ($agreg['titres_natures'] as $l) {
            if (($l['code'] ?? '') === $cle) {
                $aLigne = $l;
            }
        }
        self::assertNotNull($dLigne);
        self::assertNotNull($aLigne);
        self::assertSame($dLigne['regl_ex'], $aLigne['regl_ex']);
        self::assertSame($dLigne['regl_ant'], $aLigne['regl_ant']);
        self::assertSame($dLigne['ordonne'], $aLigne['ordonne']);
    }

    /**
     * @return array<string, mixed>
     */
    private function regl(
        string $ordo,
        string $titre,
        string $nat,
        string $mt,
        string $type,
        string $categ = 'REG',
    ): array {
        return [
            'type' => $type,
            'type_1' => $type,
            'categ' => $categ,
            'ex' => '2025',
            'dat_regl' => '2025-06-01',
            'ordonnance' => $ordo,
            'n_regl' => $ordo,
            'titre' => $titre,
            'nat' => $nat,
            'm_regl' => $mt,
            'mission' => '1',
            'prog' => '1',
            'nom' => 'T',
        ];
    }
}
