<?php

declare(strict_types=1);

namespace App\Module\ServiceOperationsFinancieres\Commun\Page\Service;

use App\Module\ServiceOperationsFinancieres\Enum\DomaineRapprochement;
use App\Module\ServiceOperationsFinancieres\Recettes\Petrole\Service\ConsolidationPetroleService;
use App\Module\ServiceOperationsFinancieres\Depenses\Service\DepensesAutomatiseesService;
use App\Module\ServiceOperationsFinancieres\Recettes\Petrole\Service\DetailParSocieteService;
use App\Module\ServiceOperationsFinancieres\Execution\Service\ExecutionDepensesService;
use App\Module\ServiceOperationsFinancieres\Imports\Extraction\Service\IgMouvementsFondsService;
use App\Module\ServiceOperationsFinancieres\Commun\Oracle\OracleLectureDirecteService;
use App\Module\ServiceOperationsFinancieres\Recettes\Petrole\Service\QualificationTransfertService;
use App\Module\ServiceOperationsFinancieres\Recettes\RapprochementService;
use App\Module\ServiceOperationsFinancieres\Execution\Service\RapExtractionsApercuService;
use App\Module\ServiceOperationsFinancieres\Recettes\Beac\RecapBeacService;
use App\Module\ServiceOperationsFinancieres\Recettes\Fiscales\Service\RecettesFiscalesAppariementService;
use App\Module\ServiceOperationsFinancieres\Recettes\Tva\TvaRecettesService;
use App\Module\ServiceOperationsFinancieres\Recettes\Douanes\VueAnnuelleDouanesService;
use App\Module\ServiceOperationsFinancieres\Commun\Support\PlageDates;
use App\Module\ServiceOperationsFinancieres\Commun\Oracle\SofPageOracleCatalogue;
use App\Shared\Exception\DonneesInvalidesException;

/**
 * Calcule le payload métier d’une page (après préchauffage Oracle).
 */
final class PageMetierBridge
{
    public function __construct(
        private readonly ExecutionDepensesService $executionDepensesService,
        private readonly RapExtractionsApercuService $rapExtractionsApercuService,
        private readonly DepensesAutomatiseesService $depensesAutomatiseesService,
        private readonly RapprochementService $rapprochementService,
        private readonly VueAnnuelleDouanesService $vueAnnuelleDouanesService,
        private readonly ConsolidationPetroleService $consolidationPetroleService,
        private readonly DetailParSocieteService $detailParSocieteService,
        private readonly RecapBeacService $recapBeacService,
        private readonly QualificationTransfertService $qualificationTransfertService,
        private readonly RecettesFiscalesAppariementService $recettesFiscalesAppariementService,
        private readonly TvaRecettesService $tvaRecettesService,
        private readonly IgMouvementsFondsService $igMouvementsFondsService,
        private readonly OracleLectureDirecteService $oracleLecture,
    ) {
    }

    /** Vide les caches de lecture (ex. après remplacement sof_oracle_snapshot). */
    public function invaliderCachesLecture(): void
    {
        $this->rapExtractionsApercuService->reinitialiserCache();
        $this->executionDepensesService->reset();
    }

    /**
     * @return array<string, mixed>
     */
    public function calculer(
        string $pageCode,
        PlageDates $plage,
        ?int $periodeId,
        bool $apresOracle = false,
    ): array {
        if (!SofPageOracleCatalogue::connu($pageCode)) {
            throw new DonneesInvalidesException(sprintf('Page inconnue : %s', $pageCode));
        }

        // Après préchauffage Actualiser, force=false lit sof_oracle_snapshot (pas de 2e extract).
        return match ($pageCode) {
            // Après Oracle : recalcul depuis sof_oracle_snapshot, sans relire l'ancien instantané de page.
            SofPageOracleCatalogue::EXECUTION_DEPENSES => [
                'sources' => $this->executionDepensesService->sources($periodeId, $plage, false, $apresOracle),
                'titres' => $this->executionDepensesService->parTitres($periodeId, $plage, false, $apresOracle),
                'titres_natures' => $this->executionDepensesService->parTitresNatures($periodeId, $plage, false, $apresOracle),
                'missions' => $this->executionDepensesService->parMissions($periodeId, $plage, false, $apresOracle),
                'controles' => $this->executionDepensesService->controles($periodeId, $plage, false, $apresOracle),
            ],
            SofPageOracleCatalogue::EXECUTION_RAP => $this->calculerRap($plage),
            SofPageOracleCatalogue::DEPENSES_ORDONNANCES => $this->depensesAutomatiseesService->obtenir(
                'ordonnances', $periodeId, 'agregee', 'mois', [], false,
            ),
            SofPageOracleCatalogue::DEPENSES_AVANCES => $this->depensesAutomatiseesService->obtenir(
                'avances', $periodeId, 'agregee', 'mois', [], false,
            ),
            SofPageOracleCatalogue::DEPENSES_CDEL => $this->depensesAutomatiseesService->obtenir(
                'credits-delegues', $periodeId, 'agregee', 'mois', [], false,
            ),
            SofPageOracleCatalogue::DEPENSES_CORRESPONDANTS => $this->depensesAutomatiseesService->obtenir(
                'correspondants', $periodeId, 'agregee', 'mois', [], false,
            ),
            SofPageOracleCatalogue::DEPENSES_PERSONNEL_RCDD => $this->oracleLecture->lireToutes('ig-rcdd', $plage, false),
            SofPageOracleCatalogue::RECETTES_DOUANES_RAPPROCHEMENT => $apresOracle
                ? $this->rapprochementService->apercuDouaneDepuisSnapshot($periodeId, $plage)
                : $this->rapprochementService->listerDouane($periodeId, $plage, false),
            SofPageOracleCatalogue::RECETTES_DOUANES_ANNUELLE => $this->vueAnnuelleDouanesService->synthetiser($periodeId),
            // Lecture seule ici — la persistance passe par persisterApresActualiser (bouton Valider).
            SofPageOracleCatalogue::RECETTES_PETROLE_CONSOLIDATION => $this->consolidationPetroleService->synthetiser($periodeId),
            SofPageOracleCatalogue::RECETTES_PETROLE_DETAIL => $this->detailParSocieteService->synthetiser($periodeId, null),
            SofPageOracleCatalogue::RECETTES_PETROLE_DRPHP => $this->rapprochementService->listerPetrole($periodeId),
            SofPageOracleCatalogue::RECETTES_PETROLE_BEAC => $this->recapBeacService->obtenirActif($periodeId),
            SofPageOracleCatalogue::RECETTES_PETROLE_1812 => $this->qualificationTransfertService->lister($periodeId, false, 1, 500),
            SofPageOracleCatalogue::RECETTES_FISCALES => $this->recettesFiscalesAppariementService->obtenir($periodeId, 1, 200, null),
            SofPageOracleCatalogue::RECETTES_TVA_RAP => $this->tvaRecettesService->obtenirRap($periodeId, 1, 200, null, $plage, false),
            SofPageOracleCatalogue::RECETTES_TVA_RAPPROCHEMENT => $this->tvaRecettesService->obtenirRapprochement($periodeId, 1, 50, null),
            SofPageOracleCatalogue::RECETTES_TVA_REMBOURSEMENTS => $this->tvaRecettesService->obtenirRemboursements($periodeId),
            SofPageOracleCatalogue::CUT_MVM => $this->oracleLecture->lireToutes('ig-mvm-fe', $plage, false),
            default => throw new DonneesInvalidesException(sprintf('Métier non branché : %s', $pageCode)),
        };
    }

    /**
     * Persistance métier réelle après validation Actualiser (tables PG métier, pas seulement sof_page_snapshot).
     *
     * @return array<string, mixed>
     */
    public function persisterApresActualiser(
        string $pageCode,
        PlageDates $plage,
        ?int $periodeId,
    ): array {
        if (!SofPageOracleCatalogue::connu($pageCode)) {
            throw new DonneesInvalidesException(sprintf('Page inconnue : %s', $pageCode));
        }

        return match ($pageCode) {
            SofPageOracleCatalogue::RECETTES_DOUANES_RAPPROCHEMENT => $this->rapprochementService->listerDouane(
                $periodeId,
                $plage,
                true,
            ),
            SofPageOracleCatalogue::RECETTES_DOUANES_ANNUELLE => $this->vueAnnuelleDouanesService->recalculer($periodeId),
            SofPageOracleCatalogue::RECETTES_PETROLE_BEAC => $this->recapBeacService->enregistrerDepuisSnapshot(
                $plage,
                $periodeId,
            ),
            SofPageOracleCatalogue::RECETTES_PETROLE_DRPHP => $this->rapprochementService->lister(
                DomaineRapprochement::PETROLE,
                $periodeId,
                $plage,
                true,
            ),
            SofPageOracleCatalogue::RECETTES_PETROLE_CONSOLIDATION => $this->consolidationPetroleService->recalculer($periodeId),
            SofPageOracleCatalogue::RECETTES_PETROLE_DETAIL => $this->detailParSocieteService->synthetiser($periodeId, null),
            SofPageOracleCatalogue::RECETTES_PETROLE_1812 => $this->qualificationTransfertService->lister($periodeId, false, 1, 500),
            SofPageOracleCatalogue::RECETTES_FISCALES => $this->recettesFiscalesAppariementService->obtenir($periodeId, 1, 200, null),
            SofPageOracleCatalogue::RECETTES_TVA_RAP => $this->tvaRecettesService->obtenirRap($periodeId, 1, 200, null, $plage, false),
            SofPageOracleCatalogue::RECETTES_TVA_RAPPROCHEMENT => $this->tvaRecettesService->recalculerRapprochement($periodeId),
            SofPageOracleCatalogue::RECETTES_TVA_REMBOURSEMENTS => $this->tvaRecettesService->recalculerRemboursementsSrot($periodeId),
            SofPageOracleCatalogue::DEPENSES_PERSONNEL_RCDD => $this->oracleLecture->lireToutes('ig-rcdd', $plage, false),
            SofPageOracleCatalogue::CUT_MVM => $this->oracleLecture->lireToutes('ig-mvm-fe', $plage, false),
            SofPageOracleCatalogue::DEPENSES_ORDONNANCES => $this->depensesAutomatiseesService->recalculer(
                'ordonnances', $periodeId, 'agregee', 'mois', [],
            ),
            SofPageOracleCatalogue::DEPENSES_AVANCES => $this->depensesAutomatiseesService->recalculer(
                'avances', $periodeId, 'agregee', 'mois', [],
            ),
            SofPageOracleCatalogue::DEPENSES_CDEL => $this->depensesAutomatiseesService->recalculer(
                'credits-delegues', $periodeId, 'agregee', 'mois', [],
            ),
            SofPageOracleCatalogue::DEPENSES_CORRESPONDANTS => $this->depensesAutomatiseesService->recalculer(
                'correspondants', $periodeId, 'agregee', 'mois', [],
            ),
            SofPageOracleCatalogue::EXECUTION_DEPENSES => $this->calculer($pageCode, $plage, $periodeId, true),
            SofPageOracleCatalogue::EXECUTION_RAP => $this->calculer($pageCode, $plage, $periodeId, false),
            default => $this->calculer($pageCode, $plage, $periodeId, false),
        };
    }

    /**
     * @return array<string, mixed>
     */
    private function calculerRap(PlageDates $plage): array
    {
        $bop = $this->rapExtractionsApercuService->toutesLignesBop($plage->debut, $plage->fin, false);
        $cdel = $this->rapExtractionsApercuService->toutesLignesCdel(
            (int) $plage->fin->format('Y'),
            false,
            $plage,
        );

        return [
            'bop' => ['nombre' => \count($bop), 'lignes' => $bop],
            'cdel' => ['nombre' => \count($cdel), 'lignes' => $cdel],
        ];
    }
}
