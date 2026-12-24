<?php

declare(strict_types=1);

namespace App\Module\ServiceOperationsFinancieres\Depenses\Avances\Service;

use App\Module\ServiceOperationsFinancieres\Commun\Audit\JournalAuditService;
use App\Module\ServiceOperationsFinancieres\Commun\Support\PlageDates;
use App\Module\ServiceOperationsFinancieres\Depenses\Avances\Repository\TraitementAvancesRepository as Repository;
use App\Module\ServiceOperationsFinancieres\Depenses\Avances\Support\TraitementAvancesCalcul as Calcul;
use App\Module\ServiceOperationsFinancieres\Entite\Depenses\DecisionAvance;
use App\Module\ServiceOperationsFinancieres\Entite\Depenses\ExecutionAvance as Execution;
use App\Module\ServiceOperationsFinancieres\Entite\Depenses\OperationAvance as Operation;
use App\Module\ServiceOperationsFinancieres\Entite\Referentiel\NatureAvance as Nature;
use App\Module\ServiceOperationsFinancieres\Enum\DomaineFlechage;
use App\Module\ServiceOperationsFinancieres\Enum\SensMontantCompte;
use App\Module\ServiceOperationsFinancieres\Imports\Service\IgAvancesBudgetService;
use App\Module\ServiceOperationsFinancieres\Referentiels\Repository\ReferentielAvancesBudgetRepository;
use App\Module\ServiceOperationsFinancieres\Referentiels\Repository\ReferentielReglementsRepository;
use App\Module\ServiceOperationsFinancieres\Referentiels\Service\FlechageDeterministeService;
use App\Module\ServiceOperationsFinancieres\Referentiels\Service\ReferentielAvancesBudgetService as Referentiel;
use App\Module\ServiceOperationsFinancieres\Referentiels\Support\LignesSrotNomenclature;
use App\Module\ServiceOperationsFinancieres\Referentiels\Support\TableAvancesCalcul as Regles;
use App\Module\ServiceOperationsFinancieres\Srot\Service\RdModelCumulService;
use App\Shared\Entite\Utilisateur;
use App\Shared\Exception\ConflitMetierException;
use App\Shared\Exception\DonneesInvalidesException;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\SecurityBundle\Security;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\Lock\LockFactory;

/**
 * Chaîne « Avances au budget » d'un mois : réunit les deux lots IG (4701-5 État, 4706-1 postes
 * comptables ; un lot vide est présent), classe chaque règlement (exercice de l'avance par les 2
 * derniers chiffres du compte, nature à 2 chiffres par le référentiel, nature à 6 chiffres par les
 * règles des règlements), garde les décisions de l'agent, vérifie la conservation et reporte dans la
 * SROT la part des avances (source dep_auto_avances seulement). Fournit aussi le bloc avances de
 * l'exécution budgétaire, par titre budgétaire. La date de fin de la topbar donne l'exercice et le mois.
 */
final class TraitementAvancesService
{
    /** Source des lignes fléchées de la chaîne. */
    public const SOURCE_FLECHAGE = 'dep_auto_avances';

    public const PAR_PAGE_AUTORISES = [10, 25, 50, 100];
    public const PAR_PAGE_DEFAUT = 25;

    private const VERROU = 'sof_avances_traitement';
    private const MOIS = ['', 'janvier', 'février', 'mars', 'avril', 'mai', 'juin', 'juillet', 'août', 'septembre', 'octobre', 'novembre', 'décembre'];
    private const COMMENTAIRE_MAX = 500;
    private const MOTIF_MAX = 120;

    /** Explication d'un motif hors SROT connu (motifs des référentiels). */
    private const EXPLICATIONS = [
        'Opération d’ordre' => 'Disponibilité autre que numéraire ou bancaire.',
        'Solde courante' => 'Payée sur avance, comptée par les dépenses manuelles (ligne N).',
        'Solde ou main-d’œuvre de l’exercice (dépenses manuelles)' => 'Natures 31, 33, 41, 42, 44 de l’exercice : comptées par les dépenses manuelles.',
        'Nature absente' => 'Pas de nature dans le lot : aucune règle ne s’applique. L’agent peut reclasser une ligne.',
        'Titre inconnu' => 'Nature à 6 chiffres sans titre budgétaire.',
    ];

    public function __construct(
        private readonly Repository $repository,
        private readonly ReferentielAvancesBudgetRepository $referentiel,
        private readonly ReferentielReglementsRepository $reglements,
        private readonly FlechageDeterministeService $flechage,
        private readonly IgAvancesBudgetService $imports,
        private readonly RdModelCumulService $rdModelCumulService,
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
        $lots = $this->lotsDuMois($annee, $mois);
        $couvrent = self::lotsCouvrent($lots);
        $calcul = $execution?->calculDuMois($mois);
        $totaux = $this->totaux($annee, $mois);
        $conservation = $calcul !== null ? Calcul::conservation($this->repository->totalLotsDuMois(array_map('intval', (array) ($calcul['lot_ids'] ?? [])), $annee, $mois), $totaux) : null;
        $moisClos = $mois <= ($execution?->getMoisCloture() ?? 0);
        $refus = $moisClos ? [] : $this->refusCloture($annee, $mois, $execution);
        $idsActuels = array_values(array_filter(array_map(static fn (array $l): ?int => $l['lot']['id'] ?? null, $lots)));
        sort($idsActuels);
        $idsCalcul = array_map('intval', (array) ($calcul['lot_ids'] ?? []));
        sort($idsCalcul);
        $libelles = LignesSrotNomenclature::libelles(LignesSrotNomenclature::DEPENSES, '');
        $suivi = $this->repository->decisionsEtSansNature($annee, $mois);

        return [
            'exercice' => $annee,
            'mois' => $mois,
            'libelle_mois' => self::MOIS[$mois],
            'lots' => array_map(fn (array $l): array => [
                'compte' => $l['compte'],
                'prefixe' => $l['prefixe'],
                'source' => $l['source'],
                'lot' => $l['lot'] !== null ? $this->serialiserLot($l['lot']) : null,
                'couvre_le_mois' => $l['couvre'],
            ], $lots),
            'source_manquante' => !$couvrent,
            'execution' => [
                'mois_cloture' => $execution?->getMoisCloture() ?? 0,
                'cloture_le' => $execution?->getClotureLe()?->format(\DATE_ATOM),
                'cloture_par' => $execution?->getCloturePar(),
            ],
            'mois_clos' => $moisClos,
            'calcul' => $calcul,
            'a_recalculer' => $calcul !== null && $couvrent && $idsActuels !== $idsCalcul,
            'cartes' => array_map(
                static fn (string $statut, array $t): array => ['statut' => $statut, 'libelle' => Operation::STATUTS[$statut]] + $t,
                array_keys($totaux),
                $totaux,
            ),
            'par_ligne' => array_map(
                static fn (string $code, string $montant): array => ['code' => $code, 'libelle' => $libelles[$code] ?? $code, 'montant' => $montant],
                array_keys($report = $this->repository->reportDuMois($annee, $mois)),
                $report,
            ),
            'decisions' => $suivi['decisions'],
            'sans_nature' => $suivi['sans_nature'],
            'conservation' => $conservation,
            'alertes' => $this->alertes($annee, $mois, $lots, $couvrent, $calcul, $totaux, $conservation, $suivi),
            'cloture_possible' => !$moisClos && $refus === [],
            'refus_cloture' => $refus,
        ];
    }

    /**
     * Règlements du mois, paginés, avec filtres (statut, motif, compte, exercice, code, disponibilite, q).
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
            'exercice' => isset(Nature::EXERCICES[(string) ($requete['exercice'] ?? '')]) ? (string) $requete['exercice'] : null,
            'motif' => self::texte($requete['motif'] ?? null),
            'compte' => self::texte($requete['compte'] ?? null),
            'code' => self::texte($requete['code'] ?? null),
            'disponibilite' => self::texte($requete['disponibilite'] ?? null),
            'q' => self::texte($requete['q'] ?? null),
        ], $page, $parPage), $page, $parPage);
    }

    /**
     * Part des avances par ligne SROT et par mois, en deux blocs (avances antérieures, de l'exercice),
     * avec le hors SROT par motif et les lignes à classer.
     *
     * @return array<string, mixed>
     */
    public function etatSrot(PlageDates $plage): array
    {
        [$annee] = self::periode($plage);
        $execution = $this->repository->trouverExecution($annee);
        $retenu = $this->repository->retenuParExerciceCodeEtMois($annee);
        $libelles = LignesSrotNomenclature::libelles(LignesSrotNomenclature::DEPENSES, '');
        $vide = array_fill(1, 12, '0.00');

        $total = $vide;
        $blocs = [];
        foreach ([Nature::ANTERIEURE => 'Dépenses sur exercices antérieurs', Nature::EXERCICE => 'Dépenses sur exercice'] as $exercice => $titre) {
            $moisBloc = $vide;
            $lignes = [];
            $codes = $retenu[$exercice] ?? [];
            ksort($codes);
            foreach ($codes as $code => $parMois) {
                $moisLigne = $vide;
                foreach ($parMois as $m => $montant) {
                    $moisLigne[$m] = $montant;
                    $moisBloc[$m] = bcadd($moisBloc[$m], $montant, 2);
                    $total[$m] = bcadd($total[$m], $montant, 2);
                }
                $lignes[] = ['code' => (string) $code, 'libelle' => $libelles[$code] ?? (string) $code, 'mois' => array_values($moisLigne), 'total' => self::somme($moisLigne)];
            }
            $blocs[] = ['exercice' => ['code' => $exercice, 'libelle' => Nature::EXERCICES[$exercice]], 'titre' => $titre, 'lignes' => $lignes, 'mois' => array_values($moisBloc), 'total' => self::somme($moisBloc)];
        }

        $series = static function (array $parMotif) use ($vide): array {
            $out = [];
            foreach ($parMotif as $motif => $parMois) {
                $mois = $vide;
                foreach ($parMois as $m => $t) {
                    $mois[$m] = $t['montant'];
                }
                $out[] = ['motif' => (string) $motif, 'explication' => self::EXPLICATIONS[$motif] ?? null, 'mois' => array_values($mois), 'total' => self::somme($mois)];
            }
            usort($out, static fn (array $a, array $b): int => bccomp($b['total'], $a['total'], 2));

            return $out;
        };
        $aClasser = $vide;
        foreach ($this->repository->parStatutMotifEtMois($annee, Operation::A_CLASSER) as $parMois) {
            foreach ($parMois as $m => $t) {
                $aClasser[$m] = bcadd($aClasser[$m], $t['montant'], 2);
            }
        }

        return [
            'exercice' => $annee,
            'mois_calcules' => $execution?->moisCalcules() ?? [],
            'mois_cloture' => $execution?->getMoisCloture() ?? 0,
            'blocs' => $blocs,
            'total' => ['mois' => array_values($total), 'total' => self::somme($total)],
            'a_classer' => ['mois' => array_values($aClasser), 'total' => self::somme($aClasser)],
            'hors_srot' => $series($this->repository->parStatutMotifEtMois($annee, Operation::HORS_SROT)),
        ];
    }

    /**
     * Règlements d'une cellule : ?mois=…&code=…[&exercice=…] (retenus) ou ?mois=…&motif=… (hors SROT).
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
        $exercice = isset(Nature::EXERCICES[(string) ($requete['exercice'] ?? '')]) ? (string) $requete['exercice'] : null;
        $filtres = $code !== null
            ? ['statut' => Operation::RETENU, 'code' => $code, 'exercice' => $exercice]
            : ['statut' => Operation::HORS_SROT, 'motif' => $motif];

        return $this->page($this->repository->paginerLignes($annee, $mois, $filtres, $page, $parPage), $page, $parPage) + [
            'mois' => $mois,
            'libelle_mois' => self::MOIS[$mois],
            'code' => $code,
            'motif' => $code === null ? $motif : null,
        ];
    }

    /**
     * Hors SROT par motif, par compte, par titre budgétaire (janvier au mois), autres vérifications.
     *
     * @return array<string, mixed>
     */
    public function controles(PlageDates $plage): array
    {
        [$annee, $mois] = self::periode($plage);
        $parTitre = [];
        foreach ($this->repository->parStatutExerciceTitre($annee, 1, $mois) as $l) {
            if ($l['statut'] !== Operation::RETENU) {
                continue;
            }
            $t = $l['titre_budgetaire'];
            $parTitre[$t] ??= ['titre' => $t, 'libelle' => Referentiel::libelleTitre($t), 'ex' => '0.00', 'ant' => '0.00', 'total' => '0.00'];
            $cle = $l['exercice'] === Nature::EXERCICE ? 'ex' : 'ant';
            $parTitre[$t][$cle] = bcadd($parTitre[$t][$cle], $l['montant'], 2);
            $parTitre[$t]['total'] = bcadd($parTitre[$t]['total'], $l['montant'], 2);
        }
        ksort($parTitre);

        return [
            'exercice' => $annee,
            'mois' => $mois,
            'libelle_mois' => self::MOIS[$mois],
            'hors_srot' => array_map(
                static fn (string $motif, array $t): array => ['motif' => $motif, 'explication' => self::EXPLICATIONS[$motif] ?? null] + $t,
                array_keys($hors = $this->repository->horsSrotParMotif($annee, $mois)),
                $hors,
            ),
            'par_compte' => array_map(static fn (array $c): array => $c + ['libelle_exercice' => Nature::EXERCICES[$c['exercice']] ?? $c['exercice']], $this->repository->parCompte($annee, $mois)),
            'par_titre' => array_values($parTitre),
            'cles_en_double' => $this->repository->clesEnDouble($annee, $mois),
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
     * Bloc « avances » de l'exécution budgétaire, de janvier au mois de la période : règlements
     * retenus, avance de l'exercice (ex) ou antérieure (ant), par titre budgétaire.
     *
     * @return array{ex: string, ant: string, par_titre: array<string, array{ex: string, ant: string}>}
     */
    public function blocExecution(int $annee, int $mois): array
    {
        return Calcul::blocExecution($this->repository->parStatutExerciceTitre($annee, 1, $mois));
    }

    // ------------------------------------------------------------------
    // Actions (chef SOF)
    // ------------------------------------------------------------------

    /**
     * Calcule (ou relance) le mois : lecture des deux lots, classement, lignes du mois, report SROT.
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
            $lots = $this->lotsDuMois($annee, $mois);
            if (!self::lotsCouvrent($lots)) {
                throw new ConflitMetierException($this->messageSourceManquante($lots, $annee, $mois));
            }
            $periodeId = $this->repository->periodeId($annee, $mois)
                ?? throw new DonneesInvalidesException(sprintf('Aucune période SROT pour %s %d : créez-la d’abord.', self::MOIS[$mois], $annee));
            $ids = array_map(static fn (array $l): int => (int) $l['lot']['id'], $lots);
            sort($ids);

            $lignes = $this->classerLots($ids, $annee, $mois);
            $ecarts = $this->repository->transaction(function () use ($annee, $mois, $lignes, $periodeId): array {
                $this->repository->remplacerLignes($annee, $mois, $lignes);

                return $this->reporter($annee, $mois, $periodeId);
            });
            $this->rdModelCumulService->recalculerAuto($annee);

            $bilan = [
                'mois' => $mois,
                'calcule_le' => (new \DateTimeImmutable())->format(\DATE_ATOM),
                'calcule_par' => $this->nomActeur(),
                'lot_ids' => $ids,
                'lots' => array_map(static fn (array $l): array => ['source' => $l['source'], 'id' => (int) $l['lot']['id'], 'date_fin' => $l['lot']['date_fin'], 'nb_lignes' => (int) $l['lot']['nb_lignes']], $lots),
                'lignes' => count($lignes),
                'sans_date' => $this->repository->nbSansDate($ids),
                'totaux' => $this->totaux($annee, $mois),
                'ecarts_report' => $ecarts,
            ];
            $execution->enregistrerCalcul($mois, $bilan);
            $this->repository->enregistrer($execution);
            $this->journaliser('CALCULER', 'avance_execution', sprintf('%d-%02d', $annee, $mois), null, $bilan);

            return $bilan;
        } finally {
            $verrou->release();
        }
    }

    /**
     * Décision sur une ligne à classer ou sans nature : ligne SROT, ou hors SROT avec un motif ;
     * commentaire obligatoire. Gardée à la relance, par la clé du règlement.
     *
     * @param array<string, mixed> $donnees code_srot, motif_hors, commentaire
     *
     * @return array<string, mixed>
     */
    public function decider(PlageDates $plage, int $id, array $donnees): array
    {
        [$annee] = self::periode($plage);
        $ligne = $this->ligneDeLExercice($id, $annee);
        $this->exigerMoisOuvert($this->repository->trouverExecution($annee), (int) $ligne['mois']);
        $nature = $ligne['nature'] !== null ? (int) $ligne['nature'] : null;
        if (!Calcul::decidable((string) $ligne['statut'], $nature, (string) $ligne['source'])) {
            throw new ConflitMetierException('Seule une ligne à classer ou sans nature se décide : les autres suivent le référentiel.');
        }
        $code = mb_strtoupper(trim((string) ($donnees['code_srot'] ?? '')));
        $motif = trim((string) ($donnees['motif_hors'] ?? ''));
        $commentaire = trim((string) ($donnees['commentaire'] ?? ''));
        $erreurs = [];
        if ($code !== '' && !isset(LignesSrotNomenclature::libelles(LignesSrotNomenclature::DEPENSES, '')[$code])) {
            $erreurs['code_srot'] = sprintf('« %s » n’est pas une ligne SROT de dépenses (les agrégats sont refusés).', $code);
        }
        if ($code === '' && $motif === '') {
            $erreurs['motif_hors'] = 'Choisissez une ligne SROT, ou donnez le motif hors SROT.';
        } elseif ($code === '' && mb_strlen($motif) > self::MOTIF_MAX) {
            $erreurs['motif_hors'] = sprintf('Le motif ne doit pas dépasser %d caractères.', self::MOTIF_MAX);
        }
        if ($commentaire === '') {
            $erreurs['commentaire'] = 'Le commentaire est obligatoire.';
        } elseif (mb_strlen($commentaire) > self::COMMENTAIRE_MAX) {
            $erreurs['commentaire'] = sprintf('Le commentaire ne doit pas dépasser %d caractères.', self::COMMENTAIRE_MAX);
        }
        if ($erreurs !== []) {
            throw DonneesInvalidesException::pourChamps($erreurs);
        }

        $avant = $this->serialiserLigne($ligne);
        $this->repository->transaction(function () use ($ligne, $annee, $code, $motif, $commentaire, $nature): void {
            $decision = $this->em->getRepository(DecisionAvance::class)->findOneBy(['exerciceAnnee' => $annee, 'cle' => $ligne['cle']])
                ?? new DecisionAvance($annee, (string) $ligne['cle']);
            $decision->decider($code !== '' ? $code : null, $motif, $commentaire, $this->nomActeur());
            $this->repository->enregistrer($decision);
            $resultat = Calcul::appliquerDecision(['statut' => (string) $ligne['statut'], 'source' => (string) $ligne['source'], 'code_srot' => null, 'motif' => null, 'regle' => null], $nature, [
                'id' => (int) $decision->getId(), 'code_srot' => $decision->getCodeSrot(), 'motif_hors' => $decision->getMotifHors(),
            ]);
            $this->repository->classerLigne((int) $ligne['id'], $resultat, Regles::titreBudgetaire($resultat['code_srot'], (int) $ligne['titre'], $nature, $this->referentiel->naturesActives()));
            $this->reporterSiPeriode($annee, (int) $ligne['mois']);
        });
        $this->rdModelCumulService->recalculerAuto($annee);
        $apres = $this->serialiserLigne((array) $this->repository->ligne($id));
        $this->journaliser('DECIDER', 'avance_decision', (string) $ligne['cle'], $avant, $apres + ['commentaire' => $commentaire]);

        return $apres;
    }

    /**
     * Retire la décision : la ligne retrouve le résultat du référentiel.
     *
     * @return array<string, mixed>
     */
    public function annulerDecision(PlageDates $plage, int $id): array
    {
        [$annee] = self::periode($plage);
        $ligne = $this->ligneDeLExercice($id, $annee);
        $this->exigerMoisOuvert($this->repository->trouverExecution($annee), (int) $ligne['mois']);
        if ($ligne['decision_id'] === null) {
            throw new ConflitMetierException('Ce règlement n’a pas de décision.');
        }
        $decision = $this->em->find(DecisionAvance::class, (int) $ligne['decision_id']);
        if ($decision !== null) {
            $this->em->remove($decision);
            $this->em->flush();
        }
        $natures = $this->referentiel->naturesActives();
        $nature = $ligne['nature'] !== null ? (int) $ligne['nature'] : null;
        $memo = [];
        $date = $ligne['date_comptable'] !== null ? substr((string) $ligne['date_comptable'], 0, 10) : Calcul::finDuMois($annee, (int) $ligne['mois']);
        $reglements = Regles::estNatureCourte($nature) ? null : $this->regleReglements((string) $ligne['exercice'], (int) $ligne['titre'], (int) $nature, $date, $memo);
        $resultat = Calcul::classer($ligne['disponibilite'], $nature, (string) $ligne['exercice'], $natures, $reglements) + ['decision_id' => null];
        $this->repository->transaction(function () use ($id, $resultat, $ligne, $nature, $natures, $annee): void {
            $this->repository->classerLigne($id, $resultat, Regles::titreBudgetaire($resultat['code_srot'], (int) $ligne['titre'], $nature, $natures));
            $this->reporterSiPeriode($annee, (int) $ligne['mois']);
        });
        $this->rdModelCumulService->recalculerAuto($annee);
        $apres = $this->serialiserLigne((array) $this->repository->ligne($id));
        $this->journaliser('ANNULER_DECISION', 'avance_ligne', (string) $ligne['cle'], null, $apres);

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
        $this->journaliser('CLOTURER', 'avance_execution', (string) $annee, null, ['mois_cloture' => $mois]);

        return $this->synthese($plage);
    }

    // ------------------------------------------------------------------
    // Calcul
    // ------------------------------------------------------------------

    /**
     * @param list<int> $lots
     *
     * @return list<array<string, mixed>>
     */
    private function classerLots(array $lots, int $annee, int $mois): array
    {
        $decisions = $this->repository->decisions($annee);
        $natures = $this->referentiel->naturesActives();
        $grille = $this->referentiel->grille();
        $memo = [];
        $lignes = [];
        foreach ($this->repository->lignesLotsDuMois($lots, $annee, $mois) as $l) {
            $date = $l['d_cpta'] !== null ? substr((string) $l['d_cpta'], 0, 10) : null;
            $nature = Regles::nature($l['c_nat']);
            $exercice = Regles::exercice($l['c_it'], $annee);
            $titre = Regles::titre($nature, $grille);
            $reglements = Regles::estNatureCourte($nature) || !Regles::disponibiliteRetenue($l['c_nop'])
                ? null
                : $this->regleReglements($exercice, $titre, (int) $nature, $date ?? Calcul::finDuMois($annee, $mois), $memo);
            $cle = Calcul::cle($l['c_pca'], $date, $l['n_regl'], $l['n_lig_r']);
            $resultat = Calcul::appliquerDecision(Calcul::classer($l['c_nop'], $nature, $exercice, $natures, $reglements), $nature, $decisions[$cle] ?? null);
            $lignes[] = $resultat + [
                'exercice_annee' => $annee,
                'mois' => $mois,
                'lot_id' => (int) $l['lot_id'],
                'ig_operation_id' => (int) $l['id'],
                'cle' => mb_substr($cle, 0, 80),
                'exercice' => $exercice,
                'date_comptable' => $date,
                'poste' => self::texte($l['c_pca']),
                'numero_reglement' => self::texte($l['n_regl']),
                'numero_ligne' => $l['n_lig_r'] !== null ? (int) $l['n_lig_r'] : null,
                'compte' => self::texte($l['c_it']),
                'nature' => $nature,
                'titre' => $titre,
                'titre_budgetaire' => Regles::titreBudgetaire($resultat['code_srot'], $titre, $nature, $natures),
                'disponibilite' => self::texte($l['c_nop']) !== null ? strtoupper((string) self::texte($l['c_nop'])) : null,
                'beneficiaire' => self::texte($l['l_np']) !== null ? mb_substr((string) self::texte($l['l_np']), 0, 255) : null,
                'montant' => bcadd((string) ($l['m_regl'] ?? '0'), '0', 2),
            ];
        }

        return $lignes;
    }

    /**
     * Ligne SROT d'une nature à 6 chiffres par les règles des règlements (catégorie REG, mode 0).
     *
     * @param array<string, array{code_srot: ?string, motif: ?string, regle: ?int}> $memo
     *
     * @return array{code_srot: ?string, motif: ?string, regle: ?int}
     */
    private function regleReglements(string $exercice, int $titre, int $nature, string $date, array &$memo): array
    {
        $cle = $exercice.'|'.$titre.'|'.$nature;
        if (isset($memo[$cle])) {
            return $memo[$cle];
        }
        $res = $this->flechage->flecher(DomaineFlechage::REGLEMENT, [
            'categorie' => Referentiel::CATEGORIE_REGLEMENTS,
            'type' => Referentiel::TYPE_REGLEMENTS[$exercice],
            'titre' => (string) $titre,
            'nature' => (string) $nature,
            'mdr' => Referentiel::MODE_REGLEMENTS,
        ], new \DateTimeImmutable($date));
        $code = (string) ($res['code'] ?? '');
        $ordre = isset($res['meta']['regle']) ? (int) $res['meta']['regle'] : null;
        $regle = $ordre !== null ? $this->reglements->parOrdre($ordre) : null;
        $code = $code !== '' && $code !== 'NONE' ? $code : null;

        return $memo[$cle] = [
            'code_srot' => $code,
            'motif' => $code === null ? ($regle?->getMotifHors() ?? 'Aucune règle des règlements') : null,
            'regle' => $ordre,
        ];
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

    // ------------------------------------------------------------------
    // Outils
    // ------------------------------------------------------------------

    /**
     * Les deux familles de comptes et, pour chacune, le lot qui couvre le mois (sinon le plus récent).
     *
     * @return list<array{compte: string, prefixe: string, source: string, lot: ?array<string, mixed>, couvre: bool}>
     */
    private function lotsDuMois(int $annee, int $mois): array
    {
        $out = [];
        foreach ($this->imports->familles() as $famille) {
            $lots = $this->repository->lotsActifs($annee, $famille['source']);
            $choisi = null;
            foreach ($lots as $lot) {
                if (Calcul::lotCouvre($lot['date_fin'], $annee, $mois)) {
                    $choisi = $lot;
                    break;
                }
            }
            $out[] = ['compte' => $famille['compte'], 'prefixe' => $famille['prefixe'], 'source' => $famille['source'], 'lot' => $choisi ?? ($lots[0] ?? null), 'couvre' => $choisi !== null];
        }

        return $out;
    }

    /**
     * @param list<array{couvre: bool}> $lots
     */
    private static function lotsCouvrent(array $lots): bool
    {
        return $lots !== [] && !\in_array(false, array_column($lots, 'couvre'), true);
    }

    /**
     * @param list<array{prefixe: string, lot: ?array<string, mixed>, couvre: bool}> $lots
     */
    private function messageSourceManquante(array $lots, int $annee, int $mois): string
    {
        $messages = [];
        foreach ($lots as $l) {
            if ($l['couvre']) {
                continue;
            }
            $messages[] = $l['lot'] === null
                ? sprintf('aucun lot %s pour %d', $l['prefixe'], $annee)
                : sprintf('le lot %s s’arrête au %s, avant la fin de %s', $l['prefixe'], self::dateFr($l['lot']['date_fin']), self::MOIS[$mois]);
        }

        return sprintf('Source manquante : %s. Importez le fichier ou lancez l’extraction (Imports › Extractions IG) ; un fichier sans ligne suffit pour un compte sans opération.', implode(' ; ', $messages));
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
            $ids = array_map('intval', (array) ($calcul['lot_ids'] ?? []));
            $conservation = $calcul !== null ? Calcul::conservation($this->repository->totalLotsDuMois($ids, $annee, $m), $totaux) : ['ok' => false, 'ecart' => '0.00'];
            $couvrent = $calcul !== null && \count((array) ($calcul['lots'] ?? [])) === \count($this->imports->familles())
                && !\in_array(false, array_map(static fn (array $l): bool => Calcul::lotCouvre($l['date_fin'] ?? null, $annee, $m), (array) $calcul['lots']), true);
            foreach (Calcul::refusCloture($calcul !== null, $couvrent, $totaux[Operation::A_CLASSER]['nb'], $conservation) as $r) {
                $refus[] = sprintf('%s : %s', ucfirst(self::MOIS[$m]), $r);
            }
        }

        return $refus;
    }

    /**
     * @param list<array<string, mixed>>                      $lots
     * @param array<string, mixed>|null                     $calcul
     * @param array<string, array{nb: int, montant: string}> $totaux
     * @param array<string, mixed>|null                     $conservation
     * @param array{decisions: int, sans_nature: array{nb: int, montant: string}} $suivi
     *
     * @return list<array{niveau: string, code: string, message: string}>
     */
    private function alertes(int $annee, int $mois, array $lots, bool $couvrent, ?array $calcul, array $totaux, ?array $conservation, array $suivi): array
    {
        $alertes = [];
        if (!$couvrent) {
            $alertes[] = ['niveau' => 'BLOQUANT', 'code' => 'SOURCE_MANQUANTE', 'message' => $this->messageSourceManquante($lots, $annee, $mois)];
        }
        if ($calcul === null) {
            if ($couvrent) {
                $alertes[] = ['niveau' => 'INFO', 'code' => 'A_CALCULER', 'message' => 'Le mois n’est pas encore calculé.'];
            }

            return $alertes;
        }
        $nb = $totaux[Operation::A_CLASSER]['nb'];
        if ($nb > 0) {
            $alertes[] = ['niveau' => 'BLOQUANT', 'code' => 'A_CLASSER', 'message' => sprintf('%d ligne%s à classer (nature à 2 chiffres absente du référentiel) : décidez, ou complétez le référentiel.', $nb, $nb > 1 ? 's' : '')];
        }
        if ($conservation !== null && !$conservation['ok']) {
            $alertes[] = ['niveau' => 'BLOQUANT', 'code' => 'CONSERVATION', 'message' => sprintf('Conservation fausse (écart de %s) : relancez le calcul.', $conservation['ecart'])];
        }
        if ($suivi['sans_nature']['nb'] > 0) {
            $alertes[] = ['niveau' => 'INFO', 'code' => 'NATURE_ABSENTE', 'message' => sprintf('%d ligne%s sans nature (%s) : hors SROT, comme le classeur. Vous pouvez reclasser une ligne.', $suivi['sans_nature']['nb'], $suivi['sans_nature']['nb'] > 1 ? 's' : '', $suivi['sans_nature']['montant'])];
        }
        if ($suivi['decisions'] > 0) {
            $alertes[] = ['niveau' => 'INFO', 'code' => 'DECISIONS', 'message' => sprintf('%d ligne%s reclassée%2$s par une décision, gardée%2$s à la relance.', $suivi['decisions'], $suivi['decisions'] > 1 ? 's' : '')];
        }
        $cles = $this->repository->clesEnDouble($annee, $mois);
        if ($cles !== []) {
            $alertes[] = ['niveau' => 'INFO', 'code' => 'CLES_EN_DOUBLE', 'message' => sprintf('%d clé%s poste + date + n° de règlement + ligne en double : vérifiez les lots (Contrôles).', count($cles), count($cles) > 1 ? 's' : '')];
        }
        if (($calcul['sans_date'] ?? 0) > 0) {
            $alertes[] = ['niveau' => 'INFO', 'code' => 'SANS_DATE', 'message' => sprintf('%d règlement%s des lots sans date comptable : ils ne sont dans aucun mois.', $calcul['sans_date'], $calcul['sans_date'] > 1 ? 's' : '')];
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
     * @return array<string, mixed>
     */
    private function ligneDeLExercice(int $id, int $annee): array
    {
        $ligne = $this->repository->ligne($id);
        if ($ligne === null || (int) $ligne['exercice_annee'] !== $annee) {
            throw new DonneesInvalidesException('Ce règlement est introuvable pour cet exercice.');
        }

        return $ligne;
    }

    /**
     * @param array<string, mixed> $lot
     *
     * @return array<string, mixed>
     */
    private function serialiserLot(array $lot): array
    {
        return $lot + ['origine' => $lot['mode'] === 'oracle' ? 'Extraction Oracle' : ($lot['fichier_nom'] !== null ? 'Fichier '.$lot['fichier_nom'] : 'Fichier')];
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
        $nature = $l['nature'] !== null ? (int) $l['nature'] : null;

        return [
            'id' => (int) $l['id'],
            'mois' => (int) $l['mois'],
            'date' => $l['date_comptable'] !== null ? substr((string) $l['date_comptable'], 0, 10) : null,
            'poste' => $l['poste'],
            'numero_reglement' => $l['numero_reglement'],
            'compte' => $l['compte'],
            'exercice' => ['code' => (string) $l['exercice'], 'libelle' => Nature::EXERCICES[(string) $l['exercice']] ?? (string) $l['exercice']],
            'nature' => $nature,
            'titre' => (int) $l['titre'],
            'titre_budgetaire' => (int) $l['titre_budgetaire'],
            'disponibilite' => $l['disponibilite'],
            'beneficiaire' => $l['beneficiaire'],
            'montant' => bcadd((string) $l['montant'], '0', 2),
            'statut' => ['code' => (string) $l['statut'], 'libelle' => Operation::STATUTS[(string) $l['statut']] ?? (string) $l['statut']],
            'source' => ['code' => (string) $l['source'], 'libelle' => Operation::SOURCES[(string) $l['source']] ?? (string) $l['source']],
            'code_srot' => $code,
            'libelle_srot' => $code !== null ? ($libelles[$code] ?? null) : null,
            'motif' => $l['motif'],
            'regle' => $l['regle'] !== null ? (int) $l['regle'] : null,
            'decision' => $l['decision_id'] !== null,
            'decidable' => Calcul::decidable((string) $l['statut'], $nature, (string) $l['source']),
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
