<?php

declare(strict_types=1);

namespace App\Module\ServiceOperationsFinancieres\Recettes\Tva;

use App\Module\ServiceOperationsFinancieres\Commun\Audit\JournalAuditService;
use App\Module\ServiceOperationsFinancieres\Commun\Oracle\AnnulationChargements;
use App\Module\ServiceOperationsFinancieres\Commun\Oracle\LectureOracleException;
use App\Module\ServiceOperationsFinancieres\Commun\Oracle\ScriptPoolSof;
use App\Module\ServiceOperationsFinancieres\Commun\Support\ExtractionConcurrente;
use App\Module\ServiceOperationsFinancieres\Commun\Support\PlageDates;
use App\Module\ServiceOperationsFinancieres\Entite\Recette\DecisionTva;
use App\Module\ServiceOperationsFinancieres\Entite\Recette\ExecutionTva;
use App\Module\ServiceOperationsFinancieres\Entite\Recette\MandatTva;
use App\Module\ServiceOperationsFinancieres\Entite\Recette\ResteAPayerTva;
use App\Module\ServiceOperationsFinancieres\Entite\Referentiel\CompteTva;
use App\Module\ServiceOperationsFinancieres\Entite\Referentiel\ParametreFiscal;
use App\Module\ServiceOperationsFinancieres\Entite\Referentiel\ParametreTva;
use App\Module\ServiceOperationsFinancieres\Recettes\Fiscales\TraitementFiscalRepository;
use App\Module\ServiceOperationsFinancieres\Referentiels\Parametrable\Support\CompositionNomenclature;
use App\Module\ServiceOperationsFinancieres\Referentiels\Repository\ReferentielFiscalRepository;
use App\Module\ServiceOperationsFinancieres\Referentiels\Repository\ReferentielTvaRepository;
use App\Module\ServiceOperationsFinancieres\Srot\Service\RdModelCumulService;
use App\Module\ServiceOperationsFinancieres\Srot\Support\NomenclatureSrotLoader;
use App\Shared\Entite\Utilisateur;
use App\Shared\Exception\DonneesInvalidesException;
use Symfony\Bundle\SecurityBundle\Security;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\Lock\LockFactory;

/**
 * Chaîne des remboursements de TVA, sur l'exercice à date (du 1er janvier à la date de situation) :
 *
 *  1. extraction Oracle : mandats DC réglés, règlements IG, restes à payer ;
 *  2. appariement mandat ↔ règlement, un pour un ; seuls les mandats retrouvés comptent, pour le
 *     montant IG ;
 *  3. classement : courant ou antérieur (année d'émission), ligne SROT, mois, pétrole ou non ;
 *  4. report SROT par ligne et par mois ; les mois clôturés gardent leur montant.
 *
 * Comptes, natures, lignes SROT, règle d'appariement et sociétés viennent des référentiels. Les
 * calculs sont dans {@see TraitementTvaCalcul}.
 */
final class TraitementTvaService
{
    /** Source des lignes fléchées écrites par le report SROT. */
    public const SOURCE_FLECHAGE = 'tva_traitement';

    /** Ancien report du rapprochement des lots F4 / F1, remplacé par la chaîne. */
    private const SOURCES_REMPLACEES = ['tva_remboursements'];

    public const PAR_PAGE_AUTORISES = [10, 25, 50, 100];
    private const PAR_PAGE_DEFAUT = 25;
    private const VERROU = 'sof_tva_traitement';

    public const LIBELLES_STATUT = [
        MandatTva::RETENU => 'Retenu',
        MandatTva::NON_RETROUVE => 'Non retrouvé dans IG',
        MandatTva::ECARTE => 'Écarté · motif saisi',
    ];
    private const LIBELLES_EXERCICE = [MandatTva::COURANT => 'Courant', MandatTva::ANTERIEUR => 'Antérieur'];
    private const LIBELLES_MOTIF = [
        MandatTva::MOTIF_COMPENSATION => 'Compensation, sans décaissement',
        MandatTva::MOTIF_SANS_NATURE => 'Réglé dans IG sans nature',
    ];
    private const LIBELLES_ALERTE = [
        'MATRICULE_DIFFERENT' => 'Matricule différent',
        'MONTANT_MULTIPLE' => 'Montant présent plusieurs fois',
        ...self::LIBELLES_MOTIF,
        'INTROUVABLE' => 'Introuvable dans IG',
        'DECISION' => 'Décision de l’agent',
    ];

    private const TRIS_MANDATS = [
        'date' => 'm.dat_regl %s, m.id',
        'montant' => 'm.montant %s, m.id',
        'beneficiaire' => 'm.beneficiaire %s NULLS LAST, m.dat_regl, m.id',
        'n_emis' => 'CAST(m.n_emis AS BIGINT) %s, m.id',
    ];
    private const TRIS_REGLEMENTS = ['date' => 'r.d_cpta %s, r.id', 'montant' => 'r.montant %s, r.id'];
    private const TRIS_RESTES = ['date' => 'p.d_emis %s, p.ref', 'montant' => 'p.montant %s, p.ref', 'beneficiaire' => 'p.beneficiaire %s NULLS LAST, p.ref'];

    private const MOIS = ['Janvier', 'Février', 'Mars', 'Avril', 'Mai', 'Juin', 'Juillet', 'Août', 'Septembre', 'Octobre', 'Novembre', 'Décembre'];

    public function __construct(
        private readonly TraitementTvaRepository $repository,
        private readonly ReferentielTvaRepository $referentiel,
        private readonly ReferentielFiscalRepository $referentielFiscal,
        private readonly TraitementFiscalRepository $srot,
        private readonly ConversionTvaService $conversion,
        private readonly ScriptPoolSof $scriptPoolSof,
        private readonly RdModelCumulService $rdModelCumulService,
        private readonly JournalAuditService $journalAuditService,
        private readonly Security $security,
        #[Autowire(service: 'sof.lock.factory')]
        private readonly LockFactory $verrous,
        private readonly ?AnnulationChargements $annulation = null,
    ) {
    }

    // ------------------------------------------------------------------ lecture

    /**
     * Synthèse de l'exercice jusqu'à la date de fin : statuts, conservation, contrôles, alertes.
     *
     * @return array<string, mixed>
     */
    public function synthese(PlageDates $plage): array
    {
        $execution = $this->execution($plage);
        $statuts = [];
        foreach (self::LIBELLES_STATUT as $statut => $libelle) {
            $statuts[$statut] = ['statut' => $statut, 'libelle' => $libelle, 'nombre' => 0, 'montant' => '0.00'];
        }
        $retenuIg = '0.00';
        $motifs = [];
        $total = '0.00';
        if ($execution !== null) {
            foreach ($this->repository->totauxMandats((int) $execution->getId(), $plage->finIso()) as $t) {
                $statuts[$t['statut']]['nombre'] += $t['nombre'];
                $statuts[$t['statut']]['montant'] = bcadd($statuts[$t['statut']]['montant'], $t['montant'], 2);
                $total = bcadd($total, $t['montant'], 2);
                $retenuIg = bcadd($retenuIg, $t['montant_ig'], 2);
                if ($t['statut'] === MandatTva::NON_RETROUVE) {
                    $motifs[$t['motif'] ?? ''] = ['nombre' => $t['nombre'], 'montant' => bcadd($t['montant'], '0', 2)];
                }
            }
        }
        $somme = array_reduce($statuts, static fn (string $s, array $l): string => bcadd($s, $l['montant'], 2), '0.00');
        $sansMandat = $execution !== null
            ? $this->repository->paginerReglementsSansMandat((int) $execution->getId(), $plage->finIso(), '', 'r.id', 1, 1)
            : ['total' => 0, 'montant' => '0'];
        $sansMandat = ['nombre' => $sansMandat['total'], 'montant' => bcadd($sansMandat['montant'], '0', 2)];

        return [
            'periode' => ['debut' => sprintf('%d-01-01', self::annee($plage)), 'fin' => $plage->finIso()],
            'execution' => $execution !== null ? self::serialiserExecution($execution) : null,
            'statuts' => array_values($statuts),
            'conservation' => ['total_dc' => $total, 'reparti' => $somme, 'ecart' => bcsub($total, $somme, 2), 'equilibre' => bccomp($total, $somme, 2) === 0],
            'retenu_ig' => $retenuIg,
            'reglements_sans_mandat' => $sansMandat,
            'a_recalculer' => $execution !== null && $this->aRecalculer($execution),
            'alertes' => $execution !== null ? $this->alertes($execution, $plage, $motifs, $sansMandat) : [],
            'message' => $execution === null ? sprintf('Aucune extraction pour l’exercice %d. Lancez « Extraire ».', self::annee($plage)) : null,
        ];
    }

    /**
     * Mandats DC avec leur règlement IG et les autres règlements possibles.
     *
     * @param array<string, mixed> $requete
     *
     * @return array<string, mixed>
     */
    public function mandats(PlageDates $plage, array $requete): array
    {
        $execution = $this->execution($plage);
        $strict = $this->strict();
        $resultat = $this->lister($execution, $requete, self::TRIS_MANDATS, 'date', fn (int $id, string $ordre, int $page, int $parPage): array => $this->repository->paginerMandats(
            $id,
            $plage->finIso(),
            self::filtresMandats($requete),
            $ordre,
            $page,
            $parPage,
        ));
        $libres = $execution !== null
            ? $this->repository->reglementsLibres((int) $execution->getId(), array_map(static fn (array $l): string => bcadd((string) $l['montant'], '0', 2), $resultat['lignes']))
            : [];
        $paires = static fn (array $libelles): array => array_map(
            static fn (string $valeur, string $libelle): array => ['valeur' => $valeur, 'libelle' => $libelle],
            array_keys($libelles),
            array_values($libelles),
        );

        return [
            'lignes' => array_map(static function (array $l) use ($libres, $strict): array {
                $candidats = array_filter(
                    $libres[bcadd((string) $l['montant'], '0', 2)] ?? [],
                    static fn (array $r): bool => !$strict || TraitementTvaCalcul::matricule($r['matricule']) === TraitementTvaCalcul::matricule($l['matricule']),
                );

                return self::serialiserMandat($l) + ['candidats' => array_map(self::serialiserReglement(...), array_values($candidats))];
            }, $resultat['lignes']),
            'options' => [
                'statuts' => $paires(self::LIBELLES_STATUT),
                'exercices' => $paires(self::LIBELLES_EXERCICE),
                'alertes' => $paires(self::LIBELLES_ALERTE),
            ],
        ] + $resultat;
    }

    /**
     * @param array<string, mixed> $requete
     *
     * @return array<string, mixed>
     */
    public function reglementsSansMandat(PlageDates $plage, array $requete): array
    {
        $resultat = $this->lister($this->execution($plage), $requete, self::TRIS_REGLEMENTS, 'date', fn (int $id, string $ordre, int $page, int $parPage): array => $this->repository->paginerReglementsSansMandat(
            $id,
            $plage->finIso(),
            (string) ($requete['recherche'] ?? ''),
            $ordre,
            $page,
            $parPage,
        ));

        return ['lignes' => array_map(self::serialiserReglement(...), $resultat['lignes'])] + $resultat;
    }

    /**
     * Restes à payer à la date de fin, et leurs totaux par mois d'émission (par année avant l'exercice).
     *
     * @param array<string, mixed> $requete petrole (oui / non), emission (AAAA ou AAAA-MM), recherche, tri, ordre, page, par_page
     *
     * @return array<string, mixed>
     */
    public function restesAPayer(PlageDates $plage, array $requete): array
    {
        $execution = $this->execution($plage);
        $emission = trim((string) ($requete['emission'] ?? ''));
        $resultat = $this->lister($execution, ['ordre' => $requete['ordre'] ?? 'desc'] + $requete, self::TRIS_RESTES, 'montant', fn (int $id, string $ordre, int $page, int $parPage): array => $this->repository->paginerRestes(
            $id,
            $plage->finIso(),
            self::ouiNon($requete['petrole'] ?? null),
            preg_match('/^\d{4}(-\d{2})?$/', $emission) === 1 ? $emission : null,
            (string) ($requete['recherche'] ?? ''),
            $ordre,
            $page,
            $parPage,
        ));

        $groupes = [];
        $totaux = ['petrole' => '0.00', 'hors_petrole' => '0.00', 'total' => '0.00', 'nombre' => 0];
        foreach ($execution !== null ? $this->repository->totauxRestes((int) $execution->getId(), $plage->finIso()) : [] as $t) {
            $annee = substr($t['emission'], 0, 4);
            $courante = $annee === (string) self::annee($plage);
            $cle = $courante ? $t['emission'] : $annee;
            $groupes[$cle] ??= [
                'emission' => $cle,
                'libelle' => $courante ? self::MOIS[(int) substr($cle, 5, 2) - 1].' '.$annee : 'Année '.$annee,
                'nombre' => 0, 'petrole' => '0.00', 'hors_petrole' => '0.00', 'total' => '0.00',
            ];
            foreach ([&$groupes[$cle], &$totaux] as &$g) {
                $g['nombre'] += $t['nombre'];
                $nature = $t['petrole'] ? 'petrole' : 'hors_petrole';
                $g[$nature] = bcadd($g[$nature], $t['montant'], 2);
                $g['total'] = bcadd($g['total'], $t['montant'], 2);
            }
            unset($g);
        }

        return [
            'lignes' => array_map(static fn (array $l): array => [
                'ref' => (string) $l['ref'],
                'genre' => (string) $l['genre'],
                'genre_libelle' => ResteAPayerTva::GENRES[(string) $l['genre']] ?? (string) $l['genre'],
                'n_emis' => (string) $l['n_emis'],
                'n_regl' => self::nul($l['n_regl']),
                'd_emis' => (string) $l['d_emis'],
                'd_regl' => self::nul($l['d_regl']),
                'poste' => self::nul($l['poste']),
                'matricule' => self::nul($l['matricule']),
                'beneficiaire' => self::nul($l['beneficiaire']),
                'montant' => bcadd((string) $l['montant'], '0', 2),
                'petrole' => (bool) $l['petrole'],
                'objet' => self::nul($l['objet']),
                'blocage' => self::nul($l['blocage']),
            ], $resultat['lignes']),
            'par_emission' => array_values($groupes),
            'totaux' => $totaux,
        ] + $resultat;
    }

    /**
     * Remboursements courants et arriérés par mois, pétrole et hors pétrole, et TVA nette. S'arrête au
     * mois de la date de fin, même si l'extraction va plus loin.
     *
     * @return array<string, mixed>
     */
    public function etatSrot(PlageDates $plage): array
    {
        $annee = self::annee($plage);
        $execution = $this->execution($plage);
        $parametres = $this->referentiel->parametres();
        $libelles = array_column($this->referentiel->lignesSrot(), 'libelle', 'code');
        $montants = $execution !== null ? $this->montantsReportes($execution) : [];
        $zeros = array_fill(0, 12, '0.00');

        $lignes = [];
        $total = $zeros;
        foreach ([MandatTva::COURANT => ParametreTva::LIGNE_COURANTS, MandatTva::ANTERIEUR => ParametreTva::LIGNE_ARRIERES] as $exercice => $cle) {
            $code = $parametres[$cle] ?? '';
            $l = ['petrole' => $zeros, 'hors_petrole' => $zeros, 'total' => $zeros];
            for ($m = 1; $m <= (int) $plage->fin->format('n'); ++$m) {
                $l['petrole'][$m - 1] = $montants["$code|$m|P"] ?? '0.00';
                $l['hors_petrole'][$m - 1] = $montants["$code|$m|H"] ?? '0.00';
                $l['total'][$m - 1] = bcadd($l['petrole'][$m - 1], $l['hors_petrole'][$m - 1], 2);
                $total[$m - 1] = bcadd($total[$m - 1], $l['total'][$m - 1], 2);
            }
            $lignes[] = ['code' => $code, 'libelle' => $libelles[$code] ?? $code, 'exercice' => $exercice, 'cumul' => self::total($l['total'])] + $l;
        }

        return [
            'annee' => $annee,
            'mois' => self::MOIS,
            'execution' => $execution !== null ? self::serialiserExecution($execution) : null,
            'lignes' => $lignes,
            'total' => ['montants' => $total, 'cumul' => self::total($total)],
            'tva_nette' => $this->tvaNette($plage, $lignes, $libelles),
            'message' => $execution === null ? sprintf('Aucune extraction pour l’exercice %d.', $annee) : null,
        ];
    }

    /**
     * Synthèse TOFE du mois de fin, pétrole et hors pétrole : restes à payer, règlements, liquidations
     * (restes à payer + règlements courants), recettes à répartir, et conversion de la RMP Assala.
     *
     * @return array<string, mixed>
     */
    public function tofe(PlageDates $plage): array
    {
        $annee = self::annee($plage);
        $mois = (int) $plage->fin->format('n');
        $execution = $this->execution($plage);
        $rap = ['petrole' => '0.00', 'hors_petrole' => '0.00'];
        foreach ($execution !== null ? $this->repository->totauxRestes((int) $execution->getId(), $plage->finIso()) : [] as $t) {
            $nature = $t['petrole'] ? 'petrole' : 'hors_petrole';
            $rap[$nature] = bcadd($rap[$nature], $t['montant'], 2);
        }
        $lignes = array_column($this->etatSrot($plage)['lignes'], null, 'exercice');
        $cumule = static fn (array $montants): array => ['mois' => $montants[$mois - 1], 'cumul' => self::total(array_slice($montants, 0, $mois))];
        $aRepartir = $this->referentielFiscal->parametres()[ParametreFiscal::LIGNE_A_REPARTIR] ?? '';
        $parMois = $this->srot->montantsRdModel($annee)[$aRepartir] ?? [];

        $natures = [];
        foreach (['petrole' => 'Pétrole', 'hors_petrole' => 'Hors pétrole'] as $nature => $libelle) {
            $courants = $cumule($lignes[MandatTva::COURANT][$nature]);
            $natures[$nature] = [
                'libelle' => $libelle,
                'restes_a_payer' => $rap[$nature],
                'reglements_courants' => $courants,
                'reglements_arrieres' => $cumule($lignes[MandatTva::ANTERIEUR][$nature]),
                'liquidations' => ['mois' => bcadd($rap[$nature], $courants['mois'], 2), 'cumul' => bcadd($rap[$nature], $courants['cumul'], 2)],
                'recettes_a_repartir' => $nature === 'hors_petrole'
                    ? $cumule(array_map(static fn (int $m): string => bcadd($parMois[$m] ?? '0', '0', 2), range(1, 12)))
                    : null,
            ];
        }

        return [
            'annee' => $annee,
            'mois' => $mois,
            'mois_libelle' => self::MOIS[$mois - 1],
            'execution' => $execution !== null ? self::serialiserExecution($execution) : null,
            'ligne_a_repartir' => $aRepartir,
            'natures' => $natures,
            'conversion' => $this->conversion->conversion($annee, $mois),
            'message' => $execution === null ? sprintf('Aucune extraction pour l’exercice %d.', $annee) : null,
        ];
    }

    // ------------------------------------------------------------------ écriture

    /**
     * Extraire / Relancer : lit Oracle du 1er janvier à la date de fin, ou à la date de situation si
     * elle est plus avancée, calcule et reporte dans la SROT. Les décisions sont conservées.
     *
     * @return array<string, mixed>
     */
    public function extraire(PlageDates $plage): array
    {
        $demande = new \DateTimeImmutable();
        $verrou = $this->verrous->createLock(self::VERROU, 3600.0);
        $attendue = ExtractionConcurrente::prendre($verrou);

        try {
            if ($attendue && ExtractionConcurrente::vientDEtreFaite($this->execution($plage)?->getExtraitLe(), $demande)) {
                return $this->synthese($plage);
            }
            $annee = self::annee($plage);
            $execution = $this->execution($plage);
            $situation = $execution !== null ? max($plage->fin, $execution->getDateSituation()) : $plage->fin;
            $lu = $this->lireOracle($annee, $situation);

            $execution ??= new ExecutionTva($annee, $situation);
            $execution->marquerExtraite($situation, $this->nomActeur(), new \DateTimeImmutable());
            $this->repository->enregistrer($execution);
            $retires = $this->repository->synchroniser((int) $execution->getId(), $lu['mandats'], $lu['reglements'], $lu['restes']);
            $avant = $this->montantsSrot($annee);
            $this->recalculer($execution);
            $ecarts = $this->ecartsSrot($avant, $this->montantsSrot($annee));

            $bilan = [
                'date_situation' => $situation->format('Y-m-d'),
                'mandats' => count($lu['mandats']),
                'reglements' => count($lu['reglements']),
                'restes_a_payer' => count($lu['restes']),
            ] + $retires;
            $this->journaliser('EXTRAIRE', $execution, null, $bilan + ['ecarts_srot' => $ecarts]);

            return $this->synthese($plage) + ['extraction' => $bilan + ['ecarts_srot' => $ecarts]];
        } finally {
            $verrou->release();
        }
    }

    /**
     * Clôture des mois jusqu'à celui de la date de fin : leurs montants reportés ne bougent plus.
     *
     * @return array<string, mixed>
     */
    public function cloturer(PlageDates $plage): array
    {
        $execution = $this->executionExigee($plage);
        $mois = (int) $plage->fin->format('n');
        $refus = match (true) {
            $plage->finIso() !== $plage->fin->modify('last day of this month')->format('Y-m-d') => 'choisissez une période qui finit le dernier jour d’un mois',
            $plage->fin > $execution->getDateSituation() => sprintf('l’extraction s’arrête au %s, relancez-la', $execution->getDateSituation()->format('d/m/Y')),
            $mois <= $execution->getMoisCloture() => 'ce mois est déjà clôturé',
            $this->aRecalculer($execution) => 'le référentiel a changé depuis le dernier calcul, recalculez d’abord',
            default => null,
        };
        if ($refus !== null) {
            throw new DonneesInvalidesException('Clôture impossible : '.$refus.'.');
        }
        $avant = ['mois_cloture' => $execution->getMoisCloture()];
        $montants = array_filter(
            $this->montantsReportes($execution),
            static fn (string $cle): bool => (int) explode('|', $cle)[1] <= $mois,
            \ARRAY_FILTER_USE_KEY,
        );
        $execution->cloturer($mois, $montants, $this->nomActeur(), new \DateTimeImmutable());
        $this->repository->enregistrer($execution);
        $this->reporterSrot($execution);
        $this->journaliser('CLOTURER', $execution, $avant, ['mois_cloture' => $mois, 'montants' => $montants]);

        return $this->synthese($plage);
    }

    /**
     * Décisions de l'agent, chacune journalisée :
     *  - ecarter : le mandat ne compte pas (motif obligatoire) ;
     *  - apparier : règlement IG choisi (reglement_id) pour un mandat ;
     *  - desapparier : le mandat n'a pas de règlement ;
     *  - annuler : retour à l'appariement automatique ;
     *  - recalculer : sans relire Oracle (référentiel ou liste des sociétés modifiés).
     *
     * @param array<string, mixed> $donnees
     *
     * @return array{nombre: int, message: string}
     */
    public function decider(PlageDates $plage, array $donnees): array
    {
        $execution = $this->executionExigee($plage);
        $action = trim((string) ($donnees['action'] ?? ''));
        if ($action === 'recalculer') {
            $nombre = $this->recalculer($execution);
            $this->journaliser('RECALCULER', $execution, null, ['mandats_modifies' => $nombre]);

            return ['nombre' => $nombre, 'message' => sprintf('Calcul refait : %d mandat(s) modifié(s).', $nombre)];
        }
        $decision = [
            'ecarter' => DecisionTva::ECARTER, 'apparier' => DecisionTva::APPARIER, 'desapparier' => DecisionTva::DESAPPARIER, 'annuler' => null,
        ];
        if (!array_key_exists($action, $decision)) {
            throw new DonneesInvalidesException('Action inconnue.');
        }

        $ids = array_values(array_unique(array_filter(
            array_map('intval', is_array($donnees['ids'] ?? null) ? $donnees['ids'] : []),
            static fn (int $id): bool => $id > 0,
        )));
        $mandats = $ids !== [] ? $this->repository->lireMandats((int) $execution->getId(), $ids) : [];
        if ($mandats === [] || count($mandats) !== count($ids)) {
            throw new DonneesInvalidesException($ids === [] ? 'Sélectionnez au moins un mandat.' : 'Mandat introuvable pour cet exercice.');
        }
        foreach ($mandats as $m) {
            if ((int) ($m['mois'] ?? substr((string) $m['dat_regl'], 5, 2)) <= $execution->getMoisCloture()) {
                throw new DonneesInvalidesException(sprintf('%s est clôturé : ses mandats ne se modifient plus.', self::MOIS[(int) substr((string) $m['dat_regl'], 5, 2) - 1]));
            }
        }
        $motif = trim((string) ($donnees['motif'] ?? ''));
        if ($action === 'ecarter' && $motif === '') {
            throw DonneesInvalidesException::pourChamps(['motif' => 'Le motif est obligatoire pour écarter un mandat.']);
        }
        if (mb_strlen($motif) > 500) {
            throw DonneesInvalidesException::pourChamps(['motif' => 'Le motif ne doit pas dépasser 500 caractères.']);
        }
        $reglement = $action === 'apparier' ? $this->reglementChoisi($execution, $mandats, (int) ($donnees['reglement_id'] ?? 0)) : null;

        $le = new \DateTimeImmutable();
        foreach ($mandats as $m) {
            $apres = ['decision' => $decision[$action], 'cle_reglement' => $reglement, 'motif' => $motif !== '' ? $motif : null];
            $this->repository->ecrireDecision(self::annee($plage), (string) $m['cle'], $apres['decision'], $apres['cle_reglement'], $apres['motif'], $this->nomActeur(), $le);
            $this->journalAuditService->enregistrer(
                ['ecarter' => 'ECARTER', 'apparier' => 'APPARIER', 'desapparier' => 'DESAPPARIER', 'annuler' => 'ANNULER_DECISION'][$action],
                'tva_mandat',
                (string) $m['cle'],
                $this->acteur(),
                ['statut' => $m['statut'], 'decision' => $m['decision'], 'cle_reglement' => $m['cle_reglement'], 'motif' => $m['motif']],
                $apres,
            );
        }
        $this->recalculer($execution);

        return ['nombre' => count($mandats), 'message' => sprintf('%d mandat(s) mis à jour.', count($mandats))];
    }

    // ------------------------------------------------------------------ étapes

    /**
     * @return array{mandats: list<array<string, mixed>>, reglements: list<array<string, mixed>>, restes: list<array<string, mixed>>}
     */
    private function lireOracle(int $annee, \DateTimeImmutable $situation): array
    {
        $lignes = $this->referentiel->lignesActives();
        $role = static fn (string $r): array => array_values(array_filter($lignes, static fn (array $l): bool => $l['role'] === $r));
        [$dc, $ig] = [$role(CompteTva::MANDATS_DC), $role(CompteTva::REGLEMENTS_IG)];
        if ($dc === [] || $ig === []) {
            throw new DonneesInvalidesException('Le référentiel « Remboursements TVA » doit avoir une ligne active pour chaque rôle.');
        }
        $debut = sprintf('01/01/%d', $annee);
        $fin = $situation->format('d/m/Y');
        $natures = static fn (array $l): array => array_values(array_filter(array_column($l, 'nature'), static fn (string $n): bool => $n !== ''));
        try {
            $mandats = $this->scriptPoolSof->extraireTvaMandats($debut, $fin, array_column($dc, 'compte'), $natures($dc));
            $reglements = $this->scriptPoolSof->extraireTvaReglements($debut, $fin, array_column($ig, 'compte'), $natures($ig));
            $restes = $this->scriptPoolSof->extraireTvaRestesAPayer($fin, array_column($dc, 'compte'), $natures($dc));
        } catch (\Throwable $e) {
            throw new LectureOracleException('Extraction des remboursements de TVA impossible : '.$e->getMessage());
        }
        $this->annulation?->verifier();

        return [
            'mandats' => self::uniques(array_filter(array_map(static fn (array $l): ?array => self::normaliserMandat($l, $dc), $mandats))),
            // Un règlement sans nature est gardé pour être signalé ; admis ou non, le calcul le dira.
            'reglements' => self::uniques(array_filter(
                array_map(self::normaliserReglement(...), $reglements),
                static fn (array $r): bool => $r['nature'] === null || self::admis($r, $ig),
            )),
            'restes' => self::uniques(array_filter(array_map(static fn (array $l): ?array => self::normaliserReste($l, $dc), $restes))),
        ];
    }

    /** Admission, appariement, classement et report. Renvoie le nombre de mandats modifiés. */
    private function recalculer(ExecutionTva $execution): int
    {
        $id = (int) $execution->getId();
        $ig = array_values(array_filter($this->referentiel->lignesActives(), static fn (array $l): bool => $l['role'] === CompteTva::REGLEMENTS_IG));
        $reglements = array_map(static fn (array $r): array => ['admis' => self::admis($r, $ig)] + $r, $this->repository->reglementsPourCalcul($id));
        $this->repository->ecrireAdmis(array_column($reglements, 'admis', 'id'));
        $modifies = $this->repository->ecrireCalcul(TraitementTvaCalcul::classer(
            $this->repository->mandatsPourCalcul($id),
            $reglements,
            $this->repository->decisions($execution->getExerciceAnnee()),
            $this->referentiel->parametres(),
            $this->repository->matriculesPetroliers(),
            $execution->getExerciceAnnee(),
        ));
        $execution->marquerCalculee($this->empreinte(), new \DateTimeImmutable());
        $this->repository->enregistrer($execution);
        $this->reporterSrot($execution);

        return $modifies;
    }

    /** Une ligne fléchée par ligne SROT et par mois, puis recalcul des montants mensuels. */
    private function reporterSrot(ExecutionTva $execution): void
    {
        $annee = $execution->getExerciceAnnee();
        $periodes = $this->srot->periodesParMois($annee);
        $totaux = [];
        foreach ($this->montantsReportes($execution) as $cle => $montant) {
            [$code, $mois] = explode('|', $cle);
            $totaux[$code.'|'.$mois] = bcadd($totaux[$code.'|'.$mois] ?? '0.00', $montant, 2);
        }
        $lignes = [];
        foreach ($totaux as $cle => $montant) {
            [$code, $mois] = explode('|', $cle);
            if (isset($periodes[(int) $mois]) && bccomp($montant, '0', 2) !== 0) {
                $lignes[] = [
                    'source_id' => sprintf('%s:%04d-%02d', $code, $annee, $mois),
                    'periode_id' => $periodes[(int) $mois],
                    'rubrique_code' => $code,
                    'mois' => (int) $mois,
                    'montant' => $montant,
                ];
            }
        }
        $this->srot->remplacerFlechage($annee, self::SOURCE_FLECHAGE, [self::SOURCE_FLECHAGE, ...self::SOURCES_REMPLACEES], $lignes);
        $this->rdModelCumulService->recalculerAuto($annee);
    }

    /**
     * @return array<string, string> « ligne|mois|P ou H » → montant
     */
    private function montantsReportes(ExecutionTva $execution): array
    {
        return TraitementTvaCalcul::montantsReportes($this->repository->retenus((int) $execution->getId()), $execution->getMontantsClotures(), $execution->getMoisCloture());
    }

    /**
     * Règlement correspond à une ligne active : compte, disponibilité, et nature dans sa table (une
     * table absente dans Oracle est acceptée).
     *
     * @param array<string, mixed>        $reglement
     * @param list<array<string, string>> $lignes
     */
    private static function admis(array $reglement, array $lignes): bool
    {
        foreach ($lignes as $l) {
            $nature = $l['nature'] === ''
                ? $reglement['nature'] === null
                : $reglement['nature'] === $l['nature'] && in_array($reglement['table_nature'], [null, $l['table_nature']], true);
            if ($nature && $l['compte'] === $reglement['compte'] && str_contains($l['disponibilites'], (string) $reglement['disponibilite'])) {
                return true;
            }
        }

        return false;
    }

    /**
     * Règlement choisi par l'agent pour un mandat : libre et de même montant (et de même matricule en
     * mode strict). Renvoie sa clé.
     *
     * @param list<array<string, mixed>> $mandats
     */
    private function reglementChoisi(ExecutionTva $execution, array $mandats, int $id): string
    {
        if (count($mandats) !== 1) {
            throw new DonneesInvalidesException('Choisissez un règlement pour un seul mandat à la fois.');
        }
        $r = $this->repository->lireReglement((int) $execution->getId(), $id);
        $m = $mandats[0];
        $refus = match (true) {
            $r === null || !$r['admis'] => 'Ce règlement est introuvable.',
            (bool) $r['pris'] => 'Ce règlement est déjà apparié à un autre mandat.',
            bccomp((string) $r['montant'], (string) $m['montant'], 2) !== 0 => 'Le règlement et le mandat n’ont pas le même montant.',
            $this->strict() && TraitementTvaCalcul::matricule($r['matricule']) !== TraitementTvaCalcul::matricule($m['matricule']) => 'En mode strict, le règlement doit avoir le même matricule que le mandat.',
            default => null,
        };
        if ($refus !== null) {
            throw new DonneesInvalidesException($refus);
        }

        return (string) $r['cle'];
    }

    // ------------------------------------------------------------------ SROT

    /**
     * Ligne T.V.A. de la SROT : composition de la nomenclature qui retranche les deux lignes de
     * remboursements. Les lignes brutes viennent du RD Model (chaîne fiscale).
     *
     * @param list<array<string, mixed>> $remboursements
     * @param array<string, string>      $libelles
     *
     * @return array<string, mixed>|null null si la nomenclature n'a pas cette ligne
     */
    private function tvaNette(PlageDates $plage, array $remboursements, array $libelles): ?array
    {
        $dernier = (int) $plage->fin->format('n');
        $nomenclature = array_column(NomenclatureSrotLoader::charger('RECETTE'), null, 'ligne_rd');
        $retranches = array_column($remboursements, 'total', 'code');
        foreach ($nomenclature as $ligne) {
            $termes = [];
            foreach ($ligne['type'] === 'AGREGAT' ? CompositionNomenclature::parser($ligne['composition']) : [] as $t) {
                $termes[$nomenclature[$t['ligne']]['code'] ?? ''] = $t['signe'];
            }
            if (count(array_filter(array_keys($retranches), static fn (int|string $c): bool => ($termes[$c] ?? 0) === -1)) !== count($retranches)) {
                continue;
            }
            $rdModel = $this->srot->montantsRdModel(self::annee($plage));
            $net = array_fill(0, 12, '0.00');
            $brute = $net;
            $composantes = [];
            foreach ($termes as $code => $signe) {
                $montants = $retranches[$code] ?? array_map(static fn (int $m): string => $m <= $dernier ? bcadd($rdModel[$code][$m] ?? '0', '0', 2) : '0.00', range(1, 12));
                foreach ($montants as $i => $montant) {
                    $net[$i] = $signe < 0 ? bcsub($net[$i], $montant, 2) : bcadd($net[$i], $montant, 2);
                    $brute[$i] = $signe < 0 ? $brute[$i] : bcadd($brute[$i], $montant, 2);
                }
                $composantes[] = ['code' => (string) $code, 'libelle' => $libelles[$code] ?? (string) $code, 'signe' => $signe, 'montants' => $montants, 'cumul' => self::total($montants)];
            }

            return [
                'libelle' => ltrim($ligne['libelle'], '. '),
                'composantes' => $composantes,
                'montants' => $net,
                'cumul' => self::total($net),
                // Remboursements sans TVA brute : la chaîne fiscale du mois n'est pas faite ou pas reportée.
                'mois_sans_brute' => array_values(array_filter(
                    range(1, 12),
                    static fn (int $m): bool => bccomp($brute[$m - 1], '0', 2) === 0 && bccomp($net[$m - 1], '0', 2) !== 0,
                )),
            ];
        }

        return null;
    }

    /**
     * Montants de la SROT sur les lignes de remboursements, par « ligne|mois ».
     *
     * @return array<string, string>
     */
    private function montantsSrot(int $annee): array
    {
        $rdModel = $this->srot->montantsRdModel($annee);
        $out = [];
        foreach ($this->codesSrot() as $code) {
            foreach ($rdModel[$code] ?? [] as $mois => $montant) {
                $out[$code.'|'.$mois] = bcadd($montant, '0', 2);
            }
        }

        return $out;
    }

    /**
     * @param array<string, string> $avant
     * @param array<string, string> $apres
     *
     * @return list<array{ligne_srot: string, mois: int, avant: string, apres: string, ecart: string}>
     */
    private function ecartsSrot(array $avant, array $apres): array
    {
        $out = [];
        foreach (array_keys($avant + $apres) as $cle) {
            [$code, $mois] = explode('|', (string) $cle);
            $ecart = bcsub($apres[$cle] ?? '0', $avant[$cle] ?? '0', 2);
            if (bccomp($ecart, '0', 2) !== 0) {
                $out[] = ['ligne_srot' => $code, 'mois' => (int) $mois, 'avant' => $avant[$cle] ?? '0.00', 'apres' => $apres[$cle] ?? '0.00', 'ecart' => $ecart];
            }
        }
        usort($out, static fn (array $a, array $b): int => [$a['ligne_srot'], $a['mois']] <=> [$b['ligne_srot'], $b['mois']]);

        return $out;
    }

    /**
     * @return list<string>
     */
    private function codesSrot(): array
    {
        $p = $this->referentiel->parametres();

        return array_values(array_filter([$p[ParametreTva::LIGNE_COURANTS] ?? '', $p[ParametreTva::LIGNE_ARRIERES] ?? ''], static fn (string $c): bool => $c !== ''));
    }

    // ------------------------------------------------------------------ alertes

    /**
     * @param array<string, array{nombre: int, montant: string}> $motifs     mandats non retrouvés par motif (« » : aucun)
     * @param array{nombre: int, montant: string}                $sansMandat
     *
     * @return list<array{genre: string, titre: string, detail: string, bloquante: bool, information: bool, nombre: int, montant: string}>
     */
    private function alertes(ExecutionTva $execution, PlageDates $plage, array $motifs, array $sansMandat): array
    {
        $alertes = [];
        $ajouter = static function (string $genre, string $titre, string $detail, int $nombre = 0, string $montant = '0.00', bool $bloquante = false, bool $information = false) use (&$alertes): void {
            $alertes[] = compact('genre', 'titre', 'detail', 'bloquante', 'information', 'nombre') + ['montant' => bcadd($montant, '0', 2)];
        };
        $annee = $execution->getExerciceAnnee();
        $id = (int) $execution->getId();

        if ($this->aRecalculer($execution)) {
            $ajouter('a_recalculer', 'Calcul à refaire : le référentiel a changé', 'Lancez « Recalculer ». Si vous avez ajouté un compte ou une nature, relancez plutôt l’extraction.', bloquante: true);
        }
        if ($plage->fin > $execution->getDateSituation()) {
            $ajouter('extraction_incomplete', sprintf('Extraction arrêtée au %s', $execution->getDateSituation()->format('d/m/Y')), 'Relancez l’extraction pour aller jusqu’à la fin de la période.', bloquante: true);
        }
        foreach (TraitementTvaCalcul::ecartsClotures($this->repository->retenus($id), $execution->getMontantsClotures(), $execution->getMoisCloture()) as $mois => $ecart) {
            $ajouter('cloture_ecart', sprintf('%s est clôturé, mais le calcul a changé', self::MOIS[$mois - 1]), 'Le montant reporté dans la SROT reste celui de la clôture. Montant affiché : écart du calcul actuel.', 1, $ecart);
        }
        $moisPlage = range(1, (int) $plage->fin->format('n'));
        $sansPeriode = array_values(array_diff($moisPlage, array_keys($this->srot->periodesParMois($annee))));
        if ($sansPeriode !== []) {
            $ajouter('srot_sans_periode', sprintf('Report SROT impossible : pas de période SROT pour %s', self::nomsMois($sansPeriode, $annee)), sprintf('Définissez l’exercice %d dans la barre du haut, puis recalculez.', $annee));
        }
        $manuels = array_values(array_intersect($moisPlage, $this->repository->moisAvecSaisieManuelle($annee, $this->codesSrot())));
        if ($manuels !== []) {
            $ajouter('saisie_manuelle', sprintf('Montant saisi à la main : %s', self::nomsMois($manuels, $annee)), 'Il s’ajoute à celui de la chaîne sur les lignes de remboursements. Vérifiez qu’il n’est pas compté deux fois.');
        }

        $sansNature = $motifs[MandatTva::MOTIF_SANS_NATURE] ?? null;
        if ($sansNature !== null) {
            $ajouter('sans_nature', sprintf('%d mandat(s) payés dans IG sans nature', $sansNature['nombre']), 'Réglés en numéraire ou par banque, même matricule et même montant, mais sans nature dans IG : non comptés. Pour les compter, activez la ligne « Sans nature » du référentiel.', $sansNature['nombre'], $sansNature['montant']);
        }
        $introuvables = $motifs[''] ?? null;
        if ($introuvables !== null) {
            $ajouter('non_retrouve', sprintf('%d mandat(s) introuvables dans IG', $introuvables['nombre']), 'Mode de règlement avec décaissement, mais aucun règlement IG de même montant : non comptés.', $introuvables['nombre'], $introuvables['montant']);
        }
        if ($sansMandat['nombre'] > 0) {
            $ajouter('reglement_sans_mandat', sprintf('%d règlement(s) IG sans mandat', $sansMandat['nombre']), 'Aucun mandat DC ne les explique : contrôle seulement, non comptés.', $sansMandat['nombre'], $sansMandat['montant']);
        }
        $aVerifier = $this->repository->totauxAVerifier($id, $plage->finIso());
        if ($aVerifier['matricule_different']['nombre'] > 0) {
            $ajouter('matricule_different', sprintf('%d mandat(s) appariés à un autre matricule', $aVerifier['matricule_different']['nombre']), 'Même montant, mais le règlement IG porte un autre matricule.', $aVerifier['matricule_different']['nombre'], $aVerifier['matricule_different']['montant']);
        }
        if ($aVerifier['montant_multiple']['nombre'] > 0) {
            $ajouter('montant_multiple', sprintf('%d mandat(s) dont le montant existe plusieurs fois', $aVerifier['montant_multiple']['nombre']), 'Risque de faux appariement.', $aVerifier['montant_multiple']['nombre'], $aVerifier['montant_multiple']['montant']);
        }
        $jusquau = $plage->finIso();
        $modes = TraitementTvaCalcul::comparerModes(
            array_values(array_filter($this->repository->mandatsPourCalcul($id), static fn (array $m): bool => $m['dat_regl'] <= $jusquau)),
            $this->repository->reglementsPourCalcul($id),
            $this->repository->decisions($annee),
        );
        if ($modes['nombre'] > 0) {
            $ajouter('modes', sprintf('%d mandat(s) changeraient de statut avec l’autre règle d’appariement', $modes['nombre']), 'Montant seul ou montant et matricule : le choix se fait dans le référentiel.', $modes['nombre'], $modes['montant'], information: true);
        }
        $compensation = $motifs[MandatTva::MOTIF_COMPENSATION] ?? null;
        if ($compensation !== null) {
            $ajouter('compensation', sprintf('%d mandat(s) réglés par compensation', $compensation['nombre']), 'Sans décaissement : non comptés.', $compensation['nombre'], $compensation['montant'], information: true);
        }

        return $alertes;
    }

    private function aRecalculer(ExecutionTva $execution): bool
    {
        return $execution->getEmpreinte() !== $this->empreinte();
    }

    private function empreinte(): string
    {
        return md5(json_encode([
            $this->referentiel->parametres(),
            $this->referentiel->lignesActives(),
            array_keys($this->repository->matriculesPetroliers()),
        ], \JSON_THROW_ON_ERROR));
    }

    private function strict(): bool
    {
        return ($this->referentiel->parametres()[ParametreTva::APPARIEMENT] ?? '') === ParametreTva::APPARIEMENT_STRICT;
    }

    // ------------------------------------------------------------------ normalisation Oracle

    /**
     * @param array<string, mixed>        $l
     * @param list<array<string, string>> $lignes lignes « Mandats DC et RAP » du référentiel
     *
     * @return array<string, mixed>|null null si la table de nature n'est pas celle du référentiel
     */
    private static function normaliserMandat(array $l, array $lignes): ?array
    {
        $l = array_change_key_case($l, \CASE_UPPER);
        $date = self::nul($l['DAT_REGL'] ?? null);
        if ($date === null || !self::mandatAdmis($l, $lignes)) {
            return null;
        }
        [$emis, $regl] = [trim((string) $l['N_EMIS']), trim((string) $l['N_REGL'])];

        return [
            'cle' => "$emis|$regl|$date",
            'dat_regl' => $date,
            'n_emis' => $emis,
            'n_regl' => $regl,
            'd_emis' => self::nul($l['D_EMIS'] ?? null),
            'compte' => trim((string) $l['COMPTE']),
            'nature' => trim((string) $l['NAT']),
            'poste' => self::texte($l['PC'] ?? null, 8),
            'mode_reglement' => self::texte($l['MDR'] ?? null, 8),
            'mode_libelle' => self::texte($l['MDR_LIBELLE'] ?? null, 64),
            'mode_disponibilite' => self::texte($l['MDR_DISPONIBILITE'] ?? null, 2),
            'matricule' => self::texte($l['MATRIC'] ?? null, 16),
            'beneficiaire' => self::texte($l['NOM'] ?? null, 255),
            'montant' => self::montant($l['M_REGL'] ?? null),
            'montant_net' => self::montant($l['M_NET'] ?? null),
            'num_bv' => self::texte($l['NUM_BV'] ?? null, 32),
            'd_visa' => self::nul($l['D_VISA'] ?? null),
            'objet' => self::texte($l['OBJET'] ?? null, 255),
        ];
    }

    /**
     * @param array<string, mixed> $l
     *
     * @return array<string, mixed>
     */
    private static function normaliserReglement(array $l): array
    {
        $l = array_change_key_case($l, \CASE_UPPER);
        [$poste, $date, $regl, $lig] = array_map(static fn (string $c): string => trim((string) ($l[$c] ?? '')), ['C_PCA', 'D_CPTA', 'N_REGL', 'N_LIG_R']);

        return [
            'cle' => "$poste|$date|$regl|$lig",
            'poste' => $poste,
            'd_cpta' => $date,
            'n_regl' => $regl,
            'n_lig' => $lig,
            'n_op' => self::texte($l['N_OP'] ?? null, 16),
            'matricule' => self::texte($l['N_MATTIR'] ?? null, 16),
            'tiers' => self::texte($l['L_NP'] ?? null, 255),
            'compte' => trim((string) $l['C_IT']),
            'table_nature' => self::texte($l['C_TYPNAT'] ?? null, 4),
            'nature' => self::texte($l['C_NAT'] ?? null, 4),
            'montant' => self::montant($l['M_REGL'] ?? null),
            'disponibilite' => self::texte($l['C_NOP'] ?? null, 2),
            'mode_reglement' => self::texte($l['C_MDR'] ?? null, 8),
        ];
    }

    /**
     * @param array<string, mixed>        $l
     * @param list<array<string, string>> $lignes
     *
     * @return array<string, mixed>|null
     */
    private static function normaliserReste(array $l, array $lignes): ?array
    {
        $l = array_change_key_case($l, \CASE_UPPER);
        $emission = self::nul($l['D_EMIS'] ?? null);
        if ($emission === null || !self::mandatAdmis($l, $lignes)) {
            return null;
        }
        $genre = trim((string) $l['GENRE']);
        $emis = trim((string) $l['N_EMIS']);
        $regl = self::texte($l['N_REGL'] ?? null, 16);

        return [
            'cle' => $genre.'|'.$emis.'|'.$regl,
            'genre' => $genre,
            'n_emis' => $emis,
            'n_regl' => $regl,
            'd_emis' => $emission,
            'd_regl' => self::nul($l['D_REGL'] ?? null),
            'poste' => self::texte($l['PC'] ?? null, 8),
            'mode_reglement' => self::texte($l['MDR'] ?? null, 8),
            'matricule' => self::texte($l['MATRIC'] ?? null, 16),
            'beneficiaire' => self::texte($l['NOM'] ?? null, 255),
            'montant' => self::montant($l['RAP'] ?? null),
            'objet' => self::texte($l['OBJET'] ?? null, 255),
            'blocage' => self::texte($l['L_BLOCAG'] ?? null, 255),
        ];
    }

    /**
     * Compte, table et nature d'un mandat DC dans le référentiel (table absente acceptée).
     *
     * @param array<string, mixed>        $l
     * @param list<array<string, string>> $lignes
     */
    private static function mandatAdmis(array $l, array $lignes): bool
    {
        $table = self::texte($l['C_TYPNAT'] ?? null, 4);
        foreach ($lignes as $r) {
            if ($r['compte'] === trim((string) ($l['COMPTE'] ?? '')) && $r['nature'] === trim((string) ($l['NAT'] ?? '')) && in_array($table, [null, $r['table_nature']], true)) {
                return true;
            }
        }

        return false;
    }

    /**
     * Une même clé lue deux fois donnerait deux fois le même montant : on refuse plutôt que d'en perdre une.
     *
     * @param array<array-key, array<string, mixed>> $lignes
     *
     * @return list<array<string, mixed>>
     */
    private static function uniques(array $lignes): array
    {
        $vues = [];
        foreach ($lignes as $l) {
            if (isset($vues[$l['cle']])) {
                throw new LectureOracleException(sprintf('Oracle renvoie deux fois la même ligne (%s) : extraction annulée, rien n’a été modifié.', $l['cle']));
            }
            $vues[$l['cle']] = true;
        }

        return array_values($lignes);
    }

    // ------------------------------------------------------------------ sérialisation

    /**
     * @return array<string, mixed>
     */
    private static function serialiserExecution(ExecutionTva $e): array
    {
        return [
            'id' => $e->getId(),
            'annee' => $e->getExerciceAnnee(),
            'date_situation' => $e->getDateSituation()->format('Y-m-d'),
            'mois_cloture' => $e->getMoisCloture(),
            'extrait_le' => $e->getExtraitLe()?->format('c'),
            'extrait_par' => $e->getExtraitPar(),
            'calcule_le' => $e->getCalculeLe()?->format('c'),
            'cloture_le' => $e->getClotureLe()?->format('c'),
            'cloture_par' => $e->getCloturePar(),
        ];
    }

    /**
     * @param array<string, mixed> $l
     *
     * @return array<string, mixed>
     */
    private static function serialiserMandat(array $l): array
    {
        $motif = self::nul($l['motif_non_retrouve']);

        return [
            'id' => (int) $l['id'],
            'dat_regl' => (string) $l['dat_regl'],
            'n_emis' => (string) $l['n_emis'],
            'n_regl' => (string) $l['n_regl'],
            'd_emis' => self::nul($l['d_emis']),
            'compte' => (string) $l['compte'],
            'poste' => self::nul($l['poste']),
            'mode_reglement' => self::nul($l['mode_reglement']),
            'mode_libelle' => self::nul($l['mode_libelle']),
            'matricule' => self::nul($l['matricule']),
            'beneficiaire' => self::nul($l['beneficiaire']),
            'montant' => bcadd((string) $l['montant'], '0', 2),
            'montant_net' => bcadd((string) $l['montant_net'], '0', 2),
            'num_bv' => self::nul($l['num_bv']),
            'objet' => self::nul($l['objet']),
            'statut' => (string) $l['statut'],
            'statut_libelle' => self::LIBELLES_STATUT[(string) $l['statut']] ?? (string) $l['statut'],
            'exercice' => self::nul($l['exercice']),
            'exercice_libelle' => self::LIBELLES_EXERCICE[(string) $l['exercice']] ?? null,
            'ligne_srot' => self::nul($l['ligne_srot']),
            'mois' => $l['mois'] !== null ? (int) $l['mois'] : null,
            'petrole' => (bool) $l['petrole'],
            'matricule_different' => (bool) $l['matricule_different'],
            'montant_multiple' => (bool) $l['montant_multiple'],
            'motif_non_retrouve' => $motif,
            'motif_non_retrouve_libelle' => $motif !== null ? (self::LIBELLES_MOTIF[$motif] ?? $motif) : null,
            'reglement' => $l['reglement_id'] !== null ? [
                'id' => (int) $l['reglement_id'],
                'd_cpta' => (string) $l['r_d_cpta'],
                'n_regl' => (string) $l['r_n_regl'],
                'poste' => (string) $l['r_poste'],
                'matricule' => self::nul($l['r_matricule']),
                'tiers' => self::nul($l['r_tiers']),
                'nature' => self::nul($l['r_nature']),
                'montant' => bcadd((string) $l['r_montant'], '0', 2),
            ] : null,
            'decision' => self::nul($l['decision']),
            'motif' => self::nul($l['motif']),
            'decide_par' => self::nul($l['decide_par']),
            'decide_le' => $l['decide_le'] !== null ? (new \DateTimeImmutable((string) $l['decide_le']))->format('c') : null,
        ];
    }

    /**
     * @param array<string, mixed> $l
     *
     * @return array<string, mixed>
     */
    private static function serialiserReglement(array $l): array
    {
        return [
            'id' => (int) $l['id'],
            'd_cpta' => (string) $l['d_cpta'],
            'n_regl' => (string) $l['n_regl'],
            'poste' => (string) $l['poste'],
            'matricule' => self::nul($l['matricule']),
            'tiers' => self::nul($l['tiers']),
            'nature' => self::nul($l['nature']),
            'montant' => bcadd((string) $l['montant'], '0', 2),
        ];
    }

    // ------------------------------------------------------------------ outils

    /**
     * Page d'une liste, ramenée à la dernière si elle la dépasse.
     *
     * @param array<string, mixed>                                                                                  $requete
     * @param array<string, string>                                                                                 $tris
     * @param callable(int, string, int, int): array{lignes: list<array<string, mixed>>, total: int, montant: string} $lire
     *
     * @return array<string, mixed>
     */
    private function lister(?ExecutionTva $execution, array $requete, array $tris, string $triDefaut, callable $lire): array
    {
        $parPage = (int) ($requete['par_page'] ?? self::PAR_PAGE_DEFAUT);
        $parPage = in_array($parPage, self::PAR_PAGE_AUTORISES, true) ? $parPage : self::PAR_PAGE_DEFAUT;
        $page = max(1, (int) ($requete['page'] ?? 1));
        $ordre = sprintf($tris[(string) ($requete['tri'] ?? '')] ?? $tris[$triDefaut], ($requete['ordre'] ?? 'asc') === 'desc' ? 'DESC' : 'ASC');
        $resultat = ['lignes' => [], 'total' => 0, 'montant' => '0'];
        if ($execution !== null) {
            $id = (int) $execution->getId();
            $resultat = $lire($id, $ordre, $page, $parPage);
            $derniere = max(1, (int) ceil($resultat['total'] / $parPage));
            if ($page > $derniere) {
                $page = $derniere;
                $resultat = $lire($id, $ordre, $page, $parPage);
            }
        }

        return [
            'execution' => $execution !== null ? self::serialiserExecution($execution) : null,
            'lignes' => $resultat['lignes'],
            'montant' => bcadd($resultat['montant'], '0', 2),
            'total' => $resultat['total'],
            'page' => $page,
            'par_page' => $parPage,
            'pages' => (int) ceil($resultat['total'] / $parPage),
        ];
    }

    /**
     * @param array<string, mixed> $requete
     *
     * @return array<string, mixed>
     */
    private static function filtresMandats(array $requete): array
    {
        $parmi = static function (string $cle, array $valeurs) use ($requete): ?string {
            $v = mb_strtoupper(trim((string) ($requete[$cle] ?? '')));

            return in_array($v, $valeurs, true) ? $v : null;
        };
        $mois = (int) ($requete['mois'] ?? 0);
        $ligne = trim((string) ($requete['ligne_srot'] ?? ''));

        return [
            'statut' => $parmi('statut', array_keys(self::LIBELLES_STATUT)),
            'exercice' => $parmi('exercice', array_keys(self::LIBELLES_EXERCICE)),
            'alerte' => $parmi('alerte', array_keys(self::LIBELLES_ALERTE)),
            'petrole' => self::ouiNon($requete['petrole'] ?? null),
            'mois' => $mois >= 1 && $mois <= 12 ? $mois : null,
            'ligne_srot' => $ligne !== '' ? mb_substr($ligne, 0, 10) : null,
            'recherche' => mb_substr((string) ($requete['recherche'] ?? ''), 0, 100),
        ];
    }

    private static function ouiNon(mixed $valeur): ?bool
    {
        return ['oui' => true, 'non' => false][mb_strtolower(trim((string) $valeur))] ?? null;
    }

    private function execution(PlageDates $plage): ?ExecutionTva
    {
        return $this->repository->trouverExecution(self::annee($plage));
    }

    private function executionExigee(PlageDates $plage): ExecutionTva
    {
        return $this->execution($plage)
            ?? throw new DonneesInvalidesException(sprintf('Aucune extraction pour l’exercice %d. Lancez d’abord « Extraire ».', self::annee($plage)));
    }

    private static function annee(PlageDates $plage): int
    {
        return (int) $plage->fin->format('Y');
    }

    /**
     * @param list<int> $mois
     */
    private static function nomsMois(array $mois, int $annee): string
    {
        if (count($mois) === 12) {
            return 'toute l’année '.$annee;
        }

        return implode(', ', array_map(static fn (int $m): string => mb_strtolower(self::MOIS[$m - 1]), $mois)).' '.$annee;
    }

    /**
     * @param list<string> $montants
     */
    private static function total(array $montants): string
    {
        return array_reduce($montants, static fn (string $t, string $m): string => bcadd($t, $m, 2), '0.00');
    }

    private static function nul(mixed $valeur): ?string
    {
        $texte = trim((string) ($valeur ?? ''));

        return $texte !== '' ? $texte : null;
    }

    private static function texte(mixed $valeur, int $longueur): ?string
    {
        $texte = self::nul($valeur);

        return $texte !== null ? mb_substr($texte, 0, $longueur) : null;
    }

    /** Montant lu dans Oracle ; illisible : l'extraction est refusée, jamais remplacée par zéro. */
    private static function montant(mixed $valeur): string
    {
        $brut = str_replace([' ', ','], ['', '.'], trim((string) ($valeur ?? '')));
        // Oracle peut écrire « .5 » pour 0,5.
        $brut = (string) preg_replace('/^(-?)\./', '${1}0.', $brut);
        if (!is_numeric($brut)) {
            throw new LectureOracleException(sprintf('Montant illisible dans Oracle : « %s ».', $brut));
        }

        return bcadd($brut, '0', 2);
    }

    /**
     * @param array<string, mixed>|null $avant
     * @param array<string, mixed>      $apres
     */
    private function journaliser(string $action, ExecutionTva $execution, ?array $avant, array $apres): void
    {
        $this->journalAuditService->enregistrer($action, 'tva_execution', (string) $execution->getExerciceAnnee(), $this->acteur(), $avant, $apres);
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
