<?php

declare(strict_types=1);

namespace App\Module\ServiceOperationsFinancieres\Recettes\Retenues\Service;

use App\Module\ServiceOperationsFinancieres\Commun\Audit\JournalAuditService;
use App\Module\ServiceOperationsFinancieres\Commun\Support\ExtractionConcurrente;
use App\Module\ServiceOperationsFinancieres\Commun\Support\PlageDates;
use App\Module\ServiceOperationsFinancieres\Depenses\Service\DepensesManuellesService;
use App\Module\ServiceOperationsFinancieres\Depenses\Support\ImputationsModele;
use App\Module\ServiceOperationsFinancieres\Entite\Recette\AjustementRetenue as Ajustement;
use App\Module\ServiceOperationsFinancieres\Entite\Recette\ExecutionRetenue as Execution;
use App\Module\ServiceOperationsFinancieres\Entite\Recette\MouvementRetenue as Mouvement;
use App\Module\ServiceOperationsFinancieres\Entite\Referentiel\ParametreRetenue;
use App\Module\ServiceOperationsFinancieres\Enum\SensMontantCompte;
use App\Module\ServiceOperationsFinancieres\Recettes\Retenues\Repository\TraitementRetenuesRepository;
use App\Module\ServiceOperationsFinancieres\Recettes\Retenues\Support\SourceMouvementsRetenues;
use App\Module\ServiceOperationsFinancieres\Recettes\Retenues\Support\TraitementRetenuesCalcul as Calcul;
use App\Module\ServiceOperationsFinancieres\Referentiels\Repository\ReferentielCorrespondantsRepository;
use App\Module\ServiceOperationsFinancieres\Referentiels\Repository\ReferentielRetenuesRepository;
use App\Module\ServiceOperationsFinancieres\Referentiels\Service\ReferentielRetenuesService;
use App\Module\ServiceOperationsFinancieres\Referentiels\Support\LignesSrotCorrespondants;
use App\Module\ServiceOperationsFinancieres\Referentiels\Support\ResolutionCorrespondant;
use App\Module\ServiceOperationsFinancieres\Srot\Service\RdModelCumulService;
use App\Module\ServiceOperationsFinancieres\Srot\Support\SensRubrique;
use App\Shared\Entite\Utilisateur;
use App\Shared\Exception\DonneesInvalidesException;
use Symfony\Bundle\SecurityBundle\Security;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\DependencyInjection\Attribute\AutowireIterator;
use Symfony\Component\Lock\LockFactory;

/**
 * Chaîne des retenues pension et CNAMGS : une exécution par exercice, du 1er janvier à la date de fin
 * de la topbar.
 *
 *  1. lecture de la source (fiche de compte importée ; Oracle quand la requête existera) ;
 *  2. statut de chaque mouvement d'après le référentiel et le paramètre « Montant retenu » ;
 *  3. montant du mois par compte = mouvements retenus + ajustement ;
 *  4. report SROT par ligne (410, 420) et par mois, à la place de la saisie « Dépenses manuelles » ;
 *  5. clôture : les mois ne sont plus relus, ni recalculés, ni ajustés.
 */
final class TraitementRetenuesService
{
    /** Source des lignes fléchées écrites par le report SROT. */
    public const SOURCE_FLECHAGE = 'retenues_traitement';

    /** Motif des ajustements repris de la saisie « Dépenses manuelles ». */
    public const MOTIF_REPRISE = 'Repris de la saisie Dépenses manuelles';

    public const PAR_PAGE_AUTORISES = [10, 25, 50, 100];
    private const PAR_PAGE_DEFAUT = 25;

    private const VERROU = 'sof_retenues_traitement';
    private const MOIS = ['janvier', 'février', 'mars', 'avril', 'mai', 'juin', 'juillet', 'août', 'septembre', 'octobre', 'novembre', 'décembre'];

    /** @var array<string, SourceMouvementsRetenues> */
    private readonly array $sources;

    /**
     * @param iterable<SourceMouvementsRetenues> $sources
     */
    public function __construct(
        private readonly TraitementRetenuesRepository $repository,
        private readonly ReferentielRetenuesRepository $referentiel,
        private readonly ReferentielCorrespondantsRepository $correspondants,
        private readonly ReferentielRetenuesService $referentielService,
        private readonly DepensesManuellesService $depensesManuelles,
        private readonly RdModelCumulService $rdModelCumulService,
        private readonly JournalAuditService $journalAuditService,
        private readonly Security $security,
        #[Autowire(service: 'sof.lock.factory')]
        private readonly LockFactory $verrous,
        #[AutowireIterator(SourceMouvementsRetenues::TAG)]
        iterable $sources,
    ) {
        $parCode = [];
        foreach ($sources as $source) {
            $parCode[$source->code()] = $source;
        }
        $this->sources = $parCode;
    }

    // ------------------------------------------------------------------ lecture

    /**
     * @return array<string, mixed>
     */
    public function synthese(PlageDates $plage): array
    {
        $execution = $this->execution($plage);
        $mois = self::mois($plage);
        $parametres = $this->referentielService->parametres();
        $comptes = $this->comptes();
        $lignes = ReferentielRetenuesRepository::lignesSrot();

        $parCompte = [];
        $statuts = [];
        $lu = '0.00';
        if ($execution !== null) {
            foreach ($this->repository->parCompteMois((int) $execution->getId(), $mois) as $l) {
                $parCompte[$l['compte']][$l['mois']] = $l;
            }
            $statuts = $this->repository->parStatut((int) $execution->getId(), $mois);
            $lu = $this->repository->totalLu((int) $execution->getId(), $mois);
        }
        $ajustements = [];
        foreach ($this->repository->ajustements(self::annee($plage), $mois) as $a) {
            $ajustements[(string) $a['compte']][(int) $a['mois']] = bcadd((string) $a['montant'], '0', 2);
        }

        $vide = ['credits' => '0.00', 'debits' => '0.00', 'retenu' => '0.00', 'ajustement' => '0.00', 'montant' => '0.00'];
        $lignesSynthese = [];
        $out = [];
        foreach ($comptes as $compte => $c) {
            if (!$c['actif'] && !isset($parCompte[$compte]) && !isset($ajustements[$compte])) {
                continue;
            }
            $duMois = $vide;
            $cumul = $vide;
            for ($m = 1; $m <= $mois; ++$m) {
                $valeurs = [
                    'credits' => $parCompte[$compte][$m]['credits'] ?? '0.00',
                    'debits' => $parCompte[$compte][$m]['debits'] ?? '0.00',
                    'retenu' => $parCompte[$compte][$m]['retenu'] ?? '0.00',
                    'ajustement' => $c['actif'] ? ($ajustements[$compte][$m] ?? '0.00') : '0.00',
                ];
                $valeurs['montant'] = $c['actif'] ? bcadd($valeurs['retenu'], $valeurs['ajustement'], 2) : '0.00';
                foreach ($valeurs as $cle => $v) {
                    $cumul[$cle] = bcadd($cumul[$cle], $v, 2);
                    if ($m === $mois) {
                        $duMois[$cle] = $v;
                    }
                }
            }
            $out[] = [
                'compte' => $compte,
                'libelle_ligne' => $c['libelle_ligne'],
                'ligne_srot' => ['code' => $c['ligne_srot'], 'libelle' => $lignes[$c['ligne_srot']] ?? ''],
                'actif' => $c['actif'],
                'mois' => $duMois,
                'cumul' => $cumul,
            ];
            $lignesSynthese[$c['ligne_srot']] ??= ['code' => $c['ligne_srot'], 'libelle' => $lignes[$c['ligne_srot']] ?? '', 'mois' => '0.00', 'cumul' => '0.00'];
            $lignesSynthese[$c['ligne_srot']]['mois'] = bcadd($lignesSynthese[$c['ligne_srot']]['mois'], $duMois['montant'], 2);
            $lignesSynthese[$c['ligne_srot']]['cumul'] = bcadd($lignesSynthese[$c['ligne_srot']]['cumul'], $cumul['montant'], 2);
        }

        return [
            'periode' => ['debut' => $plage->fin->format('Y').'-01-01', 'fin' => $plage->finIso()],
            'execution' => $execution !== null ? $this->serialiserExecution($execution, $plage) : null,
            'source' => $this->serialiserSource($parametres[ParametreRetenue::SOURCE]),
            'montant_retenu' => [
                'code' => $parametres[ParametreRetenue::MONTANT],
                'libelle' => ParametreRetenue::MONTANTS[$parametres[ParametreRetenue::MONTANT]] ?? $parametres[ParametreRetenue::MONTANT],
            ],
            'comptes' => $out,
            'lignes' => array_values($lignesSynthese),
            'statuts' => array_map(static fn (string $code, string $libelle): array => [
                'statut' => $code,
                'libelle' => $libelle,
                'nombre' => $statuts[$code]['nombre'] ?? 0,
                'montant' => $statuts[$code]['montant'] ?? '0.00',
            ], array_keys(Mouvement::STATUTS), Mouvement::STATUTS),
            'conservation' => Calcul::conservation($lu, array_map(static fn (array $s): string => $s['montant'], $statuts)),
            'a_recalculer' => $execution !== null && $this->aRecalculer($execution),
            'alertes' => $execution !== null ? $this->alertes($execution, $plage) : [],
            'message' => $execution === null ? 'La source n’a pas encore été lue pour cet exercice. Lancez « Lire la source ».' : null,
        ];
    }

    /**
     * Mouvements : filtres (compte, statut, mois, sens), recherche, tri, pagination.
     *
     * @param array<string, mixed> $requete
     *
     * @return array<string, mixed>
     */
    public function mouvements(PlageDates $plage, array $requete): array
    {
        $execution = $this->execution($plage);
        [$page, $parPage] = self::pagination($requete);
        $comptes = $this->comptes();
        $reponse = [
            'execution' => $execution !== null ? $this->serialiserExecution($execution, $plage) : null,
            'lignes' => [],
            'total' => 0,
            'montant' => '0.00',
            'page' => $page,
            'par_page' => $parPage,
            'pages' => 1,
            'options' => [
                'statuts' => self::options(Mouvement::STATUTS),
                'comptes' => array_values(array_map(
                    static fn (string $compte, array $c): array => ['valeur' => $compte, 'libelle' => $compte.' · '.$c['libelle_ligne']],
                    array_keys($comptes),
                    $comptes,
                )),
            ],
        ];
        if ($execution === null) {
            return $reponse;
        }
        $texte = static fn (string $cle): ?string => ($v = trim((string) ($requete[$cle] ?? ''))) !== '' ? $v : null;
        $tri = $texte('tri') ?? 'd_cpta';
        if (!isset(TraitementRetenuesRepository::TRIS[$tri])) {
            throw new DonneesInvalidesException(sprintf('Tri impossible sur « %s ».', $tri));
        }
        $ordre = TraitementRetenuesRepository::TRIS[$tri].($texte('ordre') === 'desc' ? ' DESC' : ' ASC').' NULLS LAST';
        $filtres = [
            'compte' => $texte('compte'),
            'statut' => $texte('statut'),
            'sens' => $texte('sens'),
            'mois' => $texte('mois') !== null ? (int) $texte('mois') : null,
            'q' => mb_substr((string) $texte('q'), 0, 100),
        ];
        $lu = $this->repository->paginer((int) $execution->getId(), self::mois($plage), $filtres, $ordre, $page, $parPage);
        $pages = max(1, (int) ceil($lu['total'] / $parPage));
        if ($page > $pages) {
            $lu = $this->repository->paginer((int) $execution->getId(), self::mois($plage), $filtres, $ordre, $pages, $parPage);
        }

        return [
            'lignes' => array_map(fn (array $l): array => $this->serialiserMouvement($l, $execution, $comptes), $lu['lignes']),
            'total' => $lu['total'],
            'montant' => $lu['montant'],
            'page' => min($page, $pages),
            'pages' => $pages,
        ] + $reponse;
    }

    /**
     * État SROT : lignes 410 et 420 avec leurs comptes (mouvements retenus et ajustement) × 12 mois.
     *
     * @return array<string, mixed>
     */
    public function etatSrot(PlageDates $plage): array
    {
        $execution = $this->execution($plage);
        $annee = self::annee($plage);
        $mois = self::mois($plage);
        $comptes = $this->comptes();
        $retenus = [];
        if ($execution !== null) {
            foreach ($this->repository->parCompteMois((int) $execution->getId(), $mois) as $l) {
                $retenus[$l['compte']][$l['mois']] = $l['retenu'];
            }
        }
        $ajustements = [];
        foreach ($this->repository->ajustements($annee, $mois) as $a) {
            $ajustements[(string) $a['compte']][(int) $a['mois']] = bcadd((string) $a['montant'], '0', 2);
        }

        $douze = array_fill(0, 12, '0.00');
        $lignes = [];
        foreach (ReferentielRetenuesRepository::lignesSrot() as $code => $libelle) {
            $lignes[$code] = ['code' => (string) $code, 'libelle' => $libelle, 'comptes' => [], 'mois' => $douze, 'total' => '0.00'];
        }
        $total = ['mois' => $douze, 'total' => '0.00'];
        foreach ($comptes as $compte => $c) {
            if (!$c['actif'] || !isset($lignes[$c['ligne_srot']])) {
                continue;
            }
            $ligne = ['compte' => $compte, 'libelle_ligne' => $c['libelle_ligne'], 'mois' => $douze, 'ajustements' => $douze, 'total' => '0.00'];
            for ($m = 1; $m <= 12; ++$m) {
                $a = $ajustements[$compte][$m] ?? '0.00';
                $v = bcadd($retenus[$compte][$m] ?? '0.00', $a, 2);
                $ligne['ajustements'][$m - 1] = $a;
                $ligne['mois'][$m - 1] = $v;
                $ligne['total'] = bcadd($ligne['total'], $v, 2);
                $lignes[$c['ligne_srot']]['mois'][$m - 1] = bcadd($lignes[$c['ligne_srot']]['mois'][$m - 1], $v, 2);
                $total['mois'][$m - 1] = bcadd($total['mois'][$m - 1], $v, 2);
            }
            $lignes[$c['ligne_srot']]['total'] = bcadd($lignes[$c['ligne_srot']]['total'], $ligne['total'], 2);
            $total['total'] = bcadd($total['total'], $ligne['total'], 2);
            $lignes[$c['ligne_srot']]['comptes'][] = $ligne;
        }

        return [
            'annee' => $annee,
            'mois' => $mois,
            'execution' => $execution !== null ? $this->serialiserExecution($execution, $plage) : null,
            // Ordre du classeur « Imputations Dépenses » : pensions (410), puis assurance maladie (420).
            'lignes' => array_values(array_reverse($lignes, true)),
            'total' => $total,
        ];
    }

    /**
     * Contrôles, sans effet sur la SROT : retenues, reversements et reste à reverser par compte, comptes
     * sans mouvement, comptes hors référentiel, et la place du contrôle fiche ↔ Oracle.
     *
     * @return array<string, mixed>
     */
    public function controles(PlageDates $plage): array
    {
        $execution = $this->execution($plage);
        $mois = self::mois($plage);
        $comptes = $this->comptes();
        $parCompte = [];
        if ($execution !== null) {
            foreach ($this->repository->parCompteMois((int) $execution->getId(), $mois) as $l) {
                $parCompte[$l['compte']][$l['mois']] = $l;
            }
        }
        $lignes = ReferentielRetenuesRepository::lignesSrot();
        $correspondants = new ResolutionCorrespondant($this->correspondants->referentielComplet());
        $ligneCorrespondant = static function (string $sens, string $compte) use ($correspondants): ?array {
            $r = $correspondants->compte($compte) !== null ? $correspondants->resoudre($sens, $compte) : null;
            $code = ($r['statut'] ?? null) === ResolutionCorrespondant::LIGNE ? (string) $r['ligne'] : null;

            return $code !== null ? ['code' => $code, 'libelle' => LignesSrotCorrespondants::libelles($sens)[$code] ?? ''] : null;
        };
        $suivi = [];
        foreach ($comptes as $compte => $c) {
            if (!$c['actif']) {
                continue;
            }
            $reste = '0.00';
            $parMois = [];
            for ($m = 1; $m <= $mois; ++$m) {
                $retenues = $parCompte[$compte][$m]['credits'] ?? '0.00';
                $reversements = $parCompte[$compte][$m]['debits'] ?? '0.00';
                $reste = bcadd($reste, bcsub($retenues, $reversements, 2), 2);
                $parMois[] = ['mois' => $m, 'retenues' => $retenues, 'reversements' => $reversements, 'reste' => $reste];
            }
            $suivi[] = [
                'compte' => $compte,
                'libelle_ligne' => $c['libelle_ligne'],
                'ligne_srot' => ['code' => $c['ligne_srot'], 'libelle' => $lignes[$c['ligne_srot']] ?? ''],
                // Même compte dans le référentiel des correspondants : ses reversements (et ses crédits)
                // y sont aussi comptés, sur ces lignes.
                'correspondants' => ['depenses' => $ligneCorrespondant('D', $compte), 'recettes' => $ligneCorrespondant('R', $compte)],
                'mois' => $parMois,
            ];
        }

        return [
            'annee' => self::annee($plage),
            'mois' => $mois,
            'execution' => $execution !== null ? $this->serialiserExecution($execution, $plage) : null,
            'reversements' => $suivi,
            'sans_mouvement' => $execution !== null ? $this->moisSansMouvement($execution, $mois) : [],
            'hors_referentiel' => $execution !== null ? $this->repository->horsReferentiel((int) $execution->getId(), $mois) : [],
            'fiche_oracle' => ['disponible' => false, 'message' => 'Contrôle fiche de compte ↔ Oracle : disponible quand la source Oracle sera branchée.'],
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public function ajustements(PlageDates $plage): array
    {
        $execution = $this->execution($plage);
        $comptes = $this->comptes();

        return [
            'execution' => $execution !== null ? $this->serialiserExecution($execution, $plage) : null,
            'lignes' => array_map(static fn (array $a): array => [
                'id' => (int) $a['id'],
                'compte' => (string) $a['compte'],
                'libelle_ligne' => $comptes[(string) $a['compte']]['libelle_ligne'] ?? '',
                'mois' => (int) $a['mois'],
                'montant' => bcadd((string) $a['montant'], '0', 2),
                'motif' => (string) $a['motif'],
                'origine' => ['code' => (string) $a['origine'], 'libelle' => Ajustement::ORIGINES[(string) $a['origine']] ?? (string) $a['origine']],
                'auteur' => $a['auteur'] !== null ? (string) $a['auteur'] : null,
                'modifie_le' => (new \DateTimeImmutable((string) $a['modifie_le']))->format('c'),
                'cloture' => (int) $a['mois'] <= ($execution?->getMoisCloture() ?? 0),
            ], $this->repository->ajustements(self::annee($plage), self::mois($plage))),
            'comptes' => array_values(array_map(
                static fn (string $compte, array $c): array => ['valeur' => $compte, 'libelle' => $compte.' · '.$c['libelle_ligne']],
                array_keys(array_filter($comptes, static fn (array $c): bool => $c['actif'])),
                array_filter($comptes, static fn (array $c): bool => $c['actif']),
            )),
        ];
    }

    // ------------------------------------------------------------------ écriture

    /**
     * Lit la source jusqu'à la date de fin, classe les mouvements, reporte dans la SROT. Les mois
     * clôturés ne bougent pas. À la première lecture de l'exercice, les montants saisis dans « Dépenses
     * manuelles » sont repris en ajustements.
     *
     * @return array<string, mixed>
     */
    public function extraire(PlageDates $plage): array
    {
        $demande = new \DateTimeImmutable();
        $verrou = $this->verrous->createLock(self::VERROU, 3600.0);
        $attendue = ExtractionConcurrente::prendre($verrou);

        try {
            $execution = $this->execution($plage);
            if ($attendue && ExtractionConcurrente::vientDEtreFaite($execution?->getExtraitLe(), $demande)) {
                return $this->synthese($plage);
            }
            $annee = self::annee($plage);
            $mois = self::mois($plage);
            if ($mois <= ($execution?->getMoisCloture() ?? 0)) {
                throw new DonneesInvalidesException('Ce mois est clôturé : il ne peut plus être relu.');
            }
            $code = $this->referentielService->parametres()[ParametreRetenue::SOURCE];
            $source = $this->sources[$code] ?? throw new DonneesInvalidesException('Source des montants inconnue : choisissez-la dans le référentiel.');
            $lu = $source->lire($annee, $mois);

            $execution ??= new Execution($annee, $code);
            $execution->marquerLue($code, $plage->fin, $this->nomActeur(), new \DateTimeImmutable());
            $this->repository->enregistrer($execution);
            $id = (int) $execution->getId();
            $decisions = $this->repository->decisions($id);
            $lignes = array_map(static fn (array $m): array => [
                ...$m,
                'motif_ecart' => $decisions[$m['cle']]['motif_ecart'] ?? null,
                'decide_par' => $decisions[$m['cle']]['decide_par'] ?? null,
                'decide_le' => $decisions[$m['cle']]['decide_le'] ?? null,
            ], Calcul::mouvements($lu['mouvements']));
            $this->repository->remplacerMouvements($id, $execution->getMoisCloture(), $lignes);

            $codes = array_map('strval', array_keys(ReferentielRetenuesRepository::lignesSrot()));
            $avant = $this->repository->montantsSrot($annee, $codes);
            $reprise = $execution->getRepriseLe() === null ? $this->reprendreSaisies($execution) : null;
            $this->recalculer($execution);
            $bilan = [
                'source' => $code,
                'mouvements' => count($lignes),
                'ignorees' => $lu['ignorees'],
                'hors_referentiel' => count($this->repository->horsReferentiel($id, $mois)),
                'reprise' => $reprise,
                'ecarts_srot' => self::ecarts($avant, $this->repository->montantsSrot($annee, $codes)),
            ];
            $this->journaliser('EXTRAIRE', $execution, null, $bilan);

            return $this->synthese($plage) + ['extraction' => $bilan];
        } finally {
            $verrou->release();
        }
    }

    /**
     * Clôture jusqu'au mois affiché : mois entier, lu jusqu'à son dernier jour, calcul à jour.
     *
     * @return array<string, mixed>
     */
    public function cloturer(PlageDates $plage): array
    {
        $execution = $this->executionExigee($plage);
        $mois = self::mois($plage);
        $refus = match (true) {
            $plage->finIso() !== $plage->fin->modify('last day of this month')->format('Y-m-d') => 'choisissez une période qui finit le dernier jour d’un mois',
            $mois <= $execution->getMoisCloture() => 'ce mois est déjà clôturé',
            ($execution->getLuJusquau()?->format('Y-m-d') ?? '') < $plage->finIso() => 'la source n’a pas été lue jusqu’à la fin du mois, relisez-la',
            $this->aRecalculer($execution) => 'le référentiel ou les paramètres ont changé depuis le dernier calcul, recalculez d’abord',
            default => null,
        };
        if ($refus !== null) {
            throw new DonneesInvalidesException('Clôture impossible : '.$refus.'.');
        }
        $avant = ['mois_cloture' => $execution->getMoisCloture()];
        $execution->cloturer($mois, $this->nomActeur(), new \DateTimeImmutable());
        $this->repository->enregistrer($execution);
        $this->journaliser('CLOTURER', $execution, $avant, ['mois_cloture' => $mois]);

        return $this->synthese($plage);
    }

    /**
     * Décisions du chef SOF, chacune journalisée : ecarter (ids, motif), annuler (ids), recalculer.
     *
     * @param array<string, mixed> $donnees
     *
     * @return array{nombre: int, message: string}
     */
    public function decider(PlageDates $plage, array $donnees): array
    {
        $execution = $this->executionExigee($plage);
        $action = trim((string) ($donnees['action'] ?? ''));
        [$nombre, $message] = match ($action) {
            'recalculer' => [0, 'Calcul refait.'],
            'ecarter', 'annuler' => $this->ecarter($execution, $donnees, $action === 'ecarter'),
            default => throw new DonneesInvalidesException('Action inconnue.'),
        };
        $this->recalculer($execution);
        if ($action === 'recalculer') {
            $this->journaliser('RECALCULER', $execution, null, []);
        }

        return ['nombre' => $nombre, 'message' => $message];
    }

    /**
     * Ajustement d'un compte pour un mois : montant signé, motif obligatoire.
     *
     * @param array<string, mixed> $donnees compte, mois, montant, motif
     *
     * @return array{id: int, message: string}
     */
    public function ajouterAjustement(PlageDates $plage, array $donnees): array
    {
        $annee = self::annee($plage);
        $execution = $this->execution($plage);
        $erreurs = [];
        $compte = trim((string) ($donnees['compte'] ?? ''));
        $comptes = $this->comptes();
        if (!($comptes[$compte]['actif'] ?? false)) {
            $erreurs['compte'] = 'Choisissez un compte actif du référentiel Retenues pension et CNAMGS.';
        }
        $mois = (int) ($donnees['mois'] ?? 0);
        if ($mois < 1 || $mois > 12) {
            $erreurs['mois'] = 'Choisissez le mois.';
        } elseif ($mois <= ($execution?->getMoisCloture() ?? 0)) {
            $erreurs['mois'] = sprintf('Le mois de %s est clôturé : il ne s’ajuste plus.', self::MOIS[$mois - 1]);
        } elseif (!isset($erreurs['compte']) && $this->repository->ajustementExiste($annee, $compte, $mois)) {
            $erreurs['mois'] = 'Ce compte a déjà un ajustement pour ce mois : modifiez-le.';
        }
        [$montant, $motif] = $this->montantEtMotif($donnees, $erreurs);
        self::leverErreurs($erreurs);

        $id = $this->repository->ajouterAjustement($annee, $compte, $mois, $montant, $motif, Ajustement::SAISIE, $this->nomActeur(), new \DateTimeImmutable());
        $this->journalAuditService->enregistrer('CREER', 'retenues_ajustement', (string) $id, $this->acteur(), null, $this->repository->ajustement($id));
        $this->recalculerSiLue($plage);

        return ['id' => $id, 'message' => sprintf('Ajustement de %s enregistré pour %s.', $compte, self::MOIS[$mois - 1])];
    }

    /**
     * @param array<string, mixed> $donnees montant, motif
     *
     * @return array{id: int, message: string}
     */
    public function modifierAjustement(PlageDates $plage, int $id, array $donnees): array
    {
        $avant = $this->ajustementModifiable($plage, $id);
        $erreurs = [];
        [$montant, $motif] = $this->montantEtMotif($donnees, $erreurs);
        self::leverErreurs($erreurs);
        $this->repository->modifierAjustement($id, $montant, $motif, $this->nomActeur(), new \DateTimeImmutable());
        $this->journalAuditService->enregistrer('MODIFIER', 'retenues_ajustement', (string) $id, $this->acteur(), $avant, $this->repository->ajustement($id));
        $this->recalculerSiLue($plage);

        return ['id' => $id, 'message' => 'Ajustement modifié.'];
    }

    /**
     * Supprime un ajustement ; pour une reprise, c'est « lever la reprise » (la fiche du mois la remplace).
     *
     * @return array{id: int, message: string}
     */
    public function supprimerAjustement(PlageDates $plage, int $id): array
    {
        $avant = $this->ajustementModifiable($plage, $id);
        $this->repository->supprimerAjustement($id);
        $this->journalAuditService->enregistrer(
            $avant['origine'] === Ajustement::REPRISE ? 'LEVER_REPRISE' : 'SUPPRIMER',
            'retenues_ajustement',
            (string) $id,
            $this->acteur(),
            $avant,
            null,
        );
        $this->recalculerSiLue($plage);

        return ['id' => $id, 'message' => $avant['origine'] === Ajustement::REPRISE ? 'Reprise levée : le mois ne compte plus que ses mouvements.' : 'Ajustement supprimé.'];
    }

    // ------------------------------------------------------------------ calcul et report

    private function recalculer(Execution $execution): void
    {
        $comptes = $this->comptes();
        $actifs = array_filter($comptes, static fn (array $c): bool => $c['actif']);
        $inactifs = array_diff_key($comptes, $actifs);
        $parametre = $this->referentielService->parametres()[ParametreRetenue::MONTANT];
        $resultats = [];
        foreach ($this->repository->pourCalcul((int) $execution->getId(), $execution->getMoisCloture()) as $m) {
            $r = Calcul::classer($m['compte'], $m['sens'], $m['montant'], $m['motif_ecart'], $actifs, $inactifs, $parametre);
            if ($r !== ['statut' => $m['statut'], 'montant_retenu' => $m['montant_retenu'], 'explication' => $m['explication']]) {
                $resultats[$m['id']] = $r;
            }
        }
        $this->repository->ecrireCalcul($resultats);
        $execution->marquerCalculee($this->empreinte());
        $this->repository->enregistrer($execution);
        $this->reporterSrot($execution);
    }

    /** Une ligne fléchée par ligne SROT et par mois ouvert dans GESPOF. */
    private function reporterSrot(Execution $execution): void
    {
        $annee = $execution->getExerciceAnnee();
        $comptes = array_filter($this->comptes(), static fn (array $c): bool => $c['actif']);
        $periodes = $this->repository->periodesParMois($annee);
        $retenus = array_map(static fn (array $l): array => ['compte' => $l['compte'], 'mois' => $l['mois'], 'retenu' => $l['retenu']], $this->repository->parCompteMois((int) $execution->getId(), 12));
        $ajustements = array_map(static fn (array $a): array => ['compte' => (string) $a['compte'], 'mois' => (int) $a['mois'], 'montant' => (string) $a['montant']], $this->repository->ajustements($annee));

        $totaux = [];
        foreach (Calcul::montantsDuMois($retenus, $ajustements) as $compte => $parMois) {
            $ligne = $comptes[$compte]['ligne_srot'] ?? null;
            foreach ($ligne !== null ? $parMois : [] as $mois => $montant) {
                if (!isset($periodes[$mois])) {
                    continue;
                }
                $cle = $ligne.'|'.$mois;
                $totaux[$cle] ??= [
                    'sens' => SensRubrique::pour($ligne, SensMontantCompte::RECETTE)->value,
                    'rubrique_code' => $ligne,
                    'mois' => $mois,
                    'periode_id' => $periodes[$mois],
                    'montant' => '0.00',
                ];
                $totaux[$cle]['montant'] = bcadd($totaux[$cle]['montant'], $montant, 2);
            }
        }
        $this->repository->remplacerFlechage(
            $annee,
            self::SOURCE_FLECHAGE,
            array_values(array_filter($totaux, static fn (array $l): bool => bccomp($l['montant'], '0', 2) !== 0)),
        );
        // La saisie « Dépenses manuelles » de ces lignes est reprise en ajustements : elle ne compte plus.
        $this->repository->supprimerMontantsManuels($annee, array_map('strval', array_keys(ReferentielRetenuesRepository::lignesSrot())));
        $this->rdModelCumulService->recalculerAuto($annee);
    }

    /**
     * Montants saisis dans « Dépenses manuelles » (lignes du modèle Imputations dont le libellé porte un
     * compte du référentiel) → ajustements, sans mouvement en face. Une seule fois par exercice.
     *
     * @return array{ajustements: int, montant: string}
     */
    private function reprendreSaisies(Execution $execution): array
    {
        $annee = $execution->getExerciceAnnee();
        $comptes = array_filter($this->comptes(), static fn (array $c): bool => $c['actif']);
        $lignes = [];
        foreach (ImputationsModele::lignes() as $m) {
            $compte = Calcul::compteDuLibelle((string) $m['libelle']);
            if ($compte !== null && isset($comptes[$compte])) {
                $lignes[(int) $m['ligne']] = $compte;
            }
        }
        $nombre = 0;
        $total = '0.00';
        $le = new \DateTimeImmutable();
        foreach ($this->depensesManuelles->montantsDesLignes($annee, array_keys($lignes)) as $ligne => $montants) {
            foreach ($montants as $i => $montant) {
                $mois = $i + 1;
                $montant = bcadd($montant, '0', 2);
                if (bccomp($montant, '0', 2) === 0 || $mois <= $execution->getMoisCloture() || $this->repository->ajustementExiste($annee, $lignes[$ligne], $mois)) {
                    continue;
                }
                $this->repository->ajouterAjustement($annee, $lignes[$ligne], $mois, $montant, self::MOTIF_REPRISE, Ajustement::REPRISE, $this->nomActeur(), $le);
                ++$nombre;
                $total = bcadd($total, $montant, 2);
            }
        }
        $execution->marquerReprise($le);
        $this->repository->enregistrer($execution);
        $this->journaliser('REPRENDRE_SAISIES', $execution, null, ['ajustements' => $nombre, 'montant' => $total]);

        return ['ajustements' => $nombre, 'montant' => $total];
    }

    private function recalculerSiLue(PlageDates $plage): void
    {
        $execution = $this->execution($plage);
        if ($execution !== null) {
            $this->recalculer($execution);
        } else {
            // Ajustement saisi avant toute lecture : il compte quand même dans la SROT, après la reprise.
            $execution = new Execution(self::annee($plage), $this->referentielService->parametres()[ParametreRetenue::SOURCE]);
            $this->repository->enregistrer($execution);
            $this->reprendreSaisies($execution);
            $this->recalculer($execution);
        }
    }

    // ------------------------------------------------------------------ décisions

    /**
     * @param array<string, mixed> $donnees
     *
     * @return array{0: int, 1: string}
     */
    private function ecarter(Execution $execution, array $donnees, bool $ecarter): array
    {
        $ids = array_values(array_unique(array_filter(
            array_map('intval', is_array($donnees['ids'] ?? null) ? $donnees['ids'] : []),
            static fn (int $id): bool => $id > 0,
        )));
        $mouvements = $ids !== [] ? $this->repository->lire((int) $execution->getId(), $ids) : [];
        if ($mouvements === [] || count($mouvements) !== count($ids)) {
            throw new DonneesInvalidesException($ids === [] ? 'Sélectionnez au moins un mouvement.' : 'Mouvement introuvable pour cet exercice.');
        }
        foreach ($mouvements as $m) {
            if ((int) $m['mois'] <= $execution->getMoisCloture()) {
                throw new DonneesInvalidesException(sprintf('Le mois de %s est clôturé : ses mouvements ne se modifient plus.', self::MOIS[(int) $m['mois'] - 1]));
            }
        }
        $motif = trim((string) ($donnees['motif'] ?? ''));
        if ($ecarter && ($motif === '' || mb_strlen($motif) > 500)) {
            throw DonneesInvalidesException::pourChamps(['motif' => $motif === '' ? 'Le motif est obligatoire pour écarter un mouvement.' : 'Le motif ne doit pas dépasser 500 caractères.']);
        }
        $this->repository->ecrireDecision((int) $execution->getId(), $ids, $ecarter ? $motif : null, $this->nomActeur(), new \DateTimeImmutable());
        foreach ($mouvements as $m) {
            $this->journalAuditService->enregistrer(
                $ecarter ? 'ECARTER' : 'ANNULER_DECISION',
                'retenues_mouvement',
                (string) $m['cle'],
                $this->acteur(),
                ['statut' => $m['statut'], 'motif' => $m['motif_ecart']],
                ['motif' => $ecarter ? $motif : null],
            );
        }

        return [count($mouvements), sprintf($ecarter ? '%d mouvement(s) écarté(s).' : '%d décision(s) annulée(s).', count($mouvements))];
    }

    /**
     * @return array<string, mixed>
     */
    private function ajustementModifiable(PlageDates $plage, int $id): array
    {
        $ajustement = $this->repository->ajustement($id);
        if ($ajustement === null || (int) $ajustement['exercice_annee'] !== self::annee($plage)) {
            throw new DonneesInvalidesException('Ajustement introuvable pour cet exercice.');
        }
        if ((int) $ajustement['mois'] <= ($this->execution($plage)?->getMoisCloture() ?? 0)) {
            throw new DonneesInvalidesException(sprintf('Le mois de %s est clôturé : il ne s’ajuste plus.', self::MOIS[(int) $ajustement['mois'] - 1]));
        }

        return $ajustement;
    }

    /**
     * @param array<string, mixed>  $donnees
     * @param array<string, string> $erreurs
     *
     * @return array{0: string, 1: string}
     */
    private function montantEtMotif(array $donnees, array &$erreurs): array
    {
        $montant = Calcul::montant($donnees['montant'] ?? null);
        if ($montant === null || trim((string) ($donnees['montant'] ?? '')) === '') {
            $erreurs['montant'] = 'Saisissez un montant en FCFA (négatif pour retirer).';
        } elseif (bccomp($montant, '0', 2) === 0) {
            $erreurs['montant'] = 'Un ajustement de 0 ne change rien : supprimez-le plutôt.';
        }
        $motif = trim((string) ($donnees['motif'] ?? ''));
        if ($motif === '') {
            $erreurs['motif'] = 'Le motif est obligatoire.';
        } elseif (mb_strlen($motif) > 500) {
            $erreurs['motif'] = 'Le motif ne doit pas dépasser 500 caractères.';
        }

        return [(string) $montant, $motif];
    }

    // ------------------------------------------------------------------ alertes

    /**
     * @return list<array<string, mixed>>
     */
    private function alertes(Execution $execution, PlageDates $plage): array
    {
        $mois = self::mois($plage);
        $alertes = [];
        $ajouter = static function (string $genre, string $titre, string $detail, int $nombre = 0, string $montant = '0.00', bool $bloquante = false) use (&$alertes): void {
            $alertes[] = ['genre' => $genre, 'titre' => $titre, 'detail' => $detail, 'nombre' => $nombre, 'montant' => $montant, 'bloquante' => $bloquante];
        };
        if ($this->aRecalculer($execution)) {
            $ajouter('a_recalculer', 'Le référentiel ou les paramètres ont changé depuis le dernier calcul', 'Recalculez : la source n’est pas relue et vos décisions sont conservées.', bloquante: true);
        }
        if (($execution->getLuJusquau()?->format('Y-m-d') ?? '') < $plage->finIso()) {
            $ajouter('non_lu', 'La source n’a pas été lue jusqu’à la fin de la période', 'Relisez la source pour compter les derniers mouvements.', bloquante: true);
        }
        $hors = $this->repository->horsReferentiel((int) $execution->getId(), $mois);
        if ($hors !== []) {
            $ajouter(
                'hors_referentiel',
                sprintf('%d compte(s) lus hors du référentiel : %s', count($hors), implode(', ', array_column($hors, 'compte'))),
                'Leurs mouvements sont affichés mais ne comptent pas. Ajoutez ou réactivez le compte dans le référentiel s’il doit compter.',
                array_sum(array_column($hors, 'nombre')),
                array_reduce($hors, static fn (string $s, array $h): string => bcadd($s, $h['montant'], 2), '0.00'),
            );
        }
        foreach ($this->moisSansMouvement($execution, $mois) as $s) {
            $ajouter('sans_mouvement', sprintf('%s : aucun mouvement en %s', $s['compte'], self::MOIS[$s['mois'] - 1]), sprintf('Le compte en avait en %s. La fiche du mois manque peut-être.', self::MOIS[$s['mois'] - 2]), 1);
        }
        $absents = array_diff(range(1, $mois), array_keys($this->repository->periodesParMois($execution->getExerciceAnnee())));
        if ($absents !== []) {
            $ajouter('mois_absents', 'Mois non ouverts dans GESPOF', sprintf('Leurs montants ne sont pas reportés dans la SROT : %s.', implode(', ', array_map(static fn (int $m): string => self::MOIS[$m - 1], $absents))), count($absents));
        }

        return $alertes;
    }

    /**
     * Compte actif sans mouvement un mois alors qu'il en avait le mois précédent.
     *
     * @return list<array{compte: string, mois: int}>
     */
    private function moisSansMouvement(Execution $execution, int $jusquau): array
    {
        $avec = [];
        foreach ($this->repository->parCompteMois((int) $execution->getId(), $jusquau) as $l) {
            $avec[$l['compte']][$l['mois']] = true;
        }
        $out = [];
        foreach ($this->comptes() as $compte => $c) {
            for ($m = 2; $c['actif'] && $m <= $jusquau; ++$m) {
                if (isset($avec[$compte][$m - 1]) && !isset($avec[$compte][$m])) {
                    $out[] = ['compte' => $compte, 'mois' => $m];
                }
            }
        }

        return $out;
    }

    private function aRecalculer(Execution $execution): bool
    {
        return $execution->getEmpreinte() !== $this->empreinte();
    }

    private function empreinte(): string
    {
        return md5(json_encode([$this->comptes(), $this->referentielService->parametres()[ParametreRetenue::MONTANT]], \JSON_THROW_ON_ERROR));
    }

    // ------------------------------------------------------------------ outils

    /**
     * Comptes du référentiel, actifs et inactifs.
     *
     * @return array<string, array{libelle_ligne: string, ligne_srot: string, actif: bool}>
     */
    private function comptes(): array
    {
        $out = [];
        foreach ($this->referentiel->tousLesComptes() as $c) {
            $out[$c['compte']] = ['libelle_ligne' => $c['libelle_ligne'], 'ligne_srot' => $c['ligne_srot'], 'actif' => $c['actif']];
        }

        return $out;
    }

    /**
     * @return array{code: string, libelle: string, disponible: bool}
     */
    private function serialiserSource(string $code): array
    {
        return [
            'code' => $code,
            'libelle' => ParametreRetenue::SOURCES[$code] ?? $code,
            'disponible' => ($this->sources[$code] ?? null)?->disponible() ?? false,
        ];
    }

    /**
     * @param array<string, string> $avant « code|mois » → montant
     * @param array<string, string> $apres
     *
     * @return list<array{code: string, mois: int, avant: string, apres: string}>
     */
    private static function ecarts(array $avant, array $apres): array
    {
        $out = [];
        foreach (array_unique([...array_keys($avant), ...array_keys($apres)]) as $cle) {
            if (bccomp($avant[$cle] ?? '0', $apres[$cle] ?? '0', 2) !== 0) {
                [$code, $mois] = explode('|', (string) $cle);
                $out[] = ['code' => $code, 'mois' => (int) $mois, 'avant' => bcadd($avant[$cle] ?? '0', '0', 2), 'apres' => bcadd($apres[$cle] ?? '0', '0', 2)];
            }
        }
        usort($out, static fn (array $a, array $b): int => [$a['code'], $a['mois']] <=> [$b['code'], $b['mois']]);

        return $out;
    }

    /**
     * @return array<string, mixed>
     */
    private function serialiserExecution(Execution $e, PlageDates $plage): array
    {
        return [
            'id' => $e->getId(),
            'annee' => $e->getExerciceAnnee(),
            'source' => $e->getSource(),
            'source_libelle' => ParametreRetenue::SOURCES[$e->getSource()] ?? $e->getSource(),
            'lu_jusquau' => $e->getLuJusquau()?->format('Y-m-d'),
            // La période affichée n'est pas lue jusqu'au bout : la page propose ou lance la lecture.
            'periode_lue' => ($e->getLuJusquau()?->format('Y-m-d') ?? '') >= $plage->finIso(),
            'mois_cloture' => $e->getMoisCloture(),
            'extrait_le' => $e->getExtraitLe()?->format('c'),
            'extrait_par' => $e->getExtraitPar(),
            'reprise_le' => $e->getRepriseLe()?->format('c'),
            'cloture_le' => $e->getClotureLe()?->format('c'),
            'cloture_par' => $e->getCloturePar(),
        ];
    }

    /**
     * @param array<string, mixed>                                                          $l
     * @param array<string, array{libelle_ligne: string, ligne_srot: string, actif: bool}> $comptes
     *
     * @return array<string, mixed>
     */
    private function serialiserMouvement(array $l, Execution $execution, array $comptes): array
    {
        $credit = $l['sens'] === Mouvement::CREDIT;

        return [
            'id' => (int) $l['id'],
            'compte' => (string) $l['compte'],
            'libelle_ligne' => $comptes[(string) $l['compte']]['libelle_ligne'] ?? null,
            'd_cpta' => (string) $l['d_cpta'],
            'mois' => (int) $l['mois'],
            'piece' => $l['piece'] !== null ? (string) $l['piece'] : null,
            'libelle' => $l['libelle'] !== null ? (string) $l['libelle'] : null,
            'debit' => $credit ? null : bcadd((string) $l['montant'], '0', 2),
            'credit' => $credit ? bcadd((string) $l['montant'], '0', 2) : null,
            'montant_retenu' => bcadd((string) $l['montant_retenu'], '0', 2),
            'statut' => ['code' => (string) $l['statut'], 'libelle' => Mouvement::STATUTS[(string) $l['statut']] ?? (string) $l['statut']],
            'explication' => $l['explication'] !== null ? (string) $l['explication'] : null,
            'motif_ecart' => $l['motif_ecart'] !== null ? (string) $l['motif_ecart'] : null,
            'decide_par' => $l['decide_par'] !== null ? (string) $l['decide_par'] : null,
            'origine' => $l['origine'] !== null ? (string) $l['origine'] : null,
            'cloture' => (int) $l['mois'] <= $execution->getMoisCloture(),
        ];
    }

    /**
     * @param array<string, string> $libelles
     *
     * @return list<array{valeur: string, libelle: string}>
     */
    private static function options(array $libelles): array
    {
        return array_map(static fn (string $v, string $l): array => ['valeur' => $v, 'libelle' => $l], array_keys($libelles), array_values($libelles));
    }

    /**
     * @param array<string, mixed> $requete
     *
     * @return array{0: int, 1: int}
     */
    private static function pagination(array $requete): array
    {
        $parPage = (int) ($requete['par_page'] ?? 0);

        return [
            max(1, (int) ($requete['page'] ?? 1)),
            in_array($parPage, self::PAR_PAGE_AUTORISES, true) ? $parPage : self::PAR_PAGE_DEFAUT,
        ];
    }

    /**
     * @param array<string, string> $erreurs
     */
    private static function leverErreurs(array $erreurs): void
    {
        if ($erreurs !== []) {
            throw DonneesInvalidesException::pourChamps($erreurs);
        }
    }

    private function execution(PlageDates $plage): ?Execution
    {
        return $this->repository->trouverExecution(self::annee($plage));
    }

    private function executionExigee(PlageDates $plage): Execution
    {
        return $this->execution($plage) ?? throw new DonneesInvalidesException('La source n’a pas encore été lue pour cet exercice. Lancez « Lire la source ».');
    }

    private static function annee(PlageDates $plage): int
    {
        return (int) $plage->fin->format('Y');
    }

    private static function mois(PlageDates $plage): int
    {
        return (int) $plage->fin->format('n');
    }

    /**
     * @param array<string, mixed>|null $avant
     * @param array<string, mixed>      $apres
     */
    private function journaliser(string $action, Execution $execution, ?array $avant, array $apres): void
    {
        $this->journalAuditService->enregistrer($action, 'retenues_execution', (string) $execution->getExerciceAnnee(), $this->acteur(), $avant, $apres);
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
