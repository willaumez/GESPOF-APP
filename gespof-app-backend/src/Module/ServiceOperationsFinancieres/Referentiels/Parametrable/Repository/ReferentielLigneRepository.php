<?php

declare(strict_types=1);

namespace App\Module\ServiceOperationsFinancieres\Referentiels\Parametrable\Repository;

use App\Module\ServiceOperationsFinancieres\Entite\Parametrable\ReferentielLigne;
use App\Module\ServiceOperationsFinancieres\Entite\Parametrable\ReferentielVersion;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

/**
 * @extends ServiceEntityRepository<ReferentielLigne>
 */
class ReferentielLigneRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, ReferentielLigne::class);
    }

    public function save(ReferentielLigne $ligne, bool $flush = false): void
    {
        $this->getEntityManager()->persist($ligne);
        if ($flush) {
            $this->getEntityManager()->flush();
        }
    }

    public function remove(ReferentielLigne $ligne, bool $flush = false): void
    {
        $this->getEntityManager()->remove($ligne);
        if ($flush) {
            $this->getEntityManager()->flush();
        }
    }

    /**
     * @return list<ReferentielLigne>
     */
    public function listerPourVersion(ReferentielVersion $version, bool $activesSeulement = true): array
    {
        $qb = $this->createQueryBuilder('l')
            ->where('l.version = :version')
            ->setParameter('version', $version)
            ->orderBy('l.ordre', 'ASC')
            ->addOrderBy('l.priorite', 'ASC')
            ->addOrderBy('l.cle', 'ASC');
        if ($activesSeulement) {
            $qb->andWhere('l.actif = true');
        }

        /** @var list<ReferentielLigne> */
        return $qb->getQuery()->getResult();
    }

    public function findOneParCle(ReferentielVersion $version, string $cle): ?ReferentielLigne
    {
        return $this->findOneBy(['version' => $version, 'cle' => $cle]);
    }
}