<?php

declare(strict_types=1);

namespace App\Module\ServiceOperationsFinancieres\Recettes\Fiscales;

use App\Module\ServiceOperationsFinancieres\Commun\Audit\JournalAuditService;
use App\Module\ServiceOperationsFinancieres\Commun\Oracle\LectureOracleException;
use App\Module\ServiceOperationsFinancieres\Commun\Oracle\ScriptPoolSof;
use App\Module\ServiceOperationsFinancieres\Commun\Oracle\SofOracleLignesCache;
use App\Module\ServiceOperationsFinancieres\Commun\Support\ExtractionConcurrente;
use App\Module\ServiceOperationsFinancieres\Commun\Support\PlageDates;
use App\Module\ServiceOperationsFinancieres\Entite\Recette\ExecutionFiscale;
use App\Module\ServiceOperationsFinancieres\Entite\Recette\OperationFiscale as Op;
use App\Module\ServiceOperationsFinancieres\Entite\Recette\SaisieFiscale;
use App\Module\ServiceOperationsFinancieres\Entite\Referentiel\GroupeCompteFiscal;
use App\Module\ServiceOperationsFinancieres\Entite\Referentiel\ParametreFiscal;
use App\Module\ServiceOperationsFinancieres\Enum\ModeRecouvrement;
use App\Module\ServiceOperationsFinancieres\Recettes\Fiscales\Support\ImpotsNomenclature;
use App\Module\ServiceOperationsFinancieres\Referentiels\Parametrable\Support\CompositionNomenclature;
use App\Module\ServiceOperationsFinancieres\Referentiels\Repository\ReferentielFiscalRepository;
use App\Module\ServiceOperationsFinancieres\Srot\Service\RdModelCumulService;
use App\Module\ServiceOperationsFinancieres\Srot\Support\NomenclatureSrotLoader;
use App\Module\ServiceOperationsFinancieres\Srot\Support\SrotAgregats;
use App\Shared\Entite\Utilisateur;
use App\Shared\Exception\DonneesInvalidesException;
use Symfony\Bundle\SecurityBundle\Security;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\Lock\LockFactory;

/**
 * Chaîne des recettes fiscales d'une période, de l'extraction Oracle au report SROT.
 *
 *  1. extraction des comptes du référentiel « Recettes fiscales » (N et B ; toute disponibilité
 *     pour les comptes « disponibilité d'ordre ») ;
 *  2. statut de chaque opération : écartée par l'agent, pétrole (n° de règlement retenu par la
 *     chaîne pétrole, ou transfert dont elle a retenu la prise en charge), prise en charge sans nature, contrôle ou contentieux (si le paramètre est
 *     actif), prise en charge de transfert, sinon retenue. Aucune n'est supprimée :
 *     extrait = retenu + écarté ;
 *  3. appariement : un transfert prend la nature de la première prise en charge de transfert libre
 *     de même matricule et même montant, ou de celle choisie par l'agent ;
 *  4. code RF et ligne SROT : table du groupe du compte × nature, dans le référentiel ; sans
 *     nature ou nature inconnue : recettes à répartir ;
 *  5. report SROT par ligne et par mois : chaîne (ou reprise d'une saisie antérieure) + ajustement.
 *
 * Aucun compte, code RF, ligne SROT, mode de règlement ni préfixe en dur : tout vient du référentiel.
 *
 * @phpstan-import-type ReferentielFiscal from ReferentielFiscalRepository
 */
final class TraitementFiscalService
{
    /** Source des lignes fléchées écrites par le report SROT. */
    public const SOURCE_FLECHAGE = 'fiscal_traitement';

    /** Ancien report du fichier DGI, remplacé par la chaîne. */
    private const SOURCES_REMPLACEES = ['dgi'];

    public const PAR_PAGE_AUTORISES = [10, 25, 50, 100];
    private const PAR_PAGE_DEFAUT = 25;

    private const LECTURE = 'fiscal-traitement-ig';
    private const VERROU = 'sof_fiscal_traitement';

    /** Ligne « Montant Impôt RD » du RD Model › Recettes (contrôle, sans code SROT). */
    private const LIGNE_RD_CONTROLE_IMPOTS = 106;

    public const LIBELLES_STATUT = [
        Op::RETENUE => 'Retenue',
        Op::ECARTEE_PETROLE => 'Écartée · pétrole',
        Op::ECARTEE_SANS_NATURE => 'Écartée · prise en charge sans nature',
        Op::ECARTEE_CONTROLE => 'Écartée · contrôle ou contentieux',
        Op::ECARTEE_PEC_TRANSFERT => 'Écartée · prise en charge de transfert',
        Op::ECARTEE_MOTIF => 'Écartée · motif saisi',
    ];

    private const LIBELLES_ANOMALIE = [
        Op::ANOMALIE_SANS_PEC => 'Transfert sans prise en charge',
        Op::ANOMALIE_NATURE_INCONNUE => 'Nature inconnue',
        Op::ANOMALIE_NATURE_PETROLIERE => 'Nature pétrolière',
    ];

    /** Disponibilité → mode de recouvrement, quand le mode de règlement n'est pas au référentiel. */
    private const MODE_PAR_DISPONIBILITE = ['N' => ModeRecouvrement::NUMERAIRE, 'B' => ModeRecouvrement::BANCAIRE];

    private const TRIS = [
        'date' => 'o.d_cpta %s, o.id',
        'montant' => 'o.montant %s, o.d_cpta, o.id',
        'compte' => 'o.compte %s, o.d_cpta, o.id',
        'ligne_srot' => 'o.ligne_srot %s NULLS LAST, o.montant DESC, o.id',
    ];

    private const MOIS = ['Janvier', 'Février', 'Mars', 'Avril', 'Mai', 'Juin', 'Juillet', 'Août', 'Septembre', 'Octobre', 'Novembre', 'Décembre'];

    public function __construct(
        private readonly TraitementFiscalRepository $repository,
        private readonly ReferentielFiscalRepository $referentiel,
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
     * Synthèse de la période : montants par statut, conservation, état de la chaîne pétrole, alertes.
     *
     * @return array<string, mixed>
     */
    public function synthese(PlageDates $plage): array
    {
        $execution = $this->repository->trouverExecution($plage->debut, $plage->fin);
        $referentiel = $this->referentiel->referentielComplet();
        $petrole = $this->repository->etatPetrole($plage->debut, $plage->fin);

        $statuts = [];
        foreach (self::LIBELLES_STATUT as $statut => $libelle) {
            $statuts[$statut] = ['statut' => $statut, 'libelle' => $libelle, 'nombre' => 0, 'montant' => '0.00'];
        }
        $retenues = [];
        if ($execution !== null) {
            foreach ($this->repository->totauxParStatut((int) $execution->getId()) as $t) {
                $statuts[$t['statut']]['nombre'] = $t['nombre'];
                $statuts[$t['statut']]['montant'] = self::somme('0', $t['montant']);
            }
            $retenues = $this->repository->retenuesParNature((int) $execution->getId());
        }

        $parLigne = [];
        foreach ($retenues as $r) {
            $parLigne[$r['ligne_srot'] ?? ''] = self::somme($parLigne[$r['ligne_srot'] ?? ''] ?? '0.00', $r['montant']);
        }

        return [
            'periode' => ['debut' => $plage->debutIso(), 'fin' => $plage->finIso()],
            'execution' => $execution !== null ? $this->serialiserExecution($execution) : null,
            'statuts' => array_values($statuts),
            'conservation' => self::conservation($statuts),
            'par_ligne' => $this->serialiserParLigne($parLigne),
            'petrole' => [
                'couverte' => $petrole['couverte'],
                'retenues' => count($petrole['n_regl']),
                'a_qualifier' => ['nombre' => $petrole['a_qualifier']['nombre'], 'montant' => self::somme('0', $petrole['a_qualifier']['montant'])],
            ],
            'a_recalculer' => $execution !== null && $this->motifsRecalcul($execution, $petrole, $referentiel) !== [],
            'natures_a_verifier' => $this->naturesAVerifier($retenues, $referentiel),
            'alertes' => $execution !== null ? $this->alertes($execution, $plage, $petrole, $referentiel, $retenues) : [],
            'message' => $execution === null ? 'Aucune extraction pour cette période. Lancez « Extraire ».' : null,
        ];
    }

    /**
     * Opérations de l'exécution : filtres, recherche, tri, pagination serveur.
     *
     * @param array<string, mixed> $requete
     *
     * @return array<string, mixed>
     */
    public function operations(PlageDates $plage, array $requete): array
    {
        $referentiel = $this->referentiel->referentielComplet();
        [$page, $parPage] = self::pagination($requete);
        $execution = $this->repository->trouverExecution($plage->debut, $plage->fin);
        $resultat = ['lignes' => [], 'total' => 0, 'montant' => '0'];
        if ($execution !== null) {
            $tri = self::TRIS[(string) ($requete['tri'] ?? 'date')] ?? self::TRIS['date'];
            $ordre = sprintf($tri, ($requete['ordre'] ?? 'asc') === 'desc' ? 'DESC' : 'ASC');
            $filtres = $this->filtres($requete, $referentiel);
            $resultat = self::derniere(
                fn (int $p): array => $this->repository->paginerOperations((int) $execution->getId(), $filtres, $ordre, $p, $parPage),
                $page,
                $parPage,
            );
        }

        return [
            'execution' => $execution !== null ? $this->serialiserExecution($execution) : null,
            'lignes' => array_map(fn (array $l): array => $this->serialiserOperation($l, $referentiel), $resultat['lignes']),
            'montant' => self::somme('0', $resultat['montant']),
            'options' => $this->options($referentiel),
        ] + self::metaPage($resultat['total'], $page, $parPage);
    }

    /**
     * Transferts appariés (vue « apparies ») ou sans prise en charge (vue « sans_pec »), du plus
     * gros montant au plus petit, avec les prises en charge libres de même matricule et montant.
     *
     * @param array<string, mixed> $requete
     *
     * @return array<string, mixed>
     */
    public function appariements(PlageDates $plage, array $requete): array
    {
        $referentiel = $this->referentiel->referentielComplet();
        [$page, $parPage] = self::pagination($requete);
        $execution = $this->repository->trouverExecution($plage->debut, $plage->fin);
        $apparies = ($requete['vue'] ?? 'sans_pec') === 'apparies';
        $resultat = ['lignes' => [], 'total' => 0, 'montant' => '0'];
        $candidats = [];
        $autre = ['total' => 0, 'montant' => '0'];
        if ($execution !== null) {
            $id = (int) $execution->getId();
            $comptes = $this->comptesTransfert($referentiel);
            $recherche = (string) ($requete['recherche'] ?? '');
            $resultat = self::derniere(
                fn (int $p): array => $this->repository->paginerTransferts($id, $comptes, $apparies, $recherche, $p, $parPage),
                $page,
                $parPage,
            );
            $autre = $this->repository->paginerTransferts($id, $comptes, !$apparies, $recherche, 1, 1);
            $candidats = $this->repository->candidats($execution, $resultat['lignes']);
        }
        $total = static fn (array $r): array => ['nombre' => $r['total'], 'montant' => self::somme('0', $r['montant'])];

        return [
            'execution' => $execution !== null ? $this->serialiserExecution($execution) : null,
            'vue' => $apparies ? 'apparies' : 'sans_pec',
            'totaux' => [
                'apparies' => $total($apparies ? $resultat : $autre),
                'sans_pec' => $total($apparies ? $autre : $resultat),
            ],
            'lignes' => array_map(fn (array $l): array => $this->serialiserOperation($l, $referentiel) + [
                'candidats' => array_map(
                    fn (array $c): array => $this->serialiserPec($c, $referentiel) + ['mois_suivant' => $c['mois_suivant']],
                    $candidats[$l['id']] ?? [],
                ),
            ], $resultat['lignes']),
        ] + self::metaPage($resultat['total'], $page, $parPage);
    }

    /**
     * Feuille Impôts de l'exercice : par ligne SROT et par mois, montant calculé, ajustement, total,
     * détail par code RF puis nature ; recettes à répartir ; contrôles avec le fichier DGI.
     *
     * @return array<string, mixed>
     */
    public function etatImpots(PlageDates $plage): array
    {
        $annee = (int) $plage->fin->format('Y');
        $referentiel = $this->referentiel->referentielComplet();
        $etat = $this->consolider($this->repository->agregatsRetenus($annee), $this->repository->saisies($annee), $referentiel);

        $executions = $this->repository->executionsEntre(new \DateTimeImmutable($annee.'-01-01'), new \DateTimeImmutable($annee.'-12-31'));
        $mois = [];
        foreach ($executions as $e) {
            for ($d = $e->getDateDebut()->modify('first day of this month'); $d <= $e->getDateFin(); $d = $d->modify('+1 month')) {
                if ((int) $d->format('Y') === $annee) {
                    $mois[(int) $d->format('n')] = true;
                }
            }
        }
        ksort($mois);

        return [
            'annee' => $annee,
            'mois' => self::MOIS,
            'mois_extraits' => array_keys($mois),
            'executions' => array_map(fn (ExecutionFiscale $e): array => $this->serialiserExecution($e), $executions),
            'lignes' => $etat['lignes'],
            'arbre' => self::arbre($etat['lignes']),
            'total' => $etat['total'],
            'non_reporte' => $etat['non_reporte'],
            'a_repartir' => $etat['a_repartir'],
            'saisies' => array_map(static fn (array $s): array => $s + [
                'genre_libelle' => SaisieFiscale::GENRES[$s['genre']] ?? $s['genre'],
            ], $etat['saisies']),
            'controles' => $this->controles($annee),
        ];
    }

    // ------------------------------------------------------------------ écriture

    /**
     * Extraire / Relancer : extraction Oracle, synchronisation (décisions conservées), calcul et
     * report SROT.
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
            $autres = array_filter(
                $this->repository->executionsEntre($plage->debut, $plage->fin),
                static fn (ExecutionFiscale $e): bool => $e !== $execution,
            );
            if ($autres !== []) {
                throw new DonneesInvalidesException(sprintf(
                    'La période recoupe une extraction déjà faite (%s) : les mêmes opérations seraient comptées deux fois.',
                    implode(', ', array_map(
                        static fn (ExecutionFiscale $e): string => $e->getDateDebut()->format('d/m/Y').' – '.$e->getDateFin()->format('d/m/Y'),
                        $autres,
                    )),
                ));
            }
            $lignes = self::clesUniques($this->lireOperations($plage));

            $execution ??= new ExecutionFiscale($plage->debut, $plage->fin);
            $execution->marquerExtraite($this->nomActeur(), new \DateTimeImmutable());
            $this->repository->enregistrer($execution);
            $synchro = $this->repository->synchroniserOperations((int) $execution->getId(), $lignes);
            $this->recalculer($execution);

            $this->journalAuditService->enregistrer(
                'EXTRAIRE',
                'fiscal_execution',
                (string) $execution->getId(),
                $this->acteur(),
                null,
                ['date_debut' => $plage->debutIso(), 'date_fin' => $plage->finIso(), 'operations' => count($lignes)] + $synchro,
            );

            return $this->synthese($plage) + ['extraction' => ['operations' => count($lignes)] + $synchro];
        } finally {
            $verrou->release();
        }
    }

    /**
     * Extraction faite avant celle du pétrole : ses opérations sont comptées dans les impôts.
     * Refait le calcul une fois le pétrole extrait, sans relire Oracle ni toucher aux décisions.
     *
     * @return int|null opérations modifiées, ou null s'il n'y avait rien à refaire
     */
    public function recalculerApresPetrole(PlageDates $plage): ?int
    {
        $verrou = $this->verrous->createLock(self::VERROU, 3600.0);
        $verrou->acquire(true);
        try {
            $execution = $this->repository->trouverExecution($plage->debut, $plage->fin);
            if ($execution === null || $execution->estCloturee()
                || $execution->getPetroleEmpreinte() !== self::empreintePetrole(['n_regl' => []])) {
                return null;
            }
            $petrole = $this->repository->etatPetrole($plage->debut, $plage->fin);
            if (!$petrole['couverte'] || $petrole['n_regl'] === []) {
                return null;
            }
            $nombre = $this->recalculer($execution);
            $this->journalAuditService->enregistrer('RECALCULER', 'fiscal_execution', (string) $execution->getId(), $this->acteur(), null, ['operations_modifiees' => $nombre]);

            return $nombre;
        } finally {
            $verrou->release();
        }
    }

    /**
     * Clôture : refusée tant que la chaîne pétrole de la période n'est pas faite, qu'il y reste des
     * opérations à qualifier, ou que le calcul n'est plus à jour.
     *
     * @return array<string, mixed>
     */
    public function cloturer(PlageDates $plage): array
    {
        $execution = $this->executionOuverte($plage);
        $petrole = $this->repository->etatPetrole($plage->debut, $plage->fin);
        if (!$petrole['couverte']) {
            throw new DonneesInvalidesException('Clôture impossible : la chaîne des recettes pétrolières n’est pas faite pour toute la période. Ses opérations seraient comptées dans les impôts.');
        }
        if ($petrole['a_qualifier']['nombre'] > 0) {
            throw new DonneesInvalidesException(sprintf(
                'Clôture impossible : %d opération(s) pétrole restent à qualifier sur la période. Qualifiez-les dans Recettes › Pétrolières, puis recalculez.',
                $petrole['a_qualifier']['nombre'],
            ));
        }
        $motifs = $this->motifsRecalcul($execution, $petrole, $this->referentiel->referentielComplet());
        if ($motifs !== []) {
            throw new DonneesInvalidesException('Clôture impossible : '.implode(' et ', $motifs).' depuis le dernier calcul. Recalculez d’abord.');
        }

        $execution->cloturer($this->nomActeur(), new \DateTimeImmutable());
        $this->repository->enregistrer($execution);
        $this->reporterSrot(self::annees($execution));
        $this->journalAuditService->enregistrer(
            'CLOTURER',
            'fiscal_execution',
            (string) $execution->getId(),
            $this->acteur(),
            ['statut' => ExecutionFiscale::OUVERTE],
            ['statut' => ExecutionFiscale::CLOTUREE, 'date_debut' => $plage->debutIso(), 'date_fin' => $plage->finIso()],
        );

        return $this->synthese($plage);
    }

    /**
     * Décisions de l'agent, chacune journalisée :
     *  - ecarter : les opérations ne sont plus comptées (motif obligatoire) ;
     *  - apparier : prise en charge choisie (pec_id) pour un transfert ;
     *  - desapparier : le transfert n'a pas de prise en charge (recettes à répartir) ;
     *  - annuler : retour au calcul automatique ;
     *  - recalculer : sans relire Oracle (chaîne pétrole ou référentiel modifié).
     *
     * @param array<string, mixed> $donnees
     *
     * @return array{nombre: int, message: string}
     */
    public function decider(PlageDates $plage, array $donnees): array
    {
        $execution = $this->executionOuverte($plage);
        $action = trim((string) ($donnees['action'] ?? ''));
        if ($action === 'recalculer') {
            $nombre = $this->recalculer($execution);
            $this->journalAuditService->enregistrer('RECALCULER', 'fiscal_execution', (string) $execution->getId(), $this->acteur(), null, ['operations_modifiees' => $nombre]);

            return ['nombre' => $nombre, 'message' => sprintf('Calcul refait : %d opération(s) modifiée(s).', $nombre)];
        }
        if (!in_array($action, ['ecarter', 'apparier', 'desapparier', 'annuler'], true)) {
            throw new DonneesInvalidesException('Action inconnue.');
        }

        $ids = array_values(array_unique(array_filter(
            array_map('intval', is_array($donnees['ids'] ?? null) ? $donnees['ids'] : []),
            static fn (int $id): bool => $id > 0,
        )));
        if ($ids === []) {
            throw new DonneesInvalidesException('Sélectionnez au moins une opération.');
        }
        $operations = $this->repository->lireOperations((int) $execution->getId(), $ids);
        if (count($operations) !== count($ids)) {
            throw new DonneesInvalidesException('Opération introuvable pour cette période.');
        }
        $motif = self::motif($donnees['motif'] ?? '', $action === 'ecarter', 'Le motif est obligatoire pour écarter une opération.');
        if (in_array($action, ['apparier', 'desapparier'], true)) {
            $this->exigerTransferts($operations);
        }

        $valeurs = match ($action) {
            'ecarter' => ['decision' => Op::DECISION_ECARTEE, 'motif' => $motif],
            'apparier' => ['pec_choisie' => $this->pecChoisie($execution, $operations, (int) ($donnees['pec_id'] ?? 0)), 'motif' => $motif],
            'desapparier' => ['pec_choisie' => Op::PEC_AUCUNE, 'motif' => $motif],
            'annuler' => ['decision' => null, 'pec_choisie' => null, 'motif' => null],
        };
        $le = new \DateTimeImmutable();
        foreach ($operations as $op) {
            $avant = ['statut' => $op['statut'], 'decision' => $op['decision'], 'pec_choisie' => $op['pec_choisie'], 'motif' => $op['motif']];
            $this->repository->ecrireDecision($op['id'], $valeurs, $this->nomActeur(), $le);
            $this->journalAuditService->enregistrer(
                ['ecarter' => 'ECARTER', 'apparier' => 'APPARIER', 'desapparier' => 'DESAPPARIER', 'annuler' => 'ANNULER_DECISION'][$action],
                'fiscal_operation',
                (string) $op['id'],
                $this->acteur(),
                $avant,
                array_merge($avant, $valeurs),
            );
        }
        $this->recalculer($execution);

        return ['nombre' => count($operations), 'message' => sprintf('%d opération(s) mise(s) à jour.', count($operations))];
    }

    /**
     * Ajustement d'une ligne SROT pour un mois (motif obligatoire ; montant 0 : supprimé), ou levée
     * d'une reprise (la ligne suit alors le montant de la chaîne).
     *
     * @param array<string, mixed> $d
     *
     * @return array{message: string}
     */
    public function ajuster(array $d): array
    {
        $erreurs = [];
        $annee = (int) ($d['annee'] ?? 0);
        $mois = (int) ($d['mois'] ?? 0);
        $ligne = mb_strtoupper(trim((string) ($d['ligne_srot'] ?? '')));
        $levee = ($d['action'] ?? '') === 'lever_reprise';
        if ($annee < 2000 || $annee > 2100 || $mois < 1 || $mois > 12) {
            $erreurs['mois'] = 'Choisissez l’exercice et le mois.';
        } elseif ($this->moisCloture($annee, $mois)) {
            throw new DonneesInvalidesException('Ce mois est clôturé : il n’est plus modifiable.');
        }
        $genre = $levee ? SaisieFiscale::REPRISE : SaisieFiscale::AJUSTEMENT;
        $saisies = $erreurs === [] ? array_filter(
            $this->repository->saisies($annee, $genre),
            static fn (array $s): bool => $s['mois'] === $mois && $s['ligne_srot'] === $ligne,
        ) : [];
        $avant = reset($saisies) ?: null;
        if ($levee && $erreurs === [] && $avant === null) {
            throw new DonneesInvalidesException('Cette ligne n’a pas de reprise pour ce mois.');
        }
        if (!$levee && !in_array($ligne, array_column(ImpotsNomenclature::lignes(), 'code'), true)) {
            $erreurs['ligne_srot'] = 'Choisissez une ligne des impôts.';
        }
        $montant = null;
        if (!$levee) {
            $montant = self::montantSaisi($d['montant'] ?? null);
            if ($montant === null) {
                $erreurs['montant'] = 'Saisissez un montant en FCFA.';
            }
        }
        $motif = trim((string) ($d['motif'] ?? ''));
        if ($motif === '') {
            $erreurs['motif'] = 'Le motif est obligatoire.';
        } elseif (mb_strlen($motif) > 500) {
            $erreurs['motif'] = 'Le motif ne doit pas dépasser 500 caractères.';
        }
        if ($erreurs !== []) {
            throw DonneesInvalidesException::pourChamps($erreurs);
        }

        $supprime = $levee || bccomp((string) $montant, '0', 2) === 0;
        $this->repository->ecrireSaisie($annee, $mois, $ligne, $genre, $supprime ? null : $montant, $motif, $this->nomActeur(), new \DateTimeImmutable());
        $this->journalAuditService->enregistrer(
            $levee ? 'LEVER_REPRISE' : 'AJUSTER',
            'fiscal_saisie',
            sprintf('%04d-%02d:%s', $annee, $mois, $ligne),
            $this->acteur(),
            $avant,
            ['genre' => $genre, 'montant' => $supprime ? null : $montant, 'motif' => $motif],
        );
        $this->reporterSrot([$annee]);

        return ['message' => match (true) {
            $levee => 'Reprise levée : la ligne suit le montant de la chaîne.',
            $supprime => 'Ajustement supprimé.',
            default => 'Ajustement enregistré.',
        }];
    }

    /**
     * Montants DRHP (recettes à répartir) de l'exercice, en FCFA, par mois.
     *
     * @return array<int, string>
     */
    public function montantsDrhp(int $annee): array
    {
        $out = [];
        foreach ($this->repository->saisies($annee, SaisieFiscale::DRHP) as $s) {
            $out[$s['mois']] = self::somme($out[$s['mois']] ?? '0.00', $s['montant']);
        }

        return $out;
    }

    /**
     * Remplace les montants DRHP de l'exercice, puis reporte.
     *
     * @param array<int, array{montant: string, motif: ?string}> $parMois
     */
    public function enregistrerDrhp(int $annee, array $parMois): void
    {
        $ligne = $this->referentiel->parametres()[ParametreFiscal::LIGNE_A_REPARTIR] ?? '';
        $avant = $this->montantsDrhp($annee);
        $le = new \DateTimeImmutable();
        foreach ($this->repository->saisies($annee, SaisieFiscale::DRHP) as $s) {
            $nouveau = $parMois[$s['mois']] ?? null;
            // Montant inchangé : la saisie garde son auteur, sa date et son motif.
            if ($nouveau !== null && $nouveau['motif'] === null && $s['ligne_srot'] === $ligne && bccomp($nouveau['montant'], $s['montant'], 2) === 0) {
                unset($parMois[$s['mois']]);
                continue;
            }
            $this->repository->ecrireSaisie($annee, $s['mois'], $s['ligne_srot'], SaisieFiscale::DRHP, null, null, null, $le);
        }
        foreach ($parMois as $mois => $m) {
            if (bccomp($m['montant'], '0', 2) !== 0) {
                $this->repository->ecrireSaisie($annee, $mois, $ligne, SaisieFiscale::DRHP, $m['montant'], $m['motif'], $this->nomActeur(), $le);
            }
        }
        $this->journalAuditService->enregistrer('SAISIR_DRHP', 'fiscal_saisie', (string) $annee, $this->acteur(), $avant, $this->montantsDrhp($annee));
        $this->reporterSrot([$annee]);
    }

    /**
     * Report SROT : une ligne fléchée par ligne et par mois, puis recalcul des montants mensuels.
     *
     * @param list<int> $annees
     */
    public function reporterSrot(array $annees): void
    {
        $referentiel = $this->referentiel->referentielComplet();
        foreach (array_unique($annees) as $annee) {
            $etat = $this->consolider($this->repository->agregatsRetenus($annee), $this->repository->saisies($annee), $referentiel);
            $periodes = $this->repository->periodesParMois($annee);
            $lignes = [];
            foreach ($etat['lignes'] as $ligne) {
                foreach ($ligne['total'] as $i => $montant) {
                    if (bccomp($montant, '0', 2) !== 0 && isset($periodes[$i + 1])) {
                        $lignes[] = [
                            'source_id' => sprintf('%s:%04d-%02d', $ligne['code'], $annee, $i + 1),
                            'periode_id' => $periodes[$i + 1],
                            'rubrique_code' => $ligne['code'],
                            'mois' => $i + 1,
                            'montant' => $montant,
                        ];
                    }
                }
            }
            $this->repository->remplacerFlechage($annee, self::SOURCE_FLECHAGE, [self::SOURCE_FLECHAGE, ...self::SOURCES_REMPLACEES], $lignes);
            $this->rdModelCumulService->recalculerAuto($annee);
        }
    }

    // ------------------------------------------------------------------ calculs (purs)

    /**
     * Calcul complet d'un jeu d'opérations (étapes 2 à 4). Ne lit ni n'écrit rien : les décisions de
     * l'agent sont des entrées, le résultat est la sortie.
     *
     * @param list<array<string, mixed>> $operations    clés : id, cle, c_pca, d_cpta (Y-m-d), n_regl, compte, nature, matricule,
     *                                                  montant, disponibilite, mode_reglement, decision, pec_choisie
     * @param ReferentielFiscal          $referentiel
     * @param array<string|int, true>    $nReglPetrole  n° de règlement retenus par la chaîne pétrole
     * @param list<array<string, mixed>> $pecAilleurs   prises en charge d'une autre période choisies par l'agent
     * @param list<string>               $clesPrises    prises en charge déjà prises par une autre période
     *
     * @return array<int, array<string, mixed>> par identifiant : {@see TraitementFiscalRepository::COLONNES_CALCUL}
     */
    public function calculer(array $operations, array $referentiel, array $nReglPetrole, array $pecAilleurs = [], array $clesPrises = []): array
    {
        $parametres = $referentiel['parametres'];
        $exclure = ($parametres[ParametreFiscal::EXCLURE_CONTROLES] ?? 'non') === 'oui';

        // Étape 2 : statut, et prises en charge de transfert disponibles pour l'appariement.
        $resultats = [];
        $pec = [];
        $pecPetrole = [];
        foreach ($operations as $op) {
            $compte = $referentiel['comptes'][$op['compte']] ?? null;
            $estPec = ($compte['role'] ?? null) === GroupeCompteFiscal::ROLE_PRISE_EN_CHARGE;
            $controle = $compte['controle_contentieux'] ?? false;
            $pecTransfert = $estPec && (string) $op['nature'] !== '' && self::estPecTransfert($op, $referentiel);
            $statut = match (true) {
                $op['decision'] === Op::DECISION_ECARTEE => Op::ECARTEE_MOTIF,
                isset($nReglPetrole[$op['n_regl']]) => Op::ECARTEE_PETROLE,
                $estPec && (string) $op['nature'] === '' => Op::ECARTEE_SANS_NATURE,
                $exclure && $controle => Op::ECARTEE_CONTROLE,
                $pecTransfert => Op::ECARTEE_PEC_TRANSFERT,
                default => Op::RETENUE,
            };
            $resultats[$op['id']] = self::resultat($statut, ['controle_contentieux' => $controle]);
            if ($pecTransfert && in_array($statut, [Op::ECARTEE_PEC_TRANSFERT, Op::ECARTEE_CONTROLE], true)) {
                $pec[$op['cle']] = $op;
            } elseif ($estPec && $statut === Op::ECARTEE_PETROLE) {
                $pecPetrole[self::clePaire($op)][] = $op;
            }
        }
        foreach ($clesPrises as $cle) {
            unset($pec[$cle]);
        }

        // Étape 3 : appariement, puis étape 4 : code RF et ligne SROT.
        $paires = self::apparier($operations, $resultats, $pec, array_column($pecAilleurs, null, 'cle'), $referentiel);
        foreach ($operations as $op) {
            $id = $op['id'];
            if ($resultats[$id]['statut'] !== Op::RETENUE) {
                continue;
            }
            $prise = $paires[$id] ?? null;
            // Transfert d'une recette pétrole dont la chaîne pétrole a retenu la prise en charge :
            // le garder la compterait deux fois.
            if ($prise === null && $op['pec_choisie'] === null && (string) $op['matricule'] !== ''
                && self::estTransfert($op['compte'], $referentiel) && ($pecPetrole[self::clePaire($op)] ?? []) !== []) {
                $resultats[$id] = self::resultat(Op::ECARTEE_PETROLE, ['pec_id' => array_shift($pecPetrole[self::clePaire($op)])['id']]);
                continue;
            }
            $porteuse = $prise ?? $op;
            $compte = $referentiel['comptes'][$porteuse['compte']] ?? null;
            $controle = $resultats[$id]['controle_contentieux'] || ($compte['controle_contentieux'] ?? false);
            $commun = [
                'pec_id' => $prise['id'] ?? null,
                'controle_contentieux' => $controle,
                'mode_recouvrement' => self::modeRecouvrement($porteuse, $referentiel),
            ];
            // Contrôles exclus : le transfert d'un contrôle l'est aussi, sinon il irait aux recettes à répartir.
            $resultats[$id] = $exclure && $controle
                ? self::resultat(Op::ECARTEE_CONTROLE, $commun)
                : self::resultat(Op::RETENUE, $commun + self::correspondance($op, $prise, $referentiel));
        }

        return $resultats;
    }

    /**
     * État par ligne SROT et par mois.
     *
     * Total d'une ligne = chaîne (ou DRHP saisi pour les recettes à répartir, selon le paramètre ;
     * ou total repris d'une saisie antérieure) + ajustement.
     *
     * @param list<array{ligne_srot: ?string, code_rf: ?string, table: ?string, nature: ?string, mois: int, montant: string}> $agregats
     * @param list<array<string, mixed>>                                                                                     $saisies
     * @param ReferentielFiscal                                                                                              $referentiel
     *
     * @return array<string, mixed>
     */
    public function consolider(array $agregats, array $saisies, array $referentiel): array
    {
        $zeros = array_fill(0, 12, '0.00');
        $ligneARepartir = $referentiel['parametres'][ParametreFiscal::LIGNE_A_REPARTIR] ?? '';
        $source = $referentiel['parametres'][ParametreFiscal::SOURCE_A_REPARTIR] ?? 'DRHP';

        $calcule = [];
        $details = [];
        foreach ($agregats as $a) {
            $code = $a['ligne_srot'] ?? '';
            $i = $a['mois'] - 1;
            $calcule[$code] ??= $zeros;
            $calcule[$code][$i] = self::somme($calcule[$code][$i], $a['montant']);
            $rf = $a['code_rf'] ?? '';
            $nature = $a['table'] !== null ? $a['table'].'|'.$a['nature'] : '';
            $details[$code][$rf][$nature] ??= $zeros;
            $details[$code][$rf][$nature][$i] = self::somme($details[$code][$rf][$nature][$i], $a['montant']);
        }
        $parGenre = [];
        foreach ($saisies as $s) {
            $parGenre[$s['genre']][$s['ligne_srot']][$s['mois'] - 1] = self::somme('0', $s['montant']);
        }

        $lignes = [];
        $total = $zeros;
        $libelles = array_column(ImpotsNomenclature::lignes(), 'libelle', 'code');
        $autres = array_diff(
            array_map('strval', [...array_keys($calcule), ...array_column($saisies, 'ligne_srot')]),
            array_map('strval', array_keys($libelles)),
            [''],
        );
        foreach ([...array_map('strval', array_keys($libelles)), ...array_values(array_unique($autres))] as $code) {
            $l = [
                'code' => $code,
                'libelle' => ltrim((string) ($libelles[$code] ?? $code), '. '),
                'calcule' => $calcule[$code] ?? $zeros,
                'ajustement' => $zeros,
                'reprise' => array_fill(0, 12, null),
                'total' => $zeros,
            ];
            foreach ($zeros as $i => $_) {
                $base = $code === $ligneARepartir && $source === 'DRHP'
                    ? ($parGenre[SaisieFiscale::DRHP][$code][$i] ?? '0.00')
                    : $l['calcule'][$i];
                $l['reprise'][$i] = $parGenre[SaisieFiscale::REPRISE][$code][$i] ?? null;
                $l['ajustement'][$i] = $parGenre[SaisieFiscale::AJUSTEMENT][$code][$i] ?? '0.00';
                $l['total'][$i] = self::somme($l['reprise'][$i] ?? $base, $l['ajustement'][$i]);
                $total[$i] = self::somme($total[$i], $l['total'][$i]);
            }
            $lignes[] = $l + [
                'cumul' => self::total($l['total']),
                'detail' => $this->detail($details[$code] ?? [], $referentiel),
            ];
        }

        $drhp = [];
        $ecart = [];
        $calculeARepartir = $calcule[$ligneARepartir] ?? $zeros;
        foreach ($zeros as $i => $_) {
            $drhp[$i] = $parGenre[SaisieFiscale::DRHP][$ligneARepartir][$i] ?? null;
            $ecart[$i] = bcsub($drhp[$i] ?? '0.00', $calculeARepartir[$i], 2);
        }

        return [
            'lignes' => $lignes,
            'total' => ['montants' => $total, 'cumul' => self::total($total)],
            'non_reporte' => ['montants' => $calcule[''] ?? $zeros, 'detail' => $this->detail($details[''] ?? [], $referentiel)],
            'a_repartir' => [
                'ligne_srot' => $ligneARepartir,
                'source' => $source,
                'source_libelle' => ParametreFiscal::SOURCES_A_REPARTIR[$source] ?? $source,
                'drhp' => $drhp,
                'calcule' => $calculeARepartir,
                'ecart' => $ecart,
            ],
            'saisies' => $saisies,
        ];
    }

    /**
     * Arbre de la Nomenclature SROT recettes limité aux impôts : chaque agrégat est la somme de ses
     * seules lignes d'impôts. Les agrégats qui contiennent les douanes n'y sont pas.
     *
     * @param list<array<string, mixed>> $lignes
     *
     * @return list<array{ligne_rd: int, code: ?string, libelle: string, niveau: int, montants: list<string>, cumul: string}>
     */
    private static function arbre(array $lignes): array
    {
        $nomenclature = array_column(NomenclatureSrotLoader::charger('RECETTE'), null, 'ligne_rd');
        $parents = static function (int $rd) use ($nomenclature): array {
            $out = [];
            for ($p = $nomenclature[$rd]['parent_ligne_rd'] ?? null; $p !== null && isset($nomenclature[$p]) && !in_array($p, $out, true); $p = $nomenclature[$p]['parent_ligne_rd']) {
                $out[] = $p;
            }

            return $out;
        };
        $exclus = [];
        foreach ($nomenclature as $rd => $l) {
            if (in_array($l['code'], SrotAgregats::codesDouanes(), true)) {
                $exclus = [...$exclus, ...$parents($rd)];
            }
        }

        $montants = array_column($lignes, 'total', 'code');
        $rdParCode = array_column(ImpotsNomenclature::lignes(), 'ligne_rd', 'code');
        $totaux = [];
        $niveaux = [];
        foreach ($rdParCode as $code => $rd) {
            $ancetres = array_values(array_diff($parents($rd), $exclus));
            $totaux[$rd] = $montants[$code];
            $niveaux[$rd] = count($ancetres);
            foreach ($ancetres as $i => $a) {
                $totaux[$a] = array_map(self::somme(...), $totaux[$a] ?? array_fill(0, 12, '0.00'), $montants[$code]);
                $niveaux[$a] = count($ancetres) - $i - 1;
            }
        }
        ksort($totaux);
        $codes = array_flip($rdParCode);

        return array_values(array_map(static fn (int $rd, array $m): array => [
            'ligne_rd' => $rd,
            'code' => isset($codes[$rd]) ? (string) $codes[$rd] : null,
            'libelle' => trim($nomenclature[$rd]['libelle'], '. …'),
            'niveau' => $niveaux[$rd],
            'montants' => $m,
            'cumul' => self::total($m),
        ], array_keys($totaux), $totaux));
    }

    // ------------------------------------------------------------------ étapes du calcul

    /**
     * Prise en charge d'un transfert : mode de règlement marqué au référentiel, poste d'un receveur
     * des impôts (début du code paramétré).
     *
     * @param array<string, mixed> $op
     * @param ReferentielFiscal    $referentiel
     */
    private static function estPecTransfert(array $op, array $referentiel): bool
    {
        $mode = $referentiel['modes'][(string) $op['mode_reglement']] ?? null;
        $prefixe = $referentiel['parametres'][ParametreFiscal::PREFIXE_POSTE] ?? '';

        return $mode !== null && $mode['actif'] && $mode['prise_en_charge_transfert']
            && $prefixe !== '' && str_starts_with((string) $op['c_pca'], $prefixe);
    }

    /**
     * Un transfert, une prise en charge au plus, et réciproquement. D'abord les choix de l'agent,
     * puis la première libre de même matricule et même montant (par date, n° de règlement, puis ligne).
     *
     * @param list<array<string, mixed>>          $operations
     * @param array<int, array<string, mixed>>    $resultats
     * @param array<string, array<string, mixed>> $pec         par clé
     * @param array<string, array<string, mixed>> $pecAilleurs par clé
     * @param ReferentielFiscal                   $referentiel
     *
     * @return array<int, array<string, mixed>> prise en charge par identifiant de transfert
     */
    private static function apparier(array $operations, array $resultats, array $pec, array $pecAilleurs, array $referentiel): array
    {
        $transferts = array_values(array_filter(
            $operations,
            static fn (array $op): bool => $resultats[$op['id']]['statut'] === Op::RETENUE && self::estTransfert($op['compte'], $referentiel),
        ));
        $paires = [];
        $automatiques = [];
        foreach ($transferts as $t) {
            if ($t['pec_choisie'] === null) {
                $automatiques[] = $t;
                continue;
            }
            $cle = $t['pec_choisie'];
            $choisie = $pec[$cle] ?? $pecAilleurs[$cle] ?? null;
            // Choix devenu impossible (opération disparue d'Oracle) : le transfert reste à répartir.
            if ($choisie !== null) {
                $paires[$t['id']] = $choisie;
                unset($pec[$cle], $pecAilleurs[$cle]);
            }
        }

        // Même règlement : par numéro de ligne (fin de la clé).
        $ordre = static fn (array $a, array $b): int => [$a['d_cpta'], (int) $a['n_regl']] <=> [$b['d_cpta'], (int) $b['n_regl']]
            ?: strnatcmp((string) $a['cle'], (string) $b['cle']);
        $libres = [];
        uasort($pec, $ordre);
        foreach ($pec as $p) {
            $libres[self::clePaire($p)][] = $p;
        }
        usort($automatiques, $ordre);
        foreach ($automatiques as $t) {
            $cle = self::clePaire($t);
            if ((string) $t['matricule'] !== '' && ($libres[$cle] ?? []) !== []) {
                $paires[$t['id']] = array_shift($libres[$cle]);
            }
        }

        return $paires;
    }

    /**
     * @param array<string, mixed> $op
     */
    private static function clePaire(array $op): string
    {
        return $op['matricule'].'|'.self::somme('0', (string) $op['montant']);
    }

    /**
     * Transfert à apparier : compte de rôle « Transfert », hors comptes « disponibilité d'ordre ».
     *
     * @param ReferentielFiscal $referentiel
     */
    private static function estTransfert(string $compte, array $referentiel): bool
    {
        $c = $referentiel['comptes'][$compte] ?? null;

        return ($c['role'] ?? null) === GroupeCompteFiscal::ROLE_TRANSFERT && !$c['disponibilite_ordre'];
    }

    /**
     * Table et nature retenues, code RF, ligne SROT, validation et anomalie d'une opération retenue.
     *
     * @param array<string, mixed>      $op
     * @param array<string, mixed>|null $prise
     * @param ReferentielFiscal         $referentiel
     *
     * @return array<string, mixed>
     */
    private static function correspondance(array $op, ?array $prise, array $referentiel): array
    {
        $parametres = $referentiel['parametres'];
        if ($referentiel['comptes'][$op['compte']]['disponibilite_ordre'] ?? false) {
            $code = $parametres[ParametreFiscal::CODE_RF_DISPONIBILITE_ORDRE] ?? '';
            $rf = $referentiel['codes_rf'][$code] ?? null;

            return ['code_rf' => $code, 'ligne_srot' => $rf['ligne_srot'] ?? null, 'correspondance_validee' => $rf['validee'] ?? false];
        }
        $aRepartir = [
            'code_rf' => $parametres[ParametreFiscal::CODE_RF_A_REPARTIR] ?? null,
            'ligne_srot' => $parametres[ParametreFiscal::LIGNE_A_REPARTIR] ?? null,
        ];
        if ($prise === null && self::estTransfert($op['compte'], $referentiel)) {
            return $aRepartir + ['anomalie' => Op::ANOMALIE_SANS_PEC];
        }

        $porteuse = $prise ?? $op;
        $table = $referentiel['comptes'][$porteuse['compte']]['table_nature'] ?? null;
        $retenue = ['table_retenue' => $table, 'nature_retenue' => $porteuse['nature']];
        $nature = $referentiel['natures'][$table.'|'.$porteuse['nature']] ?? null;
        if ($nature === null || !$nature['actif']) {
            return $retenue + $aRepartir + ['anomalie' => Op::ANOMALIE_NATURE_INCONNUE];
        }
        $rf = $referentiel['codes_rf'][$nature['code_rf'] ?? ''] ?? null;

        return $retenue + [
            'code_rf' => $nature['code_rf'],
            'ligne_srot' => $nature['ligne_srot'],
            'correspondance_validee' => $nature['validee'] && ($rf['validee'] ?? true),
            'anomalie' => $nature['ligne_srot'] === null ? Op::ANOMALIE_NATURE_PETROLIERE : null,
        ];
    }

    /**
     * Mode du règlement au référentiel ; à défaut, numéraire ou bancaire selon la disponibilité.
     *
     * @param array<string, mixed> $op
     * @param ReferentielFiscal    $referentiel
     */
    private static function modeRecouvrement(array $op, array $referentiel): ?string
    {
        $mode = $referentiel['modes'][(string) $op['mode_reglement']] ?? null;

        return $mode !== null && $mode['actif']
            ? $mode['mode_recouvrement']
            : (self::MODE_PAR_DISPONIBILITE[(string) $op['disponibilite']] ?? null)?->value;
    }

    /**
     * @param array<string, mixed> $valeurs
     *
     * @return array<string, mixed>
     */
    private static function resultat(string $statut, array $valeurs = []): array
    {
        return array_merge([
            'statut' => $statut, 'pec_id' => null, 'table_retenue' => null, 'nature_retenue' => null, 'code_rf' => null,
            'ligne_srot' => null, 'correspondance_validee' => true, 'controle_contentieux' => false,
            'mode_recouvrement' => null, 'anomalie' => null,
        ], $valeurs);
    }

    /** Calcule, écrit ce qui change et reporte. Renvoie le nombre d'opérations modifiées. */
    private function recalculer(ExecutionFiscale $execution): int
    {
        $id = (int) $execution->getId();
        $referentiel = $this->referentiel->referentielComplet();
        $petrole = $this->repository->etatPetrole($execution->getDateDebut(), $execution->getDateFin());
        $operations = $this->repository->listerPourCalcul($id);
        $resultats = $this->calculer(
            $operations,
            $referentiel,
            array_fill_keys($petrole['n_regl'], true),
            $this->repository->pecChoisiesAilleurs($id),
            $this->repository->pecPrisesParUneAutre($id),
        );
        $changements = [];
        foreach ($operations as $op) {
            $nouveau = $resultats[$op['id']];
            if (array_intersect_key($op, $nouveau) != $nouveau) {
                $changements[] = ['id' => $op['id']] + $nouveau;
            }
        }
        $this->repository->mettreAJourCalcul($changements);
        $execution->marquerCalculee(self::empreintePetrole($petrole), self::empreinteReferentiel($referentiel), new \DateTimeImmutable());
        $this->repository->enregistrer($execution);
        $this->reporterSrot(self::annees($execution));

        return count($changements);
    }

    /**
     * Pourquoi le calcul n'est plus à jour.
     *
     * @param array{n_regl: list<string>} $petrole
     * @param ReferentielFiscal           $referentiel
     *
     * @return list<string>
     */
    private function motifsRecalcul(ExecutionFiscale $execution, array $petrole, array $referentiel): array
    {
        $motifs = [];
        if ($execution->getPetroleEmpreinte() !== self::empreintePetrole($petrole)) {
            $motifs[] = 'la chaîne pétrole a changé';
        }
        if ($execution->getReferentielEmpreinte() !== self::empreinteReferentiel($referentiel)) {
            $motifs[] = 'le référentiel a changé';
        }

        return $motifs;
    }

    /**
     * @param array{n_regl: list<string>} $petrole
     */
    private static function empreintePetrole(array $petrole): string
    {
        return md5(implode('|', $petrole['n_regl']));
    }

    /**
     * Ce qui change le calcul d'une opération extraite (ni les libellés, ni la source des recettes à répartir).
     *
     * @param ReferentielFiscal $referentiel
     */
    private static function empreinteReferentiel(array $referentiel): string
    {
        unset($referentiel['parametres'][ParametreFiscal::SOURCE_A_REPARTIR]);
        foreach (['comptes', 'codes_rf', 'natures', 'modes'] as $liste) {
            foreach ($referentiel[$liste] as $cle => $_) {
                unset($referentiel[$liste][$cle]['libelle'], $referentiel[$liste][$cle]['exercice'], $referentiel[$liste][$cle]['groupe']);
            }
            ksort($referentiel[$liste]);
        }

        return md5(json_encode($referentiel, \JSON_THROW_ON_ERROR));
    }

    // ------------------------------------------------------------------ extraction

    /**
     * @return list<array<string, mixed>>
     */
    private function lireOperations(PlageDates $plage): array
    {
        $comptes = $this->referentiel->comptesAExtraire();
        if ($comptes['comptes'] === []) {
            throw new DonneesInvalidesException('Aucun compte actif dans le référentiel « Recettes fiscales » : rien à extraire.');
        }
        $cible = self::LECTURE.'-'.substr(md5(json_encode($comptes, \JSON_THROW_ON_ERROR)), 0, 8);

        return $this->oracleCache->obtenir(
            SofOracleLignesCache::cleLecture($cible, $plage->debut, $plage->fin),
            function () use ($plage, $comptes): array {
                try {
                    $brutes = $this->scriptPoolSof->extraireRecettesFiscalesTraitement(
                        $plage->debut->format('d/m/Y'),
                        $plage->fin->format('d/m/Y'),
                        $comptes['comptes'],
                        $comptes['disponibilite_ordre'],
                    );
                } catch (\Throwable $e) {
                    throw new LectureOracleException('Extraction des recettes fiscales impossible : '.$e->getMessage());
                }

                return array_values(array_filter(array_map(
                    static fn (array $l): ?array => self::normaliser($l, $comptes['disponibilite_ordre']),
                    $brutes,
                )));
            },
            true,
            SofOracleLignesCache::tagsLecture($cible, $plage->debut, $plage->fin),
        );
    }

    /**
     * @param array<string, mixed> $l
     * @param list<string>         $disponibiliteOrdre
     *
     * @return array<string, mixed>|null
     */
    private static function normaliser(array $l, array $disponibiliteOrdre): ?array
    {
        $l = array_change_key_case($l, \CASE_UPPER);
        $date = self::date($l['D_CPTA'] ?? null);
        $compte = self::texte($l['C_IT'] ?? null, 10);
        $disponibilite = self::texte($l['C_NOP'] ?? null, 4);
        if ($date === null || $compte === null) {
            return null;
        }
        if (!isset(self::MODE_PAR_DISPONIBILITE[$disponibilite ?? '']) && !in_array($compte, $disponibiliteOrdre, true)) {
            return null;
        }
        $poste = (string) self::texte($l['C_PCA'] ?? null, 16);
        $nRegl = (string) self::texte($l['N_REGL'] ?? null, 32);
        $nLigne = (string) self::texte($l['N_LIG_R'] ?? null, 16);

        return [
            'cle' => mb_substr($poste.'|'.str_replace('-', '', $date).'|'.$nRegl.'|'.$nLigne, 0, 96),
            'c_pca' => $poste,
            'd_cpta' => $date,
            'n_regl' => $nRegl,
            'n_lig_r' => $nLigne,
            'matricule' => self::texte($l['N_MATTIR'] ?? null, 64),
            'tiers' => self::texte($l['L_NP'] ?? null, 255),
            'compte' => $compte,
            'c_typnat' => self::texte($l['C_TYPNAT'] ?? null, 4),
            'nature' => self::texte($l['C_NAT'] ?? null, 4),
            'montant' => self::montant($l['M_REGL'] ?? null),
            'disponibilite' => $disponibilite,
            'mode_reglement' => self::texte($l['C_MDR'] ?? null, 8),
        ];
    }

    /**
     * Une clé ne peut être insérée deux fois dans la même extraction.
     *
     * @param list<array<string, mixed>> $lignes
     *
     * @return list<array<string, mixed>>
     */
    private static function clesUniques(array $lignes): array
    {
        $vues = [];
        foreach ($lignes as $i => $l) {
            $n = $vues[$l['cle']] = ($vues[$l['cle']] ?? 0) + 1;
            if ($n > 1) {
                $lignes[$i]['cle'] = mb_substr($l['cle'], 0, 90).'#'.$n;
            }
        }

        return $lignes;
    }

    // ------------------------------------------------------------------ contrôles et alertes

    /**
     * Contrôles avec le fichier DGI importé, par mois : « Montant Impôt RD » (formule de la
     * nomenclature) contre le total DGI ; GESPOF contre DGI par mode de recouvrement.
     *
     * @return array<string, mixed>
     */
    private function controles(int $annee): array
    {
        $zeros = array_fill(0, 12, '0.00');
        $dgi = [];
        $totalDgi = $zeros;
        foreach ($this->repository->dgiParMode($annee) as $l) {
            $dgi[$l['mode']] ??= $zeros;
            $dgi[$l['mode']][$l['mois'] - 1] = self::somme('0', $l['montant']);
            $totalDgi[$l['mois'] - 1] = self::somme($totalDgi[$l['mois'] - 1], $l['montant']);
        }
        $gespof = [];
        foreach ($this->repository->retenuesParMode($annee) as $l) {
            $gespof[$l['mode'] ?? ''] ??= $zeros;
            $gespof[$l['mode'] ?? ''][$l['mois'] - 1] = self::somme('0', $l['montant']);
        }
        $ligne = static fn (array $a, array $b): array => [
            'gespof' => $a,
            'dgi' => $b,
            'ecart' => array_map(static fn (string $x, string $y): string => bcsub($x, $y, 2), $a, $b),
        ];
        $modes = [];
        foreach (ModeRecouvrement::cases() as $m) {
            $modes[] = ['mode' => $m->value, 'libelle' => $m->libelle()] + $ligne($gespof[$m->value] ?? $zeros, $dgi[$m->value] ?? $zeros);
        }
        if (isset($gespof[''])) {
            $modes[] = ['mode' => 'AUTRE', 'libelle' => 'Autre (disponibilité d’ordre)'] + $ligne($gespof[''], $zeros);
        }

        return ['impot_rd' => $ligne($this->montantImpotRd($annee), $totalDgi), 'modes' => $modes];
    }

    /**
     * Ligne « Montant Impôt RD » du RD Model, par mois : recettes hors pétrole − douanes
     * + remboursements de TVA − assurance maladie − pensions, selon sa composition.
     *
     * @return list<string>
     */
    private function montantImpotRd(int $annee): array
    {
        $compositions = [];
        $codes = [];
        $controle = '';
        foreach (NomenclatureSrotLoader::charger('RECETTE') as $l) {
            if ($l['ligne_rd'] === self::LIGNE_RD_CONTROLE_IMPOTS) {
                $controle = $l['composition'];
            } elseif ($l['type'] === 'AGREGAT' && $l['composition'] !== '') {
                $compositions[$l['ligne_rd']] = $l['composition'];
            } elseif ($l['type'] === 'FEUILLE' && $l['code'] !== '') {
                $codes[$l['ligne_rd']] = $l['code'];
            }
        }
        $montants = $this->repository->montantsRdModel($annee);
        $out = [];
        for ($mois = 1; $mois <= 12; ++$mois) {
            $feuilles = array_map(static fn (string $code): string => $montants[$code][$mois] ?? '0.00', $codes);
            $out[] = CompositionNomenclature::evaluer($controle, CompositionNomenclature::totaliser($compositions, $feuilles));
        }

        return $out;
    }

    /**
     * @param array<string, mixed>       $petrole
     * @param ReferentielFiscal          $referentiel
     * @param list<array<string, mixed>> $retenues
     *
     * @return list<array<string, mixed>>
     */
    private function alertes(ExecutionFiscale $execution, PlageDates $plage, array $petrole, array $referentiel, array $retenues): array
    {
        $alertes = [];
        $ajouter = static function (string $genre, string $titre, string $detail, int $nombre = 0, string $montant = '0', bool $bloquante = false) use (&$alertes): void {
            $alertes[] = [
                'genre' => $genre, 'titre' => $titre, 'detail' => $detail, 'bloquante' => $bloquante,
                'nombre' => $nombre, 'montant' => self::somme('0', $montant),
            ];
        };
        $ouverte = !$execution->estCloturee();
        if ($ouverte) {
            foreach ($this->motifsRecalcul($execution, $petrole, $referentiel) as $motif) {
                $ajouter('a_recalculer', 'Calcul à refaire : '.$motif, 'Lancez « Recalculer » : Oracle n’est pas relu, vos décisions sont conservées.', bloquante: true);
            }
            if (!$petrole['couverte']) {
                $ajouter('petrole_absente', 'Chaîne pétrole non faite pour cette période', 'Les opérations pétrolières sont pour l’instant comptées dans les impôts. Extrayez d’abord Recettes › Pétrolières.', bloquante: true);
            }
            if ($petrole['a_qualifier']['nombre'] > 0) {
                $ajouter('petrole_a_qualifier', sprintf('%d opération(s) pétrole à qualifier', $petrole['a_qualifier']['nombre']), 'Tant qu’elles ne sont pas qualifiées, elles sont comptées dans les impôts.', $petrole['a_qualifier']['nombre'], $petrole['a_qualifier']['montant'], true);
            }
        }

        $cumul = [];
        foreach ($retenues as $r) {
            $cle = $r['anomalie'] ?? ($r['validee'] ? null : 'A_CONFIRMER');
            if ($cle !== null) {
                $cumul[$cle]['nombre'] = ($cumul[$cle]['nombre'] ?? 0) + $r['nombre'];
                $cumul[$cle]['montant'] = self::somme($cumul[$cle]['montant'] ?? '0', $r['montant']);
            }
        }
        foreach ([
            Op::ANOMALIE_NATURE_INCONNUE => ['nature_inconnue', '%d opération(s) de nature inconnue', 'Table et nature absentes du référentiel : portées aux recettes à répartir.'],
            Op::ANOMALIE_SANS_PEC => ['sans_pec', '%d transfert(s) sans prise en charge', 'Aucune prise en charge libre de même matricule et même montant : portés aux recettes à répartir.'],
            'A_CONFIRMER' => ['correspondance_a_confirmer', '%d opération(s) sur une correspondance à confirmer', 'Leur code RF n’est pas encore validé par le chef SOF.'],
            Op::ANOMALIE_NATURE_PETROLIERE => ['nature_petroliere', '%d opération(s) de nature pétrolière dans les impôts', 'Non reportées dans la SROT. Société absente du référentiel pétrole ?'],
        ] as $cle => [$genre, $titre, $detail]) {
            if (isset($cumul[$cle])) {
                $ajouter($genre, sprintf($titre, $cumul[$cle]['nombre']), $detail, $cumul[$cle]['nombre'], $cumul[$cle]['montant']);
            }
        }
        $probables = array_map('strval', array_keys(array_filter($referentiel['comptes'], static fn (array $c): bool => $c['petroliere_probable'])));
        $marquees = $this->repository->retenuesMarquees((int) $execution->getId(), $probables);
        if ($marquees['comptes']['nombre'] > 0) {
            $ajouter('petroliere_probable', sprintf('%d opération(s) retenue(s) sur un compte probablement pétrolier', $marquees['comptes']['nombre']), 'Compte(s) : '.implode(', ', $probables).'.', $marquees['comptes']['nombre'], $marquees['comptes']['montant']);
            $alertes[array_key_last($alertes)]['compte'] = $probables[0];
        }
        if ($marquees['controles']['nombre'] > 0) {
            $ajouter('controle_contentieux', sprintf('%d opération(s) de contrôle ou contentieux retenue(s)', $marquees['controles']['nombre']), 'Le paramètre « Exclure les contrôles et contentieux » est à Non.', $marquees['controles']['nombre'], $marquees['controles']['montant']);
        }

        return [...$alertes, ...$this->alertesReport($plage, $referentiel)];
    }

    /**
     * Ce qui empêche ou fausse le report des mois de la période.
     *
     * @param ReferentielFiscal $referentiel
     *
     * @return list<array<string, mixed>>
     */
    private function alertesReport(PlageDates $plage, array $referentiel): array
    {
        $annee = (int) $plage->fin->format('Y');
        $premier = (int) $plage->debut->format('Y') < $annee ? 1 : (int) $plage->debut->format('n');
        $moisPlage = range($premier, (int) $plage->fin->format('n'));
        $noms = static fn (array $mois): string => implode(', ', array_map(static fn (int $m): string => self::MOIS[$m - 1], $mois));
        $alertes = [];
        $alerte = static fn (string $genre, string $titre, string $detail): array => [
            'genre' => $genre, 'titre' => $titre, 'detail' => $detail, 'bloquante' => false, 'nombre' => 0, 'montant' => '0.00',
        ];

        $sansPeriode = array_values(array_diff($moisPlage, array_keys($this->repository->periodesParMois($annee))));
        if ($sansPeriode !== []) {
            $alertes[] = $alerte(
                'srot_sans_periode',
                sprintf('Report SROT impossible : pas de période SROT pour %s %d', $noms($sansPeriode), $annee),
                sprintf('Définissez l’exercice %d dans la barre du haut, puis recalculez : les montants seront reportés.', $annee),
            );
        }
        if (($referentiel['parametres'][ParametreFiscal::SOURCE_A_REPARTIR] ?? 'DRHP') === 'DRHP') {
            $sansDrhp = array_values(array_diff($moisPlage, array_keys($this->montantsDrhp($annee))));
            if ($sansDrhp !== []) {
                $alertes[] = $alerte(
                    'drhp_absent',
                    sprintf('Montant DRHP non saisi pour %s %d', $noms($sansDrhp), $annee),
                    'La ligne SROT des recettes à répartir vaut 0 pour ce mois : elle attend le montant DRHP (paramètre de la chaîne).',
                );
            }
        }
        $manuelles = array_values(array_intersect($moisPlage, $this->repository->moisAvecSaisieManuelle($annee, array_column(ImpotsNomenclature::lignes(), 'code'))));
        if ($manuelles !== []) {
            $alertes[] = $alerte(
                'saisie_manuelle',
                sprintf('Ancienne saisie « Impôts » encore présente pour %s %d', $noms($manuelles), $annee),
                'Elle s’ajoute au montant de la chaîne : signalez-la pour qu’elle soit reprise.',
            );
        }

        return $alertes;
    }

    // ------------------------------------------------------------------ sérialisation

    /**
     * @return array<string, mixed>
     */
    private function serialiserExecution(ExecutionFiscale $e): array
    {
        return [
            'id' => $e->getId(),
            'debut' => $e->getDateDebut()->format('Y-m-d'),
            'fin' => $e->getDateFin()->format('Y-m-d'),
            'statut' => $e->getStatut(),
            'statut_libelle' => $e->estCloturee() ? 'Clôturée' : 'Ouverte',
            'extrait_le' => $e->getExtraitLe()?->format(\DateTimeInterface::ATOM),
            'extrait_par' => $e->getExtraitPar(),
            'calcule_le' => $e->getCalculeLe()?->format(\DateTimeInterface::ATOM),
            'cloture_le' => $e->getClotureLe()?->format(\DateTimeInterface::ATOM),
            'cloture_par' => $e->getCloturePar(),
        ];
    }

    /**
     * @param array<string, mixed> $l
     * @param ReferentielFiscal    $referentiel
     *
     * @return array<string, mixed>
     */
    private function serialiserOperation(array $l, array $referentiel): array
    {
        $nature = $referentiel['natures'][$l['table_retenue'].'|'.$l['nature_retenue']] ?? null;

        return [
            'id' => $l['id'],
            'poste' => $l['c_pca'],
            'd_cpta' => (string) $l['d_cpta'],
            'n_regl' => $l['n_regl'],
            'n_lig_r' => $l['n_lig_r'],
            'matricule' => $l['matricule'],
            'tiers' => $l['tiers'],
            'compte' => $l['compte'],
            'compte_libelle' => $referentiel['comptes'][$l['compte']]['libelle'] ?? null,
            'transfert' => self::estTransfert((string) $l['compte'], $referentiel),
            'nature' => $l['nature'],
            'montant' => self::somme('0', (string) $l['montant']),
            'disponibilite' => $l['disponibilite'],
            'mode_reglement' => $l['mode_reglement'],
            'mode_recouvrement' => $l['mode_recouvrement'],
            'mode_recouvrement_libelle' => ModeRecouvrement::tryFrom((string) $l['mode_recouvrement'])?->libelle(),
            'statut' => $l['statut'],
            'statut_libelle' => self::LIBELLES_STATUT[$l['statut']] ?? $l['statut'],
            'table_retenue' => $l['table_retenue'],
            'nature_retenue' => $l['nature_retenue'],
            'nature_libelle' => $nature['libelle'] ?? null,
            'code_rf' => $l['code_rf'],
            'code_rf_libelle' => $referentiel['codes_rf'][$l['code_rf'] ?? '']['libelle'] ?? null,
            'ligne_srot' => $l['ligne_srot'],
            'ligne_srot_libelle' => $l['ligne_srot'] !== null ? self::libelleLigne($l['ligne_srot']) : null,
            'correspondance_validee' => $l['correspondance_validee'],
            'controle_contentieux' => $l['controle_contentieux'],
            'anomalie' => $l['anomalie'],
            'anomalie_libelle' => self::LIBELLES_ANOMALIE[$l['anomalie'] ?? ''] ?? null,
            'pec' => $l['pec_id'] !== null ? $this->serialiserPec([
                'id' => $l['pec_id'], 'compte' => $l['pec_compte'], 'd_cpta' => $l['pec_d_cpta'], 'n_regl' => $l['pec_n_regl'],
                'c_pca' => $l['pec_c_pca'], 'nature' => $l['pec_nature'],
            ], $referentiel) + ['mois_suivant' => (int) $l['pec_execution_id'] !== (int) $l['execution_id']] : null,
            'pec_choisie' => $l['pec_choisie'] !== null,
            'decision' => $l['decision'],
            'motif' => $l['motif'],
            'decide_par' => $l['decide_par'],
            'decide_le' => $l['decide_le'] !== null ? (new \DateTimeImmutable((string) $l['decide_le']))->format(\DateTimeInterface::ATOM) : null,
        ];
    }

    /**
     * @param array<string, mixed> $p
     * @param ReferentielFiscal    $referentiel
     *
     * @return array<string, mixed>
     */
    private function serialiserPec(array $p, array $referentiel): array
    {
        $table = $referentiel['comptes'][$p['compte']]['table_nature'] ?? null;

        return [
            'id' => (int) $p['id'],
            'compte' => $p['compte'],
            'd_cpta' => (string) $p['d_cpta'],
            'n_regl' => $p['n_regl'],
            'poste' => $p['c_pca'],
            'table' => $table,
            'nature' => $p['nature'],
            'nature_libelle' => $referentiel['natures'][$table.'|'.$p['nature']]['libelle'] ?? null,
        ];
    }

    /**
     * @param array<string, string> $parLigne
     *
     * @return list<array{ligne_srot: ?string, libelle: string, montant: string}>
     */
    private function serialiserParLigne(array $parLigne): array
    {
        arsort($parLigne, \SORT_NUMERIC);
        $out = [];
        foreach ($parLigne as $code => $montant) {
            $out[] = [
                'ligne_srot' => (string) $code !== '' ? (string) $code : null,
                'libelle' => (string) $code !== '' ? self::libelleLigne((string) $code) : 'Non reporté (nature pétrolière)',
                'montant' => $montant,
            ];
        }

        return $out;
    }

    /**
     * Natures inconnues et correspondances à confirmer, par montant décroissant.
     *
     * @param list<array<string, mixed>> $retenues
     * @param ReferentielFiscal          $referentiel
     *
     * @return list<array<string, mixed>>
     */
    private function naturesAVerifier(array $retenues, array $referentiel): array
    {
        $out = [];
        foreach ($retenues as $r) {
            $inconnue = $r['anomalie'] === Op::ANOMALIE_NATURE_INCONNUE;
            if (!$inconnue && ($r['validee'] || $r['table'] === null)) {
                continue;
            }
            $out[] = [
                'table' => $r['table'],
                'nature' => $r['nature'],
                'libelle' => $referentiel['natures'][$r['table'].'|'.$r['nature']]['libelle'] ?? null,
                'code_rf' => $r['code_rf'],
                'code_rf_libelle' => $referentiel['codes_rf'][$r['code_rf'] ?? '']['libelle'] ?? null,
                'inconnue' => $inconnue,
                'nombre' => $r['nombre'],
                'montant' => self::somme('0', $r['montant']),
            ];
        }

        return $out;
    }

    /**
     * @param array<string, array<string, list<string>>> $details par code RF puis « table|nature »
     * @param ReferentielFiscal                          $referentiel
     *
     * @return list<array<string, mixed>>
     */
    private function detail(array $details, array $referentiel): array
    {
        $out = [];
        foreach ($details as $rf => $natures) {
            $montants = array_fill(0, 12, '0.00');
            $lignes = [];
            foreach ($natures as $cle => $valeurs) {
                foreach ($valeurs as $i => $v) {
                    $montants[$i] = self::somme($montants[$i], $v);
                }
                [$table, $nature] = array_pad(explode('|', (string) $cle, 2), 2, null);
                $lignes[] = [
                    'table' => $table !== '' ? $table : null,
                    'nature' => $nature,
                    'libelle' => $referentiel['natures'][$cle]['libelle'] ?? ($table !== '' ? 'Nature inconnue' : 'Sans nature'),
                    'montants' => $valeurs,
                ];
            }
            $out[] = [
                'code_rf' => (string) $rf !== '' ? (string) $rf : null,
                'libelle' => $referentiel['codes_rf'][$rf]['libelle'] ?? 'Ligne SROT directe',
                'montants' => $montants,
                'natures' => $lignes,
            ];
        }

        return $out;
    }

    /**
     * Listes des filtres de l'onglet Opérations.
     *
     * @param ReferentielFiscal $referentiel
     *
     * @return array<string, mixed>
     */
    private function options(array $referentiel): array
    {
        $option = static fn (string|int $valeur, string $libelle): array => ['valeur' => (string) $valeur, 'libelle' => $libelle];
        $liste = static fn (array $libelles): array => array_map($option, array_keys($libelles), array_values($libelles));
        $groupes = array_filter($this->referentiel->options()['groupes'], static fn (array $g): bool => $g['actif']);

        return [
            'statuts' => $liste(self::LIBELLES_STATUT),
            'anomalies' => $liste(self::LIBELLES_ANOMALIE),
            'groupes' => array_values(array_map(static fn (array $g): array => $option($g['code'], $g['libelle']), $groupes)),
            'comptes' => array_values(array_map(static fn (array $c): array => $option($c['compte'], $c['compte'].' · '.$c['libelle']), $referentiel['comptes'])),
            'codes_rf' => array_values(array_map(
                static fn (array $c): array => $option($c['code'], $c['code'].' · '.$c['libelle']),
                array_filter($referentiel['codes_rf'], static fn (array $c): bool => $c['actif']),
            )),
            'lignes_srot' => array_map(static fn (array $l): array => $option($l['code'], $l['code'].' · '.ltrim($l['libelle'], '. ')), ImpotsNomenclature::lignes()),
        ];
    }

    private static function libelleLigne(string $code): string
    {
        static $libelles = null;
        $libelles ??= array_column(ImpotsNomenclature::lignes(), 'libelle', 'code');

        return ltrim((string) ($libelles[$code] ?? $code), '. ');
    }

    // ------------------------------------------------------------------ validations et outils

    /**
     * @param array<string, mixed> $requete
     * @param ReferentielFiscal    $referentiel
     *
     * @return array<string, mixed>
     */
    private function filtres(array $requete, array $referentiel): array
    {
        $texte = static function (string $cle) use ($requete): ?string {
            $v = mb_strtoupper(trim((string) ($requete[$cle] ?? '')));

            return $v !== '' ? $v : null;
        };
        $statut = $texte('statut');
        $statuts = match (true) {
            $statut === 'ECARTEES' => array_values(array_diff(array_keys(self::LIBELLES_STATUT), [Op::RETENUE])),
            $statut !== null && isset(self::LIBELLES_STATUT[$statut]) => [$statut],
            default => null,
        };
        $comptes = $texte('compte') !== null ? [$texte('compte')] : null;
        if ($texte('groupe') !== null) {
            $duGroupe = array_map('strval', array_keys(array_filter($referentiel['comptes'], static fn (array $c): bool => $c['groupe'] === $texte('groupe'))));
            $comptes = $comptes !== null ? array_values(array_intersect($comptes, $duGroupe)) : $duGroupe;
        }

        return [
            'statuts' => $statuts,
            'comptes' => $comptes,
            'ligne_srot' => $texte('ligne_srot'),
            'code_rf' => $texte('code_rf'),
            'anomalie' => $texte('anomalie'),
            'table' => $texte('table'),
            'nature' => $texte('nature'),
            'validee' => ['VALIDEE' => true, 'A_CONFIRMER' => false][$texte('correspondance') ?? ''] ?? null,
            'controle' => $texte('controle') === 'OUI',
            'decidees' => $texte('decidees') === 'OUI',
            'recherche' => mb_substr((string) ($requete['recherche'] ?? ''), 0, 100),
        ];
    }

    /**
     * @param list<array<string, mixed>> $operations
     */
    private function exigerTransferts(array $operations): void
    {
        $referentiel = $this->referentiel->referentielComplet();
        foreach ($operations as $op) {
            if ($op['statut'] !== Op::RETENUE || !self::estTransfert((string) $op['compte'], $referentiel)) {
                throw new DonneesInvalidesException('Seul un transfert retenu s’apparie à une prise en charge.');
            }
        }
    }

    /**
     * Clé de la prise en charge choisie : libre, de même matricule et même montant que le transfert.
     *
     * @param list<array<string, mixed>> $operations
     */
    private function pecChoisie(ExecutionFiscale $execution, array $operations, int $pecId): string
    {
        if (count($operations) !== 1) {
            throw new DonneesInvalidesException('Choisissez une prise en charge pour un seul transfert à la fois.');
        }
        foreach ($this->repository->candidats($execution, $operations)[$operations[0]['id']] ?? [] as $candidat) {
            if ($candidat['id'] === $pecId) {
                return (string) $candidat['cle'];
            }
        }
        throw new DonneesInvalidesException('Cette prise en charge n’est plus disponible, ou n’a pas le même matricule et le même montant.');
    }

    private function moisCloture(int $annee, int $mois): bool
    {
        $debut = new \DateTimeImmutable(sprintf('%04d-%02d-01', $annee, $mois));
        foreach ($this->repository->executionsEntre($debut, $debut->modify('last day of this month')) as $e) {
            if ($e->estCloturee()) {
                return true;
            }
        }

        return false;
    }

    private function executionOuverte(PlageDates $plage): ExecutionFiscale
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
     * @param ReferentielFiscal $referentiel
     *
     * @return list<string>
     */
    private function comptesTransfert(array $referentiel): array
    {
        return array_values(array_filter(
            array_map('strval', array_keys($referentiel['comptes'])),
            static fn (string $c): bool => self::estTransfert($c, $referentiel),
        ));
    }

    /**
     * @return list<int>
     */
    private static function annees(ExecutionFiscale $execution): array
    {
        return range((int) $execution->getDateDebut()->format('Y'), (int) $execution->getDateFin()->format('Y'));
    }

    /**
     * @param array<string, array{nombre: int, montant: string}> $statuts
     *
     * @return array<string, mixed>
     */
    private static function conservation(array $statuts): array
    {
        $extrait = '0.00';
        $ecarte = '0.00';
        foreach ($statuts as $statut => $s) {
            $extrait = self::somme($extrait, $s['montant']);
            if ($statut !== Op::RETENUE && isset(self::LIBELLES_STATUT[$statut])) {
                $ecarte = self::somme($ecarte, $s['montant']);
            }
        }
        $retenu = $statuts[Op::RETENUE]['montant'];
        $ecart = bcsub($extrait, self::somme($retenu, $ecarte), 2);

        return ['extrait' => $extrait, 'retenu' => $retenu, 'ecarte' => $ecarte, 'ecart' => $ecart, 'equilibre' => bccomp($ecart, '0', 2) === 0];
    }

    /**
     * @param array<string, mixed> $requete
     *
     * @return array{0: int, 1: int}
     */
    private static function pagination(array $requete): array
    {
        $parPage = (int) ($requete['par_page'] ?? self::PAR_PAGE_DEFAUT);

        return [max(1, (int) ($requete['page'] ?? 1)), in_array($parPage, self::PAR_PAGE_AUTORISES, true) ? $parPage : self::PAR_PAGE_DEFAUT];
    }

    /**
     * Lit la page demandée, ramenée à la dernière si elle la dépasse.
     *
     * @param callable(int): array{lignes: list<array<string, mixed>>, total: int, montant: string} $lire
     *
     * @return array{lignes: list<array<string, mixed>>, total: int, montant: string}
     */
    private static function derniere(callable $lire, int &$page, int $parPage): array
    {
        $resultat = $lire($page);
        $pages = max(1, (int) ceil($resultat['total'] / $parPage));
        if ($page > $pages) {
            $page = $pages;
            $resultat = $lire($page);
        }

        return $resultat;
    }

    /**
     * @return array{total: int, page: int, par_page: int, pages: int}
     */
    private static function metaPage(int $total, int $page, int $parPage): array
    {
        return ['total' => $total, 'page' => $total > 0 ? $page : 1, 'par_page' => $parPage, 'pages' => (int) ceil($total / $parPage)];
    }

    private static function motif(mixed $valeur, bool $obligatoire, string $message): ?string
    {
        $motif = trim((string) $valeur);
        if ($motif === '' && $obligatoire) {
            throw DonneesInvalidesException::pourChamps(['motif' => $message]);
        }
        if (mb_strlen($motif) > 500) {
            throw DonneesInvalidesException::pourChamps(['motif' => 'Le motif ne doit pas dépasser 500 caractères.']);
        }

        return $motif !== '' ? $motif : null;
    }

    /** Montant saisi (espaces et virgule acceptés), ou null s'il n'est pas numérique. */
    private static function montantSaisi(mixed $valeur): ?string
    {
        $brut = str_replace([' ', "\u{00A0}", "\u{202F}", ','], ['', '', '', '.'], trim((string) ($valeur ?? '')));

        return preg_match('/^-?\d{1,18}(\.\d+)?$/', $brut) === 1 ? bcadd($brut, '0', 2) : null;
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

    private static function date(mixed $valeur): ?string
    {
        $brut = trim((string) ($valeur ?? ''));
        foreach (['d/m/Y', 'Y-m-d', 'Y-m-d H:i:s', 'd/m/Y H:i:s'] as $format) {
            $date = $brut !== '' ? \DateTimeImmutable::createFromFormat('!'.$format, $brut) : false;
            if ($date instanceof \DateTimeImmutable) {
                return $date->format('Y-m-d');
            }
        }

        return null;
    }

    private static function texte(mixed $valeur, int $longueur): ?string
    {
        $texte = trim((string) ($valeur ?? ''));

        return $texte !== '' ? mb_substr($texte, 0, $longueur) : null;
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
