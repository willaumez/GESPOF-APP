<?php

declare(strict_types=1);

namespace App\Module\ServiceOperationsFinancieres\Imports\Extraction\Repository;

use App\Module\ServiceOperationsFinancieres\Entite\Extraction\SofSyncActivite;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\DBAL\Connection;
use Doctrine\Persistence\ManagerRegistry;

/**
 * @extends ServiceEntityRepository<SofSyncActivite>
 */
class SofSyncActiviteRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, SofSyncActivite::class);
    }

    public function trouver(string $preset, string $plageCle): ?SofSyncActivite
    {
        return $this->find(['preset' => $preset, 'plageCle' => $plageCle]);
    }

    /**
     * UPSERT PostgreSQL avec throttle : n'écrit que si last_activity_at &lt; seuil
     * (ou ligne absente). Retourne true si une écriture a eu lieu.
     */
    public function upsertThrottled(
        string $preset,
        string $plageCle,
        \DateTimeImmutable $now,
        ?int $userId,
        int $throttleSeconds,
    ): bool {
        $conn = $this->getEntityManager()->getConnection();
        $seuil = $now->modify(sprintf('-%d seconds', max(1, $throttleSeconds)));

        // INSERT si absent ; UPDATE seulement si activité plus ancienne que le throttle.
        $sql = <<<'SQL'
            INSERT INTO sof_sync_activite (preset, plage_cle, last_activity_at, last_user_id)
            VALUES (:preset, :plage_cle, :now, :user_id)
            ON CONFLICT (preset, plage_cle) DO UPDATE
            SET last_activity_at = EXCLUDED.last_activity_at,
                last_user_id = EXCLUDED.last_user_id
            WHERE sof_sync_activite.last_activity_at < :seuil
            SQL;

        $n = $conn->executeStatement($sql, [
            'preset' => $preset,
            'plage_cle' => $plageCle,
            'now' => $now->format(\DateTimeInterface::ATOM),
            'user_id' => $userId,
            'seuil' => $seuil->format(\DateTimeInterface::ATOM),
        ]);

        return $n > 0;
    }

    public function connection(): Connection
    {
        return $this->getEntityManager()->getConnection();
    }
}
