<?php

declare(strict_types=1);

namespace App\Module\ServiceOperationsFinancieres\Execution\Service;

use OpenSpout\Common\Entity\Row;
use OpenSpout\Writer\XLSX\Writer;

/**
 * Classeur état brut (SPEC-RAP-production §4).
 * OpenSpout (streaming) pour éviter OOM / blocage PhpSpreadsheet sur ~10k lignes.
 */
final class RapClasseurBrutWriter
{
    private const MAX_ECARTEES_EXCEL = 5000;

    /** Colonnes des feuilles de vue (évite de dupliquer les 43 cols × 6). */
    private const COLONNES_VUE = [
        'ECHÉANCE', 'STATUT', 'EXERCICE', 'TYPE', 'EX', 'ORDONNANCE', 'N_LIG',
        'C_CATEG', 'NAT', 'NATURE', 'NOM', 'M_BRUT', 'RAP', 'Invest', 'Arriérés', 'Instances',
    ];

    /**
     * @param array<string, mixed> $resultat sortie de RapSituationService::calculer
     *
     * @return array{chemin: string, sha256: string}
     */
    public function ecrire(array $resultat, string $chemin): array
    {
        $this->preparerRuntime();

        $dir = dirname($chemin);
        if (!is_dir($dir) && !mkdir($dir, 0775, true) && !is_dir($dir)) {
            throw new \RuntimeException('Impossible de créer le dossier RAP production.');
        }

        $writer = new Writer();
        $writer->openToFile($chemin);

        try {
            $this->ecrireFeuille(
                $writer,
                'RAP',
                RapSituationService::COLONNES_RAP,
                $resultat['lignes_rap'] ?? [],
                premiere: true,
            );
            unset($resultat['lignes_rap']);

            $this->ecrireFeuille(
                $writer,
                'CDEL',
                RapExtractionsApercuService::COLONNES_CDEL,
                $resultat['lignes_cdel'] ?? [],
            );
            unset($resultat['lignes_cdel']);

            foreach (($resultat['vues'] ?? []) as $nom => $lignes) {
                $titre = mb_substr((string) $nom, 0, 31);
                $this->ecrireFeuille($writer, $titre, self::COLONNES_VUE, $lignes);
                unset($resultat['vues'][$nom]);
            }
            unset($resultat['vues']);

            $controles = $resultat['controles'] ?? [];
            $lignesCtrl = [
                ['indicateur' => 'RAP négatifs', 'nb' => $controles['nb_rap_negatifs'] ?? 0, 'montant' => ''],
                ['indicateur' => 'Échéances vides', 'nb' => $controles['nb_echeances_vides'] ?? 0, 'montant' => ''],
                ['indicateur' => 'CDEL M_DEL ≠ M_REGL+RAP', 'nb' => $controles['nb_cdel_inegalite'] ?? 0, 'montant' => ''],
            ];
            foreach (($controles['ecartes_par_etape'] ?? []) as $etape => $info) {
                $lignesCtrl[] = [
                    'indicateur' => 'Écartés étape '.$etape,
                    'nb' => $info['nb'] ?? 0,
                    'montant' => $info['montant'] ?? '0',
                ];
            }
            $this->ecrireFeuille($writer, 'Contrôles', ['indicateur', 'nb', 'montant'], $lignesCtrl);

            $toutesEcartees = $resultat['ecartees'] ?? [];
            unset($resultat['ecartees']);
            $nbEcartees = \count($toutesEcartees);
            $ecartees = [];
            $i = 0;
            foreach ($toutesEcartees as $e) {
                if ($i >= self::MAX_ECARTEES_EXCEL) {
                    break;
                }
                $ecartees[] = [
                    'etape' => $e['etape'] ?? null,
                    'motif' => $e['motif'] ?? null,
                    'source' => $e['source'] ?? null,
                    'ordonnance' => $e['ordonnance'] ?? null,
                    'montant' => $e['montant'] ?? null,
                ];
                ++$i;
            }
            unset($toutesEcartees);
            if ($nbEcartees > self::MAX_ECARTEES_EXCEL) {
                $ecartees[] = [
                    'etape' => '…',
                    'motif' => sprintf('Tronqué : %d / %d lignes', self::MAX_ECARTEES_EXCEL, $nbEcartees),
                    'source' => null,
                    'ordonnance' => null,
                    'montant' => null,
                ];
            }
            $this->ecrireFeuille(
                $writer,
                'Lignes écartées',
                ['etape', 'motif', 'source', 'ordonnance', 'montant'],
                $ecartees,
            );
            unset($ecartees);
        } finally {
            $writer->close();
        }

        return ['chemin' => $chemin, 'sha256' => hash_file('sha256', $chemin) ?: ''];
    }

    /**
     * @param list<string>               $colonnes
     * @param list<array<string, mixed>> $lignes
     */
    private function ecrireFeuille(
        Writer $writer,
        string $titre,
        array $colonnes,
        array $lignes,
        bool $premiere = false,
    ): void {
        $sheet = $premiere
            ? $writer->getCurrentSheet()
            : $writer->addNewSheetAndMakeItCurrent();
        $sheet->setName($this->nomFeuilleValide($titre));

        $writer->addRow(Row::fromValues($colonnes));

        foreach ($lignes as $ligne) {
            $row = [];
            foreach ($colonnes as $col) {
                $row[] = $this->cellule($ligne[$col] ?? null);
            }
            $writer->addRow(Row::fromValues($row));
        }
    }

    private function cellule(mixed $v): bool|float|int|string|null
    {
        if ($v instanceof \DateTimeInterface) {
            return $v->format('Y-m-d');
        }
        if (is_bool($v) || is_int($v) || is_float($v) || $v === null || is_string($v)) {
            return $v;
        }
        if (is_array($v)) {
            return json_encode($v, \JSON_UNESCAPED_UNICODE) ?: '';
        }

        return (string) $v;
    }

    private function nomFeuilleValide(string $titre): string
    {
        $nom = preg_replace('/[\\\\\/\*\?\:\[\]]+/', ' ', $titre) ?? $titre;
        $nom = trim($nom);
        if ($nom === '') {
            $nom = 'Feuille';
        }

        return mb_substr($nom, 0, 31);
    }

    private function preparerRuntime(): void
    {
        if (\function_exists('ini_set')) {
            @ini_set('memory_limit', '2048M');
            @ini_set('max_execution_time', '600');
        }
    }
}
