<?php

declare(strict_types=1);

namespace App\Module\ServiceOperationsFinancieres\Recettes\Douanes;

use App\Module\ServiceOperationsFinancieres\Commun\Audit\JournalAuditService;
use App\Module\ServiceOperationsFinancieres\Commun\Oracle\LectureOracleException;
use App\Module\ServiceOperationsFinancieres\Commun\Oracle\ScriptPoolSof;
use App\Module\ServiceOperationsFinancieres\Commun\Oracle\SofOracleLignesCache;
use App\Module\ServiceOperationsFinancieres\Commun\Support\ExtractionConcurrente;
use App\Module\ServiceOperationsFinancieres\Commun\Support\PlageDates;
use App\Module\ServiceOperationsFinancieres\Entite\Recette\ExecutionDouane;
use App\Module\ServiceOperationsFinancieres\Entite\Recette\OperationDouane as Op;
use App\Module\ServiceOperationsFinancieres\Entite\Referentiel\TypeCompteDouanier;
use App\Module\ServiceOperationsFinancieres\Referentiels\Repository\ReferentielDouaneRepository;
use App\Module\ServiceOperationsFinancieres\Srot\Service\RdModelCumulService;
use App\Shared\Entite\Utilisateur;
use App\Shared\Exception\DonneesInvalidesException;
use Symfony\Bundle\SecurityBundle\Security;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\Lock\LockFactory;

/**
 * Chaîne des recettes douanières d'une période, de l'extraction Oracle au report SROT.
 *
 *  - extraction : comptes actifs du référentiel « Recettes douanes », requête selon la nature
 *    du type (Hors RUSID : opérations IG ; RUSID : montants par mois et poste comptable) ;
 *    contrôle des comptes non référencés (préfixes des types : signalés, jamais comptés) ;
 *  - corrections (rares) : date d'encaissement retenue, ou ligne écartée ; motif obligatoire,
 *    journalisé ; aucune ligne supprimée (extrait = retenu + écarté) ; conservées à la relance ;
 *  - état RD Model › Douanes : un bloc par type, une ligne par compte, total du type,
 *    TOTAL DOUANE, par mois (mois de la date d'encaissement retenue, sinon comptable) ;
 *  - report SROT : chaque type, par mois, sur sa ligne SROT ; montants mensuels recalculés.
 *
 * Pas d'identification transfert / prise en charge : il n'y a pas de receveur des douanes
 * dans le réseau du Trésor. Aucun compte, type, préfixe ni ligne SROT en dur.
 *
 * @phpstan-import-type CompteActif from ReferentielDouaneRepository
 */
final class TraitementDouaneService
{
    /** Source des lignes fléchées écrites par le report SROT. */
    public const SOURCE_FLECHAGE = 'douane_traitement';

    /** Source de l'ancienne alimentation de la ligne SROT douanes, remplacée par la chaîne. */
    private const SOURCES_REMPLACEES = ['ig-douanes'];

    public const PAR_PAGE_AUTORISES = [10, 25, 50, 100];
    private const PAR_PAGE_DEFAUT = 25;

    private const LECTURE_HORS_RUSID = 'douane-traitement-ig';
    private const LECTURE_RUSID = 'douane-traitement-rusid';
    private const LECTURE_CONTROLE = 'douane-traitement-controle';
    private const VERROU = 'sof_douane_traitement';

    public const LIBELLES_STATUT = [
        Op::RETENUE => 'Retenue',
        Op::ECARTEE => 'Écartée',
    ];

    private const DISPONIBILITES = ['N' => 'Numéraire', 'B' => 'Bancaire'];

    private const MOIS = ['Janvier', 'Février', 'Mars', 'Avril', 'Mai', 'Juin', 'Juillet', 'Août', 'Septembre', 'Octobre', 'Novembre', 'Décembre'];

    public function __construct(
        private readonly TraitementDouaneRepository $repository,
        private readonly ReferentielDouaneRepository $referentiel,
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
     * Synthèse de la période : totaux par type et par nature, conservation, alertes.
     *
     * @return array<string, mixed>
     */
    public function synthese(PlageDates $plage): array
    {
        $execution = $this->repository->trouverExecution($plage->debut, $plage->fin);
        $referentiel = $this->referentiel->referentielComplet();

        $statuts = [];
        foreach (self::LIBELLES_STATUT as $statut => $libelle) {
            $statuts[$statut] = ['statut' => $statut, 'libelle' => $libelle, 'nombre' => 0, 'montant' => '0.00'];
        }
        if ($execution !== null) {
            foreach ($this->repository->totauxParStatut((int) $execution->getId()) as $t) {
                if (isset($statuts[$t['statut']])) {
                    $statuts[$t['statut']]['nombre'] = $t['nombre'];
                    $statuts[$t['statut']]['montant'] = self::somme('0', $t['montant']);
                }
            }
        }

        // Totaux du mois (toutes exécutions : une ligne reportée sur ce mois y compte).
        $parCompte = $this->repository->retenuesParCompte($plage->debut, $plage->fin);
        $parType = [];
        foreach ($referentiel['types'] as $code => $type) {
            if ($type['actif']) {
                $parType[$code] = self::ligneType($type);
            }
        }
        foreach ($parCompte as $compte => $t) {
            // Compte sans type connu : signalé par l'état RD Model (alerte « comptes sans type »).
            $code = $referentiel['comptes'][$compte]['type'] ?? null;
            if ($code === null || !isset($referentiel['types'][$code])) {
                continue;
            }
            $parType[$code] ??= self::ligneType($referentiel['types'][$code]);
            $parType[$code]['nombre'] += $t['nombre'];
            $parType[$code]['montant'] = self::somme($parType[$code]['montant'], $t['montant']);
        }
        $parNature = [];
        foreach (TypeCompteDouanier::NATURES as $nature => $libelle) {
            $parNature[$nature] = ['nature' => $nature, 'libelle' => $libelle, 'nombre' => 0, 'montant' => '0.00'];
        }
        $total = ['nombre' => 0, 'montant' => '0.00'];
        foreach ($parType as $t) {
            if (isset($parNature[$t['nature']])) {
                $parNature[$t['nature']]['nombre'] += $t['nombre'];
                $parNature[$t['nature']]['montant'] = self::somme($parNature[$t['nature']]['montant'], $t['montant']);
            }
            $total['nombre'] += $t['nombre'];
            $total['montant'] = self::somme($total['montant'], $t['montant']);
        }

        $alertes = [];
        if ($execution !== null) {
            foreach ($execution->getComptesNonReferences() as $c) {
                $alertes[] = [
                    'genre' => 'compte_non_reference',
                    'titre' => sprintf('Compte douanier non référencé : %s', $c['compte']),
                    'detail' => sprintf(
                        '%d opération(s) sur la période, non comptée(s). Ajoutez le compte au référentiel « Recettes douanes », puis relancez l’extraction.',
                        $c['nombre'],
                    ),
                    'compte' => $c['compte'],
                    'nombre' => $c['nombre'],
                    'montant' => $c['montant'],
                ];
            }
            $corrections = $this->repository->correctionsDeDate((int) $execution->getId(), $plage->debut, $plage->fin);
            if ($corrections['sorties']['nombre'] > 0) {
                $alertes[] = [
                    'genre' => 'date_reportee',
                    'titre' => sprintf('%d opération(s) reportée(s) sur un autre mois', $corrections['sorties']['nombre']),
                    'detail' => 'Date d’encaissement corrigée : le montant est compté sur le mois de cette date.',
                    'nombre' => $corrections['sorties']['nombre'],
                    'montant' => self::somme('0', $corrections['sorties']['montant']),
                ];
            }
            if ($corrections['entrees']['nombre'] > 0) {
                $alertes[] = [
                    'genre' => 'date_rattachee',
                    'titre' => sprintf('%d opération(s) d’un autre mois rattachée(s) à cette période', $corrections['entrees']['nombre']),
                    'detail' => 'Leur date d’encaissement retenue tombe dans cette période : elles sont comptées ici.',
                    'nombre' => $corrections['entrees']['nombre'],
                    'montant' => self::somme('0', $corrections['entrees']['montant']),
                ];
            }
        }
        $annee = (int) $plage->fin->format('Y');
        $etat = $this->consolider($this->repository->agregatsRetenus($annee), $referentiel, $annee);
        foreach ([...$etat['alertes'], ...$this->alertesSansPeriode($etat, $annee)] as $a) {
            $alertes[] = $a;
        }

        return [
            'periode' => ['debut' => $plage->debutIso(), 'fin' => $plage->finIso()],
            'execution' => $execution !== null ? $this->serialiserExecution($execution) : null,
            'statuts' => array_values($statuts),
            'conservation' => self::conservation($statuts),
            'par_type' => array_values($parType),
            'par_nature' => array_values($parNature),
            'total' => $total,
            'alertes' => $alertes,
            'message' => $execution === null
                ? 'Aucune extraction pour cette période. Lancez « Extraire ».'
                : null,
        ];
    }

    /**
     * Lignes de l'exécution : filtres nature, compte, type, disponibilité, statut, corrections,
     * recherche ; pagination serveur.
     *
     * @param array<string, mixed> $requete
     *
     * @return array<string, mixed>
     */
    public function operations(PlageDates $plage, array $requete): array
    {
        $referentiel = $this->referentiel->referentielComplet();
        $parPage = (int) ($requete['par_page'] ?? self::PAR_PAGE_DEFAUT);
        if (!in_array($parPage, self::PAR_PAGE_AUTORISES, true)) {
            $parPage = self::PAR_PAGE_DEFAUT;
        }
        $page = max(1, (int) ($requete['page'] ?? 1));
        $execution = $this->repository->trouverExecution($plage->debut, $plage->fin);

        $options = [
            'natures' => array_map(
                static fn (string $n, string $l): array => ['valeur' => $n, 'libelle' => $l],
                array_keys(TypeCompteDouanier::NATURES),
                TypeCompteDouanier::NATURES,
            ),
            'types' => array_values(array_map(
                static fn (array $t): array => ['valeur' => $t['code'], 'libelle' => $t['libelle']],
                array_filter($referentiel['types'], static fn (array $t): bool => $t['actif']),
            )),
            'comptes' => array_values(array_map(
                static fn (array $c): array => ['valeur' => $c['compte'], 'libelle' => $c['compte'].' · '.$c['libelle']],
                $referentiel['comptes'],
            )),
            'statuts' => array_map(
                static fn (string $s, string $l): array => ['valeur' => $s, 'libelle' => $l],
                array_keys(self::LIBELLES_STATUT),
                self::LIBELLES_STATUT,
            ),
            'disponibilites' => array_map(
                static fn (string $d, string $l): array => ['valeur' => $d, 'libelle' => $l],
                array_keys(self::DISPONIBILITES),
                self::DISPONIBILITES,
            ),
        ];
        if ($execution === null) {
            $vide = [
                'execution' => null,
                'lignes' => [],
                'total' => 0,
                'montant' => '0.00',
                'page' => 1,
                'par_page' => $parPage,
                'pages' => 0,
                'options' => $options,
            ];
            if (filter_var($requete['resume_comptes'] ?? false, FILTER_VALIDATE_BOOLEAN)) {
                $vide['comptes'] = [];
            }

            return $vide;
        }

        $filtres = $this->filtres($requete, $referentiel);
        $id = (int) $execution->getId();

        /** Vue synthèse par compte (Hors RUSID) : un GROUP BY SQL, sans charger toutes les lignes. */
        if (filter_var($requete['resume_comptes'] ?? false, FILTER_VALIDATE_BOOLEAN)) {
            $agregats = $this->repository->agregerParCompte($id, $filtres);
            $ordreTypes = array_keys(array_filter($referentiel['types'], static fn (array $t): bool => $t['actif']));
            $comptes = [];
            foreach ($agregats['lignes'] as $a) {
                $ref = $referentiel['comptes'][$a['compte']] ?? null;
                $codeType = $ref['type'] ?? '';
                $type = $referentiel['types'][$codeType] ?? null;
                $comptes[] = [
                    'compte' => $a['compte'],
                    'libelle' => $ref['libelle'] ?? '',
                    'type' => $codeType,
                    'type_libelle' => $type['libelle'] ?? 'Sans type',
                    'nombre' => $a['nombre'],
                    'montant' => self::somme('0', $a['montant']),
                ];
            }
            usort($comptes, static function (array $a, array $b) use ($ordreTypes): int {
                $ia = array_search($a['type'], $ordreTypes, true);
                $ib = array_search($b['type'], $ordreTypes, true);
                $oa = $ia === false ? 999 : $ia;
                $ob = $ib === false ? 999 : $ib;
                if ($oa !== $ob) {
                    return $oa <=> $ob;
                }

                return strcmp($a['compte'], $b['compte']);
            });

            return [
                'execution' => $this->serialiserExecution($execution),
                'lignes' => [],
                'comptes' => $comptes,
                'total' => \count($comptes),
                'montant' => self::somme('0', $agregats['montant']),
                'page' => 1,
                'par_page' => \count($comptes),
                'pages' => $comptes === [] ? 0 : 1,
                'options' => $options,
            ];
        }

        $resultat = $this->repository->paginerOperations($id, $filtres, $page, $parPage);
        $pages = $resultat['total'] > 0 ? (int) ceil($resultat['total'] / $parPage) : 0;
        if ($pages > 0 && $page > $pages) {
            $page = $pages;
            $resultat = $this->repository->paginerOperations($id, $filtres, $page, $parPage);
        }

        return [
            'execution' => $this->serialiserExecution($execution),
            'lignes' => array_map(fn (array $l): array => $this->serialiserOperation($l, $referentiel, $plage), $resultat['lignes']),
            'total' => $resultat['total'],
            'montant' => self::somme('0', $resultat['montant']),
            'page' => $page,
            'par_page' => $parPage,
            'pages' => $pages,
            'options' => $options,
        ];
    }

    /**
     * État RD Model › Douanes de l'exercice de la période (toutes les exécutions de l'année).
     *
     * @return array<string, mixed>
     */
    public function rdModel(PlageDates $plage): array
    {
        $annee = (int) $plage->fin->format('Y');
        $etat = $this->consolider($this->repository->agregatsRetenus($annee), $this->referentiel->referentielComplet(), $annee);
        $etat['alertes'] = [...$etat['alertes'], ...$this->alertesSansPeriode($etat, $annee)];
        $executions = $this->repository->executionsDeLExercice($annee);
        $etat['executions'] = array_map(fn (ExecutionDouane $e): array => $this->serialiserExecution($e), $executions);
        $mois = [];
        foreach ($executions as $e) {
            for ($d = $e->getDateDebut()->modify('first day of this month'); $d <= $e->getDateFin(); $d = $d->modify('+1 month')) {
                if ((int) $d->format('Y') === $annee) {
                    $mois[(int) $d->format('n')] = true;
                }
            }
        }
        ksort($mois);
        $etat['mois_extraits'] = array_keys($mois);

        return $etat;
    }

    /**
     * Montants DOMF retenus par compte sur [début, fin] (rapprochement SRD/DRHP).
     *
     * @return array<string, string> compte => montant
     */
    public function montantsParCompte(\DateTimeImmutable $debut, \DateTimeImmutable $fin): array
    {
        return array_map(
            static fn (array $t): string => self::somme('0', $t['montant']),
            $this->repository->retenuesParCompte($debut, $fin),
        );
    }

    // ------------------------------------------------------------------ écriture

    /**
     * Extraire / Relancer : lectures Oracle, synchronisation des lignes (corrections conservées),
     * contrôle des comptes non référencés, puis report SROT.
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
                        static fn (ExecutionDouane $e): string => $e->getDateDebut()->format('d/m/Y').' – '.$e->getDateFin()->format('d/m/Y'),
                        $chevauchantes,
                    )),
                ));
            }

            $comptes = $this->referentiel->comptesActifs();
            if ($comptes === []) {
                throw new DonneesInvalidesException('Aucun compte douanier actif dans le référentiel « Recettes douanes » : rien à extraire.');
            }
            $horsRusid = array_values(array_filter($comptes, static fn (array $c): bool => $c['nature'] === TypeCompteDouanier::NATURE_HORS_RUSID));
            $rusid = array_values(array_filter($comptes, static fn (array $c): bool => $c['nature'] === TypeCompteDouanier::NATURE_RUSID));

            $lignes = self::clesUniques([
                ...$this->lireHorsRusid($plage, $horsRusid),
                ...$this->lireRusid($plage, array_column($rusid, 'compte')),
            ]);
            $nonReferences = $this->lireNonReferences($plage);

            $execution ??= new ExecutionDouane($plage->debut, $plage->fin);
            $execution->setComptesNonReferences($nonReferences);
            $execution->marquerExtraite($this->nomActeur(), new \DateTimeImmutable());
            $this->repository->enregistrer($execution);

            $synchro = $this->repository->synchroniserOperations((int) $execution->getId(), $lignes);
            $this->reporterSrot($this->anneesExecution($execution));

            $compteurs = [
                'operations' => count(array_filter($lignes, static fn (array $l): bool => $l['nature'] === TypeCompteDouanier::NATURE_HORS_RUSID)),
                'rusid' => count(array_filter($lignes, static fn (array $l): bool => $l['nature'] === TypeCompteDouanier::NATURE_RUSID)),
                'comptes_non_references' => count($nonReferences),
            ];
            $this->journalAuditService->enregistrer(
                'EXTRAIRE',
                'douane_execution',
                (string) $execution->getId(),
                $this->acteur(),
                null,
                ['date_debut' => $plage->debutIso(), 'date_fin' => $plage->finIso()] + $compteurs + $synchro,
            );

            return $this->synthese($plage) + ['extraction' => $compteurs + $synchro];
        } finally {
            $verrou->release();
        }
    }

    /**
     * Clôture : la période n'est plus relançable ni corrigeable ; report SROT.
     *
     * @return array<string, mixed>
     */
    public function cloturer(PlageDates $plage): array
    {
        $execution = $this->executionOuverte($plage);
        $execution->cloturer($this->nomActeur(), new \DateTimeImmutable());
        $this->repository->enregistrer($execution);
        $this->reporterSrot($this->anneesExecution($execution));

        $this->journalAuditService->enregistrer(
            'CLOTURER',
            'douane_execution',
            (string) $execution->getId(),
            $this->acteur(),
            ['statut' => ExecutionDouane::OUVERTE],
            ['statut' => ExecutionDouane::CLOTUREE, 'date_debut' => $plage->debutIso(), 'date_fin' => $plage->finIso()],
        );

        return $this->synthese($plage);
    }

    /**
     * Corrections de l'agent, chacune journalisée (qui, quand, avant, après, motif) :
     *  - corriger_date : date d'encaissement retenue (motif obligatoire) ;
     *  - ecarter : la ligne n'est plus comptée (motif obligatoire) ;
     *  - annuler : retour à la ligne extraite (retenue, date comptable).
     *
     * @param array<string, mixed> $donnees
     *
     * @return array<string, mixed>
     */
    public function decider(PlageDates $plage, array $donnees): array
    {
        $execution = $this->executionOuverte($plage);
        $executionId = (int) $execution->getId();
        $action = trim((string) ($donnees['action'] ?? ''));
        if (!in_array($action, ['corriger_date', 'ecarter', 'annuler'], true)) {
            throw new DonneesInvalidesException('Action inconnue.');
        }
        $ids = array_values(array_unique(array_filter(
            array_map('intval', is_array($donnees['ids'] ?? null) ? $donnees['ids'] : []),
            static fn (int $id): bool => $id > 0,
        )));
        if ($ids === []) {
            throw new DonneesInvalidesException('Sélectionnez au moins une opération.');
        }
        $motif = trim((string) ($donnees['motif'] ?? ''));
        $date = null;
        if ($action !== 'annuler') {
            if ($motif === '') {
                throw DonneesInvalidesException::pourChamps(['motif' => 'Le motif est obligatoire.']);
            }
            if (mb_strlen($motif) > 500) {
                throw DonneesInvalidesException::pourChamps(['motif' => 'Le motif ne doit pas dépasser 500 caractères.']);
            }
        }
        if ($action === 'corriger_date') {
            $date = self::date($donnees['date_encaissement'] ?? null, true);
            if ($date === null) {
                throw DonneesInvalidesException::pourChamps(['date_encaissement' => 'Saisissez la date d’encaissement retenue (JJ/MM/AAAA).']);
            }
        }

        $operations = $this->repository->lireOperations($executionId, $ids);
        if (count($operations) !== count($ids)) {
            throw new DonneesInvalidesException('Opération introuvable pour cette période.');
        }

        $par = $this->nomActeur();
        $le = new \DateTimeImmutable();
        $annees = $this->anneesExecution($execution);
        foreach ($operations as $op) {
            $dCpta = self::date($op['d_cpta']);
            $valeurs = match ($action) {
                // Même date que la date comptable : pas de correction de date.
                'corriger_date' => ['date_encaissement' => $date !== $dCpta ? $date : null, 'motif' => $motif],
                'ecarter' => ['statut' => Op::ECARTEE, 'motif' => $motif],
                'annuler' => ['statut' => Op::RETENUE, 'date_encaissement' => null, 'motif' => null],
            };
            $this->repository->ecrireDecision((int) $op['id'], $valeurs, $par, $le);
            $avant = [
                'statut' => $op['statut'],
                'date_encaissement' => self::date($op['date_encaissement']),
                'motif' => $op['motif'],
            ];
            $this->journalAuditService->enregistrer(
                match ($action) {
                    'corriger_date' => 'CORRIGER_DATE',
                    'ecarter' => 'ECARTER',
                    'annuler' => 'ANNULER_CORRECTION',
                },
                'douane_operation',
                (string) $op['id'],
                $this->acteur(),
                $avant,
                array_merge($avant, $valeurs),
            );
            foreach ([$avant['date_encaissement'], $valeurs['date_encaissement'] ?? null] as $d) {
                if ($d !== null) {
                    $annees[] = (int) substr($d, 0, 4);
                }
            }
        }

        $this->reporterSrot($annees);

        return [
            'nombre' => count($operations),
            'message' => sprintf('%d opération(s) mise(s) à jour.', count($operations)),
        ];
    }

    // ------------------------------------------------------------------ calcul (pur)

    /**
     * État RD Model › Douanes : un bloc par type (ordre des types), une ligne par compte (ordre
     * des comptes), le total du type, puis TOTAL DOUANE ; et la somme par ligne SROT.
     * Un type ou un compte désactivé n'apparaît que s'il porte des montants dans l'année.
     *
     * @param list<array{compte: string, mois: int, montant: string}> $agregats
     * @param array<string, mixed>                                     $referentiel {@see ReferentielDouaneRepository::referentielComplet()}
     *
     * @return array<string, mixed>
     */
    public function consolider(array $agregats, array $referentiel, int $annee): array
    {
        $zeros = array_fill(0, 12, '0.00');
        $parCompte = [];
        foreach ($agregats as $a) {
            if ($a['mois'] < 1 || $a['mois'] > 12) {
                continue;
            }
            $parCompte[$a['compte']] ??= $zeros;
            $parCompte[$a['compte']][$a['mois'] - 1] = self::somme($parCompte[$a['compte']][$a['mois'] - 1], $a['montant']);
        }

        $comptesParType = [];
        foreach ($referentiel['comptes'] as $compte) {
            $comptesParType[$compte['type'] ?? ''][] = $compte;
        }

        $blocs = [];
        $alertes = [];
        $totalDouane = $zeros;
        $srot = [];
        foreach ($referentiel['types'] as $code => $type) {
            $lignes = [];
            foreach ($comptesParType[$code] ?? [] as $compte) {
                $montants = $parCompte[$compte['compte']] ?? null;
                unset($parCompte[$compte['compte']]);
                if ($montants === null && (!$compte['actif'] || !$type['actif'])) {
                    continue;
                }
                $montants ??= $zeros;
                $lignes[] = [
                    'compte' => $compte['compte'],
                    'libelle' => $compte['libelle'],
                    'actif' => $compte['actif'],
                    'montants' => $montants,
                    'total' => self::total($montants),
                ];
            }
            if ($lignes === [] && !$type['actif']) {
                continue;
            }
            $montantsBloc = self::sommeLignes($lignes, $zeros);
            foreach ($montantsBloc as $i => $v) {
                $totalDouane[$i] = self::somme($totalDouane[$i], $v);
            }
            if ($type['ligne_srot'] !== null) {
                $srot[$type['ligne_srot']] ??= ['ligne' => $type['ligne_srot'], 'libelle' => $type['ligne_srot_libelle'], 'types' => [], 'montants' => $zeros];
                $srot[$type['ligne_srot']]['types'][] = $code;
                foreach ($montantsBloc as $i => $v) {
                    $srot[$type['ligne_srot']]['montants'][$i] = self::somme($srot[$type['ligne_srot']]['montants'][$i], $v);
                }
            } elseif (bccomp(self::total($montantsBloc), '0', 2) !== 0) {
                $alertes[] = [
                    'genre' => 'type_sans_ligne_srot',
                    'titre' => sprintf('%s : pas de ligne SROT', $type['libelle']),
                    'detail' => 'Ce type porte des montants mais n’a pas de ligne SROT dans le référentiel : il n’est pas reporté.',
                    'type' => $code,
                    'montant' => self::total($montantsBloc),
                ];
            }
            $blocs[] = [
                'type' => $code,
                'libelle' => $type['libelle'],
                'libelle_total' => $type['libelle_total'],
                'nature' => $type['nature'],
                'nature_libelle' => TypeCompteDouanier::NATURES[$type['nature']] ?? $type['nature'],
                'ligne_srot' => $type['ligne_srot'],
                'ligne_srot_libelle' => $type['ligne_srot_libelle'],
                'actif' => $type['actif'],
                'lignes' => $lignes,
                'montants' => $montantsBloc,
                'total' => self::total($montantsBloc),
            ];
        }

        // Montants sur des comptes sans type connu : portés à part, jamais perdus.
        if ($parCompte !== []) {
            $lignes = [];
            foreach ($parCompte as $compte => $montants) {
                $lignes[] = [
                    'compte' => (string) $compte,
                    'libelle' => $referentiel['comptes'][$compte]['libelle'] ?? 'Compte hors référentiel',
                    'actif' => false,
                    'montants' => $montants,
                    'total' => self::total($montants),
                ];
            }
            $montantsBloc = self::sommeLignes($lignes, $zeros);
            foreach ($montantsBloc as $i => $v) {
                $totalDouane[$i] = self::somme($totalDouane[$i], $v);
            }
            $blocs[] = [
                'type' => null,
                'libelle' => 'COMPTES SANS TYPE',
                'libelle_total' => 'Total comptes sans type',
                'nature' => null,
                'nature_libelle' => null,
                'ligne_srot' => null,
                'ligne_srot_libelle' => null,
                'actif' => false,
                'lignes' => $lignes,
                'montants' => $montantsBloc,
                'total' => self::total($montantsBloc),
            ];
            $alertes[] = [
                'genre' => 'compte_sans_type',
                'titre' => 'Montants sur des comptes sans type',
                'detail' => 'Rattachez ces comptes à un type du référentiel : ils ne sont pas reportés à la SROT.',
                'montant' => self::total($montantsBloc),
            ];
        }

        foreach ($srot as $cle => $s) {
            $srot[$cle]['total'] = self::total($s['montants']);
        }

        return [
            'annee' => $annee,
            'mois' => self::MOIS,
            'blocs' => $blocs,
            'total_douane' => ['libelle' => 'TOTAL DOUANE', 'montants' => $totalDouane, 'total' => self::total($totalDouane)],
            'srot' => array_values($srot),
            'alertes' => $alertes,
        ];
    }

    // ------------------------------------------------------------------ étapes internes

    /**
     * Report SROT : la somme de chaque bloc, par mois, va sur la ligne SROT du type (une ligne
     * fléchée par type et par mois), puis les montants mensuels AUTO de l'exercice sont recalculés.
     *
     * @param list<int> $annees
     */
    private function reporterSrot(array $annees): void
    {
        $referentiel = $this->referentiel->referentielComplet();
        foreach (array_unique($annees) as $annee) {
            $etat = $this->consolider($this->repository->agregatsRetenus($annee), $referentiel, $annee);
            $periodes = $this->repository->periodesParMois($annee);
            $lignes = [];
            foreach ($etat['blocs'] as $bloc) {
                if ($bloc['ligne_srot'] === null) {
                    continue;
                }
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
        foreach ($etat['total_douane']['montants'] as $i => $montant) {
            if (bccomp($montant, '0', 2) !== 0 && !isset($periodes[$i + 1])) {
                $manquants[$i + 1] = self::MOIS[$i];
            }
        }
        if ($manquants === []) {
            return [];
        }

        return [[
            'genre' => 'srot_sans_periode',
            'titre' => sprintf('Report SROT impossible : pas de période SROT pour %s %d', implode(', ', $manquants), $annee),
            'detail' => sprintf('Définissez l’exercice %d dans la barre du haut, puis relancez : les montants seront reportés.', $annee),
        ]];
    }

    /**
     * Opérations IG des comptes Hors RUSID ; disponibilité B seule pour les comptes
     * « bancaire seulement » (filtrée par la requête, vérifiée ici).
     *
     * @param list<CompteActif> $comptes
     *
     * @return list<array<string, mixed>>
     */
    private function lireHorsRusid(PlageDates $plage, array $comptes): array
    {
        if ($comptes === []) {
            return [];
        }
        $numeros = array_column($comptes, 'compte');
        $bancaires = array_column(array_filter($comptes, static fn (array $c): bool => $c['bancaire_seulement']), 'compte');
        $cible = self::LECTURE_HORS_RUSID.'-'.substr(md5(implode(',', $numeros).'|'.implode(',', $bancaires)), 0, 8);
        $debut = $plage->debut->format('d/m/Y');
        $fin = $plage->fin->format('d/m/Y');

        $lignes = $this->oracleCache->obtenir(
            SofOracleLignesCache::cleLecture($cible, $plage->debut, $plage->fin),
            function () use ($debut, $fin, $numeros, $bancaires): array {
                try {
                    $brutes = $this->scriptPoolSof->extraireRecettesDouanieresCompte($debut, $fin, $numeros, $bancaires);
                } catch (\Throwable $e) {
                    throw new LectureOracleException('Extraction IG des recettes douanières impossible : '.$e->getMessage());
                }

                return array_values(array_filter(array_map(static fn (array $l): ?array => self::normaliserHorsRusid($l), $brutes)));
            },
            true,
            SofOracleLignesCache::tagsLecture($cible, $plage->debut, $plage->fin),
        );

        return array_values(array_filter(
            $lignes,
            static fn (array $l): bool => !in_array($l['compte'], $bancaires, true) || $l['disponibilite'] === 'B',
        ));
    }

    /**
     * Montants RUSID (vue MCPT) par mois, poste comptable et compte, en FCFA.
     *
     * @param list<string> $comptes
     *
     * @return list<array<string, mixed>>
     */
    private function lireRusid(PlageDates $plage, array $comptes): array
    {
        if ($comptes === []) {
            return [];
        }
        $cible = self::LECTURE_RUSID.'-'.substr(md5(implode(',', $comptes)), 0, 8);
        $debut = $plage->debut->format('d/m/Y');
        $fin = $plage->fin->format('d/m/Y');

        return $this->oracleCache->obtenir(
            SofOracleLignesCache::cleLecture($cible, $plage->debut, $plage->fin),
            function () use ($debut, $fin, $comptes, $plage): array {
                try {
                    $brutes = $this->scriptPoolSof->extraireRecettesDouanieresRusid($debut, $fin, $comptes);
                } catch (\Throwable $e) {
                    throw new LectureOracleException('Extraction RUSID impossible : '.$e->getMessage());
                }

                return array_values(array_filter(array_map(static fn (array $l): ?array => self::normaliserRusid($l, $plage), $brutes)));
            },
            true,
            SofOracleLignesCache::tagsLecture($cible, $plage->debut, $plage->fin),
        );
    }

    /**
     * Comptes des préfixes de types, avec opérations sur la période, absents du référentiel.
     *
     * @return list<array{compte: string, nombre: int, montant: string}>
     */
    private function lireNonReferences(PlageDates $plage): array
    {
        $prefixes = array_values(array_filter(array_column($this->referentiel->typesActifs(), 'prefixe_controle')));
        if ($prefixes === []) {
            return [];
        }
        $references = $this->referentiel->comptesReferences();
        $cible = self::LECTURE_CONTROLE.'-'.substr(md5(implode(',', $prefixes).'|'.implode(',', $references)), 0, 8);
        $debut = $plage->debut->format('d/m/Y');
        $fin = $plage->fin->format('d/m/Y');

        return $this->oracleCache->obtenir(
            SofOracleLignesCache::cleLecture($cible, $plage->debut, $plage->fin),
            function () use ($debut, $fin, $prefixes, $references): array {
                try {
                    $brutes = $this->scriptPoolSof->extraireRecettesDouanieresNonReferences($debut, $fin, $prefixes, $references);
                } catch (\Throwable $e) {
                    throw new LectureOracleException('Contrôle des comptes douaniers non référencés impossible : '.$e->getMessage());
                }

                return array_map(static function (array $l): array {
                    $l = array_change_key_case($l, \CASE_UPPER);

                    return [
                        'compte' => (string) self::texte($l['C_IT'] ?? null),
                        'nombre' => (int) ($l['NB_LIGNES'] ?? 0),
                        'montant' => self::montant($l['M_OPER'] ?? null),
                    ];
                }, $brutes);
            },
            true,
            SofOracleLignesCache::tagsLecture($cible, $plage->debut, $plage->fin),
        );
    }

    /**
     * @param array<string, mixed> $l ligne Oracle (requête 1 de model-automatise-recettes-douanieres.sql)
     *
     * @return array<string, mixed>|null
     */
    private static function normaliserHorsRusid(array $l): ?array
    {
        $l = array_change_key_case($l, \CASE_UPPER);
        $dCpta = self::date($l['D_CPTA'] ?? null);
        $compte = self::texte($l['C_IT'] ?? null, 40);
        if ($dCpta === null || $compte === null) {
            return null;
        }
        $poste = self::texte($l['C_PCA'] ?? null, 16);
        $nRegl = self::texte($l['N_REGL'] ?? null, 32);
        $matricule = self::texte($l['N_MATTIR'] ?? null, 64);
        $montant = self::montant($l['M_REGL'] ?? null);
        $parties = [$poste, str_replace('-', '', $dCpta), $nRegl, self::texte($l['N_LIG_R'] ?? null)];
        $cle = in_array(null, $parties, true)
            ? implode('|', ['X', $compte, $matricule, $nRegl, $montant, $dCpta])
            : implode('|', $parties);

        return [
            'cle' => mb_substr($cle, 0, 96),
            'nature' => TypeCompteDouanier::NATURE_HORS_RUSID,
            'compte' => $compte,
            'd_cpta' => $dCpta,
            'poste' => $poste,
            'n_regl' => $nRegl,
            'n_op' => self::texte($l['N_OP'] ?? null, 32),
            'c_nat' => self::texte($l['C_NAT'] ?? null, 16),
            'matricule' => $matricule,
            'libelle' => self::texte($l['L_TIERS'] ?? null, 255) ?? self::texte($l['L_NP'] ?? null, 255),
            'disponibilite' => self::texte($l['C_NOP'] ?? null, 1),
            'nb_lignes' => 1,
            'montant' => $montant,
        ];
    }

    /**
     * Une ligne par mois × poste × compte ; datée du 1er du mois (ou du début de la période).
     *
     * @param array<string, mixed> $l ligne Oracle (requête 2 de model-automatise-recettes-douanieres.sql)
     *
     * @return array<string, mixed>|null
     */
    private static function normaliserRusid(array $l, PlageDates $plage): ?array
    {
        $l = array_change_key_case($l, \CASE_UPPER);
        $annee = (int) ($l['AAAA'] ?? 0);
        $mois = (int) ($l['MM'] ?? 0);
        $compte = self::texte($l['C_IT'] ?? null, 40);
        if ($annee < 1900 || $mois < 1 || $mois > 12 || $compte === null) {
            return null;
        }
        $premier = new \DateTimeImmutable(sprintf('%04d-%02d-01', $annee, $mois));
        $date = $premier < $plage->debut ? $plage->debut : $premier;
        $poste = self::texte($l['C_PC'] ?? null, 16) ?? self::texte($l['C_PCA'] ?? null, 16);

        return [
            'cle' => mb_substr(sprintf('RUSID|%s|%04d-%02d|%s', $compte, $annee, $mois, $poste ?? ''), 0, 96),
            'nature' => TypeCompteDouanier::NATURE_RUSID,
            'compte' => $compte,
            'd_cpta' => $date->format('Y-m-d'),
            'poste' => $poste,
            'n_regl' => null,
            'n_op' => null,
            'c_nat' => null,
            'matricule' => null,
            'libelle' => self::texte($l['LIBELLE'] ?? null, 255),
            'disponibilite' => null,
            'nb_lignes' => max(1, (int) ($l['NB_LIGNES'] ?? 1)),
            'montant' => self::montant($l['M_OPER'] ?? null),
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
            $cle = (string) $l['cle'];
            $n = ($vues[$cle] ?? 0) + 1;
            $vues[$cle] = $n;
            if ($n > 1) {
                $lignes[$i]['cle'] = mb_substr($cle, 0, 90).'#'.$n;
            }
        }

        return $lignes;
    }

    // ------------------------------------------------------------------ sérialisation

    /**
     * @return array<string, mixed>
     */
    private function serialiserExecution(ExecutionDouane $e): array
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
            'comptes_non_references' => count($e->getComptesNonReferences()),
        ];
    }

    /**
     * @param array<string, mixed> $l
     * @param array<string, mixed> $referentiel
     *
     * @return array<string, mixed>
     */
    private function serialiserOperation(array $l, array $referentiel, PlageDates $plage): array
    {
        $compte = (string) $l['compte'];
        $type = $referentiel['types'][$referentiel['comptes'][$compte]['type'] ?? ''] ?? null;
        $dCpta = self::date($l['d_cpta']);
        $encaissement = self::date($l['date_encaissement']);
        $effective = $encaissement ?? $dCpta;

        return [
            'id' => (int) $l['id'],
            'nature' => (string) $l['nature'],
            'nature_libelle' => TypeCompteDouanier::NATURES[(string) $l['nature']] ?? (string) $l['nature'],
            'compte' => $compte,
            'compte_libelle' => $referentiel['comptes'][$compte]['libelle'] ?? null,
            'type' => $type['code'] ?? null,
            'type_libelle' => $type['libelle'] ?? null,
            'd_cpta' => $dCpta,
            'date_encaissement' => $encaissement,
            'mois' => $effective !== null ? self::MOIS[(int) substr($effective, 5, 2) - 1].' '.substr($effective, 0, 4) : null,
            'hors_periode' => $effective !== null && ($effective < $plage->debutIso() || $effective > $plage->finIso()),
            'poste' => $l['poste'],
            'n_regl' => $l['n_regl'],
            'n_op' => $l['n_op'],
            'c_nat' => $l['c_nat'],
            'matricule' => $l['matricule'],
            'libelle' => $l['libelle'],
            'disponibilite' => $l['disponibilite'],
            'disponibilite_libelle' => self::DISPONIBILITES[(string) $l['disponibilite']] ?? null,
            'nb_lignes' => (int) $l['nb_lignes'],
            'montant' => self::somme('0', (string) $l['montant']),
            'statut' => (string) $l['statut'],
            'statut_libelle' => self::LIBELLES_STATUT[(string) $l['statut']] ?? (string) $l['statut'],
            'motif' => $l['motif'],
            'decide_par' => $l['decide_par'],
            'decide_le' => $l['decide_le'] !== null ? (new \DateTimeImmutable((string) $l['decide_le']))->format(\DateTimeInterface::ATOM) : null,
        ];
    }

    /**
     * @param array<string, mixed> $requete
     * @param array<string, mixed> $referentiel
     *
     * @return array{nature?: ?string, comptes?: ?list<string>, statut?: ?string, disponibilite?: ?string, corrigees?: bool, recherche?: ?string}
     */
    private function filtres(array $requete, array $referentiel): array
    {
        $nature = mb_strtoupper(trim((string) ($requete['nature'] ?? '')));
        $statut = mb_strtoupper(trim((string) ($requete['statut'] ?? '')));
        $disponibilite = mb_strtoupper(trim((string) ($requete['disponibilite'] ?? '')));
        $compte = trim((string) ($requete['compte'] ?? ''));
        $type = mb_strtoupper(trim((string) ($requete['type'] ?? '')));

        $comptes = null;
        if ($compte !== '') {
            $comptes = [$compte];
        }
        if ($type !== '') {
            $duType = array_keys(array_filter($referentiel['comptes'], static fn (array $c): bool => $c['type'] === $type));
            $comptes = $comptes !== null ? array_values(array_intersect($comptes, $duType)) : array_map('strval', $duType);
        }

        return [
            'nature' => array_key_exists($nature, TypeCompteDouanier::NATURES) ? $nature : null,
            'comptes' => $comptes,
            'statut' => array_key_exists($statut, self::LIBELLES_STATUT) ? $statut : null,
            'disponibilite' => array_key_exists($disponibilite, self::DISPONIBILITES) ? $disponibilite : null,
            'corrigees' => filter_var($requete['corrigees'] ?? false, FILTER_VALIDATE_BOOLEAN),
            'recherche' => mb_substr(trim((string) ($requete['recherche'] ?? '')), 0, 100),
        ];
    }

    private function executionOuverte(PlageDates $plage): ExecutionDouane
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
     * @return list<int>
     */
    private function anneesExecution(ExecutionDouane $execution): array
    {
        return range((int) $execution->getDateDebut()->format('Y'), (int) $execution->getDateFin()->format('Y'));
    }

    /**
     * @param array{code: string, libelle: string, nature: string} $type
     *
     * @return array{type: string, libelle: string, nature: string, nature_libelle: string, nombre: int, montant: string}
     */
    private static function ligneType(array $type): array
    {
        return [
            'type' => $type['code'],
            'libelle' => $type['libelle'],
            'nature' => $type['nature'],
            'nature_libelle' => TypeCompteDouanier::NATURES[$type['nature']] ?? $type['nature'],
            'nombre' => 0,
            'montant' => '0.00',
        ];
    }

    /**
     * @param array<string, array{statut: string, libelle: string, nombre: int, montant: string}> $statuts
     *
     * @return array<string, mixed>
     */
    private static function conservation(array $statuts): array
    {
        $extrait = '0.00';
        foreach ($statuts as $s) {
            $extrait = self::somme($extrait, $s['montant']);
        }
        $retenu = $statuts[Op::RETENUE]['montant'];
        $ecarte = $statuts[Op::ECARTEE]['montant'];
        $ecart = bcsub($extrait, self::somme($retenu, $ecarte), 2);

        return [
            'extrait' => $extrait,
            'retenu' => $retenu,
            'ecarte' => $ecarte,
            'ecart' => $ecart,
            'equilibre' => bccomp($ecart, '0', 2) === 0,
        ];
    }

    /**
     * @param list<array{montants: list<string>}> $lignes
     * @param list<string>                        $zeros
     *
     * @return list<string>
     */
    private static function sommeLignes(array $lignes, array $zeros): array
    {
        $out = $zeros;
        foreach ($lignes as $l) {
            foreach ($l['montants'] as $i => $v) {
                $out[$i] = self::somme($out[$i], $v);
            }
        }

        return $out;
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
     * Date Y-m-d depuis Oracle, PostgreSQL ou une saisie ; $stricte refuse une date impossible
     * (31/02) au lieu de la reporter au mois suivant.
     */
    private static function date(mixed $valeur, bool $stricte = false): ?string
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
            if ($date instanceof \DateTimeImmutable && (!$stricte || $date->format($format) === $brut)) {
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
