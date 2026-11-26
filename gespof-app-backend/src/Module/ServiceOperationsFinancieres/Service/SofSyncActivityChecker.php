<?php

declare(strict_types=1);

namespace App\Module\ServiceOperationsFinancieres\Service;

use App\Module\ServiceOperationsFinancieres\Repository\SofSyncActiviteRepository;
use Psr\Clock\ClockInterface;

/**
 * Garde d'activité : la sync planifiée n'interroge Oracle que si (preset, plage) a été consulté récemment.
 */
final class SofSyncActivityChecker
{
    public function __construct(
        private readonly SofSyncActiviteRepository $repository,
        private readonly ClockInterface $clock,
        private readonly int $activityWindowMinutes = 30,
    ) {
    }

    public function isActive(string $preset, string $plageCle, ?\DateTimeImmutable $now = null): bool
    {
        $now ??= \DateTimeImmutable::createFromInterface($this->clock->now());
        $row = $this->repository->trouver($preset, $plageCle);
        if ($row === null) {
            return false;
        }

        $seuil = $now->modify(sprintf('-%d minutes', max(1, $this->activityWindowMinutes)));

        return $row->getLastActivityAt() >= $seuil;
    }

    public function activityWindowMinutes(): int
    {
        return max(1, $this->activityWindowMinutes);
    }
}
