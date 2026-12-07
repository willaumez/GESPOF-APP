<?php

declare(strict_types=1);

namespace App\Module\ServiceOperationsFinancieres\Execution\Repository;

use App\Module\ServiceOperationsFinancieres\Entite\Execution\ExecutionDepensesProduction;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

/**
 * @extends ServiceEntityRepository<ExecutionDepensesProduction>
 */
class ExecutionDepensesProductionRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, ExecutionDepensesProduction::class);
    }

    /**
     * @return list<ExecutionDepensesProduction>
     */
    public function lister(int $exercice): array
    {
        return $this->createQueryBuilder('p')
            ->andWhere('p.exercice = :ex')
            ->andWhere('p.statut != :suppr')
            ->setParameter('ex', $exercice)
            ->setParameter('suppr', ExecutionDepensesProduction::STATUT_SUPPRIMEE)
            ->orderBy('p.produitLe', 'DESC')
            ->getQuery()
            ->getResult();
    }

    /**
     * @return list<ExecutionDepensesProduction>
     */
    public function activesMemeDate(int $exercice, \DateTimeInterface $dateValeur): array
    {
        return $this->createQueryBuilder('p')
            ->andWhere('p.exercice = :ex')
            ->andWhere('p.dateValeur = :dv')
            ->andWhere('p.statut = :actif')
            ->setParameter('ex', $exercice)
            ->setParameter('dv', \DateTimeImmutable::createFromInterface($dateValeur)->setTime(0, 0))
            ->setParameter('actif', ExecutionDepensesProduction::STATUT_ACTIVE)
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
     * Dernière production ACTIVE + OK dont la date de valeur ≤ date de situation.
     */
    public function derniereActive(int $exercice, \DateTimeInterface $dateSituation): ?ExecutionDepensesProduction
    {
        return $this->createQueryBuilder('p')
            ->andWhere('p.exercice = :ex')
            ->andWhere('p.statut = :actif')
            ->andWhere('p.etatJob = :ok')
            ->andWhere('p.dateValeur <= :dv')
            ->setParameter('ex', $exercice)
            ->setParameter('actif', ExecutionDepensesProduction::STATUT_ACTIVE)
            ->setParameter('ok', ExecutionDepensesProduction::JOB_OK)
            ->setParameter('dv', \DateTimeImmutable::createFromInterface($dateSituation)->setTime(0, 0))
            ->orderBy('p.dateValeur', 'DESC')
            ->addOrderBy('p.version', 'DESC')
            ->setMaxResults(1)
            ->getQuery()
            ->getOneOrNullResult();
    }

    public function activeExacte(int $exercice, \DateTimeInterface $dateValeur): ?ExecutionDepensesProduction
    {
        return $this->createQueryBuilder('p')
            ->andWhere('p.exercice = :ex')
            ->andWhere('p.dateValeur = :dv')
            ->andWhere('p.statut = :actif')
            ->andWhere('p.etatJob = :ok')
            ->setParameter('ex', $exercice)
            ->setParameter('dv', \DateTimeImmutable::createFromInterface($dateValeur)->setTime(0, 0))
            ->setParameter('actif', ExecutionDepensesProduction::STATUT_ACTIVE)
            ->setParameter('ok', ExecutionDepensesProduction::JOB_OK)
            ->orderBy('p.version', 'DESC')
            ->setMaxResults(1)
            ->getQuery()
            ->getOneOrNullResult();
    }
}
