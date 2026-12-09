<?php

declare(strict_types=1);

namespace App\Module\ServiceOperationsFinancieres\Recettes\Tva;

use App\Module\ServiceOperationsFinancieres\Entite\Recette\TvaRapprochement;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

/**
 * @extends ServiceEntityRepository<TvaRapprochement>
 */
class TvaRapprochementRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, TvaRapprochement::class);
    }

    /**
     * @return list<TvaRapprochement>
     */
    public function listerParPeriode(int $periodeId): array
    {
        return $this->listerParPeriodePagine($periodeId, 100_000, 0, null);
    }

    /**
     * @return list<TvaRapprochement>
     */
    public function listerParPeriodePagine(
        int $periodeId,
        int $limit,
        int $offset = 0,
        ?bool $apparie = null,
    ): array {
        $qb = $this->createQueryBuilder('r')
            ->addSelect('d', 'o')
            ->innerJoin('r.dcMandat', 'd')
            ->leftJoin('r.igOperation', 'o')
            ->andWhere('r.periode = :pid')
            ->setParameter('pid', $periodeId)
            ->orderBy('d.datRegl', 'ASC')
            ->addOrderBy('d.nEmis', 'ASC')
            ->addOrderBy('r.id', 'ASC')
            ->setFirstResult(max(0, $offset))
            ->setMaxResults(max(1, $limit));

        $this->appliquerFiltreApparie($qb, $apparie);

        /** @var list<TvaRapprochement> $rows */
        $rows = $qb->getQuery()->getResult();

        return $rows;
    }

    public function compterParPeriode(int $periodeId, ?bool $apparie = null): int
    {
        $qb = $this->createQueryBuilder('r')
            ->select('COUNT(r.id)')
            ->andWhere('r.periode = :pid')
            ->setParameter('pid', $periodeId);

        $this->appliquerFiltreApparie($qb, $apparie);

        return (int) $qb->getQuery()->getSingleScalarResult();
    }

    /**
     * Totaux KPI globaux (indépendants de la page courante).
     *
     * @return array{
     *   nombre: int,
     *   nb_apparies: int,
     *   nb_non_apparies: int,
     *   total_dc: string,
     *   total_ig_apparie: string,
     *   total_petrole: string,
     *   par_statut: array<string, array{nombre: int, total_dc: string}>
     * }
     */
    public function agregatsParPeriode(int $periodeId): array
    {
        $conn = $this->getEntityManager()->getConnection();

        $row = $conn->fetchAssociative(
            <<<'SQL'
                SELECT
                  COUNT(r.id) AS nombre,
                  COUNT(r.ig_operation_id) AS nb_apparies,
                  COALESCE(SUM(d.montant), 0) AS total_dc,
                  COALESCE(SUM(CASE WHEN r.ig_operation_id IS NOT NULL THEN o.m_regl ELSE 0 END), 0) AS total_ig_apparie,
                  COALESCE(SUM(CASE WHEN r.petrole THEN d.montant ELSE 0 END), 0) AS total_petrole
                FROM sof_tva_rapprochement r
                INNER JOIN sof_dc_mandat d ON d.id = r.dc_mandat_id
                LEFT JOIN sof_ig_operation o ON o.id = r.ig_operation_id
                WHERE r.periode_id = :pid
            SQL,
            ['pid' => $periodeId],
        ) ?: [];

        $nombre = (int) ($row['nombre'] ?? 0);
        $nbApparies = (int) ($row['nb_apparies'] ?? 0);

        $parStatutRows = $conn->fetchAllAssociative(
            <<<'SQL'
                SELECT
                  r.statut,
                  COUNT(r.id) AS nombre,
                  COALESCE(SUM(d.montant), 0) AS total_dc
                FROM sof_tva_rapprochement r
                INNER JOIN sof_dc_mandat d ON d.id = r.dc_mandat_id
                WHERE r.periode_id = :pid
                GROUP BY r.statut
            SQL,
            ['pid' => $periodeId],
        );

        $parStatut = [
            'ARRIERE' => ['nombre' => 0, 'total_dc' => '0.00'],
            'COURANT' => ['nombre' => 0, 'total_dc' => '0.00'],
        ];
        foreach ($parStatutRows as $s) {
            $code = (string) ($s['statut'] ?? '');
            if (!isset($parStatut[$code])) {
                continue;
            }
            $parStatut[$code] = [
                'nombre' => (int) ($s['nombre'] ?? 0),
                'total_dc' => $this->decimal((string) ($s['total_dc'] ?? '0')),
            ];
        }

        return [
            'nombre' => $nombre,
            'nb_apparies' => $nbApparies,
            'nb_non_apparies' => max(0, $nombre - $nbApparies),
            'total_dc' => $this->decimal((string) ($row['total_dc'] ?? '0')),
            'total_ig_apparie' => $this->decimal((string) ($row['total_ig_apparie'] ?? '0')),
            'total_petrole' => $this->decimal((string) ($row['total_petrole'] ?? '0')),
            'par_statut' => $parStatut,
        ];
    }

    /**
     * Somme des opérations IG du lot non appariées au rapprochement de la période.
     */
    public function totalIgNonApparie(int $periodeId, int $lotIgId): string
    {
        $conn = $this->getEntityManager()->getConnection();
        $val = $conn->fetchOne(
            <<<'SQL'
                SELECT COALESCE(SUM(o.m_regl), 0)
                FROM sof_ig_operation o
                WHERE o.lot_id = :lot
                  AND o.id NOT IN (
                    SELECT r.ig_operation_id
                    FROM sof_tva_rapprochement r
                    WHERE r.periode_id = :pid
                      AND r.ig_operation_id IS NOT NULL
                  )
            SQL,
            ['lot' => $lotIgId, 'pid' => $periodeId],
        );

        return $this->decimal($val === false || $val === null ? '0' : (string) $val);
    }

    public function supprimerParPeriode(int $periodeId): void
    {
        $this->createQueryBuilder('r')
            ->delete()
            ->andWhere('r.periode = :pid')
            ->setParameter('pid', $periodeId)
            ->getQuery()
            ->execute();
    }

    /**
     * @param \Doctrine\ORM\QueryBuilder $qb
     */
    private function appliquerFiltreApparie($qb, ?bool $apparie): void
    {
        if ($apparie === true) {
            $qb->andWhere('r.igOperation IS NOT NULL');
        } elseif ($apparie === false) {
            $qb->andWhere('r.igOperation IS NULL');
        }
    }

    private function decimal(string $v): string
    {
        if (!is_numeric($v)) {
            return '0.00';
        }

        return number_format((float) $v, 2, '.', '');
    }
}
