<?php

declare(strict_types=1);

namespace App\Tests\Unit\Module\ServiceOperationsFinancieres\Service;

use App\Module\ServiceOperationsFinancieres\Execution\Service\RapSituationService;
use App\Module\ServiceOperationsFinancieres\Parametrage\Support\RapParametresDefaut;
use PHPUnit\Framework\TestCase;

final class RapSituationServiceTest extends TestCase
{
    public function testPipelineConserveNegatifEtStatutArrieresSansEcheance(): void
    {
        $svc = new RapSituationService();
        $dv = new \DateTimeImmutable('2025-11-30');
        $params = RapParametresDefaut::script();

        $bop = [
            [
                'ECHÉANCE' => null,
                'TYPE' => 'FCT',
                'EX' => 2024,
                'ORDONNANCE' => '100',
                'N_LIG' => '1',
                'D_EMIS' => '2024-01-15',
                'MIN' => '1',
                'MINISTÈRE' => 'MIN A',
                'MIS' => '10',
                'MISSION' => 'Mis',
                'PROG' => '822',
                'PROGRAMME' => 'Prog',
                'ACT' => null,
                'TIT' => '2',
                'TITRE' => 'Titre',
                'BOP' => null,
                'UO' => null,
                'LIB_UO' => null,
                'PC' => null,
                'LIB_PC' => null,
                'NAT' => '661801',
                'NATURE' => 'Fonct',
                'MDR' => '100',
                'MATRIC' => null,
                'NOM' => 'X',
                'M_BRUT' => '1000',
                'RAP' => '-50.00',
                'D_VISA' => null,
                'OBJET' => null,
                'C_BLOCAG' => null,
                'L_BLOCAG' => null,
                'C_CATEG' => 'ENT',
                'ORIG' => null,
            ],
            [
                'ECHÉANCE' => '2025-01-01',
                'TYPE' => 'FCT',
                'EX' => 2025,
                'ORDONNANCE' => '200',
                'N_LIG' => '1',
                'D_EMIS' => '2025-02-01',
                'MIN' => '1',
                'MINISTÈRE' => 'MIN B',
                'MIS' => '10',
                'MISSION' => 'Mis',
                'PROG' => '100',
                'PROGRAMME' => 'P',
                'ACT' => null,
                'TIT' => '5',
                'TITRE' => 'Inv',
                'BOP' => null,
                'UO' => null,
                'LIB_UO' => null,
                'PC' => null,
                'LIB_PC' => null,
                'NAT' => '200001',
                'NATURE' => 'Inv',
                'MDR' => '100',
                'MATRIC' => null,
                'NOM' => 'Y',
                'M_BRUT' => '500',
                'RAP' => '500.00',
                'D_VISA' => null,
                'OBJET' => null,
                'C_BLOCAG' => null,
                'L_BLOCAG' => null,
                'C_CATEG' => 'ENT',
                'ORIG' => null,
            ],
        ];

        $cdel = [
            [
                'AAGEST' => 2025,
                'C_PCB' => null,
                'L_PCB' => null,
                'N_AD' => 'AD1',
                'C_MIN' => null,
                'C_MIS' => null,
                'L_MIS' => null,
                'C_PROG' => null,
                'C_ACT' => null,
                'C_TITR' => null,
                'C_BOP' => null,
                'C_UO' => null,
                'L_UO' => null,
                'M_DEL' => '100.00',
                'M_REGL' => '40.00',
                'RAP' => '60.00',
            ],
            [
                'AAGEST' => 2025,
                'N_AD' => 'AD0',
                'M_DEL' => '0',
                'M_REGL' => '0',
                'RAP' => '0.00',
            ],
        ];

        $r = $svc->calculer($bop, [], $cdel, $dv, $params);

        self::assertSame(2, $r['totaux']['nb_rap']);
        self::assertSame(1, $r['totaux']['nb_cdel']);
        self::assertSame(1, $r['controles']['nb_rap_negatifs']);
        self::assertSame(1, $r['controles']['nb_echeances_vides']);

        $sansEcheance = null;
        foreach ($r['lignes_rap'] as $l) {
            if ($l['ORDONNANCE'] === '100') {
                $sansEcheance = $l;
            }
        }
        self::assertNotNull($sansEcheance);
        self::assertSame('Arriérés', $sansEcheance['STATUT']);
        self::assertSame('0.00', $sansEcheance['Arriérés']);
        self::assertSame('0.00', $sansEcheance['Instances']);
        self::assertSame('FCT', $sansEcheance['TYPE']);
        self::assertSame('Fonctionnement', $sansEcheance['Invest']);
        self::assertSame('822:Prog', $sansEcheance['Prog_L']);

        $inv = null;
        foreach ($r['lignes_rap'] as $l) {
            if ($l['ORDONNANCE'] === '200') {
                $inv = $l;
            }
        }
        self::assertSame('INV', $inv['TYPE']);
        self::assertSame('Investissement', $inv['Invest']);
        self::assertSame('CRN', $inv['EXERCICE']);
    }

    public function testExclusionMdrEtOrdonnance(): void
    {
        $svc = new RapSituationService();
        $dv = new \DateTimeImmutable('2025-11-30');
        $params = RapParametresDefaut::script();
        $params['P8'] = ['999'];

        $bop = [
            $this->ligneBop('1', '900', 'ENT', 2024, '10'), // MDR exclu
            $this->ligneBop('999', '100', 'ENT', 2024, '20'), // OP hors RAP
            $this->ligneBop('2', '100', 'ENT', 2024, '30'),
        ];

        $r = $svc->calculer($bop, [], [], $dv, $params);
        self::assertSame(1, $r['totaux']['nb_rap']);
        self::assertSame('2', $r['lignes_rap'][0]['ORDONNANCE']);
        self::assertArrayHasKey('2', $r['controles']['ecartes_par_etape']);
        self::assertArrayHasKey('8', $r['controles']['ecartes_par_etape']);
    }

    public function testInvestVideSurAvantBop(): void
    {
        $svc = new RapSituationService();
        $dv = new \DateTimeImmutable('2025-11-30');
        $params = RapParametresDefaut::script();
        $avant = [
            [
                'ECHÉANCE' => '2020-01-01',
                'EX' => 2014,
                'ORDONNANCE' => '50',
                'N_LIG' => '1',
                'D_EMIS' => '2014-06-01',
                'MIN' => '1',
                'MINISTERE' => 'Min',
                'MIS' => '1',
                'MISSION' => 'M',
                'PROG' => '1',
                'PROGRAMME' => 'P',
                'TIT' => '5',
                'NAT' => '200001',
                'NATURE' => 'OK',
                'MDR' => '100',
                'M_BRUT' => '1',
                'RAP' => '100.00',
                'C_CATEG' => 'ENT',
            ],
        ];
        $r = $svc->calculer([], $avant, [], $dv, $params);
        self::assertSame(1, $r['totaux']['nb_rap']);
        self::assertSame('', $r['lignes_rap'][0]['Invest']);
        self::assertSame('INV', $r['lignes_rap'][0]['TYPE']);
        self::assertNotNull($r['lignes_rap'][0]['MINISTÈRE']);
    }

    /**
     * @return array<string, mixed>
     */
    private function ligneBop(string $ord, string $mdr, string $cat, int $ex, string $rap): array
    {
        return [
            'ECHÉANCE' => '2024-06-01',
            'EX' => $ex,
            'ORDONNANCE' => $ord,
            'N_LIG' => '1',
            'D_EMIS' => '2024-01-01',
            'MIN' => '1',
            'MINISTÈRE' => 'M',
            'MIS' => '1',
            'MISSION' => 'M',
            'PROG' => '1',
            'PROGRAMME' => 'P',
            'TIT' => '2',
            'NAT' => '661801',
            'NATURE' => 'N',
            'MDR' => $mdr,
            'M_BRUT' => $rap,
            'RAP' => $rap,
            'C_CATEG' => $cat,
        ];
    }
}
