<?php

declare(strict_types=1);

namespace App\Module\ServiceOperationsFinancieres\Execution\Repository;

use App\Module\ServiceOperationsFinancieres\Entite\Execution\ResumeExecutionProduction;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

/**
 * @extends ServiceEntityRepository<ResumeExecutionProduction>
 */
class ResumeExecutionProductionRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, ResumeExecutionProduction::class);
    }

    /**
     * @return list<ResumeExecutionProduction>
     */
    public function lister(int $exercice): array
    {
        return $this->createQueryBuilder('p')
            ->andWhere('p.exercice = :ex')
            ->andWhere('p.statut != :suppr')
            ->setParameter('ex', $exercice)
            ->setParameter('suppr', ResumeExecutionProduction::STATUT_SUPPRIMEE)
            ->orderBy('p.produitLe', 'DESC')
            ->getQuery()
            ->getResult();
    }

    public function prochaineVersion(int $exercice, \DateTimeInterface $dateValeur): int
    {
        $max = $this->createQueryBuilder('p')
            ->select('MAX(p.version)')
            ->andWhere('p.exercice = :ex')
            ->andWhere('p.dateValeur = :dv')
            ->setParameter('ex', $exercice)
            ->setParameter('dv', \DateTimeImmutable::createFromInterface($dateValeur)->setTime(0, 0))
            ->getQuery()
            ->getSingleScalarResult();

        return ((int) $max) + 1;
    }

    /**
     * @return list<ResumeExecutionProduction>
     */
    public function activesMemeDate(int $exercice, \DateTimeInterface $dateValeur): array
    {
        return $this->createQueryBuilder('p')
            ->andWhere('p.exercice = :ex')
            ->andWhere('p.dateValeur = :dv')
            ->andWhere('p.statut = :actif')
            ->setParameter('ex', $exercice)
            ->setParameter('dv', \DateTimeImmutable::createFromInterface($dateValeur)->setTime(0, 0))
            ->setParameter('actif', ResumeExecutionProduction::STATUT_ACTIVE)
            ->getQuery()
            ->getResult();
    }
}
