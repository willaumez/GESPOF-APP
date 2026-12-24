<?php

declare(strict_types=1);

namespace App\Module\ServiceOperationsFinancieres\Depenses\CreditsDelegues\Service;

use App\Module\ServiceOperationsFinancieres\Commun\Audit\JournalAuditService;
use App\Module\ServiceOperationsFinancieres\Commun\Periode\Repository\ExerciceRepository;
use App\Module\ServiceOperationsFinancieres\Commun\Support\PlageDates;
use App\Module\ServiceOperationsFinancieres\Depenses\CreditsDelegues\Repository\TraitementCreditsDeleguesRepository as Repository;
use App\Module\ServiceOperationsFinancieres\Depenses\CreditsDelegues\Support\TraitementCreditsDeleguesCalcul as Calcul;
use App\Module\ServiceOperationsFinancieres\Entite\Depenses\DecisionCreditDelegue;
use App\Module\ServiceOperationsFinancieres\Entite\Depenses\ExecutionCreditDelegue as Execution;
use App\Module\ServiceOperationsFinancieres\Entite\Depenses\OperationCreditDelegue as Operation;
use App\Module\ServiceOperationsFinancieres\Entite\Referentiel\RegleLigneCreditDelegue as Ligne;
use App\Module\ServiceOperationsFinancieres\Enum\SensMontantCompte;
use App\Module\ServiceOperationsFinancieres\Execution\Support\ExecutionDepensesCatalogue;
use App\Module\ServiceOperationsFinancieres\Imports\Format\FormatImportRegistry;
use App\Module\ServiceOperationsFinancieres\Imports\Format\LecteurFichierExcelImport;
use App\Module\ServiceOperationsFinancieres\Imports\Service\DepotExcelTemporaireService;
use App\Module\ServiceOperationsFinancieres\Commun\Support\LigneImportUtilitaire;
use App\Module\ServiceOperationsFinancieres\Referentiels\Repository\ReferentielAvancesBudgetRepository;
use App\Module\ServiceOperationsFinancieres\Referentiels\Repository\ReferentielCreditsDeleguesRepository;
use App\Module\ServiceOperationsFinancieres\Referentiels\Support\TableAvancesCalcul;
use App\Module\ServiceOperationsFinancieres\Referentiels\Support\LignesSrotNomenclature;
use App\Module\ServiceOperationsFinancieres\Referentiels\Support\TableCreditsDeleguesCalcul as Regles;
use App\Module\ServiceOperationsFinancieres\Srot\Service\RdModelCumulService;
use App\Shared\Entite\Utilisateur;
use App\Shared\Exception\ConflitMetierException;
use App\Shared\Exception\DonneesInvalidesException;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\SecurityBundle\Security;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\Lock\LockFactory;

/**
 * Chaîne « Crédits délégués » d'un mois : lit le lot ig-cdel de l'exercice (fichier ou extraction
 * Oracle), classe chaque règlement par le référentiel (exercice du crédit selon le préfixe AD de
 * l'exercice ou une exception, ligne SROT selon la disponibilité), demande une confirmation pour les
 * n° d'AD non conformes, vérifie la conservation et reporte dans la SROT la part des crédits délégués
 * (source dep_auto_credits_delegues seulement). Fournit aussi le bloc crédits délégués de l'exécution
 * budgétaire, par titre. La date de fin de la topbar donne l'exercice et le mois.
 */
final class TraitementCreditsDeleguesService
{
    /** Source des lignes fléchées de la chaîne. */
    public const SOURCE_FLECHAGE = 'dep_auto_credits_delegues';

    public const PAR_PAGE_AUTORISES = [10, 25, 50, 100];
    public const PAR_PAGE_DEFAUT = 25;

    /** Écarts IG / DC montrés dans le rapprochement. */
    private const ECARTS_MONTRES = 20;


    /** Dépôt Excel de la situation des crédits délégués de la DC (rapprochement). */
    private const PRESET_DC = 'dc-cdel';

    private const VERROU = 'sof_cdel_traitement';

    private const MOIS = ['', 'janvier', 'février', 'mars', 'avril', 'mai', 'juin', 'juillet', 'août', 'septembre', 'octobre', 'novembre', 'décembre'];

    public function __construct(
        private readonly Repository $repository,
        private readonly ReferentielCreditsDeleguesRepository $referentiel,
        private readonly ExerciceRepository $exercices,
        private readonly ReferentielAvancesBudgetRepository $avances,
        private readonly RdModelCumulService $rdModelCumulService,
        private readonly DepotExcelTemporaireService $depots,
        private readonly LecteurFichierExcelImport $lecteurExcel,
        private readonly FormatImportRegistry $formats,
        private readonly EntityManagerInterface $em,
        private readonly JournalAuditService $journalAuditService,
        private readonly Security $security,
        #[Autowire(service: 'sof.lock.factory')]
        private readonly LockFactory $verrous,
    ) {
    }

    // ------------------------------------------------------------------
    // Lecture
    // ------------------------------------------------------------------

    /**
     * @return array<string, mixed>
     */
    public function synthese(PlageDates $plage): array
    {
        [$annee, $mois] = self::periode($plage);
        $execution = $this->repository->trouverExecution($annee);
        [$lot, $couvre] = $this->lotDuMois($annee, $mois);
        $calcul = $execution?->calculDuMois($mois);
        $totaux = $this->totaux($annee, $mois);
        $conservation = $calcul !== null ? Calcul::conservation($this->repository->totalLotDuMois((int) $calcul['lot_id'], $annee, $mois), $totaux) : null;
        $moisClos = $mois <= ($execution?->getMoisCloture() ?? 0);
        $refus = $moisClos ? [] : $this->refusCloture($annee, $mois, $execution);

        return [
            'exercice' => $annee,
            'mois' => $mois,
            'libelle_mois' => self::MOIS[$mois],
            'prefixe_ad' => $this->exercices->findByAnnee($annee)?->getPrefixeAd(),
            'lot' => $lot !== null ? $this->serialiserLot($lot, $couvre) : null,
            'source_manquante' => !$couvre,
            'execution' => [
                'mois_cloture' => $execution?->getMoisCloture() ?? 0,
                'cloture_le' => $execution?->getClotureLe()?->format(\DATE_ATOM),
                'cloture_par' => $execution?->getCloturePar(),
            ],
            'mois_clos' => $moisClos,
            'calcul' => $calcul,
            'a_recalculer' => $calcul !== null && $lot !== null && $couvre && (int) $calcul['lot_id'] !== $lot['id'],
            'cartes' => array_map(
                static fn (string $statut, array $t): array => ['statut' => $statut, 'libelle' => Operation::STATUTS[$statut]] + $t,
                array_keys($totaux),
                $totaux,
            ),
            'conservation' => $conservation,
            'par_titre' => $this->parTitre($annee, $mois, $mois),
            'alertes' => $this->alertes($annee, $mois, $lot, $couvre, $calcul, $totaux, $conservation),
            'cloture_possible' => !$moisClos && $refus === [],
            'refus_cloture' => $refus,
        ];
    }

    /**
     * Règlements du mois, paginés, avec filtres (statut, exercice, disponibilite, titre, q).
     *
     * @param array<string, mixed> $requete
     *
     * @return array<string, mixed>
     */
    public function lignes(PlageDates $plage, array $requete): array
    {
        [$annee, $mois] = self::periode($plage);
        [$page, $parPage] = self::pagination($requete);

        return $this->page($this->repository->paginerLignes($annee, $mois, [
            'statut' => isset(Operation::STATUTS[(string) ($requete['statut'] ?? '')]) ? (string) $requete['statut'] : null,
            'exercice' => isset(Ligne::EXERCICES[(string) ($requete['exercice'] ?? '')]) ? (string) $requete['exercice'] : null,
            'disponibilite' => self::texte($requete['disponibilite'] ?? null),
            'titre' => self::texte($requete['titre'] ?? null),
            'q' => self::texte($requete['q'] ?? null),
        ], $page, $parPage), $page, $parPage);
    }

    /**
     * Part des crédits délégués par ligne SROT (AI, D1) et par mois, avec le détail par disponibilité,
     * le hors SROT et les lignes à confirmer.
     *
     * @return array<string, mixed>
     */
    public function etatSrot(PlageDates $plage): array
    {
        [$annee] = self::periode($plage);
        $execution = $this->repository->trouverExecution($annee);
        $retenu = $this->repository->retenuParCodeDisponibiliteEtMois($annee);
        $libelles = LignesSrotNomenclature::libelles(LignesSrotNomenclature::DEPENSES, '');
        $vide = array_fill(1, 12, '0.00');

        $codes = [];
        foreach ($this->referentiel->lignes() as $l) {
            $codes[$l->getCodeSrot()] = $l->getExercice();
        }
        foreach (array_keys($retenu) as $code) {
            $codes[$code] ??= null;
        }

        $total = $vide;
        $lignes = [];
        foreach ($codes as $code => $exercice) {
            $mois = $vide;
            $detail = [];
            foreach ($retenu[$code] ?? [] as $dispo => $parMois) {
                $moisDispo = $vide;
                foreach ($parMois as $m => $montant) {
                    $moisDispo[$m] = $montant;
                    $mois[$m] = bcadd($mois[$m], $montant, 2);
                    $total[$m] = bcadd($total[$m], $montant, 2);
                }
                $detail[] = ['disponibilite' => $dispo, 'libelle' => Ligne::DISPONIBILITES[$dispo] ?? $dispo, 'mois' => array_values($moisDispo), 'total' => self::somme($moisDispo)];
            }
            usort($detail, static fn (array $a, array $b): int => array_search($a['disponibilite'], array_keys(Ligne::DISPONIBILITES), true) <=> array_search($b['disponibilite'], array_keys(Ligne::DISPONIBILITES), true));
            $lignes[] = [
                'code' => (string) $code,
                'libelle' => $libelles[$code] ?? (string) $code,
                'exercice' => $exercice !== null ? ['code' => $exercice, 'libelle' => Ligne::EXERCICES[$exercice]] : null,
                'mois' => array_values($mois),
                'total' => self::somme($mois),
                'disponibilites' => $detail,
            ];
        }

        $series = static function (array $parMotif) use ($vide): array {
            $out = [];
            foreach ($parMotif as $motif => $parMois) {
                $mois = $vide;
                foreach ($parMois as $m => $t) {
                    $mois[$m] = $t['montant'];
                }
                $out[] = ['motif' => (string) $motif, 'mois' => array_values($mois), 'total' => self::somme($mois)];
            }

            return $out;
        };
        $aConfirmer = $vide;
        foreach ($this->repository->parStatutMotifEtMois($annee, Operation::A_CONFIRMER) as $parMois) {
            foreach ($parMois as $m => $t) {
                $aConfirmer[$m] = bcadd($aConfirmer[$m], $t['montant'], 2);
            }
        }

        return [
            'exercice' => $annee,
            'mois_calcules' => $execution?->moisCalcules() ?? [],
            'mois_cloture' => $execution?->getMoisCloture() ?? 0,
            'lignes' => $lignes,
            'total' => ['mois' => array_values($total), 'total' => self::somme($total)],
            'a_confirmer' => ['mois' => array_values($aConfirmer), 'total' => self::somme($aConfirmer)],
            'hors_srot' => $series($this->repository->parStatutMotifEtMois($annee, Operation::HORS_SROT)),
        ];
    }

    /**
     * Règlements d'une cellule : ?mois=…&code=…[&disponibilite=…] (retenus) ou ?mois=…&motif=… (hors SROT).
     *
     * @param array<string, mixed> $requete
     *
     * @return array<string, mixed>
     */
    public function detail(PlageDates $plage, array $requete): array
    {
        [$annee] = self::periode($plage);
        $mois = filter_var($requete['mois'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1, 'max_range' => 12]]);
        if (!is_int($mois)) {
            throw new DonneesInvalidesException('Choisissez un mois de 1 à 12.');
        }
        $code = self::texte($requete['code'] ?? null);
        $motif = array_key_exists('motif', $requete) ? trim((string) $requete['motif']) : null;
        if ($code === null && $motif === null) {
            throw new DonneesInvalidesException('Choisissez une ligne SROT ou un motif hors SROT.');
        }
        [$page, $parPage] = self::pagination($requete);
        $filtres = $code !== null
            ? ['statut' => Operation::RETENU, 'code' => $code, 'disponibilite' => self::texte($requete['disponibilite'] ?? null)]
            : ['statut' => Operation::HORS_SROT, 'motif' => $motif];

        return $this->page($this->repository->paginerLignes($annee, $mois, $filtres, $page, $parPage), $page, $parPage) + [
            'mois' => $mois,
            'libelle_mois' => self::MOIS[$mois],
            'code' => $code,
            'motif' => $code === null ? $motif : null,
        ];
    }

    /**
     * Préfixes des n° d'AD, rapprochement avec la situation DC, montants par titre, autres vérifications.
     *
     * @return array<string, mixed>
     */
    public function controles(PlageDates $plage): array
    {
        [$annee, $mois] = self::periode($plage);
        $prefixeAd = $this->exercices->findByAnnee($annee)?->getPrefixeAd();

        return [
            'exercice' => $annee,
            'mois' => $mois,
            'libelle_mois' => self::MOIS[$mois],
            'prefixe_ad' => $prefixeAd,
            'prefixes' => array_map(fn (array $p): array => $p + [
                'libelle' => $p['prefixe'] ?? sprintf('n° non conforme (pas %d chiffres)', Regles::CHIFFRES_AD),
                'libelle_exercice' => Ligne::EXERCICES[$p['exercice']] ?? $p['exercice'],
            ], $this->repository->prefixes($annee, $mois)),
            'rapprochement_dc' => $this->rapprochementDc($annee, $mois),
            'par_titre' => $this->parTitre($annee, 1, $mois),
            'cles_en_double' => $this->repository->clesEnDouble($annee, $mois),
            'natures_illisibles' => $this->repository->naturesIllisibles($annee, $mois),
            'decisions_sans_objet' => $this->repository->decisionsSansObjet($annee),
            'fleche_etranger' => $this->repository->flecheEtranger($annee, self::SOURCE_FLECHAGE),
        ];
    }

    /**
     * Mois calculés de l'exercice (pour l'état de la chaîne dans l'exécution).
     *
     * @return list<int>
     */
    public function moisCalcules(int $annee): array
    {
        return $this->repository->trouverExecution($annee)?->moisCalcules() ?? [];
    }

    /**
     * Bloc « crédits délégués » de l'exécution budgétaire, de janvier au mois de la période : règlements
     * retenus et à confirmer (à leur proposition), exercice courant (ex) ou arriéré (ant), par titre.
     *
     * @return array{ex: string, ant: string, par_titre: array<string, array{ex: string, ant: string}>}
     */
    public function blocExecution(int $annee, int $mois): array
    {
        return Calcul::blocExecution(array_map(
            static fn (array $l): array => ['statut' => $l['statut'], 'exercice' => $l['exercice'], 'titre' => $l['titre'], 'montant' => $l['montant']],
            $this->repository->parStatutExerciceTitre($annee, 1, $mois),
        ));
    }

    // ------------------------------------------------------------------
    // Actions (chef SOF)
    // ------------------------------------------------------------------

    /**
     * Calcule (ou relance) le mois : lecture du lot, classement, lignes du mois, report SROT.
     *
     * @return array<string, mixed>
     */
    public function calculer(PlageDates $plage): array
    {
        [$annee, $mois] = self::periode($plage);
        $verrou = $this->verrous->createLock(self::VERROU.'_'.$annee, 600.0);
        $verrou->acquire(true);
        try {
            $execution = $this->repository->trouverExecution($annee) ?? new Execution($annee);
            $this->exigerMoisOuvert($execution, $mois);
            [$lot, $couvre] = $this->lotDuMois($annee, $mois);
            if ($lot === null || !$couvre) {
                throw new ConflitMetierException($this->messageSourceManquante($lot, $annee, $mois));
            }
            $prefixeAd = $this->exercices->findByAnnee($annee)?->getPrefixeAd()
                ?? throw new DonneesInvalidesException(sprintf('L’exercice %d n’existe pas : son préfixe d’AD est inconnu.', $annee));
            $periodeId = $this->repository->periodeId($annee, $mois)
                ?? throw new DonneesInvalidesException(sprintf('Aucune période SROT pour %s %d : créez-la d’abord.', self::MOIS[$mois], $annee));

            $lignes = $this->classerLot($lot['id'], $annee, $mois, $prefixeAd);
            $ecarts = $this->repository->transaction(function () use ($annee, $mois, $lignes, $periodeId): array {
                $this->repository->remplacerLignes($annee, $mois, $lignes);

                return $this->reporter($annee, $mois, $periodeId);
            });
            $this->rdModelCumulService->recalculerAuto($annee);

            $bilan = [
                'mois' => $mois,
                'calcule_le' => (new \DateTimeImmutable())->format(\DATE_ATOM),
                'calcule_par' => $this->nomActeur(),
                'lot_id' => $lot['id'],
                'lot_date_fin' => $lot['date_fin'],
                'prefixe_ad' => $prefixeAd,
                'lignes' => count($lignes),
                'sans_date' => $this->repository->nbSansDate($lot['id']),
                'totaux' => $this->totaux($annee, $mois),
                'ecarts_report' => $ecarts,
            ];
            $execution->enregistrerCalcul($mois, $bilan);
            $this->repository->enregistrer($execution);
            $this->journaliser('CALCULER', 'cdel_execution', sprintf('%d-%02d', $annee, $mois), null, $bilan);

            return $bilan;
        } finally {
            $verrou->release();
        }
    }

    /**
     * Exercice choisi pour des règlements dont le n° d'AD n'est pas conforme (confirmation de la
     * proposition, ou l'autre exercice). Gardé à la relance, par la clé du règlement.
     *
     * @param array<string, mixed> $donnees ids (liste), exercice (COURANT ou ARRIERE), commentaire (facultatif)
     *
     * @return array{nombre: int, message: string}
     */
    public function decider(PlageDates $plage, array $donnees): array
    {
        [$annee] = self::periode($plage);
        $ids = array_values(array_unique(array_filter(array_map('intval', (array) ($donnees['ids'] ?? [])), static fn (int $i): bool => $i > 0)));
        $exercice = strtoupper(trim((string) ($donnees['exercice'] ?? '')));
        $commentaire = trim((string) ($donnees['commentaire'] ?? ''));
        $erreurs = [];
        if ($ids === []) {
            $erreurs['ids'] = 'Choisissez au moins une ligne à confirmer.';
        }
        if (!isset(Ligne::EXERCICES[$exercice])) {
            $erreurs['exercice'] = 'Choisissez l’exercice : courant ou arriéré.';
        }
        if (mb_strlen($commentaire) > 500) {
            $erreurs['commentaire'] = 'Le commentaire ne doit pas dépasser 500 caractères.';
        }
        if ($erreurs !== []) {
            throw DonneesInvalidesException::pourChamps($erreurs);
        }

        $lignes = $this->repository->lignesParIds($ids);
        if (count($lignes) !== count($ids)) {
            throw new DonneesInvalidesException('Un règlement choisi est introuvable.');
        }
        $execution = $this->repository->trouverExecution($annee);
        foreach ($lignes as $l) {
            if ((int) $l['exercice_annee'] !== $annee) {
                throw new DonneesInvalidesException('Un règlement choisi n’est pas de cet exercice.');
            }
            $this->exigerMoisOuvert($execution, (int) $l['mois']);
            if (!\in_array($l['source_exercice'], [Regles::SOURCE_NON_CONFORME, Calcul::SOURCE_DECISION], true)) {
                throw new ConflitMetierException(sprintf('Le règlement %s a un n° d’AD conforme : il n’attend pas de confirmation.', $l['numero_reglement'] ?? $l['id']));
            }
        }

        $regles = $this->referentiel->lignes();
        $moisTouches = [];
        $this->repository->transaction(function () use ($lignes, $annee, $exercice, $commentaire, $regles, &$moisTouches): void {
            foreach ($lignes as $l) {
                $decision = $this->em->getRepository(DecisionCreditDelegue::class)->findOneBy(['exerciceAnnee' => $annee, 'cle' => $l['cle']])
                    ?? new DecisionCreditDelegue($annee, (string) $l['cle']);
                $decision->decider($exercice, $commentaire, $this->nomActeur());
                $this->repository->enregistrer($decision);
                $c = Calcul::classer($l['disponibilite'], ['exercice' => Regles::PROPOSITION_AD_NON_CONFORME, 'source' => Regles::SOURCE_NON_CONFORME], $regles, ['id' => (int) $decision->getId(), 'exercice' => $exercice]);
                $this->repository->classerLigne((int) $l['id'], $c['statut'], $c['exercice'], $c['source_exercice'], $c['code_srot'], $c['motif'], $c['decision_id']);
                $moisTouches[(int) $l['mois']] = true;
            }
            foreach (array_keys($moisTouches) as $m) {
                $this->reporterSiPeriode($annee, $m);
            }
        });
        $this->rdModelCumulService->recalculerAuto($annee);
        $this->journaliser('DECIDER', 'cdel_decision', (string) $annee, null, ['exercice' => $exercice, 'commentaire' => $commentaire, 'nombre' => count($lignes), 'cles' => array_column($lignes, 'cle')]);

        return [
            'nombre' => count($lignes),
            'message' => sprintf('%d ligne%s classée%2$s en %s : la décision est gardée à la relance.', count($lignes), count($lignes) > 1 ? 's' : '', mb_strtolower(Ligne::EXERCICES[$exercice])),
        ];
    }

    /**
     * Retire la décision : le règlement redevient « À confirmer ».
     *
     * @return array<string, mixed>
     */
    public function annulerDecision(PlageDates $plage, int $id): array
    {
        [$annee] = self::periode($plage);
        $ligne = $this->repository->ligne($id);
        if ($ligne === null || (int) $ligne['exercice_annee'] !== $annee) {
            throw new DonneesInvalidesException('Ce règlement est introuvable pour cet exercice.');
        }
        $this->exigerMoisOuvert($this->repository->trouverExecution($annee), (int) $ligne['mois']);
        if ($ligne['decision_id'] === null) {
            throw new ConflitMetierException('Ce règlement n’a pas de décision.');
        }
        $decision = $this->em->find(DecisionCreditDelegue::class, (int) $ligne['decision_id']);
        if ($decision !== null) {
            $this->em->remove($decision);
            $this->em->flush();
        }
        $c = Calcul::classer($ligne['disponibilite'], ['exercice' => Regles::PROPOSITION_AD_NON_CONFORME, 'source' => Regles::SOURCE_NON_CONFORME], $this->referentiel->lignes(), null);
        $this->repository->transaction(function () use ($id, $c, $annee, $ligne): void {
            $this->repository->classerLigne($id, $c['statut'], $c['exercice'], $c['source_exercice'], $c['code_srot'], $c['motif'], null);
            $this->reporterSiPeriode($annee, (int) $ligne['mois']);
        });
        $this->rdModelCumulService->recalculerAuto($annee);
        $apres = $this->serialiserLigne((array) $this->repository->ligne($id));
        $this->journaliser('ANNULER_DECISION', 'cdel_ligne', (string) $ligne['cle'], null, $apres);

        return $apres;
    }

    /**
     * @return array<string, mixed>
     */
    public function cloturer(PlageDates $plage): array
    {
        [$annee, $mois] = self::periode($plage);
        $execution = $this->repository->trouverExecution($annee);
        if ($execution === null) {
            throw new ConflitMetierException('Aucun mois n’est calculé pour cet exercice : lancez le calcul d’abord.');
        }
        $this->exigerMoisOuvert($execution, $mois);
        $refus = $this->refusCloture($annee, $mois, $execution);
        if ($refus !== []) {
            throw new ConflitMetierException('Clôture impossible. '.implode(' ', $refus));
        }
        $execution->cloturer($mois, $this->nomActeur(), new \DateTimeImmutable());
        $this->repository->enregistrer($execution);
        $this->journaliser('CLOTURER', 'cdel_execution', (string) $annee, null, ['mois_cloture' => $mois]);

        return $this->synthese($plage);
    }

    // ------------------------------------------------------------------
    // Calcul
    // ------------------------------------------------------------------

    /**
     * @return list<array<string, mixed>>
     */
    private function classerLot(int $lotId, int $annee, int $mois, int $prefixeAd): array
    {
        $decisions = $this->repository->decisions($annee);
        $regles = $this->referentiel->lignes();
        $exceptions = [];
        foreach ($this->referentiel->exceptions() as $e) {
            $exceptions[$e->getNumeroAd()] = $e->getExercice();
        }
        $grille = $this->avances->grille();
        $titres = [];
        $lignes = [];
        foreach ($this->repository->lignesLotDuMois($lotId, $annee, $mois) as $l) {
            $date = $l['d_cpta'] !== null ? substr((string) $l['d_cpta'], 0, 10) : null;
            $nature = Calcul::nature($l['c_ref2']);
            // Titre : grille du référentiel « Avances au budget », en mode crédit délégué ; nature illisible : 0.
            $titres[$nature ?? -1] ??= $nature === null ? 0 : TableAvancesCalcul::titre($nature, $grille, creditDelegue: true);
            $cle = Calcul::cle($l['c_pca'], $date, $l['n_regl'], $l['n_lig_r']);
            $c = Calcul::classer($l['c_nop'], Regles::exercice($l['c_ref1'], $prefixeAd, $exceptions), $regles, $decisions[$cle] ?? null);
            $lignes[] = $c + [
                'exercice_annee' => $annee,
                'mois' => $mois,
                'lot_id' => $lotId,
                'ig_operation_id' => (int) $l['id'],
                'cle' => mb_substr($cle, 0, 80),
                'date_comptable' => $date,
                'poste' => self::texte($l['c_pca']),
                'numero_reglement' => self::texte($l['n_regl']),
                'numero_ligne' => $l['n_lig_r'] !== null ? (int) $l['n_lig_r'] : null,
                'numero_ad' => self::texte($l['c_ref1']),
                'reference' => self::texte($l['c_ref2']),
                'nature' => $nature,
                'titre' => $titres[$nature ?? -1],
                'disponibilite' => self::texte($l['c_nop']) !== null ? strtoupper((string) self::texte($l['c_nop'])) : null,
                'beneficiaire' => self::texte($l['l_np']),
                'montant' => bcadd((string) ($l['m_regl'] ?? '0'), '0', 2),
            ];
        }

        return $lignes;
    }

    /**
     * @return list<array{code: string, avant: string, apres: string, ecart: string}>
     */
    private function reporter(int $annee, int $mois, int $periodeId): array
    {
        $avant = $this->repository->flecheDuMois($annee, $mois, self::SOURCE_FLECHAGE);
        $report = $this->repository->reportDuMois($annee, $mois);
        $this->repository->remplacerFlechageMois($annee, $mois, self::SOURCE_FLECHAGE, $periodeId, SensMontantCompte::DEPENSE->value, $report);

        return Calcul::ecarts($avant, $report);
    }

    private function reporterSiPeriode(int $annee, int $mois): void
    {
        $periodeId = $this->repository->periodeId($annee, $mois);
        if ($periodeId !== null) {
            $this->reporter($annee, $mois, $periodeId);
        }
    }

    /**
     * Rapprochement des crédits courants avec la situation DC (montant réglé M_REGL, par n° d'AD), lue
     * dans le dernier fichier CDEL déposé (Imports › Extractions DC). Pour information : les deux
     * sources n'ont pas la même date.
     *
     * @return array<string, mixed>
     */
    private function rapprochementDc(int $annee, int $mois): array
    {
        $ig = $this->repository->courantParAd($annee, $mois);
        $fichier = $this->depots->fichiersDeposes(self::PRESET_DC)[0] ?? null;
        if ($fichier === null) {
            return ['depot' => null, 'nb_ad_ig' => count($ig), 'message' => 'Aucune situation des crédits délégués déposée : déposez le fichier CDEL (Imports › Extractions DC) pour ce contrôle.'];
        }
        try {
            $lignes = $this->lecteurExcel->lireComplet($fichier['fichier_path'], $this->formats->formatPourSource(self::PRESET_DC));
        } catch (\Throwable $e) {
            return ['depot' => null, 'nb_ad_ig' => count($ig), 'message' => 'Situation DC illisible : '.$e->getMessage()];
        }
        $dc = [];
        foreach ($lignes as $l) {
            $ad = trim((string) ($l['N_AD'] ?? ''));
            $exercice = trim((string) ($l['AAGEST'] ?? ''));
            if ($ad === '' || ($exercice !== '' && (int) $exercice !== $annee)) {
                continue;
            }
            $dc[$ad] = bcadd($dc[$ad] ?? '0.00', LigneImportUtilitaire::montant($l['M_REGL'] ?? '0'), 2);
        }

        $communs = array_intersect_key($ig, $dc);
        $ecarts = [];
        $totalIg = '0.00';
        $totalDc = '0.00';
        foreach ($communs as $ad => $montantIg) {
            $totalIg = bcadd($totalIg, $montantIg, 2);
            $totalDc = bcadd($totalDc, $dc[$ad], 2);
            $ecart = bcsub($dc[$ad], $montantIg, 2);
            if (bccomp($ecart, '0', 2) !== 0) {
                $ecarts[] = ['numero_ad' => (string) $ad, 'ig' => $montantIg, 'dc' => $dc[$ad], 'ecart' => $ecart];
            }
        }
        usort($ecarts, static fn (array $a, array $b): int => bccomp(ltrim($b['ecart'], '-'), ltrim($a['ecart'], '-'), 2));

        return [
            'depot' => ['fichier_nom' => $fichier['fichier_nom'], 'depose_le' => $fichier['depose_le'], 'fin' => $fichier['fin']],
            'nb_ad_ig' => count($ig),
            'total_ig' => self::somme($ig),
            'nb_ad_communs' => count($communs),
            'nb_ad_ig_absents_dc' => count($ig) - count($communs),
            'total_ig_communs' => $totalIg,
            'total_dc_communs' => $totalDc,
            'ecart' => bcsub($totalDc, $totalIg, 2),
            'nb_ecarts' => count($ecarts),
            'ecarts' => array_slice($ecarts, 0, self::ECARTS_MONTRES),
            'message' => null,
        ];
    }

    // ------------------------------------------------------------------
    // Outils
    // ------------------------------------------------------------------

    /**
     * @return array{0: array<string, mixed>|null, 1: bool}
     */
    private function lotDuMois(int $annee, int $mois): array
    {
        $lots = $this->repository->lotsActifs($annee);
        foreach ($lots as $lot) {
            if (Calcul::lotCouvre($lot['date_fin'], $annee, $mois)) {
                return [$lot, true];
            }
        }

        return [$lots[0] ?? null, false];
    }

    /**
     * @param array<string, mixed>|null $lot
     */
    private function messageSourceManquante(?array $lot, int $annee, int $mois): string
    {
        return $lot === null
            ? sprintf('Source manquante : aucun lot de crédits délégués (IG 4742) pour %d. Importez le fichier ou lancez l’extraction (Imports › Extractions IG).', $annee)
            : sprintf('Source manquante : le lot IG s’arrête au %s, avant la fin de %s. Importez un fichier plus récent ou relancez l’extraction (Imports › Extractions IG).', self::dateFr($lot['date_fin']), self::MOIS[$mois]);
    }

    /**
     * @return list<string>
     */
    private function refusCloture(int $annee, int $mois, ?Execution $execution): array
    {
        $refus = [];
        for ($m = ($execution?->getMoisCloture() ?? 0) + 1; $m <= $mois; ++$m) {
            $calcul = $execution?->calculDuMois($m);
            $totaux = $this->totaux($annee, $m);
            $conservation = $calcul !== null ? Calcul::conservation($this->repository->totalLotDuMois((int) $calcul['lot_id'], $annee, $m), $totaux) : ['ok' => false, 'ecart' => '0.00'];
            foreach (Calcul::refusCloture($calcul !== null, $calcul !== null && Calcul::lotCouvre($calcul['lot_date_fin'] ?? null, $annee, $m), $totaux[Operation::A_CONFIRMER]['nb'], $conservation) as $r) {
                $refus[] = sprintf('%s : %s', ucfirst(self::MOIS[$m]), $r);
            }
        }

        return $refus;
    }

    /**
     * @param array<string, mixed>|null                     $lot
     * @param array<string, mixed>|null                     $calcul
     * @param array<string, array{nb: int, montant: string}> $totaux
     * @param array<string, mixed>|null                     $conservation
     *
     * @return list<array{niveau: string, code: string, message: string}>
     */
    private function alertes(int $annee, int $mois, ?array $lot, bool $couvre, ?array $calcul, array $totaux, ?array $conservation): array
    {
        $alertes = [];
        if (!$couvre) {
            $alertes[] = ['niveau' => 'BLOQUANT', 'code' => 'SOURCE_MANQUANTE', 'message' => $this->messageSourceManquante($lot, $annee, $mois)];
        }
        if ($calcul === null) {
            if ($couvre) {
                $alertes[] = ['niveau' => 'INFO', 'code' => 'A_CALCULER', 'message' => 'Le mois n’est pas encore calculé.'];
            }

            return $alertes;
        }
        if ($couvre && $lot !== null && (int) $calcul['lot_id'] !== $lot['id']) {
            $alertes[] = ['niveau' => 'INFO', 'code' => 'LOT_PLUS_RECENT', 'message' => 'Un lot plus récent a été importé depuis le calcul : relancez le calcul.'];
        }
        $nb = $totaux[Operation::A_CONFIRMER]['nb'];
        if ($nb > 0) {
            $alertes[] = ['niveau' => 'BLOQUANT', 'code' => 'A_CONFIRMER', 'message' => sprintf('%d ligne%s à confirmer (n° d’AD non conforme, %s proposé) : confirmez ou choisissez l’autre exercice.', $nb, $nb > 1 ? 's' : '', mb_strtolower(Ligne::EXERCICES[Regles::PROPOSITION_AD_NON_CONFORME]))];
        }
        if ($conservation !== null && !$conservation['ok']) {
            $alertes[] = ['niveau' => 'BLOQUANT', 'code' => 'CONSERVATION', 'message' => sprintf('Conservation fausse (écart de %s) : relancez le calcul.', $conservation['ecart'])];
        }
        $illisibles = $this->repository->naturesIllisibles($annee, $mois);
        if ($illisibles['nb'] > 0) {
            $alertes[] = ['niveau' => 'INFO', 'code' => 'NATURE_ILLISIBLE', 'message' => sprintf('%d règlement%s sans nature lisible (titre 0) : rien pour la SROT, à vérifier pour l’exécution budgétaire.', $illisibles['nb'], $illisibles['nb'] > 1 ? 's' : '')];
        }
        $cles = $this->repository->clesEnDouble($annee, $mois);
        if ($cles !== []) {
            $alertes[] = ['niveau' => 'INFO', 'code' => 'CLES_EN_DOUBLE', 'message' => sprintf('%d clé%s poste + date + n° de règlement + ligne en double : vérifiez le lot (Contrôles).', count($cles), count($cles) > 1 ? 's' : '')];
        }
        if (($calcul['sans_date'] ?? 0) > 0) {
            $alertes[] = ['niveau' => 'INFO', 'code' => 'SANS_DATE', 'message' => sprintf('%d règlement%s du lot sans date comptable : ils ne sont dans aucun mois.', $calcul['sans_date'], $calcul['sans_date'] > 1 ? 's' : '')];
        }

        return $alertes;
    }

    /**
     * @return array<string, array{nb: int, montant: string}>
     */
    private function totaux(int $annee, int $mois): array
    {
        return $this->repository->totauxDuMois($annee, $mois) + Calcul::totaux([]);
    }

    private function exigerMoisOuvert(?Execution $execution, int $mois): void
    {
        if ($execution !== null && $mois <= $execution->getMoisCloture()) {
            throw new ConflitMetierException(sprintf('%s est clôturé : il ne se recalcule plus et ses décisions ne changent plus.', ucfirst(self::MOIS[$mois])));
        }
    }

    /**
     * Montants retenus et à confirmer (à leur proposition) par exercice et par titre, des mois $min à
     * $max : le périmètre du bloc de l'exécution budgétaire.
     *
     * @return list<array{exercice: array{code: string, libelle: string}, titre: int, libelle_titre: string, nb: int, montant: string}>
     */
    private function parTitre(int $annee, int $min, int $max): array
    {
        $parTitre = [];
        foreach ($this->repository->parStatutExerciceTitre($annee, $min, $max) as $l) {
            if ($l['statut'] === Operation::HORS_SROT) {
                continue;
            }
            $cle = $l['exercice'].'|'.$l['titre'];
            $parTitre[$cle] ??= ['exercice' => ['code' => $l['exercice'], 'libelle' => Ligne::EXERCICES[$l['exercice']] ?? $l['exercice']], 'titre' => $l['titre'], 'libelle_titre' => $this->libelleTitre($l['titre']), 'nb' => 0, 'montant' => '0.00'];
            $parTitre[$cle]['nb'] += $l['nb'];
            $parTitre[$cle]['montant'] = bcadd($parTitre[$cle]['montant'], $l['montant'], 2);
        }

        return array_values($parTitre);
    }

    private function libelleTitre(int $titre): string
    {
        return $titre === 0 ? 'Inconnu' : ExecutionDepensesCatalogue::libelleTitre((string) $titre);
    }

    /**
     * @param array<string, mixed> $lot
     *
     * @return array<string, mixed>
     */
    private function serialiserLot(array $lot, bool $couvre): array
    {
        return $lot + [
            'origine' => $lot['mode'] === 'oracle' ? 'Extraction Oracle' : ($lot['fichier_nom'] !== null ? 'Fichier '.$lot['fichier_nom'] : 'Fichier'),
            'couvre_le_mois' => $couvre,
        ];
    }

    /**
     * @param array<string, mixed> $l
     *
     * @return array<string, mixed>
     */
    private function serialiserLigne(array $l): array
    {
        static $libelles = null;
        $libelles ??= LignesSrotNomenclature::libelles(LignesSrotNomenclature::DEPENSES, '');
        $code = $l['code_srot'] !== null ? (string) $l['code_srot'] : null;
        $titre = (int) $l['titre'];

        return [
            'id' => (int) $l['id'],
            'mois' => (int) $l['mois'],
            'date' => $l['date_comptable'] !== null ? substr((string) $l['date_comptable'], 0, 10) : null,
            'poste' => $l['poste'],
            'numero_reglement' => $l['numero_reglement'],
            'numero_ad' => $l['numero_ad'],
            'ad_conforme' => Regles::adConforme($l['numero_ad']),
            'exercice' => ['code' => (string) $l['exercice'], 'libelle' => Ligne::EXERCICES[(string) $l['exercice']] ?? (string) $l['exercice']],
            'source_exercice' => (string) $l['source_exercice'],
            'reference' => $l['reference'],
            'nature' => $l['nature'] !== null ? (int) $l['nature'] : null,
            'titre' => ['code' => $titre, 'libelle' => $this->libelleTitre($titre)],
            'disponibilite' => $l['disponibilite'],
            'beneficiaire' => $l['beneficiaire'],
            'montant' => bcadd((string) $l['montant'], '0', 2),
            'statut' => ['code' => (string) $l['statut'], 'libelle' => Operation::STATUTS[(string) $l['statut']] ?? (string) $l['statut']],
            'code_srot' => $code,
            'libelle_srot' => $code !== null ? ($libelles[$code] ?? null) : null,
            'motif' => $l['motif'],
            'decision' => $l['decision_id'] !== null,
        ];
    }

    /**
     * @param array{items: list<array<string, mixed>>, total: int, montant: string} $resultat
     *
     * @return array<string, mixed>
     */
    private function page(array $resultat, int $page, int $parPage): array
    {
        return [
            'items' => array_map(fn (array $l): array => $this->serialiserLigne($l), $resultat['items']),
            'total' => $resultat['total'],
            'montant' => $resultat['montant'],
            'page' => $page,
            'par_page' => $parPage,
            'pages' => max(1, (int) ceil($resultat['total'] / $parPage)),
        ];
    }

    /**
     * @param array<string, mixed> $requete
     *
     * @return array{0: int, 1: int}
     */
    private static function pagination(array $requete): array
    {
        $page = filter_var($requete['page'] ?? null, FILTER_VALIDATE_INT);
        $parPage = filter_var($requete['par_page'] ?? null, FILTER_VALIDATE_INT);

        return [is_int($page) && $page > 0 ? $page : 1, in_array($parPage, self::PAR_PAGE_AUTORISES, true) ? $parPage : self::PAR_PAGE_DEFAUT];
    }

    /**
     * @return array{0: int, 1: int}
     */
    private static function periode(PlageDates $plage): array
    {
        return [(int) $plage->fin->format('Y'), (int) $plage->fin->format('n')];
    }

    /**
     * @param iterable<mixed> $montants
     */
    private static function somme(iterable $montants): string
    {
        $total = '0.00';
        foreach ($montants as $m) {
            $total = bcadd($total, (string) $m, 2);
        }

        return $total;
    }

    private static function texte(mixed $valeur): ?string
    {
        $t = trim((string) ($valeur ?? ''));

        return $t === '' ? null : $t;
    }

    private static function dateFr(?string $iso): string
    {
        return $iso === null || strlen($iso) < 10 ? '—' : sprintf('%s/%s/%s', substr($iso, 8, 2), substr($iso, 5, 2), substr($iso, 0, 4));
    }

    /**
     * @param array<string, mixed>|null $avant
     * @param array<string, mixed>|null $apres
     */
    private function journaliser(string $action, string $objet, string $cle, ?array $avant, ?array $apres): void
    {
        $this->journalAuditService->enregistrer($action, $objet, mb_substr($cle, 0, 128), $this->acteur(), $avant, $apres);
    }

    private function acteur(): ?Utilisateur
    {
        $u = $this->security->getUser();

        return $u instanceof Utilisateur ? $u : null;
    }

    private function nomActeur(): ?string
    {
        $u = $this->acteur();

        return $u !== null ? trim($u->getPrenom().' '.$u->getNom()) : null;
    }
}
