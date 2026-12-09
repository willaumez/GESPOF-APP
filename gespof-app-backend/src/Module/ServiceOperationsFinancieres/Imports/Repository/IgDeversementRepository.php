<?php

declare(strict_types=1);

namespace App\Module\ServiceOperationsFinancieres\Imports\Repository;

use App\Module\ServiceOperationsFinancieres\Entite\Import\IgDeversement;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

/**
 * @extends ServiceEntityRepository<IgDeversement>
 */
class IgDeversementRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, IgDeversement::class);
    }
}