<?php

declare(strict_types=1);

namespace App\Tests\Unit\Module\ServiceOperationsFinancieres;

use App\Module\ServiceOperationsFinancieres\Repository\SofSyncActiviteRepository;
use App\Module\ServiceOperationsFinancieres\Service\SofSyncActiviteTracker;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Clock\ClockInterface;
use Psr\Log\NullLogger;

final class SofSyncActiviteTrackerTest extends TestCase
{
    private SofSyncActiviteRepository&MockObject $repo;
    private SofSyncActiviteTracker $tracker;

    protected function setUp(): void
    {
        $this->repo = $this->createMock(SofSyncActiviteRepository::class);
        $clock = $this->createMock(ClockInterface::class);
        $clock->method('now')->willReturn(new \DateTimeImmutable('2025-11-25 12:00:00+01:00'));
        $this->tracker = new SofSyncActiviteTracker($this->repo, $clock, new NullLogger(), 60);
    }

    public function testDeuxAppelsMemeRequeteUneSeuleEcriture(): void
    {
        $this->repo->expects(self::once())
            ->method('upsertThrottled')
            ->with('ig-douanes', '2025-11', self::anything(), 7, 60)
            ->willReturn(true);

        $this->tracker->enregistrer(['ig-douanes'], '2025-11', 7);
        $this->tracker->enregistrer(['ig-douanes'], '2025-11', 7);
    }

    public function testListeVideNeFaitRien(): void
    {
        $this->repo->expects(self::never())->method('upsertThrottled');
        $this->tracker->enregistrer([], '2025-11', 1);
    }
}
