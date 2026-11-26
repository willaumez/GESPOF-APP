<?php

declare(strict_types=1);

namespace App\Module\ServiceOperationsFinancieres\Service;

use App\Module\ServiceOperationsFinancieres\Repository\SofSyncActiviteRepository;
use App\Module\ServiceOperationsFinancieres\Support\PlageCle;
use App\Module\ServiceOperationsFinancieres\Support\PlageDates;
use Psr\Clock\ClockInterface;
use Psr\Log\LoggerInterface;

/**
 * Enregistre l'activité utilisateur par (preset, plage_cle) pour la garde de sync.
 */
final class SofSyncActiviteTracker
{
    /** @var array<string, true> */
    private array $ecritsCetteRequete = [];

    public function __construct(
        private readonly SofSyncActiviteRepository $repository,
        private readonly ClockInterface $clock,
        private readonly LoggerInterface $logger,
        private readonly int $throttleSeconds = 60,
    ) {
    }

    /**
     * @param list<string> $presets
     */
    public function enregistrer(array $presets, string $plageCle, ?int $userId): void
    {
        if ($presets === [] || $plageCle === '') {
            return;
        }

        $now = \DateTimeImmutable::createFromInterface($this->clock->now());

        foreach ($presets as $preset) {
            $code = trim($preset);
            if ($code === '') {
                continue;
            }
            $cleCache = $code.'|'.$plageCle;
            if (isset($this->ecritsCetteRequete[$cleCache])) {
                continue;
            }
            $this->ecritsCetteRequete[$cleCache] = true;

            try {
                $this->repository->upsertThrottled(
                    $code,
                    $plageCle,
                    $now,
                    $userId,
                    $this->throttleSeconds,
                );
            } catch (\Throwable $e) {
                $this->logger->warning('sof_sync.activite.echec', [
                    'preset' => $code,
                    'plage_cle' => $plageCle,
                    'message' => $e->getMessage(),
                ]);
            }
        }
    }

    /**
     * @param list<string> $presets
     */
    public function enregistrerPourPlage(array $presets, PlageDates $plage, ?int $userId): void
    {
        $this->enregistrer($presets, PlageCle::depuisPlage($plage), $userId);
    }
}
