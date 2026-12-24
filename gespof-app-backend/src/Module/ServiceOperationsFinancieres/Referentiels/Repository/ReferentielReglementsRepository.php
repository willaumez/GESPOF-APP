<?php

declare(strict_types=1);

namespace App\Module\ServiceOperationsFinancieres\Referentiels\Repository;

use App\Module\ServiceOperationsFinancieres\Entite\Referentiel\RegleReglementOrdonnance;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

/**
 * Règles du référentiel « Règlements sur ordonnances ».
 *
 * @extends ServiceEntityRepository<RegleReglementOrdonnance>
 */
final class ReferentielReglementsRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, RegleReglementOrdonnance::class);
    }

    /**
     * Toutes les règles, actives ou non, dans l'ordre d'application.
     *
     * @return list<RegleReglementOrdonnance>
     */
    public function dansLOrdre(): array
    {
        /** @var list<RegleReglementOrdonnance> $regles */
        $regles = $this->createQueryBuilder('r')
            ->orderBy('r.ordre', 'ASC')
            ->getQuery()
            ->getResult();

        return $regles;
    }

    public function parOrdre(int $ordre): ?RegleReglementOrdonnance
    {
        return $this->findOneBy(['ordre' => $ordre]);
    }
}
