<?php

declare(strict_types=1);

namespace App\Module\ServiceOperationsFinancieres\Recettes\Fiscales\Repository;

use App\Module\ServiceOperationsFinancieres\Entite\Recette\RecetteFiscaleMode;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

/**
 * @extends ServiceEntityRepository<RecetteFiscaleMode>
 */
class RecetteFiscaleModeRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, RecetteFiscaleMode::class);
    }
}
