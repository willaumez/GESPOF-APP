<?php

declare(strict_types=1);

namespace App\Tests\Module\ServiceOperationsFinancieres\Referentiels;

use App\Module\ServiceOperationsFinancieres\Referentiels\Support\ArbreRubriquesCalcul;
use PHPUnit\Framework\TestCase;

final class ArbreRubriquesCalculTest extends TestCase
{
    /**
     * T1
     * ├── A
     * │   └── A1
     * └── B
     * T2
     * └── C
     *
     * @return list<array{code: string, parent: ?string}>
     */
    private static function arbre(): array
    {
        return [
            ['code' => 'T1', 'parent' => null],
            ['code' => 'A', 'parent' => 'T1'],
            ['code' => 'A1', 'parent' => 'A'],
            ['code' => 'B', 'parent' => 'T1'],
            ['code' => 'T2', 'parent' => null],
            ['code' => 'C', 'parent' => 'T2'],
        ];
    }

    /**
     * @param array<string, array{parent: ?string, ordre: int, niveau: int}> $plan
     *
     * @return list<string> codes dans l'ordre global, préfixés de leur niveau
     */
    private static function lecture(array $plan): array
    {
        uasort($plan, static fn (array $a, array $b): int => $a['ordre'] <=> $b['ordre']);
        $lignes = [];
        foreach ($plan as $code => $p) {
            $lignes[] = $p['niveau'].':'.$code;
        }

        return $lignes;
    }

    public function testLaNumerotationSuitLeParcoursEnProfondeur(): void
    {
        $plan = ArbreRubriquesCalcul::numeroter(self::arbre());

        self::assertSame(['1:T1', '2:A', '3:A1', '2:B', '1:T2', '2:C'], self::lecture($plan));
        self::assertSame(['parent' => 'A', 'ordre' => 3, 'niveau' => 3], $plan['A1']);
    }

    public function testLOrdreGlobalEstRecalculeMemeSiLesOrdresStockesSontParFratrie(): void
    {
        // Ordres 1..n par fratrie (ancien réordonnancement) : la liste à plat triée par
        // (ordre, code) mélange les niveaux, mais l'ordre relatif des frères est conservé.
        $aPlat = [
            ['code' => 'A', 'parent' => 'T1'],
            ['code' => 'A1', 'parent' => 'A'],
            ['code' => 'C', 'parent' => 'T2'],
            ['code' => 'T1', 'parent' => null],
            ['code' => 'B', 'parent' => 'T1'],
            ['code' => 'T2', 'parent' => null],
        ];

        self::assertSame(
            ['1:T1', '2:A', '3:A1', '2:B', '1:T2', '2:C'],
            self::lecture(ArbreRubriquesCalcul::numeroter($aPlat)),
        );
    }

    public function testDeplacerSousUnAutreParentEmporteLeSousArbreEtRecalculeLesNiveaux(): void
    {
        $plan = ArbreRubriquesCalcul::deplacer(self::arbre(), 'A', 'T2', 0);

        self::assertSame(['1:T1', '2:B', '1:T2', '2:A', '3:A1', '2:C'], self::lecture($plan));
        self::assertSame('T2', $plan['A']['parent']);
        self::assertSame('A', $plan['A1']['parent']);
    }

    public function testDeplacerALaRacineEtPositionAuDelaDuDernier(): void
    {
        $plan = ArbreRubriquesCalcul::deplacer(self::arbre(), 'A1', null, 99);

        self::assertSame(['1:T1', '2:A', '2:B', '1:T2', '2:C', '1:A1'], self::lecture($plan));
        self::assertNull($plan['A1']['parent']);
    }

    public function testDeplacerParmiSesFreresChangeSeulementLeRang(): void
    {
        // B avant A : position 0 parmi les frères de T1 (B lui-même exclu).
        $plan = ArbreRubriquesCalcul::deplacer(self::arbre(), 'B', 'T1', 0);

        self::assertSame(['1:T1', '2:B', '2:A', '3:A1', '1:T2', '2:C'], self::lecture($plan));
    }

    public function testUnePositionNegativeVautEnPremier(): void
    {
        $plan = ArbreRubriquesCalcul::deplacer(self::arbre(), 'C', 'T1', -3);

        self::assertSame(['1:T1', '2:C', '2:A', '3:A1', '2:B', '1:T2'], self::lecture($plan));
    }

    public function testLesDeplacementsInterditsOntUnMotif(): void
    {
        $arbre = self::arbre();

        self::assertNull(ArbreRubriquesCalcul::motifRefusDeplacement($arbre, 'A', 'T2'));
        self::assertNull(ArbreRubriquesCalcul::motifRefusDeplacement($arbre, 'A', null));
        self::assertStringContainsString('introuvable', (string) ArbreRubriquesCalcul::motifRefusDeplacement($arbre, 'X', null));
        self::assertStringContainsString('introuvable', (string) ArbreRubriquesCalcul::motifRefusDeplacement($arbre, 'A', 'X'));
        self::assertStringContainsString('propre parent', (string) ArbreRubriquesCalcul::motifRefusDeplacement($arbre, 'A', 'A'));
        self::assertStringContainsString('sous-rubriques', (string) ArbreRubriquesCalcul::motifRefusDeplacement($arbre, 'T1', 'A1'));
        self::assertStringContainsString('sous-rubriques', (string) ArbreRubriquesCalcul::motifRefusDeplacement($arbre, 'A', 'A1'));
    }

    public function testReordonnerLesFreresRenumeroteToutLArbre(): void
    {
        $arbre = self::arbre();

        self::assertNull(ArbreRubriquesCalcul::motifRefusReordonnancement($arbre, null, ['T2', 'T1']));
        self::assertSame(
            ['1:T2', '2:C', '1:T1', '2:A', '3:A1', '2:B'],
            self::lecture(ArbreRubriquesCalcul::reordonner($arbre, null, ['T2', 'T1'])),
        );
    }

    public function testReordonnerExigeExactementLesFreres(): void
    {
        $arbre = self::arbre();

        self::assertSame('La liste des codes est vide.', ArbreRubriquesCalcul::motifRefusReordonnancement($arbre, 'T1', []));
        self::assertStringContainsString('exactement', (string) ArbreRubriquesCalcul::motifRefusReordonnancement($arbre, 'T1', ['A']));
        self::assertStringContainsString('exactement', (string) ArbreRubriquesCalcul::motifRefusReordonnancement($arbre, 'T1', ['A', 'A']));
        self::assertStringContainsString('n\'appartient pas', (string) ArbreRubriquesCalcul::motifRefusReordonnancement($arbre, 'T1', ['A', 'C']));
    }

    public function testUnParentInconnuEstTraiteCommeUneRacine(): void
    {
        $plan = ArbreRubriquesCalcul::numeroter([
            ['code' => 'T1', 'parent' => null],
            ['code' => 'O', 'parent' => 'DISPARU'],
        ]);

        self::assertSame(['1:T1', '1:O'], self::lecture($plan));
        self::assertNull($plan['O']['parent']);
    }
}
