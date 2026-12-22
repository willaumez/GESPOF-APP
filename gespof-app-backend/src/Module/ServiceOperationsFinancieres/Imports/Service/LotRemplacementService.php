<?php

declare(strict_types=1);

namespace App\Module\ServiceOperationsFinancieres\Imports\Service;

use App\Module\ServiceOperationsFinancieres\Entite\Import\LotImport;
use App\Module\ServiceOperationsFinancieres\Entite\Periode;
use App\Module\ServiceOperationsFinancieres\Enum\StatutLotImport;
use App\Module\ServiceOperationsFinancieres\Imports\Extraction\Support\ExtractionRegistry;
use App\Module\ServiceOperationsFinancieres\Imports\Extraction\Support\PorteeExtraction;
use App\Module\ServiceOperationsFinancieres\Imports\Repository\LotImportRepository;
use App\Shared\Exception\DonneesInvalidesException;
use Doctrine\ORM\EntityManagerInterface;

/**
 * Snapshot unique : à chaque sync/import, les extractions précédentes de la
 * même portée sont **supprimées** (CASCADE sur les lignes brutes) — plus d'historique REMPLACE.
 * Refuse de remplacer un snapshot plein par une extraction / un import vide.
 */
class LotRemplacementService
{
    public const MESSAGE_LOT_VIDE = 'Extraction vide : les données précédentes sont conservées.';

    public function __construct(
        private readonly LotImportRepository $lotImportRepository,
        private readonly ExtractionRegistry $registry,
        private readonly EntityManagerInterface $em,
    ) {
    }

    /**
     * Supprime les snapshots actifs de la même source, selon la portée du preset.
     *
     * @param int         $nbLignesAcceptees Nombre de lignes du nouveau snapshot (0 = vide)
     * @param bool        $forcerLotVide    Contournement CHEF_SOF (motif obligatoire)
     * @param string|null $motifForce       Motif du contournement
     * @param array<string, string> $parametres seuls les snapshots avec ces paramètres sont remplacés (ex. sens)
     */
    public function remplacerPrecedents(
        Periode $periode,
        string $sourceLot,
        int $nbLignesAcceptees = 0,
        bool $forcerLotVide = false,
        ?string $motifForce = null,
        array $parametres = [],
    ): void {
        self::assertRemplacementAutorise($nbLignesAcceptees, $forcerLotVide, $motifForce);

        $portee = $this->porteePourSource($sourceLot);

        if ($portee === PorteeExtraction::CUMUL || $portee === PorteeExtraction::UNE_FOIS) {
            $this->supprimerDansExercice($periode, $sourceLot, $parametres);
        } else {
            $this->supprimerDansPeriode($periode, $sourceLot, $parametres);
        }
    }

    /**
     * Garde-fou central : un lot vide ne remplace jamais un précédent sans force explicite.
     */
    public static function assertRemplacementAutorise(
        int $nbLignesAcceptees,
        bool $forcerLotVide = false,
        ?string $motifForce = null,
    ): void {
        if ($nbLignesAcceptees > 0) {
            return;
        }

        if ($forcerLotVide) {
            if ($motifForce === null || trim($motifForce) === '') {
                throw new DonneesInvalidesException(
                    'Motif obligatoire pour forcer un lot vide (forcer_lot_vide).',
                );
            }

            return;
        }

        throw new DonneesInvalidesException(self::MESSAGE_LOT_VIDE);
    }

    /**
     * Lot ACTIF le plus récent de l'exercice dont la période ≤ la période choisie.
     *
     * @param list<string> $sources
     */
    public function trouverLotCumulExercice(Periode $periode, array $sources): ?LotImport
    {
        $annee = $periode->getExercice()->getAnnee();
        $moisMax = $periode->getMois();

        /** @var list<LotImport> $lots */
        $lots = $this->lotImportRepository->createQueryBuilder('l')
            ->innerJoin('l.periode', 'p')
            ->innerJoin('p.exercice', 'e')
            ->andWhere('e.annee = :annee')
            ->andWhere('p.mois <= :mois')
            ->andWhere('l.statut = :actif')
            ->setParameter('annee', $annee)
            ->setParameter('mois', $moisMax)
            ->setParameter('actif', StatutLotImport::ACTIF)
            ->orderBy('p.mois', 'DESC')
            ->addOrderBy('l.importeLe', 'DESC')
            ->addOrderBy('l.id', 'DESC')
            ->getQuery()
            ->getResult();

        foreach ($lots as $lot) {
            $src = (string) ($lot->getParametres()['source'] ?? '');
            if (in_array($src, $sources, true)) {
                return $lot;
            }
        }

        return null;
    }

    private function porteePourSource(string $sourceLot): PorteeExtraction
    {
        foreach ($this->registry->toutes() as $def) {
            $src = $def->sourceLot ?? $def->code;
            if ($src === $sourceLot) {
                return $def->portee();
            }
        }

        // Par défaut : même période uniquement (comportement historique).
        return PorteeExtraction::MOIS;
    }

    /**
     * @param array<string, string> $parametres
     */
    private static function concerne(LotImport $lot, string $sourceLot, array $parametres): bool
    {
        $p = $lot->getParametres();

        return (string) ($p['source'] ?? '') === $sourceLot && array_intersect_key($p, $parametres) == $parametres;
    }

    /**
     * @param array<string, string> $parametres
     */
    private function supprimerDansPeriode(Periode $periode, string $sourceLot, array $parametres): void
    {
        $pid = $periode->getId();
        if ($pid === null) {
            return;
        }
        foreach ($this->lotImportRepository->lister($pid, StatutLotImport::ACTIF) as $lot) {
            if (self::concerne($lot, $sourceLot, $parametres)) {
                $this->em->remove($lot);
            }
        }
        // Anciens REMPLACE résiduels : purge définitive.
        foreach ($this->lotImportRepository->lister($pid, StatutLotImport::REMPLACE) as $lot) {
            if (self::concerne($lot, $sourceLot, $parametres)) {
                $this->em->remove($lot);
            }
        }
        $this->em->flush();
    }

    /**
     * @param array<string, string> $parametres
     */
    private function supprimerDansExercice(Periode $periode, string $sourceLot, array $parametres): void
    {
        $annee = $periode->getExercice()->getAnnee();

        /** @var list<LotImport> $lots */
        $lots = $this->lotImportRepository->createQueryBuilder('l')
            ->innerJoin('l.periode', 'p')
            ->innerJoin('p.exercice', 'e')
            ->andWhere('e.annee = :annee')
            ->andWhere('l.statut IN (:statuts)')
            ->setParameter('annee', $annee)
            ->setParameter('statuts', [StatutLotImport::ACTIF, StatutLotImport::REMPLACE])
            ->getQuery()
            ->getResult();

        foreach ($lots as $lot) {
            if (self::concerne($lot, $sourceLot, $parametres)) {
                $this->em->remove($lot);
            }
        }
        $this->em->flush();
    }
}
