<?php

declare(strict_types=1);

namespace App\Module\ServiceOperationsFinancieres\Execution\Repository;

use App\Module\ServiceOperationsFinancieres\Entite\Rap\RapProduction;
use App\Module\ServiceOperationsFinancieres\Entite\Rap\RapProductionLigne;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

/**
 * @extends ServiceEntityRepository<RapProductionLigne>
 */
class RapProductionLigneRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, RapProductionLigne::class);
    }

    /**
     * @return list<RapProductionLigne>
     */
    public function listerRetenues(RapProduction $production): array
    {
        return $this->createQueryBuilder('l')
            ->andWhere('l.production = :p')
            ->andWhere('l.etapeExclusion IS NULL')
            ->setParameter('p', $production)
            ->getQuery()
            ->getResult();
    }

    /**
     * @return list<RapProductionLigne>
     */
    public function listerParSource(RapProduction $production, string $source, bool $retenuesSeules = true): array
    {
        $qb = $this->createQueryBuilder('l')
            ->andWhere('l.production = :p')
            ->andWhere('l.source = :s')
            ->setParameter('p', $production)
            ->setParameter('s', $source);
        if ($retenuesSeules) {
            $qb->andWhere('l.etapeExclusion IS NULL');
        }

        return $qb->getQuery()->getResult();
    }

    public function supprimerPourProduction(RapProduction $production): int
    {
        return (int) $this->createQueryBuilder('l')
            ->delete()
            ->andWhere('l.production = :p')
            ->setParameter('p', $production)
            ->getQuery()
            ->execute();
    }
}
