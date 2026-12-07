<?php

declare(strict_types=1);

namespace App\Module\ServiceOperationsFinancieres\Imports\Extraction\Service;

use App\Module\ServiceOperationsFinancieres\Commun\Support\PlageDates;
use App\Module\ServiceOperationsFinancieres\Imports\Extraction\Support\ExtractionDefinition;
use App\Module\ServiceOperationsFinancieres\Imports\Extraction\Support\ExtractionRegistry;
use App\Shared\Exception\DonneesInvalidesException;

/**
 * Statuts d’extraction — mode Oracle live (plus de lots pour l’affichage).
 */
final class ExtractionAssurerService
{
    public function __construct(
        private readonly ExtractionRegistry $registry,
    ) {
    }

    /**
     * @param list<string> $presets
     *
     * @return array{presets: list<array<string, mixed>>, plage: array<string, mixed>}
     */
    public function assurer(PlageDates $plage, array $presets, bool $forcer = false): array
    {
        unset($forcer);

        return $this->consulter($plage, $presets);
    }

    /**
     * @param list<string> $presets
     *
     * @return array{presets: list<array<string, mixed>>, plage: array<string, mixed>}
     */
    public function consulter(PlageDates $plage, array $presets): array
    {
        if ($presets === []) {
            throw new DonneesInvalidesException('Au moins un preset est requis.');
        }

        $out = [];
        foreach ($presets as $codeBrut) {
            $code = (string) $codeBrut;
            $def = $this->registry->trouver($code);
            if (!$def instanceof ExtractionDefinition) {
                $out[] = $this->statutErreur($code, null, 'Preset inconnu.', $plage);
                continue;
            }

            $eff = $plage->effective($def->periode);
            $debut = $eff['debut'];
            $fin = $eff['fin'];
            $oracle = $def->oracleDisponible();

            $out[] = [
                'preset' => $def->code,
                'libelle' => $def->libelle,
                'statut' => $oracle ? 'frais' : 'fichier',
                'mode' => $oracle ? 'enregistre' : 'apercu',
                'plage_effective' => [
                    'debut' => $debut->format('Y-m-d'),
                    'fin' => $fin->format('Y-m-d'),
                    'ignore_debut_topbar' => $eff['ignore_debut_topbar'],
                ],
                'snapshot_id' => null,
                'lot_id' => null,
                'extrait_le' => $oracle ? (new \DateTimeImmutable())->format('c') : null,
                'nb_lignes' => null,
                'montant_total' => null,
                'fichier_nom' => null,
                'lancement_id' => null,
                'message' => $oracle
                    ? 'Lecture Oracle directe (sans lot).'
                    : 'Source fichier — dépôt Excel hors lots.',
            ];
        }

        return [
            'presets' => $out,
            'plage' => [
                'debut' => $plage->debutIso(),
                'fin' => $plage->finIso(),
                'periode_id' => $plage->periode?->getId(),
            ],
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function statutErreur(
        string $code,
        ?ExtractionDefinition $def,
        string $message,
        PlageDates $plage,
    ): array {
        return [
            'preset' => $code,
            'libelle' => $def?->libelle ?? $code,
            'statut' => 'erreur',
            'mode' => 'apercu',
            'plage_effective' => [
                'debut' => $plage->debut->format('Y-m-d'),
                'fin' => $plage->fin->format('Y-m-d'),
                'ignore_debut_topbar' => false,
            ],
            'snapshot_id' => null,
            'lot_id' => null,
            'extrait_le' => null,
            'nb_lignes' => null,
            'montant_total' => null,
            'fichier_nom' => null,
            'lancement_id' => null,
            'message' => $message,
        ];
    }
}
