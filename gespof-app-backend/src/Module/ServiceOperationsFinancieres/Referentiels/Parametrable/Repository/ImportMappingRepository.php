<?php

declare(strict_types=1);

namespace App\Module\ServiceOperationsFinancieres\Referentiels\Parametrable\Repository;

use App\Module\ServiceOperationsFinancieres\Entite\Parametrable\ImportMapping;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

/**
 * @extends ServiceEntityRepository<ImportMapping>
 */
class ImportMappingRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, ImportMapping::class);
    }

    public function save(ImportMapping $mapping, bool $flush = false): void
    {
        $this->getEntityManager()->persist($mapping);
        if ($flush) {
            $this->getEntityManager()->flush();
        }
    }

    public function remove(ImportMapping $mapping, bool $flush = false): void
    {
        $this->getEntityManager()->remove($mapping);
        if ($flush) {
            $this->getEntityManager()->flush();
        }
    }
}