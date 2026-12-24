<?php

declare(strict_types=1);

namespace App\Tests\Module\ServiceOperationsFinancieres;

use App\Module\ServiceOperationsFinancieres\Depenses\Support\DepensesManuellesDefinition;
use App\Module\ServiceOperationsFinancieres\Depenses\Support\ImputationsCalculEngine;
use App\Module\ServiceOperationsFinancieres\Depenses\Support\ImputationsModele;
use App\Module\ServiceOperationsFinancieres\Enum\TypeGrille;
use PHPUnit\Framework\TestCase;

final class DepensesManuellesDefinitionTest extends TestCase
{
    public function testCodesFixesSpec65(): void
    {
        $codes = DepensesManuellesDefinition::codesSrot();
        foreach (['N', 'P', 'AF', 'Q', 'R', 'AAE1', 'AAB', 'AO2', 'AO3', 'AAE8', 'T', 'U'] as $c) {
            self::assertContains($c, $codes);
        }
        // Reportées par la chaîne Retenues pension et CNAMGS : la saisie ne les alimente plus.
        self::assertNotContains('410', $codes);
        self::assertNotContains('420', $codes);
    }

    public function testDetteBruteCellulesExcel(): void
    {
        $codes = array_column(DepensesManuellesDefinition::lignes(TypeGrille::DETTE_BRUTE), 'code');
        foreach (['d13', 'd19', 'd26', 'd35'] as $c) {
            self::assertContains($c, $codes);
        }
    }

    public function testPersonnelLignesImputations(): void
    {
        $parCode = [];
        foreach (DepensesManuellesDefinition::lignes(TypeGrille::PERSONNEL) as $l) {
            $parCode[$l['code']] = $l['rubrique_code'];
        }
        self::assertSame('N', $parCode['l43']);
        self::assertSame('P', $parCode['l44']);
        self::assertSame('O', $parCode['l45']);
        self::assertSame('AF', $parCode['l48']);
    }

    public function testModeleCsv79Lignes(): void
    {
        $lignes = ImputationsModele::lignes();
        self::assertCount(79, $lignes);
        self::assertSame(3, $lignes[0]['ligne']);
        self::assertSame(81, $lignes[array_key_last($lignes)]['ligne']);
    }

    public function testFormuleInteretsOtaEtEmission(): void
    {
        $engine = new ImputationsCalculEngine();
        $modele = ImputationsModele::lignes();
        $aux = [
            TypeGrille::RECAP_BTA_OTA->value => [
                'c11' => '100.00',
                'c12' => '50.00',
                'c7' => '200.00',
                'c10' => '30.00',
            ],
        ];
        $vals = $engine->evaluerMois($modele, $aux, []);
        // L10 intérêts OTA = -(C11+C12)
        self::assertSame('-150.00', $vals[10]);
        // L64 émission OTA = C7+C10
        self::assertSame('230.00', $vals[64]);
    }

    public function testFormuleAgregatInterieure(): void
    {
        $engine = new ImputationsCalculEngine();
        $modele = ImputationsModele::lignes();
        $aux = [
            TypeGrille::DETTE_BRUTE->value => [
                'd19' => '10.00',
                'd20' => '20.00',
                'd21' => '30.00',
            ],
        ];
        // L9 intérêts emprunts obligataires = SAISIE
        $saisies = [9 => '40.00', 10 => '0.00'];
        // Wait L10 is CALCULEE from Récap — leave 0
        $vals = $engine->evaluerMois($modele, $aux, $saisies);
        // L6=10, L7=20, L8=30, L9=40, L10=0 → L5 = SUM(C6:C10)=100
        self::assertSame('10.00', $vals[6]);
        self::assertSame('100.00', $vals[5]);
    }
}
