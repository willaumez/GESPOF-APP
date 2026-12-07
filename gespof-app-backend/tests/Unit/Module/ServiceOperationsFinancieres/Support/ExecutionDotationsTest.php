<?php

declare(strict_types=1);

namespace App\Tests\Unit\Module\ServiceOperationsFinancieres\Support;

use App\Module\ServiceOperationsFinancieres\Entite\Referentiel\LfDepense;
use App\Module\ServiceOperationsFinancieres\Entite\Referentiel\LoiFinances;
use App\Module\ServiceOperationsFinancieres\Enum\TypeLoiFinances;
use App\Module\ServiceOperationsFinancieres\Execution\Support\ExecutionDotations;
use App\Module\ServiceOperationsFinancieres\Srot\Support\EquilibreDefinition;
use PHPUnit\Framework\TestCase;

final class ExecutionDotationsTest extends TestCase
{
    public function testLoiEnVigueurPreferLfr(): void
    {
        $lfi = new LoiFinances(2025, TypeLoiFinances::LFI, 'LFI');
        $lfr = new LoiFinances(2025, TypeLoiFinances::LFR, 'LFR');
        self::assertSame($lfr, ExecutionDotations::loiEnVigueur([$lfi, $lfr]));
        self::assertSame($lfi, ExecutionDotations::loiEnVigueur([$lfi]));
    }

    public function testIndexerNeDoublePasTitre(): void
    {
        $lfi = new LoiFinances(2025, TypeLoiFinances::LFI, 'LFI');
        $d1 = new LfDepense('100.00');
        $d1->setTitre('3');
        $d1->setNat('605101');
        $lfi->ajouterDepense($d1);
        $d2 = new LfDepense('50.00');
        $d2->setTitre('3');
        $d2->setNat('611001');
        $lfi->ajouterDepense($d2);

        $lfr = new LoiFinances(2025, TypeLoiFinances::LFR, 'LFR');
        $d3 = new LfDepense('200.00');
        $d3->setTitre('3');
        $d3->setNat('605101');
        $lfr->ajouterDepense($d3);

        $idx = ExecutionDotations::indexer([$lfi, $lfr]);
        self::assertSame('LFR', $idx['loi_type']);
        self::assertSame('200.00', $idx['par_titre']['3']);
        self::assertSame('200.00', $idx['par_titre_nature']['3|60']);
    }

    public function testEquilibreDefinitionContientSoldes(): void
    {
        $ids = array_column(EquilibreDefinition::lignes(), 'id');
        self::assertContains('R_DGI', $ids);
        self::assertContains('S_A', $ids);
        self::assertContains('S_E', $ids);
        self::assertContains('F_BTA', $ids);
        self::assertContains('HB_ARR', $ids);
    }
}
