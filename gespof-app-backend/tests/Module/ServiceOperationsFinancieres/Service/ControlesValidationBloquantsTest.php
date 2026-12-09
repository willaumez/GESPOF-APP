<?php

declare(strict_types=1);

namespace App\Tests\Module\ServiceOperationsFinancieres\Service;

use App\Module\ServiceOperationsFinancieres\Commun\Periode\Service\ControlesValidationService;
use App\Module\ServiceOperationsFinancieres\Enum\StatutControleValidation;
use PHPUnit\Framework\TestCase;

/**
 * Les bloquants sont extraits des contrôles déjà évalués (plus de seconde évaluation complète).
 */
final class ControlesValidationBloquantsTest extends TestCase
{
    public function testNeGardeQueLesControlesBloquantsDansLOrdre(): void
    {
        $controles = [
            ['code' => 'LOTS', 'statut' => StatutControleValidation::BLOQUANT->value],
            ['code' => 'ECARTS', 'statut' => 'OK'],
            ['code' => 'RAP', 'statut' => StatutControleValidation::BLOQUANT->value],
            ['code' => 'SANS_STATUT'],
        ];

        $bloquants = ControlesValidationService::bloquantsParmi($controles);

        self::assertSame(['LOTS', 'RAP'], array_column($bloquants, 'code'));
        self::assertSame([0, 1], array_keys($bloquants), 'Liste réindexée (sérialisée en tableau JSON).');
    }

    public function testAucunBloquant(): void
    {
        self::assertSame([], ControlesValidationService::bloquantsParmi([['code' => 'ECARTS', 'statut' => 'OK']]));
    }
}
