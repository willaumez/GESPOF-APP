<?php

declare(strict_types=1);

namespace App\Module\ServiceOperationsFinancieres\Imports\Service;

use App\Module\ServiceOperationsFinancieres\Commun\Audit\JournalAuditService;
use App\Module\ServiceOperationsFinancieres\Commun\Oracle\ScriptPoolSof;
use App\Module\ServiceOperationsFinancieres\Commun\Periode\Repository\PeriodeRepository;
use App\Module\ServiceOperationsFinancieres\Entite\Import\IgOperation;
use App\Module\ServiceOperationsFinancieres\Entite\Import\LotImport;
use App\Module\ServiceOperationsFinancieres\Entite\Periode;
use App\Module\ServiceOperationsFinancieres\Enum\FormatImport;
use App\Module\ServiceOperationsFinancieres\Enum\Mois;
use App\Module\ServiceOperationsFinancieres\Enum\StatutLotImport;
use App\Module\ServiceOperationsFinancieres\Enum\FamilleCompteExtraction;
use App\Module\ServiceOperationsFinancieres\Imports\Format\DateCellule;
use App\Module\ServiceOperationsFinancieres\Imports\Format\DateIllisibleException;
use App\Module\ServiceOperationsFinancieres\Imports\Format\LecteurExcelEnContinu;
use App\Module\ServiceOperationsFinancieres\Imports\Support\EcritureLotParPaquets;
use App\Module\ServiceOperationsFinancieres\Imports\Repository\IgOperationRepository;
use App\Module\ServiceOperationsFinancieres\Imports\Repository\LotImportRepository;
use App\Module\ServiceOperationsFinancieres\Referentiels\Service\ComptesExtractionProvider;
use App\Shared\Entite\Utilisateur;
use App\Shared\Exception\DonneesInvalidesException;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\SecurityBundle\Security;
use Symfony\Component\HttpFoundation\File\UploadedFile;

/**
 * Imports › Extractions IG › Avances au budget (F1 · VIDR → ig_operation).
 * Deux sources distinctes : 4701-5* (État) et 4706-1* (Poste).
 */
class IgAvancesBudgetService
{
    /** Colonnes de date (DateCellule) : une valeur illisible rejette la ligne, notée en anomalie du lot. */
    private const COLONNES_DATE = ['D_CPTA'];

    public const COLS_VIDR = IgReglementsTvaService::COLS_VIDR;
    public const COMPTE_ETAT = '4701-5';
    /** Motif d'un lot sans ligne (voir persisterLot). */
    public const MOTIF_LOT_VIDE = 'Aucune opération sur le compte pour la période.';
    public const COMPTE_POSTE = '4706-1';
    /** Lots des deux familles de comptes (avances de l'État, avances des postes comptables). */
    public const SOURCE_ETAT = 'ig-avances-4701';
    public const SOURCE_POSTE = 'ig-avances-4706';
    private const ETAPE = 'ig_operation';
    private const BATCH_INSERT = 250;

    public function __construct(
        private readonly ScriptPoolSof $scriptPoolSof,
        private readonly PeriodeRepository $periodeRepository,
        private readonly LotImportRepository $lotImportRepository,
        private readonly IgOperationRepository $igOperationRepository,
        private readonly LotImportService $lotImportService,
        private readonly EntityManagerInterface $em,
        private readonly Security $security,
        private readonly JournalAuditService $journalAuditService,
        private readonly ComptesExtractionProvider $comptesExtractionProvider,
        private readonly LecteurExcelEnContinu $lecteurExcel,
        private readonly EcritureLotParPaquets $ecritureLot,
    ) {
    }

    /**
     * Familles de comptes lues : compte, préfixe effectif (configuration des comptes d'extraction) et lot.
     *
     * @return list<array{compte: string, prefixe: string, source: string, libelle: string}>
     */
    public function familles(): array
    {
        return array_map(
            fn (string $compte): array => array_intersect_key($this->configCompte($compte), ['compte' => 1, 'prefixe' => 1, 'source' => 1]) + ['libelle' => $this->configCompte($compte)['source_libelle']],
            [self::COMPTE_ETAT, self::COMPTE_POSTE],
        );
    }

    private function prefixeAvance(string $type): string
    {
        $motif = $this->comptesExtractionProvider->motifCompte(FamilleCompteExtraction::AVANCES, $type);
        if ($motif !== null && $motif !== '') {
            return rtrim($motif, '%');
        }

        return $type === 'POSTE' ? self::COMPTE_POSTE : self::COMPTE_ETAT;
    }

    /**
     * @return array<string, mixed>
     */
    public function obtenirEtat(
        ?int $periodeId = null,
        string $compte = self::COMPTE_ETAT,
        int $page = 1,
        int $pageSize = 20,
    ): array {
        $page = max(1, $page);
        $pageSize = min(100, max(1, $pageSize));
        $cfg = $this->configCompte($compte);

        $periode = $this->resoudrePeriode($periodeId);
        if (!$periode instanceof Periode || $periode->getId() === null) {
            $out = $this->vide(null, $pageSize, $cfg['compte']);
            $out['message'] = 'Aucune période SROT.';

            return $out;
        }

        $comptes = $this->serialiserComptes($periode->getId());
        $lot = $this->trouverLotActif($periode->getId(), $cfg['source']);
        if (!$lot instanceof LotImport || $lot->getId() === null) {
            return $this->vide($this->serialiserPeriode($periode), $pageSize, $cfg['compte'], $comptes);
        }

        $nombre = $this->igOperationRepository->compterParLot($lot->getId());
        $pages = $nombre > 0 ? (int) ceil($nombre / $pageSize) : 0;
        if ($pages > 0 && $page > $pages) {
            $page = $pages;
        }

        $lignes = [];
        if ($nombre > 0) {
            /** @var list<IgOperation> $entites */
            $entites = $this->igOperationRepository->createQueryBuilder('o')
                ->andWhere('o.lot = :lot')
                ->setParameter('lot', $lot->getId())
                ->orderBy('o.dCpta', 'ASC')
                ->addOrderBy('o.nRegl', 'ASC')
                ->addOrderBy('o.id', 'ASC')
                ->setFirstResult(($page - 1) * $pageSize)
                ->setMaxResults($pageSize)
                ->getQuery()
                ->getResult();
            $lignes = array_map(fn (IgOperation $e): array => $this->serialiserLigne($e), $entites);
        }

        $params = $lot->getParametres();

        return [
            'periode' => $this->serialiserPeriode($periode),
            'source' => $cfg['source'],
            'format' => FormatImport::F1->value,
            'compte' => $cfg['compte'],
            'nature' => '',
            'compte_actif' => $cfg['compte'],
            'colonnes' => self::COLS_VIDR,
            'comptes' => $comptes,
            'lot' => $this->lotImportService->obtenir($lot->getId()),
            'lignes' => $lignes,
            'anomalies' => $this->lotImportService->listerAnomalies($lot->getId()),
            'nombre' => $nombre,
            'total' => $lot->getMontantTotal(),
            'premiere_date' => $params['premiere_date'] ?? null,
            'derniere_date' => $params['derniere_date'] ?? null,
            'page' => $page,
            'page_size' => $pageSize,
            'pages' => $pages,
            'message' => null,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public function importerOracle(
        string $dateDebut,
        string $dateFin,
        ?int $periodeId = null,
        string $compte = self::COMPTE_ETAT,
    ): array {
        $this->prolongerDelai();
        [$debut, $fin] = $this->validerPeriode($dateDebut, $dateFin);
        $cfg = $this->configCompte($compte);
        $periode = $this->resoudrePeriode($periodeId, $fin);
        if (!$periode instanceof Periode || $periode->getId() === null) {
            throw new DonneesInvalidesException(
                sprintf(
                    'Aucune période SROT pour %s %d.',
                    Mois::tryFrom((int) $fin->format('n'))?->libelle() ?? $fin->format('m'),
                    (int) $fin->format('Y'),
                ),
            );
        }

        try {
            $brutes = match ($cfg['compte']) {
                self::COMPTE_ETAT => $this->scriptPoolSof->extraireDepensesAvancesBudgetEtat(
                    $debut->format('d/m/Y'),
                    $fin->format('d/m/Y'),
                ),
                self::COMPTE_POSTE => $this->scriptPoolSof->extraireDepensesAvancesBudgetPoste(
                    $debut->format('d/m/Y'),
                    $fin->format('d/m/Y'),
                ),
            };
        } catch (\Throwable $e) {
            throw new DonneesInvalidesException(
                sprintf('Extraction IG avances au budget %s impossible : %s', $cfg['label_min'], $e->getMessage()),
            );
        }

        $normalisees = [];
        foreach ($brutes as $i => $ligne) {
            $rejet = $this->rejetDate($ligne, $i + 2);
            if ($rejet !== null) {
                $normalisees[] = $rejet;
                continue;
            }
            $normalisees[] = $this->normaliserLigne($ligne);
        }

        return $this->persisterLot(
            $periode,
            $normalisees,
            $debut,
            $fin,
            'oracle',
            sprintf('vidr_ig_avances_%s_%s_%s', $cfg['code'], $debut->format('Ymd'), $fin->format('Ymd')),
            null,
            $cfg['compte'],
        );
    }

    /**
     * @return array<string, mixed>
     */
    public function importerExcel(
        UploadedFile $fichier,
        string $compte,
        ?int $periodeId = null,
        ?string $dateDebut = null,
        ?string $dateFin = null,
    ): array {
        $cfg = $this->configCompte($compte);
        $periode = $this->resoudrePeriode($periodeId);
        if (!$periode instanceof Periode || $periode->getId() === null) {
            throw new DonneesInvalidesException('Aucune période SROT.');
        }

        if ($dateDebut !== null && $dateDebut !== '' && $dateFin !== null && $dateFin !== '') {
            [$debut, $fin] = $this->validerPeriode($dateDebut, $dateFin);
        } else {
            $annee = $periode->getExercice()->getAnnee();
            $mois = $periode->getMois();
            $debut = new \DateTimeImmutable(sprintf('%04d-01-01', $annee));
            $fin = (new \DateTimeImmutable(sprintf('%04d-%02d-01', $annee, $mois)))->modify('last day of this month');
        }

        $ext = strtolower($fichier->getClientOriginalExtension() ?: '');
        if (!\in_array($ext, ['xlsx', 'xls', 'csv'], true)) {
            throw new DonneesInvalidesException('Fichier attendu : Excel (.xlsx / .xls) ou CSV.');
        }

        // Lecture en continu : les en-têtes d'abord, puis les lignes au fil de l'écriture du lot. Classeur à
        // plusieurs feuilles : celle du compte demandé (voir feuilleDuCompte).
        $feuille = $this->feuilleDuCompte($fichier->getPathname(), $ext, $cfg['prefixe']);
        $lignes = $this->lignesDeLaFeuille($fichier->getPathname(), $ext, $feuille);
        $headerRow = null;
        while ($lignes->valid()) {
            $map = $this->mapperEnTetes(array_map(static fn ($c) => (string) ($c ?? ''), $lignes->current()));
            if (isset($map['M_REGL']) && (isset($map['C_IT']) || isset($map['N_REGL']))) {
                $headerRow = $map;
                break;
            }
            $lignes->next();
        }
        if ($headerRow === null) {
            throw new DonneesInvalidesException(
                'En-têtes VIDR introuvables (attendu C_IT, N_REGL, M_REGL…).',
            );
        }

        $normalisees = (function () use ($lignes, $headerRow): \Generator {
            foreach (EcritureLotParPaquets::suite($lignes) as $numero => $row) {
                if ($this->ligneVide($row)) {
                    continue;
                }
                $assoc = [];
                foreach ($headerRow as $col => $idx) {
                    $assoc[$col] = $row[$idx] ?? null;
                }
                $rejet = $this->rejetDate($assoc, $numero);
                if ($rejet !== null) {
                    yield $rejet;
                    continue;
                }
                $normalisee = $this->normaliserLigne($assoc);
                $normalisee['_ligne_source'] = $numero;
                yield $normalisee;
            }
        })();

        return $this->persisterLot(
            $periode,
            $normalisees,
            $debut,
            $fin,
            'excel',
            $fichier->getClientOriginalName() ?: sprintf('vidr_ig_avances_%s.xlsx', $cfg['code']),
            hash_file('sha256', $fichier->getPathname()) ?: null,
            $cfg['compte'],
        );
    }

    /** La mémoire ne dépend plus de la taille du fichier (lecture et écriture en continu) : seul le délai est prolongé. */
    private function prolongerDelai(): void
    {
        @set_time_limit(300);
    }

    /**
     * Contrôle des lignes au fil de la lecture et écriture du lot par paquets (EcritureLotParPaquets).
     *
     * @param iterable<int, array<string, mixed>> $lignes
     *
     * @return array<string, mixed>
     */
    private function persisterLot(
        Periode $periode,
        iterable $lignes,
        \DateTimeImmutable $debut,
        \DateTimeImmutable $fin,
        string $mode,
        string $fichierNom,
        ?string $fichierSha,
        string $compte,
    ): array {
        $this->prolongerDelai();
        $cfg = $this->configCompte($compte);
        $pid = $periode->getId() ?? 0;
        $acteur = $this->acteur();

        $anomalies = [];
        $total = '0.00';
        $premiere = null;
        $derniere = null;

        $lues = 0;
        $acceptees = (function () use ($lignes, $cfg, &$anomalies, &$total, &$premiere, &$derniere, &$lues): \Generator {
            foreach ($lignes as $i => $l) {
                ++$lues;
                $numLigne = (int) ($l['_ligne_source'] ?? $i + 2);
                if (isset($l['_rejet'])) {
                    $anomalies[] = ['ligne' => $numLigne] + $l['_rejet'];
                    continue;
                }
                $compteLigne = $this->normaliserCompte((string) ($l['c_it'] ?? ''));
                if (!str_starts_with($compteLigne, $cfg['prefixe'])) {
                    $anomalies[] = [
                        'ligne' => $numLigne,
                        'colonne' => 'C_IT',
                        'motif' => sprintf('Compte différent de %s* (« %s ») — ligne rejetée', $cfg['prefixe'], $compteLigne),
                    ];
                    continue;
                }
                $l['c_it'] = $compteLigne;

                $total = bcadd($total, (string) ($l['m_regl'] ?? '0.00'), 2);
                $dat = $l['d_cpta_obj'] ?? null;
                if ($dat instanceof \DateTimeImmutable) {
                    if ($premiere === null || $dat < $premiere) {
                        $premiere = $dat;
                    }
                    if ($derniere === null || $dat > $derniere) {
                        $derniere = $dat;
                    }
                }
                yield $l;
            }
        })();

        $lot = new LotImport($periode, FormatImport::F1, [
            'source' => $cfg['source'],
            'source_libelle' => $cfg['source_libelle'],
            'etape' => self::ETAPE,
            'compte' => $cfg['compte'],
            'compte_prefixe' => $cfg['prefixe'],
            'code' => $cfg['code'],
            'mode' => $mode,
            'date_debut' => $debut->format('Y-m-d'),
            'date_fin' => $fin->format('Y-m-d'),
            'premiere_date' => null,
            'derniere_date' => null,
        ]);
        $lot->setMontantTotal('0.00');
        $lot->setFichierNom($fichierNom);
        if ($fichierSha !== null) {
            $lot->setFichierSha256($fichierSha);
        }
        if ($acteur instanceof Utilisateur) {
            $lot->setImportePar($acteur);
        }

        ['lot_id' => $lotId, 'nb_lignes' => $nbAcceptees] = $this->ecritureLot->ecrire(
            $lot,
            $cfg['source'],
            $acceptees,
            fn (int $id, array $paquet): int => $this->insererOperationsSql($id, $paquet),
            function () use (&$anomalies, &$total, &$premiere, &$derniere, &$lues): array {
                return [
                    'montant_total' => $total,
                    'parametres' => ['premiere_date' => $premiere?->format('Y-m-d'), 'derniere_date' => $derniere?->format('Y-m-d')],
                    'anomalies' => $anomalies,
                    // Compte sans opération (4706-1 en 2025) : fichier sans ligne ou extraction vide, lot vide
                    // accepté. Des lignes toutes rejetées (autre compte, date illisible) restent refusées.
                    'lot_vide' => $lues === 0 ? self::MOTIF_LOT_VIDE : null,
                ];
            },
        );

        $this->journalAuditService->enregistrer(
            'IMPORTER',
            'ig_operation',
            'ig-avances/'.$cfg['code'].'/'.$pid,
            $acteur,
            null,
            [
                'mode' => $mode,
                'lot_id' => $lotId,
                'compte' => $cfg['compte'],
                'nb_lignes' => $nbAcceptees,
                'nb_anomalies' => \count($anomalies),
                'montant_total' => $total,
            ],
        );

        $etat = $this->obtenirEtat($pid, $cfg['compte'], 1, 20);
        $etat['nb_anomalies'] = \count($anomalies);

        return $etat;
    }

    /**
     * @param list<array<string, mixed>> $lignes
     */
    private function insererOperationsSql(int $lotId, array $lignes): int
    {
        if ($lignes === []) {
            return 0;
        }

        $conn = $this->em->getConnection();
        $cols = 'lot_id, c_pca, d_cpta, n_regl, n_lig_r, c_typ_op, n_op, c_guic, n_mattir, l_np, c_ope, c_it, c_nat, c_ref1, c_ref2, m_regl, c_nop, c_mdr, n_cheq, c_cais, l_tiers';
        $inseres = 0;

        foreach (array_chunk($lignes, self::BATCH_INSERT) as $chunk) {
            $placeholders = [];
            $params = [];
            $i = 0;
            foreach ($chunk as $l) {
                $placeholders[] = sprintf(
                    '(:lot%d,:c_pca%d,:d_cpta%d,:n_regl%d,:n_lig_r%d,:c_typ_op%d,:n_op%d,:c_guic%d,:n_mattir%d,:l_np%d,:c_ope%d,:c_it%d,:c_nat%d,:c_ref1%d,:c_ref2%d,:m_regl%d,:c_nop%d,:c_mdr%d,:n_cheq%d,:c_cais%d,:l_tiers%d)',
                    $i, $i, $i, $i, $i, $i, $i, $i, $i, $i, $i, $i, $i, $i, $i, $i, $i, $i, $i, $i, $i,
                );
                $params["lot$i"] = $lotId;
                $params["c_pca$i"] = $this->tronquer((string) ($l['c_pca'] ?? ''), 16);
                $params["d_cpta$i"] = $this->dateSql($l['d_cpta_obj'] ?? null);
                $params["n_regl$i"] = $this->tronquer((string) ($l['n_regl'] ?? ''), 32);
                $params["n_lig_r$i"] = isset($l['n_lig_r']) && $l['n_lig_r'] !== '' && $l['n_lig_r'] !== null
                    ? (int) $l['n_lig_r'] : null;
                $params["c_typ_op$i"] = $this->tronquer((string) ($l['c_typ_op'] ?? ''), 16);
                $params["n_op$i"] = $this->tronquer((string) ($l['n_op'] ?? ''), 32);
                $params["c_guic$i"] = $this->tronquer((string) ($l['c_guic'] ?? ''), 32);
                $params["n_mattir$i"] = $this->tronquer((string) ($l['n_mattir'] ?? ''), 64);
                $params["l_np$i"] = $this->tronquer((string) ($l['l_np'] ?? ''), 255);
                $params["c_ope$i"] = $this->tronquer((string) ($l['c_ope'] ?? ''), 32);
                $params["c_it$i"] = $this->tronquer((string) ($l['c_it'] ?? ''), 32);
                $params["c_nat$i"] = $this->tronquer((string) ($l['c_nat'] ?? ''), 32);
                $params["c_ref1$i"] = $this->tronquer((string) ($l['c_ref1'] ?? ''), 64);
                $params["c_ref2$i"] = $this->tronquer((string) ($l['c_ref2'] ?? ''), 64);
                $params["m_regl$i"] = (string) ($l['m_regl'] ?? '0.00');
                $params["c_nop$i"] = $this->tronquer((string) ($l['c_nop'] ?? ''), 8);
                $params["c_mdr$i"] = $this->tronquer((string) ($l['c_mdr'] ?? ''), 16);
                $params["n_cheq$i"] = $this->tronquer((string) ($l['n_cheq'] ?? ''), 64);
                $params["c_cais$i"] = $this->tronquer((string) ($l['c_cais'] ?? ''), 32);
                $params["l_tiers$i"] = $this->tronquer((string) ($l['l_tiers'] ?? ''), 255);
                ++$i;
            }

            $conn->executeStatement(
                'INSERT INTO sof_ig_operation ('.$cols.') VALUES '.implode(',', $placeholders),
                $params,
            );
            $inseres += \count($chunk);
        }

        return $inseres;
    }

    /**
     * @return array<string, mixed>
     */
    private function vide(?array $periode, int $pageSize, string $compte, ?array $comptes = null): array
    {
        return [
            'periode' => $periode,
            'source' => $this->configCompte($compte)['source'],
            'format' => FormatImport::F1->value,
            'compte' => $compte,
            'nature' => '',
            'compte_actif' => $compte,
            'colonnes' => self::COLS_VIDR,
            'comptes' => $comptes ?? [],
            'lot' => null,
            'lignes' => [],
            'anomalies' => [],
            'nombre' => 0,
            'total' => '0.00',
            'premiere_date' => null,
            'derniere_date' => null,
            'page' => 1,
            'page_size' => $pageSize,
            'pages' => 0,
            'message' => null,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function serialiserLigne(IgOperation $e): array
    {
        return [
            'id' => $e->getId(),
            'c_pca' => $e->getCPca(),
            'd_cpta' => $e->getDCpta()?->format('Y-m-d'),
            'n_regl' => $e->getNRegl(),
            'n_lig_r' => $e->getNLigR(),
            'c_typ_op' => $e->getCTypOp(),
            'n_op' => $e->getNOp(),
            'c_guic' => $e->getCGuic(),
            'n_mattir' => $e->getNMattir(),
            'l_np' => $e->getLNp(),
            'c_ope' => $e->getCOpe(),
            'c_it' => $e->getCIt(),
            'c_nat' => $e->getCNat(),
            'c_ref1' => $e->getCRef1(),
            'c_ref2' => $e->getCRef2(),
            'm_regl' => $e->getMRegl(),
            'c_nop' => $e->getCNop(),
            'c_mdr' => $e->getCMdr(),
            'n_cheq' => $e->getNCheq(),
            'c_cais' => $e->getCCais(),
            'l_tiers' => $e->getLTiers(),
        ];
    }

    /**
     * @param array<string, mixed> $ligne
     *
     * @return array<string, mixed>
     */
    private function normaliserLigne(array $ligne): array
    {
        $date = $this->parserDate($this->cellule($ligne, 'D_CPTA'));

        return [
            'c_pca' => $this->texte($this->cellule($ligne, 'C_PCA')),
            'd_cpta_obj' => $date,
            'n_regl' => $this->texte($this->cellule($ligne, 'N_REGL')),
            'n_lig_r' => $this->entier($this->cellule($ligne, 'N_LIG_R')),
            'c_typ_op' => $this->texte($this->cellule($ligne, 'C_TYP_OP')),
            'n_op' => $this->texte($this->cellule($ligne, 'N_OP')),
            'c_guic' => $this->texte($this->cellule($ligne, 'C_GUIC')),
            'n_mattir' => $this->texte($this->cellule($ligne, 'N_MATTIR')),
            'l_np' => $this->texte($this->cellule($ligne, 'L_NP')),
            'c_ope' => $this->texte($this->cellule($ligne, 'C_OPE')),
            'c_it' => $this->texte($this->cellule($ligne, 'C_IT')),
            'c_nat' => $this->texte($this->cellule($ligne, 'C_NAT')),
            'c_ref1' => $this->texte($this->cellule($ligne, 'C_REF1')),
            'c_ref2' => $this->texte($this->cellule($ligne, 'C_REF2')),
            'm_regl' => $this->montant($this->cellule($ligne, 'M_REGL')),
            'c_nop' => $this->texte($this->cellule($ligne, 'C_NOP')),
            'c_mdr' => $this->texte($this->cellule($ligne, 'C_MDR')),
            'n_cheq' => $this->texte($this->cellule($ligne, 'N_CHEQ')),
            'c_cais' => $this->texte($this->cellule($ligne, 'C_CAIS')),
            'l_tiers' => $this->texte($this->cellule($ligne, 'L_TIERS')),
        ];
    }

    /**
     * @param list<string> $cells
     *
     * @return array<string, int>
     */
    private function mapperEnTetes(array $cells): array
    {
        $map = [];
        foreach ($cells as $i => $raw) {
            $norm = strtoupper(trim($raw));
            $norm = strtr($norm, ['É' => 'E', 'È' => 'E', 'Ê' => 'E', 'À' => 'A', 'Ù' => 'U', 'Ô' => 'O', 'Î' => 'I', 'Ç' => 'C']);
            $norm = trim(preg_replace('/[^A-Z0-9]+/', '_', $norm) ?? $norm, '_');
            if ($norm === '' || !\in_array($norm, self::COLS_VIDR, true) || isset($map[$norm])) {
                continue;
            }
            $map[$norm] = $i;
        }

        return $map;
    }

    /**
     * @param list<mixed> $row
     */
    private function ligneVide(array $row): bool
    {
        foreach ($row as $c) {
            if (trim((string) ($c ?? '')) !== '') {
                return false;
            }
        }

        return true;
    }

    private function normaliserCompte(string $v): string
    {
        $v = trim((string) preg_replace('/\s+/', '', $v));

        return str_replace('_', '-', $v);
    }

    /**
     * @return list<LotImport>
     */
    private function listerLotsActifs(int $periodeId, string $source): array
    {
        /** @var list<LotImport> $candidats */
        $candidats = $this->lotImportRepository->createQueryBuilder('l')
            ->andWhere('IDENTITY(l.periode) = :pid')
            ->andWhere('l.format = :format')
            ->andWhere('l.statut = :actif')
            ->setParameter('pid', $periodeId)
            ->setParameter('format', FormatImport::F1)
            ->setParameter('actif', StatutLotImport::ACTIF)
            ->orderBy('l.importeLe', 'DESC')
            ->getQuery()
            ->getResult();

        return array_values(array_filter(
            $candidats,
            static fn (LotImport $l): bool => ($l->getParametres()['source'] ?? null) === $source,
        ));
    }

    private function trouverLotActif(int $periodeId, string $source): ?LotImport
    {
        return $this->listerLotsActifs($periodeId, $source)[0] ?? null;
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function serialiserComptes(int $periodeId): array
    {
        $out = [];
        foreach ([self::COMPTE_ETAT, self::COMPTE_POSTE] as $compte) {
            $cfg = $this->configCompte($compte);
            $lot = $this->trouverLotActif($periodeId, $cfg['source']);
            $params = $lot?->getParametres() ?? [];
            $lotId = $lot?->getId();

            $out[] = [
                'compte' => $cfg['compte'],
                'prefixe' => $cfg['prefixe'],
                'code' => $cfg['code'],
                'label' => $cfg['label'],
                'source' => $cfg['source'],
                'lot' => $lotId !== null ? $this->lotImportService->obtenir($lotId) : null,
                'nombre' => $lotId !== null ? $this->igOperationRepository->compterParLot($lotId) : 0,
                'total' => $lot?->getMontantTotal() ?? '0.00',
                'premiere_date' => $params['premiere_date'] ?? null,
                'derniere_date' => $params['derniere_date'] ?? null,
                'nb_anomalies' => $lot?->getAnomalies()->count() ?? 0,
            ];
        }

        return $out;
    }

    /**
     * @return array{
     *   compte: string,
     *   prefixe: string,
     *   code: string,
     *   label: string,
     *   label_min: string,
     *   source: string,
     *   source_libelle: string
     * }
     */
    private function configCompte(string $compte): array
    {
        $cle = $this->cleAvance(trim($compte));
        $prefixeEtat = $this->prefixeAvance('ETAT');
        $prefixePoste = $this->prefixeAvance('POSTE');

        return match ($cle) {
            self::COMPTE_ETAT => [
                'compte' => self::COMPTE_ETAT,
                'prefixe' => $prefixeEtat,
                'code' => '4701',
                'label' => 'État',
                'label_min' => 'État',
                'source' => self::SOURCE_ETAT,
                'source_libelle' => sprintf('Avances au budget — État (%s*)', $prefixeEtat),
            ],
            self::COMPTE_POSTE => [
                'compte' => self::COMPTE_POSTE,
                'prefixe' => $prefixePoste,
                'code' => '4706',
                'label' => 'Poste',
                'label_min' => 'Poste',
                'source' => self::SOURCE_POSTE,
                'source_libelle' => sprintf('Avances au budget — Poste (%s*)', $prefixePoste),
            ],
            default => throw new DonneesInvalidesException(
                sprintf('Compte invalide (attendu %s ou %s).', $prefixeEtat, $prefixePoste),
            ),
        };
    }

    /** Normalise une saisie / motif DB vers la clé script ETAT|POSTE. */
    private function cleAvance(string $compte): string
    {
        $c = rtrim($compte, '%');
        $etat = $this->prefixeAvance('ETAT');
        $poste = $this->prefixeAvance('POSTE');
        if ($c === self::COMPTE_ETAT || $c === $etat || str_starts_with($c, '4701-5')) {
            return self::COMPTE_ETAT;
        }
        if ($c === self::COMPTE_POSTE || $c === $poste || str_starts_with($c, '4706-1')) {
            return self::COMPTE_POSTE;
        }

        return $c;
    }

    private function dateSql(mixed $v): ?string
    {
        return $v instanceof \DateTimeInterface ? $v->format('Y-m-d') : null;
    }

    private function tronquer(string $v, int $max): ?string
    {
        $v = trim($v);
        if ($v === '') {
            return null;
        }

        return mb_strlen($v) > $max ? mb_substr($v, 0, $max) : $v;
    }

    private function resoudrePeriode(?int $periodeId, ?\DateTimeImmutable $dateRef = null): ?Periode
    {
        if ($periodeId !== null) {
            $p = $this->periodeRepository->find($periodeId);

            return $p instanceof Periode ? $p : null;
        }
        if ($dateRef instanceof \DateTimeImmutable) {
            return $this->periodeRepository->trouver(
                (int) $dateRef->format('Y'),
                (int) $dateRef->format('n'),
            );
        }

        /** @var list<Periode> $periodes */
        $periodes = $this->periodeRepository->createQueryBuilder('p')
            ->orderBy('p.exercice', 'DESC')
            ->addOrderBy('p.mois', 'DESC')
            ->setMaxResults(1)
            ->getQuery()
            ->getResult();

        return ($periodes[0] ?? null) instanceof Periode ? $periodes[0] : null;
    }

    /**
     * @return array{0: \DateTimeImmutable, 1: \DateTimeImmutable}
     */
    private function validerPeriode(string $dateDebut, string $dateFin): array
    {
        $debut = $this->parserDate(trim($dateDebut));
        $fin = $this->parserDate(trim($dateFin));
        if (!$debut instanceof \DateTimeImmutable || !$fin instanceof \DateTimeImmutable) {
            throw new DonneesInvalidesException('Dates invalides (attendu AAAA-MM-JJ).');
        }
        if ($fin < $debut) {
            throw new DonneesInvalidesException('La date de fin doit être ≥ date de début.');
        }

        return [$debut, $fin];
    }

    /**
     * Ligne rejetée si une de ses dates est illisible (DateCellule) : elle part en anomalie du lot.
     *
     * @param array<string, mixed> $ligne
     *
     * @return array{_ligne_source: int, _rejet: array{colonne: string, motif: string}}|null
     */
    private function rejetDate(array $ligne, int $numero): ?array
    {
        $illisible = DateCellule::premiereIllisible($ligne, self::COLONNES_DATE);

        return $illisible === null ? null : ['_ligne_source' => $numero, '_rejet' => ['colonne' => $illisible['colonne'], 'motif' => DateCellule::motifRejet($illisible['colonne'], $illisible['valeur'])]];
    }

    /**
     * Feuille du compte demandé dans un classeur à plusieurs feuilles : la première dont la première ligne
     * de données porte ce compte ; à défaut, la première aux en-têtes VIDR sans ligne (compte sans
     * opération). Null : feuille active (fichier à une feuille, ou rien de trouvé).
     */
    private function feuilleDuCompte(string $chemin, string $extension, string $prefixe): ?int
    {
        $sansLigne = null;
        $nb = 0;
        foreach ($this->lecteurExcel->feuilles($chemin, $extension) as $feuille) {
            ++$nb;
            $enTetes = null;
            foreach ($feuille['lignes'] as $row) {
                if ($enTetes === null) {
                    $map = $this->mapperEnTetes(array_map(static fn ($c) => (string) ($c ?? ''), $row));
                    if (isset($map['M_REGL'], $map['C_IT'])) {
                        $enTetes = $map;
                    }
                    continue;
                }
                if ($this->ligneVide($row)) {
                    continue;
                }
                if (str_starts_with($this->normaliserCompte((string) ($row[$enTetes['C_IT']] ?? '')), $prefixe)) {
                    return $feuille['index'];
                }
                continue 2;
            }
            if ($enTetes !== null) {
                $sansLigne ??= $feuille['index'];
            }
        }

        return $nb > 1 ? $sansLigne : null;
    }

    /**
     * @return \Generator<int, list<string|int|float|bool|null>>
     */
    private function lignesDeLaFeuille(string $chemin, string $extension, ?int $index): \Generator
    {
        if ($index === null) {
            yield from $this->lecteurExcel->lignes($chemin, $extension);

            return;
        }
        foreach ($this->lecteurExcel->feuilles($chemin, $extension) as $feuille) {
            if ($feuille['index'] === $index) {
                yield from $feuille['lignes'];

                return;
            }
        }
    }

    /** Date lue par DateCellule ; null si vide (les lignes aux dates illisibles sont déjà rejetées). */
    private function parserDate(mixed $v): ?\DateTimeImmutable
    {
        try {
            return DateCellule::lire($v);
        } catch (DateIllisibleException) {
            return null;
        }
    }

    /**
     * @return array<string, mixed>
     */
    private function serialiserPeriode(Periode $p): array
    {
        $mois = $p->getMois();

        return [
            'id' => $p->getId(),
            'mois' => $mois,
            'exercice_annee' => $p->getExercice()->getAnnee(),
            'mois_libelle' => Mois::tryFrom($mois)?->libelle(),
        ];
    }

    private function acteur(): ?Utilisateur
    {
        $u = $this->security->getUser();

        return $u instanceof Utilisateur ? $u : null;
    }

    /** @param array<string, mixed> $ligne */
    private function cellule(array $ligne, string $cle): mixed
    {
        foreach ($ligne as $nom => $valeur) {
            if (strcasecmp((string) $nom, $cle) === 0) {
                return $valeur;
            }
        }

        return null;
    }

    private function texte(mixed $v): ?string
    {
        if ($v === null) {
            return null;
        }

        $t = trim((string) $v);
        if ($t === '') {
            return null;
        }
        if (is_numeric($t) && str_contains($t, '.')) {
            $f = (float) $t;
            if (abs($f - round($f)) < 1e-9) {
                $t = (string) (int) round($f);
            }
        }

        return $t;
    }

    private function entier(mixed $v): ?int
    {
        return ($v !== null && $v !== '' && is_numeric($v)) ? (int) $v : null;
    }

    private function montant(mixed $v): string
    {
        if ($v === null || $v === '') {
            return '0.00';
        }
        if (\is_int($v) || \is_float($v)) {
            return number_format((float) $v, 2, '.', '');
        }

        $s = preg_replace('/[\s\x{00A0}\x{202F}\']+/u', '', (string) $v) ?? '';
        $s = str_replace(',', '.', $s);

        return is_numeric($s) ? number_format((float) $s, 2, '.', '') : '0.00';
    }
}
