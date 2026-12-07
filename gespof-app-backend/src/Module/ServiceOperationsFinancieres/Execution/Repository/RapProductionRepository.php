<?php

declare(strict_types=1);

namespace App\Module\ServiceOperationsFinancieres\Execution\Repository;

use App\Module\ServiceOperationsFinancieres\Entite\Rap\RapProduction;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

/**
 * @extends ServiceEntityRepository<RapProduction>
 */
class RapProductionRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, RapProduction::class);
    }

    /**
     * @return list<RapProduction>
     */
    public function listerParExercice(int $exercice): array
    {
        return $this->createQueryBuilder('p')
            ->andWhere('p.exercice = :ex')
            ->setParameter('ex', $exercice)
            ->orderBy('p.creeLe', 'DESC')
            ->getQuery()
            ->getResult();
    }

    /**
     * @return list<RapProduction>
     */
    public function activesMemeDate(int $exercice, string $type, \DateTimeInterface $dateFin): array
    {
        return $this->createQueryBuilder('p')
            ->andWhere('p.exercice = :ex')
            ->andWhere('p.type = :type')
            ->andWhere('p.dateFin = :fin')
            ->andWhere('p.statut = :actif')
            ->setParameter('ex', $exercice)
            ->setParameter('type', $type)
            ->setParameter('fin', \DateTimeImmutable::createFromInterface($dateFin)->setTime(0, 0))
            ->setParameter('actif', RapProduction::STATUT_ACTIVE)
            ->getQuery()
            ->getResult();
    }

    public function prochaineVersion(int $exercice, string $type, \DateTimeInterface $dateFin): int
    {
        $max = $this->createQueryBuilder('p')
            ->select('MAX(p.version)')
            ->andWhere('p.exercice = :ex')
            ->andWhere('p.type = :type')
            ->andWhere('p.dateFin = :fin')
            ->setParameter('ex', $exercice)
            ->setParameter('type', $type)
            ->setParameter('fin', \DateTimeImmutable::createFromInterface($dateFin)->setTime(0, 0))
            ->getQuery()
            ->getSingleScalarResult();

        return ((int) $max) + 1;
    }

    /**
     * Dernière production BRUT ACTIVE dont date_fin ≤ date de situation.
     */
    public function derniereBrutActive(int $exercice, \DateTimeInterface $dateSituation): ?RapProduction
    {
        return $this->createQueryBuilder('p')
            ->andWhere('p.exercice = :ex')
            ->andWhere('p.type = :type')
            ->andWhere('p.statut = :actif')
            ->andWhere('p.etatJob = :ok')
            ->andWhere('p.dateFin <= :fin')
            ->setParameter('ex', $exercice)
            ->setParameter('type', RapProduction::TYPE_BRUT)
            ->setParameter('actif', RapProduction::STATUT_ACTIVE)
            ->setParameter('ok', RapProduction::JOB_OK)
            ->setParameter('fin', \DateTimeImmutable::createFromInterface($dateSituation)->setTime(0, 0))
            ->orderBy('p.dateFin', 'DESC')
            ->addOrderBy('p.version', 'DESC')
            ->setMaxResults(1)
            ->getQuery()
            ->getOneOrNullResult();
    }
}
