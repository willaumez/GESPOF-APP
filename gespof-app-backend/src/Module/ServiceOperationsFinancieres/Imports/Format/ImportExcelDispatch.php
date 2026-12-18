<?php

declare(strict_types=1);

namespace App\Module\ServiceOperationsFinancieres\Imports\Format;

use App\Module\ServiceOperationsFinancieres\Imports\Service\DepotExcelTemporaireService;
use App\Module\ServiceOperationsFinancieres\Recettes\Fiscales\Service\DgiRapprochementService;
use Symfony\Component\HttpFoundation\File\UploadedFile;

/**
 * Aiguille les dépôts Excel vers le stockage temporaire (hors sof_lot_import). Le fichier DGI est
 * aussi écrit en base, pour le rapprochement des recettes fiscales.
 */
class ImportExcelDispatch
{
    public function __construct(
        private readonly DepotExcelTemporaireService $depotExcelTemporaireService,
        private readonly DgiRapprochementService $dgiRapprochementService,
    ) {
    }

    /**
     * @return array<string, mixed>|null null si aucun service dédié (stub attendu)
     */
    public function valider(
        string $source,
        UploadedFile $fichier,
        ?int $periodeId,
        ?string $dateDebut,
        ?string $dateFin,
        ?string $sens,
    ): ?array {
        unset($sens);

        // Avant le dépôt, qui déplace le fichier ; un fichier refusé n'est pas déposé.
        $import = $source === DgiRapprochementService::SOURCE
            ? $this->dgiRapprochementService->importerExcel($fichier, $periodeId)
            : [];

        return $this->depotExcelTemporaireService->deposer(
            $source,
            $fichier,
            $periodeId,
            $dateDebut,
            $dateFin,
        ) + $import;
    }
}