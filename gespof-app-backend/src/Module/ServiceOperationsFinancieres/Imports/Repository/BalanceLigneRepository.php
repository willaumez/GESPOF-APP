<?php

declare(strict_types=1);

namespace App\Module\ServiceOperationsFinancieres\Imports\Repository;

use App\Module\ServiceOperationsFinancieres\Entite\Import\BalanceLigne;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

/**
 * @extends ServiceEntityRepository<BalanceLigne>
 */
class BalanceLigneRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, BalanceLigne::class);
    }
}