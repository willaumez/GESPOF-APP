<?php

declare(strict_types=1);

namespace App\Module\ServiceOperationsFinancieres\Imports\Repository;

use App\Module\ServiceOperationsFinancieres\Entite\Import\IgOperation;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

/**
 * @extends ServiceEntityRepository<IgOperation>
 */
class IgOperationRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, IgOperation::class);
    }

    /**
     * @return list<IgOperation>
     */
    public function listerParLot(int $lotId, int $limit = 5000, int $offset = 0): array
    {
        return $this->listerParLots([$lotId], $limit, $offset);
    }

    /**
     * @param list<int> $lotIds
     *
     * @return list<IgOperation>
     */
    public function listerParLots(array $lotIds, int $limit = 5000, int $offset = 0): array
    {
        $lotIds = array_values(array_unique(array_filter(
            array_map(static fn ($id): int => (int) $id, $lotIds),
            static fn (int $id): bool => $id > 0,
        )));
        if ($lotIds === []) {
            return [];
        }

        /** @var list<IgOperation> $lignes */
        $lignes = $this->createQueryBuilder('o')
            ->andWhere('o.lot IN (:lotIds)')
            ->setParameter('lotIds', $lotIds)
            ->orderBy('o.cIt', 'ASC')
            ->addOrderBy('o.dCpta', 'ASC')
            ->addOrderBy('o.nRegl', 'ASC')
            ->addOrderBy('o.id', 'ASC')
            ->setFirstResult(max(0, $offset))
            ->setMaxResults(max(1, $limit))
            ->getQuery()
            ->getResult();

        return $lignes;
    }

    public function compterParLot(int $lotId): int
    {
        return $this->compterParLots([$lotId]);
    }

    /**
     * @param list<int> $lotIds
     */
    public function compterParLots(array $lotIds): int
    {
        $lotIds = array_values(array_unique(array_filter(
            array_map(static fn ($id): int => (int) $id, $lotIds),
            static fn (int $id): bool => $id > 0,
        )));
        if ($lotIds === []) {
            return 0;
        }

        return (int) $this->createQueryBuilder('o')
            ->select('COUNT(o.id)')
            ->andWhere('o.lot IN (:lotIds)')
            ->setParameter('lotIds', $lotIds)
            ->getQuery()
            ->getSingleScalarResult();
    }
}
