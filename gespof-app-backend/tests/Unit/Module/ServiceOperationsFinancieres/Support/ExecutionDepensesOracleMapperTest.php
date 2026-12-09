<?php

declare(strict_types=1);

namespace App\Tests\Unit\Module\ServiceOperationsFinancieres\Support;

use App\Module\ServiceOperationsFinancieres\Execution\Support\ExecutionDepensesCalcul;
use App\Module\ServiceOperationsFinancieres\Execution\Support\ExecutionDepensesOracleMapper;
use App\Shared\Exception\DonneesInvalidesException;
use PHPUnit\Framework\TestCase;

final class ExecutionDepensesOracleMapperTest extends TestCase
{
    public function testNormaliserXrgvClesMajuscules(): void
    {
        $n = ExecutionDepensesOracleMapper::normaliserXrgv([
            'TYPE' => 'EX',
            'CATEG' => 'REG',
            'EX' => '2025',
            'DAT_REGL' => '15/06/2025',
            'ORDONNANCE' => 'ORD-42',
            'N_REGL' => 'R1',
            'MISSION' => '10',
            'PROG' => '100',
            'TITRE' => '3',
            'NAT' => '605200',
            'NOM' => 'Bénéficiaire X',
            'M_REGL' => '1 234,50',
        ]);

        self::assertSame('ORD-42', $n['ordonnance']);
        self::assertSame('2025-06-15', $n['dat_regl']);
        self::assertSame('Bénéficiaire X', $n['nom']);
        self::assertSame('3', $n['titre']);
        self::assertSame('1234.50', $n['m_regl']);
        self::assertSame('REG', $n['categ']);
        self::assertNotNull($n['cle_doublon']);
    }

    public function testNormaliserXlopClesMajusculesTitCodePasLibelle(): void
    {
        $n = ExecutionDepensesOracleMapper::normaliserXlop([
            'ORDONNANCE' => 'ORD-7',
            'EX' => '2025',
            'ECHEANCE' => '2025-07-01',
            'D_EMIS' => '01/06/2025',
            'MIS' => '10',
            'PROG' => '100',
            'MISSION' => 'Libellé mission',
            'PROGRAMME' => 'Libellé programme',
            'TIT' => '4',
            'TITRE' => 'Transferts',
            'NAT' => '645601',
            'M_BRUT' => '5000',
            'NOM' => 'Dest',
        ]);

        self::assertSame('ORD-7', $n['ordonnance']);
        self::assertSame('4', $n['tit']);
        self::assertSame('4', $n['titre']);
        self::assertNotSame('Transferts', $n['tit']);
        self::assertSame('5000.00', $n['m_brut']);
        self::assertSame('10', $n['mis']);
        self::assertSame('Libellé mission', $n['mission']);
    }

    public function testXrgvColonneObligatoireAbsente(): void
    {
        $this->expectException(DonneesInvalidesException::class);
        $this->expectExceptionMessage('ORDONNANCE');
        ExecutionDepensesOracleMapper::normaliserXrgv([
            'TITRE' => '3',
            'M_REGL' => '10',
        ]);
    }

    public function testXlopColonneObligatoireAbsente(): void
    {
        $this->expectException(DonneesInvalidesException::class);
        $this->expectExceptionMessage('TIT');
        ExecutionDepensesOracleMapper::normaliserXlop([
            'ORDONNANCE' => 'O1',
            'EX' => '2025',
            'M_BRUT' => '10',
        ]);
    }

    public function testApresMappingHorsNEstPasToutLeFichier(): void
    {
        $xrgvBrut = [
            [
                'TYPE' => 'EX', 'CATEG' => 'REG', 'EX' => '2025',
                'DAT_REGL' => '2025-06-01', 'ORDONNANCE' => 'IN',
                'N_REGL' => '1', 'MISSION' => '1', 'PROG' => '1',
                'TITRE' => '3', 'NAT' => '605200', 'NOM' => 'A', 'M_REGL' => '10',
            ],
            [
                'TYPE' => 'ANT', 'CATEG' => 'REG', 'EX' => '2024',
                'DAT_REGL' => '2025-06-02', 'ORDONNANCE' => 'HORS',
                'N_REGL' => '2', 'MISSION' => '1', 'PROG' => '1',
                'TITRE' => '3', 'NAT' => '605200', 'NOM' => 'B', 'M_REGL' => '41',
            ],
        ];
        $xlopBrut = [
            [
                'ORDONNANCE' => 'IN', 'EX' => '2025', 'TIT' => '3',
                'NAT' => '605200', 'M_BRUT' => '10', 'MIS' => '1', 'PROG' => '1',
            ],
        ];

        $reglements = array_map(
            static fn (array $l) => ExecutionDepensesOracleMapper::normaliserXrgv($l),
            $xrgvBrut,
        );
        $ordonnances = array_map(
            static fn (array $l) => ExecutionDepensesOracleMapper::normaliserXlop($l),
            $xlopBrut,
        );

        $r = ExecutionDepensesCalcul::calculer(
            2025,
            $reglements,
            $ordonnances,
            [['ordonnance' => 'RAP1', 'titre' => '3', 'nature' => '605200', 'rap' => '5', 'mis' => '1', 'prog' => '1']],
            [['titre' => '3', 'nat' => '0', 'montant' => '100', 'mission' => '1', 'prog' => '1']],
        );

        self::assertSame(2, $r['stats']['reglements_retenus']);
        self::assertSame(1, $r['stats']['hors_nb']);
        self::assertSame('41.00', $r['stats']['hors_total']);
        self::assertNotSame($r['stats']['reglements_retenus'], $r['stats']['hors_nb']);
        self::assertGreaterThan(0, (float) $r['stats']['hors_total']);
        $hors = $r['hors_ordonnances'][0];
        self::assertSame('HORS', $hors['ordonnance']);
        self::assertSame('B', $hors['nom']);
        self::assertSame('3', $hors['titre']);
    }
}
