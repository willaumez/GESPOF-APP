<?php

declare(strict_types=1);

namespace App\Module\ServiceOperationsFinancieres\Import;

use App\Module\ServiceOperationsFinancieres\Enum\TypeDcMandat;
use App\Module\ServiceOperationsFinancieres\Service\BalanceImportService;
use App\Module\ServiceOperationsFinancieres\Service\CorrespondantsService;
use App\Module\ServiceOperationsFinancieres\Service\DcCdelService;
use App\Module\ServiceOperationsFinancieres\Service\DcOrdonnancesViseesService;
use App\Module\ServiceOperationsFinancieres\Service\DcRapService;
use App\Module\ServiceOperationsFinancieres\Service\DcReglementsOrdonnancesService;
use App\Module\ServiceOperationsFinancieres\Service\DcReglementsTvaService;
use App\Module\ServiceOperationsFinancieres\Service\DgiRapprochementService;
use App\Module\ServiceOperationsFinancieres\Service\IgAvancesBudgetService;
use App\Module\ServiceOperationsFinancieres\Service\IgCreditsDeleguesService;
use App\Module\ServiceOperationsFinancieres\Service\IgDeversementsService;
use App\Module\ServiceOperationsFinancieres\Service\IgMouvementsFondsService;
use App\Module\ServiceOperationsFinancieres\Service\IgRecettesFiscalesService;
use App\Module\ServiceOperationsFinancieres\Service\IgReglementsTvaService;
use Symfony\Component\HttpFoundation\File\UploadedFile;

/**
 * Aiguille la validation vers les services d'import métier existants.
 */
class ImportExcelDispatch
{
    public function __construct(
        private readonly DcReglementsOrdonnancesService $dcReglementsOrdonnancesService,
        private readonly DcReglementsTvaService $dcReglementsTvaService,
        private readonly IgReglementsTvaService $igReglementsTvaService,
        private readonly IgCreditsDeleguesService $igCreditsDeleguesService,
        private readonly IgAvancesBudgetService $igAvancesBudgetService,
        private readonly CorrespondantsService $correspondantsService,
        private readonly DcOrdonnancesViseesService $dcOrdonnancesViseesService,
        private readonly DcRapService $dcRapService,
        private readonly DcCdelService $dcCdelService,
        private readonly IgDeversementsService $igDeversementsService,
        private readonly IgRecettesFiscalesService $igRecettesFiscalesService,
        private readonly IgMouvementsFondsService $igMouvementsFondsService,
        private readonly DgiRapprochementService $dgiRapprochementService,
        private readonly BalanceImportService $balanceImportService,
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
        return match ($source) {
            'dc-xrgv' => $this->dcReglementsOrdonnancesService->importerExcel($fichier, $periodeId, $dateDebut, $dateFin),
            'dc-xrgm-tva' => $this->dcReglementsTvaService->importerExcel(
                $fichier, $periodeId, $dateDebut, $dateFin, TypeDcMandat::REGLE,
            ),
            'dc-xram-tva' => $this->dcReglementsTvaService->importerExcel(
                $fichier, $periodeId, $dateDebut, $dateFin, TypeDcMandat::RAP,
            ),
            'ig-tva' => $this->igReglementsTvaService->importerExcel($fichier, $periodeId, $dateDebut, $dateFin),
            'ig-cdel-4742' => $this->igCreditsDeleguesService->importerExcel($fichier, $periodeId, $dateDebut, $dateFin),
            'ig-avances-etat' => $this->igAvancesBudgetService->importerExcel(
                $fichier, '4701-5', $periodeId, $dateDebut, $dateFin,
            ),
            'ig-avances-postes' => $this->igAvancesBudgetService->importerExcel(
                $fichier, '4706-1', $periodeId, $dateDebut, $dateFin,
            ),
            'correspondants' => $this->correspondantsService->importerExcel($fichier, $periodeId, $sens),
            'dc-xlop' => $this->dcOrdonnancesViseesService->importerExcel($fichier, $periodeId, $dateDebut, $dateFin),
            'dc-xrav' => $this->dcRapService->importerExcel('dc-xrav', $fichier, $periodeId, $dateDebut, $dateFin),
            'dc-rap-avant-bop' => $this->dcRapService->importerExcel('dc-rap-avant-bop', $fichier, $periodeId, $dateDebut, $dateFin),
            'dc-cdel' => $this->dcCdelService->importerExcel($fichier, $periodeId, $dateDebut, $dateFin),
            'ig-rcdd' => $this->igDeversementsService->importerExcel($fichier, $periodeId, $dateDebut, $dateFin),
            'ig-recettes-fiscales' => $this->igRecettesFiscalesService->importerExcel($fichier, $periodeId, $dateDebut, $dateFin),
            'ig-mvm-fe' => $this->igMouvementsFondsService->importerExcel($fichier, $periodeId, $dateDebut, $dateFin),
            'dgi-rapprochement' => $this->dgiRapprochementService->importerExcel($fichier, $periodeId),
            'balance' => $this->balanceImportService->importerExcel($fichier, $periodeId),
            default => null,
        };
    }
}