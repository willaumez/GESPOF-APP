<?php

declare(strict_types=1);

namespace App\Module\ServiceOperationsFinancieres\Referentiels\Repository;

use App\Module\ServiceOperationsFinancieres\Entite\Referentiel\CodeBeac;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

/**
 * @extends ServiceEntityRepository<CodeBeac>
 */
class CodeBeacRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, CodeBeac::class);
    }

    /**
     * @return list<CodeBeac>
     */
    public function tous(): array
    {
        /** @var list<CodeBeac> $rows */
        $rows = $this->createQueryBuilder('c')
            ->orderBy('c.code', 'ASC')
            ->getQuery()
            ->getResult();

        return $rows;
    }
}
