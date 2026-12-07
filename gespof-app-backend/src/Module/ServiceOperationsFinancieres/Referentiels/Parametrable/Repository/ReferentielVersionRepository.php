<?php

declare(strict_types=1);

namespace App\Module\ServiceOperationsFinancieres\Referentiels\Parametrable\Repository;

use App\Module\ServiceOperationsFinancieres\Entite\Parametrable\Referentiel;
use App\Module\ServiceOperationsFinancieres\Entite\Parametrable\ReferentielVersion;
use App\Module\ServiceOperationsFinancieres\Enum\StatutVersionReferentiel;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

/**
 * @extends ServiceEntityRepository<ReferentielVersion>
 */
class ReferentielVersionRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, ReferentielVersion::class);
    }

    public function save(ReferentielVersion $version, bool $flush = false): void
    {
        $this->getEntityManager()->persist($version);
        if ($flush) {
            $this->getEntityManager()->flush();
        }
    }

    public function remove(ReferentielVersion $version, bool $flush = false): void
    {
        $this->getEntityManager()->remove($version);
        if ($flush) {
            $this->getEntityManager()->flush();
        }
    }

    public function findByReferentielAndNumero(Referentiel $referentiel, int $numero): ?ReferentielVersion
    {
        return $this->findOneBy(['referentiel' => $referentiel, 'numero' => $numero]);
    }

    public function findBrouillon(Referentiel $referentiel): ?ReferentielVersion
    {
        return $this->findOneBy([
            'referentiel' => $referentiel,
            'statut' => StatutVersionReferentiel::BROUILLON,
        ]);
    }

    /**
     * @return list<ReferentielVersion>
     */
    public function listerPourReferentiel(Referentiel $referentiel): array
    {
        /** @var list<ReferentielVersion> $rows */
        $rows = $this->createQueryBuilder('v')
            ->where('v.referentiel = :ref')
            ->setParameter('ref', $referentiel)
            ->orderBy('v.numero', 'DESC')
            ->getQuery()
            ->getResult();

        return $rows;
    }

    public function prochainNumero(Referentiel $referentiel): int
    {
        $max = $this->createQueryBuilder('v')
            ->select('MAX(v.numero)')
            ->where('v.referentiel = :ref')
            ->setParameter('ref', $referentiel)
            ->getQuery()
            ->getSingleScalarResult();

        return ((int) $max) + 1;
    }

    public function versionEnVigueur(Referentiel $referentiel, \DateTimeImmutable $date, ?int $exerciceAnnee = null): ?ReferentielVersion
    {
        $qb = $this->createQueryBuilder('v')
            ->where('v.referentiel = :ref')
            ->andWhere('v.statut = :publiee')
            ->andWhere('v.dateEffet <= :date')
            ->setParameter('ref', $referentiel)
            ->setParameter('publiee', StatutVersionReferentiel::PUBLIEE)
            ->setParameter('date', $date)
            ->orderBy('v.dateEffet', 'DESC')
            ->addOrderBy('v.numero', 'DESC')
            ->setMaxResults(5);

        if ($referentiel->isParExercice()) {
            $annee = $exerciceAnnee ?? (int) $date->format('Y');
            $qb->andWhere('v.exerciceAnnee = :exercice')->setParameter('exercice', $annee);
        }

        $candidats = $qb->getQuery()->getResult();
        if ($candidats === []) {
            return null;
        }

        return $candidats[0];
    }

    public function dernierePubliee(Referentiel $referentiel): ?ReferentielVersion
    {
        return $this->createQueryBuilder('v')
            ->where('v.referentiel = :ref')
            ->andWhere('v.statut = :publiee')
            ->setParameter('ref', $referentiel)
            ->setParameter('publiee', StatutVersionReferentiel::PUBLIEE)
            ->orderBy('v.numero', 'DESC')
            ->setMaxResults(1)
            ->getQuery()
            ->getOneOrNullResult();
    }
}