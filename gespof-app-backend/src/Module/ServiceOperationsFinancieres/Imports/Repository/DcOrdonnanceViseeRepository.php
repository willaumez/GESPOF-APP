<?php

declare(strict_types=1);

namespace App\Module\ServiceOperationsFinancieres\Imports\Repository;

use App\Module\ServiceOperationsFinancieres\Entite\Import\DcOrdonnanceVisee;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

/**
 * @extends ServiceEntityRepository<DcOrdonnanceVisee>
 */
class DcOrdonnanceViseeRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, DcOrdonnanceVisee::class);
    }

    /**
     * @param list<int> $lotIds
     *
     * @return list<DcOrdonnanceVisee>
     */
    public function listerParLots(array $lotIds): array
    {
        if ($lotIds === []) {
            return [];
        }

        /** @var list<DcOrdonnanceVisee> */
        return $this->createQueryBuilder('o')
            ->andWhere('o.lot IN (:lots)')
            ->setParameter('lots', $lotIds)
            ->orderBy('o.dEmis', 'ASC')
            ->addOrderBy('o.ordonnance', 'ASC')
            ->getQuery()
            ->getResult();
    }
}