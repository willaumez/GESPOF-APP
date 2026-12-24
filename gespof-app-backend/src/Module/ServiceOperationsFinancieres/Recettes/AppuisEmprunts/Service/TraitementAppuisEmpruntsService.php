<?php

declare(strict_types=1);

namespace App\Module\ServiceOperationsFinancieres\Recettes\AppuisEmprunts\Service;

use App\Module\ServiceOperationsFinancieres\Commun\Audit\JournalAuditService;
use App\Module\ServiceOperationsFinancieres\Commun\Support\PlageDates;
use App\Module\ServiceOperationsFinancieres\Depenses\Service\DepensesManuellesService;
use App\Module\ServiceOperationsFinancieres\Depenses\Support\ImputationsModele;
use App\Module\ServiceOperationsFinancieres\Entite\Recette\ExecutionAppuiEmprunt as Execution;
use App\Module\ServiceOperationsFinancieres\Entite\Recette\OperationAppuiEmprunt as Operation;
use App\Module\ServiceOperationsFinancieres\Entite\Referentiel\LigneAppuiEmprunt;
use App\Module\ServiceOperationsFinancieres\Enum\SensMontantCompte;
use App\Module\ServiceOperationsFinancieres\Imports\Extraction\Support\ExtractionRegistry;
use App\Module\ServiceOperationsFinancieres\Imports\Service\DepotExcelTemporaireService;
use App\Module\ServiceOperationsFinancieres\Recettes\AppuisEmprunts\Repository\TraitementAppuisEmpruntsRepository;
use App\Module\ServiceOperationsFinancieres\Recettes\AppuisEmprunts\Support\TraitementAppuisEmpruntsCalcul as Calcul;
use App\Module\ServiceOperationsFinancieres\Referentiels\Repository\ReferentielAppuisEmpruntsRepository as Referentiel;
use App\Module\ServiceOperationsFinancieres\Srot\Service\RdModelCumulService;
use App\Module\ServiceOperationsFinancieres\Srot\Support\SensRubrique;
use App\Shared\Entite\Utilisateur;
use App\Shared\Exception\DonneesInvalidesException;
use Symfony\Bundle\SecurityBundle\Security;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\Lock\LockFactory;

/**
 * Chaîne Appuis, avances et emprunts (lignes SROT 83 à 89) : une exécution par exercice. Pas d'Oracle :
 * les montants viennent des états des services.
 *
 *  1. sources du mois : chaque ligne active est « Reçu » (état déposé ou grille saisie pour une ligne
 *     calculée, au moins une opération pour une ligne saisie), « Néant confirmé » ou « Manquant » ;
 *  2. montant du mois : valeur du CodeM des dépenses manuelles (ligne calculée) ou somme des
 *     opérations (ligne saisie) ;
 *  3. report SROT par ligne et par mois, source `appuis_emprunts` ; l'avance BEAC n'est pas reportée ;
 *  4. clôture : chaque ligne est « Reçu » ou « Néant confirmé », la conservation est juste ; les mois
 *     clôturés ne changent plus.
 */
final class TraitementAppuisEmpruntsService
{
    /** Source des lignes fléchées (nom repris de l'ancien report). */
    public const SOURCE_FLECHAGE = 'appuis_emprunts';

    /** Référence des opérations reprises de la saisie « Dépenses manuelles ». */
    public const REFERENCE_REPRISE = 'Repris de la saisie Dépenses manuelles';

    public const PAR_PAGE_AUTORISES = [10, 25, 50, 100];
    private const PAR_PAGE_DEFAUT = 25;

    private const VERROU = 'sof_appuis_emprunts_traitement';
    private const MOIS = ['janvier', 'février', 'mars', 'avril', 'mai', 'juin', 'juillet', 'août', 'septembre', 'octobre', 'novembre', 'décembre'];

    public function __construct(
        private readonly TraitementAppuisEmpruntsRepository $repository,
        private readonly Referentiel $referentiel,
        private readonly DepensesManuellesService $depensesManuelles,
        private readonly DepotExcelTemporaireService $depots,
        private readonly ExtractionRegistry $extractions,
        private readonly RdModelCumulService $rdModelCumulService,
        private readonly JournalAuditService $journalAuditService,
        private readonly Security $security,
        #[Autowire(service: 'sof.lock.factory')]
        private readonly LockFactory $verrous,
    ) {
    }

    // ------------------------------------------------------------------ lecture

    /**
     * Le mois de la topbar : sources, montants par ligne SROT, total 82, conservation, alertes, clôture.
     *
     * @return array<string, mixed>
     */
    public function synthese(PlageDates $plage): array
    {
        $annee = self::annee($plage);
        $mois = self::mois($plage);
        $etat = $this->etat($annee);
        $execution = $etat['execution'];
        $fige = $execution?->getMoisCloture() ?? 0;

        $sources = [];
        $lignesSrot = [];
        $total = '0.00';
        foreach ($etat['lignes'] as $l) {
            $cellule = $l['mois'][$mois];
            $sources[] = $this->serialiserSource($l, $cellule, $mois);
            if ($l['ligne']['ligne_srot'] !== null) {
                $lignesSrot[] = $l['ligne']['ligne_srot'] + ['libelle_agent' => $l['ligne']['libelle_agent'], 'alimentation' => $l['ligne']['alimentation'], 'montant' => $cellule['montant']];
                $total = bcadd($total, $cellule['montant'], 2);
            }
        }
        $conservation = Calcul::conservation($etat['attendu'], $this->repository->flecheParMois($annee, self::SOURCE_FLECHAGE), $mois);
        $alertes = $this->alertes($etat, $mois, $conservation);
        $refus = $this->refusCloture($etat, $plage, $conservation);

        return [
            'exercice' => $annee,
            'mois' => $mois,
            'libelle_mois' => self::MOIS[$mois - 1],
            'execution' => $execution === null ? null : [
                'calcule_le' => $execution->getCalculeLe()?->format(\DATE_ATOM),
                'calcule_par' => $execution->getCalculePar(),
                'reprise_le' => $execution->getRepriseLe()?->format(\DATE_ATOM),
                'mois_cloture' => $fige,
                'cloture_le' => $execution->getClotureLe()?->format(\DATE_ATOM),
                'cloture_par' => $execution->getCloturePar(),
            ],
            'mois_clos' => $mois <= $fige,
            'a_calculer' => $etat['a_calculer'],
            'sources' => $sources,
            'compteurs' => array_count_values(array_column($sources, 'statut')) + [Calcul::RECU => 0, Calcul::NEANT => 0, Calcul::MANQUANT => 0],
            'lignes_srot' => $lignesSrot,
            'total' => $total,
            'conservation' => ['ok' => $conservation['ok'], 'mois' => $conservation['mois'][$mois - 1] ?? null],
            'alertes' => $alertes,
            'cloture' => ['possible' => $refus === [], 'motifs' => $refus],
        ];
    }

    /**
     * Opérations saisies (mois de la topbar par défaut ; « tous » : tout l'exercice), paginées.
     *
     * @param array<string, mixed> $requete mois, ligne, tri, ordre, page, par_page
     *
     * @return array<string, mixed>
     */
    public function operations(PlageDates $plage, array $requete): array
    {
        $annee = self::annee($plage);
        $mois = ($requete['mois'] ?? null) === 'tous' ? null : (filter_var($requete['mois'] ?? null, FILTER_VALIDATE_INT) ?: self::mois($plage));
        $ligne = filter_var($requete['ligne'] ?? null, FILTER_VALIDATE_INT) ?: null;
        $tri = (string) ($requete['tri'] ?? 'date');
        $ordre = (TraitementAppuisEmpruntsRepository::TRIS[$tri] ?? TraitementAppuisEmpruntsRepository::TRIS['date']).(($requete['ordre'] ?? 'asc') === 'desc' ? ' DESC' : ' ASC');
        $parPage = filter_var($requete['par_page'] ?? null, FILTER_VALIDATE_INT);
        $parPage = in_array($parPage, self::PAR_PAGE_AUTORISES, true) ? $parPage : self::PAR_PAGE_DEFAUT;
        $resultat = $this->repository->operations($annee, ['mois' => $mois, 'ligne' => $ligne], $ordre, max(1, (int) ($requete['page'] ?? 1)), $parPage);
        $fige = $this->repository->trouverExecution($annee)?->getMoisCloture() ?? 0;

        return [
            'items' => array_map(fn (array $o): array => $this->serialiserOperation($o, $fige), $resultat['items']),
            'total' => $resultat['total'],
            'montant' => $resultat['montant'],
            'page' => $resultat['page'],
            'par_page' => $parPage,
            'pages' => max(1, (int) ceil($resultat['total'] / $parPage)),
            'mois' => $mois,
        ];
    }

    /**
     * Tableau au format de la feuille « Avance Appuis et Emprunts » du RD Model : chaque ligne active,
     * 12 mois et total, son remboursement (dépense, pour information), le détail par bailleur, et le
     * total des lignes 83 à 89. En FCFA.
     *
     * @return array<string, mixed>
     */
    public function etatSrot(PlageDates $plage): array
    {
        $annee = self::annee($plage);
        $etat = $this->etat($annee);
        $parBailleur = $this->repository->sommesParBailleur($annee);
        $bailleurs = $this->referentiel->paginer('bailleurs', ['statut' => 'tous', 'par_page' => null])['items'];
        $serie = static fn (array $mois): array => ['mois' => array_values($mois), 'total' => array_reduce($mois, static fn (string $s, string $v): string => bcadd($s, $v, 2), '0.00')];

        $lignes = [];
        $total = array_fill(1, 12, '0.00');
        foreach ($etat['lignes'] as $l) {
            $montants = array_map(static fn (array $c): string => $c['montant'], $l['mois']);
            $remboursement = null;
            if ($l['ligne']['code_m_remboursement'] !== null) {
                $valeurs = $etat['codes'][$l['ligne']['code_m_remboursement']['code']] ?? array_fill(0, 12, '0.00');
                $remboursement = $l['ligne']['code_m_remboursement'] + $serie(array_combine(range(1, 12), array_map(Calcul::absolu(...), $valeurs)));
            }
            $detail = [];
            if ($l['ligne']['detail_bailleur']) {
                foreach ($bailleurs as $b) {
                    $valeurs = [];
                    for ($m = 1; $m <= 12; ++$m) {
                        $valeurs[$m] = $parBailleur[$b['id']][$m] ?? '0.00';
                    }
                    if ($b['actif'] || array_filter($valeurs, static fn (string $v): bool => bccomp($v, '0', 2) !== 0) !== []) {
                        $detail[] = ['code' => $b['code'], 'libelle' => $b['libelle']] + $serie($valeurs);
                    }
                }
            }
            if ($l['ligne']['ligne_srot'] !== null) {
                foreach ($montants as $m => $v) {
                    $total[$m] = bcadd($total[$m], $v, 2);
                }
            }
            $lignes[] = [
                'id' => $l['ligne']['id'],
                'libelle_agent' => $l['ligne']['libelle_agent'],
                'ligne_srot' => $l['ligne']['ligne_srot'],
                'alimentation' => $l['ligne']['alimentation'],
                'code_m' => $l['ligne']['code_m'],
                'remboursement' => $remboursement,
                'bailleurs' => $detail,
            ] + $serie($montants);
        }
        $codesSrot = array_values(array_filter(array_map(static fn (array $l): ?string => $l['ligne']['ligne_srot']['code'] ?? null, $etat['lignes'])));

        return [
            'exercice' => $annee,
            'jusquau' => self::mois($plage),
            'mois_cloture' => $etat['execution']?->getMoisCloture() ?? 0,
            'unite' => 'FCFA',
            'lignes' => $lignes,
            'total' => $serie($total) + ['lignes_srot' => array_values(array_map(
                static fn (array $l): int => $l['ligne']['ligne_srot']['ligne_rd'],
                array_filter($etat['lignes'], static fn (array $l): bool => $l['ligne']['ligne_srot'] !== null),
            ))],
            'srot' => $this->repository->montantsSrot($annee, $codesSrot),
        ];
    }

    /**
     * Composition d'une cellule du tableau : lignes de grille et états déposés (ligne calculée), ou
     * opérations (ligne saisie).
     *
     * @param array<string, mixed> $requete ligne, mois
     *
     * @return array<string, mixed>
     */
    public function detail(PlageDates $plage, array $requete): array
    {
        $annee = self::annee($plage);
        $mois = (int) ($requete['mois'] ?? 0);
        if ($mois < 1 || $mois > 12) {
            throw new DonneesInvalidesException('Choisissez le mois.');
        }
        $etat = $this->etat($annee);
        $l = $etat['lignes'][(int) ($requete['ligne'] ?? 0)] ?? throw new DonneesInvalidesException('Cette ligne est introuvable ou inactive.');
        $ligne = $l['ligne'];
        $cellule = $l['mois'][$mois];
        $calculee = $ligne['alimentation']['code'] === LigneAppuiEmprunt::CALCULEE;

        return [
            'ligne' => ['id' => $ligne['id'], 'libelle_agent' => $ligne['libelle_agent'], 'ligne_srot' => $ligne['ligne_srot'], 'alimentation' => $ligne['alimentation'], 'code_m' => $ligne['code_m']],
            'mois' => $mois,
            'montant' => $cellule['montant'],
            'statut' => ['code' => $cellule['statut'], 'libelle' => Calcul::STATUTS[$cellule['statut']]],
            'fige' => $mois <= ($etat['execution']?->getMoisCloture() ?? 0),
            'composantes' => $calculee && $ligne['code_m'] !== null ? array_map(static fn (array $c): array => [
                'libelle' => $c['libelle'],
                'grille' => $c['grille'],
                'cellule' => $c['cellule'],
                'montant' => $c['mois'][$mois - 1],
            ], $this->depensesManuelles->composantesCodeM($annee, $ligne['code_m']['code'])) : [],
            'depots' => $cellule['depots'],
            'service' => $ligne['service'],
            'operations' => $calculee ? [] : $this->operations($plage, ['mois' => $mois, 'ligne' => $ligne['id'], 'par_page' => 100])['items'],
        ];
    }

    /**
     * Flux nets (émissions − remboursements, pour recouper avec le tableau de bord « Opérations du
     * Trésor »), mois sans source alors que le mois précédent en avait une, contrôle Oracle à venir.
     *
     * @return array<string, mixed>
     */
    public function controles(PlageDates $plage): array
    {
        $annee = self::annee($plage);
        $jusquau = self::mois($plage);
        $etat = $this->etat($annee);
        $somme = static fn (array $v): string => array_reduce($v, static fn (string $s, string $x): string => bcadd($s, $x, 2), '0.00');

        $flux = [];
        $sansSource = [];
        foreach ($etat['lignes'] as $l) {
            $ligne = $l['ligne'];
            if ($ligne['code_m_remboursement'] !== null) {
                $emissions = array_values(array_map(static fn (array $c): string => $c['montant'], $l['mois']));
                $remboursements = array_map(Calcul::absolu(...), $etat['codes'][$ligne['code_m_remboursement']['code']] ?? array_fill(0, 12, '0.00'));
                $net = array_map(static fn (string $e, string $r): string => bcsub($e, $r, 2), $emissions, $remboursements);
                $flux[] = [
                    'id' => $ligne['id'],
                    'libelle_agent' => $ligne['libelle_agent'],
                    'ligne_srot' => $ligne['ligne_srot'],
                    'code_m' => $ligne['code_m'],
                    'code_m_remboursement' => $ligne['code_m_remboursement'],
                    'emissions' => ['mois' => $emissions, 'total' => $somme($emissions)],
                    'remboursements' => ['mois' => $remboursements, 'total' => $somme($remboursements)],
                    'net' => ['mois' => $net, 'total' => $somme($net)],
                ];
            }
            $mois = Calcul::moisSansSource(array_map(static fn (array $c): string => $c['statut'], $l['mois']), $jusquau);
            if ($mois !== []) {
                $sansSource[] = ['id' => $ligne['id'], 'libelle_agent' => $ligne['libelle_agent'], 'ligne_srot' => $ligne['ligne_srot'], 'service' => $ligne['service'], 'mois' => $mois];
            }
        }

        return [
            'exercice' => $annee,
            'jusquau' => $jusquau,
            'unite' => 'FCFA',
            'flux_nets' => $flux,
            'mois_sans_source' => $sansSource,
            'oracle' => [
                'disponible' => false,
                'message' => 'Contrôle état du service ↔ Oracle : à brancher quand les requêtes de découverte auront trouvé les comptes des émissions et des tirages.',
            ],
        ];
    }

    // ------------------------------------------------------------------ actions

    /**
     * Calcule l'exercice et reporte les lignes 83 à 89 dans la SROT. Au premier calcul, reprend les
     * saisies « Dépenses manuelles ». Opérations et confirmations sont gardées.
     *
     * @return array<string, mixed>
     */
    public function calculer(PlageDates $plage): array
    {
        $bilan = $this->calculerExercice(self::annee($plage), true);

        return $this->synthese($plage) + ['calcul' => $bilan];
    }

    /**
     * Clôture jusqu'au mois de la topbar, après un nouveau calcul.
     *
     * @return array<string, mixed>
     */
    public function cloturer(PlageDates $plage): array
    {
        $annee = self::annee($plage);
        $mois = self::mois($plage);
        $this->calculerExercice($annee, false);
        $etat = $this->etat($annee);
        $conservation = Calcul::conservation($etat['attendu'], $this->repository->flecheParMois($annee, self::SOURCE_FLECHAGE), $mois);
        $refus = $this->refusCloture($etat, $plage, $conservation);
        if ($refus !== []) {
            throw new DonneesInvalidesException('Clôture impossible : '.implode(' ; ', $refus).'.');
        }
        $execution = $etat['execution'] ?? throw new DonneesInvalidesException('Calculez d’abord le mois.');
        $avant = ['mois_cloture' => $execution->getMoisCloture()];
        $execution->cloturer($mois, $this->nomActeur(), new \DateTimeImmutable());
        $this->repository->enregistrer($execution);
        $this->journaliser('CLOTURER', 'appuis_execution', (string) $annee, $avant, ['mois_cloture' => $mois]);

        return $this->synthese($plage);
    }

    /**
     * Opération d'une ligne « Saisie » : ligne, date, bailleur (obligatoire si la ligne le demande),
     * référence, montant en FCFA, commentaire.
     *
     * @param array<string, mixed> $donnees
     *
     * @return array{id: int, message: string}
     */
    public function ajouterOperation(PlageDates $plage, array $donnees): array
    {
        $annee = self::annee($plage);
        $valeurs = $this->valeursOperation($annee, $donnees, null);
        $le = new \DateTimeImmutable();
        $id = $this->repository->ajouterOperation($valeurs + [
            'exercice_annee' => $annee,
            'origine' => Operation::SAISIE,
            'cree_par' => $this->nomActeur(),
            'cree_le' => $le->format('Y-m-d H:i:s'),
        ]);
        $this->journaliser('CREER', 'appuis_operation', (string) $id, null, $this->repository->operation($id));
        $this->recalculerSiCalcule($annee);

        return ['id' => $id, 'message' => sprintf('Opération enregistrée pour %s.', self::MOIS[$valeurs['mois'] - 1])];
    }

    /**
     * @param array<string, mixed> $donnees
     *
     * @return array{id: int, message: string}
     */
    public function modifierOperation(PlageDates $plage, int $id, array $donnees): array
    {
        $annee = self::annee($plage);
        $avant = $this->operationModifiable($annee, $id);
        $valeurs = $this->valeursOperation($annee, $donnees, $avant);
        $this->repository->modifierOperation($id, $valeurs + [
            'modifie_par' => $this->nomActeur(),
            'modifie_le' => (new \DateTimeImmutable())->format('Y-m-d H:i:s'),
        ]);
        $this->journaliser('MODIFIER', 'appuis_operation', (string) $id, $avant, $this->repository->operation($id));
        $this->recalculerSiCalcule($annee);

        return ['id' => $id, 'message' => 'Opération modifiée.'];
    }

    /**
     * @return array{id: int, message: string}
     */
    public function supprimerOperation(PlageDates $plage, int $id): array
    {
        $annee = self::annee($plage);
        $avant = $this->operationModifiable($annee, $id);
        $this->repository->supprimerOperation($id);
        $this->journaliser('SUPPRIMER', 'appuis_operation', (string) $id, $avant, null);
        $this->recalculerSiCalcule($annee);

        return ['id' => $id, 'message' => 'Opération supprimée.'];
    }

    /**
     * « Néant confirmé » pour une ligne et un mois (celui de la topbar par défaut), tracé.
     *
     * @param array<string, mixed> $donnees ligne, mois
     *
     * @return array{id: int, message: string}
     */
    public function confirmer(PlageDates $plage, array $donnees): array
    {
        $annee = self::annee($plage);
        $mois = (int) ($donnees['mois'] ?? self::mois($plage));
        $ligne = $this->ligneActive((int) ($donnees['ligne'] ?? 0));
        $this->exigerMoisOuvert($annee, $mois);
        $id = $this->repository->confirmer($ligne['id'], $annee, $mois, $this->nomActeur(), new \DateTimeImmutable());
        $this->journaliser('CONFIRMER_NEANT', 'appuis_confirmation', (string) $id, null, ['ligne' => $ligne['id'], 'exercice' => $annee, 'mois' => $mois]);

        return ['id' => $id, 'message' => sprintf('« Néant » confirmé pour %s, %s.', $ligne['libelle_agent'], self::MOIS[$mois - 1])];
    }

    /**
     * @return array{id: int, message: string}
     */
    public function annulerConfirmation(PlageDates $plage, int $id): array
    {
        $annee = self::annee($plage);
        $confirmation = $this->repository->confirmation($id);
        if ($confirmation === null || (int) $confirmation['exercice_annee'] !== $annee) {
            throw new DonneesInvalidesException('Cette confirmation est introuvable.');
        }
        $this->exigerMoisOuvert($annee, (int) $confirmation['mois']);
        $this->repository->supprimerConfirmation($id);
        $this->journaliser('ANNULER_NEANT', 'appuis_confirmation', (string) $id, $confirmation, null);

        return ['id' => $id, 'message' => 'Confirmation annulée.'];
    }

    // ------------------------------------------------------------------ calcul et report

    /**
     * Montants et statuts de l'exercice, par ligne active et par mois.
     *
     * @return array{
     *   execution: ?Execution,
     *   codes: array<string, list<string>>,
     *   lignes: array<int, array{ligne: array<string, mixed>, mois: array<int, array<string, mixed>>}>,
     *   attendu: array<int, string>,
     *   periodes: array<int, int>,
     *   a_calculer: bool
     * }
     */
    private function etat(int $annee): array
    {
        $execution = $this->repository->trouverExecution($annee);
        $fige = $execution?->getMoisCloture() ?? 0;
        $instantane = $execution?->getInstantane() ?? [];
        $codes = $this->depensesManuelles->montantsParCode($annee);
        $operations = $this->repository->sommesParLigne($annee);
        $confirmations = $this->repository->confirmations($annee);
        $depots = [];

        $lignes = [];
        $attendu = array_fill(1, 12, '0.00');
        $aCalculer = $execution === null;
        foreach ($this->referentiel->toutesLesLignes() as $ligne) {
            if (!$ligne['actif']) {
                continue;
            }
            $calculee = $ligne['alimentation']['code'] === LigneAppuiEmprunt::CALCULEE;
            $preset = $ligne['preset_import'];
            if ($preset !== null && !isset($depots[$preset])) {
                $depots[$preset] = $this->depotsParMois($preset, $annee);
            }
            $mois = [];
            for ($m = 1; $m <= 12; ++$m) {
                $op = $operations[$ligne['id']][$m] ?? null;
                $vif = $calculee
                    ? bcadd($codes[$ligne['code_m']['code'] ?? ''][$m - 1] ?? '0', '0', 2)
                    : ($op['montant'] ?? '0.00');
                $memorise = $instantane[(string) $ligne['id']][(string) $m] ?? null;
                $montant = $m <= $fige && $memorise !== null ? (string) $memorise : $vif;
                if ($m > $fige && bccomp((string) ($memorise ?? '0'), $montant, 2) !== 0) {
                    $aCalculer = true;
                }
                $depotsMois = $preset !== null ? ($depots[$preset][$m] ?? []) : [];
                $mois[$m] = [
                    'montant' => $montant,
                    'statut' => Calcul::statut($calculee, $depotsMois !== [], $montant, $op['nombre'] ?? 0, isset($confirmations[$ligne['id']][$m])),
                    'depots' => $depotsMois,
                    'operations' => $op['nombre'] ?? 0,
                    'derniere_saisie' => $op['derniere'] ?? null,
                    'confirmation' => $confirmations[$ligne['id']][$m] ?? null,
                ];
                if ($ligne['ligne_srot'] !== null) {
                    $attendu[$m] = bcadd($attendu[$m], $montant, 2);
                }
            }
            $lignes[$ligne['id']] = ['ligne' => $ligne, 'mois' => $mois];
        }

        return [
            'execution' => $execution,
            'codes' => $codes,
            'lignes' => $lignes,
            'attendu' => $attendu,
            'periodes' => $this->repository->periodesParMois($annee),
            'a_calculer' => $aCalculer,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function calculerExercice(int $annee, bool $journaliser): array
    {
        $verrou = $this->verrous->createLock(self::VERROU, 600.0);
        $verrou->acquire(true);
        try {
            $execution = $this->repository->trouverExecution($annee) ?? new Execution($annee);
            $this->repository->enregistrer($execution);
            $reprise = $execution->getRepriseLe() === null ? $this->reprendreSaisies($execution) : null;

            $etat = $this->etat($annee);
            $codesSrot = array_values(array_filter(array_map(static fn (array $l): ?string => $l['ligne']['ligne_srot']['code'] ?? null, $etat['lignes'])));
            $avant = $this->repository->montantsSrot($annee, $codesSrot);
            $nonReportes = [];
            $fleches = [];
            $instantane = $execution->getInstantane();
            foreach ($etat['lignes'] as $id => $l) {
                foreach ($l['mois'] as $m => $cellule) {
                    if ($m > $execution->getMoisCloture()) {
                        $instantane[(string) $id][(string) $m] = $cellule['montant'];
                    }
                    $srot = $l['ligne']['ligne_srot'];
                    if ($srot === null || bccomp($cellule['montant'], '0', 2) === 0) {
                        continue;
                    }
                    if (!isset($etat['periodes'][$m])) {
                        $nonReportes[$m] = true;
                        continue;
                    }
                    $fleches[] = [
                        'sens' => SensRubrique::pour($srot['code'], SensMontantCompte::RECETTE)->value,
                        'rubrique_code' => $srot['code'],
                        'mois' => $m,
                        'periode_id' => $etat['periodes'][$m],
                        'montant' => $cellule['montant'],
                    ];
                }
            }
            $this->repository->remplacerFlechage($annee, self::SOURCE_FLECHAGE, $fleches);
            $this->rdModelCumulService->recalculerAuto($annee);
            $execution->marquerCalculee($instantane, $this->nomActeur(), new \DateTimeImmutable());
            $this->repository->enregistrer($execution);

            $bilan = [
                'lignes_flechees' => count($fleches),
                'reprise' => $reprise,
                'mois_sans_periode' => array_keys($nonReportes),
                'ecarts_srot' => self::ecarts($avant, $this->repository->montantsSrot($annee, $codesSrot)),
            ];
            if ($journaliser) {
                $this->journaliser('CALCULER', 'appuis_execution', (string) $annee, null, $bilan);
            }

            return $bilan;
        } finally {
            $verrou->release();
        }
    }

    private function recalculerSiCalcule(int $annee): void
    {
        if ($this->repository->trouverExecution($annee) !== null) {
            $this->calculerExercice($annee, false);
        }
    }

    /**
     * Montants enregistrés dans les lignes Imputations des lignes « Saisie » (65 à 68) et des bailleurs
     * (70 à 75) → opérations datées du dernier jour du mois. Une seule fois par exercice.
     *
     * @return array{operations: int, montant: string, ignorees: int}
     */
    private function reprendreSaisies(Execution $execution): array
    {
        $annee = $execution->getExerciceAnnee();
        $codes = Referentiel::lignesCodeM();
        $cibles = [];
        $detail = null;
        foreach ($this->referentiel->toutesLesLignes() as $l) {
            if (!$l['actif'] || $l['alimentation']['code'] !== LigneAppuiEmprunt::SAISIE) {
                continue;
            }
            $detail ??= $l['detail_bailleur'] ? $l : null;
            $source = $l['code_m'] !== null ? ($codes[$l['code_m']['code']] ?? null) : null;
            if ($source !== null && ImputationsModele::estValeurFournie($source['role'])) {
                $cibles[$source['ligne']] = [$l['id'], null];
            }
        }
        if ($detail !== null) {
            foreach ($this->referentiel->paginer('bailleurs', ['statut' => 'tous', 'par_page' => null])['items'] as $b) {
                if ($b['ligne_imputations'] !== null) {
                    $cibles[$b['ligne_imputations']['ligne']] ??= [$detail['id'], $b['id']];
                }
            }
        }

        $nombre = 0;
        $ignorees = 0;
        $total = '0.00';
        $le = new \DateTimeImmutable();
        foreach ($cibles === [] ? [] : $this->depensesManuelles->saisiesEnregistrees($annee, array_keys($cibles)) as $ligne => $montants) {
            [$ligneId, $bailleurId] = $cibles[$ligne];
            foreach ($montants as $i => $montant) {
                $mois = $i + 1;
                if (bccomp($montant, '0', 2) === 0 || $mois <= $execution->getMoisCloture()) {
                    continue;
                }
                if (bccomp($montant, '0', 2) < 0) {
                    ++$ignorees;
                    continue;
                }
                $this->repository->ajouterOperation([
                    'exercice_annee' => $annee,
                    'mois' => $mois,
                    'ligne_id' => $ligneId,
                    'bailleur_id' => $bailleurId,
                    'date_operation' => Calcul::dernierJour($annee, $mois),
                    'reference' => self::REFERENCE_REPRISE,
                    'montant' => bcadd($montant, '0', 2),
                    'origine' => Operation::REPRISE,
                    'cree_par' => $this->nomActeur(),
                    'cree_le' => $le->format('Y-m-d H:i:s'),
                ]);
                ++$nombre;
                $total = bcadd($total, $montant, 2);
            }
        }
        $execution->marquerReprise($le);
        $this->repository->enregistrer($execution);
        $bilan = ['operations' => $nombre, 'montant' => $total, 'ignorees' => $ignorees];
        $this->journaliser('REPRENDRE_SAISIES', 'appuis_execution', (string) $annee, null, $bilan);

        return $bilan;
    }

    /**
     * Mois couverts par les états déposés pour un import : plage de la topbar au dépôt, sinon sa période.
     *
     * @return array<int, list<array{fichier: string, depose_le: string, page: ?string}>>
     */
    private function depotsParMois(string $preset, int $annee): array
    {
        $page = $this->extractions->trouver($preset)?->pageDepot;
        $out = [];
        foreach ($this->depots->fichiersDeposes($preset) as $d) {
            $mois = Calcul::moisCouverts($d['debut'], $d['fin'], $annee);
            if ($mois === [] && $d['periode_id'] !== null) {
                $periode = $this->repository->moisDePeriode($d['periode_id']);
                $mois = $periode !== null && $periode[0] === $annee ? [$periode[1]] : [];
            }
            foreach ($mois as $m) {
                $out[$m][] = ['fichier' => $d['fichier_nom'], 'depose_le' => $d['depose_le'], 'page' => $page];
            }
        }

        return $out;
    }

    /**
     * @param array<string, mixed> $etat
     * @param array{ok: bool, mois: list<array<string, mixed>>} $conservation
     *
     * @return list<array{genre: string, titre: string, detail: string, bloquante: bool}>
     */
    private function alertes(array $etat, int $mois, array $conservation): array
    {
        $alertes = [];
        $fige = $etat['execution']?->getMoisCloture() ?? 0;
        $manquants = array_values(array_filter($etat['lignes'], static fn (array $l): bool => $l['mois'][$mois]['statut'] === Calcul::MANQUANT));
        if ($manquants !== []) {
            $alertes[] = [
                'genre' => 'MANQUANT',
                'titre' => sprintf('%d source%s manquante%2$s', count($manquants), count($manquants) > 1 ? 's' : ''),
                'detail' => implode(', ', array_map(static fn (array $l): string => $l['ligne']['libelle_agent'], $manquants)).' : importer l’état, saisir les opérations, ou confirmer « néant ».',
                'bloquante' => true,
            ];
        }
        foreach ($etat['lignes'] as $l) {
            $sans = array_filter(
                Calcul::moisSansSource(array_map(static fn (array $c): string => $c['statut'], $l['mois']), $mois),
                static fn (int $m): bool => $m > $fige,
            );
            if ($sans !== []) {
                $alertes[] = [
                    'genre' => 'SANS_SOURCE',
                    'titre' => sprintf('%s : pas de source alors que le mois précédent en avait une', $l['ligne']['libelle_agent']),
                    'detail' => sprintf('%s. Vérifier auprès du service %s.', implode(', ', array_map(static fn (int $m): string => self::MOIS[$m - 1], $sans)), $l['ligne']['service'] !== '' ? $l['ligne']['service'] : 'fournisseur'),
                    'bloquante' => false,
                ];
            }
        }
        if (!$conservation['ok']) {
            $alertes[] = ['genre' => 'CONSERVATION', 'titre' => 'Conservation fausse', 'detail' => 'Le total fléché dans la SROT diffère de la somme des composantes : recalculez.', 'bloquante' => true];
        }
        if ($etat['a_calculer']) {
            $alertes[] = ['genre' => 'A_CALCULER', 'titre' => 'Calcul à refaire', 'detail' => 'Les états, les grilles ou les opérations ont changé depuis le dernier calcul.', 'bloquante' => false];
        }
        $sansPeriode = [];
        for ($m = 1; $m <= $mois; ++$m) {
            if (!isset($etat['periodes'][$m]) && bccomp($etat['attendu'][$m], '0', 2) !== 0) {
                $sansPeriode[] = self::MOIS[$m - 1];
            }
        }
        if ($sansPeriode !== []) {
            $alertes[] = ['genre' => 'SANS_PERIODE', 'titre' => 'Mois sans période dans GESPOF', 'detail' => implode(', ', $sansPeriode).' : non reporté dans la SROT tant que la période n’existe pas.', 'bloquante' => true];
        }

        return $alertes;
    }

    /**
     * @param array<string, mixed> $etat
     * @param array{ok: bool, mois: list<array<string, mixed>>} $conservation
     *
     * @return list<string>
     */
    private function refusCloture(array $etat, PlageDates $plage, array $conservation): array
    {
        $mois = self::mois($plage);
        $fige = $etat['execution']?->getMoisCloture() ?? 0;
        if ($plage->finIso() !== $plage->fin->modify('last day of this month')->format('Y-m-d')) {
            return ['choisissez une période qui finit le dernier jour d’un mois'];
        }
        if ($mois <= $fige) {
            return ['ce mois est déjà clôturé'];
        }
        $refus = [];
        if ($etat['execution'] === null || $etat['a_calculer']) {
            $refus[] = 'calculez d’abord le mois';
        }
        for ($m = $fige + 1; $m <= $mois; ++$m) {
            $manquants = array_values(array_filter($etat['lignes'], static fn (array $l): bool => $l['mois'][$m]['statut'] === Calcul::MANQUANT));
            if ($manquants !== []) {
                $refus[] = sprintf('%s : %s « Manquant »', self::MOIS[$m - 1], implode(', ', array_map(static fn (array $l): string => $l['ligne']['libelle_agent'], $manquants)));
            }
        }
        if (!$conservation['ok']) {
            $refus[] = 'la conservation est fausse';
        }

        return $refus;
    }

    // ------------------------------------------------------------------ opérations : validation

    /**
     * Colonnes d'une opération validées ; `$avant` : l'opération modifiée (champs absents gardés).
     *
     * @param array<string, mixed>      $d
     * @param array<string, mixed>|null $avant
     *
     * @return array<string, mixed>
     */
    private function valeursOperation(int $annee, array $d, ?array $avant): array
    {
        $erreurs = [];
        $ligne = null;
        $ligneId = array_key_exists('ligne', $d) ? (int) $d['ligne'] : (int) ($avant['ligne_id'] ?? 0);
        foreach ($this->referentiel->toutesLesLignes() as $l) {
            if ($l['id'] === $ligneId && $l['actif'] && $l['alimentation']['code'] === LigneAppuiEmprunt::SAISIE) {
                $ligne = $l;
            }
        }
        if ($ligne === null) {
            $erreurs['ligne'] = 'Choisissez une ligne « Saisie » active du référentiel.';
        }

        $date = array_key_exists('date', $d) ? self::date($d['date']) : ($avant['date_operation'] ?? null);
        $mois = 0;
        if ($date === null) {
            $erreurs['date'] = 'La date est obligatoire (JJ/MM/AAAA).';
        } elseif ((int) substr((string) $date, 0, 4) !== $annee) {
            $erreurs['date'] = sprintf('La date doit être dans l’exercice %d.', $annee);
        } else {
            $mois = (int) substr((string) $date, 5, 2);
            if ($mois <= ($this->repository->trouverExecution($annee)?->getMoisCloture() ?? 0)) {
                $erreurs['date'] = sprintf('Le mois de %s est clôturé : il ne change plus.', self::MOIS[$mois - 1]);
            }
        }

        $bailleurId = $avant !== null && !array_key_exists('bailleur', $d) ? ($avant['bailleur_id'] !== null ? (int) $avant['bailleur_id'] : null) : null;
        $code = array_key_exists('bailleur', $d) ? mb_strtoupper(trim((string) $d['bailleur'])) : null;
        if ($code !== null && $code !== '') {
            $bailleur = $this->referentiel->trouver('bailleurs', $code);
            if ($bailleur === null || !$bailleur['actif']) {
                $erreurs['bailleur'] = 'Choisissez un bailleur actif du référentiel.';
            } else {
                $bailleurId = $bailleur['id'];
            }
        } elseif ($code === '') {
            $bailleurId = null;
        }
        if ($ligne !== null && $ligne['detail_bailleur'] && $bailleurId === null && !isset($erreurs['bailleur'])) {
            $erreurs['bailleur'] = sprintf('Le bailleur est obligatoire pour « %s ».', $ligne['libelle_agent']);
        } elseif ($ligne !== null && !$ligne['detail_bailleur'] && $bailleurId !== null) {
            $erreurs['bailleur'] = sprintf('« %s » ne se détaille pas par bailleur.', $ligne['libelle_agent']);
        }

        $reference = array_key_exists('reference', $d) ? trim((string) $d['reference']) : (string) ($avant['reference'] ?? '');
        if (mb_strlen($reference) > 120) {
            $erreurs['reference'] = 'Ce texte ne doit pas dépasser 120 caractères.';
        }
        $montant = array_key_exists('montant', $d) ? Calcul::montant($d['montant']) : (isset($avant['montant']) ? bcadd((string) $avant['montant'], '0', 2) : null);
        if ($montant === null) {
            $erreurs['montant'] = 'Saisissez le montant en FCFA.';
        } elseif (bccomp($montant, '0', 2) <= 0) {
            $erreurs['montant'] = 'Le montant est positif. Pour un mois sans opération, confirmez « néant ».';
        }
        $commentaire = array_key_exists('commentaire', $d) ? trim((string) $d['commentaire']) : ($avant['commentaire'] ?? null);
        if ($commentaire !== null && mb_strlen($commentaire) > 500) {
            $erreurs['commentaire'] = 'Ce texte ne doit pas dépasser 500 caractères.';
        }
        if ($erreurs !== []) {
            throw DonneesInvalidesException::pourChamps($erreurs);
        }

        return [
            'ligne_id' => $ligneId,
            'mois' => $mois,
            'date_operation' => $date,
            'bailleur_id' => $bailleurId,
            'reference' => $reference,
            'montant' => $montant,
            'commentaire' => $commentaire !== '' ? $commentaire : null,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function operationModifiable(int $annee, int $id): array
    {
        $operation = $this->repository->operation($id);
        if ($operation === null || (int) $operation['exercice_annee'] !== $annee) {
            throw new DonneesInvalidesException('Cette opération est introuvable.');
        }
        $this->exigerMoisOuvert($annee, (int) $operation['mois']);

        return $operation;
    }

    /**
     * @return array<string, mixed>
     */
    private function ligneActive(int $id): array
    {
        foreach ($this->referentiel->toutesLesLignes() as $l) {
            if ($l['id'] === $id && $l['actif']) {
                return $l;
            }
        }

        throw new DonneesInvalidesException('Choisissez une ligne active du référentiel.');
    }

    private function exigerMoisOuvert(int $annee, int $mois): void
    {
        if ($mois < 1 || $mois > 12) {
            throw new DonneesInvalidesException('Choisissez le mois.');
        }
        if ($mois <= ($this->repository->trouverExecution($annee)?->getMoisCloture() ?? 0)) {
            throw new DonneesInvalidesException(sprintf('Le mois de %s est clôturé : il ne change plus.', self::MOIS[$mois - 1]));
        }
    }

    // ------------------------------------------------------------------ sérialisation et outils

    /**
     * @param array{ligne: array<string, mixed>, mois: array<int, array<string, mixed>>} $l
     * @param array<string, mixed>                                                       $cellule
     *
     * @return array<string, mixed>
     */
    private function serialiserSource(array $l, array $cellule, int $mois): array
    {
        $ligne = $l['ligne'];
        $calculee = $ligne['alimentation']['code'] === LigneAppuiEmprunt::CALCULEE;
        $origine = match (true) {
            $cellule['depots'] !== [] => ['genre' => 'IMPORT', 'libelle' => sprintf('État déposé : %s', $cellule['depots'][0]['fichier']), 'date' => $cellule['depots'][0]['depose_le']],
            $calculee && $cellule['statut'] === Calcul::RECU => ['genre' => 'GRILLE', 'libelle' => sprintf('Grille des dépenses manuelles (%s)', $ligne['code_m']['code'] ?? ''), 'date' => null],
            $cellule['operations'] > 0 => ['genre' => 'OPERATIONS', 'libelle' => sprintf('%d opération%s', $cellule['operations'], $cellule['operations'] > 1 ? 's' : ''), 'date' => $cellule['derniere_saisie']],
            $cellule['confirmation'] !== null => ['genre' => 'CONFIRMATION', 'libelle' => sprintf('Confirmé par %s', $cellule['confirmation']['par'] ?? 'l’agent'), 'date' => $cellule['confirmation']['le']],
            default => null,
        };
        $import = $ligne['preset_import'] !== null ? $this->extractions->trouver($ligne['preset_import']) : null;

        return [
            'ligne' => [
                'id' => $ligne['id'],
                'libelle_agent' => $ligne['libelle_agent'],
                'ligne_srot' => $ligne['ligne_srot'],
                'alimentation' => $ligne['alimentation'],
                'code_m' => $ligne['code_m'],
                'detail_bailleur' => $ligne['detail_bailleur'],
                'service' => $ligne['service'],
                'import' => $import === null ? null : [
                    'code' => $import->code,
                    'libelle' => $import->libelle,
                    'page' => $import->pageDepot,
                    // Grille des dépenses manuelles où se saisit le montant (l'état déposé ne la remplit pas).
                    'grille' => $import->alimente === null ? null : ['libelle' => $import->alimente['libelle'], 'page' => $import->alimente['route']],
                ],
            ],
            'mois' => $mois,
            'statut' => $cellule['statut'],
            'libelle_statut' => Calcul::STATUTS[$cellule['statut']],
            'origine' => $origine,
            'montant' => $cellule['montant'],
            'confirmation' => $cellule['confirmation'],
        ];
    }

    /**
     * @param array<string, mixed> $o
     *
     * @return array<string, mixed>
     */
    private function serialiserOperation(array $o, int $fige): array
    {
        return [
            'id' => (int) $o['id'],
            'date' => (string) $o['date_operation'],
            'mois' => (int) $o['mois'],
            'ligne' => [
                'id' => (int) $o['ligne_id'],
                'libelle_agent' => (string) $o['libelle_agent'],
                'ligne_srot' => $o['ligne_rd'] !== null ? ['ligne_rd' => (int) $o['ligne_rd'], 'code' => (string) $o['code_srot']] : null,
            ],
            'bailleur' => $o['bailleur_code'] !== null ? ['code' => (string) $o['bailleur_code'], 'libelle' => (string) $o['bailleur_libelle']] : null,
            'reference' => (string) $o['reference'],
            'montant' => bcadd((string) $o['montant'], '0', 2),
            'commentaire' => $o['commentaire'],
            'origine' => ['code' => (string) $o['origine'], 'libelle' => $o['origine'] === Operation::REPRISE ? 'Reprise' : 'Saisie'],
            'auteur' => $o['modifie_par'] ?? $o['cree_par'],
            'modifiable' => (int) $o['mois'] > $fige,
        ];
    }

    /**
     * Écarts du report : « code|mois » → avant, après (seulement ceux qui changent).
     *
     * @param array<string, string> $avant
     * @param array<string, string> $apres
     *
     * @return list<array{code: string, mois: int, avant: string, apres: string}>
     */
    private static function ecarts(array $avant, array $apres): array
    {
        $out = [];
        foreach (array_unique([...array_keys($avant), ...array_keys($apres)]) as $cle) {
            $a = $avant[$cle] ?? '0.00';
            $b = $apres[$cle] ?? '0.00';
            if (bccomp($a, $b, 2) !== 0) {
                [$code, $mois] = explode('|', (string) $cle);
                $out[] = ['code' => $code, 'mois' => (int) $mois, 'avant' => $a, 'apres' => $b];
            }
        }
        usort($out, static fn (array $x, array $y): int => [$x['code'], $x['mois']] <=> [$y['code'], $y['mois']]);

        return $out;
    }

    /** Date AAAA-MM-JJ d'une saisie JJ/MM/AAAA ou AAAA-MM-JJ, sinon null. */
    private static function date(mixed $valeur): ?string
    {
        $texte = trim((string) ($valeur ?? ''));
        foreach (['!Y-m-d', '!d/m/Y'] as $format) {
            $d = \DateTimeImmutable::createFromFormat($format, $texte);
            if ($d !== false && $d->format(str_replace('!', '', $format)) === $texte) {
                return $d->format('Y-m-d');
            }
        }

        return null;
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
