<?php

declare(strict_types=1);

namespace App\Module\ServiceOperationsFinancieres\Repository;

use App\Module\ServiceOperationsFinancieres\Entite\Import\DcCdel;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

/**
 * @extends ServiceEntityRepository<DcCdel>
 */
class DcCdelRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, DcCdel::class);
    }

    /**
     * @param list<int> $lotIds
     *
     * @return list<DcCdel>
     */
    public function listerParLots(array $lotIds): array
    {
        if ($lotIds === []) {
            return [];
        }

        /** @var list<DcCdel> */
        return $this->createQueryBuilder('c')
            ->andWhere('c.lot IN (:lots)')
            ->setParameter('lots', $lotIds)
            ->getQuery()
            ->getResult();
    }
}