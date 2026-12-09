<?php

declare(strict_types=1);

namespace App\Module\ServiceOperationsFinancieres\Imports\Repository;

use App\Module\ServiceOperationsFinancieres\Entite\Import\DcCdel;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

/**
 * @extends ServiceEntityRepository<DcCdel>
 */
class DcCdelRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, DcCdel::class);
    }

    /**
     * @param list<int> $lotIds
     *
     * @return list<DcCdel>
     */
    public function listerParLots(array $lotIds): array
    {
        if ($lotIds === []) {
            return [];
        }

        /** @var list<DcCdel> */
        return $this->createQueryBuilder('c')
            ->andWhere('c.lot IN (:lots)')
            ->setParameter('lots', $lotIds)
            ->getQuery()
            ->getResult();
    }

    public function compterParLot(int $lotId): int
    {
        return (int) $this->createQueryBuilder('c')
            ->select('COUNT(c.id)')
            ->andWhere('c.lot = :lot')
            ->setParameter('lot', $lotId)
            ->getQuery()
            ->getSingleScalarResult();
    }

    /**
     * @return array{rap: string, m_del: string}
     */
    public function sommesParLot(int $lotId): array
    {
        /** @var array{rap: mixed, m_del: mixed}|null $row */
        $row = $this->createQueryBuilder('c')
            ->select('COALESCE(SUM(c.rap), 0) AS rap, COALESCE(SUM(c.mDel), 0) AS m_del')
            ->andWhere('c.lot = :lot')
            ->setParameter('lot', $lotId)
            ->getQuery()
            ->getOneOrNullResult();

        return [
            'rap' => number_format((float) ($row['rap'] ?? 0), 2, '.', ''),
            'm_del' => number_format((float) ($row['m_del'] ?? 0), 2, '.', ''),
        ];
    }

    /**
     * @return list<DcCdel>
     */
    public function listerParLotPagine(int $lotId, int $limit, int $offset): array
    {
        /** @var list<DcCdel> */
        return $this->createQueryBuilder('c')
            ->andWhere('c.lot = :lot')
            ->setParameter('lot', $lotId)
            ->orderBy('c.aagest', 'ASC')
            ->addOrderBy('c.nAd', 'ASC')
            ->addOrderBy('c.id', 'ASC')
            ->setFirstResult(max(0, $offset))
            ->setMaxResults(max(1, $limit))
            ->getQuery()
            ->getResult();
    }
}