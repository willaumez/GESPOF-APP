<?php

declare(strict_types=1);

namespace App\Module\ServiceOperationsFinancieres\Srot\Repository;

use App\Module\ServiceOperationsFinancieres\Entite\Referentiel\SrotArchive;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

/**
 * @extends ServiceEntityRepository<SrotArchive>
 */
class SrotArchiveRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, SrotArchive::class);
    }

    /**
     * Dernière version d'archive pour le mois (lecture situation validée).
     *
     * @return list<SrotArchive>
     */
    public function listerParExerciceMois(int $exerciceAnnee, int $mois): array
    {
        $version = $this->derniereVersion($exerciceAnnee, $mois);
        if ($version < 1) {
            return [];
        }

        /** @var list<SrotArchive> $rows */
        $rows = $this->createQueryBuilder('a')
            ->andWhere('a.exerciceAnnee = :a')
            ->andWhere('a.mois = :m')
            ->andWhere('a.version = :v')
            ->setParameter('a', $exerciceAnnee)
            ->setParameter('m', $mois)
            ->setParameter('v', $version)
            ->orderBy('a.id', 'ASC')
            ->getQuery()
            ->getResult();

        return $rows;
    }

    public function derniereVersion(int $exerciceAnnee, int $mois): int
    {
        $v = $this->createQueryBuilder('a')
            ->select('MAX(a.version)')
            ->andWhere('a.exerciceAnnee = :a')
            ->andWhere('a.mois = :m')
            ->setParameter('a', $exerciceAnnee)
            ->setParameter('m', $mois)
            ->getQuery()
            ->getSingleScalarResult();

        return $v !== null ? (int) $v : 0;
    }

    /**
     * Conservé pour migrations / tests — ne plus utiliser à la réouverture.
     */
    public function supprimerParExerciceMois(int $exerciceAnnee, int $mois): int
    {
        return $this->createQueryBuilder('a')
            ->delete()
            ->andWhere('a.exerciceAnnee = :a')
            ->andWhere('a.mois = :m')
            ->setParameter('a', $exerciceAnnee)
            ->setParameter('m', $mois)
            ->getQuery()
            ->execute();
    }

    public function existe(int $exerciceAnnee, int $mois): bool
    {
        return $this->derniereVersion($exerciceAnnee, $mois) > 0;
    }
}
