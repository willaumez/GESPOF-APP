<?php

declare(strict_types=1);

namespace App\Module\ServiceOperationsFinancieres\Referentiels\Repository;

use App\Module\ServiceOperationsFinancieres\Entite\Referentiel\NatureAvance;
use App\Module\ServiceOperationsFinancieres\Entite\Referentiel\TitreGrandeNature;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

/**
 * Référentiel « Avances au budget » : natures à 2 chiffres et grille du titre budgétaire.
 *
 * @extends ServiceEntityRepository<NatureAvance>
 */
final class ReferentielAvancesBudgetRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, NatureAvance::class);
    }

    /**
     * @return list<NatureAvance>
     */
    public function natures(): array
    {
        /** @var list<NatureAvance> $out */
        $out = $this->createQueryBuilder('n')->orderBy('n.ordre', 'ASC')->addOrderBy('n.id', 'ASC')->getQuery()->getResult();

        return $out;
    }

    /**
     * @return list<NatureAvance>
     */
    public function naturesActives(): array
    {
        return array_values(array_filter($this->natures(), static fn (NatureAvance $n): bool => $n->estActif()));
    }

    /**
     * @return list<TitreGrandeNature>
     */
    public function grille(): array
    {
        /** @var list<TitreGrandeNature> $out */
        $out = $this->getEntityManager()->getRepository(TitreGrandeNature::class)->findBy([], ['ordre' => 'ASC', 'id' => 'ASC']);

        return $out;
    }

    public function ligneGrille(int $id): ?TitreGrandeNature
    {
        return $this->getEntityManager()->find(TitreGrandeNature::class, $id);
    }

    public function ordreSuivant(): int
    {
        return 10 + (int) $this->createQueryBuilder('n')->select('MAX(n.ordre)')->getQuery()->getSingleScalarResult();
    }
}
