<?php

declare(strict_types=1);

namespace App\Tests\Unit\Module\ServiceOperationsFinancieres;

use App\Module\ServiceOperationsFinancieres\Entite\Extraction\SofSyncActivite;
use App\Module\ServiceOperationsFinancieres\Repository\SofSyncActiviteRepository;
use App\Module\ServiceOperationsFinancieres\Service\SofSyncActivityChecker;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Clock\ClockInterface;

final class SofSyncActivityCheckerTest extends TestCase
{
    private SofSyncActiviteRepository&MockObject $repo;
    private ClockInterface&MockObject $clock;
    private SofSyncActivityChecker $checker;
    private \DateTimeImmutable $now;

    protected function setUp(): void
    {
        $this->repo = $this->createMock(SofSyncActiviteRepository::class);
        $this->clock = $this->createMock(ClockInterface::class);
        $this->now = new \DateTimeImmutable('2025-11-25 12:00:00+01:00');
        $this->clock->method('now')->willReturn($this->now);
        $this->checker = new SofSyncActivityChecker($this->repo, $this->clock, 30);
    }

    public function testActifADixMinutes(): void
    {
        $row = new SofSyncActivite(
            'ig-douanes',
            '2025-11',
            $this->now->modify('-10 minutes'),
            1,
        );
        $this->repo->method('trouver')->willReturn($row);

        self::assertTrue($this->checker->isActive('ig-douanes', '2025-11', $this->now));
    }

    public function testInactifATrenteEtUneMinutes(): void
    {
        $row = new SofSyncActivite(
            'ig-douanes',
            '2025-11',
            $this->now->modify('-31 minutes'),
            1,
        );
        $this->repo->method('trouver')->willReturn($row);

        self::assertFalse($this->checker->isActive('ig-douanes', '2025-11', $this->now));
    }

    public function testInactifSansActivite(): void
    {
        $this->repo->method('trouver')->willReturn(null);

        self::assertFalse($this->checker->isActive('ig-douanes', '2025-11', $this->now));
    }
}
