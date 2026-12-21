<?php

declare(strict_types=1);

namespace App\Module\ServiceOperationsFinancieres\Depenses\Service;

use App\Module\ServiceOperationsFinancieres\Referentiels\Support\Flechage\DateFlechage;
use App\Module\ServiceOperationsFinancieres\Entite\Import\CorrespondantMouvement;
use App\Module\ServiceOperationsFinancieres\Entite\Import\LotImport;
use App\Module\ServiceOperationsFinancieres\Entite\Periode;
use App\Module\ServiceOperationsFinancieres\Entite\Referentiel\LigneFlechee;
use App\Module\ServiceOperationsFinancieres\Enum\DomaineFlechage;
use App\Module\ServiceOperationsFinancieres\Enum\FormatImport;
use App\Module\ServiceOperationsFinancieres\Enum\Mois;
use App\Module\ServiceOperationsFinancieres\Enum\SensMontantCompte;
use App\Module\ServiceOperationsFinancieres\Enum\StatutLotImport;
use App\Module\ServiceOperationsFinancieres\Recettes\Correspondants\CorrespondantMouvementRepository;
use App\Module\ServiceOperationsFinancieres\Recettes\Correspondants\TraitementCorrespondantsRepository;
use App\Module\ServiceOperationsFinancieres\Imports\Repository\DcReglementRepository;
use App\Module\ServiceOperationsFinancieres\Imports\Repository\IgOperationRepository;
use App\Module\ServiceOperationsFinancieres\Commun\Consolidation\LigneFlecheeRepository;
use App\Module\ServiceOperationsFinancieres\Imports\Repository\LotImportRepository;
use App\Module\ServiceOperationsFinancieres\Commun\Periode\Repository\PeriodeRepository;
use App\Module\ServiceOperationsFinancieres\Execution\Support\ExecutionDotations;
use App\Module\ServiceOperationsFinancieres\Depenses\Support\LotsCumules;
use App\Module\ServiceOperationsFinancieres\Commun\Support\Montant;
use App\Module\ServiceOperationsFinancieres\Commun\Page\Service\PageSnapshotLecteur;
use App\Module\ServiceOperationsFinancieres\Commun\Support\PlageDates;
use App\Module\ServiceOperationsFinancieres\Commun\Oracle\SofPageOracleCatalogue;
use App\Shared\Exception\DonneesInvalidesException;
use Doctrine\ORM\EntityManagerInterface;
use App\Module\ServiceOperationsFinancieres\Commun\Oracle\OracleLectureDirecteService;
use App\Module\ServiceOperationsFinancieres\Referentiels\Service\FlechageDeterministeService;
use App\Module\ServiceOperationsFinancieres\Srot\Service\RdModelCumulService;

/**
 * Pages SOF › Dépenses automatisées (ordonnances, crédits délégués, avances, correspondants).
 */
class DepensesAutomatiseesService
{
    private const NONE = 'NONE';

    /** @var array<string, array{title: string, description: string, domaine: DomaineFlechage, source_table: string, codes: array<string, string>}> */
    private const PAGES = [
        'ordonnances' => [
            'title' => 'Règlements sur ordonnances',
            'description' => 'Dépenses fléchées à partir des imports DC des règlements sur ordonnances.',
            'domaine' => DomaineFlechage::REGLEMENT,
            'source_table' => 'dep_auto_ordonnances',
            // Codes SROT produits par Reglements (SPEC §6.1) — libellés courts.
            'codes' => [
                'A' => 'Titre 2 ant. · A', 'B' => 'Titre 2 ant. · B', 'B2' => 'Titre 2 ant. · B2',
                'C' => 'Titre 1 ant.', 'D' => 'Titre 3 ant.', 'E' => 'Titre 4 ant. · E',
                'F' => 'Titre 4 ant. · F', 'G' => 'Titre 4 ant. · G', 'H' => 'Titre 4 ant. · H',
                'I' => 'Titre 5 ant.', 'M' => 'Titre 6 ant.',
                'S' => 'Titre 1 courant', 'O' => 'Titre 2 courant · O',
                'Y' => 'Titre 3 · Y', 'X' => 'Titre 3 · X', 'Z' => 'Titre 3 · Z', 'V' => 'Titre 3 · V',
                'AA' => 'Titre 4 · AA', 'AB' => 'Titre 4 · AB', 'AC' => 'Titre 4 · AC',
                'AE' => 'Titre 4 · AE', 'AG' => 'Titre 4 · AG',
                'AH' => 'Titre 5 courant', 'AK2' => 'Titre 6 courant',
                self::NONE => 'Non retenus en SROT',
            ],
        ],
        'credits-delegues' => [
            'title' => 'Crédits délégués',
            'description' => 'Dépenses fléchées à partir des imports IG crédits délégués.',
            'domaine' => DomaineFlechage::CREDIT_DELEGUE,
            'source_table' => 'dep_auto_credits_delegues',
            'codes' => [
                'AI' => 'Crédits délégués · exercice courant',
                'D1' => 'Crédits délégués · arriérés',
                self::NONE => 'Non fléchées',
            ],
        ],
        'avances' => [
            'title' => 'Avances au budget',
            'description' => 'Dépenses fléchées à partir des imports IG avances 4701-5 / 4706-1.',
            'domaine' => DomaineFlechage::AVANCE,
            'source_table' => 'dep_auto_avances',
            'codes' => [
                'A' => 'A', 'B' => 'B', 'D' => 'D', 'E' => 'E', 'F' => 'F', 'I' => 'I', 'M' => 'M',
                'V' => 'V', 'X' => 'X', 'Y' => 'Y', 'Z' => 'Z',
                'AA' => 'AA', 'AB' => 'AB', 'AH' => 'AH', 'AK1' => 'AK1', 'AK2' => 'AK2',
                'S' => 'S', 'O' => 'O', 'C' => 'C',
                self::NONE => 'Non fléchées',
            ],
        ],
        'correspondants' => [
            'title' => 'Correspondants',
            'description' => 'Dépenses des correspondants fléchées à partir des imports DSI.',
            'domaine' => DomaineFlechage::CORRESP_DEPENSE,
            'source_table' => 'dep_auto_correspondants',
            'codes' => [
                'AJ' => 'Agences Comptables / ANGT',
                'W' => 'Dettes Croisées',
                'AL' => 'CNAMGS',
                'AO' => 'Autres Correspondants',
                'AN' => 'CNSS',
                'AM' => 'Fonds Dev. Sport',
                'AY' => 'Fonds de sécurité',
                'AP' => 'Cautions',
                'AX' => 'Collectivités Locales',
                'AQ' => 'Consignations',
                'AR' => 'Excédents',
                'AS' => 'Bonus / Fonds Communs',
                'AV' => 'Fonds Divers',
                'AT' => 'Primes / Fonds Communs',
                'AU' => 'Fonds Communs (autres)',
                'AW' => 'F.E.R.',
                self::NONE => 'Non fléchées',
            ],
        ],
    ];

    public function __construct(
        private readonly PeriodeRepository $periodeRepository,
        private readonly LotImportRepository $lotImportRepository,
        private readonly LigneFlecheeRepository $ligneFlecheeRepository,
        private readonly RdModelCumulService $rdModelCumulService,
        private readonly DcReglementRepository $dcReglementRepository,
        private readonly IgOperationRepository $igOperationRepository,
        private readonly CorrespondantMouvementRepository $correspondantMouvementRepository,
        private readonly TraitementCorrespondantsRepository $traitementCorrespondants,
        private readonly FlechageDeterministeService $flechageDeterministe,
        private readonly EntityManagerInterface $em,
        private readonly DepensesOracleService $depensesOracleService,
        private readonly OracleLectureDirecteService $oracleLecture,
        private readonly PageSnapshotLecteur $pageSnapshotLecteur,
    ) {
    }

    /**
     * @param array<string, mixed> $filtres
     *
     * @return array<string, mixed>
     */
    public function obtenir(
        string $page,
        ?int $periodeId = null,
        string $vue = 'agregee',
        string $affichage = 'mois',
        array $filtres = [],
        bool $force = false,
    ): array {
        $config = $this->config($page);
        $vue = $this->normaliserVue($vue);
        $affichage = $this->normaliserAffichage($affichage);
        $periode = $this->resoudrePeriode($periodeId);
        if (!$periode instanceof Periode || $periode->getId() === null) {
            return $this->reponseSansPeriode($config, $page, $vue, $affichage);
        }

        if (!$force) {
            $pageCode = match ($page) {
                'ordonnances' => SofPageOracleCatalogue::DEPENSES_ORDONNANCES,
                'avances' => SofPageOracleCatalogue::DEPENSES_AVANCES,
                'credits-delegues' => SofPageOracleCatalogue::DEPENSES_CDEL,
                'correspondants' => SofPageOracleCatalogue::DEPENSES_CORRESPONDANTS,
                default => null,
            };
            if ($pageCode !== null) {
                [$debut, $fin] = $this->plageExerciceADate($periode);
                $plage = new PlageDates(new \DateTimeImmutable($debut), new \DateTimeImmutable($fin));
                $snap = $this->pageSnapshotLecteur->payloadOk($pageCode, $plage);
                if ($snap !== null) {
                    return $snap;
                }
                // Pas de snapshot page : recalcul éventuel depuis sof_oracle_snapshot (Actualiser).
            }
        }

        $lignes = $this->chargerLignes($page, $periode, $force);

        return 'detail' === $vue
            ? $this->reponseDetail($config, $page, $periode, $affichage, $lignes, $filtres)
            : $this->reponseAgregee($config, $page, $periode, $affichage, $lignes);
    }

    /**
     * Couverture des règles de fléchage sur une période : lignes restées NONE (hors doublons),
     * nombre et montant, ventilées par motif. Lit les instantanés PostgreSQL comme obtenir().
     *
     * @return array<string, mixed>
     */
    public function nonFlechees(string $page, ?int $periodeId): array
    {
        $this->config($page);
        $periode = $this->resoudrePeriode($periodeId);
        if (!$periode instanceof Periode || $periode->getId() === null) {
            return [
                'page' => $page,
                'periode' => null,
                'nombre_lignes' => 0,
                'montant_total' => '0.00',
                'nombre_non_flechees' => 0,
                'montant_non_flechees' => '0.00',
                'par_motif' => [],
                'par_valeur' => [],
            ];
        }

        $nb = 0;
        $total = '0.00';
        $nbNone = 0;
        $montantNone = '0.00';
        /** @var array<string, array{motif: string, nombre: int, montant: string}> $parMotif */
        $parMotif = [];
        /** @var array<string, array<string, mixed>> $parValeur */
        $parValeur = [];
        foreach ($this->chargerLignes($page, $periode) as $ligne) {
            if (!empty($ligne['doublon'])) {
                continue;
            }
            $montant = (string) ($ligne['montant'] ?? '0.00');
            ++$nb;
            $total = bcadd($total, $montant, 2);
            if (($ligne['rubrique_code'] ?? self::NONE) !== self::NONE) {
                continue;
            }
            ++$nbNone;
            $montantNone = bcadd($montantNone, $montant, 2);
            $motif = is_string($ligne['flechage_motif'] ?? null) && $ligne['flechage_motif'] !== ''
                ? $ligne['flechage_motif']
                : 'SANS_CODE';
            $parMotif[$motif] ??= ['motif' => $motif, 'nombre' => 0, 'montant' => '0.00'];
            ++$parMotif[$motif]['nombre'];
            $parMotif[$motif]['montant'] = bcadd($parMotif[$motif]['montant'], $montant, 2);

            // Par valeur (page « Règles de fléchage », onglet « À traiter ») : la règle qui a
            // donné le code et les valeurs qui permettent d'en écrire une.
            $meta = \is_array($ligne['flechage_meta'] ?? null) ? $ligne['flechage_meta'] : [];
            $valeurs = $this->valeursFlechage($page, $ligne, $meta);
            $groupe = [
                'valeurs' => $valeurs,
                'table' => $meta['table_code'] ?? null,
                'regle' => $meta['regle_code'] ?? null,
                'motif' => $motif,
            ];
            $cle = json_encode($groupe, JSON_UNESCAPED_UNICODE);
            $parValeur[$cle] ??= $groupe + ['nombre' => 0, 'montant' => '0.00'];
            ++$parValeur[$cle]['nombre'];
            $parValeur[$cle]['montant'] = bcadd($parValeur[$cle]['montant'], $montant, 2);
        }
        $motifs = array_values($parMotif);
        usort($motifs, static fn (array $a, array $b): int => bccomp($b['montant'], $a['montant'], 2));
        $valeurs = array_values($parValeur);
        usort($valeurs, static fn (array $a, array $b): int => bccomp($b['montant'], $a['montant'], 2));

        return [
            'page' => $page,
            'periode' => $this->serialiserPeriode($periode),
            'nombre_lignes' => $nb,
            'montant_total' => $total,
            'nombre_non_flechees' => $nbNone,
            'montant_non_flechees' => $montantNone,
            'par_motif' => $motifs,
            'par_valeur' => $valeurs,
        ];
    }

    /**
     * Lignes d'une page avant fléchage, lues en local seulement (snapshots PostgreSQL, lots
     * importés ; jamais Oracle), avec l'exercice et le préfixe d'AD posés : pour rejouer le
     * fléchage avec d'autres règles (simulation de la page « Règles de fléchage »).
     * Correspondants : $sens choisit les dépenses (défaut) ou les recettes.
     *
     * @return list<array<string, mixed>>
     */
    public function lignesLocales(string $page, Periode $periode, ?SensMontantCompte $sens = null): array
    {
        $this->config($page);
        $annee = $periode->getExercice()->getAnnee();
        $prefixeAd = $periode->getExercice()->getPrefixeAd();
        $raw = match ($page) {
            'ordonnances' => $this->chargerOrdonnances($periode, false),
            'credits-delegues' => $this->chargerCreditsDelegues($periode, false),
            'avances' => $this->chargerAvances($periode, false),
            'correspondants' => $this->chargerCorrespondants($periode, $sens ?? SensMontantCompte::DEPENSE),
            default => throw new DonneesInvalidesException('Page de dépenses automatisées inconnue.'),
        };

        return array_map(static function (array $ligne) use ($annee, $prefixeAd): array {
            $ligne['annee'] = $annee;
            $ligne['exercice_annee'] = $annee;
            $ligne['prefixe_ad'] = $prefixeAd;

            return $ligne;
        }, $raw);
    }

    /** Domaine de fléchage d'une page. */
    public function domainePage(string $page): DomaineFlechage
    {
        return $this->config($page)['domaine'];
    }

    /**
     * Valeurs d'une ligne non fléchée, en clés métier (exercice, titre, nature…).
     *
     * @param array<string, mixed> $ligne
     * @param array<string, mixed> $meta
     *
     * @return array<string, string>
     */
    private function valeursFlechage(string $page, array $ligne, array $meta): array
    {
        $exercice = static function (mixed $type): string {
            $t = strtoupper(trim((string) $type));

            return str_contains($t, 'ANT') || str_contains($t, 'ARRI') ? 'anterieur' : 'exercice';
        };

        return match ($page) {
            'ordonnances' => [
                'exercice' => $exercice($ligne['detail']['type'] ?? $ligne['type'] ?? ''),
                'titre' => trim((string) ($ligne['detail']['titre'] ?? $ligne['titre'] ?? '')),
                'nature' => trim((string) ($ligne['detail']['nature'] ?? $ligne['nature'] ?? '')),
            ],
            'avances' => [
                'exercice' => $exercice($meta['exercice'] ?? ''),
                'nature_ig' => trim((string) ($ligne['nature'] ?? '')),
                'titre' => isset($meta['titre_ab']) ? (string) $meta['titre_ab'] : '',
            ],
            'credits-delegues' => [
                'nature_operation' => trim((string) ($ligne['c_nop'] ?? '')),
            ],
            default => [
                'categorie' => trim((string) ($ligne['categorie'] ?? '')),
            ],
        };
    }

    /**
     * Agrège toutes les lignes (sans pagination détail) pour l'exécution budgétaire.
     * Évite de matérialiser la réponse paginée (50 lignes) tout en fléchant chaque opération.
     *
     * @return array{ex: string, ant: string, par_titre: array<string, array{ex: string, ant: string}>}
     */
    public function agregerParTitre(string $page, ?int $periodeId, string $champTitre): array
    {
        $ex = '0.00';
        $ant = '0.00';
        /** @var array<string, array{ex: string, ant: string}> $parTitre */
        $parTitre = [];

        $periode = $this->resoudrePeriode($periodeId);
        if (!$periode instanceof Periode || $periode->getId() === null) {
            return ['ex' => $ex, 'ant' => $ant, 'par_titre' => $parTitre];
        }

        $config = $this->config($page);
        $annee = $periode->getExercice()->getAnnee();
        $prefixeAd = $periode->getExercice()->getPrefixeAd();
        $raw = match ($page) {
            'ordonnances' => $this->chargerOrdonnances($periode, false),
            'credits-delegues' => $this->chargerCreditsDelegues($periode, false),
            'avances' => $this->chargerAvances($periode, false),
            'correspondants' => $this->chargerCorrespondants($periode),
            default => throw new DonneesInvalidesException('Page de dépenses automatisées inconnue.'),
        };

        foreach ($raw as $ligne) {
            $ligne['annee'] = $annee;
            $ligne['exercice_annee'] = $annee;
            $ligne['prefixe_ad'] = $prefixeAd;
            $ligne = $this->appliquerFlechageDeterministe(
                $ligne,
                $config['domaine'],
                $config['codes'],
                DateFlechage::pourLigne($ligne, $annee, $periode->getMois()),
            );

            if (!empty($ligne['doublon'])) {
                continue;
            }

            $detail = \is_array($ligne['detail'] ?? null) ? $ligne['detail'] : [];
            $mt = Montant::normaliser((string) ($ligne['montant'] ?? '0'));
            $titreBrut = (string) ($detail[$champTitre] ?? $ligne[$champTitre] ?? $ligne['titre'] ?? '');
            if ($titreBrut === '' && isset($ligne['flechage_meta']['titre_bud'])) {
                $titreBrut = (string) $ligne['flechage_meta']['titre_bud'];
            }
            if ($titreBrut === '' && isset($ligne['flechage_meta']['titre_ab'])) {
                $titreBrut = (string) $ligne['flechage_meta']['titre_ab'];
            }
            $titre = ExecutionDotations::normaliserTitre($titreBrut);
            if ($titre === '' || $titre === '0') {
                continue;
            }

            $type = strtoupper(trim((string) (
                $ligne['type_exercice']
                ?? $detail['type_exercice']
                ?? $detail['exercice']
                ?? $ligne['exercice']
                ?? 'EX'
            )));
            $estAnt = str_contains($type, 'ANT') || str_contains($type, 'ARRI');
            if (!isset($parTitre[$titre])) {
                $parTitre[$titre] = ['ex' => '0.00', 'ant' => '0.00'];
            }
            if ($estAnt) {
                $ant = bcadd($ant, $mt, 2);
                $parTitre[$titre]['ant'] = bcadd($parTitre[$titre]['ant'], $mt, 2);
            } else {
                $ex = bcadd($ex, $mt, 2);
                $parTitre[$titre]['ex'] = bcadd($parTitre[$titre]['ex'], $mt, 2);
            }
        }

        return ['ex' => $ex, 'ant' => $ant, 'par_titre' => $parTitre];
    }

    /**
     * @param array<string, mixed> $filtres
     *
     * @return array<string, mixed>
     */
    public function recalculer(
        string $page,
        ?int $periodeId = null,
        string $vue = 'agregee',
        string $affichage = 'mois',
        array $filtres = [],
    ): array {
        $config = $this->config($page);
        $vue = $this->normaliserVue($vue);
        $affichage = $this->normaliserAffichage($affichage);
        $periode = $this->resoudrePeriode($periodeId);
        if (!$periode instanceof Periode || $periode->getId() === null) {
            throw new DonneesInvalidesException('Aucune période SROT.');
        }

        $lignes = $this->chargerLignes($page, $periode, true);
        $this->persisterRecalcul($config, $periode, $lignes);

        return 'detail' === $vue
            ? $this->reponseDetail($config, $page, $periode, $affichage, $lignes, $filtres)
            : $this->reponseAgregee($config, $page, $periode, $affichage, $lignes);
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function chargerLignes(string $page, Periode $periode, bool $force = false): array
    {
        $config = $this->config($page);
        $annee = $periode->getExercice()->getAnnee();
        $prefixeAd = $periode->getExercice()->getPrefixeAd();
        $raw = match ($page) {
            'ordonnances' => $this->chargerOrdonnances($periode, $force),
            'credits-delegues' => $this->chargerCreditsDelegues($periode, $force),
            'avances' => $this->chargerAvances($periode, $force),
            'correspondants' => $this->chargerCorrespondants($periode),
            default => throw new DonneesInvalidesException('Page de dépenses automatisées inconnue.'),
        };

        $moisPeriode = $periode->getMois();

        return array_map(
            function (array $ligne) use ($config, $annee, $prefixeAd, $moisPeriode): array {
                $ligne['annee'] = $annee;
                $ligne['exercice_annee'] = $annee;
                $ligne['prefixe_ad'] = $prefixeAd;

                return $this->appliquerFlechageDeterministe(
                    $ligne,
                    $config['domaine'],
                    $config['codes'],
                    DateFlechage::pourLigne($ligne, $annee, $moisPeriode),
                );
            },
            $raw,
        );
    }

    /**
     * Préchauffe Avances + CDEL en parallèle (workers) — utilisé par Exécution des dépenses.
     */
    public function prechaufferBlocsExecution(Periode $periode, bool $force = false): void
    {
        [$debut, $fin] = $this->plageExerciceADate($periode);
        $this->oracleLecture->prechauffer(
            ['ig-avances-etat', 'ig-avances-postes', 'ig-cdel-4742'],
            new PlageDates(new \DateTimeImmutable($debut), new \DateTimeImmutable($fin)),
            $force,
        );
    }

    /**
     * @return array{0: string, 1: string} ISO debut/fin (exercice → fin mois sélectionné)
     */
    private function plageExerciceADate(Periode $periode): array
    {
        $annee = $periode->getExercice()->getAnnee();
        $debut = sprintf('%d-01-01', $annee);
        $fin = (new \DateTimeImmutable(sprintf('%d-%02d-01', $annee, $periode->getMois())))
            ->modify('last day of this month')
            ->format('Y-m-d');

        return [$debut, $fin];
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function chargerOrdonnances(Periode $periodeSelectionnee, bool $force = false): array
    {
        [$debut, $fin] = $this->plageExerciceADate($periodeSelectionnee);
        try {
            $extrait = $this->depensesOracleService->extraireReglements($debut, $fin, $force);
        } catch (\Throwable) {
            return [];
        }

        // Lignes XRGV (DepensesOracleService::normaliserReglementXrgv) : TYPE EX/ANT, TITRE,
        // NAT sur 6 chiffres, MDR et date de règlement vont au moteur ; doublons marqués.
        $lignes = [];
        $i = 0;
        foreach ($extrait['lignes'] ?? [] as $row) {
            ++$i;
            $montant = $this->decimal($row['m_regl'] ?? $row['montant_regle'] ?? null);
            if (0 === bccomp($montant, '0.00', 2)) {
                continue;
            }
            $dateRegl = DateFlechage::depuisValeur($row['dat_regl'] ?? null)
                ?? DateFlechage::depuisValeur($row['d_regl'] ?? null);
            $mois = $dateRegl !== null ? (int) $dateRegl->format('n') : $periodeSelectionnee->getMois();
            $beneficiaire = $this->texte($row['nom'] ?? $row['nom_beneficiaire'] ?? null);
            $objet = $this->texte($row['objet'] ?? null);
            $type = $this->texte($row['type'] ?? null);
            $titre = $this->texte($row['titre'] ?? $row['titr'] ?? null);
            $nature = $this->texte($row['nat'] ?? null);
            $mdr = $this->texte($row['c_mdr'] ?? null);
            $doublon = !empty($row['doublon']);
            $lignes[] = [
                'source_id' => 'live-'.$i,
                'periode' => $periodeSelectionnee,
                'mois' => $mois,
                'montant' => $montant,
                'doublon' => $doublon,
                'categorie' => $this->texte($row['categ'] ?? null),
                'compte' => $this->texte($row['pc'] ?? null),
                'nature' => $nature,
                'type' => $type,
                'type_exercice' => $type,
                'titre' => $titre,
                'mdr' => $mdr,
                'dat_regl' => $dateRegl?->format('Y-m-d'),
                'detail' => [
                    'categorie' => $this->texte($row['categ'] ?? null),
                    'type' => $type,
                    'titre' => $titre,
                    'nature' => $nature,
                    'mode_reglement' => $mdr,
                    'beneficiaire' => $beneficiaire,
                    'objet' => $objet,
                    'ordonnance' => $this->texte($row['ordonnance'] ?? $row['n_ordo'] ?? null),
                    'numero_reglement' => $this->texte($row['n_regl'] ?? null),
                    'doublon' => $doublon,
                ],
                'search' => $this->searchable([
                    $row['categ'] ?? null,
                    $type,
                    $titre,
                    $nature,
                    $mdr,
                    $beneficiaire,
                    $objet,
                    $row['ordonnance'] ?? $row['n_ordo'] ?? null,
                    $row['n_regl'] ?? null,
                ]),
            ];
        }

        return $lignes;
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function chargerCreditsDelegues(Periode $periodeSelectionnee, bool $force = false): array
    {
        [$debut, $fin] = $this->plageExerciceADate($periodeSelectionnee);
        try {
            $this->oracleLecture->prechauffer(
                ['ig-cdel-4742'],
                new PlageDates(new \DateTimeImmutable($debut), new \DateTimeImmutable($fin)),
                $force,
            );
            $extrait = $this->depensesOracleService->extraireCreditsDelegues($debut, $fin, false);
        } catch (\Throwable) {
            return [];
        }

        $lignes = [];
        $i = 0;
        foreach ($extrait['lignes'] ?? [] as $op) {
            ++$i;
            $montant = $this->decimal($op['m_regl'] ?? $op['m_oper'] ?? null);
            if (0 === bccomp($montant, '0.00', 2)) {
                continue;
            }
            // Exercice (courant / arriéré) et anomalies : posés par le fléchage (table
            // CDEL_EXERCICE), seule source. Nature : C_REF2 seulement.
            $cRef1 = $this->texte($op['c_ref1'] ?? null);
            $cRef2 = $this->texte($op['c_ref2'] ?? null);
            $mois = $this->moisDepuisDate($op['d_cpta'] ?? null) ?? $periodeSelectionnee->getMois();

            $lignes[] = [
                'source_id' => 'live-'.$i,
                'periode' => $periodeSelectionnee,
                'mois' => $mois,
                'montant' => $montant,
                'categorie' => null,
                'compte' => $this->texte($op['c_it'] ?? null),
                'nature' => $this->texte($op['c_nat'] ?? null),
                'type_exercice' => null,
                'titre' => $cRef2,
                'mdr' => $this->texte($op['c_mdr'] ?? null),
                'c_nop' => $this->texte($op['c_nop'] ?? null),
                'c_ref1' => $cRef1,
                'c_ref2' => $cRef2,
                'd_cpta' => $this->texte($op['d_cpta'] ?? null),
                'detail' => [
                    'exercice' => $cRef1,
                    'type_exercice' => null,
                    'anomalie' => null,
                    'mode' => $this->texte($op['c_nop'] ?? null),
                    'mdr' => $this->texte($op['c_mdr'] ?? null),
                    'nature' => $this->texte($op['c_nat'] ?? null),
                    'titre' => $cRef2,
                    'libelle' => $this->texte($op['l_np'] ?? null),
                    'numero_reglement' => $this->texte($op['n_regl'] ?? null),
                ],
                'search' => $this->searchable([
                    $cRef1,
                    $op['c_ref2'] ?? null,
                    $op['c_mdr'] ?? null,
                    $op['c_nat'] ?? null,
                    $op['l_np'] ?? null,
                    $op['n_regl'] ?? null,
                    $op['c_it'] ?? null,
                    $op['c_nop'] ?? null,
                ]),
            ];
        }

        return $lignes;
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function chargerAvances(Periode $periodeSelectionnee, bool $force = false): array
    {
        [$debut, $fin] = $this->plageExerciceADate($periodeSelectionnee);
        $brutes = [];
        try {
            // Préchauffe ig-avances-etat ∥ ig-avances-postes (même cache sof.ora.*).
            $this->oracleLecture->prechauffer(
                ['ig-avances-etat', 'ig-avances-postes'],
                new PlageDates(new \DateTimeImmutable($debut), new \DateTimeImmutable($fin)),
                $force,
            );
            $brutes = array_merge(
                $this->depensesOracleService->extraireAvancesEtat($debut, $fin, false)['lignes'] ?? [],
                $this->depensesOracleService->extraireAvancesPoste($debut, $fin, false)['lignes'] ?? [],
            );
        } catch (\Throwable) {
            return [];
        }

        $lignes = [];
        $i = 0;
        foreach ($brutes as $op) {
            ++$i;
            $montant = $this->decimal($op['m_regl'] ?? $op['m_oper'] ?? null);
            if (0 === bccomp($montant, '0.00', 2)) {
                continue;
            }
            $mois = $this->moisDepuisDate($op['d_cpta'] ?? null) ?? $periodeSelectionnee->getMois();
            $lignes[] = [
                'source_id' => 'live-'.$i,
                'periode' => $periodeSelectionnee,
                'mois' => $mois,
                'montant' => $montant,
                'categorie' => null,
                'compte' => $this->texte($op['c_it'] ?? null),
                'nature' => $this->texte($op['c_nat'] ?? null),
                'type_exercice' => $this->texte($op['c_ref1'] ?? null),
                'titre' => $this->texte($op['c_ref2'] ?? null),
                'mdr' => $this->texte($op['c_mdr'] ?? null),
                'c_nop' => $this->texte($op['c_nop'] ?? null),
                'd_cpta' => $this->texte($op['d_cpta'] ?? null),
                'detail' => [
                    'compte' => $this->texte($op['c_it'] ?? null),
                    'mode' => $this->texte($op['c_mdr'] ?? null),
                    'nature' => $this->texte($op['c_nat'] ?? null),
                    'exercice' => $this->texte($op['c_ref1'] ?? null),
                    'titre_budgetaire' => $this->texte($op['c_ref2'] ?? null),
                    'libelle' => $this->texte($op['l_np'] ?? null),
                    'c_nop' => $this->texte($op['c_nop'] ?? null),
                ],
                'search' => $this->searchable([
                    $op['c_it'] ?? null,
                    $op['c_mdr'] ?? null,
                    $op['c_nat'] ?? null,
                    $op['c_ref1'] ?? null,
                    $op['c_ref2'] ?? null,
                    $op['l_np'] ?? null,
                    $op['c_nop'] ?? null,
                ]),
            ];
        }

        return $lignes;
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function chargerCorrespondants(Periode $periodeSelectionnee, SensMontantCompte $sens = SensMontantCompte::DEPENSE): array
    {
        $lignes = [];
        $periodeId = $periodeSelectionnee->getId() ?? 0;
        [, $lotsCorr] = $this->lotsCumulesPeriodeLaPlusRecente(
            $periodeSelectionnee,
            ['srv-correspondants'],
            [FormatImport::F10],
            ['sens' => $sens->value],
        );
        $lot = $lotsCorr[0] ?? null;
        if (!$lot instanceof LotImport || $lot->getId() === null) {
            return [];
        }

        $periodesParMois = [];
        foreach ($this->periodesExercice($periodeSelectionnee) as $periode) {
            $periodesParMois[$periode->getMois()] = $periode;
        }

        foreach ($this->correspondantMouvementRepository->listerParLots([$lot->getId()], $sens) as $mouvement) {
            if (!$mouvement instanceof CorrespondantMouvement) {
                continue;
            }
            $montant = $mouvement->getMontant();
            if (0 === bccomp($montant, '0.00', 2)) {
                continue;
            }
            $mois = $mouvement->getMois();
            $periode = $periodesParMois[$mois] ?? $periodeSelectionnee;

            $lignes[] = [
                'source_id' => (string) ($mouvement->getId() ?? ''),
                'periode' => $periode,
                'mois' => $mois,
                'montant' => $montant,
                'categorie' => $mouvement->getCategorie(),
                'compte' => $mouvement->getCompte(),
                'nature' => null,
                'type_exercice' => null,
                'titre' => null,
                'mdr' => null,
                'detail' => [
                    'categorie' => $mouvement->getCategorie(),
                    'compte' => $mouvement->getCompte(),
                    'libelle' => $mouvement->getLibelle(),
                ],
                'search' => $this->searchable([
                    $mouvement->getCategorie(),
                    $mouvement->getCompte(),
                    $mouvement->getLibelle(),
                ]),
            ];
        }

        return $lignes;
    }

    /**
     * Fléchage via tables de décision publiées : règles en vigueur à $date (date de
     * l'opération, à défaut fin de son mois ; voir DateFlechage).
     *
     * @param array<string, mixed>  $ligne
     * @param array<string, string> $codes
     *
     * @return array<string, mixed>
     */
    private function appliquerFlechageDeterministe(array $ligne, DomaineFlechage $domaine, array $codes, \DateTimeImmutable $date): array
    {
        $res = $this->flechageDeterministe->flecher($domaine, $ligne, $date);
        $code = $res['code'];
        if (!isset($codes[$code])) {
            if ($code !== self::NONE && $code !== '') {
                $codes[$code] = $code;
            } else {
                $code = self::NONE;
            }
        }

        $ligne['rubrique_code'] = $code;
        $ligne['rubrique_libelle'] = $codes[$code] ?? $codes[self::NONE];
        $ligne['regle_id'] = null;
        $ligne['flechage_motif'] = $res['motif'];
        $ligne['flechage_meta'] = $res['meta'];
        $ligne['flechage_table'] = $res['meta']['table'] ?? null;
        $ligne['flechage_version'] = $res['meta']['version'] ?? null;
        $ligne['flechage_priorite'] = $res['meta']['regle'] ?? null;
        if (isset($res['meta']['anomalie']) && is_string($res['meta']['anomalie'])) {
            $ligne['detail'] = is_array($ligne['detail'] ?? null) ? $ligne['detail'] : [];
            $ligne['detail']['anomalie'] = $res['meta']['anomalie'];
        }
        if (isset($res['meta']['type_exercice'])) {
            $ligne['type_exercice'] = $res['meta']['type_exercice'];
            $ligne['detail'] = is_array($ligne['detail'] ?? null) ? $ligne['detail'] : [];
            $ligne['detail']['type_exercice'] = $res['meta']['type_exercice'];
        }
        // Exercice et anomalies ne sont connus qu'après le fléchage : la recherche les inclut.
        $enPlus = array_filter([
            $res['meta']['type_exercice'] ?? null,
            ...((array) ($res['meta']['anomalies'] ?? [])),
        ], static fn (mixed $v): bool => is_string($v) && $v !== '');
        if ($enPlus !== []) {
            $ligne['search'] = trim((string) ($ligne['search'] ?? '').' '.$this->searchable($enPlus));
        }

        return $ligne;
    }

    /**
     * @param array<string, mixed> $config
     * @param list<array<string, mixed>> $lignes
     *
     * @return array<string, mixed>
     */
    private function reponseAgregee(
        array $config,
        string $page,
        Periode $periode,
        string $affichage,
        array $lignes,
    ): array {
        $agreges = [];
        foreach ($config['codes'] as $code => $libelle) {
            $agreges[$code] = [
                'code' => $code,
                'libelle' => $libelle,
                'mois' => array_fill(0, 12, '0.00'),
                'total' => '0.00',
            ];
        }

        foreach ($lignes as $ligne) {
            // E-20 : doublons XRGV exclus du calcul agrégé.
            if (!empty($ligne['doublon'])) {
                continue;
            }
            $code = (string) ($ligne['rubrique_code'] ?? self::NONE);
            $mois = (int) ($ligne['mois'] ?? 0);
            if ($mois < 1 || $mois > 12 || !isset($agreges[$code])) {
                continue;
            }
            $agreges[$code]['mois'][$mois - 1] = bcadd(
                $agreges[$code]['mois'][$mois - 1],
                (string) $ligne['montant'],
                2,
            );
            $agreges[$code]['total'] = bcadd($agreges[$code]['total'], (string) $ligne['montant'], 2);
        }

        $totaux = array_fill(0, 12, '0.00');
        $totalGeneral = '0.00';
        foreach ($agreges as $row) {
            foreach ($row['mois'] as $index => $montant) {
                $totaux[$index] = bcadd($totaux[$index], $montant, 2);
            }
            $totalGeneral = bcadd($totalGeneral, $row['total'], 2);
        }

        return [
            'page' => $page,
            'titre' => $config['title'],
            'description' => $config['description'],
            'periode' => $this->serialiserPeriode($periode),
            'vue' => 'agregee',
            'affichage' => $affichage,
            'codes' => array_values($agreges),
            'totaux' => [
                'mois' => $totaux,
                'total' => $totalGeneral,
            ],
            'message' => [] === $lignes ? $this->messageVide($page) : null,
        ];
    }

    /**
     * @param array<string, mixed> $config
     * @param list<array<string, mixed>> $lignes
     * @param array<string, mixed> $filtres
     *
     * @return array<string, mixed>
     */
    private function reponseDetail(
        array $config,
        string $page,
        Periode $periode,
        string $affichage,
        array $lignes,
        array $filtres,
    ): array {
        $pageNum = max(1, (int) ($filtres['page'] ?? 1));
        $pageSize = min(200, max(1, (int) ($filtres['page_size'] ?? 50)));
        $filtrees = $this->filtrerDetail($page, $lignes, $filtres);
        $nombreFiltre = \count($filtrees);
        $pages = $nombreFiltre > 0 ? (int) ceil($nombreFiltre / $pageSize) : 0;
        if ($pages > 0 && $pageNum > $pages) {
            $pageNum = $pages;
        }
        $slice = $nombreFiltre > 0
            ? array_slice($filtrees, ($pageNum - 1) * $pageSize, $pageSize)
            : [];
        $serialisees = array_map(
            fn (array $ligne): array => $this->serialiserDetailLigne($page, $ligne),
            $slice,
        );
        $nombreNone = 0;
        foreach ($filtrees as $ligne) {
            $code = (string) ($ligne['rubrique_code'] ?? $ligne['code'] ?? self::NONE);
            if ($code === self::NONE || $code === '') {
                ++$nombreNone;
            }
        }

        return [
            'page' => $page,
            'titre' => $config['title'],
            'description' => $config['description'],
            'periode' => $this->serialiserPeriode($periode),
            'vue' => 'detail',
            'affichage' => $affichage,
            'lignes' => $serialisees,
            'nombre' => $nombreFiltre,
            'nombre_filtre' => $nombreFiltre,
            'nombre_none' => $nombreNone,
            'page_courante' => $pageNum,
            'page_size' => $pageSize,
            'pages' => $pages,
            'message' => [] === $serialisees
                ? ([] === $lignes ? $this->messageVide($page) : 'Aucune ligne pour les filtres sélectionnés.')
                : null,
        ];
    }

    /**
     * @param list<array<string, mixed>> $lignes
     * @param array<string, mixed> $filtres
     *
     * @return list<array<string, mixed>>
     */
    private function filtrerDetail(string $page, array $lignes, array $filtres): array
    {
        $lignesFiltre = strtolower(trim((string) ($filtres['lignes'] ?? 'toutes')));
        $recherche = $this->normaliserTexte((string) ($filtres['recherche'] ?? $filtres['search'] ?? ''));
        $code = trim((string) ($filtres['code'] ?? ''));
        $titre = trim((string) ($filtres['titre'] ?? ''));

        return array_values(array_filter(
            $lignes,
            function (array $ligne) use ($lignesFiltre, $recherche, $code, $titre, $page): bool {
                $estDoublon = !empty($ligne['doublon']);
                if ('ordonnances' === $page) {
                    if ('doublons' === $lignesFiltre) {
                        if (!$estDoublon) {
                            return false;
                        }
                    } elseif ($estDoublon) {
                        // E-20 : hors onglet « Doublons écartés », exclus du détail calculé.
                        return false;
                    }
                }

                $isNone = ($ligne['rubrique_code'] ?? self::NONE) === self::NONE;
                if ('non-flechees' === $lignesFiltre && !$isNone) {
                    return false;
                }
                $filtresOk = ['', 'toutes', 'non-flechees', 'doublons'];
                if (!\in_array($lignesFiltre, $filtresOk, true)) {
                    throw new DonneesInvalidesException('Filtre lignes invalide (toutes, non-flechees, doublons).');
                }
                if ('' !== $recherche && !str_contains((string) ($ligne['search'] ?? ''), $recherche)) {
                    return false;
                }
                if ('' !== $code && 0 !== strcasecmp((string) ($ligne['rubrique_code'] ?? ''), $code)) {
                    return false;
                }
                if ('ordonnances' === $page && '' !== $titre) {
                    $titreLigne = trim((string) ($ligne['detail']['titre'] ?? ''));
                    if (0 !== strcasecmp($titreLigne, $titre)) {
                        return false;
                    }
                }

                return true;
            },
        ));
    }

    /**
     * @param array<string, mixed> $ligne
     *
     * @return array<string, mixed>
     */
    private function serialiserDetailLigne(string $page, array $ligne): array
    {
        $base = [
            'source_id' => $ligne['source_id'],
            'mois' => (int) $ligne['mois'],
            'mois_libelle' => Mois::tryFrom((int) $ligne['mois'])?->libelle(),
            'montant' => (string) $ligne['montant'],
            'code' => (string) $ligne['rubrique_code'],
            'code_libelle' => (string) $ligne['rubrique_libelle'],
        ];

        return match ($page) {
            'ordonnances' => $base + [
                'categorie' => $ligne['detail']['categorie'] ?? null,
                'type' => $ligne['detail']['type'] ?? null,
                'titre' => $ligne['detail']['titre'] ?? null,
                'nature' => $ligne['detail']['nature'] ?? null,
                'mode_reglement' => $ligne['detail']['mode_reglement'] ?? null,
                'beneficiaire' => $ligne['detail']['beneficiaire'] ?? null,
                'objet' => $ligne['detail']['objet'] ?? null,
                'ordonnance' => $ligne['detail']['ordonnance'] ?? null,
                'numero_reglement' => $ligne['detail']['numero_reglement'] ?? null,
                'doublon' => !empty($ligne['doublon']),
            ],
            'credits-delegues' => $base + [
                'exercice' => $ligne['detail']['exercice'] ?? null,
                'type_exercice' => $ligne['detail']['type_exercice'] ?? null,
                'anomalie' => $ligne['detail']['anomalie'] ?? null,
                'mode' => $ligne['detail']['mode'] ?? null,
                'nature' => $ligne['detail']['nature'] ?? null,
                'titre' => $ligne['detail']['titre'] ?? null,
                'libelle' => $ligne['detail']['libelle'] ?? null,
                'numero_reglement' => $ligne['detail']['numero_reglement'] ?? null,
            ],
            'avances' => $base + [
                'compte' => $ligne['detail']['compte'] ?? null,
                'mode' => $ligne['detail']['mode'] ?? null,
                'nature' => $ligne['detail']['nature'] ?? null,
                'exercice' => $ligne['detail']['exercice'] ?? null,
                'titre_budgetaire' => $ligne['detail']['titre_budgetaire'] ?? null,
                'libelle' => $ligne['detail']['libelle'] ?? null,
            ],
            'correspondants' => $base + [
                'categorie' => $ligne['detail']['categorie'] ?? null,
                'compte' => $ligne['detail']['compte'] ?? null,
                'libelle' => $ligne['detail']['libelle'] ?? null,
            ],
            default => $base,
        };
    }

    /**
     * @param array<string, mixed> $config
     * @param list<array<string, mixed>> $lignes
     */
    private function persisterRecalcul(array $config, Periode $periodeSelectionnee, array $lignes): void
    {
        foreach ($this->periodesExercice($periodeSelectionnee) as $periode) {
            $periodeId = $periode->getId();
            if (null === $periodeId) {
                continue;
            }
            $this->ligneFlecheeRepository->supprimerParPeriodeEtSource($periodeId, $config['source_table']);
        }
        $this->em->flush();

        // Correspondants : la chaîne du mois reporte déjà leur part dans la SROT.
        $annee = $periodeSelectionnee->getExercice()->getAnnee();
        if ($config['source_table'] === 'dep_auto_correspondants' && $this->traitementCorrespondants->trouverExecution($annee) !== null) {
            $lignes = [];
        }
        foreach ($lignes as $ligne) {
            if (!empty($ligne['doublon'])) {
                continue;
            }
            $periode = $ligne['periode'] ?? null;
            if (!$periode instanceof Periode || null === $periode->getId()) {
                continue;
            }
            $this->em->persist(new LigneFlechee(
                $config['source_table'],
                (string) $ligne['source_id'],
                $periode,
                SensMontantCompte::DEPENSE,
                (string) $ligne['rubrique_code'],
                (int) $ligne['mois'],
                (string) $ligne['montant'],
                null,
                isset($ligne['flechage_table']) ? (string) $ligne['flechage_table'] : null,
                isset($ligne['flechage_version']) ? (int) $ligne['flechage_version'] : null,
                isset($ligne['flechage_priorite']) ? (int) $ligne['flechage_priorite'] : null,
            ));
        }

        $this->em->flush();
        // Lot 3 : montant_mensuel AUTO = Σ toutes les ligne_flechee (évite d'écraser les autres sources).
        $this->rdModelCumulService->recalculerAuto($periodeSelectionnee->getExercice()->getAnnee());
    }

    /**
     * @param list<string> $sources
     * @param list<FormatImport>|null $formats
     * @param array<string, mixed> $paramFiltres
     *
     * @return list<LotImport>
     */
    private function lotsActifs(
        int $periodeId,
        array $sources,
        ?array $formats = null,
        array $paramFiltres = [],
    ): array {
        /** @var list<LotImport> $lots */
        $lots = $this->lotImportRepository->createQueryBuilder('l')
            ->andWhere('l.periode = :pid')
            ->andWhere('l.statut = :actif')
            ->setParameter('pid', $periodeId)
            ->setParameter('actif', StatutLotImport::ACTIF)
            ->orderBy('l.importeLe', 'DESC')
            ->getQuery()
            ->getResult();

        return array_values(array_filter(
            $lots,
            function (LotImport $lot) use ($sources, $formats, $paramFiltres): bool {
                if ($formats !== null && !in_array($lot->getFormat(), $formats, true)) {
                    return false;
                }
                $params = $lot->getParametres();
                if (!in_array((string) ($params['source'] ?? ''), $sources, true)) {
                    return false;
                }
                foreach ($paramFiltres as $cle => $valeur) {
                    if (($params[$cle] ?? null) !== $valeur) {
                        return false;
                    }
                }

                return true;
            },
        ));
    }

    /**
     * @param list<string> $sources
     * @param list<FormatImport>|null $formats
     * @param array<string, mixed> $paramFiltres
     */
    private function premierLotActif(
        int $periodeId,
        array $sources,
        ?array $formats = null,
        array $paramFiltres = [],
    ): ?LotImport {
        return $this->lotsActifs($periodeId, $sources, $formats, $paramFiltres)[0] ?? null;
    }

    /**
     * Périodes de l'exercice jusqu'à la période choisie (mois ≤), ordre mois ASC.
     *
     * @return list<Periode>
     */
    private function periodesExercice(Periode $periode): array
    {
        $moisMax = $periode->getMois();

        return array_values(array_filter(
            $this->periodeRepository->listerParExercice($periode->getExercice()->getAnnee()),
            static fn (Periode $p): bool => $p->getMois() <= $moisMax,
        ));
    }

    /**
     * Lots actifs de la période la plus récente ≤ sélection (cumul exercice à date).
     *
     * @param list<string>              $sources
     * @param list<FormatImport>|null   $formats
     * @param array<string, mixed>      $paramFiltres
     *
     * @return array{0: ?Periode, 1: list<LotImport>}
     */
    private function lotsCumulesPeriodeLaPlusRecente(
        Periode $periodeSelectionnee,
        array $sources,
        ?array $formats = null,
        array $paramFiltres = [],
    ): array {
        $periodes = $this->periodesExercice($periodeSelectionnee);
        $mois = [];
        $nbLots = [];
        $lotsParPeriode = [];
        foreach ($periodes as $i => $periode) {
            $lots = $this->lotsActifs($periode->getId() ?? 0, $sources, $formats, $paramFiltres);
            $mois[$i] = $periode->getMois();
            $nbLots[$i] = count($lots);
            $lotsParPeriode[$i] = $lots;
        }

        $idx = LotsCumules::indexPeriodeRetenue($mois, $nbLots);
        if ($idx === null) {
            return [null, []];
        }

        return [$periodes[$idx], $lotsParPeriode[$idx]];
    }

    private function resoudrePeriode(?int $periodeId): ?Periode
    {
        if (null !== $periodeId) {
            $p = $this->periodeRepository->find($periodeId);

            return $p instanceof Periode ? $p : null;
        }

        /** @var list<Periode> $periodes */
        $periodes = $this->periodeRepository->createQueryBuilder('p')
            ->leftJoin('p.exercice', 'e')->addSelect('e')
            ->orderBy('e.annee', 'DESC')
            ->addOrderBy('p.mois', 'DESC')
            ->setMaxResults(1)
            ->getQuery()
            ->getResult();

        return ($periodes[0] ?? null) instanceof Periode ? $periodes[0] : null;
    }

    /**
     * @param array<string, mixed> $config
     *
     * @return array<string, mixed>
     */
    private function reponseSansPeriode(array $config, string $page, string $vue, string $affichage): array
    {
        return [
            'page' => $page,
            'titre' => $config['title'],
            'description' => $config['description'],
            'periode' => null,
            'vue' => $vue,
            'affichage' => $affichage,
            'codes' => 'agregee' === $vue ? array_map(
                static fn (string $code, string $libelle): array => [
                    'code' => $code,
                    'libelle' => $libelle,
                    'mois' => array_fill(0, 12, '0.00'),
                    'total' => '0.00',
                ],
                array_keys($config['codes']),
                array_values($config['codes']),
            ) : [],
            'totaux' => ['mois' => array_fill(0, 12, '0.00'), 'total' => '0.00'],
            'lignes' => [],
            'nombre_none' => 0,
            'message' => 'Aucune période SROT.',
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function config(string $page): array
    {
        $config = self::PAGES[$page] ?? null;
        if (\is_array($config)) {
            return $config;
        }

        throw new DonneesInvalidesException('Page de dépenses automatisées inconnue.');
    }

    private function normaliserVue(string $vue): string
    {
        $v = strtolower(trim($vue));
        if ('' === $v) {
            return 'agregee';
        }
        if (!in_array($v, ['agregee', 'detail'], true)) {
            throw new DonneesInvalidesException('Vue invalide (agregee ou detail).');
        }

        return $v;
    }

    private function normaliserAffichage(string $affichage): string
    {
        $v = strtolower(trim($affichage));
        if ('' === $v) {
            return 'mois';
        }
        if (!in_array($v, ['mois', 'cumul'], true)) {
            throw new DonneesInvalidesException('Affichage invalide (mois ou cumul).');
        }

        return $v;
    }

    private function extraireAnneeReference(?string $reference): ?int
    {
        if (null === $reference) {
            return null;
        }
        if (preg_match('/(\d{4})/', $reference, $match) !== 1) {
            return null;
        }

        return (int) $match[1];
    }

    private function moisDepuisDate(mixed $valeur): ?int
    {
        if ($valeur instanceof \DateTimeInterface) {
            return (int) $valeur->format('n');
        }
        $texte = trim((string) $valeur);
        if ('' === $texte) {
            return null;
        }
        try {
            return (int) (new \DateTimeImmutable($texte))->format('n');
        } catch (\Throwable) {
            return null;
        }
    }

    private function decimal(mixed $valeur): string
    {
        if (null === $valeur || '' === $valeur) {
            return '0.00';
        }
        if (is_string($valeur) && is_numeric($valeur)) {
            return number_format((float) $valeur, 2, '.', '');
        }
        if (is_int($valeur) || is_float($valeur)) {
            return number_format((float) $valeur, 2, '.', '');
        }

        return '0.00';
    }

    private function texte(mixed $valeur): ?string
    {
        if (null === $valeur) {
            return null;
        }
        $texte = trim((string) $valeur);

        return '' === $texte ? null : $texte;
    }

    /**
     * @param list<mixed> $valeurs
     */
    private function searchable(array $valeurs): string
    {
        $texte = implode(' ', array_map(
            static fn (mixed $v): string => trim((string) ($v ?? '')),
            $valeurs,
        ));

        return $this->normaliserTexte($texte);
    }

    private function normaliserTexte(string $texte): string
    {
        $texte = mb_strtolower(trim($texte));
        $texte = strtr($texte, [
            'é' => 'e', 'è' => 'e', 'ê' => 'e', 'ë' => 'e',
            'à' => 'a', 'â' => 'a', 'ä' => 'a',
            'î' => 'i', 'ï' => 'i',
            'ô' => 'o', 'ö' => 'o',
            'ù' => 'u', 'û' => 'u', 'ü' => 'u',
            'ç' => 'c',
        ]);

        return preg_replace('/\s+/', ' ', $texte) ?? $texte;
    }

    private function messageVide(string $page): string
    {
        return match ($page) {
            'ordonnances' => 'Aucun lot actif de règlements sur ordonnances pour cet exercice.',
            'credits-delegues' => 'Aucun lot actif ig-cdel pour cet exercice.',
            'avances' => 'Aucun lot actif ig-avances pour cet exercice.',
            'correspondants' => 'Aucun lot F10 dépenses des correspondants pour cette période.',
            default => 'Aucune donnée.',
        };
    }

    /**
     * @return array<string, mixed>
     */
    private function serialiserPeriode(Periode $periode): array
    {
        return [
            'id' => $periode->getId(),
            'exercice_annee' => $periode->getExercice()->getAnnee(),
            'mois' => $periode->getMois(),
            'mois_libelle' => Mois::tryFrom($periode->getMois())?->libelle(),
            'date_situation' => $periode->getDateSituation()?->format('Y-m-d'),
        ];
    }
}
