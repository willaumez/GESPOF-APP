<?php

declare(strict_types=1);

namespace App\Tests\Unit\Module\ServiceOperationsFinancieres;

use App\Module\ServiceOperationsFinancieres\Commun\Support\PlageCle;
use PHPUnit\Framework\TestCase;

final class PlageCleTest extends TestCase
{
    public function testMoisCompact(): void
    {
        $debut = new \DateTimeImmutable('2025-11-01');
        $fin = new \DateTimeImmutable('2025-11-21');
        self::assertSame('2025-11', PlageCle::depuisDates($debut, $fin));
    }

    public function testPlageArbitrary(): void
    {
        $debut = new \DateTimeImmutable('2025-10-15');
        $fin = new \DateTimeImmutable('2025-11-21');
        self::assertSame('2025-10-15_2025-11-21', PlageCle::depuisDates($debut, $fin));
    }
}
