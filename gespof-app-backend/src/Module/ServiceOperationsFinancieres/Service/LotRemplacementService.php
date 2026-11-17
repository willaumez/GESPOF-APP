<?php

declare(strict_types=1);

namespace App\Module\ServiceOperationsFinancieres\Service;

use App\Module\ServiceOperationsFinancieres\Entite\Import\LotImport;
use App\Module\ServiceOperationsFinancieres\Entite\Periode;
use App\Module\ServiceOperationsFinancieres\Enum\StatutLotImport;
use App\Module\ServiceOperationsFinancieres\Extraction\ExtractionRegistry;
use App\Module\ServiceOperationsFinancieres\Extraction\PorteeExtraction;
use App\Module\ServiceOperationsFinancieres\Repository\LotImportRepository;
use Doctrine\ORM\EntityManagerInterface;

/**
 * E-03 : remplacement des lots actifs selon la portée (Mois / Cumul / Une fois).
 */
class LotRemplacementService
{
    public function __construct(
        private readonly LotImportRepository $lotImportRepository,
        private readonly ExtractionRegistry $registry,
        private readonly EntityManagerInterface $em,
    ) {
    }

    /**
     * Marque REMPLACE les lots actifs de la même source, selon la portée du preset.
     */
    public function remplacerPrecedents(Periode $periode, string $sourceLot): void
    {
        $portee = $this->porteePourSource($sourceLot);

        if ($portee === PorteeExtraction::CUMUL || $portee === PorteeExtraction::UNE_FOIS) {
            $this->remplacerDansExercice($periode, $sourceLot);
        } else {
            $this->remplacerDansPeriode($periode, $sourceLot);
        }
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

    private function remplacerDansPeriode(Periode $periode, string $sourceLot): void
    {
        $pid = $periode->getId();
        if ($pid === null) {
            return;
        }
        foreach ($this->lotImportRepository->lister($pid, StatutLotImport::ACTIF) as $lot) {
            if ((string) ($lot->getParametres()['source'] ?? '') === $sourceLot) {
                $lot->setStatut(StatutLotImport::REMPLACE);
            }
        }
        $this->em->flush();
    }

    private function remplacerDansExercice(Periode $periode, string $sourceLot): void
    {
        $annee = $periode->getExercice()->getAnnee();

        /** @var list<LotImport> $lots */
        $lots = $this->lotImportRepository->createQueryBuilder('l')
            ->innerJoin('l.periode', 'p')
            ->innerJoin('p.exercice', 'e')
            ->andWhere('e.annee = :annee')
            ->andWhere('l.statut = :actif')
            ->setParameter('annee', $annee)
            ->setParameter('actif', StatutLotImport::ACTIF)
            ->getQuery()
            ->getResult();

        foreach ($lots as $lot) {
            if ((string) ($lot->getParametres()['source'] ?? '') === $sourceLot) {
                $lot->setStatut(StatutLotImport::REMPLACE);
            }
        }
        $this->em->flush();
    }
}
