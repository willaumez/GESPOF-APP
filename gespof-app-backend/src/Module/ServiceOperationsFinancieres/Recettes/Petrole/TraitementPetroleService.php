<?php

declare(strict_types=1);

namespace App\Module\ServiceOperationsFinancieres\Recettes\Petrole;

use App\Module\ServiceOperationsFinancieres\Commun\Audit\JournalAuditService;
use App\Module\ServiceOperationsFinancieres\Commun\Oracle\LectureOracleException;
use App\Module\ServiceOperationsFinancieres\Commun\Oracle\ScriptPoolSof;
use App\Module\ServiceOperationsFinancieres\Commun\Oracle\SofOracleLignesCache;
use App\Module\ServiceOperationsFinancieres\Commun\Support\ExtractionConcurrente;
use App\Module\ServiceOperationsFinancieres\Commun\Support\PlageDates;
use App\Module\ServiceOperationsFinancieres\Entite\Recette\ExecutionPetrole;
use App\Module\ServiceOperationsFinancieres\Entite\Recette\OperationPetrole as Op;
use App\Module\ServiceOperationsFinancieres\Referentiels\Support\ComptesPetroleReferentiel;
use App\Module\ServiceOperationsFinancieres\Srot\Service\RdModelCumulService;
use App\Shared\Entite\Utilisateur;
use App\Shared\Exception\DonneesInvalidesException;
use Symfony\Bundle\SecurityBundle\Security;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\Lock\LockFactory;

/**
 * Chaîne des recettes pétrolières d'une période, de l'extraction Oracle IG au report SROT.
 *
 * Étapes (méthodes de ce service) :
 *  - extraction : opérations IG des comptes du référentiel (toutes natures, N et B) et
 *    paiements OP BEAC dont le code motif est rattaché à un type ;
 *  1. codage : type du couple compte × nature, société (rattachée → principale) ;
 *  2. non-pétroliers : société absente ou inactive → écartée ;
 *  3. qualification : un type sans ligne SROT (TRANSFERT) est « à qualifier » ; proposition
 *     OP BEAC (n° de règlement 100, montant + date 70, montant + matricule 50), un paiement
 *     ne justifiant qu'une ligne ; décision de l'agent avec preuve ;
 *  4. hors couple : nature sans couple, hors totaux ;
 *  5. doublons 18 / 47 : prise en charge d'une recette déjà transférée (même société, même
 *     montant, une pour une) → la ligne 47 est écartée ;
 *  6. consolidation par type × société × mois, contrôle OP BEAC, règle de conservation ;
 *  7. état RD Model › Pétrole (un bloc par type) ;
 *  8. report SROT : somme de chaque bloc, par mois, sur la ligne SROT du type.
 *
 * Aucune valeur métier en dur : comptes, natures, types, lignes SROT, sociétés et codes
 * motif viennent du référentiel pétrole. Seules les classes de comptes 18 (transferts) et
 * 47 (prises en charge) servent à reconnaître les doublons.
 */
final class TraitementPetroleService
{
    /** Source des lignes fléchées écrites par le report SROT. */
    public const SOURCE_FLECHAGE = 'petrole_traitement';

    /** Sources de l'ancienne alimentation des lignes SROT pétrole, remplacée par la chaîne. */
    private const SOURCES_REMPLACEES = ['qualification_transfert', 'compte_suivi_petrole'];

    public const PAR_PAGE_AUTORISES = [10, 25, 50, 100];
    private const PAR_PAGE_DEFAUT = 25;

    private const LECTURE_IG = 'petrole-traitement-ig';
    private const LECTURE_BEAC = 'petrole-traitement-beac';
    private const VERROU = 'sof_petrole_traitement';

    private const CLASSE_TRANSFERT = '18';
    private const CLASSE_PRISE_EN_CHARGE = '47';

    public const LIBELLES_STATUT = [
        Op::RETENUE => 'Retenue',
        Op::A_QUALIFIER => 'À qualifier',
        Op::QUALIFIEE => 'Qualifiée',
        Op::ECARTEE_NON_PETROLIERE => 'Écartée (société non pétrolière)',
        Op::ECARTEE_NON_QUALIFIEE => 'Écartée (non qualifiée)',
        Op::ECARTEE_DOUBLON => 'Écartée (doublon de transfert)',
        Op::ECARTEE_MOTIF => 'Écartée (motif saisi)',
        Op::HORS_COUPLE => 'Hors couple',
    ];

    private const RETENUES = [Op::RETENUE, Op::QUALIFIEE];
    private const ECARTEES = [Op::ECARTEE_NON_PETROLIERE, Op::ECARTEE_NON_QUALIFIEE, Op::ECARTEE_DOUBLON, Op::ECARTEE_MOTIF];

    private const MOIS = ['Janvier', 'Février', 'Mars', 'Avril', 'Mai', 'Juin', 'Juillet', 'Août', 'Septembre', 'Octobre', 'Novembre', 'Décembre'];

    public function __construct(
        private readonly TraitementPetroleRepository $repository,
        private readonly ScriptPoolSof $scriptPoolSof,
        private readonly SofOracleLignesCache $oracleCache,
        private readonly RdModelCumulService $rdModelCumulService,
        private readonly JournalAuditService $journalAuditService,
        private readonly Security $security,
        #[Autowire(service: 'sof.lock.factory')]
        private readonly LockFactory $verrous,
    ) {
    }

    // ------------------------------------------------------------------ lecture

    /**
     * Synthèse de l'exécution de la période : montants par statut, conservation, alertes,
     * contrôle OP BEAC.
     *
     * @return array<string, mixed>
     */
    public function synthese(PlageDates $plage): array
    {
        $referentiel = $this->repository->chargerReferentiel();
        $execution = $this->repository->trouverExecution($plage->debut, $plage->fin);
        $totaux = $execution !== null ? $this->repository->totauxParStatut((int) $execution->getId()) : [];

        $statuts = [];
        foreach (self::LIBELLES_STATUT as $statut => $libelle) {
            $statuts[$statut] = ['statut' => $statut, 'libelle' => $libelle, 'nombre' => 0, 'montant' => '0.00'];
        }
        foreach ($totaux as $t) {
            if (isset($statuts[$t['statut']])) {
                $statuts[$t['statut']]['nombre'] = $t['nombre'];
                $statuts[$t['statut']]['montant'] = self::somme('0', $t['montant']);
            }
        }

        $reponse = [
            'periode' => ['debut' => $plage->debutIso(), 'fin' => $plage->finIso()],
            'execution' => $execution !== null ? $this->serialiserExecution($execution) : null,
            'statuts' => array_values($statuts),
            'conservation' => self::conservation($statuts),
            'alertes' => [],
            'controle_beac' => ['types' => [], 'non_rapproches' => [], 'total_op_beac' => '0.00', 'total_gespof' => '0.00', 'ecart' => '0.00'],
            'types_qualification' => $this->typesQualification($referentiel),
            'message' => $execution === null
                ? 'Aucune extraction pour cette période. Lancez « Extraire ».'
                : null,
        ];
        if ($execution === null) {
            return $reponse;
        }

        $id = (int) $execution->getId();
        $agregats = $this->repository->agregatsRetenus($id, null);
        $controle = $this->controleOpBeac(
            $agregats,
            $execution->getPaiementsBeac(),
            $this->repository->beacRapproches($id),
            $referentiel,
        );
        $reponse['controle_beac'] = $controle;

        $alertes = [];
        foreach ($this->repository->groupesHorsCouple($id) as $g) {
            $alertes[] = [
                'genre' => 'hors_couple',
                'titre' => sprintf('Hors couple : %s', self::couple($g['compte'], $g['nature'])),
                'detail' => sprintf('%d opération(s) d’une nature sans couple dans le référentiel : à ajouter au référentiel ou à écarter.', $g['nombre']),
                'compte' => $g['compte'],
                'nature' => $g['nature'],
                'nombre' => $g['nombre'],
                'montant' => self::somme('0', $g['montant']),
            ];
        }
        if ($statuts[Op::A_QUALIFIER]['nombre'] > 0) {
            $alertes[] = [
                'genre' => 'a_qualifier',
                'titre' => sprintf('%d transfert(s) à qualifier', $statuts[Op::A_QUALIFIER]['nombre']),
                'detail' => 'À la clôture, un transfert non qualifié est écarté.',
                'nombre' => $statuts[Op::A_QUALIFIER]['nombre'],
                'montant' => $statuts[Op::A_QUALIFIER]['montant'],
            ];
        }
        $annee = (int) $plage->fin->format('Y');
        $consolidation = $this->consolider($agregats, $referentiel, $annee);
        foreach ($consolidation['alertes'] as $a) {
            $alertes[] = $a;
        }
        foreach ($this->alertesSansPeriode($consolidation, $annee) as $a) {
            $alertes[] = $a;
        }
        foreach ($controle['types'] as $t) {
            if (bccomp($t['ecart'], '0', 2) !== 0) {
                $alertes[] = [
                    'genre' => 'ecart_beac',
                    'titre' => sprintf('Écart OP BEAC : %s', $t['libelle']),
                    'detail' => 'Paiement passé par une banque commerciale (relevé BGFI), transfert non qualifié ou doublon : à expliquer.',
                    'type' => $t['type'],
                    'montant' => $t['ecart'],
                ];
            }
        }
        $reponse['alertes'] = $alertes;

        return $reponse;
    }

    /**
     * Page d'opérations : filtres statut, type, société, compte, recherche ; vues transferts et
     * doublons ; pagination serveur.
     *
     * @param array<string, mixed> $requete
     *
     * @return array<string, mixed>
     */
    public function operations(PlageDates $plage, array $requete): array
    {
        $referentiel = $this->repository->chargerReferentiel();
        $parPage = (int) ($requete['par_page'] ?? self::PAR_PAGE_DEFAUT);
        if (!in_array($parPage, self::PAR_PAGE_AUTORISES, true)) {
            $parPage = self::PAR_PAGE_DEFAUT;
        }
        $page = max(1, (int) ($requete['page'] ?? 1));
        $execution = $this->repository->trouverExecution($plage->debut, $plage->fin);

        $options = [
            'statuts' => array_map(
                static fn (string $s, string $l): array => ['valeur' => $s, 'libelle' => $l],
                array_keys(self::LIBELLES_STATUT),
                self::LIBELLES_STATUT,
            ),
            'types' => array_values(array_map(
                static fn (array $t): array => ['valeur' => $t['code'], 'libelle' => $t['libelle']],
                array_filter($referentiel['types'], static fn (array $t): bool => $t['actif']),
            )),
            'types_qualification' => $this->typesQualification($referentiel),
            'comptes' => array_values(array_unique(array_column($referentiel['couples'], 'compte'))),
            'societes' => array_values(array_map(
                static fn (array $s): array => ['valeur' => $s['matricule'], 'libelle' => $s['nom']],
                array_filter($referentiel['societes'], static fn (array $s): bool => $s['actif'] && $s['principale'] === null),
            )),
        ];
        usort($options['societes'], static fn (array $a, array $b): int => strcmp($a['libelle'], $b['libelle']));
        $vide = [
            'execution' => null,
            'lignes' => [],
            'total' => 0,
            'page' => 1,
            'par_page' => $parPage,
            'pages' => 0,
            'options' => $options,
        ];
        if ($execution === null) {
            return $vide;
        }

        $filtres = $this->filtres($requete, $referentiel);
        $resultat = $this->repository->paginerOperations((int) $execution->getId(), $filtres, $page, $parPage);
        $pages = $resultat['total'] > 0 ? (int) ceil($resultat['total'] / $parPage) : 0;
        if ($pages > 0 && $page > $pages) {
            $page = $pages;
            $resultat = $this->repository->paginerOperations((int) $execution->getId(), $filtres, $page, $parPage);
        }

        $paiements = [];
        foreach ($execution->getPaiementsBeac() as $p) {
            $paiements[(string) $p['cle']] = $p;
        }

        return [
            'execution' => $this->serialiserExecution($execution),
            'lignes' => array_map(
                fn (array $l): array => $this->serialiserOperation($l, $referentiel, $paiements),
                $resultat['lignes'],
            ),
            'total' => $resultat['total'],
            'page' => $page,
            'par_page' => $parPage,
            'pages' => $pages,
            'options' => $options + ['paiements' => $this->paiementsPourChoix($execution, $referentiel)],
        ];
    }

    /**
     * État RD Model › Pétrole de l'exercice de la période (toutes les exécutions de l'année).
     *
     * @return array<string, mixed>
     */
    public function rdModel(PlageDates $plage): array
    {
        $annee = (int) $plage->fin->format('Y');
        $referentiel = $this->repository->chargerReferentiel();
        $etat = $this->consolider($this->repository->agregatsRetenus(null, $annee), $referentiel, $annee);
        $etat['alertes'] = [...$etat['alertes'], ...$this->alertesSansPeriode($etat, $annee)];
        $etat['executions'] = array_map(
            fn (ExecutionPetrole $e): array => $this->serialiserExecution($e),
            $this->repository->executionsDeLExercice($annee),
        );

        return $etat;
    }

    // ------------------------------------------------------------------ écriture

    /**
     * Extraire / Relancer : extraction Oracle IG et OP BEAC, synchronisation des opérations
     * (décisions conservées), codage complet et report SROT.
     *
     * @return array<string, mixed>
     */
    public function extraire(PlageDates $plage): array
    {
        $demande = new \DateTimeImmutable();
        $verrou = $this->verrous->createLock(self::VERROU, 3600.0);
        $attendue = ExtractionConcurrente::prendre($verrou);

        try {
            if ($attendue && ExtractionConcurrente::vientDEtreFaite($this->repository->trouverExecution($plage->debut, $plage->fin)?->getExtraitLe(), $demande)) {
                return $this->synthese($plage);
            }
            $execution = $this->repository->trouverExecution($plage->debut, $plage->fin);
            if ($execution?->estCloturee()) {
                throw new DonneesInvalidesException('Cette période est clôturée : elle ne peut plus être relancée.');
            }
            $chevauchantes = $this->repository->executionsChevauchantes($plage->debut, $plage->fin);
            if ($chevauchantes !== []) {
                throw new DonneesInvalidesException(sprintf(
                    'La période recoupe une extraction déjà faite (%s) : les mêmes opérations seraient comptées deux fois.',
                    implode(', ', array_map(
                        static fn (ExecutionPetrole $e): string => $e->getDateDebut()->format('d/m/Y').' – '.$e->getDateFin()->format('d/m/Y'),
                        $chevauchantes,
                    )),
                ));
            }

            $referentiel = $this->repository->chargerReferentiel();
            $comptes = array_values(array_unique(array_column($referentiel['couples'], 'compte')));
            sort($comptes, \SORT_STRING);
            if ($comptes === []) {
                throw new DonneesInvalidesException('Aucun compte pétrole actif dans le référentiel : rien à extraire.');
            }

            $lignes = $this->lireOperationsIg($plage, $comptes);
            $paiements = $this->lirePaiementsOpBeac($plage, array_keys($referentiel['codes_beac']));

            $execution ??= new ExecutionPetrole($plage->debut, $plage->fin);
            $execution->setPaiementsBeac($paiements);
            $execution->marquerExtraite($this->nomActeur(), new \DateTimeImmutable());
            $this->repository->enregistrer($execution);

            $synchro = $this->repository->synchroniserOperations((int) $execution->getId(), $lignes);
            $this->recoder($execution, $referentiel);

            $this->journalAuditService->enregistrer(
                'EXTRAIRE',
                'petrole_execution',
                (string) $execution->getId(),
                $this->acteur(),
                null,
                [
                    'date_debut' => $plage->debutIso(),
                    'date_fin' => $plage->finIso(),
                    'operations' => count($lignes),
                    'paiements_op_beac' => count($paiements),
                ] + $synchro,
            );

            return $this->synthese($plage) + ['extraction' => [
                'operations' => count($lignes),
                'paiements_op_beac' => count($paiements),
            ] + $synchro];
        } finally {
            $verrou->release();
        }
    }

    /**
     * Clôture : les transferts encore à qualifier sont écartés (« non qualifiée à la clôture »),
     * puis l'exécution n'est plus modifiable.
     *
     * @return array<string, mixed>
     */
    public function cloturer(PlageDates $plage): array
    {
        $execution = $this->executionOuverte($plage);
        $execution->cloturer($this->nomActeur(), new \DateTimeImmutable());
        $this->repository->enregistrer($execution);
        $this->recoder($execution, $this->repository->chargerReferentiel());

        $this->journalAuditService->enregistrer(
            'CLOTURER',
            'petrole_execution',
            (string) $execution->getId(),
            $this->acteur(),
            ['statut' => ExecutionPetrole::OUVERTE],
            ['statut' => ExecutionPetrole::CLOTUREE, 'date_debut' => $plage->debutIso(), 'date_fin' => $plage->finIso()],
        );

        return $this->synthese($plage);
    }

    /**
     * Décisions de l'agent, chacune journalisée (qui, quand, avant, après, motif).
     *
     * Actions : valider (type + preuve), valider_100 (propositions à 100), ecarter (motif),
     * ecarter_groupe (hors couple d'un compte × nature, motif), annuler (retour au codage
     * automatique), annuler_doublon, retablir_doublon, exceptionnelle (oui / non).
     *
     * @param array<string, mixed> $donnees
     *
     * @return array<string, mixed>
     */
    public function decider(PlageDates $plage, array $donnees): array
    {
        $execution = $this->executionOuverte($plage);
        $executionId = (int) $execution->getId();
        $referentiel = $this->repository->chargerReferentiel();
        $action = trim((string) ($donnees['action'] ?? ''));
        $ids = array_values(array_unique(array_filter(
            array_map('intval', is_array($donnees['ids'] ?? null) ? $donnees['ids'] : []),
            static fn (int $id): bool => $id > 0,
        )));
        $motif = trim((string) ($donnees['motif'] ?? ''));

        $ids = match ($action) {
            'valider_100' => $this->repository->idsParStatut($executionId, Op::A_QUALIFIER, score: 100),
            'ecarter_groupe' => $this->repository->idsParStatut(
                $executionId,
                Op::HORS_COUPLE,
                trim((string) ($donnees['compte'] ?? '')),
                isset($donnees['nature']) ? trim((string) $donnees['nature']) : null,
            ),
            'valider', 'ecarter', 'annuler', 'annuler_doublon', 'retablir_doublon', 'exceptionnelle' => $ids,
            default => throw new DonneesInvalidesException('Action inconnue.'),
        };
        if ($ids === []) {
            throw new DonneesInvalidesException(match ($action) {
                'valider_100' => 'Aucune proposition à 100 à valider.',
                'ecarter_groupe' => 'Aucune opération hors couple pour ce compte et cette nature.',
                default => 'Sélectionnez au moins une opération.',
            });
        }
        if (in_array($action, ['ecarter', 'ecarter_groupe'], true)) {
            if ($motif === '') {
                throw DonneesInvalidesException::pourChamps(['motif' => 'Le motif est obligatoire pour écarter une opération.']);
            }
            if (mb_strlen($motif) > 500) {
                throw DonneesInvalidesException::pourChamps(['motif' => 'Le motif ne doit pas dépasser 500 caractères.']);
            }
        }

        $operations = $this->repository->lireOperations($executionId, $ids);
        if (count($operations) !== count($ids)) {
            throw new DonneesInvalidesException('Opération introuvable pour cette période.');
        }
        $paiements = [];
        foreach ($execution->getPaiementsBeac() as $p) {
            $paiements[(string) $p['cle']] = $p;
        }
        $comptesTransit = $this->comptesTransit($referentiel);
        $typesSrot = array_column($this->typesQualification($referentiel), 'valeur');
        $preuvesPrises = $this->preuvesOpBeacPrises($executionId);

        $ecritures = [];
        foreach ($operations as $op) {
            $id = (int) $op['id'];
            $valeurs = match ($action) {
                'valider', 'valider_100' => $this->valeursQualification(
                    $op,
                    $action === 'valider' ? $donnees : [],
                    $comptesTransit,
                    $typesSrot,
                    $paiements,
                    $preuvesPrises,
                ),
                'ecarter', 'ecarter_groupe' => $this->valeursEcart($op, $motif),
                'annuler' => ['decision' => null, 'type_decide' => null, 'preuve' => null, 'preuve_type' => null, 'motif' => null],
                'annuler_doublon', 'retablir_doublon' => $this->valeursDoublon($op, $action === 'annuler_doublon'),
                'exceptionnelle' => $this->valeursExceptionnelle($op, (bool) ($donnees['valeur'] ?? true)),
            };
            if (($valeurs['preuve_type'] ?? null) === Op::PREUVE_OP_BEAC) {
                $preuvesPrises[(string) $valeurs['preuve']] = $id;
            }
            $ecritures[$id] = [$op, $valeurs];
        }

        $par = $this->nomActeur();
        $le = new \DateTimeImmutable();
        foreach ($ecritures as $id => [$op, $valeurs]) {
            $this->repository->ecrireDecision($id, $valeurs, $par, $le);
            $this->journalAuditService->enregistrer(
                match ($action) {
                    'valider', 'valider_100' => 'QUALIFIER',
                    'ecarter', 'ecarter_groupe' => 'ECARTER',
                    'annuler' => 'ANNULER_DECISION',
                    'annuler_doublon' => 'ANNULER_DOUBLON',
                    'retablir_doublon' => 'RETABLIR_DOUBLON',
                    'exceptionnelle' => 'EXCEPTIONNELLE',
                },
                'petrole_operation',
                (string) $id,
                $this->acteur(),
                self::etatDecision($op),
                array_merge(self::etatDecision($op), $valeurs),
            );
        }

        $this->recoder($execution, $referentiel);

        return [
            'nombre' => count($ecritures),
            'message' => sprintf('%d opération(s) mise(s) à jour.', count($ecritures)),
        ];
    }

    // ------------------------------------------------------------------ calculs (purs)

    /**
     * Codage complet d'un jeu d'opérations (étapes 1 à 5). Ne lit ni n'écrit rien : les
     * décisions de l'agent sont des entrées, le codage automatique est la sortie.
     *
     * @param list<array<string, mixed>> $operations clés : cle, d_cpta (Y-m-d), n_regl, compte, nature,
     *                                               matricule, montant, et les décisions (decision,
     *                                               type_decide, preuve, preuve_type, doublon_annule)
     * @param array<string, mixed>       $referentiel {@see TraitementPetroleRepository::chargerReferentiel()}
     * @param list<array<string, mixed>> $paiements   paiements OP BEAC (cle, d_oper, d_cpta, code_motif, montant, n_regl, n_mattir)
     *
     * @return list<array<string, mixed>> opérations complétées : type_code, societe_matricule, statut,
     *                                    type_propose, beac_cle, score, doublon_de (clé de la ligne 18)
     */
    public function coder(array $operations, array $referentiel, array $paiements, bool $cloturee): array
    {
        $typesActifs = array_filter($referentiel['types'], static fn (array $t): bool => $t['actif']);
        $transit = array_filter($typesActifs, static fn (array $t): bool => $t['ligne_srot'] === null);
        $avecLigne = array_filter($typesActifs, static fn (array $t): bool => $t['ligne_srot'] !== null);

        $couples = [];
        foreach ($referentiel['couples'] as $c) {
            if (isset($typesActifs[$c['type']])) {
                $couples[$c['compte']][] = $c;
            }
        }
        $societes = [];
        foreach ($referentiel['societes'] as $s) {
            $cle = self::matricule($s['matricule']);
            if ($cle !== null) {
                $societes[$cle] = $s;
            }
        }

        $codees = [];
        foreach ($operations as $op) {
            $op += ['decision' => null, 'type_decide' => null, 'preuve' => null, 'preuve_type' => null, 'doublon_annule' => false];
            $typeCouple = self::typeDuCouple($couples, (string) $op['compte'], $op['nature'] ?? null);
            $societe = self::societe($societes, $op['matricule'] ?? null);

            if ($op['decision'] === Op::DECISION_ECARTEE) {
                [$statut, $type] = [Op::ECARTEE_MOTIF, $typeCouple];
            } elseif ($societe === null) {
                [$statut, $type] = [Op::ECARTEE_NON_PETROLIERE, $typeCouple];
            } elseif ($typeCouple === null) {
                [$statut, $type] = [Op::HORS_COUPLE, null];
            } elseif (isset($transit[$typeCouple])) {
                if ($op['decision'] === Op::DECISION_VALIDEE && isset($avecLigne[(string) $op['type_decide']])) {
                    [$statut, $type] = [Op::QUALIFIEE, (string) $op['type_decide']];
                } else {
                    [$statut, $type] = [$cloturee ? Op::ECARTEE_NON_QUALIFIEE : Op::A_QUALIFIER, $typeCouple];
                }
            } else {
                [$statut, $type] = [Op::RETENUE, $typeCouple];
            }

            $op['transit'] = isset($transit[$typeCouple ?? '']);
            $op['type_code'] = $type;
            $op['societe_matricule'] = $societe;
            $op['statut'] = $statut;
            $op['type_propose'] = null;
            $op['beac_cle'] = null;
            $op['score'] = null;
            $op['doublon_de'] = null;
            $codees[] = $op;
        }

        $codees = $this->detecterDoublons($codees);
        $codees = $this->rapprocherOpBeac($codees, $paiements, $referentiel['codes_beac']);

        return array_map(static function (array $op): array {
            unset($op['transit']);

            return $op;
        }, $codees);
    }

    /**
     * Consolidation et état RD Model › Pétrole : un bloc par type (ordre du référentiel, types
     * sans ligne SROT exclus), une ligne par société de « Sociétés par type », puis « Société
     * non prévue », « Recettes exceptionnelles » et le total du bloc ; pied « Total net » ;
     * report par ligne SROT. Montants en FCFA, par mois.
     *
     * @param list<array{type: string, societe: ?string, exceptionnelle: bool, annee: int, mois: int, montant: string}> $agregats montants retenus
     * @param array<string, mixed>                                                                                   $referentiel
     *
     * @return array<string, mixed>
     */
    public function consolider(array $agregats, array $referentiel, int $annee): array
    {
        $zeros = array_fill(0, 12, '0.00');
        $debutAnnee = sprintf('%04d-01-01', $annee);
        $finAnnee = sprintf('%04d-12-31', $annee);

        $listees = [];
        foreach ($referentiel['societes_types'] as $st) {
            if (($st['valide_du'] !== null && $st['valide_du'] > $finAnnee)
                || ($st['valide_au'] !== null && $st['valide_au'] < $debutAnnee)
            ) {
                continue;
            }
            $listees[$st['type']][$st['matricule']] ??= $st['ordre'];
        }

        /** @var array<string, array<string, list<string>>> $parSociete */
        $parSociete = [];
        /** @var array<string, list<string>> $exceptionnelles */
        $exceptionnelles = [];
        foreach ($agregats as $a) {
            if ($a['annee'] !== $annee || $a['mois'] < 1 || $a['mois'] > 12) {
                continue;
            }
            $i = $a['mois'] - 1;
            if ($a['exceptionnelle']) {
                $exceptionnelles[$a['type']] ??= $zeros;
                $exceptionnelles[$a['type']][$i] = self::somme($exceptionnelles[$a['type']][$i], $a['montant']);
                continue;
            }
            $societe = $a['societe'] ?? '';
            $parSociete[$a['type']][$societe] ??= $zeros;
            $parSociete[$a['type']][$societe][$i] = self::somme($parSociete[$a['type']][$societe][$i], $a['montant']);
        }

        $blocs = [];
        $alertes = [];
        $totalNet = $zeros;
        $srot = [];
        $types = array_filter($referentiel['types'], static fn (array $t): bool => $t['actif'] && $t['ligne_srot'] !== null);
        uasort($types, static fn (array $a, array $b): int => [$a['ordre'], $a['code']] <=> [$b['ordre'], $b['code']]);
        foreach ($types as $code => $type) {
            $lignes = [];
            $ordre = $listees[$code] ?? [];
            asort($ordre);
            foreach (array_keys($ordre) as $matricule) {
                $matricule = (string) $matricule;
                $societe = $referentiel['societes'][$matricule] ?? null;
                $montants = $parSociete[$code][$matricule] ?? $zeros;
                unset($parSociete[$code][$matricule]);
                $lignes[] = [
                    'genre' => 'societe',
                    'code' => self::nifSociete($societe, $matricule),
                    'libelle' => $societe['nom'] ?? $matricule,
                    'matricule' => $matricule,
                    'montants' => $montants,
                    'total' => self::total($montants),
                ];
            }
            $nonPrevues = $parSociete[$code] ?? [];
            if ($nonPrevues !== []) {
                $montants = $zeros;
                $details = [];
                foreach ($nonPrevues as $matricule => $m) {
                    $matricule = (string) $matricule;
                    foreach ($m as $i => $v) {
                        $montants[$i] = self::somme($montants[$i], $v);
                    }
                    $soc = $referentiel['societes'][$matricule] ?? null;
                    $nom = $soc['nom'] ?? ($matricule !== '' ? $matricule : 'Sans société');
                    $nifAffiche = self::nifSociete($soc, $matricule);
                    $details[] = [
                        'matricule' => $matricule,
                        'nif' => $nifAffiche !== '' ? $nifAffiche : null,
                        'nom' => $nom,
                        'total' => self::total($m),
                    ];
                    $alertes[] = [
                        'genre' => 'societe_non_prevue',
                        'titre' => sprintf('Société non prévue : %s', $nom),
                        'detail' => sprintf('Pas de ligne active pour %s dans « Sociétés par type » : le montant est porté sur « Société non prévue ».', $type['libelle']),
                        'type' => $code,
                        'societe' => $matricule,
                        'montant' => self::total($m),
                    ];
                }
                $lignes[] = [
                    'genre' => 'non_prevue',
                    'code' => '',
                    'libelle' => 'Société non prévue',
                    'societes' => $details,
                    'montants' => $montants,
                    'total' => self::total($montants),
                ];
            }
            if (isset($exceptionnelles[$code])) {
                $lignes[] = [
                    'genre' => 'exceptionnelle',
                    'code' => '',
                    'libelle' => 'Recettes exceptionnelles',
                    'montants' => $exceptionnelles[$code],
                    'total' => self::total($exceptionnelles[$code]),
                ];
            }

            $montantsBloc = $zeros;
            foreach ($lignes as $l) {
                foreach ($l['montants'] as $i => $v) {
                    $montantsBloc[$i] = self::somme($montantsBloc[$i], $v);
                }
            }
            foreach ($montantsBloc as $i => $v) {
                $totalNet[$i] = self::somme($totalNet[$i], $v);
            }
            $ligneSrot = (string) $type['ligne_srot'];
            $srot[$ligneSrot] ??= ['ligne' => $ligneSrot, 'libelle' => $type['ligne_srot_libelle'], 'types' => [], 'montants' => $zeros];
            $srot[$ligneSrot]['types'][] = $code;
            foreach ($montantsBloc as $i => $v) {
                $srot[$ligneSrot]['montants'][$i] = self::somme($srot[$ligneSrot]['montants'][$i], $v);
            }

            $cleBloc = ComptesPetroleReferentiel::cleBlocPourType($code, $referentiel['couples']) ?? $code;
            $blocs[] = [
                'type' => $code,
                'cle_bloc' => $cleBloc,
                'libelle' => $type['libelle'],
                'ligne_srot' => $ligneSrot,
                'ligne_srot_libelle' => $type['ligne_srot_libelle'],
                'lignes' => $lignes,
                'montants' => $montantsBloc,
                'total' => self::total($montantsBloc),
            ];
        }

        foreach ($srot as $cle => $s) {
            $srot[$cle]['total'] = self::total($s['montants']);
        }

        return [
            'annee' => $annee,
            'mois' => self::MOIS,
            'blocs' => $blocs,
            'pied' => [
                'total_net' => ['libelle' => 'Total net', 'montants' => $totalNet, 'total' => self::total($totalNet)],
            ],
            'srot' => array_values($srot),
            'alertes' => $alertes,
            'signalements' => [
                'Déduction TVA Perenco, RMP y.c. compensations et « Total y/c compensations » : le référentiel « Sociétés par type » n’a pas de genre de ligne pour les porter ; ces lignes ne sont pas calculées.',
            ],
        ];
    }

    // ------------------------------------------------------------------ étapes internes

    /**
     * Recode toutes les opérations de l'exécution, écrit ce qui a changé, puis reporte dans la SROT.
     *
     * @param array<string, mixed> $referentiel
     */
    private function recoder(ExecutionPetrole $execution, array $referentiel): void
    {
        $id = (int) $execution->getId();
        $avant = $this->repository->listerPourCodage($id);
        $apres = $this->coder($avant, $referentiel, $execution->getPaiementsBeac(), $execution->estCloturee());

        $idsParCle = array_column($avant, 'id', 'cle');
        $changements = [];
        foreach ($apres as $i => $op) {
            $ancien = $avant[$i];
            $nouveau = [
                'id' => (int) $ancien['id'],
                'type_code' => $op['type_code'],
                'societe_matricule' => $op['societe_matricule'],
                'statut' => $op['statut'],
                'type_propose' => $op['type_propose'],
                'beac_cle' => $op['beac_cle'],
                'score' => $op['score'],
                'doublon_de_id' => $op['doublon_de'] !== null ? (int) $idsParCle[$op['doublon_de']] : null,
            ];
            foreach ($nouveau as $champ => $valeur) {
                if ($champ !== 'id' && $ancien[$champ] !== $valeur) {
                    $changements[] = $nouveau;
                    break;
                }
            }
        }
        $this->repository->mettreAJourCodage($changements);

        $annees = range((int) $execution->getDateDebut()->format('Y'), (int) $execution->getDateFin()->format('Y'));
        foreach ($annees as $annee) {
            $this->reporterSrot($annee, $referentiel);
        }
    }

    /**
     * Étape 8 : la somme de chaque bloc, par mois, va sur la ligne SROT du type (une ligne
     * fléchée par type et par mois), puis les montants mensuels AUTO de l'exercice sont recalculés.
     *
     * @param array<string, mixed> $referentiel
     */
    private function reporterSrot(int $annee, array $referentiel): void
    {
        $etat = $this->consolider($this->repository->agregatsRetenus(null, $annee), $referentiel, $annee);
        $periodes = $this->repository->periodesParMois($annee);
        $lignes = [];
        foreach ($etat['blocs'] as $bloc) {
            foreach ($bloc['montants'] as $i => $montant) {
                $mois = $i + 1;
                if (bccomp($montant, '0', 2) === 0 || !isset($periodes[$mois])) {
                    continue;
                }
                $lignes[] = [
                    'source_id' => sprintf('%s:%04d-%02d', $bloc['type'], $annee, $mois),
                    'periode_id' => $periodes[$mois],
                    'rubrique_code' => $bloc['ligne_srot'],
                    'mois' => $mois,
                    'montant' => $montant,
                ];
            }
        }
        $this->repository->remplacerFlechage(
            $annee,
            self::SOURCE_FLECHAGE,
            [self::SOURCE_FLECHAGE, ...self::SOURCES_REMPLACEES],
            $lignes,
        );
        $this->rdModelCumulService->recalculerAuto($annee);
    }

    /**
     * Mois qui portent des montants mais n'ont pas de période SROT : leur report est impossible.
     *
     * @param array<string, mixed> $etat {@see consolider()}
     *
     * @return list<array<string, mixed>>
     */
    private function alertesSansPeriode(array $etat, int $annee): array
    {
        $periodes = $this->repository->periodesParMois($annee);
        $manquants = [];
        foreach ($etat['blocs'] as $bloc) {
            foreach ($bloc['montants'] as $i => $montant) {
                if (bccomp($montant, '0', 2) !== 0 && !isset($periodes[$i + 1])) {
                    $manquants[$i + 1] = self::MOIS[$i];
                }
            }
        }
        if ($manquants === []) {
            return [];
        }
        ksort($manquants);

        return [[
            'genre' => 'srot_sans_periode',
            'titre' => sprintf('Report SROT impossible : pas de période SROT pour %s %d', implode(', ', $manquants), $annee),
            'detail' => sprintf('Définissez l’exercice %d dans la barre du haut, puis relancez : les montants seront reportés.', $annee),
        ]];
    }

    /**
     * Étape 5 : une ligne 47 (prise en charge) qui reprend une recette déjà transférée sur une
     * ligne 18 (transfert qualifié ou retenu) de même société et même montant est un doublon.
     * Une pour une ; même n° de règlement d'abord (certain), puis même type, puis date la plus proche.
     *
     * @param list<array<string, mixed>> $ops
     *
     * @return list<array<string, mixed>>
     */
    private function detecterDoublons(array $ops): array
    {
        $dixHuit = [];
        foreach ($ops as $i => $op) {
            if ($op['statut'] === Op::QUALIFIEE
                || ($op['statut'] === Op::RETENUE && self::classe($op['compte']) === self::CLASSE_TRANSFERT)
            ) {
                $dixHuit[$op['societe_matricule'].'|'.self::somme('0', (string) $op['montant'])][] = $i;
            }
        }
        $paires = [];
        foreach ($ops as $j => $op) {
            if ($op['statut'] !== Op::RETENUE || self::classe($op['compte']) !== self::CLASSE_PRISE_EN_CHARGE) {
                continue;
            }
            foreach ($dixHuit[$op['societe_matricule'].'|'.self::somme('0', (string) $op['montant'])] ?? [] as $i) {
                $memeReglement = self::numero($ops[$i]['n_regl'] ?? null) !== null
                    && self::numero($ops[$i]['n_regl'] ?? null) === self::numero($op['n_regl'] ?? null);
                $paires[] = [
                    'priorite' => ($memeReglement ? 2 : 0) + ($ops[$i]['type_code'] === $op['type_code'] ? 1 : 0),
                    'ecart' => self::ecartJours($ops[$i]['d_cpta'] ?? null, $op['d_cpta'] ?? null),
                    'i' => $i,
                    'j' => $j,
                ];
            }
        }
        usort($paires, static fn (array $a, array $b): int => [$b['priorite'], $a['ecart'], $ops[$a['j']]['cle'], $ops[$a['i']]['cle']]
            <=> [$a['priorite'], $b['ecart'], $ops[$b['j']]['cle'], $ops[$b['i']]['cle']]);

        $prisI = [];
        $prisJ = [];
        foreach ($paires as $p) {
            if (isset($prisI[$p['i']]) || isset($prisJ[$p['j']])) {
                continue;
            }
            $prisI[$p['i']] = true;
            $prisJ[$p['j']] = true;
            $ops[$p['j']]['doublon_de'] = $ops[$p['i']]['cle'];
            if (!$ops[$p['j']]['doublon_annule']) {
                $ops[$p['j']]['statut'] = Op::ECARTEE_DOUBLON;
            }
        }

        return $ops;
    }

    /**
     * Étape 3 (proposition) : rapproche les paiements OP BEAC des lignes non écartées. La preuve
     * OP BEAC d'un transfert qualifié est réservée d'abord ; ensuite meilleur score, transferts
     * en premier, date la plus proche. Un paiement ne justifie qu'une seule ligne.
     *
     * @param list<array<string, mixed>> $ops
     * @param list<array<string, mixed>> $paiements
     * @param array<string, string>      $codesBeac code motif → type
     *
     * @return list<array<string, mixed>>
     */
    private function rapprocherOpBeac(array $ops, array $paiements, array $codesBeac): array
    {
        $parCle = [];
        $parReglement = [];
        $parMontant = [];
        foreach ($paiements as $p) {
            $cle = (string) $p['cle'];
            $parCle[$cle] = $p;
            $numero = self::numero($p['n_regl'] ?? null);
            if ($numero !== null) {
                $parReglement[$numero][] = $cle;
            }
            $parMontant[self::somme('0', (string) $p['montant'])][] = $cle;
        }

        $reserves = [];
        $servies = [];
        foreach ($ops as $i => $op) {
            $preuve = (string) ($op['preuve'] ?? '');
            if ($op['statut'] === Op::QUALIFIEE && $op['preuve_type'] === Op::PREUVE_OP_BEAC
                && isset($parCle[$preuve]) && !isset($reserves[$preuve])
            ) {
                $reserves[$preuve] = true;
                $servies[$i] = true;
                $ops[$i] = $this->appliquerPaiement($op, $parCle[$preuve], $codesBeac);
            }
        }

        $paires = [];
        foreach ($ops as $i => $op) {
            if (isset($servies[$i]) || !in_array($op['statut'], [Op::A_QUALIFIER, Op::QUALIFIEE, Op::RETENUE], true)) {
                continue;
            }
            $candidats = array_unique(array_merge(
                $parReglement[self::numero($op['n_regl'] ?? null) ?? ''] ?? [],
                $parMontant[self::somme('0', (string) $op['montant'])] ?? [],
            ));
            foreach ($candidats as $cle) {
                if (isset($reserves[$cle])) {
                    continue;
                }
                $score = self::scorePaire($op, $parCle[$cle]);
                if ($score > 0) {
                    $paires[] = [
                        'score' => $score,
                        'transit' => $op['transit'] ? 1 : 0,
                        'ecart' => self::ecartJours($op['d_cpta'] ?? null, $parCle[$cle]['d_cpta'] ?? $parCle[$cle]['d_oper'] ?? null),
                        'i' => $i,
                        'cle' => $cle,
                    ];
                }
            }
        }
        usort($paires, static fn (array $a, array $b): int => [$b['score'], $b['transit'], $a['ecart'], $ops[$a['i']]['cle'], $a['cle']]
            <=> [$a['score'], $a['transit'], $b['ecart'], $ops[$b['i']]['cle'], $b['cle']]);

        foreach ($paires as $p) {
            if (isset($servies[$p['i']]) || isset($reserves[$p['cle']])) {
                continue;
            }
            $servies[$p['i']] = true;
            $reserves[$p['cle']] = true;
            $ops[$p['i']] = $this->appliquerPaiement($ops[$p['i']], $parCle[$p['cle']], $codesBeac);
        }

        return $ops;
    }

    /**
     * @param array<string, mixed>  $op
     * @param array<string, mixed>  $paiement
     * @param array<string, string> $codesBeac
     *
     * @return array<string, mixed>
     */
    private function appliquerPaiement(array $op, array $paiement, array $codesBeac): array
    {
        $op['beac_cle'] = (string) $paiement['cle'];
        $op['score'] = self::scorePaire($op, $paiement) ?: null;
        $op['type_propose'] = $op['transit'] ? ($codesBeac[trim((string) $paiement['code_motif'])] ?? null) : null;

        return $op;
    }

    /**
     * Score de correspondance IG ↔ OP BEAC : n° de règlement 100 ; montant et date 70 ;
     * montant et matricule 50 ; sinon 0.
     *
     * @param array<string, mixed> $op
     * @param array<string, mixed> $paiement
     */
    private static function scorePaire(array $op, array $paiement): int
    {
        $reglement = self::numero($op['n_regl'] ?? null);
        if ($reglement !== null && $reglement === self::numero($paiement['n_regl'] ?? null)) {
            return 100;
        }
        if (bccomp(self::somme('0', (string) $op['montant']), self::somme('0', (string) $paiement['montant']), 2) !== 0) {
            return 0;
        }
        $date = $op['d_cpta'] ?? null;
        if ($date !== null && ($date === ($paiement['d_cpta'] ?? null) || $date === ($paiement['d_oper'] ?? null))) {
            return 70;
        }
        $matricule = self::matricule($op['matricule'] ?? null);
        if ($matricule !== null && $matricule === self::matricule($paiement['n_mattir'] ?? null)) {
            return 50;
        }

        return 0;
    }

    // ------------------------------------------------------------------ décisions

    /**
     * @param array<string, mixed>              $op
     * @param array<string, mixed>              $donnees      type, preuve {genre, reference} (vide = proposition)
     * @param array<string, true>               $comptesTransit
     * @param list<string>                      $typesSrot
     * @param array<string, array<string, mixed>> $paiements
     * @param array<string, int>                $preuvesPrises clé OP BEAC → opération qui la porte
     *
     * @return array<string, mixed>
     */
    private function valeursQualification(
        array $op,
        array $donnees,
        array $comptesTransit,
        array $typesSrot,
        array $paiements,
        array $preuvesPrises,
    ): array {
        if (!isset($comptesTransit[(string) $op['compte']]) || !in_array($op['statut'], [Op::A_QUALIFIER, Op::QUALIFIEE], true)) {
            throw new DonneesInvalidesException('Seul un transfert à qualifier peut être validé.');
        }
        $type = trim((string) ($donnees['type'] ?? '')) ?: (string) ($op['type_propose'] ?? '');
        if (!in_array($type, $typesSrot, true)) {
            throw DonneesInvalidesException::pourChamps(['type' => $type === ''
                ? 'Choisissez le type de recette : aucune proposition OP BEAC.'
                : sprintf('Type « %s » inconnu ou sans ligne SROT.', $type)]);
        }

        $preuve = is_array($donnees['preuve'] ?? null) ? $donnees['preuve'] : [];
        $genre = (string) ($preuve['genre'] ?? '');
        $reference = trim((string) ($preuve['reference'] ?? ''));
        if ($genre === '' && $reference === '') {
            [$genre, $reference] = [Op::PREUVE_OP_BEAC, (string) ($op['beac_cle'] ?? '')];
        }
        if ($genre === Op::PREUVE_OP_BEAC) {
            if ($reference === '' || !isset($paiements[$reference])) {
                throw DonneesInvalidesException::pourChamps(['preuve' => 'La preuve est obligatoire : choisissez un paiement OP BEAC ou saisissez une référence de relevé BGFI.']);
            }
            $porteur = $preuvesPrises[$reference] ?? null;
            if ($porteur !== null && $porteur !== (int) $op['id']) {
                throw DonneesInvalidesException::pourChamps(['preuve' => 'Ce paiement OP BEAC justifie déjà un autre transfert.']);
            }
        } elseif ($genre === Op::PREUVE_BGFI) {
            if ($reference === '' || mb_strlen($reference) > 255) {
                throw DonneesInvalidesException::pourChamps(['preuve' => 'Saisissez la référence du relevé BGFI (255 caractères au plus).']);
            }
        } else {
            throw DonneesInvalidesException::pourChamps(['preuve' => 'Preuve inconnue : OP BEAC ou relevé BGFI.']);
        }

        return [
            'decision' => Op::DECISION_VALIDEE,
            'type_decide' => $type,
            'preuve' => $reference,
            'preuve_type' => $genre,
            'motif' => null,
        ];
    }

    /**
     * @param array<string, mixed> $op
     *
     * @return array<string, mixed>
     */
    private function valeursEcart(array $op, string $motif): array
    {
        if (in_array($op['statut'], [Op::ECARTEE_NON_PETROLIERE, Op::ECARTEE_DOUBLON, Op::ECARTEE_NON_QUALIFIEE], true)) {
            throw new DonneesInvalidesException('Cette opération est déjà écartée automatiquement.');
        }

        return ['decision' => Op::DECISION_ECARTEE, 'type_decide' => null, 'preuve' => null, 'preuve_type' => null, 'motif' => $motif];
    }

    /**
     * @param array<string, mixed> $op
     *
     * @return array<string, mixed>
     */
    private function valeursDoublon(array $op, bool $annuler): array
    {
        $estDoublon = $op['statut'] === Op::ECARTEE_DOUBLON || (bool) $op['doublon_annule'];
        if (!$estDoublon) {
            throw new DonneesInvalidesException('Cette opération n’est pas un doublon proposé.');
        }

        return ['doublon_annule' => $annuler];
    }

    /**
     * @param array<string, mixed> $op
     *
     * @return array<string, mixed>
     */
    private function valeursExceptionnelle(array $op, bool $valeur): array
    {
        if ($valeur && !in_array($op['statut'], self::RETENUES, true)) {
            throw new DonneesInvalidesException('Seule une opération retenue peut être marquée exceptionnelle.');
        }

        return ['exceptionnelle' => $valeur];
    }

    /**
     * @return array<string, int> clé OP BEAC → opération qualifiée qui la porte en preuve
     */
    private function preuvesOpBeacPrises(int $executionId): array
    {
        $out = [];
        foreach ($this->repository->listerPourCodage($executionId) as $op) {
            if ($op['decision'] === Op::DECISION_VALIDEE && $op['preuve_type'] === Op::PREUVE_OP_BEAC && $op['preuve'] !== null) {
                $out[(string) $op['preuve']] = (int) $op['id'];
            }
        }

        return $out;
    }

    // ------------------------------------------------------------------ contrôle OP BEAC

    /**
     * @param list<array<string, mixed>> $agregats
     * @param list<array<string, mixed>> $paiements
     * @param list<string>               $rapproches
     * @param array<string, mixed>       $referentiel
     *
     * @return array<string, mixed>
     */
    private function controleOpBeac(array $agregats, array $paiements, array $rapproches, array $referentiel): array
    {
        $gespof = [];
        foreach ($agregats as $a) {
            $gespof[$a['type']] = self::somme($gespof[$a['type']] ?? '0', $a['montant']);
        }
        $beac = [];
        foreach ($paiements as $p) {
            $type = $referentiel['codes_beac'][trim((string) $p['code_motif'])] ?? null;
            if ($type !== null) {
                $beac[$type] = self::somme($beac[$type] ?? '0', (string) $p['montant']);
            }
        }

        $lignes = [];
        $totaux = ['op_beac' => '0.00', 'gespof' => '0.00'];
        foreach ($referentiel['types'] as $code => $t) {
            if (!isset($gespof[$code]) && !isset($beac[$code]) && !($t['actif'] && $t['ligne_srot'] !== null)) {
                continue;
            }
            $o = self::somme('0', $beac[$code] ?? '0');
            $g = self::somme('0', $gespof[$code] ?? '0');
            $totaux['op_beac'] = self::somme($totaux['op_beac'], $o);
            $totaux['gespof'] = self::somme($totaux['gespof'], $g);
            $lignes[] = [
                'type' => $code,
                'libelle' => $t['libelle'],
                'op_beac' => $o,
                'gespof' => $g,
                'ecart' => bcsub($g, $o, 2),
            ];
        }

        $utilises = array_flip($rapproches);
        $nonRapproches = [];
        foreach ($paiements as $p) {
            if (!isset($utilises[(string) $p['cle']])) {
                $nonRapproches[] = $this->serialiserPaiement($p, $referentiel);
            }
        }

        return [
            'types' => $lignes,
            'non_rapproches' => $nonRapproches,
            'total_op_beac' => $totaux['op_beac'],
            'total_gespof' => $totaux['gespof'],
            'ecart' => bcsub($totaux['gespof'], $totaux['op_beac'], 2),
        ];
    }

    // ------------------------------------------------------------------ extraction Oracle

    /**
     * @param list<string> $comptes
     *
     * @return list<array<string, mixed>>
     */
    private function lireOperationsIg(PlageDates $plage, array $comptes): array
    {
        $cible = self::LECTURE_IG.'-'.substr(md5(implode(',', $comptes)), 0, 8);
        $debut = $plage->debut->format('d/m/Y');
        $fin = $plage->fin->format('d/m/Y');

        $lignes = $this->oracleCache->obtenir(
            SofOracleLignesCache::cleLecture($cible, $plage->debut, $plage->fin),
            function () use ($debut, $fin, $comptes): array {
                try {
                    $brutes = $this->scriptPoolSof->extraireRecettesPetrolieresVidr($debut, $fin, $comptes);
                } catch (\Throwable $e) {
                    throw new LectureOracleException('Extraction IG des recettes pétrolières impossible : '.$e->getMessage());
                }

                return array_map(fn (array $l): array => self::normaliserIg($l), $brutes);
            },
            true,
            SofOracleLignesCache::tagsLecture($cible, $plage->debut, $plage->fin),
        );

        // Clés uniques (une clé ne peut être insérée deux fois dans la même extraction).
        $vues = [];
        foreach ($lignes as $i => $l) {
            $cle = $l['cle'];
            $n = ($vues[$cle] ?? 0) + 1;
            $vues[$cle] = $n;
            if ($n > 1) {
                $lignes[$i]['cle'] = mb_substr($cle, 0, 90).'#'.$n;
            }
        }

        return $lignes;
    }

    /**
     * @param list<string> $codes
     *
     * @return list<array<string, mixed>>
     */
    private function lirePaiementsOpBeac(PlageDates $plage, array $codes): array
    {
        sort($codes, \SORT_STRING);
        if ($codes === []) {
            return [];
        }
        $cible = self::LECTURE_BEAC.'-'.substr(md5(implode(',', $codes)), 0, 8);
        $debut = $plage->debut->format('d/m/Y');
        $fin = $plage->fin->format('d/m/Y');

        return $this->oracleCache->obtenir(
            SofOracleLignesCache::cleLecture($cible, $plage->debut, $plage->fin),
            function () use ($debut, $fin, $codes): array {
                try {
                    $brutes = $this->scriptPoolSof->extraireRecettesPetrolieresPaiementsOpBeac($debut, $fin, $codes);
                } catch (\Throwable $e) {
                    throw new LectureOracleException('Extraction des paiements OP BEAC impossible : '.$e->getMessage());
                }

                return array_map(static fn (array $l): array => self::normaliserPaiement($l), $brutes);
            },
            true,
            SofOracleLignesCache::tagsLecture($cible, $plage->debut, $plage->fin),
        );
    }

    /**
     * @param array<string, mixed> $l ligne Oracle (requête model-automatise-recettes-petroliere-vidr.sql)
     *
     * @return array<string, mixed>
     */
    private static function normaliserIg(array $l): array
    {
        $l = array_change_key_case($l, \CASE_UPPER);
        $dCpta = self::date($l['D_CPTA'] ?? null);
        $nRegl = self::texte($l['N_REGL'] ?? null, 32);
        $compte = self::texte($l['C_IT'] ?? null, 40) ?? '';
        $nature = self::texte($l['C_NAT'] ?? null, 16);
        $matricule = self::texte($l['N_MATTIR'] ?? null, 64);
        $montant = self::montant($l['M_REGL'] ?? null);
        $parties = [self::texte($l['C_PCA'] ?? null), $dCpta !== null ? str_replace('-', '', $dCpta) : null, $nRegl, self::texte($l['N_LIG_R'] ?? null)];
        $cle = in_array(null, $parties, true)
            ? implode('|', ['X', $matricule, $nRegl, $montant, $dCpta, $compte, $nature])
            : implode('|', $parties);

        return [
            'cle' => mb_substr($cle, 0, 96),
            'd_cpta' => $dCpta,
            'n_regl' => $nRegl,
            'n_op' => self::texte($l['N_OP'] ?? null, 32),
            'compte' => $compte,
            'nature' => $nature,
            'matricule' => $matricule,
            'tiers' => self::texte($l['L_TIERS'] ?? null, 255) ?? self::texte($l['L_NP'] ?? null, 255),
            'montant' => $montant,
            'disponibilite' => self::texte($l['C_NOP'] ?? null, 1),
        ];
    }

    /**
     * @param array<string, mixed> $l ligne Oracle (requête petrole-op-beac-paiements.sql)
     *
     * @return array<string, mixed>
     */
    private static function normaliserPaiement(array $l): array
    {
        $l = array_change_key_case($l, \CASE_UPPER);
        $dOper = self::date($l['D_OPER'] ?? null);

        return [
            'cle' => implode('|', [self::texte($l['ORIG'] ?? null) ?? '', self::texte($l['N_DOC'] ?? null) ?? '', $dOper !== null ? str_replace('-', '', $dOper) : '']),
            'd_oper' => $dOper,
            'd_cpta' => self::date($l['D_CPTA'] ?? null),
            'code_motif' => self::texte($l['CODE_MOTIF'] ?? null) ?? '',
            'libelle_motif' => self::texte($l['LIBELLE_MOTIF'] ?? null),
            'montant' => self::montant($l['MONTANT'] ?? null),
            'n_regl' => self::texte($l['N_REGL'] ?? null),
            'n_mattir' => self::texte($l['N_MATTIR'] ?? null),
            'tiers' => self::texte($l['L_TIERS'] ?? null, 255),
            'reference' => self::texte($l['C_REF'] ?? null),
        ];
    }

    // ------------------------------------------------------------------ sérialisation

    /**
     * @return array<string, mixed>
     */
    private function serialiserExecution(ExecutionPetrole $e): array
    {
        return [
            'id' => $e->getId(),
            'debut' => $e->getDateDebut()->format('Y-m-d'),
            'fin' => $e->getDateFin()->format('Y-m-d'),
            'statut' => $e->getStatut(),
            'statut_libelle' => $e->estCloturee() ? 'Clôturée' : 'Ouverte',
            'extrait_le' => $e->getExtraitLe()?->format(\DateTimeInterface::ATOM),
            'extrait_par' => $e->getExtraitPar(),
            'cloture_le' => $e->getClotureLe()?->format(\DateTimeInterface::ATOM),
            'cloture_par' => $e->getCloturePar(),
            'paiements_op_beac' => count($e->getPaiementsBeac()),
        ];
    }

    /**
     * @param array<string, mixed>                $l
     * @param array<string, mixed>                $referentiel
     * @param array<string, array<string, mixed>> $paiements
     *
     * @return array<string, mixed>
     */
    private function serialiserOperation(array $l, array $referentiel, array $paiements): array
    {
        $types = $referentiel['types'];
        $statut = (string) $l['statut'];
        $paiement = $l['beac_cle'] !== null ? ($paiements[(string) $l['beac_cle']] ?? null) : null;
        $preuve = null;
        if ($l['preuve'] !== null) {
            $preuve = $l['preuve_type'] === Op::PREUVE_OP_BEAC
                ? ['genre' => Op::PREUVE_OP_BEAC, 'libelle' => 'OP BEAC', 'reference' => (string) $l['preuve'], 'detail' => isset($paiements[(string) $l['preuve']]) ? self::libellePaiement($paiements[(string) $l['preuve']]) : null]
                : ['genre' => Op::PREUVE_BGFI, 'libelle' => 'Relevé BGFI', 'reference' => (string) $l['preuve'], 'detail' => (string) $l['preuve']];
        }

        return [
            'id' => (int) $l['id'],
            'date' => $l['d_cpta'],
            'n_regl' => $l['n_regl'],
            'compte' => $l['compte'],
            'nature' => $l['nature'],
            'couple' => self::couple((string) $l['compte'], $l['nature']),
            'matricule' => $l['matricule'],
            'societe' => $l['societe_nom'],
            'tiers' => $l['tiers'],
            'montant' => self::somme('0', (string) $l['montant']),
            'mode' => match ($l['disponibilite']) {
                'N' => 'Numéraire',
                'B' => 'Bancaire',
                default => $l['disponibilite'],
            },
            'type' => $l['type_code'],
            'type_libelle' => $l['type_code'] !== null ? ($types[$l['type_code']]['libelle'] ?? $l['type_code']) : null,
            'statut' => $statut,
            'statut_libelle' => self::LIBELLES_STATUT[$statut] ?? $statut,
            'motif' => match ($statut) {
                Op::ECARTEE_NON_PETROLIERE => 'Matricule absent des sociétés pétrolières ou société inactive.',
                Op::ECARTEE_NON_QUALIFIEE => 'Non qualifiée à la clôture.',
                Op::ECARTEE_DOUBLON => 'Doublon d’un transfert déjà compté.',
                Op::HORS_COUPLE => 'Nature sans couple dans le référentiel.',
                default => $l['motif'],
            },
            'proposition' => $l['beac_cle'] !== null ? [
                'score' => $l['score'] !== null ? (int) $l['score'] : null,
                'type' => $l['type_propose'],
                'type_libelle' => $l['type_propose'] !== null ? ($types[$l['type_propose']]['libelle'] ?? $l['type_propose']) : null,
                'paiement' => $paiement !== null ? $this->serialiserPaiement($paiement, $referentiel) : null,
            ] : null,
            'preuve' => $preuve,
            'decision' => $l['decision'],
            'decide_par' => $l['decide_par'],
            'decide_le' => $l['decide_le'] !== null ? (new \DateTimeImmutable((string) $l['decide_le']))->format(\DateTimeInterface::ATOM) : null,
            'exceptionnelle' => (bool) $l['exceptionnelle'],
            'doublon_annule' => (bool) $l['doublon_annule'],
            'doublon_de' => $l['doublon_id'] !== null ? [
                'id' => (int) $l['doublon_id'],
                'couple' => self::couple((string) $l['doublon_compte'], $l['doublon_nature']),
                'n_regl' => $l['doublon_n_regl'],
                'date' => $l['doublon_d_cpta'],
                'montant' => self::somme('0', (string) $l['doublon_montant']),
                'type_libelle' => $l['doublon_type'] !== null ? ($types[$l['doublon_type']]['libelle'] ?? $l['doublon_type']) : null,
            ] : null,
        ];
    }

    /**
     * @param array<string, mixed> $p
     * @param array<string, mixed> $referentiel
     *
     * @return array<string, mixed>
     */
    private function serialiserPaiement(array $p, array $referentiel): array
    {
        $type = $referentiel['codes_beac'][trim((string) $p['code_motif'])] ?? null;

        return [
            'cle' => $p['cle'],
            'date' => $p['d_oper'],
            'n_regl' => $p['n_regl'],
            'matricule' => $p['n_mattir'],
            'tiers' => $p['tiers'],
            'montant' => $p['montant'],
            'motif' => trim(($p['code_motif'] ?? '').' '.($p['libelle_motif'] ?? '')),
            'type' => $type,
            'type_libelle' => $type !== null ? ($referentiel['types'][$type]['libelle'] ?? $type) : null,
            'libelle' => self::libellePaiement($p),
        ];
    }

    /**
     * Paiements proposables en preuve (ceux qu'aucun transfert qualifié ne porte déjà).
     *
     * @param array<string, mixed> $referentiel
     *
     * @return list<array<string, mixed>>
     */
    private function paiementsPourChoix(ExecutionPetrole $execution, array $referentiel): array
    {
        $prises = $this->preuvesOpBeacPrises((int) $execution->getId());

        return array_values(array_map(
            fn (array $p): array => $this->serialiserPaiement($p, $referentiel) + ['pris' => isset($prises[(string) $p['cle']])],
            $execution->getPaiementsBeac(),
        ));
    }

    // ------------------------------------------------------------------ outils

    /**
     * @param array<string, mixed> $requete
     * @param array<string, mixed> $referentiel
     *
     * @return array<string, mixed>
     */
    private function filtres(array $requete, array $referentiel): array
    {
        $statuts = [];
        foreach (array_filter(array_map('trim', explode(',', (string) ($requete['statut'] ?? '')))) as $s) {
            if ($s === 'ECARTEES') {
                array_push($statuts, ...self::ECARTEES);
            } elseif ($s === 'RETENUES') {
                array_push($statuts, ...self::RETENUES);
            } elseif (isset(self::LIBELLES_STATUT[$s])) {
                $statuts[] = $s;
            }
        }
        $vue = (string) ($requete['vue'] ?? '');

        return [
            'statuts' => array_values(array_unique($statuts)),
            'type' => self::texte($requete['type'] ?? null),
            'societe' => self::texte($requete['societe'] ?? null),
            'compte' => self::texte($requete['compte'] ?? null),
            'nature' => array_key_exists('nature', $requete) && $requete['nature'] !== null ? trim((string) $requete['nature']) : null,
            'recherche' => self::texte($requete['recherche'] ?? null),
            'comptes' => $vue === 'transferts' ? array_keys($this->comptesTransit($referentiel)) : [],
            'doublons' => $vue === 'doublons',
        ];
    }

    /**
     * Comptes dont le couple porte un type sans ligne SROT (transferts à qualifier).
     *
     * @param array<string, mixed> $referentiel
     *
     * @return array<string, true>
     */
    private function comptesTransit(array $referentiel): array
    {
        $out = [];
        foreach ($referentiel['couples'] as $c) {
            $type = $referentiel['types'][$c['type']] ?? null;
            if ($type !== null && $type['actif'] && $type['ligne_srot'] === null) {
                $out[$c['compte']] = true;
            }
        }

        return $out;
    }

    /**
     * Types vers lesquels un transfert peut être qualifié (actifs, avec une ligne SROT).
     *
     * @param array<string, mixed> $referentiel
     *
     * @return list<array{valeur: string, libelle: string, ligne_srot: string}>
     */
    private function typesQualification(array $referentiel): array
    {
        $out = [];
        foreach ($referentiel['types'] as $t) {
            if ($t['actif'] && $t['ligne_srot'] !== null) {
                $out[] = ['valeur' => $t['code'], 'libelle' => $t['libelle'], 'ligne_srot' => $t['ligne_srot']];
            }
        }

        return $out;
    }

    private function executionOuverte(PlageDates $plage): ExecutionPetrole
    {
        $execution = $this->repository->trouverExecution($plage->debut, $plage->fin);
        if ($execution === null) {
            throw new DonneesInvalidesException('Aucune extraction pour cette période : lancez d’abord « Extraire ».');
        }
        if ($execution->estCloturee()) {
            throw new DonneesInvalidesException('Cette période est clôturée : elle n’est plus modifiable.');
        }

        return $execution;
    }

    /**
     * @param array<string, array{statut: string, libelle: string, nombre: int, montant: string}> $statuts
     *
     * @return array<string, mixed>
     */
    private static function conservation(array $statuts): array
    {
        $groupe = static function (array $codes) use ($statuts): string {
            $total = '0.00';
            foreach ($codes as $c) {
                $total = self::somme($total, $statuts[$c]['montant']);
            }

            return $total;
        };
        $extrait = $groupe(array_keys(self::LIBELLES_STATUT));
        $retenu = $groupe(self::RETENUES);
        $ecarte = $groupe(self::ECARTEES);
        $horsCouple = $statuts[Op::HORS_COUPLE]['montant'];
        $aQualifier = $statuts[Op::A_QUALIFIER]['montant'];
        $ecart = bcsub($extrait, self::somme(self::somme($retenu, $ecarte), self::somme($horsCouple, $aQualifier)), 2);

        return [
            'extrait' => $extrait,
            'retenu' => $retenu,
            'ecarte' => $ecarte,
            'hors_couple' => $horsCouple,
            'a_qualifier' => $aQualifier,
            'ecart' => $ecart,
            'equilibre' => bccomp($ecart, '0', 2) === 0,
        ];
    }

    /**
     * @param array<string, list<array{compte: string, nature: ?string, type: string}>> $couples
     */
    private static function typeDuCouple(array $couples, string $compte, ?string $nature): ?string
    {
        $toutes = null;
        foreach ($couples[$compte] ?? [] as $c) {
            if ($c['nature'] === null) {
                $toutes ??= $c['type'];
            } elseif ($nature !== null && ComptesPetroleReferentiel::naturesEgales($c['nature'], $nature)) {
                return $c['type'];
            }
        }

        return $toutes;
    }

    /**
     * Matricule de la société retenue (principale si rattachée), ou null si absente ou inactive.
     *
     * @param array<string, array<string, mixed>> $societes par matricule normalisé
     */
    private static function societe(array $societes, ?string $matricule): ?string
    {
        $cle = self::matricule($matricule);
        $societe = $cle !== null ? ($societes[$cle] ?? null) : null;
        if ($societe === null || !$societe['actif']) {
            return null;
        }

        return $societe['principale'] ?? $societe['matricule'];
    }

    /** Matricule comparable : chiffres seuls, sans zéros à gauche (« 049372M » = « 49372 »). */
    public static function matricule(?string $valeur): ?string
    {
        $brut = trim((string) $valeur);
        if ($brut === '') {
            return null;
        }
        $chiffres = preg_replace('/\D/', '', $brut) ?? '';
        $cle = $chiffres !== '' ? ltrim($chiffres, '0') : mb_strtoupper($brut);

        return $cle !== '' ? $cle : '0';
    }

    private static function numero(?string $valeur): ?string
    {
        $chiffres = preg_replace('/\D/', '', trim((string) $valeur)) ?? '';
        $chiffres = ltrim($chiffres, '0');

        return $chiffres !== '' ? $chiffres : null;
    }

    private static function classe(string $compte): string
    {
        return substr(trim($compte), 0, 2);
    }

    /**
     * NIF affiché dans le RD Model = matricule + clé_NIF (ex. 790335 + E → 790335E).
     *
     * @param array{nif?: ?string, nom?: string}|null $societe
     */
    private static function nifSociete(?array $societe, string $matricule): string
    {
        $cleNif = trim((string) ($societe['nif'] ?? ''));
        $base = trim($matricule);
        if ($base !== '' && $cleNif !== '') {
            // Évite un doublon si le matricule contient déjà la clé (ex. import « 790335E »).
            if (str_ends_with(mb_strtoupper($base), mb_strtoupper($cleNif))) {
                return $base;
            }

            return $base.$cleNif;
        }

        return $base !== '' ? $base : $cleNif;
    }

    private static function couple(string $compte, ?string $nature): string
    {
        return $nature !== null && $nature !== '' ? sprintf('%s N%s', $compte, $nature) : $compte;
    }

    private static function ecartJours(?string $a, ?string $b): int
    {
        if ($a === null || $b === null) {
            return \PHP_INT_MAX;
        }

        return (int) abs((new \DateTimeImmutable($a))->diff(new \DateTimeImmutable($b))->days);
    }

    private static function somme(string $a, string $b): string
    {
        return bcadd($a, is_numeric($b) ? $b : '0', 2);
    }

    /**
     * @param list<string> $montants
     */
    private static function total(array $montants): string
    {
        return array_reduce($montants, static fn (string $t, string $m): string => self::somme($t, $m), '0.00');
    }

    /**
     * @param array<string, mixed> $p
     */
    private static function libellePaiement(array $p): string
    {
        $date = $p['d_oper'] ?? null;

        return trim(sprintf(
            'OP BEAC %s%s · %s FCFA',
            $p['n_regl'] !== null ? 'règlement '.$p['n_regl'] : (string) $p['cle'],
            $date !== null ? ' du '.(new \DateTimeImmutable((string) $date))->format('d/m/Y') : '',
            number_format((float) $p['montant'], 0, ',', ' '),
        ));
    }

    /**
     * @param array<string, mixed> $op
     *
     * @return array<string, mixed>
     */
    private static function etatDecision(array $op): array
    {
        return [
            'statut' => $op['statut'],
            'type' => $op['type_code'],
            'decision' => $op['decision'],
            'type_decide' => $op['type_decide'],
            'preuve' => $op['preuve'],
            'preuve_type' => $op['preuve_type'],
            'motif' => $op['motif'],
            'doublon_annule' => (bool) $op['doublon_annule'],
            'exceptionnelle' => (bool) $op['exceptionnelle'],
        ];
    }

    private static function date(mixed $valeur): ?string
    {
        if ($valeur instanceof \DateTimeInterface) {
            return $valeur->format('Y-m-d');
        }
        $brut = trim((string) $valeur);
        if ($brut === '') {
            return null;
        }
        foreach (['d/m/Y', 'Y-m-d', 'Y-m-d H:i:s', 'd/m/Y H:i:s'] as $format) {
            $date = \DateTimeImmutable::createFromFormat('!'.$format, $brut);
            if ($date instanceof \DateTimeImmutable) {
                return $date->format('Y-m-d');
            }
        }

        return null;
    }

    private static function texte(mixed $valeur, ?int $longueur = null): ?string
    {
        if ($valeur === null) {
            return null;
        }
        $texte = trim((string) $valeur);
        if ($texte === '') {
            return null;
        }

        return $longueur !== null ? mb_substr($texte, 0, $longueur) : $texte;
    }

    private static function montant(mixed $valeur): string
    {
        $brut = is_string($valeur) ? str_replace([' ', ','], ['', '.'], $valeur) : $valeur;

        return is_numeric($brut) ? bcadd((string) $brut, '0', 2) : '0.00';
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
