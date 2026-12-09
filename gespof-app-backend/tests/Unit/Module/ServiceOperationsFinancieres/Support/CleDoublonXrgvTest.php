<?php

declare(strict_types=1);

namespace App\Tests\Unit\Module\ServiceOperationsFinancieres\Support;

use App\Module\ServiceOperationsFinancieres\Imports\Support\CleDoublonXrgv;
use PHPUnit\Framework\TestCase;

final class CleDoublonXrgvTest extends TestCase
{
    public function testCleStableSur20Colonnes(): void
    {
        $base = [
            'type' => 'EX',
            'type_1' => '',
            'categ' => 'REG',
            'ex' => '2025',
            'dat_regl' => '2025-11-15',
            'ordonnance' => 'ORD-1',
            'n_regl' => '1',
            'd_emis' => '2025-01-10',
            'min' => '53',
            'mission' => '35',
            'prog' => '556',
            'action' => '',
            'titre' => '1',
            'bop' => '',
            'uo' => '',
            'nat' => '671111',
            'matric' => '',
            'nom' => 'TEST',
            'm_regl' => '1000.00',
            'd_eche' => '',
        ];
        $a = CleDoublonXrgv::calculer($base);
        $b = CleDoublonXrgv::calculer($base);
        self::assertNotNull($a);
        self::assertSame($a, $b);
    }

    public function testDoublonDetecte(): void
    {
        $l1 = [
            'type' => 'EX', 'categ' => 'REG', 'ex' => '2025', 'dat_regl' => '2025-01-01',
            'ordonnance' => 'X', 'n_regl' => '1', 'titre' => '3', 'nat' => '605200',
            'm_regl' => '50', 'nom' => 'A',
        ];
        $l2 = $l1;
        self::assertSame(CleDoublonXrgv::calculer($l1), CleDoublonXrgv::calculer($l2));
        $l2['m_regl'] = '51';
        self::assertNotSame(CleDoublonXrgv::calculer($l1), CleDoublonXrgv::calculer($l2));
    }

    public function testLigneVideRetourneNull(): void
    {
        self::assertNull(CleDoublonXrgv::calculer([]));
    }

    public function testMarquerGardeLaPremiereOccurrenceEtMarqueLesSuivantes(): void
    {
        $a = ['type' => 'EX', 'categ' => 'REG', 'ordonnance' => 'X', 'n_regl' => '1', 'm_regl' => '50'];
        $b = ['type' => 'EX', 'categ' => 'REG', 'ordonnance' => 'Y', 'n_regl' => '2', 'm_regl' => '70'];

        $marquees = CleDoublonXrgv::marquer([$a, $b, $a, $a, [], []]);

        self::assertSame([false, false, true, true, false, false], array_column($marquees, 'doublon'));
        // La clé précalculée (cle_doublon) est reprise telle quelle.
        $avecCle = CleDoublonXrgv::marquer([['cle_doublon' => 'K'], ['cle_doublon' => 'K', 'm_regl' => '1']]);
        self::assertSame([false, true], array_column($avecCle, 'doublon'));
    }
}
