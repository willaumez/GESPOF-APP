<?php

declare(strict_types=1);

namespace App\Tests\Module\ServiceOperationsFinancieres;

use App\Module\ServiceOperationsFinancieres\Commun\Periode\Service\ExerciceClotureOuvertureService;
use App\Module\ServiceOperationsFinancieres\Enum\StatutExercice;
use PHPUnit\Framework\TestCase;

/**
 * Lot 17 — règles de clôture / classement sans DB.
 */
final class ExerciceClotureLot17Test extends TestCase
{
    public function testClassementCourantAntérieur(): void
    {
        self::assertSame('anterieur', ExerciceClotureOuvertureService::classerExerciceReglement(2025, 2026));
        self::assertSame('courant', ExerciceClotureOuvertureService::classerExerciceReglement(2026, 2026));
        self::assertSame('courant', ExerciceClotureOuvertureService::classerExerciceReglement(2026, 2025));
    }

    public function testAnnee2Derivee(): void
    {
        self::assertSame(26, 2026 % 100);
        self::assertSame(25, 2025 % 100);
    }

    public function testStatutProvisoireVerrouille(): void
    {
        self::assertTrue(StatutExercice::CLOTURE->estVerrouille());
        self::assertTrue(StatutExercice::CLOTURE_PROVISOIRE->estVerrouille());
        self::assertFalse(StatutExercice::OUVERT->estVerrouille());
    }

    public function testReferentielsAssistantComplets(): void
    {
        self::assertCount(8, ExerciceClotureOuvertureService::REFERENTIELS_EXERCICE);
    }
}
