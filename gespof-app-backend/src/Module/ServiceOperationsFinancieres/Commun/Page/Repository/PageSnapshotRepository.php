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

    /**
     * Retire les instantanés de ces pages dont la plage finit le $depuis ou après.
     *
     * @param list<string> $pageCodes
     */
    public function supprimerPagesDepuis(array $pageCodes, \DateTimeImmutable $depuis): int
    {
        if ($pageCodes === []) {
            return 0;
        }

        return (int) $this->createQueryBuilder('s')
            ->delete()
            ->where('s.pageCode IN (:pages)')
            ->andWhere('s.dateFin >= :depuis')
            ->setParameter('pages', $pageCodes)
            ->setParameter('depuis', $depuis->format('Y-m-d'))
            ->getQuery()
            ->execute();
    }
}
