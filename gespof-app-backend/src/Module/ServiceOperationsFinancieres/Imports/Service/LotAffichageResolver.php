<?php

declare(strict_types=1);

namespace App\Module\ServiceOperationsFinancieres\Imports\Service;

use App\Module\ServiceOperationsFinancieres\Commun\Support\PlageDates;
use App\Module\ServiceOperationsFinancieres\Entite\Import\LotImport;
use App\Module\ServiceOperationsFinancieres\Entite\Periode;
use App\Module\ServiceOperationsFinancieres\Enum\StatutLotImport;
use App\Module\ServiceOperationsFinancieres\Imports\Repository\LotImportRepository;

/**
 * Lot 18 — lot à afficher pour une source et une plage (enregistré ou aperçu).
 */
final class LotAffichageResolver
{
    public function __construct(
        private readonly LotImportRepository $lotImportRepository,
    ) {
    }

    /**
     * @param bool $prefererApercu si vrai, cherche d'abord un lot aperçu de la plage exacte
     */
    public function resoudre(string $sourceLot, PlageDates $plage, bool $prefererApercu = false): ?LotImport
    {
        $periode = $plage->periode;
        if (!$periode instanceof Periode || $periode->getId() === null) {
            return null;
        }

        $debut = $plage->debutIso();
        $fin = $plage->finIso();
        $candidats = $this->lotImportRepository->listerActifsParPeriode((int) $periode->getId());

        if ($prefererApercu) {
            $apercu = $this->premierCorrespondant($candidats, $sourceLot, true, $debut, $fin);
            if ($apercu instanceof LotImport) {
                return $apercu;
            }
        }

        // Lot enregistré (hors aperçu) — éventuellement filtré sur la plage si renseignée.
        $enregistre = $this->premierCorrespondant($candidats, $sourceLot, false, null, null);
        if ($enregistre instanceof LotImport) {
            $p = $enregistre->getParametres();
            // Si le lot porte une plage et qu'on affiche une autre plage enregistrable,
            // on préfère un lot dont date_debut/date_fin collent.
            $exact = $this->premierCorrespondant($candidats, $sourceLot, false, $debut, $fin);
            if ($exact instanceof LotImport) {
                return $exact;
            }
            if (($p['date_debut'] ?? null) === $debut && ($p['date_fin'] ?? null) === $fin) {
                return $enregistre;
            }
            // Repli : dernier lot enregistré de la source (période figée / sans dates).
            return $enregistre;
        }

        // Dernier recours : aperçu de la plage.
        return $this->premierCorrespondant($candidats, $sourceLot, true, $debut, $fin);
    }

    /**
     * Lots actifs d'une source (tous comptes), filtrés aperçu / plage.
     *
     * @return list<LotImport>
     */
    public function listerPourSource(
        string $sourceLot,
        PlageDates $plage,
        bool $prefererApercu = false,
    ): array {
        $periode = $plage->periode;
        if (!$periode instanceof Periode || $periode->getId() === null) {
            return [];
        }
        $debut = $plage->debutIso();
        $fin = $plage->finIso();
        $out = [];
        foreach ($this->lotImportRepository->listerActifsParPeriode((int) $periode->getId()) as $lot) {
            $p = $lot->getParametres();
            if (($p['source'] ?? null) !== $sourceLot) {
                continue;
            }
            $estApercu = (bool) ($p['apercu'] ?? false);
            if ($prefererApercu) {
                if (!$estApercu) {
                    continue;
                }
                if (($p['date_debut'] ?? $p['plage_debut'] ?? null) !== $debut
                    || ($p['date_fin'] ?? $p['plage_fin'] ?? null) !== $fin
                ) {
                    continue;
                }
            } elseif ($estApercu) {
                continue;
            }
            $out[] = $lot;
        }

        if ($out === [] && $prefererApercu) {
            // Repli enregistré.
            return $this->listerPourSource($sourceLot, $plage, false);
        }

        return $out;
    }

    /**
     * @param list<LotImport> $candidats
     */
    private function premierCorrespondant(
        array $candidats,
        string $sourceLot,
        bool $apercu,
        ?string $debut,
        ?string $fin,
    ): ?LotImport {
        foreach ($candidats as $lot) {
            if ($lot->getStatut() !== StatutLotImport::ACTIF) {
                continue;
            }
            $p = $lot->getParametres();
            if (($p['source'] ?? null) !== $sourceLot) {
                continue;
            }
            if ((bool) ($p['apercu'] ?? false) !== $apercu) {
                continue;
            }
            if ($debut !== null || $fin !== null) {
                $d = (string) ($p['date_debut'] ?? $p['plage_debut'] ?? '');
                $f = (string) ($p['date_fin'] ?? $p['plage_fin'] ?? '');
                if ($debut !== null && $d !== $debut) {
                    continue;
                }
                if ($fin !== null && $f !== $fin) {
                    continue;
                }
            }

            return $lot;
        }

        return null;
    }
}
