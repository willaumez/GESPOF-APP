<?php

declare(strict_types=1);

namespace App\Module\ServiceOperationsFinancieres\Commun\Page\Repository;

use App\Module\ServiceOperationsFinancieres\Entite\Page\OracleSnapshot;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

/**
 * @extends ServiceEntityRepository<OracleSnapshot>
 */
class OracleSnapshotRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, OracleSnapshot::class);
    }

    public function trouver(string $preset, \DateTimeImmutable $debut, \DateTimeImmutable $fin): ?OracleSnapshot
    {
        /** @var OracleSnapshot|null $s */
        $s = $this->findOneBy([
            'preset' => $preset,
            'dateDebut' => $debut,
            'dateFin' => $fin,
        ]);

        return $s;
    }
}
