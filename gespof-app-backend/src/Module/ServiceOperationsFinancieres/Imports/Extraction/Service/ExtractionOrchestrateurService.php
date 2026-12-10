<?php

declare(strict_types=1);

namespace App\Module\ServiceOperationsFinancieres\Imports\Extraction\Service;

use App\Module\ServiceOperationsFinancieres\Commun\Periode\Repository\PeriodeRepository;
use App\Module\ServiceOperationsFinancieres\Entite\Extraction\ExtractionElement;
use App\Module\ServiceOperationsFinancieres\Entite\Extraction\ExtractionLancement;
use App\Module\ServiceOperationsFinancieres\Entite\Import\LotImport;
use App\Module\ServiceOperationsFinancieres\Entite\Periode;
use App\Module\ServiceOperationsFinancieres\Enum\StatutLotImport;
use App\Module\ServiceOperationsFinancieres\Imports\Extraction\Repository\ExtractionLancementRepository;
use App\Module\ServiceOperationsFinancieres\Imports\Extraction\Support\CategorieExtraction;
use App\Module\ServiceOperationsFinancieres\Imports\Extraction\Support\ExtractionDefinition;
use App\Module\ServiceOperationsFinancieres\Imports\Extraction\Support\ExtractionRegistry;
use App\Module\ServiceOperationsFinancieres\Imports\Extraction\Support\PorteeExtraction;
use App\Module\ServiceOperationsFinancieres\Imports\Extraction\Support\SourceExtraction;
use App\Module\ServiceOperationsFinancieres\Imports\Repository\LotImportRepository;
use App\Module\ServiceOperationsFinancieres\Imports\Service\DcReglementsOrdonnancesService;
use App\Module\ServiceOperationsFinancieres\Imports\Service\DcReglementsTvaService;
use App\Module\ServiceOperationsFinancieres\Imports\Service\IgAvancesBudgetService;
use App\Module\ServiceOperationsFinancieres\Imports\Service\IgCreditsDeleguesService;
use App\Module\ServiceOperationsFinancieres\Imports\Service\IgOperationDouanesService;
use App\Module\ServiceOperationsFinancieres\Imports\Service\IgOperationPetroleService;
use App\Module\ServiceOperationsFinancieres\Imports\Service\IgReglementsTvaService;
use App\Module\ServiceOperationsFinancieres\Recettes\Beac\RecapBeacService;
use App\Module\ServiceOperationsFinancieres\Referentiels\Service\ComptesExtractionPrerequis;
use App\Shared\Entite\Utilisateur;
use App\Shared\Exception\DonneesInvalidesException;
use App\Shared\ExternalSource\DatabaseReader;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\SecurityBundle\Security;

/**
 * Orchestration page « Extractions DC / IG » (lancement + progression).
 */
class ExtractionOrchestrateurService
{
    public function __construct(
        private readonly ExtractionRegistry $registry,
        private readonly PeriodeRepository $periodeRepository,
        private readonly LotImportRepository $lotImportRepository,
        private readonly ExtractionLancementRepository $lancementRepository,
        private readonly EntityManagerInterface $em,
        private readonly Security $security,
        private readonly DatabaseReader $databaseReader,
        private readonly IgCreditsDeleguesService $igCreditsDeleguesService,
        private readonly IgAvancesBudgetService $igAvancesBudgetService,
        private readonly IgReglementsTvaService $igReglementsTvaService,
        private readonly IgOperationDouanesService $igOperationDouanesService,
        private readonly IgOperationPetroleService $igOperationPetroleService,
        private readonly RecapBeacService $recapBeacService,
        private readonly DcReglementsOrdonnancesService $dcReglementsOrdonnancesService,
        private readonly DcReglementsTvaService $dcReglementsTvaService,
        private readonly DcOrdonnancesViseesService $dcOrdonnancesViseesService,
        private readonly DcRapService $dcRapService,
        private readonly DcCdelService $dcCdelService,
        private readonly IgDeversementsService $igDeversementsService,
        private readonly IgRecettesFiscalesService $igRecettesFiscalesService,
        private readonly IgMouvementsFondsService $igMouvementsFondsService,
        private readonly ComptesExtractionPrerequis $comptesExtractionPrerequis,
    ) {
    }

    /**
     * @return array<string, mixed>
     */
    public function definitions(): array
    {
        return [
            'categories' => $this->registry->categories(),
            'familles' => $this->registry->familles(),
            'presets' => array_map(
                function (ExtractionDefinition $d): array {
                    $s = $d->serialiser();
                    $blocage = $this->comptesExtractionPrerequis->messagePourPreset($d->code);
                    if ($blocage !== null) {
                        $s['oracle_disponible'] = false;
                        $s['motif_indisponible'] = $blocage;
                    }

                    return $s;
                },
                $this->registry->toutes(),
            ),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public function statuts(?int $periodeId, ?string $dateSituation = null): array
    {
        $periode = $this->resoudrePeriode($periodeId);
        $pid = $periode?->getId();
        $lotsPeriode = $pid !== null ? $this->lotImportRepository->lister($pid) : [];
        $lotsExercice = $this->listerLotsExercice($periode);

        $parSourcePeriode = $this->indexerLotsParSource($lotsPeriode);
        $parSourceExercice = $this->indexerLotsParSource($lotsExercice);

        $exercice = $periode?->getExercice()->getAnnee() ?? (int) date('Y');
        $situation = null;
        if (is_string($dateSituation) && $dateSituation !== '') {
            $situation = new \DateTimeImmutable($dateSituation);
        }
        if (!$situation instanceof \DateTimeImmutable) {
            $situation = $periode?->getDateSituation();
        }
        if (!$situation instanceof \DateTimeImmutable) {
            if ($periode instanceof Periode) {
                $situation = (new \DateTimeImmutable(
                    sprintf('%d-%02d-01', $exercice, $periode->getMois()),
                ))->modify('last day of this month');
                $aujourdhui = new \DateTimeImmutable('today');
                if ($situation > $aujourdhui) {
                    $situation = $aujourdhui;
                }
            } else {
                $situation = new \DateTimeImmutable('today');
            }
        }

        $presets = [];
        $resumeMap = [];
        foreach (CategorieExtraction::cases() as $cat) {
            $resumeMap[$cat->value] = [
                'categorie' => $cat->value,
                'total' => 0,
                'a_jour' => 0,
                'a_faire' => 0,
                'indisponible' => 0,
            ];
        }

        foreach ($this->registry->toutes() as $def) {
            $periodeCalc = $def->periode->calculer($exercice, $situation);
            // Oracle live : plus de dépendance aux lots pour le statut d’affichage.
            if ($def->oracleDisponible()) {
                $statut = 'a_jour';
                $lot = null;
            } else {
                $srcLot = $def->sourceLot ?? $def->code;
                $portee = $def->portee();
                $pool = ($portee === PorteeExtraction::CUMUL || $portee === PorteeExtraction::UNE_FOIS)
                    ? $parSourceExercice
                    : $parSourcePeriode;
                $lot = $this->trouverLotSource($pool, $srcLot);
                $statut = $this->statutPourDefinition($def, $lot);
            }

            $presets[] = [
                'code' => $def->code,
                'statut' => $statut,
                'periode_calculee' => $periodeCalc,
                'dernier_lot' => $lot instanceof LotImport ? [
                    'id' => $lot->getId(),
                    'importe_le' => $lot->getImporteLe()->format('Y-m-d H:i'),
                    'nb_lignes' => $lot->getNbLignes(),
                    'montant_total' => $lot->getMontantTotal(),
                    'statut' => $lot->getStatut()->value,
                ] : null,
            ];

            $key = $def->categorie->value;
            ++$resumeMap[$key]['total'];
            if ($statut === 'a_jour') {
                ++$resumeMap[$key]['a_jour'];
            } elseif (in_array($statut, ['indisponible', 'excel'], true)) {
                ++$resumeMap[$key]['indisponible'];
            } else {
                ++$resumeMap[$key]['a_faire'];
            }
        }

        $lancementEnCours = $pid !== null
            ? $this->lancementRepository->trouverEnCours($pid)
            : null;

        return [
            'periode_id' => $pid,
            'exercice' => $exercice,
            'date_situation' => $situation->format('Y-m-d'),
            'presets' => $presets,
            'resume' => array_values($resumeMap),
            'lancement_en_cours_id' => $lancementEnCours?->getId(),
        ];
    }

    /**
     * @param list<string>                             $codes
     * @param array<string, array<string, mixed>>|null $surcharges
     *
     * @return array<string, mixed>
     */
    public function creerLancement(
        int $periodeId,
        array $codes = [],
        ?string $dateSituation = null,
        ?array $surcharges = null,
        ?CategorieExtraction $categorie = null,
    ): array {
        unset($periodeId, $codes, $dateSituation, $surcharges, $categorie);
        throw new DonneesInvalidesException(
            'Lancements / lots Oracle désactivés — utilisez GET /api/v1/sof/oracle-live/{preset}.',
        );
    }

    /**
     * Traite le prochain élément en attente (appelé par le poll frontend).
     *
     * @return array<string, mixed>
     */
    public function avancer(int $lancementId): array
    {
        $lancement = $this->lancementRepository->find($lancementId);
        if (!$lancement instanceof ExtractionLancement) {
            throw new DonneesInvalidesException(sprintf('Lancement #%d introuvable.', $lancementId));
        }
        if ($lancement->getStatut() !== ExtractionLancement::EN_COURS) {
            return $this->serialiserLancement($lancement);
        }

        // Reprendre d'abord un élément déjà EN_COURS (worker mort / reprise),
        // sinon le prochain EN_ATTENTE. Ne jamais finaliser tant qu'un EN_COURS reste.
        $suivant = null;
        $enCours = null;
        $enAttente = null;
        foreach ($lancement->getElements() as $el) {
            if ($el->getParent() !== null) {
                continue;
            }
            if ($el->getStatut() === ExtractionElement::EN_COURS && $enCours === null) {
                $enCours = $el;
            }
            if ($el->getStatut() === ExtractionElement::EN_ATTENTE && $enAttente === null) {
                $enAttente = $el;
            }
        }
        $suivant = $enCours ?? $enAttente;

        if (!$suivant instanceof ExtractionElement) {
            $lancement->setStatut(ExtractionLancement::TERMINE);
            $lancement->setPourcentage(100);
            $lancement->setFin(new \DateTimeImmutable());
            foreach ($lancement->getElements() as $el) {
                if ($el->getTitre() === 'Finalisation' && $el->getStatut() === ExtractionElement::EN_ATTENTE) {
                    $nbLots = 0;
                    foreach ($lancement->getElements() as $e) {
                        if ($e->getLot() !== null) {
                            ++$nbLots;
                        }
                    }
                    $el->setStatut(ExtractionElement::TERMINE);
                    $el->setMessage(sprintf('%d snapshot(s) créé(s) ou remplacé(s)', $nbLots));
                    $el->setPourcentage(100);
                    $el->setFin(new \DateTimeImmutable());
                }
            }
            $this->em->flush();

            return $this->serialiserLancement($lancement);
        }

        if ($suivant->getTitre() === 'Finalisation') {
            // Garde : un preset encore EN_COURS bloque la finalisation.
            if ($enCours instanceof ExtractionElement && $enCours !== $suivant) {
                $suivant = $enCours;
            } else {
                $suivant->setStatut(ExtractionElement::TERMINE);
                $suivant->setPourcentage(100);
                $suivant->setFin(new \DateTimeImmutable());
                $lancement->setStatut(ExtractionLancement::TERMINE);
                $lancement->setPourcentage(100);
                $lancement->setFin(new \DateTimeImmutable());
                $this->recalculerPourcentage($lancement);
                $this->em->flush();

                return $this->serialiserLancement($lancement);
            }
        }

        $reprise = $suivant->getStatut() === ExtractionElement::EN_COURS;
        $suivant->setStatut(ExtractionElement::EN_COURS);
        if (!$reprise || $suivant->getDebut() === null) {
            $suivant->setDebut(new \DateTimeImmutable());
        }
        if (($suivant->getPourcentage() ?? 0) < 8) {
            $suivant->setPourcentage(8);
        }
        $this->recalculerPourcentage($lancement);
        $this->em->flush();

        $code = $suivant->getCodePreset();
        $dernierFlush = microtime(true);
        $this->databaseReader->setProgressCallback(function (int $lignes) use ($suivant, $lancement, &$dernierFlush): void {
            try {
                // Courbe asymptotique 8 → 90 % selon le volume lu (total Oracle inconnu).
                $pct = (int) min(90, 8 + (log($lignes + 1) / log(10)) * 22);
                $suivant->setPourcentage($pct);
                $suivant->setLignesTraitees($lignes);
                $suivant->setMessage(sprintf('%d lignes lues…', $lignes));
                $this->recalculerPourcentage($lancement);
                $now = microtime(true);
                // Flush au plus toutes les ~800 ms pour que le GET /lancements voie la progression.
                if ($now - $dernierFlush >= 0.8) {
                    $this->em->flush();
                    $dernierFlush = $now;
                }
            } catch (\Throwable) {
                // Ne jamais faire échouer l'extraction Oracle pour un flush de progression.
            }
        });

        try {
            if ($code === null) {
                $suivant->setStatut(ExtractionElement::TERMINE);
                $suivant->setPourcentage(100);
            } else {
                $resultat = $this->executerPreset(
                    $code,
                    $lancement->getPeriode()->getId() ?? 0,
                    $lancement->getDateSituation(),
                    $lancement->getSurcharge($code),
                );
                $suivant->setStatut(ExtractionElement::TERMINE);
                $suivant->setLignesTraitees($resultat['nb_lignes'] ?? 0);
                $suivant->setPourcentage(100);
                $suivant->setMessage(sprintf('%d lignes', $resultat['nb_lignes'] ?? 0));
                if (isset($resultat['lot']) && $resultat['lot'] instanceof LotImport) {
                    $suivant->setLot($resultat['lot']);
                }
            }
        } catch (\Throwable $e) {
            $suivant->setStatut(ExtractionElement::ERREUR);
            $suivant->setMessage(mb_substr($e->getMessage(), 0, 500));
            $suivant->setPourcentage(100);
        } finally {
            $this->databaseReader->setProgressCallback(null);
        }
        $suivant->setFin(new \DateTimeImmutable());
        $this->recalculerPourcentage($lancement);
        $this->em->flush();

        return $this->serialiserLancement($lancement);
    }

    /**
     * @return array<string, mixed>
     */
    public function obtenirLancement(int $id): array
    {
        $lancement = $this->lancementRepository->find($id);
        if (!$lancement instanceof ExtractionLancement) {
            throw new DonneesInvalidesException(sprintf('Lancement #%d introuvable.', $id));
        }

        return $this->serialiserLancement($lancement);
    }

    /**
     * Lancement EN_COURS pour la période (réutilisé par assurer async).
     *
     * @return array<string, mixed>|null
     */
    public function lancementEnCoursPourPeriode(int $periodeId): ?array
    {
        $existant = $this->lancementRepository->trouverEnCours($periodeId);
        if (!$existant instanceof ExtractionLancement) {
            return null;
        }

        return $this->serialiserLancement($existant);
    }

    /**
     * @return array<string, mixed>
     */
    public function annuler(int $id): array
    {
        $lancement = $this->lancementRepository->find($id);
        if (!$lancement instanceof ExtractionLancement) {
            throw new DonneesInvalidesException(sprintf('Lancement #%d introuvable.', $id));
        }
        $lancement->setStatut(ExtractionLancement::ANNULE);
        $lancement->setFin(new \DateTimeImmutable());
        foreach ($lancement->getElements() as $el) {
            if (in_array($el->getStatut(), [ExtractionElement::EN_ATTENTE, ExtractionElement::EN_COURS], true)) {
                $el->setStatut(ExtractionElement::ANNULE);
                $el->setMessage('annulé');
                $el->setFin(new \DateTimeImmutable());
            }
        }
        $this->em->flush();

        return $this->serialiserLancement($lancement);
    }

    /**
     * @param array<string, mixed> $surcharge
     *
     * @return array{nb_lignes: int, lot?: LotImport}
     */
    private function executerPreset(
        string $code,
        int $periodeId,
        \DateTimeImmutable $situation,
        array $surcharge = [],
    ): array {
        $def = $this->registry->trouver($code);
        if (!$def instanceof ExtractionDefinition) {
            throw new DonneesInvalidesException(sprintf('Preset inconnu : %s', $code));
        }
        if (!$def->disponible) {
            throw new DonneesInvalidesException($def->motifIndisponible ?: 'Preset non disponible.');
        }
        $blocageComptes = $this->comptesExtractionPrerequis->messagePourPreset($code);
        if ($blocageComptes !== null) {
            throw new DonneesInvalidesException($blocageComptes);
        }

        $periode = $this->periodeRepository->find($periodeId);
        $exercice = $periode instanceof Periode ? $periode->getExercice()->getAnnee() : (int) $situation->format('Y');
        $periodeCalc = $def->periode->calculer($exercice, $situation);

        $debut = is_string($surcharge['date_debut'] ?? null) && $surcharge['date_debut'] !== ''
            ? (string) $surcharge['date_debut']
            : ($periodeCalc['debut'] ?? $situation->format('Y-m-d'));
        $fin = is_string($surcharge['date_fin'] ?? null) && $surcharge['date_fin'] !== ''
            ? (string) $surcharge['date_fin']
            : ($periodeCalc['fin'] ?? $situation->format('Y-m-d'));
        if ($debut === '' || $fin === '') {
            throw new DonneesInvalidesException(
                sprintf('Dates début/fin requises pour « %s ».', $def->libelle),
            );
        }
        $dDebut = $this->isoVersFr($debut);
        $dFin = $this->isoVersFr($fin);

        $res = match ($code) {
            'ig-cdel-4742' => $this->igCreditsDeleguesService->importerOracle($dDebut, $dFin, $periodeId),
            'ig-avances-etat' => $this->igAvancesBudgetService->importerOracle(
                $dDebut,
                $dFin,
                $periodeId,
                IgAvancesBudgetService::COMPTE_ETAT,
            ),
            'ig-avances-postes' => $this->igAvancesBudgetService->importerOracle(
                $dDebut,
                $dFin,
                $periodeId,
                IgAvancesBudgetService::COMPTE_POSTE,
            ),
            'ig-tva' => $this->igReglementsTvaService->importerOracle($dDebut, $dFin, $periodeId),
            'ig-douanes', 'ig-rusid' => $this->igOperationDouanesService->importer(
                $dDebut,
                $dFin,
                $periodeId,
                ['apercu' => (bool) ($surcharge['apercu'] ?? false)],
            ),
            'ig-petrole-1812-201' => $this->igOperationPetroleService->importer(
                $dDebut,
                $dFin,
                $periodeId,
                IgOperationPetroleService::MODE_1812_201,
            ),
            'ig-petrole-comptes' => $this->igOperationPetroleService->importer(
                $dDebut,
                $dFin,
                $periodeId,
                IgOperationPetroleService::MODE_COMPTES,
            ),
            'ig-beac' => $this->recapBeacService->importer($dDebut, $dFin, $periodeId),
            'dc-xrgv' => $this->dcReglementsOrdonnancesService->importerOracle($dDebut, $dFin, $periodeId),
            'dc-xrgm-tva' => $this->dcReglementsTvaService->importerOracle(
                $dDebut,
                $dFin,
                $periodeId,
                \App\Module\ServiceOperationsFinancieres\Enum\TypeDcMandat::REGLE,
            ),
            'dc-xram-tva' => $this->dcReglementsTvaService->importerOracle(
                $dDebut,
                $dFin,
                $periodeId,
                \App\Module\ServiceOperationsFinancieres\Enum\TypeDcMandat::RAP,
            ),
            'dc-xlop' => $this->dcOrdonnancesViseesService->importerOracle($dDebut, $dFin, $periodeId),
            'dc-xrav' => $this->dcRapService->importerOracleModeBop($dDebut, $dFin, $periodeId),
            'dc-cdel' => $this->dcCdelService->importerOracle($dDebut, $dFin, $periodeId),
            'ig-rcdd' => $this->igDeversementsService->importerOracle($dDebut, $dFin, $periodeId),
            'ig-recettes-fiscales' => $this->igRecettesFiscalesService->importerOracle($dDebut, $dFin, $periodeId),
            'ig-mvm-fe' => $this->igMouvementsFondsService->importerOracle($dDebut, $dFin, $periodeId),
            default => throw new DonneesInvalidesException(
                sprintf('Exécution unifiée non encore branchée pour « %s » — utilisez la page dédiée ou le dépôt Excel.', $def->libelle),
            ),
        };

        $nb = (int) ($res['nb_lignes'] ?? $res['lot']['nb_lignes'] ?? 0);
        if ($nb === 0 && isset($res['comptes']) && is_array($res['comptes'])) {
            $nb = (int) array_sum(array_column($res['comptes'], 'nb_lignes'));
        }
        if ($nb === 0 && isset($res['feuilles']) && is_array($res['feuilles'])) {
            $nb = (int) array_sum(array_column($res['feuilles'], 'nb_lignes'));
        }
        $lotId = $res['lot']['id'] ?? $res['lot_id'] ?? null;
        if (!is_int($lotId) && isset($res['feuilles'][0]['lot_id']) && is_numeric($res['feuilles'][0]['lot_id'])) {
            $lotId = (int) $res['feuilles'][0]['lot_id'];
        }
        // Multi-comptes (douanes / pétrole) : rattacher un lot qui a des lignes (pas le 1er vide).
        if (isset($res['comptes']) && is_array($res['comptes']) && $res['comptes'] !== []) {
            $meilleur = null;
            $meilleurNb = -1;
            foreach ($res['comptes'] as $c) {
                if (!is_array($c) || !isset($c['lot_id']) || !is_numeric($c['lot_id'])) {
                    continue;
                }
                $cNb = (int) ($c['nb_lignes'] ?? 0);
                if ($cNb > $meilleurNb) {
                    $meilleurNb = $cNb;
                    $meilleur = (int) $c['lot_id'];
                }
            }
            if ($meilleur !== null) {
                $lotId = $meilleur;
            } elseif (!is_int($lotId) && is_numeric($res['comptes'][0]['lot_id'] ?? null)) {
                $lotId = (int) $res['comptes'][0]['lot_id'];
            }
        }
        $lot = is_int($lotId) ? $this->lotImportRepository->find($lotId) : null;

        return [
            'nb_lignes' => $nb,
            'lot' => $lot instanceof LotImport ? $lot : null,
        ];
    }

    private function isoVersFr(string $iso): string
    {
        $d = \DateTimeImmutable::createFromFormat('Y-m-d', $iso);
        if (!$d) {
            return $iso;
        }

        return $d->format('d/m/Y');
    }

    /**
     * Complète les surcharges avec la période calculée par défaut si dates absentes.
     *
     * @param array<string, array<string, mixed>>|null $surcharges
     * @param list<string>                             $codes
     *
     * @return array<string, array<string, mixed>>
     */
    private function normaliserSurcharges(
        ?array $surcharges,
        array $codes,
        int $exercice,
        \DateTimeImmutable $situation,
    ): array {
        $out = [];
        foreach ($codes as $code) {
            $def = $this->registry->trouver($code);
            if (!$def instanceof ExtractionDefinition) {
                continue;
            }
            $brut = is_array($surcharges[$code] ?? null) ? $surcharges[$code] : [];
            $calc = $def->periode->calculer($exercice, $situation);
            $debut = is_string($brut['date_debut'] ?? null) && $brut['date_debut'] !== ''
                ? (string) $brut['date_debut']
                : ($calc['debut'] ?? null);
            $fin = is_string($brut['date_fin'] ?? null) && $brut['date_fin'] !== ''
                ? (string) $brut['date_fin']
                : ($calc['fin'] ?? null);
            $out[$code] = array_filter([
                'date_debut' => $debut,
                'date_fin' => $fin,
            ], static fn ($v) => $v !== null && $v !== '');
        }

        return $out;
    }

    private function recalculerPourcentage(ExtractionLancement $lancement): void
    {
        $tops = [];
        foreach ($lancement->getElements() as $el) {
            if ($el->getParent() === null) {
                $tops[] = $el;
            }
        }
        $n = count($tops);
        if ($n === 0) {
            return;
        }
        $done = 0;
        foreach ($tops as $el) {
            if (in_array($el->getStatut(), [
                ExtractionElement::TERMINE,
                ExtractionElement::ERREUR,
                ExtractionElement::IGNORE,
                ExtractionElement::ANNULE,
            ], true)) {
                ++$done;
            } elseif ($el->getStatut() === ExtractionElement::EN_COURS) {
                $done += $el->getPourcentage() / 100;
            }
        }
        $lancement->setPourcentage((int) floor(($done / $n) * 100));
    }

    /**
     * @param array<string, LotImport> $parSource
     */
    private function trouverLotSource(array $parSource, string $srcLot): ?LotImport
    {
        if (isset($parSource[$srcLot])) {
            return $parSource[$srcLot];
        }
        foreach ($parSource as $src => $lot) {
            if ($src === $srcLot || str_starts_with($src, $srcLot.'-') || str_starts_with($src, $srcLot.'_')) {
                return $lot;
            }
        }

        return null;
    }

    private function statutPourDefinition(ExtractionDefinition $def, ?LotImport $lot): string
    {
        $estFichier = $def->source === SourceExtraction::FICHIER || $def->depotExcelUniquement;

        if (!$def->disponible && !$estFichier) {
            return 'indisponible';
        }
        if (!$def->disponible && $estFichier && $def->motifIndisponible !== '') {
            // Ex. dgi-recettes-codes : format à confirmer
            return 'indisponible';
        }

        $lotOk = $lot instanceof LotImport
            && $lot->getStatut() === StatutLotImport::ACTIF
            && $lot->getNbLignes() > 0;

        if ($estFichier) {
            return $lotOk ? 'a_jour' : 'a_deposer';
        }

        if (!$def->disponible) {
            return 'indisponible';
        }

        return $lotOk ? 'a_jour' : 'a_extraire';
    }

    /**
     * @param list<LotImport> $lots
     *
     * @return array<string, LotImport>
     */
    private function indexerLotsParSource(array $lots): array
    {
        $parSource = [];
        foreach ($lots as $lot) {
            $src = (string) ($lot->getParametres()['source'] ?? '');
            if ($src === '') {
                continue;
            }
            if (!isset($parSource[$src]) || $lot->getImporteLe() > $parSource[$src]->getImporteLe()) {
                $parSource[$src] = $lot;
            }
        }

        return $parSource;
    }

    /**
     * @return list<LotImport>
     */
    private function listerLotsExercice(?Periode $periode): array
    {
        if (!$periode instanceof Periode) {
            return [];
        }
        $annee = $periode->getExercice()->getAnnee();

        /** @var list<LotImport> $lots */
        $lots = $this->lotImportRepository->createQueryBuilder('l')
            ->innerJoin('l.periode', 'p')
            ->innerJoin('p.exercice', 'e')
            ->andWhere('e.annee = :annee')
            ->setParameter('annee', $annee)
            ->orderBy('l.importeLe', 'DESC')
            ->getQuery()
            ->getResult();

        return $lots;
    }

    private function resoudrePeriode(?int $periodeId): ?Periode
    {
        if ($periodeId !== null) {
            $p = $this->periodeRepository->find($periodeId);

            return $p instanceof Periode ? $p : null;
        }
        $courant = null;
        foreach ($this->periodeRepository->findBy([], ['id' => 'DESC'], 20) as $p) {
            if ($p instanceof Periode) {
                $courant = $p;
                break;
            }
        }

        return $courant;
    }

    /**
     * @return array<string, mixed>
     */
    private function serialiserLancement(ExtractionLancement $l): array
    {
        $elements = [];
        foreach ($l->getElements() as $el) {
            $lot = $el->getLot();
            $lotPayload = null;
            if ($lot instanceof LotImport) {
                $params = $lot->getParametres();
                $lotPayload = [
                    'id' => $lot->getId(),
                    'source' => (string) ($params['source'] ?? ''),
                    'source_libelle' => (string) ($params['source_libelle'] ?? $params['source'] ?? ''),
                    'nb_lignes' => $lot->getNbLignes(),
                    'montant_total' => $lot->getMontantTotal(),
                    'statut' => $lot->getStatut()->value,
                    'importe_le' => $lot->getImporteLe()->format('Y-m-d H:i'),
                    'fichier_nom' => $lot->getFichierNom(),
                    'date_debut' => is_string($params['date_debut'] ?? null) ? $params['date_debut'] : null,
                    'date_fin' => is_string($params['date_fin'] ?? null) ? $params['date_fin'] : null,
                ];
            }
            $elements[] = [
                'id' => $el->getId(),
                'parent_id' => $el->getParent()?->getId(),
                'ordre' => $el->getOrdre(),
                'code_preset' => $el->getCodePreset(),
                'compte' => $el->getCompte(),
                'nature' => $el->getNature(),
                'titre' => $el->getTitre(),
                'statut' => $el->getStatut(),
                'lignes_traitees' => $el->getLignesTraitees(),
                'lignes_a_extraire' => $el->getLignesAExtraire(),
                'pourcentage' => $el->getPourcentage(),
                'message' => $el->getMessage(),
                'lot_id' => $lot?->getId(),
                'lot' => $lotPayload,
            ];
        }

        $ecoule = (new \DateTimeImmutable())->getTimestamp() - $l->getDebut()->getTimestamp();

        return [
            'id' => $l->getId(),
            'periode_id' => $l->getPeriode()->getId(),
            'exercice' => $l->getExercice(),
            'date_situation' => $l->getDateSituation()->format('Y-m-d'),
            'statut' => $l->getStatut(),
            'pourcentage' => $l->getPourcentage(),
            'debut' => $l->getDebut()->format(\DateTimeInterface::ATOM),
            'fin' => $l->getFin()?->format(\DateTimeInterface::ATOM),
            'temps_ecoule_s' => $ecoule,
            'elements' => $elements,
        ];
    }
}
