<?php

declare(strict_types=1);

namespace App\Module\ServiceOperationsFinancieres\Referentiels\Repository;

use App\Module\ServiceOperationsFinancieres\Entite\Recette\SocietePetroliere;
use App\Module\ServiceOperationsFinancieres\Entite\Referentiel\CompteExtraction;
use App\Module\ServiceOperationsFinancieres\Enum\FamilleCompteExtraction;
use Doctrine\ORM\EntityManagerInterface;

/**
 * Agrégat lecture Recette-pétrole : comptes famille PETROLE + sociétés.
 * Tables inchangées (sof_compte_extraction, sof_societe_petroliere).
 */
final class RecettePetroleRepository
{
    public const NIF_ABSENT_PETROLE = '739969U';

    public function __construct(
        private readonly EntityManagerInterface $em,
    ) {
    }

    /**
     * @return list<CompteExtraction>
     */
    public function listerComptesPetrole(
        ?bool $actifsSeulement = true,
        ?string $recherche = null,
    ): array {
        $qb = $this->em->createQueryBuilder()
            ->select('c')
            ->from(CompteExtraction::class, 'c')
            ->andWhere('c.famille = :famille')
            ->setParameter('famille', FamilleCompteExtraction::PETROLE)
            ->orderBy('c.ordre', 'ASC')
            ->addOrderBy('c.compte', 'ASC');

        if ($actifsSeulement === true) {
            $qb->andWhere('c.actif = true');
        } elseif ($actifsSeulement === false) {
            $qb->andWhere('c.actif = false');
        }

        if ($recherche !== null && trim($recherche) !== '') {
            $qb->andWhere('LOWER(c.compte) LIKE :q OR LOWER(c.libelle) LIKE :q OR LOWER(COALESCE(c.nature, \'\')) LIKE :q')
                ->setParameter('q', '%'.mb_strtolower(trim($recherche)).'%');
        }

        /** @var list<CompteExtraction> $rows */
        $rows = $qb->getQuery()->getResult();

        return $rows;
    }

    /**
     * @return list<SocietePetroliere>
     */
    public function listerSocietes(): array
    {
        /** @var list<SocietePetroliere> $societes */
        $societes = $this->em->createQueryBuilder()
            ->select('s')
            ->from(SocietePetroliere::class, 's')
            ->orderBy('s.matricule', 'ASC')
            ->getQuery()
            ->getResult();

        return $societes;
    }

    public function trouverSociete(string $matricule): ?SocietePetroliere
    {
        return $this->em->find(SocietePetroliere::class, $matricule);
    }

    public function trouverCompte(int $id): ?CompteExtraction
    {
        $entite = $this->em->find(CompteExtraction::class, $id);
        if (!$entite instanceof CompteExtraction) {
            return null;
        }
        if ($entite->getFamille() !== FamilleCompteExtraction::PETROLE) {
            return null;
        }

        return $entite;
    }

    public function alerteNifAbsentPresent(): bool
    {
        $nb = (int) $this->em->createQueryBuilder()
            ->select('COUNT(s.matricule)')
            ->from(SocietePetroliere::class, 's')
            ->andWhere('UPPER(s.champNif) = :nif')
            ->setParameter('nif', self::NIF_ABSENT_PETROLE)
            ->getQuery()
            ->getSingleScalarResult();

        return $nb > 0;
    }

    public function compterLotsParCompte(string $compte, ?string $nature): int
    {
        $sql = "SELECT COUNT(*) FROM sof_lot_import WHERE parametres->>'compte' = :compte";
        $params = ['compte' => $compte];
        if ($nature !== null && $nature !== '') {
            $sql .= " AND parametres->>'nature' = :nature";
            $params['nature'] = $nature;
        }

        return (int) $this->em->getConnection()->fetchOne($sql, $params);
    }
}
