<?php

declare(strict_types=1);

namespace App\Module\ServiceOperationsFinancieres\Recettes\Correspondants;

use App\Module\ServiceOperationsFinancieres\Commun\Audit\JournalAuditService;
use App\Module\ServiceOperationsFinancieres\Commun\Oracle\AnnulationChargements;
use App\Module\ServiceOperationsFinancieres\Commun\Oracle\LectureOracleException;
use App\Module\ServiceOperationsFinancieres\Commun\Oracle\ScriptPoolSof;
use App\Module\ServiceOperationsFinancieres\Commun\Oracle\SofOracleLignesCache;
use App\Module\ServiceOperationsFinancieres\Commun\Support\ExtractionConcurrente;
use App\Module\ServiceOperationsFinancieres\Commun\Support\PlageDates;
use App\Module\ServiceOperationsFinancieres\Entite\Recette\ExecutionCorrespondant as Execution;
use App\Module\ServiceOperationsFinancieres\Entite\Recette\MontantCorrespondant as Montant;
use App\Module\ServiceOperationsFinancieres\Entite\Referentiel\ParametreCorrespondant;
use App\Module\ServiceOperationsFinancieres\Enum\SensMontantCompte;
use App\Module\ServiceOperationsFinancieres\Recettes\Correspondants\TraitementCorrespondantsCalcul as Calcul;
use App\Module\ServiceOperationsFinancieres\Referentiels\Repository\ReferentielCorrespondantsRepository;
use App\Module\ServiceOperationsFinancieres\Referentiels\Service\ReferentielCorrespondantsService;
use App\Module\ServiceOperationsFinancieres\Referentiels\Support\LignesSrotCorrespondants as Lignes;
use App\Module\ServiceOperationsFinancieres\Referentiels\Support\ResolutionCorrespondant;
use App\Module\ServiceOperationsFinancieres\Srot\Service\RdModelCumulService;
use App\Shared\Entite\Utilisateur;
use App\Shared\Exception\DonneesInvalidesException;
use Symfony\Bundle\SecurityBundle\Security;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\Lock\LockFactory;

/**
 * Chaîne des correspondants, recettes et dépenses : une exécution par exercice, du 1er janvier à la
 * date de fin de la topbar.
 *
 *  1. extraction : montants par compte, mois et sens, lus dans Oracle mois par mois, ou dans le fichier
 *     DSI importé (réglage) ;
 *  2. statut de chaque montant, d'après le référentiel « Correspondants » ;
 *  3. report SROT des montants retenus, par ligne, mois et sens, à la place de l'ancien calcul ;
 *  4. contrôle avec le fichier DSI, jamais bloquant ;
 *  5. clôture : les mois ne sont plus relus ni recalculés.
 *
 * @phpstan-import-type MontantLu from TraitementCorrespondantsRepository
 */
final class TraitementCorrespondantsService
{
    /** Source des lignes fléchées écrites par le report SROT. */
    public const SOURCE_FLECHAGE = 'correspondants_traitement';

    /** Ancien calcul (lots F10), remplacé par la chaîne. */
    private const SOURCES_REMPLACEES = ['corr_recettes', 'dep_auto_correspondants'];

    public const SOURCES = [Execution::ORACLE => 'Oracle (IG)', Execution::DSI => 'Fichier DSI importé'];
    public const PAR_PAGE_AUTORISES = [10, 25, 50, 100];
    private const PAR_PAGE_DEFAUT = 25;

    private const VERROU = 'sof_correspondants_traitement';
    private const LECTURE_OPERATIONS = 'correspondants-operations';
    private const SENS = [SensMontantCompte::RECETTE, SensMontantCompte::DEPENSE];
    private const MOIS = ['janvier', 'février', 'mars', 'avril', 'mai', 'juin', 'juillet', 'août', 'septembre', 'octobre', 'novembre', 'décembre'];

    public function __construct(
        private readonly TraitementCorrespondantsRepository $repository,
        private readonly ReferentielCorrespondantsRepository $referentielRepository,
        private readonly ReferentielCorrespondantsService $referentielService,
        private readonly ScriptPoolSof $scriptPoolSof,
        private readonly SofOracleLignesCache $oracleCache,
        private readonly AnnulationChargements $annulation,
        private readonly RdModelCumulService $rdModelCumulService,
        private readonly JournalAuditService $journalAuditService,
        private readonly Security $security,
        #[Autowire(service: 'sof.lock.factory')]
        private readonly LockFactory $verrous,
    ) {
    }

    // ------------------------------------------------------------------ lecture

    /**
     * @return array<string, mixed>
     */
    public function synthese(PlageDates $plage): array
    {
        $execution = $this->execution($plage);
        $mois = self::mois($plage);
        $parStatut = [];
        $extrait = [];
        if ($execution !== null) {
            foreach ($this->repository->totaux((int) $execution->getId(), $mois) as $t) {
                $parStatut[$t['sens']][$t['statut']] = $t;
            }
            $extrait = $this->repository->totalExtrait((int) $execution->getId(), $mois);
        }

        $sens = [];
        foreach (self::SENS as $s) {
            $totaux = $parStatut[$s->value] ?? [];
            $sens[] = [
                'sens' => $s->value,
                'libelle' => $s === SensMontantCompte::RECETTE ? 'Recettes' : 'Dépenses',
                'extrait' => bcadd($extrait[$s->value] ?? '0', '0', 2),
                'statuts' => array_map(static fn (string $code, string $libelle): array => [
                    'statut' => $code,
                    'libelle' => $libelle,
                    'comptes' => $totaux[$code]['comptes'] ?? 0,
                    'nombre' => $totaux[$code]['nombre'] ?? 0,
                    'montant' => bcadd($totaux[$code]['montant'] ?? '0', '0', 2),
                ], array_keys(Montant::STATUTS), Montant::STATUTS),
                'conservation' => Calcul::conservation($extrait[$s->value] ?? '0', array_column($totaux, 'montant')),
            ];
        }

        return [
            'periode' => ['debut' => $plage->fin->format('Y').'-01-01', 'fin' => $plage->finIso()],
            'execution' => $execution !== null ? $this->serialiserExecution($execution, $plage) : null,
            'source' => $this->source(),
            'sens' => $sens,
            'a_recalculer' => $execution !== null && $this->aRecalculer($execution),
            'alertes' => $execution !== null ? $this->alertes($execution, $plage) : [],
            'message' => $execution === null ? 'Aucune extraction pour cet exercice. Lancez « Extraire ».' : null,
        ];
    }

    /**
     * Montants par compte, mois et sens : filtres, recherche, tri, pagination.
     *
     * @param array<string, mixed> $requete
     *
     * @return array<string, mixed>
     */
    public function montants(PlageDates $plage, array $requete): array
    {
        $execution = $this->execution($plage);
        [$page, $parPage] = self::pagination($requete);
        $referentiel = $this->referentiel();
        $texte = static fn (string $cle): ?string => ($v = trim((string) ($requete[$cle] ?? ''))) !== '' ? $v : null;
        $reponse = [
            'execution' => $execution !== null ? $this->serialiserExecution($execution, $plage) : null,
            'lignes' => [],
            'total' => 0,
            'montant' => '0.00',
            'page' => $page,
            'par_page' => $parPage,
            'pages' => 1,
            'options' => [
                'statuts' => self::options(Montant::STATUTS),
                'categories' => array_map('strval', array_keys($referentiel['categories'])),
                'lignes_recettes' => Lignes::options(Lignes::RECETTES),
                'lignes_depenses' => Lignes::options(Lignes::DEPENSES),
            ],
        ];
        if ($execution === null) {
            return $reponse;
        }

        $tri = $texte('tri') ?? 'montant';
        if (!isset(TraitementCorrespondantsRepository::TRIS[$tri])) {
            throw new DonneesInvalidesException(sprintf('Tri impossible sur « %s ».', $tri));
        }
        $ordre = TraitementCorrespondantsRepository::TRIS[$tri].($texte('ordre') === 'asc' ? ' ASC' : ' DESC').' NULLS LAST';
        $filtres = [
            'sens' => $texte('sens') !== null ? self::sens((string) $texte('sens'))->value : null,
            'statut' => $texte('statut'),
            'ligne_srot' => $texte('ligne_srot'),
            'categorie' => $texte('categorie'),
            'mois' => $texte('mois') !== null ? (int) $texte('mois') : null,
            'compte' => $texte('compte'),
            'q' => mb_substr((string) $texte('q'), 0, 100),
        ];
        $lu = $this->repository->paginer((int) $execution->getId(), self::mois($plage), $filtres, $ordre, $page, $parPage);
        $pages = max(1, (int) ceil($lu['total'] / $parPage));
        if ($page > $pages) {
            $lu = $this->repository->paginer((int) $execution->getId(), self::mois($plage), $filtres, $ordre, $pages, $parPage);
        }

        return [
            'lignes' => array_map(fn (array $l): array => $this->serialiserMontant($l, $execution), $lu['lignes']),
            'total' => $lu['total'],
            'montant' => bcadd($lu['montant'], '0', 2),
            'page' => min($page, $pages),
            'pages' => $pages,
        ] + $reponse;
    }

    /**
     * @return array<string, mixed>
     */
    public function comptesAClasser(PlageDates $plage): array
    {
        $execution = $this->execution($plage);
        $referentiel = $this->referentiel();
        $lignes = $execution !== null ? $this->repository->aClasser((int) $execution->getId(), self::mois($plage)) : [];

        return [
            'lignes' => array_map(static function (array $l) use ($referentiel): array {
                $categorie = $l['categorie'] !== null ? ($referentiel['categories'][(string) $l['categorie']] ?? null) : null;

                return [
                    'compte' => (string) $l['compte'],
                    'libelle' => (string) ($l['libelle'] ?? ''),
                    'racine' => substr((string) $l['compte'], 0, 4),
                    'categorie_proposee' => $categorie !== null ? ['id' => $categorie['id'], 'libelle' => $categorie['libelle']] : null,
                    'recettes' => bcadd((string) $l['recettes'], '0', 2),
                    'depenses' => bcadd((string) $l['depenses'], '0', 2),
                ];
            }, $lignes),
            'categories' => array_values(array_map(
                static fn (array $c): array => ['id' => $c['id'], 'libelle' => $c['libelle']],
                array_filter($referentiel['categories'], static fn (array $c): bool => $c['actif']),
            )),
        ];
    }

    /**
     * Règlements Oracle d'un compte pour un mois et un sens, lus à la demande (rien n'est stocké).
     *
     * @param array<string, mixed> $requete compte, mois, sens, page, par_page
     *
     * @return array<string, mixed>
     */
    public function operations(PlageDates $plage, array $requete): array
    {
        $compte = trim((string) ($requete['compte'] ?? ''));
        $mois = (int) ($requete['mois'] ?? 0);
        $sens = self::sens((string) ($requete['sens'] ?? ''));
        if (preg_match('/^\d{4}-\d{2,3}$/', $compte) !== 1 || $mois < 1 || $mois > 12) {
            throw new DonneesInvalidesException('Choisissez un compte et un mois : une racine n’a pas d’opérations propres.');
        }
        $debut = new \DateTimeImmutable(sprintf('%s-%02d-01', $plage->fin->format('Y'), $mois));
        $fin = new \DateTimeImmutable($this->execution($plage)?->luJusquau($mois) ?? $debut->modify('last day of this month')->format('Y-m-d'));
        $cible = implode('-', [self::LECTURE_OPERATIONS, $compte, strtolower($sens->value)]);
        $lignes = $this->oracleCache->obtenir(
            SofOracleLignesCache::cleLecture($cible, $debut, $fin),
            function () use ($compte, $debut, $fin, $sens): array {
                try {
                    return $this->scriptPoolSof->extraireCorrespondantsOperations($debut->format('d/m/Y'), $fin->format('d/m/Y'), $compte, $sens === SensMontantCompte::DEPENSE);
                } catch (\Throwable $e) {
                    throw new LectureOracleException('Lecture des opérations du compte impossible : '.$e->getMessage());
                }
            },
            false,
            SofOracleLignesCache::tagsLecture($cible, $debut, $fin),
        );
        [$page, $parPage] = self::pagination($requete);
        $total = '0.00';
        foreach ($lignes as $l) {
            $total = bcadd($total, (string) $l['montant'], 2);
        }
        $pages = max(1, (int) ceil(count($lignes) / $parPage));
        $page = min($page, $pages);

        return [
            'compte' => $compte,
            'mois' => $mois,
            'sens' => $sens->value,
            'lignes' => array_slice($lignes, ($page - 1) * $parPage, $parPage),
            'total' => count($lignes),
            'montant' => $total,
            'page' => $page,
            'par_page' => $parPage,
            'pages' => $pages,
        ];
    }

    /**
     * État SROT par sens : lignes de la nomenclature × 12 mois, y compris celles sans montant, puis le
     * bloc « Hors SROT » par catégorie avec son motif.
     *
     * @return array<string, mixed>
     */
    public function etatSrot(PlageDates $plage): array
    {
        $execution = $this->execution($plage);
        $montants = $execution !== null ? $this->repository->parMois((int) $execution->getId(), self::mois($plage)) : [];
        $utilisees = $this->lignesUtilisees();

        $etats = [];
        foreach (self::SENS as $sens) {
            $lettre = $sens === SensMontantCompte::RECETTE ? Lignes::RECETTES : Lignes::DEPENSES;
            $lignes = [];
            foreach (Lignes::options($lettre) as $l) {
                if ($sens === SensMontantCompte::RECETTE || isset($utilisees[$l['code']])) {
                    $lignes[$l['code']] = $l + ['mois' => array_fill(0, 12, '0.00'), 'total' => '0.00'];
                }
            }
            $hors = [];
            $total = ['mois' => array_fill(0, 12, '0.00'), 'total' => '0.00'];
            foreach ($montants as $m) {
                if ($m['sens'] !== $sens->value) {
                    continue;
                }
                if ($m['statut'] === Montant::RETENU && $m['ligne_srot'] !== null) {
                    $lignes[$m['ligne_srot']] ??= ['code' => $m['ligne_srot'], 'libelle' => Lignes::libelles($lettre)[$m['ligne_srot']] ?? '', 'mois' => array_fill(0, 12, '0.00'), 'total' => '0.00'];
                    self::ajouter($lignes[$m['ligne_srot']], $m['mois'], $m['montant']);
                    self::ajouter($total, $m['mois'], $m['montant']);
                } elseif ($m['statut'] === Montant::HORS_SROT) {
                    $cle = $m['categorie'].'|'.$m['explication'];
                    $hors[$cle] ??= ['categorie' => $m['categorie'], 'motif' => $m['explication'], 'mois' => array_fill(0, 12, '0.00'), 'total' => '0.00'];
                    self::ajouter($hors[$cle], $m['mois'], $m['montant']);
                }
            }
            $etats[] = ['sens' => $sens->value, 'lignes' => array_values($lignes), 'total' => $total, 'hors_srot' => array_values($hors)];
        }

        return [
            'annee' => self::annee($plage),
            'mois' => self::mois($plage),
            'execution' => $execution !== null ? $this->serialiserExecution($execution, $plage) : null,
            'etats' => $etats,
        ];
    }

    /**
     * Compare la chaîne au dernier fichier DSI importé de l'exercice : par ligne SROT et mois, par
     * compte, et catégories différentes. Ne bloque jamais.
     *
     * @return array<string, mixed>
     */
    public function controleDsi(PlageDates $plage): array
    {
        $annee = self::annee($plage);
        $execution = $this->execution($plage);
        $fichiers = $this->repository->fichiersDsi($annee);
        $base = [
            'annee' => $annee,
            'mois' => self::mois($plage),
            'execution' => $execution !== null ? $this->serialiserExecution($execution, $plage) : null,
            'fichiers' => $fichiers,
            'lignes' => [],
            'comptes' => [],
            'categories' => [],
        ];
        $message = match (true) {
            $fichiers === [] => 'Aucun fichier DSI importé pour cet exercice. Déposez-le dans Imports › Correspondants (DSI).',
            $execution === null => 'Aucune extraction pour cet exercice. Lancez « Extraire ».',
            $execution->getSource() === Execution::DSI => 'La chaîne lit déjà le fichier DSI : il n’y a rien à comparer.',
            default => null,
        };
        if ($message !== null || $execution === null) {
            return $base + ['message' => $message];
        }

        $resolution = new ResolutionCorrespondant($this->referentiel());
        $chaine = $this->repository->paginer((int) $execution->getId(), self::mois($plage), [], 'm.compte', 1, 100000)['lignes'];
        $dsi = $this->repository->montantsDsi($annee, self::mois($plage));
        $comparaison = Calcul::comparerDsi($resolution, array_map(static fn (array $l): array => [
            'sens' => (string) $l['sens'], 'compte' => (string) $l['compte'], 'mois' => (int) $l['mois'], 'montant' => (string) $l['montant'],
        ], $chaine), $dsi);

        $lignes = [];
        foreach ($comparaison['comptes'] as $c) {
            $code = $resolution->resoudre($c['sens'] === SensMontantCompte::RECETTE->value ? 'R' : 'D', $c['compte'])['ligne'] ?? 'Hors SROT';
            $cle = $c['sens'].'|'.$code.'|'.$c['mois'];
            $lignes[$cle] ??= ['sens' => $c['sens'], 'ligne_srot' => $code, 'mois' => $c['mois'], 'chaine' => '0.00', 'dsi' => '0.00'];
            $lignes[$cle]['chaine'] = bcadd($lignes[$cle]['chaine'], $c['chaine'] ?? '0', 2);
            $lignes[$cle]['dsi'] = bcadd($lignes[$cle]['dsi'], $c['dsi'] ?? '0', 2);
        }

        return [
            'lignes' => array_values(array_map(static fn (array $l): array => $l + ['ecart' => bcsub($l['chaine'], $l['dsi'], 2)], $lignes)),
            // Comptes en accord : comptés, pas listés.
            'comptes' => array_values(array_filter($comparaison['comptes'], static fn (array $c): bool => bccomp($c['ecart'], '0', 2) !== 0)),
            'comptes_identiques' => count(array_filter($comparaison['comptes'], static fn (array $c): bool => bccomp($c['ecart'], '0', 2) === 0)),
            'categories' => $comparaison['categories'],
            'message' => null,
        ] + $base;
    }

    /**
     * @return array<string, mixed>
     */
    public function reglages(): array
    {
        return ['source_montants' => $this->source(), 'sources' => self::options(self::SOURCES)];
    }

    // ------------------------------------------------------------------ écriture

    /**
     * @param array<string, mixed> $donnees
     *
     * @return array<string, mixed>
     */
    public function enregistrerReglages(array $donnees): array
    {
        $source = strtoupper(trim((string) ($donnees['source_montants'] ?? '')));
        if (!isset(self::SOURCES[$source])) {
            throw DonneesInvalidesException::pourChamps(['source_montants' => 'Choisissez la source des montants.']);
        }
        $avant = $this->source();
        $this->repository->enregistrerParametre(ParametreCorrespondant::SOURCE, $source);
        $this->journalAuditService->enregistrer('MODIFIER', 'correspondants_reglages', 'source_montants', $this->acteur(), ['source_montants' => $avant], ['source_montants' => $source]);

        return $this->reglages();
    }

    /**
     * Lit les mois manquants et le mois affiché, puis calcule les statuts et reporte dans la SROT. Chaque
     * mois est enregistré dès qu'il est lu : une extraction interrompue reprend où elle s'est arrêtée.
     *
     * @return array<string, mixed>
     */
    public function extraire(PlageDates $plage): array
    {
        $demande = new \DateTimeImmutable();
        $verrou = $this->verrous->createLock(self::VERROU, 7200.0);
        $attendue = ExtractionConcurrente::prendre($verrou);

        try {
            $execution = $this->execution($plage);
            if ($attendue && $this->moisDejaLu($plage) && ExtractionConcurrente::vientDEtreFaite($execution?->getExtraitLe(), $demande)) {
                return $this->synthese($plage);
            }
            $annee = self::annee($plage);
            $source = $this->source();
            if (self::mois($plage) <= ($execution?->getMoisCloture() ?? 0)) {
                throw new DonneesInvalidesException('Ce mois est clôturé : il ne peut plus être relancé.');
            }
            // Avant tout changement en base : référentiel vide ou fichier absent.
            $dsi = $source === Execution::DSI ? $this->lireDsi($annee, self::mois($plage)) : null;
            $selection = $source === Execution::ORACLE ? $this->comptesAExtraire() : [];

            $execution ??= new Execution($annee, $source);
            $execution->changerSource($source);
            $this->repository->enregistrer($execution);
            $lus = [];
            foreach (Calcul::moisALire($execution->getMoisLus(), $execution->getMoisCloture(), $plage->fin) as $mois => $jusquau) {
                $this->annulation->verifier();
                $montants = $dsi !== null ? ($dsi[$mois] ?? []) : $this->lireOracle($annee, $mois, $jusquau, $selection);
                $this->repository->remplacerMois((int) $execution->getId(), $mois, $montants);
                $execution->marquerLu($mois, $jusquau, $this->nomActeur(), new \DateTimeImmutable());
                $this->repository->enregistrer($execution);
                $lus[$mois] = count($montants);
            }

            $avant = $this->repository->montantsFleches($annee, [self::SOURCE_FLECHAGE, ...self::SOURCES_REMPLACEES]);
            $this->recalculer($execution);
            $this->completerLibelles($execution);
            $bilan = [
                'source' => $source,
                'mois_lus' => array_keys($lus),
                'operations' => array_sum($lus),
                'ecarts_srot' => self::ecarts($avant, $this->repository->montantsFleches($annee, [self::SOURCE_FLECHAGE])),
            ];
            $this->journaliser('EXTRAIRE', $execution, null, $bilan);

            return $this->synthese($plage) + ['extraction' => $bilan];
        } finally {
            $verrou->release();
        }
    }

    /**
     * Clôture jusqu'au mois affiché. Refusée tant qu'un montant reste à classer ou que le calcul n'est
     * plus à jour ; un double suivi demande la confirmation du chef SOF.
     *
     * @param array<string, mixed> $donnees double_comptage_verifie
     *
     * @return array<string, mixed>
     */
    public function cloturer(PlageDates $plage, array $donnees): array
    {
        $execution = $this->executionExigee($plage);
        $mois = self::mois($plage);
        $manquants = array_diff(range(1, $mois), array_map('intval', array_keys($execution->getMoisLus())));
        $aClasser = array_filter(
            $this->repository->aClasser((int) $execution->getId(), $mois),
            static fn (array $l): bool => bccomp((string) $l['recettes'], '0', 2) !== 0 || bccomp((string) $l['depenses'], '0', 2) !== 0,
        );
        $doubles = $this->doublesSuivis($execution, $mois);
        $refus = match (true) {
            $plage->finIso() !== $plage->fin->modify('last day of this month')->format('Y-m-d') => 'choisissez une période qui finit le dernier jour d’un mois',
            $mois <= $execution->getMoisCloture() => 'ce mois est déjà clôturé',
            $manquants !== [] || ($execution->luJusquau($mois) ?? '') < $plage->finIso() => 'des mois ne sont pas entièrement extraits, relancez l’extraction',
            $this->aRecalculer($execution) => 'le référentiel a changé depuis le dernier calcul, recalculez d’abord',
            $aClasser !== [] => sprintf('%d compte(s) restent à classer', count($aClasser)),
            $doubles !== [] && ($donnees['double_comptage_verifie'] ?? false) !== true => sprintf(
                'confirmez que vous avez vérifié qu’il n’y a pas de double comptage (%s)',
                implode(', ', array_column($doubles, 'compte')),
            ),
            default => null,
        };
        if ($refus !== null) {
            throw new DonneesInvalidesException('Clôture impossible : '.$refus.'.');
        }
        $avant = ['mois_cloture' => $execution->getMoisCloture()];
        $execution->cloturer($mois, $this->nomActeur(), new \DateTimeImmutable());
        $this->repository->enregistrer($execution);
        $this->journaliser('CLOTURER', $execution, $avant, ['mois_cloture' => $mois, 'double_comptage_verifie' => array_column($doubles, 'compte')]);

        return $this->synthese($plage);
    }

    /**
     * Décisions du chef SOF, chacune journalisée :
     *  - ecarter (ids, motif) et annuler (ids) ;
     *  - classer (compte, categorie) : le compte s'ajoute au référentiel ;
     *  - categorie_dsi (compte, categorie) : le compte prend la catégorie du fichier DSI ;
     *  - recalculer : sans relire Oracle.
     *
     * @param array<string, mixed> $donnees
     *
     * @return array{nombre: int, message: string}
     */
    public function decider(PlageDates $plage, array $donnees): array
    {
        $execution = $this->executionExigee($plage);
        $action = trim((string) ($donnees['action'] ?? ''));
        $message = match ($action) {
            'recalculer' => [0, 'Calcul refait.'],
            'classer', 'categorie_dsi' => [1, $this->classer($execution, $donnees, $action === 'categorie_dsi')],
            'ecarter', 'annuler' => $this->ecarter($execution, $donnees, $action === 'ecarter'),
            default => throw new DonneesInvalidesException('Action inconnue.'),
        };
        $this->recalculer($execution);
        if ($action === 'recalculer') {
            $this->journaliser('RECALCULER', $execution, null, []);
        }

        return ['nombre' => $message[0], 'message' => $message[1]];
    }

    // ------------------------------------------------------------------ extraction

    /** Le mois affiché est déjà lu, jusqu'à la date affichée. */
    public function moisDejaLu(PlageDates $plage): bool
    {
        return ($this->execution($plage)?->luJusquau(self::mois($plage)) ?? '') >= $plage->finIso();
    }

    /**
     * Comptes et racines à lire : comptes actifs, racines qui incluent leurs sous-comptes, racines
     * surveillées.
     *
     * @return array{comptes: list<string>, prefixes: list<string>}
     */
    private function comptesAExtraire(): array
    {
        $referentiel = $this->referentiel();
        $prefixes = [];
        foreach ($referentiel['racines'] as $r) {
            if ($r['actif']) {
                $prefixes[] = $r['racine'].'-';
            }
        }
        $comptes = [];
        foreach ($referentiel['comptes'] as $c) {
            if ($c['actif']) {
                $c['inclut'] ? $prefixes[] = $c['compte'] : $comptes[] = $c['compte'];
            }
        }
        $prefixes = array_values(array_unique($prefixes));
        // Un compte couvert par une racine est déjà lu avec elle.
        $comptes = array_values(array_filter($comptes, static function (string $c) use ($prefixes): bool {
            foreach ($prefixes as $p) {
                if (str_starts_with($c, $p)) {
                    return false;
                }
            }

            return true;
        }));
        if ($comptes === [] && $prefixes === []) {
            throw new DonneesInvalidesException('Aucun compte actif dans le référentiel Correspondants : rien à extraire.');
        }

        return ['comptes' => $comptes, 'prefixes' => $prefixes];
    }

    /**
     * @param array{comptes: list<string>, prefixes: list<string>} $selection
     *
     * @return list<MontantLu>
     */
    private function lireOracle(int $annee, int $mois, string $jusquau, array $selection): array
    {
        try {
            $lignes = $this->scriptPoolSof->extraireCorrespondantsMontants(
                sprintf('01/%02d/%04d', $mois, $annee),
                (new \DateTimeImmutable($jusquau))->format('d/m/Y'),
                $selection['comptes'],
                $selection['prefixes'],
            );
        } catch (\Throwable $e) {
            throw new LectureOracleException(sprintf('Extraction des correspondants de %s impossible : %s', self::MOIS[$mois - 1], $e->getMessage()));
        }

        return array_map(static fn (array $l): array => [
            'sens' => SensMontantCompte::from((string) $l['sens'])->value,
            'compte' => trim((string) $l['compte']),
            'montant' => bcadd(str_replace(',', '.', (string) $l['montant']), '0', 2),
            'nb_lignes' => (int) $l['nb_lignes'],
            'libelle' => null,
        ], $lignes);
    }

    /**
     * Fichier DSI importé, par mois.
     *
     * @return array<int, list<MontantLu>>
     */
    private function lireDsi(int $annee, int $mois): array
    {
        $out = [];
        foreach ($this->repository->montantsDsi($annee, $mois) as $m) {
            // Ligne sans compte : signalée par l'import, impossible à rattacher.
            if ($m['compte'] !== '') {
                $out[$m['mois']][] = ['sens' => $m['sens'], 'compte' => $m['compte'], 'montant' => $m['montant'], 'nb_lignes' => 0, 'libelle' => $m['libelle']];
            }
        }
        if ($out === []) {
            throw new DonneesInvalidesException('Aucun fichier DSI importé pour cet exercice : déposez-le dans Imports › Correspondants (DSI), ou choisissez Oracle dans les réglages.');
        }

        return $out;
    }

    /** Libellé Oracle des comptes à classer ; sans lui, le compte reste à classer sous son numéro. */
    private function completerLibelles(Execution $execution): void
    {
        $comptes = $execution->getSource() === Execution::ORACLE ? $this->repository->comptesSansLibelle((int) $execution->getId()) : [];
        if ($comptes === []) {
            return;
        }
        try {
            $this->repository->ecrireLibelles((int) $execution->getId(), $this->scriptPoolSof->libellesComptes($comptes));
        } catch (\Throwable) {
            // Facultatif : une panne Oracle ici ne perd pas l'extraction déjà enregistrée.
        }
    }

    // ------------------------------------------------------------------ calcul et report

    private function recalculer(Execution $execution): void
    {
        $id = (int) $execution->getId();
        $resolution = new ResolutionCorrespondant($this->referentiel());
        $ailleurs = $this->referentielRepository->autresReferentiels();
        $resultats = [];
        foreach ($this->repository->pourCalcul($id, $execution->getMoisCloture()) as $m) {
            $r = Calcul::classer(
                $resolution,
                SensMontantCompte::from((string) $m['sens']),
                (string) $m['compte'],
                $m['motif_ecart'] !== null ? (string) $m['motif_ecart'] : null,
                static fn (string $compte): array => ReferentielCorrespondantsRepository::suiviAilleurs($compte, false, $ailleurs),
            );
            if (array_intersect_key($m, $r) != $r) {
                $resultats[(int) $m['id']] = $r;
            }
        }
        $this->repository->ecrireCalcul($resultats);
        $execution->marquerCalculee($this->empreinte());
        $this->repository->enregistrer($execution);
        $this->reporterSrot($execution);
    }

    /** Une ligne fléchée par sens, ligne SROT et mois ouvert dans GESPOF. */
    private function reporterSrot(Execution $execution): void
    {
        $annee = $execution->getExerciceAnnee();
        $periodes = $this->repository->periodesParMois($annee);
        $totaux = [];
        foreach ($this->repository->parMois((int) $execution->getId(), 12) as $m) {
            if ($m['statut'] === Montant::RETENU && $m['ligne_srot'] !== null && isset($periodes[$m['mois']])) {
                $cle = $m['sens'].'|'.$m['ligne_srot'].'|'.$m['mois'];
                $totaux[$cle] ??= ['sens' => $m['sens'], 'rubrique_code' => $m['ligne_srot'], 'mois' => $m['mois'], 'periode_id' => $periodes[$m['mois']], 'montant' => '0.00'];
                $totaux[$cle]['montant'] = bcadd($totaux[$cle]['montant'], $m['montant'], 2);
            }
        }
        $this->repository->remplacerFlechage(
            $annee,
            self::SOURCE_FLECHAGE,
            [self::SOURCE_FLECHAGE, ...self::SOURCES_REMPLACEES],
            array_values(array_filter($totaux, static fn (array $l): bool => bccomp($l['montant'], '0', 2) !== 0)),
        );
        $this->rdModelCumulService->recalculerAuto($annee);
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
        $montants = $ids !== [] ? $this->repository->lire((int) $execution->getId(), $ids) : [];
        if ($montants === [] || count($montants) !== count($ids)) {
            throw new DonneesInvalidesException($ids === [] ? 'Sélectionnez au moins un montant.' : 'Montant introuvable pour cet exercice.');
        }
        foreach ($montants as $m) {
            if ((int) $m['mois'] <= $execution->getMoisCloture()) {
                throw new DonneesInvalidesException(sprintf('Le mois de %s est clôturé : ses montants ne se modifient plus.', self::MOIS[(int) $m['mois'] - 1]));
            }
        }
        $motif = trim((string) ($donnees['motif'] ?? ''));
        if ($ecarter && ($motif === '' || mb_strlen($motif) > 500)) {
            throw DonneesInvalidesException::pourChamps(['motif' => $motif === '' ? 'Le motif est obligatoire pour écarter un montant.' : 'Le motif ne doit pas dépasser 500 caractères.']);
        }
        $this->repository->ecrireDecision((int) $execution->getId(), $ids, $ecarter ? $motif : null, $ecarter ? $this->nomActeur() : null, new \DateTimeImmutable());
        foreach ($montants as $m) {
            $this->journalAuditService->enregistrer(
                $ecarter ? 'ECARTER' : 'ANNULER_DECISION',
                'correspondant_montant',
                implode('|', [$m['sens'], $m['compte'], $execution->getExerciceAnnee(), $m['mois']]),
                $this->acteur(),
                ['statut' => $m['statut'], 'motif' => $m['motif_ecart']],
                ['motif' => $ecarter ? $motif : null],
            );
        }

        return [count($montants), sprintf($ecarter ? '%d montant(s) écarté(s).' : '%d décision(s) annulée(s).', count($montants))];
    }

    /**
     * @param array<string, mixed> $donnees
     */
    private function classer(Execution $execution, array $donnees, bool $existant): string
    {
        $compte = trim((string) ($donnees['compte'] ?? ''));
        $categorie = (string) ($donnees['categorie'] ?? '');
        if ($existant && $this->referentielRepository->trouver('comptes', $compte) !== null) {
            $this->referentielService->modifier('comptes', $compte, ['categorie' => $categorie]);

            return sprintf('Le compte %s prend la catégorie du fichier DSI.', $compte);
        }
        $libelle = '';
        foreach ($this->repository->aClasser((int) $execution->getId(), 12) as $l) {
            $libelle = (string) $l['compte'] === $compte ? (string) ($l['libelle'] ?? '') : $libelle;
        }
        $this->referentielService->creer('comptes', ['compte' => $compte, 'categorie' => $categorie, 'libelle' => $libelle]);

        return sprintf('Le compte %s est ajouté au référentiel.', $compte);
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
        if ($execution->getSource() === Execution::ORACLE) {
            $ajouter('source_non_confirmee', 'Montants non encore confirmés par la DSI', 'La façon de lire Oracle (sens, disponibilités, mois) reste à comparer avec un fichier DSI.');
        }
        if ($execution->getSource() !== $this->source()) {
            $ajouter('source_changee', 'La source des montants a changé', 'Relancez l’extraction pour lire '.self::SOURCES[$this->source()].'.', bloquante: true);
        }
        if ($this->aRecalculer($execution)) {
            $ajouter('a_recalculer', 'Le référentiel a changé depuis le dernier calcul', 'Recalculez : Oracle n’est pas relu et vos décisions sont conservées.', bloquante: true);
        }
        $aClasser = $this->repository->aClasser((int) $execution->getId(), $mois);
        if ($aClasser !== []) {
            $total = '0.00';
            foreach ($aClasser as $l) {
                $total = bcadd($total, bcadd((string) $l['recettes'], (string) $l['depenses'], 2), 2);
            }
            $ajouter('a_classer', sprintf('%d compte(s) à classer', count($aClasser)), 'Comptes nouveaux sous une racine surveillée : choisissez leur catégorie.', count($aClasser), $total, true);
        }
        foreach ($this->doublesSuivis($execution, $mois) as $d) {
            $ajouter('double_suivi', sprintf('%s est aussi suivi dans %s', $d['compte'], implode(', ', $d['referentiels'])), 'Vérifiez qu’il n’est pas compté deux fois. Pour l’exclure ici, mettez-le « Hors SROT » dans le référentiel.', 1, $d['montant']);
        }
        $absents = array_diff(array_map('intval', array_keys($execution->getMoisLus())), array_keys($this->repository->periodesParMois($execution->getExerciceAnnee())));
        if ($absents !== []) {
            $ajouter('mois_absents', 'Mois non ouverts dans GESPOF', sprintf('Leurs montants ne sont pas reportés dans la SROT : %s.', implode(', ', array_map(static fn (int $m): string => self::MOIS[$m - 1], $absents))), count($absents));
        }

        return $alertes;
    }

    /**
     * Comptes retenus ici et présents dans un autre référentiel.
     *
     * @return list<array{compte: string, referentiels: list<string>, montant: string}>
     */
    private function doublesSuivis(Execution $execution, int $mois): array
    {
        $ailleurs = $this->referentielRepository->autresReferentiels();
        $out = [];
        foreach ($this->repository->comptesRetenus((int) $execution->getId(), $mois) as $compte => $montant) {
            $noms = ReferentielCorrespondantsRepository::suiviAilleurs((string) $compte, false, $ailleurs);
            if ($noms !== []) {
                $out[] = ['compte' => (string) $compte, 'referentiels' => $noms, 'montant' => bcadd($montant, '0', 2)];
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
        return md5(json_encode([$this->referentiel(), $this->referentielRepository->autresReferentiels()], \JSON_THROW_ON_ERROR));
    }

    // ------------------------------------------------------------------ outils

    /**
     * Lignes SROT qu'une catégorie ou un compte du référentiel alimente en dépenses.
     *
     * @return array<string, true>
     */
    private function lignesUtilisees(): array
    {
        $referentiel = $this->referentiel();
        $codes = array_filter([...array_column($referentiel['categories'], 'D'), ...array_column($referentiel['comptes'], 'D')]);

        return array_fill_keys(array_map('strval', $codes), true);
    }

    /**
     * @return array<string, mixed>
     */
    private function referentiel(): array
    {
        return $this->referentielRepository->referentielComplet();
    }

    private function source(): string
    {
        $source = $this->repository->parametre(ParametreCorrespondant::SOURCE, Execution::ORACLE);

        return isset(self::SOURCES[$source]) ? $source : Execution::ORACLE;
    }

    /**
     * @param array{mois: list<string>, total: string} $ligne
     */
    private static function ajouter(array &$ligne, int $mois, string $montant): void
    {
        $ligne['mois'][$mois - 1] = bcadd($ligne['mois'][$mois - 1], $montant, 2);
        $ligne['total'] = bcadd($ligne['total'], $montant, 2);
    }

    /**
     * Ce que le remplacement de l'ancien calcul a changé, ligne par ligne.
     *
     * @param array<string, string> $avant « sens|code|mois » → montant
     * @param array<string, string> $apres
     *
     * @return list<array{sens: string, code: string, mois: int, avant: string, apres: string}>
     */
    private static function ecarts(array $avant, array $apres): array
    {
        if ($avant === []) {
            return [];
        }
        $out = [];
        foreach (array_unique([...array_keys($avant), ...array_keys($apres)]) as $cle) {
            if (bccomp($avant[$cle] ?? '0', $apres[$cle] ?? '0', 2) !== 0) {
                [$sens, $code, $mois] = explode('|', $cle);
                $out[] = ['sens' => $sens, 'code' => $code, 'mois' => (int) $mois, 'avant' => bcadd($avant[$cle] ?? '0', '0', 2), 'apres' => bcadd($apres[$cle] ?? '0', '0', 2)];
            }
        }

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
            'source_libelle' => self::SOURCES[$e->getSource()] ?? $e->getSource(),
            'mois_lus' => array_map(
                static fn (int|string $m, string $jusquau): array => ['mois' => (int) $m, 'jusquau' => $jusquau],
                array_keys($e->getMoisLus()),
                array_values($e->getMoisLus()),
            ),
            // Le mois affiché manque : la page propose ou lance son extraction.
            'mois_affiche_lu' => ($e->luJusquau(self::mois($plage)) ?? '') >= $plage->finIso(),
            'mois_cloture' => $e->getMoisCloture(),
            'extrait_le' => $e->getExtraitLe()?->format('c'),
            'extrait_par' => $e->getExtraitPar(),
            'cloture_le' => $e->getClotureLe()?->format('c'),
            'cloture_par' => $e->getCloturePar(),
        ];
    }

    /**
     * @param array<string, mixed> $l
     *
     * @return array<string, mixed>
     */
    private function serialiserMontant(array $l, Execution $execution): array
    {
        $lettre = $l['sens'] === SensMontantCompte::RECETTE->value ? Lignes::RECETTES : Lignes::DEPENSES;
        $code = $l['ligne_srot'] !== null ? (string) $l['ligne_srot'] : null;

        return [
            'id' => (int) $l['id'],
            'sens' => (string) $l['sens'],
            'compte' => (string) $l['compte'],
            'libelle' => (string) ($l['libelle_affiche'] ?? ''),
            'categorie' => $l['categorie'] !== null ? (string) $l['categorie'] : null,
            'mois' => (int) $l['mois'],
            'montant' => bcadd((string) $l['montant'], '0', 2),
            'nb_lignes' => (int) $l['nb_lignes'],
            'ligne_srot' => $code !== null ? ['code' => $code, 'libelle' => Lignes::libelles($lettre)[$code] ?? ''] : null,
            'statut' => ['code' => (string) $l['statut'], 'libelle' => Montant::STATUTS[(string) $l['statut']] ?? (string) $l['statut']],
            'explication' => $l['explication'] !== null ? (string) $l['explication'] : null,
            'motif_ecart' => $l['motif_ecart'] !== null ? (string) $l['motif_ecart'] : null,
            'decide_par' => $l['decide_par'] !== null ? (string) $l['decide_par'] : null,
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

    private static function sens(string $valeur): SensMontantCompte
    {
        return SensMontantCompte::tryFrom(strtoupper(trim($valeur))) ?? throw new DonneesInvalidesException('Le sens est RECETTE ou DEPENSE.');
    }

    private function execution(PlageDates $plage): ?Execution
    {
        return $this->repository->trouverExecution(self::annee($plage));
    }

    private function executionExigee(PlageDates $plage): Execution
    {
        return $this->execution($plage) ?? throw new DonneesInvalidesException('Aucune extraction pour cet exercice. Lancez « Extraire ».');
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
        $this->journalAuditService->enregistrer($action, 'correspondants_execution', (string) $execution->getExerciceAnnee(), $this->acteur(), $avant, $apres);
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
