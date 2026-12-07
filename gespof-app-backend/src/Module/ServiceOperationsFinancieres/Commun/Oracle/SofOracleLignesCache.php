<?php

declare(strict_types=1);

namespace App\Module\ServiceOperationsFinancieres\Commun\Oracle;

use Symfony\Contracts\Cache\CacheInterface;
use Symfony\Contracts\Cache\ItemInterface;

/**
 * Cache partagé des extractions Oracle live (TTL aligné fraîcheur sources SOF).
 *
 * Stocké dans var/sof-oracle-cache (hors var/cache) pour survivre à cache:clear.
 */
final class SofOracleLignesCache
{
    /** Aligné fraîcheur sources SOF (30 min). */
    public const TTL = 1800;

    public function __construct(
        private readonly CacheInterface $cache,
    ) {
    }

    /**
     * @template T of array
     *
     * @param callable(): T $factory
     *
     * @return T
     */
    public function obtenir(string $cle, callable $factory, bool $force = false): array
    {
        if ($force) {
            $this->cache->delete($cle);
        }

        /** @var T $valeur */
        $valeur = $this->cache->get($cle, function (ItemInterface $item) use ($factory): array {
            $item->expiresAfter(self::TTL);

            return $factory();
        });

        return $valeur;
    }

    public function invalider(string $cle): void
    {
        $this->cache->delete($cle);
    }
}
