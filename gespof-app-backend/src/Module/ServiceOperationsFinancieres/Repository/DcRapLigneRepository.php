<?php

declare(strict_types=1);

namespace App\Module\ServiceOperationsFinancieres\Repository;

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
}