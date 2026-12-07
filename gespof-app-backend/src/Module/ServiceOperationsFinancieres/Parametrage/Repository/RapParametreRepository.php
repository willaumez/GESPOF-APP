<?php

declare(strict_types=1);

namespace App\Module\ServiceOperationsFinancieres\Parametrage\Repository;

use App\Module\ServiceOperationsFinancieres\Entite\Rap\RapParametre;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

/**
 * @extends ServiceEntityRepository<RapParametre>
 */
class RapParametreRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, RapParametre::class);
    }

    /**
     * @return list<RapParametre>
     */
    public function listerParExercice(int $exercice): array
    {
        return $this->createQueryBuilder('p')
            ->andWhere('p.exercice = :ex')
            ->setParameter('ex', $exercice)
            ->orderBy('p.cle', 'ASC')
            ->getQuery()
            ->getResult();
    }

    public function trouver(int $exercice, string $cle): ?RapParametre
    {
        return $this->findOneBy(['exercice' => $exercice, 'cle' => $cle]);
    }
}
