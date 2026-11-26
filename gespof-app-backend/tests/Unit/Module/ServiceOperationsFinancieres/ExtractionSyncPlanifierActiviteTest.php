<?php

declare(strict_types=1);

namespace App\Tests\Unit\Module\ServiceOperationsFinancieres;

use App\Module\ServiceOperationsFinancieres\Service\SofSyncActivityChecker;
use PHPUnit\Framework\TestCase;

/**
 * Garde planifiée : la décision skipped_inactive repose sur SofSyncActivityChecker
 * (couvert par SofSyncActivityCheckerTest). Ce test documente le contrat.
 */
final class ExtractionSyncPlanifierActiviteTest extends TestCase
{
    public function testContratFenetreActiviteParDefaut(): void
    {
        $checker = new SofSyncActivityChecker(
            $this->createMock(\App\Module\ServiceOperationsFinancieres\Repository\SofSyncActiviteRepository::class),
            $this->createMock(\Psr\Clock\ClockInterface::class),
            30,
        );
        self::assertSame(30, $checker->activityWindowMinutes());
    }
}
