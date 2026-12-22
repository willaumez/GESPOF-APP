<?php

declare(strict_types=1);

namespace App\Tests\Module\ServiceOperationsFinancieres\Commun\Periode;

use App\Module\ServiceOperationsFinancieres\Commun\Periode\Support\CreationExerciceCalcul;
use PHPUnit\Framework\TestCase;

final class CreationExerciceCalculTest extends TestCase
{
    public function testUneAnneeAbsenteDansLaPlageEstAcceptee(): void
    {
        self::assertNull(CreationExerciceCalcul::motifRefus(2024, false));
    }

    public function testUneAnneeExistanteOuHorsPlageEstRefusee(): void
    {
        self::assertStringContainsString('existe déjà', (string) CreationExerciceCalcul::motifRefus(2022, true));
        self::assertStringContainsString('hors plage', (string) CreationExerciceCalcul::motifRefus(1989, false));
        self::assertStringContainsString('hors plage', (string) CreationExerciceCalcul::motifRefus(2101, false));
    }

    public function testLesParametresViennentDeLExercicePrecedentLePlusProche(): void
    {
        self::assertSame(2022, CreationExerciceCalcul::anneeSourceParametres([2022, 2026, 2027], 2024));
        self::assertSame(2027, CreationExerciceCalcul::anneeSourceParametres([2022, 2026, 2027], 2030));
    }

    public function testSansExercicePrecedentLeSuivantLePlusProcheSert(): void
    {
        self::assertSame(2022, CreationExerciceCalcul::anneeSourceParametres([2022, 2026], 2020));
        self::assertNull(CreationExerciceCalcul::anneeSourceParametres([], 2024));
    }

    public function testLePrefixeAdReprendLesDeuxDerniersChiffres(): void
    {
        self::assertSame(24, CreationExerciceCalcul::prefixeAd(2024));
        self::assertSame(5, CreationExerciceCalcul::prefixeAd(2005));
    }

    public function testOuvreLeMoisEnCoursDeLAnneeEnCoursSinonJanvier(): void
    {
        $aujourdhui = new \DateTimeImmutable('2026-12-21');
        self::assertSame(12, CreationExerciceCalcul::moisInitial(2026, $aujourdhui));
        self::assertSame(1, CreationExerciceCalcul::moisInitial(2023, $aujourdhui));
        self::assertSame(1, CreationExerciceCalcul::moisInitial(2027, $aujourdhui));
    }
}
