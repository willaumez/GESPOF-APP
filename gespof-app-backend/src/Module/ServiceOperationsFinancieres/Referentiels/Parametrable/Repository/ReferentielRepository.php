<?php

declare(strict_types=1);

namespace App\Module\ServiceOperationsFinancieres\Referentiels\Parametrable\Repository;

use App\Module\ServiceOperationsFinancieres\Entite\Parametrable\Referentiel;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

/**
 * @extends ServiceEntityRepository<Referentiel>
 */
class ReferentielRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, Referentiel::class);
    }

    public function save(Referentiel $referentiel, bool $flush = false): void
    {
        $this->getEntityManager()->persist($referentiel);
        if ($flush) {
            $this->getEntityManager()->flush();
        }
    }

    public function remove(Referentiel $referentiel, bool $flush = false): void
    {
        $this->getEntityManager()->remove($referentiel);
        if ($flush) {
            $this->getEntityManager()->flush();
        }
    }

    public function findOneByCode(string $code): ?Referentiel
    {
        return $this->findOneBy(['code' => strtoupper(trim($code))]);
    }
}