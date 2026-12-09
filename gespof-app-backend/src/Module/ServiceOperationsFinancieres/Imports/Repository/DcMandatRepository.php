<?php

declare(strict_types=1);

namespace App\Module\ServiceOperationsFinancieres\Imports\Repository;

use App\Module\ServiceOperationsFinancieres\Entite\Import\DcMandat;
use App\Module\ServiceOperationsFinancieres\Enum\TypeDcMandat;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

/**
 * @extends ServiceEntityRepository<DcMandat>
 */
class DcMandatRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, DcMandat::class);
    }

    /**
     * @return list<DcMandat>
     */
    public function listerParLot(int $lotId, ?int $limite = null, int $offset = 0): array
    {
        $qb = $this->createQueryBuilder('d')
            ->andWhere('d.lot = :lot')
            ->setParameter('lot', $lotId)
            ->orderBy('d.datRegl', 'ASC')
            ->addOrderBy('d.nEmis', 'ASC')
            ->addOrderBy('d.id', 'ASC');

        if ($offset > 0) {
            $qb->setFirstResult($offset);
        }
        if ($limite !== null && $limite > 0) {
            $qb->setMaxResults($limite);
        }

        /** @var list<DcMandat> $rows */
        $rows = $qb->getQuery()->getResult();

        return $rows;
    }

    public function compterParLot(int $lotId, ?string $recherche = null): int
    {
        $qb = $this->createQueryBuilder('d')
            ->select('COUNT(d.id)')
            ->andWhere('d.lot = :lot')
            ->setParameter('lot', $lotId);
        $this->appliquerRecherche($qb, $recherche);

        return (int) $qb->getQuery()->getSingleScalarResult();
    }

    /**
     * @return list<DcMandat>
     */
    public function listerParLotPagine(
        int $lotId,
        int $limit,
        int $offset = 0,
        ?string $recherche = null,
    ): array {
        $qb = $this->createQueryBuilder('d')
            ->andWhere('d.lot = :lot')
            ->setParameter('lot', $lotId)
            ->orderBy('d.datRegl', 'ASC')
            ->addOrderBy('d.nEmis', 'ASC')
            ->addOrderBy('d.id', 'ASC')
            ->setFirstResult(max(0, $offset))
            ->setMaxResults(max(1, $limit));
        $this->appliquerRecherche($qb, $recherche);

        /** @var list<DcMandat> $rows */
        $rows = $qb->getQuery()->getResult();

        return $rows;
    }

    /**
     * @param list<string> $matriculesPetrole
     */
    public function sommePetroleParLot(int $lotId, array $matriculesPetrole, ?string $recherche = null): string
    {
        if ($matriculesPetrole === []) {
            return '0.00';
        }
        $qb = $this->createQueryBuilder('d')
            ->select('COALESCE(SUM(d.montant), 0)')
            ->andWhere('d.lot = :lot')
            ->andWhere('d.matric IN (:mats)')
            ->setParameter('lot', $lotId)
            ->setParameter('mats', $matriculesPetrole);
        $this->appliquerRecherche($qb, $recherche);

        return $this->decimal((string) $qb->getQuery()->getSingleScalarResult());
    }

    /**
     * @return array{nombre: int, total: string, total_bloque: string}
     */
    public function agregatsParLot(int $lotId, ?string $recherche = null): array
    {
        $qb = $this->createQueryBuilder('d')
            ->select(
                'COUNT(d.id) AS nombre',
                'COALESCE(SUM(d.montant), 0) AS total',
                "COALESCE(SUM(CASE WHEN d.cBlocag IS NOT NULL AND d.cBlocag <> '' THEN d.montant ELSE 0 END), 0) AS total_bloque",
            )
            ->andWhere('d.lot = :lot')
            ->setParameter('lot', $lotId);
        $this->appliquerRecherche($qb, $recherche);
        /** @var array{nombre: int|string, total: int|string, total_bloque: int|string}|null $row */
        $row = $qb->getQuery()->getOneOrNullResult();

        return [
            'nombre' => (int) ($row['nombre'] ?? 0),
            'total' => $this->decimal((string) ($row['total'] ?? '0')),
            'total_bloque' => $this->decimal((string) ($row['total_bloque'] ?? '0')),
        ];
    }

    /**
     * @param \Doctrine\ORM\QueryBuilder $qb
     */
    private function appliquerRecherche($qb, ?string $recherche): void
    {
        $q = $recherche !== null ? trim($recherche) : '';
        if ($q === '') {
            return;
        }
        $qb->andWhere(
            'LOWER(COALESCE(d.nEmis, \'\')) LIKE :q
             OR LOWER(COALESCE(d.nom, \'\')) LIKE :q
             OR LOWER(COALESCE(d.pc, \'\')) LIKE :q
             OR LOWER(COALESCE(d.matric, \'\')) LIKE :q',
        )->setParameter('q', '%' . mb_strtolower($q) . '%');
    }

    private function decimal(string $v): string
    {
        if (!is_numeric($v)) {
            return '0.00';
        }

        return number_format((float) $v, 2, '.', '');
    }

    public function supprimerParLot(int $lotId): void
    {
        $this->createQueryBuilder('d')
            ->delete()
            ->andWhere('d.lot = :lot')
            ->setParameter('lot', $lotId)
            ->getQuery()
            ->execute();
    }

    /**
     * @return list<DcMandat>
     */
    public function listerParLotEtType(int $lotId, TypeDcMandat $type): array
    {
        /** @var list<DcMandat> $rows */
        $rows = $this->createQueryBuilder('d')
            ->andWhere('d.lot = :lot')
            ->andWhere('d.type = :type')
            ->setParameter('lot', $lotId)
            ->setParameter('type', $type)
            ->orderBy('d.datRegl', 'ASC')
            ->addOrderBy('d.nEmis', 'ASC')
            ->getQuery()
            ->getResult();

        return $rows;
    }
}
