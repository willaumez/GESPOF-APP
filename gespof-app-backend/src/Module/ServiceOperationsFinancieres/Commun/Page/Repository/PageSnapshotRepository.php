<?php

declare(strict_types=1);

namespace App\Module\ServiceOperationsFinancieres\Commun\Page\Repository;

use App\Module\ServiceOperationsFinancieres\Entite\Page\PageSnapshot;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

/**
 * @extends ServiceEntityRepository<PageSnapshot>
 */
class PageSnapshotRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, PageSnapshot::class);
    }

    public function trouver(string $pageCode, \DateTimeImmutable $debut, \DateTimeImmutable $fin): ?PageSnapshot
    {
        /** @var PageSnapshot|null $s */
        $s = $this->findOneBy([
            'pageCode' => $pageCode,
            'dateDebut' => $debut,
            'dateFin' => $fin,
        ]);

        return $s;
    }
}
