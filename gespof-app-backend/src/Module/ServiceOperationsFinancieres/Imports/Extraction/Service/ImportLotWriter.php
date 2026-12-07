<?php

declare(strict_types=1);

namespace App\Module\ServiceOperationsFinancieres\Imports\Extraction\Service;

use App\Module\ServiceOperationsFinancieres\Entite\Import\LotImport;
use App\Module\ServiceOperationsFinancieres\Entite\Periode;
use App\Module\ServiceOperationsFinancieres\Enum\FormatImport;
use App\Shared\Exception\DonneesInvalidesException;

/**
 * Ancien writer sof_lot_import — désactivé (Oracle live + dépôt Excel temporaire).
 */
final class ImportLotWriter
{
    /**
     * @param array<string, mixed>     $parametres
     * @param callable(LotImport): int $insererLignes
     *
     * @return array{lot_id: int, nb_lignes: int, montant_total: string, lot: LotImport}
     */
    public function persister(
        Periode $periode,
        string $sourceLot,
        FormatImport $format,
        array $parametres,
        int $nbLignesAcceptees,
        string $montantTotal,
        string $fichierNom,
        ?string $fichierSha,
        callable $insererLignes,
    ): array {
        unset(
            $periode,
            $sourceLot,
            $format,
            $parametres,
            $nbLignesAcceptees,
            $montantTotal,
            $fichierNom,
            $fichierSha,
            $insererLignes,
        );
        throw new DonneesInvalidesException(
            'sof_lot_import désactivé — Oracle : GET /api/v1/sof/oracle-live/{preset} ; Excel : POST /api/v1/sof/depot-excel/{preset}.',
        );
    }

    public static function preparerVolumineux(): void
    {
        if (\function_exists('ini_set')) {
            @ini_set('memory_limit', '2048M');
        }
        if (\PHP_SAPI === 'cli') {
            @set_time_limit(0);
            if (\function_exists('ini_set')) {
                @ini_set('max_execution_time', '0');
            }

            return;
        }
        @set_time_limit(300);
    }
}
