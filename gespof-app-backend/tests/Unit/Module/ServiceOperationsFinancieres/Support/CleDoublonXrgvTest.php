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
}
