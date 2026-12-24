<?php

declare(strict_types=1);

namespace App\Module\ServiceOperationsFinancieres\Referentiels\Repository;

use App\Module\ServiceOperationsFinancieres\Entite\Referentiel\ExceptionCreditDelegue;
use App\Module\ServiceOperationsFinancieres\Entite\Referentiel\RegleLigneCreditDelegue;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

/**
 * Référentiel « Crédits délégués » : exceptions par n° d'AD et lignes SROT par exercice.
 *
 * @extends ServiceEntityRepository<ExceptionCreditDelegue>
 */
final class ReferentielCreditsDeleguesRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, ExceptionCreditDelegue::class);
    }

    /**
     * @return list<ExceptionCreditDelegue>
     */
    public function exceptions(): array
    {
        /** @var list<ExceptionCreditDelegue> $out */
        $out = $this->createQueryBuilder('e')->orderBy('e.numeroAd', 'ASC')->getQuery()->getResult();

        return $out;
    }

    public function exceptionParAd(string $numeroAd): ?ExceptionCreditDelegue
    {
        return $this->findOneBy(['numeroAd' => $numeroAd]);
    }

    /**
     * Lignes SROT par exercice (COURANT puis ARRIERE).
     *
     * @return array<string, RegleLigneCreditDelegue>
     */
    public function lignes(): array
    {
        $out = [];
        foreach ($this->getEntityManager()->getRepository(RegleLigneCreditDelegue::class)->findAll() as $l) {
            $out[$l->getExercice()] = $l;
        }
        uksort($out, static fn (string $a, string $b): int => array_search($a, array_keys(RegleLigneCreditDelegue::EXERCICES), true) <=> array_search($b, array_keys(RegleLigneCreditDelegue::EXERCICES), true));

        return $out;
    }
}
