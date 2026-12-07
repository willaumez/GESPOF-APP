<?php

declare(strict_types=1);

namespace App\Module\ServiceOperationsFinancieres\Referentiels\Parametrable\Repository;

use App\Module\ServiceOperationsFinancieres\Entite\Parametrable\ReferentielCasTest;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

/**
 * @extends ServiceEntityRepository<ReferentielCasTest>
 */
class ReferentielCasTestRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, ReferentielCasTest::class);
    }

    public function save(ReferentielCasTest $casTest, bool $flush = false): void
    {
        $this->getEntityManager()->persist($casTest);
        if ($flush) {
            $this->getEntityManager()->flush();
        }
    }

    public function remove(ReferentielCasTest $casTest, bool $flush = false): void
    {
        $this->getEntityManager()->remove($casTest);
        if ($flush) {
            $this->getEntityManager()->flush();
        }
    }
}