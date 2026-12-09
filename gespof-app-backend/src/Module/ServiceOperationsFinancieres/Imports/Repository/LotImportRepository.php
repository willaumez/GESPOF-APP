<?php

declare(strict_types=1);

namespace App\Module\ServiceOperationsFinancieres\Imports\Repository;

use App\Module\ServiceOperationsFinancieres\Entite\Import\LotImport;
use App\Module\ServiceOperationsFinancieres\Enum\FormatImport;
use App\Module\ServiceOperationsFinancieres\Enum\StatutLotImport;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

/**
 * @extends ServiceEntityRepository<LotImport>
 */
class LotImportRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, LotImport::class);
    }

    /**
     * @return list<LotImport>
     */
    public function lister(?int $periodeId = null, ?StatutLotImport $statut = null): array
    {
        $qb = $this->createQueryBuilder('l')
            ->leftJoin('l.periode', 'p')->addSelect('p')
            ->leftJoin('l.importePar', 'u')->addSelect('u')
            ->orderBy('l.importeLe', 'DESC')
            ->addOrderBy('l.id', 'DESC');

        if ($periodeId !== null) {
            $qb->andWhere('p.id = :periodeId')->setParameter('periodeId', $periodeId);
        }
        if ($statut instanceof StatutLotImport) {
            $qb->andWhere('l.statut = :statut')->setParameter('statut', $statut);
        }

        /** @var list<LotImport> $lots */
        $lots = $qb->getQuery()->getResult();

        return $lots;
    }

    /**
     * Lots ACTIFS d'une période, du plus récent au plus ancien.
     *
     * @return list<LotImport>
     */
    public function listerActifsParPeriode(int $periodeId): array
    {
        return $this->lister($periodeId, StatutLotImport::ACTIF);
    }

    /**
     * Lots ACTIFS d'une source sur toutes les périodes d'un exercice.
     *
     * @return list<LotImport>
     */
    public function listerActifsParSourceExercice(int $exerciceAnnee, string $source): array
    {
        /** @var list<LotImport> $lots */
        $lots = $this->createQueryBuilder('l')
            ->leftJoin('l.periode', 'p')->addSelect('p')
            ->andWhere('IDENTITY(p.exercice) = :annee')
            ->andWhere('l.statut = :actif')
            ->setParameter('annee', $exerciceAnnee)
            ->setParameter('actif', StatutLotImport::ACTIF)
            ->orderBy('l.importeLe', 'DESC')
            ->addOrderBy('l.id', 'DESC')
            ->getQuery()
            ->getResult();

        $out = [];
        foreach ($lots as $lot) {
            $src = (string) ($lot->getParametres()['source'] ?? '');
            if ($src === $source || str_starts_with($src, $source)) {
                $out[] = $lot;
            }
        }

        return $out;
    }

    /**
     * Lots ACTIFS aperçu plus anciens que le seuil (purge lot 18).
     *
     * @return list<LotImport>
     */
    public function listerApercusExpires(\DateTimeImmutable $avant): array
    {
        /** @var list<LotImport> $candidats */
        $candidats = $this->createQueryBuilder('l')
            ->andWhere('l.statut = :actif')
            ->andWhere('l.importeLe < :avant')
            ->setParameter('actif', StatutLotImport::ACTIF)
            ->setParameter('avant', $avant)
            ->orderBy('l.importeLe', 'ASC')
            ->getQuery()
            ->getResult();

        $out = [];
        foreach ($candidats as $lot) {
            if (($lot->getParametres()['apercu'] ?? false) === true) {
                $out[] = $lot;
            }
        }

        return $out;
    }

    /**
     * Lot ACTIF concurrent (même période, format, paramètres).
     *
     * @param array<string, mixed> $parametres
     */
    public function trouverActif(
        int $periodeId,
        FormatImport $format,
        array $parametres,
    ): ?LotImport {
        /** @var list<LotImport> $candidats */
        $candidats = $this->createQueryBuilder('l')
            ->andWhere('l.periode = :periodeId')
            ->andWhere('l.format = :format')
            ->andWhere('l.statut = :actif')
            ->setParameter('periodeId', $periodeId)
            ->setParameter('format', $format)
            ->setParameter('actif', StatutLotImport::ACTIF)
            ->getQuery()
            ->getResult();

        foreach ($candidats as $lot) {
            if ($this->parametresEgaux($lot->getParametres(), $parametres)) {
                return $lot;
            }
        }

        return null;
    }

    /**
     * @param array<string, mixed> $a
     * @param array<string, mixed> $b
     */
    private function parametresEgaux(array $a, array $b): bool
    {
        return json_encode($this->trier($a), JSON_UNESCAPED_UNICODE)
            === json_encode($this->trier($b), JSON_UNESCAPED_UNICODE);
    }

    /**
     * @param array<string, mixed> $arr
     *
     * @return array<string, mixed>
     */
    private function trier(array $arr): array
    {
        ksort($arr);
        foreach ($arr as $k => $v) {
            if (is_array($v)) {
                /** @var array<string, mixed> $v */
                $arr[$k] = $this->trier($v);
            }
        }

        return $arr;
    }
}
