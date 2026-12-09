<?php

declare(strict_types=1);

namespace App\Module\ServiceOperationsFinancieres\Imports\Repository;

use App\Module\ServiceOperationsFinancieres\Entite\Import\DcRapLigne;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

/**
 * @extends ServiceEntityRepository<DcRapLigne>
 */
class DcRapLigneRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, DcRapLigne::class);
    }

    /**
     * @param list<int> $lotIds
     *
     * @return list<DcRapLigne>
     */
    public function listerParLots(array $lotIds): array
    {
        if ($lotIds === []) {
            return [];
        }

        /** @var list<DcRapLigne> */
        return $this->createQueryBuilder('r')
            ->andWhere('r.lot IN (:lots)')
            ->setParameter('lots', $lotIds)
            ->orderBy('r.echeance', 'ASC')
            ->addOrderBy('r.ordonnance', 'ASC')
            ->getQuery()
            ->getResult();
    }

    public function compterParLot(int $lotId): int
    {
        return (int) $this->createQueryBuilder('r')
            ->select('COUNT(r.id)')
            ->andWhere('r.lot = :lot')
            ->setParameter('lot', $lotId)
            ->getQuery()
            ->getSingleScalarResult();
    }

    public function sommeRapParLot(int $lotId): string
    {
        $s = $this->createQueryBuilder('r')
            ->select('COALESCE(SUM(r.rap), 0)')
            ->andWhere('r.lot = :lot')
            ->setParameter('lot', $lotId)
            ->getQuery()
            ->getSingleScalarResult();

        return number_format((float) $s, 2, '.', '');
    }

    /**
     * @return list<DcRapLigne>
     */
    public function listerParLotPagine(int $lotId, int $limit, int $offset): array
    {
        /** @var list<DcRapLigne> */
        return $this->createQueryBuilder('r')
            ->andWhere('r.lot = :lot')
            ->setParameter('lot', $lotId)
            ->orderBy('r.echeance', 'ASC')
            ->addOrderBy('r.ordonnance', 'ASC')
            ->addOrderBy('r.id', 'ASC')
            ->setFirstResult(max(0, $offset))
            ->setMaxResults(max(1, $limit))
            ->getQuery()
            ->getResult();
    }
}
