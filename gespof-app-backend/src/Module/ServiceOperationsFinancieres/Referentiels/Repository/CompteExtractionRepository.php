<?php

declare(strict_types=1);

namespace App\Module\ServiceOperationsFinancieres\Referentiels\Repository;

use App\Module\ServiceOperationsFinancieres\Entite\Referentiel\CompteExtraction;
use App\Module\ServiceOperationsFinancieres\Enum\FamilleCompteExtraction;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

/**
 * @extends ServiceEntityRepository<CompteExtraction>
 */
class CompteExtractionRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, CompteExtraction::class);
    }

    /**
     * @return list<CompteExtraction>
     */
    public function listerActifs(
        FamilleCompteExtraction $famille,
        \DateTimeInterface $date,
    ): array {
        /** @var list<CompteExtraction> $tous */
        $tous = $this->createQueryBuilder('c')
            ->andWhere('c.famille = :famille')
            ->andWhere('c.actif = true')
            ->setParameter('famille', $famille)
            ->orderBy('c.ordre', 'ASC')
            ->addOrderBy('c.compte', 'ASC')
            ->getQuery()
            ->getResult();

        return array_values(array_filter(
            $tous,
            static fn (CompteExtraction $c): bool => $c->estValideA($date),
        ));
    }

    /**
     * @return list<CompteExtraction>
     */
    public function lister(
        ?FamilleCompteExtraction $famille = null,
        ?bool $actifsSeulement = null,
        ?string $recherche = null,
    ): array {
        $qb = $this->createQueryBuilder('c')
            ->orderBy('c.famille', 'ASC')
            ->addOrderBy('c.ordre', 'ASC')
            ->addOrderBy('c.compte', 'ASC');

        if ($famille instanceof FamilleCompteExtraction) {
            $qb->andWhere('c.famille = :famille')->setParameter('famille', $famille);
        }
        if ($actifsSeulement === true) {
            $qb->andWhere('c.actif = true');
        } elseif ($actifsSeulement === false) {
            $qb->andWhere('c.actif = false');
        }
        if ($recherche !== null && trim($recherche) !== '') {
            $qb->andWhere('LOWER(c.compte) LIKE :q OR LOWER(c.libelle) LIKE :q')
                ->setParameter('q', '%'.mb_strtolower(trim($recherche)).'%');
        }

        /** @var list<CompteExtraction> $rows */
        $rows = $qb->getQuery()->getResult();

        return $rows;
    }

    public function trouver(
        FamilleCompteExtraction $famille,
        string $compte,
        ?string $nature,
    ): ?CompteExtraction {
        $qb = $this->createQueryBuilder('c')
            ->andWhere('c.famille = :famille')
            ->andWhere('c.compte = :compte')
            ->setParameter('famille', $famille)
            ->setParameter('compte', $compte)
            ->setMaxResults(1);
        if ($nature === null || $nature === '') {
            $qb->andWhere('c.nature IS NULL');
        } else {
            $qb->andWhere('c.nature = :nature')->setParameter('nature', $nature);
        }

        return $qb->getQuery()->getOneOrNullResult();
    }

    public function trouverActifParCle(
        FamilleCompteExtraction $famille,
        string $compte,
        ?string $nature,
    ): ?CompteExtraction {
        $qb = $this->createQueryBuilder('c')
            ->andWhere('c.famille = :famille')
            ->andWhere('c.compte = :compte')
            ->andWhere('c.actif = true')
            ->setParameter('famille', $famille)
            ->setParameter('compte', $compte)
            ->setMaxResults(1);
        if ($nature === null || $nature === '') {
            $qb->andWhere('c.nature IS NULL');
        } else {
            $qb->andWhere('c.nature = :nature')->setParameter('nature', $nature);
        }

        return $qb->getQuery()->getOneOrNullResult();
    }

    public function compterLotsParCompte(string $compte, ?string $nature = null): int
    {
        $conn = $this->getEntityManager()->getConnection();
        $sql = "SELECT COUNT(*) FROM sof_lot_import WHERE parametres->>'compte' = :compte";
        $params = ['compte' => $compte];
        if ($nature !== null && $nature !== '') {
            $sql .= " AND parametres->>'nature' = :nature";
            $params['nature'] = $nature;
        }

        return (int) $conn->fetchOne($sql, $params);
    }
}
