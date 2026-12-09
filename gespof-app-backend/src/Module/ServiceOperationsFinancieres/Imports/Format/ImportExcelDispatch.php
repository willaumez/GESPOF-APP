<?php

declare(strict_types=1);

namespace App\Module\ServiceOperationsFinancieres\Imports\Format;

use App\Module\ServiceOperationsFinancieres\Enum\TypeDcMandat;
use App\Module\ServiceOperationsFinancieres\Imports\Service\DepotExcelTemporaireService;
use Symfony\Component\HttpFoundation\File\UploadedFile;

/**
 * Aiguille les dépôts Excel vers le stockage temporaire (hors sof_lot_import).
 */
class ImportExcelDispatch
{
    public function __construct(
        private readonly DepotExcelTemporaireService $depotExcelTemporaireService,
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

        return $this->depotExcelTemporaireService->deposer(
            $source,
            $fichier,
            $periodeId,
            $dateDebut,
            $dateFin,
        );
    }
}