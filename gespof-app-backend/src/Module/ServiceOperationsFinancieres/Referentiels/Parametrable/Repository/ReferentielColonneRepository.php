<?php

declare(strict_types=1);

namespace App\Module\ServiceOperationsFinancieres\Referentiels\Parametrable\Repository;

use App\Module\ServiceOperationsFinancieres\Entite\Parametrable\Referentiel;
use App\Module\ServiceOperationsFinancieres\Entite\Parametrable\ReferentielColonne;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

/**
 * @extends ServiceEntityRepository<ReferentielColonne>
 */
class ReferentielColonneRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, ReferentielColonne::class);
    }

    public function save(ReferentielColonne $colonne, bool $flush = false): void
    {
        $this->getEntityManager()->persist($colonne);
        if ($flush) {
            $this->getEntityManager()->flush();
        }
    }

    public function remove(ReferentielColonne $colonne, bool $flush = false): void
    {
        $this->getEntityManager()->remove($colonne);
        if ($flush) {
            $this->getEntityManager()->flush();
        }
    }

    /**
     * @return list<ReferentielColonne>
     */
    public function listerPourReferentiel(Referentiel $referentiel, ?\DateTimeImmutable $aLaDate = null): array
    {
        $qb = $this->createQueryBuilder('c')
            ->where('c.referentiel = :ref')
            ->setParameter('ref', $referentiel)
            ->orderBy('c.ordre', 'ASC')
            ->addOrderBy('c.code', 'ASC');

        /** @var list<ReferentielColonne> $colonnes */
        $colonnes = $qb->getQuery()->getResult();
        if ($aLaDate === null) {
            return $colonnes;
        }

        return array_values(array_filter($colonnes, static function (ReferentielColonne $c) use ($aLaDate): bool {
            if ($c->getValideDu() !== null && $c->getValideDu() > $aLaDate) {
                return false;
            }
            if ($c->getValideAu() !== null && $c->getValideAu() < $aLaDate) {
                return false;
            }

            return true;
        }));
    }

    public function findOneParCode(Referentiel $referentiel, string $code): ?ReferentielColonne
    {
        return $this->findOneBy(['referentiel' => $referentiel, 'code' => $code]);
    }
}