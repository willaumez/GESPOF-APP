<?php

declare(strict_types=1);

namespace App\Module\ServiceOperationsFinancieres\Depenses\Reglements\Service;

use App\Module\ServiceOperationsFinancieres\Commun\Audit\JournalAuditService;
use App\Module\ServiceOperationsFinancieres\Commun\Support\PlageDates;
use App\Module\ServiceOperationsFinancieres\Depenses\Reglements\Repository\TraitementReglementsRepository as Repository;
use App\Module\ServiceOperationsFinancieres\Depenses\Reglements\Support\TraitementReglementsCalcul as Calcul;
use App\Module\ServiceOperationsFinancieres\Entite\Depenses\DecisionReglement;
use App\Module\ServiceOperationsFinancieres\Entite\Depenses\ExecutionReglement as Execution;
use App\Module\ServiceOperationsFinancieres\Entite\Depenses\LigneReglement as Ligne;
use App\Module\ServiceOperationsFinancieres\Entite\Referentiel\RegleReglementOrdonnance as Regle;
use App\Module\ServiceOperationsFinancieres\Enum\DomaineFlechage;
use App\Module\ServiceOperationsFinancieres\Enum\SensMontantCompte;
use App\Module\ServiceOperationsFinancieres\Execution\Support\ExecutionDepensesCalcul;
use App\Module\ServiceOperationsFinancieres\Referentiels\Repository\ReferentielReglementsRepository;
use App\Module\ServiceOperationsFinancieres\Referentiels\Service\FlechageDeterministeService;
use App\Module\ServiceOperationsFinancieres\Referentiels\Service\ReferentielReglementsService;
use App\Module\ServiceOperationsFinancieres\Referentiels\Support\LignesSrotNomenclature;
use App\Module\ServiceOperationsFinancieres\Referentiels\Support\TableReglementsCalcul;
use App\Module\ServiceOperationsFinancieres\Srot\Service\RdModelCumulService;
use App\Shared\Entite\Utilisateur;
use App\Shared\Exception\ConflitMetierException;
use App\Shared\Exception\DonneesInvalidesException;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\SecurityBundle\Security;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\Lock\LockFactory;

/**
 * Chaîne « Règlements sur ordonnances » d'un mois : lit le lot dc-regl de l'exercice (fichier XRGV ou
 * extraction Oracle), écarte les doublons, classe chaque règlement par les règles du référentiel (ou la
 * décision de l'agent), vérifie la conservation et reporte dans la SROT la part des règlements : la
 * source dep_auto_ordonnances seulement, les autres sources des mêmes lignes ne changent pas.
 *
 * La date de fin de la topbar donne l'exercice et le mois.
 */
final class TraitementReglementsService
{
    /** Source des lignes fléchées de la chaîne (lue par ImpactFlechageLecteur et le RD Model). */
    public const SOURCE_FLECHAGE = 'dep_auto_ordonnances';

    public const PAR_PAGE_AUTORISES = [10, 25, 50, 100];
    public const PAR_PAGE_DEFAUT = 25;

    private const VERROU = 'sof_reglements_traitement';

    private const MOIS = ['', 'janvier', 'février', 'mars', 'avril', 'mai', 'juin', 'juillet', 'août', 'septembre', 'octobre', 'novembre', 'décembre'];

    /** @var array<int, Regle>|null règles du référentiel par ordre, lues une fois par requête */
    private ?array $regles = null;

    public function __construct(
        private readonly Repository $repository,
        private readonly ReferentielReglementsRepository $referentiel,
        private readonly FlechageDeterministeService $flechage,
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
     * Le mois : lot utilisé, cartes par statut, conservation, alertes et clôture.
     *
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
                static fn (string $statut, array $t): array => ['statut' => $statut, 'libelle' => Ligne::STATUTS[$statut]] + $t,
                array_keys($totaux),
                $totaux,
            ),
            'conservation' => $conservation,
            'alertes' => $this->alertes($annee, $mois, $lot, $couvre, $calcul, $totaux, $conservation),
            'cloture_possible' => !$moisClos && $refus === [],
            'refus_cloture' => $refus,
        ];
    }

    /**
     * Règlements du mois, paginés, avec filtres (statut, code, titre, q).
     *
     * @param array<string, mixed> $requete
     *
     * @return array<string, mixed>
     */
    public function lignes(PlageDates $plage, array $requete): array
    {
        [$annee, $mois] = self::periode($plage);
        [$page, $parPage] = self::pagination($requete);
        $statut = isset($requete['statut']) && isset(Ligne::STATUTS[(string) $requete['statut']]) ? (string) $requete['statut'] : null;
        $resultat = $this->repository->paginerLignes($annee, $mois, [
            'statut' => $statut,
            'code' => self::texte($requete['code'] ?? null),
            'titre' => self::texte($requete['titre'] ?? null),
            'q' => self::texte($requete['q'] ?? null),
        ], $page, $parPage);

        return $this->page($resultat, $page, $parPage);
    }

    /**
     * Part des règlements par ligne SROT et par mois de l'exercice, en deux blocs (exercices antérieurs,
     * exercice courant, d'après les règles du référentiel), et Hors SROT par motif.
     *
     * @return array<string, mixed>
     */
    public function etatSrot(PlageDates $plage): array
    {
        [$annee] = self::periode($plage);
        $execution = $this->repository->trouverExecution($annee);
        $retenu = $this->repository->retenuParCodeEtMois($annee);
        $hors = $this->repository->horsParMotifEtMois($annee);
        $libelles = LignesSrotNomenclature::lignes(LignesSrotNomenclature::DEPENSES, ReferentielReglementsService::SOURCE_NOMENCLATURE);
        $ordre = array_flip(array_column($libelles, 'code'));
        $libelle = array_column($libelles, 'libelle', 'code');

        $blocs = [Calcul::EXERCICE_ANTERIEUR => [], Calcul::EXERCICE_COURANT => [], 'AUTRES' => []];
        $blocDe = [];
        foreach ($this->regles() as $r) {
            if ($r->getCodeSrot() === null) {
                continue;
            }
            $bloc = match ($r->getExercice()) {
                Regle::EXERCICE_ANTERIEUR => Calcul::EXERCICE_ANTERIEUR,
                Regle::EXERCICE_COURANT => Calcul::EXERCICE_COURANT,
                default => 'AUTRES',
            };
            $blocDe[$r->getCodeSrot()] = isset($blocDe[$r->getCodeSrot()]) && $blocDe[$r->getCodeSrot()] !== $bloc ? 'AUTRES' : $bloc;
        }
        foreach (array_keys($retenu) as $code) {
            $blocDe[$code] ??= 'AUTRES';
        }
        foreach ($blocDe as $code => $bloc) {
            $blocs[$bloc][] = (string) $code;
        }

        $vide = array_fill(1, 12, '0.00');
        $totalGeneral = $vide;
        $sortie = [];
        foreach ([Calcul::EXERCICE_ANTERIEUR => 'Dépenses sur exercices antérieurs', Calcul::EXERCICE_COURANT => 'Dépenses sur exercice', 'AUTRES' => 'Autres lignes'] as $bloc => $titre) {
            $codes = $blocs[$bloc];
            if ($codes === []) {
                continue;
            }
            usort($codes, static fn (string $a, string $b): int => [$ordre[$a] ?? PHP_INT_MAX, $a] <=> [$ordre[$b] ?? PHP_INT_MAX, $b]);
            $totalBloc = $vide;
            $lignes = [];
            foreach ($codes as $code) {
                $mois = $vide;
                foreach ($retenu[$code] ?? [] as $m => $montant) {
                    $mois[$m] = $montant;
                    $totalBloc[$m] = bcadd($totalBloc[$m], $montant, 2);
                    $totalGeneral[$m] = bcadd($totalGeneral[$m], $montant, 2);
                }
                $lignes[] = ['code' => $code, 'libelle' => $libelle[$code] ?? $code, 'mois' => array_values($mois), 'total' => self::somme($mois)];
            }
            $sortie[] = ['bloc' => $bloc, 'titre' => $titre, 'lignes' => $lignes, 'mois' => array_values($totalBloc), 'total' => self::somme($totalBloc)];
        }

        $notes = $this->notesParMotif();
        $horsSrot = [];
        foreach ($hors as $motif => $parMois) {
            $mois = $vide;
            foreach ($parMois as $m => $t) {
                $mois[$m] = $t['montant'];
            }
            $horsSrot[] = ['motif' => $motif, 'explication' => $notes[$motif] ?? null, 'mois' => array_values($mois), 'total' => self::somme($mois)];
        }
        usort($horsSrot, static fn (array $a, array $b): int => bccomp($b['total'], $a['total'], 2));

        return [
            'exercice' => $annee,
            'mois_calcules' => $execution?->moisCalcules() ?? [],
            'mois_cloture' => $execution?->getMoisCloture() ?? 0,
            'blocs' => $sortie,
            'total' => ['mois' => array_values($totalGeneral), 'total' => self::somme($totalGeneral)],
            'hors_srot' => $horsSrot,
        ];
    }

    /**
     * Règlements d'une cellule du tableau SROT : ?mois=…&code=… (retenus) ou ?mois=…&motif=… (hors SROT).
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
        $filtres = $code !== null ? ['statut' => Ligne::RETENU, 'code' => $code] : ['statut' => Ligne::HORS_SROT, 'motif' => $motif];

        return $this->page($this->repository->paginerLignes($annee, $mois, $filtres, $page, $parPage), $page, $parPage) + [
            'mois' => $mois,
            'libelle_mois' => self::MOIS[$mois],
            'code' => $code,
            'motif' => $code === null ? $motif : null,
        ];
    }

    /**
     * Hors SROT par motif, rapprochement avec l'exécution budgétaire, doublons, clés en double,
     * décisions sans objet et lignes fléchées venues d'ailleurs.
     *
     * @return array<string, mixed>
     */
    public function controles(PlageDates $plage): array
    {
        [$annee, $mois] = self::periode($plage);
        $execution = $this->repository->trouverExecution($annee);
        $notes = $this->notesParMotif();

        $horsSrot = [];
        foreach ($this->repository->horsParMotifEtMois($annee) as $motif => $parMois) {
            $duMois = $parMois[$mois] ?? ['nb' => 0, 'montant' => '0.00'];
            $cumul = ['nb' => 0, 'montant' => '0.00'];
            foreach ($parMois as $m => $t) {
                if ($m <= $mois) {
                    $cumul['nb'] += $t['nb'];
                    $cumul['montant'] = bcadd($cumul['montant'], $t['montant'], 2);
                }
            }
            $horsSrot[] = ['motif' => $motif, 'explication' => $notes[$motif] ?? null, 'mois' => $duMois, 'cumul' => $cumul];
        }
        usort($horsSrot, static fn (array $a, array $b): int => bccomp($b['cumul']['montant'], $a['cumul']['montant'], 2));

        $doublonsExercice = $this->repository->doublons($annee, null);

        return [
            'exercice' => $annee,
            'mois' => $mois,
            'libelle_mois' => self::MOIS[$mois],
            'hors_srot' => $horsSrot,
            'rapprochement' => $this->rapprochement($annee, $mois, $execution),
            'doublons' => [
                'mois' => array_map(fn (array $l): array => $this->serialiserLigne($l), $this->repository->doublons($annee, $mois)),
                'exercice' => ['nb' => count($doublonsExercice), 'montant' => self::somme(array_column($doublonsExercice, 'montant'))],
            ],
            'cles_en_double' => $this->repository->clesEnDouble($annee, $mois),
            'decisions_sans_objet' => $this->repository->decisionsSansObjet($annee),
            'fleche_etranger' => $this->repository->flecheEtranger($annee, self::SOURCE_FLECHAGE),
        ];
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
            $periodeId = $this->repository->periodeId($annee, $mois)
                ?? throw new DonneesInvalidesException(sprintf('Aucune période SROT pour %s %d : créez-la d’abord.', self::MOIS[$mois], $annee));

            $lignes = $this->classerLot($lot['id'], $annee, $mois);
            $ecarts = $this->repository->transaction(function () use ($annee, $mois, $lignes, $periodeId): array {
                $this->repository->remplacerLignes($annee, $mois, $lignes);

                return $this->reporter($annee, $mois, $periodeId);
            });
            $this->rdModelCumulService->recalculerAuto($annee);

            $totaux = $this->totaux($annee, $mois);
            $bilan = [
                'mois' => $mois,
                'calcule_le' => (new \DateTimeImmutable())->format(\DATE_ATOM),
                'calcule_par' => $this->nomActeur(),
                'lot_id' => $lot['id'],
                'lot_date_fin' => $lot['date_fin'],
                'lignes' => count($lignes),
                'sans_date' => $this->repository->nbSansDate($lot['id']),
                'totaux' => $totaux,
                'ecarts_report' => $ecarts,
            ];
            $execution->enregistrerCalcul($mois, $bilan);
            $this->repository->enregistrer($execution);
            $this->journaliser('CALCULER', 'reglements_execution', sprintf('%d-%02d', $annee, $mois), null, $bilan);

            return $bilan;
        } finally {
            $verrou->release();
        }
    }

    /**
     * Décision sur un règlement qu'aucune règle ne classe : ligne SROT, ou Hors SROT avec un motif.
     * Gardée à la relance, par la clé du règlement.
     *
     * @param array<string, mixed> $donnees code_srot | motif_hors, commentaire
     *
     * @return array<string, mixed>
     */
    public function decider(PlageDates $plage, int $id, array $donnees): array
    {
        [$annee] = self::periode($plage);
        $ligne = $this->ligneDeLExercice($annee, $id);
        $execution = $this->repository->trouverExecution($annee);
        $this->exigerMoisOuvert($execution, (int) $ligne['mois']);
        if ($ligne['statut'] !== Ligne::A_CLASSER && $ligne['decision_id'] === null) {
            throw new ConflitMetierException(sprintf(
                'Ce règlement est classé par la règle %s : il n’attend pas de décision.',
                $ligne['regle_ordre'] ?? '—',
            ));
        }

        $erreurs = [];
        $code = self::texte($donnees['code_srot'] ?? null);
        $code = $code !== null ? mb_strtoupper($code) : null;
        $motif = self::texte($donnees['motif_hors'] ?? null);
        $commentaire = trim((string) ($donnees['commentaire'] ?? ''));
        $libelles = LignesSrotNomenclature::libelles(LignesSrotNomenclature::DEPENSES, ReferentielReglementsService::SOURCE_NOMENCLATURE);
        if ($code !== null && !isset($libelles[$code])) {
            $erreurs['code_srot'] = sprintf('« %s » n’est pas une ligne SROT de dépenses alimentée par les règlements.', $code);
        } elseif ($code === null && $motif === null) {
            $erreurs['code_srot'] = 'Choisissez une ligne SROT, ou « Hors SROT » avec un motif.';
        } elseif ($code === null && mb_strlen((string) $motif) > 80) {
            $erreurs['motif_hors'] = 'Le motif ne doit pas dépasser 80 caractères.';
        }
        if ($commentaire === '') {
            $erreurs['commentaire'] = 'Le commentaire est obligatoire.';
        } elseif (mb_strlen($commentaire) > 500) {
            $erreurs['commentaire'] = 'Le commentaire ne doit pas dépasser 500 caractères.';
        }
        if ($erreurs !== []) {
            throw DonneesInvalidesException::pourChamps($erreurs);
        }

        $avant = $this->serialiserLigne($ligne);
        $decision = $this->em->getRepository(DecisionReglement::class)->findOneBy(['exerciceAnnee' => $annee, 'cle' => $ligne['cle']])
            ?? new DecisionReglement($annee, (string) $ligne['cle']);
        $decision->decider($code, $motif, $commentaire, $this->nomActeur());
        $this->repository->enregistrer($decision);

        $this->repository->transaction(function () use ($id, $code, $motif, $decision, $annee, $ligne): void {
            $this->repository->classerLigne($id, $code !== null ? Ligne::RETENU : Ligne::HORS_SROT, $code, $code === null ? $motif : null, $decision->getId());
            $this->reporterSiPeriode($annee, (int) $ligne['mois']);
        });
        $this->rdModelCumulService->recalculerAuto($annee);

        $apres = $this->serialiserLigne($this->ligneDeLExercice($annee, $id));
        $this->journaliser('DECIDER', 'reglements_ligne', (string) $ligne['cle'], $avant, $apres + ['commentaire' => $commentaire]);

        return $apres;
    }

    /**
     * Retire la décision : le règlement redevient « À classer ».
     *
     * @return array<string, mixed>
     */
    public function annulerDecision(PlageDates $plage, int $id): array
    {
        [$annee] = self::periode($plage);
        $ligne = $this->ligneDeLExercice($annee, $id);
        $this->exigerMoisOuvert($this->repository->trouverExecution($annee), (int) $ligne['mois']);
        if ($ligne['decision_id'] === null) {
            throw new ConflitMetierException('Ce règlement n’a pas de décision.');
        }
        $avant = $this->serialiserLigne($ligne);
        $decision = $this->em->find(DecisionReglement::class, (int) $ligne['decision_id']);
        if ($decision !== null) {
            $this->em->remove($decision);
            $this->em->flush();
        }
        $this->repository->transaction(function () use ($id, $annee, $ligne): void {
            $this->repository->classerLigne($id, Ligne::A_CLASSER, null, null, null);
            $this->reporterSiPeriode($annee, (int) $ligne['mois']);
        });
        $this->rdModelCumulService->recalculerAuto($annee);

        $apres = $this->serialiserLigne($this->ligneDeLExercice($annee, $id));
        $this->journaliser('ANNULER_DECISION', 'reglements_ligne', (string) $ligne['cle'], $avant, $apres);

        return $apres;
    }

    /**
     * Clôture les mois jusqu'au mois de la période : chacun doit être calculé sur un lot qui le couvre,
     * sans règlement à classer, avec une conservation juste.
     *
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
        $this->journaliser('CLOTURER', 'reglements_execution', (string) $annee, null, ['mois_cloture' => $mois]);

        return $this->synthese($plage);
    }

    /**
     * Ce qui empêche de clôturer jusqu'au mois : chaque mois encore ouvert doit être calculé sur un lot
     * qui le couvre, sans règlement à classer, avec une conservation juste.
     *
     * @return list<string>
     */
    private function refusCloture(int $annee, int $mois, ?Execution $execution): array
    {
        $refus = [];
        for ($m = ($execution?->getMoisCloture() ?? 0) + 1; $m <= $mois; ++$m) {
            $calcul = $execution?->calculDuMois($m);
            $totaux = $this->totaux($annee, $m);
            $conservation = $calcul !== null ? Calcul::conservation($this->repository->totalLotDuMois((int) $calcul['lot_id'], $annee, $m), $totaux) : ['ok' => false, 'ecart' => '0.00'];
            foreach (Calcul::refusCloture($calcul !== null, $calcul !== null && Calcul::lotCouvre($calcul['lot_date_fin'] ?? null, $annee, $m), $totaux[Ligne::A_CLASSER]['nb'], $conservation) as $r) {
                $refus[] = sprintf('%s : %s', ucfirst(self::MOIS[$m]), $r);
            }
        }

        return $refus;
    }

    // ------------------------------------------------------------------
    // Calcul
    // ------------------------------------------------------------------

    /**
     * Statut de chaque règlement du mois dans le lot.
     *
     * @return list<array<string, mixed>>
     */
    private function classerLot(int $lotId, int $annee, int $mois): array
    {
        $decisions = $this->repository->decisions($annee);
        $regles = $this->regles();
        $lignes = [];
        foreach ($this->repository->lignesLotDuMois($lotId, $annee, $mois) as $l) {
            $date = $l['dat_regl'] !== null ? substr((string) $l['dat_regl'], 0, 10) : null;
            $regle = null;
            if (empty($l['est_doublon']) && TableReglementsCalcul::motifAClasser($l['titre'], $l['nat']) === null) {
                $res = $this->flechage->flecher(DomaineFlechage::REGLEMENT, [
                    'categorie' => (string) ($l['categ'] ?? ''),
                    'type' => (string) ($l['type'] ?? ''),
                    'titre' => trim((string) $l['titre']),
                    'nature' => trim((string) $l['nat']),
                    'mdr' => trim((string) ($l['mdr'] ?? '')) === '' ? 0 : trim((string) $l['mdr']),
                ], new \DateTimeImmutable($date ?? sprintf('%04d-%02d-01', $annee, $mois)));
                $ordre = isset($res['meta']['regle']) ? (int) $res['meta']['regle'] : null;
                if ($ordre !== null && isset($regles[$ordre])) {
                    $regle = ['ordre' => $ordre, 'code' => $regles[$ordre]->getCodeSrot(), 'motif' => $regles[$ordre]->getMotifHors()];
                }
            }
            $cle = Calcul::cle($l['ordonnance'], $l['n_regl'], $date);
            $statut = Calcul::classer($l, $regle, $decisions[$cle] ?? null);
            $lignes[] = $statut + [
                'exercice_annee' => $annee,
                'mois' => $mois,
                'lot_id' => $lotId,
                'dc_reglement_id' => (int) $l['id'],
                'cle' => mb_substr($cle, 0, 80),
                'date_reglement' => $date,
                'ordonnance' => self::texte($l['ordonnance']),
                'numero_reglement' => self::texte($l['n_regl']),
                'exercice' => Calcul::exercice($l['type']),
                'titre' => self::texte($l['titre']),
                'nature' => self::texte($l['nat']),
                'libelle_nature' => self::texte($l['nature']),
                'mode' => self::texte($l['mdr']),
                'categorie' => self::texte($l['categ']),
                'beneficiaire' => self::texte($l['nom']),
                'montant' => bcadd((string) ($l['m_regl'] ?? '0'), '0', 2),
            ];
        }

        return $lignes;
    }

    /**
     * Remplace le report SROT du mois (source de la chaîne seulement) par les règlements retenus.
     *
     * @return list<array{code: string, avant: string, apres: string, ecart: string}> écarts avec le report précédent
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
     * Rapprochement par titre avec le périmètre de l'exécution budgétaire, sur les mêmes règlements du
     * lot (mois calculés avec le lot actuel), et ce qui explique l'écart.
     *
     * @return array<string, mixed>
     */
    private function rapprochement(int $annee, int $mois, ?Execution $execution): array
    {
        [$lot] = $this->lotDuMois($annee, $mois);
        $moisCompares = [];
        foreach ($execution?->moisCalcules() ?? [] as $m) {
            if ($m <= $mois && $lot !== null && (int) ($execution?->calculDuMois($m)['lot_id'] ?? 0) === $lot['id']) {
                $moisCompares[] = $m;
            }
        }
        if ($lot === null || $moisCompares === []) {
            return ['mois' => [], 'titres' => [], 'chaine_seulement' => [], 'execution_seulement' => [], 'message' => 'Aucun mois calculé avec le lot actuel : lancez ou relancez le calcul.'];
        }

        $chaine = $this->repository->lignesPourRapprochement($annee, $moisCompares);
        $perimetre = ExecutionDepensesCalcul::retenusReglementsSansDedup($this->repository->lignesLotPourRapprochement($lot['id'], $annee, $moisCompares), $annee);
        $dansExecution = [];
        $parTitreExecution = [];
        foreach ($perimetre as $r) {
            $dansExecution[(int) $r['id']] = true;
            $t = Calcul::titre($r['titre'] ?? null);
            $parTitreExecution[$t] = bcadd($parTitreExecution[$t] ?? '0.00', (string) $r['m_regl'], 2);
        }
        $parTitreChaine = [];
        $chaineSeulement = [];
        $executionSeulement = [];
        foreach ($chaine as $idLot => $l) {
            $retenu = $l['statut'] === Ligne::RETENU;
            if ($retenu) {
                $t = Calcul::titre($l['titre']);
                $parTitreChaine[$t] = bcadd($parTitreChaine[$t] ?? '0.00', $l['montant'], 2);
            }
            $libelle = $l['statut'] === Ligne::HORS_SROT ? 'Hors SROT · '.$l['motif'] : Ligne::STATUTS[$l['statut']];
            if ($retenu && !isset($dansExecution[$idLot])) {
                $chaineSeulement[$libelle] = self::cumuler($chaineSeulement[$libelle] ?? null, $l['montant']);
            } elseif (!$retenu && isset($dansExecution[$idLot])) {
                $executionSeulement[$libelle] = self::cumuler($executionSeulement[$libelle] ?? null, $l['montant']);
            }
        }
        $enListe = static fn (array $groupes): array => array_map(static fn (string $k, array $v): array => ['libelle' => $k] + $v, array_keys($groupes), $groupes);

        return [
            'mois' => $moisCompares,
            'titres' => Calcul::rapprochement($parTitreChaine, $parTitreExecution),
            'chaine_seulement' => $enListe($chaineSeulement),
            'execution_seulement' => $enListe($executionSeulement),
            'message' => null,
        ];
    }

    // ------------------------------------------------------------------
    // Outils
    // ------------------------------------------------------------------

    /**
     * Le lot actif le plus récent qui couvre le mois ; sinon le plus récent, qui ne le couvre pas.
     *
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
            ? sprintf('Source manquante : aucun lot de règlements sur ordonnances (XRGV) pour %d. Importez le fichier ou lancez l’extraction (Imports › Extractions DC).', $annee)
            : sprintf('Source manquante : le lot XRGV s’arrête au %s, avant la fin de %s. Importez un fichier plus récent ou relancez l’extraction (Imports › Extractions DC).', self::dateFr($lot['date_fin']), self::MOIS[$mois]);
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
        $aClasser = $totaux[Ligne::A_CLASSER]['nb'];
        if ($aClasser > 0) {
            $alertes[] = ['niveau' => 'BLOQUANT', 'code' => 'A_CLASSER', 'message' => sprintf('%d règlement%s à classer : décidez d’une ligne SROT ou d’un motif hors SROT.', $aClasser, $aClasser > 1 ? 's' : '')];
        }
        if ($conservation !== null && !$conservation['ok']) {
            $alertes[] = ['niveau' => 'BLOQUANT', 'code' => 'CONSERVATION', 'message' => sprintf('Conservation fausse (écart de %s) : relancez le calcul.', $conservation['ecart'])];
        }
        $cles = $this->repository->clesEnDouble($annee, $mois);
        if ($cles !== []) {
            $alertes[] = ['niveau' => 'INFO', 'code' => 'CLES_EN_DOUBLE', 'message' => sprintf('%d clé%s ordonnance + n° + date en double après les doublons : vérifiez le lot (Contrôles).', count($cles), count($cles) > 1 ? 's' : '')];
        }
        if (($calcul['sans_date'] ?? 0) > 0) {
            $alertes[] = ['niveau' => 'INFO', 'code' => 'SANS_DATE', 'message' => sprintf('%d règlement%s du lot sans date de règlement : ils ne sont dans aucun mois.', $calcul['sans_date'], $calcul['sans_date'] > 1 ? 's' : '')];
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

    /**
     * @return array<int, Regle>
     */
    private function regles(): array
    {
        if ($this->regles === null) {
            $this->regles = [];
            foreach ($this->referentiel->dansLOrdre() as $r) {
                $this->regles[$r->getOrdre()] = $r;
            }
        }

        return $this->regles;
    }

    /**
     * Explication d'un motif hors SROT : la note de la première règle qui le donne.
     *
     * @return array<string, string>
     */
    private function notesParMotif(): array
    {
        $out = [];
        foreach ($this->regles() as $r) {
            if ($r->getMotifHors() !== null && $r->getNote() !== '' && !isset($out[$r->getMotifHors()])) {
                $out[$r->getMotifHors()] = $r->getNote();
            }
        }

        return $out;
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
    private function ligneDeLExercice(int $annee, int $id): array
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
        $libelles ??= LignesSrotNomenclature::libelles(LignesSrotNomenclature::DEPENSES, ReferentielReglementsService::SOURCE_NOMENCLATURE);
        $code = $l['code_srot'] !== null ? (string) $l['code_srot'] : null;

        return [
            'id' => (int) $l['id'],
            'mois' => (int) $l['mois'],
            'date' => $l['date_reglement'] !== null ? substr((string) $l['date_reglement'], 0, 10) : null,
            'ordonnance' => $l['ordonnance'],
            'numero_reglement' => $l['numero_reglement'],
            'exercice' => ['code' => (string) $l['exercice'], 'libelle' => $l['exercice'] === Calcul::EXERCICE_ANTERIEUR ? 'Antérieur' : 'Courant'],
            'titre' => $l['titre'],
            'nature' => $l['nature'],
            'libelle_nature' => $l['libelle_nature'],
            'mode' => $l['mode'],
            'categorie' => $l['categorie'],
            'beneficiaire' => $l['beneficiaire'],
            'montant' => bcadd((string) $l['montant'], '0', 2),
            'statut' => ['code' => (string) $l['statut'], 'libelle' => Ligne::STATUTS[(string) $l['statut']] ?? (string) $l['statut']],
            'code_srot' => $code,
            'libelle_srot' => $code !== null ? ($libelles[$code] ?? null) : null,
            'motif' => $l['motif'],
            'raison' => $l['raison'],
            'regle_ordre' => $l['regle_ordre'] !== null ? (int) $l['regle_ordre'] : null,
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

        return [
            is_int($page) && $page > 0 ? $page : 1,
            in_array($parPage, self::PAR_PAGE_AUTORISES, true) ? $parPage : self::PAR_PAGE_DEFAUT,
        ];
    }

    /**
     * @return array{0: int, 1: int} exercice et mois de la période (date de fin de la topbar)
     */
    private static function periode(PlageDates $plage): array
    {
        return [(int) $plage->fin->format('Y'), (int) $plage->fin->format('n')];
    }

    /**
     * @param array{nb: int, montant: string}|null $groupe
     *
     * @return array{nb: int, montant: string}
     */
    private static function cumuler(?array $groupe, string $montant): array
    {
        return ['nb' => ($groupe['nb'] ?? 0) + 1, 'montant' => bcadd($groupe['montant'] ?? '0.00', $montant, 2)];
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
        if ($iso === null || strlen($iso) < 10) {
            return '—';
        }

        return sprintf('%s/%s/%s', substr($iso, 8, 2), substr($iso, 5, 2), substr($iso, 0, 4));
    }

    /**
     * @param array<string, mixed>|null $avant
     * @param array<string, mixed>|null $apres
     */
    private function journaliser(string $action, string $objet, string $cle, ?array $avant, ?array $apres): void
    {
        $this->journalAuditService->enregistrer($action, $objet, $cle, $this->acteur(), $avant, $apres);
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
