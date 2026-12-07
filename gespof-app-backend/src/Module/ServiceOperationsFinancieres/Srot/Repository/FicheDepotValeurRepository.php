<?php

declare(strict_types=1);

namespace App\Module\ServiceOperationsFinancieres\Srot\Repository;

use App\Module\ServiceOperationsFinancieres\Entite\Referentiel\FicheDepotValeur;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

/**
 * @extends ServiceEntityRepository<FicheDepotValeur>
 */
class FicheDepotValeurRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, FicheDepotValeur::class);
    }

    /**
     * @return list<FicheDepotValeur>
     */
    public function listerPourDate(int $exerciceAnnee, \DateTimeImmutable $date): array
    {
        /** @var list<FicheDepotValeur> $rows */
        $rows = $this->createQueryBuilder('v')
            ->andWhere('v.exerciceAnnee = :ex')
            ->andWhere('v.dateValeur = :d')
            ->setParameter('ex', $exerciceAnnee)
            ->setParameter('d', $date)
            ->orderBy('v.ordre', 'ASC')
            ->getQuery()
            ->getResult();

        return $rows;
    }

    public function findOne(int $exerciceAnnee, int $ordre, \DateTimeImmutable $date): ?FicheDepotValeur
    {
        return $this->findOneBy([
            'exerciceAnnee' => $exerciceAnnee,
            'ordre' => $ordre,
            'dateValeur' => $date,
        ]);
    }
}
