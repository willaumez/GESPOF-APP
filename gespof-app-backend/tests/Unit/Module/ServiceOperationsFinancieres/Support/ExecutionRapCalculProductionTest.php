<?php

declare(strict_types=1);

namespace App\Tests\Unit\Module\ServiceOperationsFinancieres\Support;

use App\Module\ServiceOperationsFinancieres\Execution\Support\ExecutionRapCalcul;
use PHPUnit\Framework\TestCase;

final class ExecutionRapCalculProductionTest extends TestCase
{
    public function testDecouperSansEcheance(): void
    {
        $d = ExecutionRapCalcul::decouperRapProduction(
            '100.00',
            null,
            new \DateTimeImmutable('2025-11-30'),
            90,
        );
        self::assertSame('Arriérés', $d['statut']);
        self::assertSame('0.00', $d['arrieres']);
        self::assertSame('0.00', $d['instances']);
        self::assertSame(0, $d['time_to_rap']);
    }

    public function testDecouperArriere(): void
    {
        $d = ExecutionRapCalcul::decouperRapProduction(
            '100.00',
            new \DateTimeImmutable('2025-01-01'),
            new \DateTimeImmutable('2025-11-30'),
            90,
        );
        self::assertSame('Arriérés', $d['statut']);
        self::assertSame('100.00', $d['arrieres']);
        self::assertSame('0.00', $d['instances']);
    }

    public function testEtiquetteEntier(): void
    {
        self::assertSame('822:Prog', ExecutionRapCalcul::etiquetteCodeLibelle('822.0', 'Prog'));
        self::assertSame('822:', ExecutionRapCalcul::etiquetteCodeLibelle(822.0, ''));
    }
}
