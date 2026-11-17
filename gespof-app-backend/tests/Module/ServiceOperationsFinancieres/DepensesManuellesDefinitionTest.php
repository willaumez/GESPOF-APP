<?php

declare(strict_types=1);

namespace App\Tests\Module\ServiceOperationsFinancieres;

use App\Module\ServiceOperationsFinancieres\Enum\TypeGrille;
use App\Module\ServiceOperationsFinancieres\Support\DepensesManuellesDefinition;
use PHPUnit\Framework\TestCase;

final class DepensesManuellesDefinitionTest extends TestCase
{
    public function testCodesFixesSpec65(): void
    {
        $codes = DepensesManuellesDefinition::codesSrot();
        foreach (['N', 'P', 'AF', 'Q', 'R', 'AAE1', 'AAB', '410', '420', 'AO2', 'AO3'] as $c) {
            self::assertContains($c, $codes);
        }
    }

    public function testDetteBruteCodesFixes(): void
    {
        $parCode = [];
        foreach (DepensesManuellesDefinition::lignes(TypeGrille::DETTE_BRUTE) as $l) {
            $parCode[$l['code']] = $l['rubrique_code'];
        }
        self::assertSame('AAA', $parCode['principal_int']);
        self::assertSame('AZ', $parCode['principal_ext']);
        self::assertSame('Q', $parCode['interets_int']);
        self::assertSame('R', $parCode['interets_ext']);
    }

    public function testPersonnelCodesFixes(): void
    {
        $parCode = [];
        foreach (DepensesManuellesDefinition::lignes(TypeGrille::PERSONNEL) as $l) {
            $parCode[$l['code']] = $l['rubrique_code'];
        }
        self::assertSame('N', $parCode['solde_permanente']);
        self::assertSame('P', $parCode['monp']);
        self::assertSame('O', $parCode['rappel']);
        self::assertSame('AF', $parCode['pensions']);
    }
}
