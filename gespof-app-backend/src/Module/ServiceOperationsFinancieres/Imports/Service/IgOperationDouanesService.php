<?php

declare(strict_types=1);

namespace App\Module\ServiceOperationsFinancieres\Imports\Service;

use App\Module\ServiceOperationsFinancieres\Commun\Audit\JournalAuditService;
use App\Module\ServiceOperationsFinancieres\Commun\Oracle\OracleLectureDirecteService;
use App\Module\ServiceOperationsFinancieres\Commun\Oracle\ScriptPoolSof;
use App\Module\ServiceOperationsFinancieres\Commun\Periode\Repository\PeriodeRepository;
use App\Module\ServiceOperationsFinancieres\Commun\Support\PlageDates;
use App\Module\ServiceOperationsFinancieres\Entite\Import\IgOperation;
use App\Module\ServiceOperationsFinancieres\Entite\Import\LotImport;
use App\Module\ServiceOperationsFinancieres\Entite\Import\MontantSaisiCompte;
use App\Module\ServiceOperationsFinancieres\Entite\Periode;
use App\Module\ServiceOperationsFinancieres\Entite\Recette\CompteDouane;
use App\Module\ServiceOperationsFinancieres\Entite\Recette\Rapprochement;
use App\Module\ServiceOperationsFinancieres\Enum\DomaineRapprochement;
use App\Module\ServiceOperationsFinancieres\Enum\FamilleCompteExtraction;
use App\Module\ServiceOperationsFinancieres\Enum\FormatImport;
use App\Module\ServiceOperationsFinancieres\Enum\Mois;
use App\Module\ServiceOperationsFinancieres\Enum\SensMontantCompte;
use App\Module\ServiceOperationsFinancieres\Enum\StatutLotImport;
use App\Module\ServiceOperationsFinancieres\Enum\TypeCompteDouane;
use App\Module\ServiceOperationsFinancieres\Imports\Repository\IgOperationRepository;
use App\Module\ServiceOperationsFinancieres\Imports\Repository\LotImportRepository;
use App\Module\ServiceOperationsFinancieres\Imports\Repository\MontantSaisiCompteRepository;
use App\Module\ServiceOperationsFinancieres\Recettes\Douanes\CompteDouaneRepository;
use App\Module\ServiceOperationsFinancieres\Recettes\Douanes\RecettesDouanieresService;
use App\Module\ServiceOperationsFinancieres\Recettes\RapprochementRepository;
use App\Module\ServiceOperationsFinancieres\Referentiels\Service\ComptesExtractionProvider;
use App\Shared\Entite\Utilisateur;
use App\Shared\Exception\DonneesInvalidesException;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\SecurityBundle\Security;

/**
 * Imports › Extractions IG › Comptes douanes.
 * — F1 : opérations VIDR → ig_operation (4784-*, 1812-*, hors RUSID)
 * — F8 : RUSID 4663-218 → montant_saisi_compte
 */
class IgOperationDouanesService
{
    private const SOURCE = 'ig-douanes';
    private const ETAPE = 'ig_operation';
    private const COMPTE_RUSID = '4663-218';

    public function __construct(
        private readonly ScriptPoolSof $scriptPoolSof,
        private readonly CompteDouaneRepository $compteDouaneRepository,
        private readonly PeriodeRepository $periodeRepository,
        private readonly LotImportRepository $lotImportRepository,
        private readonly IgOperationRepository $igOperationRepository,
        private readonly MontantSaisiCompteRepository $montantSaisiCompteRepository,
        private readonly LotImportService $lotImportService,
        private readonly EntityManagerInterface $em,
        private readonly Security $security,
        private readonly JournalAuditService $journalAuditService,
        private readonly ComptesExtractionProvider $comptesExtractionProvider,
        private readonly RecettesDouanieresService $recettesDouanieresService,
        private readonly OracleLectureDirecteService $oracleLecture,
        private readonly RapprochementRepository $rapprochementRepository,
    ) {
    }

    /**
     * Grille compte × montant (Oracle live, sans lot).
     *
     * @return array<string, mixed>
     */
    public function listerGrille(?int $periodeId = null, ?PlageDates $plage = null): array
    {
        $periode = $plage?->periode ?? $this->resoudrePeriode($periodeId);
        if (!$periode instanceof Periode || $periode->getId() === null) {
            return [
                'periode' => null,
                'lignes' => [],
                'rusid' => null,
                'message' => 'Aucune période SROT.',
                'source' => 'oracle_live',
            ];
        }

        $debut = $plage?->debutIso() ?? $this->debutMoisIso($periode);
        $fin = $plage?->finIso() ?? $this->finMoisIso($periode);

        $montants = [];
        $nombres = [];
        $rusidMontant = '0.00';
        try {
            // Import : toujours une lecture Oracle fraîche (pas le cache de la page).
            $extraction = $this->recettesDouanieresService->extraireLot($debut, $fin, relireOracle: true);
            foreach ($extraction['comptes'] ?? [] as $entree) {
                $cp = (string) ($entree['compte'] ?? '');
                if ($cp === '') {
                    continue;
                }
                $somme = '0.00';
                $nb = 0;
                foreach ($entree['operations'] ?? [] as $op) {
                    $somme = bcadd($somme, (string) ($op['m_regl'] ?? $op['m_oper'] ?? '0'), 2);
                    ++$nb;
                }
                foreach ($entree['rusid'] ?? [] as $op) {
                    $somme = bcadd($somme, (string) ($op['m_oper'] ?? '0'), 2);
                    ++$nb;
                }
                if ($cp === self::COMPTE_RUSID) {
                    $rusidMontant = $somme;
                } else {
                    $montants[$cp] = $somme;
                    $nombres[$cp] = $nb;
                }
            }
        } catch (\Throwable) {
            // grille vide si Oracle indisponible
        }

        $lignes = [];
        foreach ($this->comptesHorsRusid() as $c) {
            $bancaireSeulement = $this->estBancaireSeulement($c);
            $lignes[] = [
                'compte' => $c->getCompte(),
                'libelle' => $c->getLibelleCompte(),
                'type' => $c->getType()->value,
                'type_libelle' => $c->getType()->libelle(),
                'montant' => $montants[$c->getCompte()] ?? '0.00',
                'nb_lignes' => $nombres[$c->getCompte()] ?? 0,
                'operations' => $bancaireSeulement ? 'Bancaires seulement' : 'Toutes',
                'bancaire_seulement' => $bancaireSeulement,
                'lot' => null,
            ];
        }

        return [
            'periode' => $this->serialiserPeriode($periode),
            'lignes' => $lignes,
            'rusid' => [
                'compte' => self::COMPTE_RUSID,
                'libelle' => 'RUSID',
                'montant' => $rusidMontant,
                'sens' => SensMontantCompte::RECETTE->value,
                'source' => 'oracle_live',
            ],
            'message' => null,
            'source' => 'oracle_live',
            'plage' => ['debut' => $debut, 'fin' => $fin],
        ];
    }

    /**
     * Détail opérations d'un compte + rapprochement.
     * PG d’abord (sof_oracle_snapshot après Actualiser) — Oracle live seulement si force=true.
     *
     * @return array<string, mixed>
     */
    public function obtenirCompte(
        string $compte,
        ?int $periodeId = null,
        int $page = 1,
        int $pageSize = 100,
        ?PlageDates $plage = null,
        bool $force = false,
    ): array {
        $compte = trim($compte);
        $def = $this->exigerCompteHorsRusid($compte);
        $page = max(1, $page);
        $pageSize = min(200, max(1, $pageSize));
        $periode = $plage?->periode ?? $this->resoudrePeriode($periodeId);
        if (!$periode instanceof Periode || $periode->getId() === null) {
            throw new DonneesInvalidesException('Aucune période SROT.');
        }

        $debutIso = $plage?->debutIso() ?? $this->debutMoisIso($periode);
        $finIso = $plage?->finIso() ?? $this->finMoisIso($periode);
        $debut = $plage?->debut ?? new \DateTimeImmutable($debutIso);
        $fin = $plage?->fin ?? new \DateTimeImmutable($finIso);
        $plageMois = new PlageDates($debut, $fin, $periode);

        $source = 'postgres';
        $ops = $this->operationsDepuisSnapshot($compte, $plageMois);

        if ($ops === [] && $force) {
            try {
                $extrait = $this->recettesDouanieresService->extraireCompte($debutIso, $finIso, $compte, true);
                $ops = $extrait['operations'] ?? [];
                $source = 'oracle_live';
            } catch (\Throwable $e) {
                throw new DonneesInvalidesException(
                    sprintf('Lecture Oracle compte %s impossible : %s', $compte, $e->getMessage()),
                );
            }
        }

        // Tri par date comptable précise (enregistrée avec l’extraction).
        usort($ops, static function (array $a, array $b): int {
            return strcmp((string) ($a['d_cpta'] ?? ''), (string) ($b['d_cpta'] ?? ''));
        });

        $nombre = \count($ops);
        $pages = $nombre > 0 ? (int) ceil($nombre / $pageSize) : 0;
        if ($pages > 0 && $page > $pages) {
            $page = $pages;
        }
        $slice = $nombre > 0
            ? \array_slice($ops, ($page - 1) * $pageSize, $pageSize)
            : [];

        $total = '0.00';
        foreach ($ops as $op) {
            $total = bcadd($total, (string) ($op['m_regl'] ?? $op['m_oper'] ?? '0'), 2);
        }

        $lignes = [];
        foreach ($slice as $i => $op) {
            $lignes[] = [
                'id' => $op['id'] ?? sprintf('%s-%d', $compte, ($page - 1) * $pageSize + $i),
                'c_pca' => $op['c_pca'] ?? null,
                'd_cpta' => $op['d_cpta'] ?? null,
                'n_regl' => $op['n_regl'] ?? null,
                'n_lig_r' => $op['n_lig_r'] ?? null,
                'c_typ_op' => $op['c_typ_op'] ?? null,
                'n_op' => $op['n_op'] ?? null,
                'c_guic' => $op['c_guic'] ?? null,
                'n_mattir' => $op['n_mattir'] ?? null,
                'l_np' => $op['l_np'] ?? null,
                'c_ope' => $op['c_ope'] ?? null,
                'c_it' => $op['c_it'] ?? null,
                'c_nat' => $op['c_nat'] ?? null,
                'c_ref1' => $op['c_ref1'] ?? null,
                'c_ref2' => $op['c_ref2'] ?? null,
                'm_regl' => $op['m_regl'] ?? $op['m_oper'] ?? null,
                'c_nop' => $op['c_nop'] ?? null,
                'c_mdr' => $op['c_mdr'] ?? null,
                'n_cheq' => $op['n_cheq'] ?? null,
                'c_cais' => $op['c_cais'] ?? null,
                'l_tiers' => $op['l_tiers'] ?? null,
            ];
        }

        $rappro = $this->rapprochementRepository->trouver(
            (int) $periode->getId(),
            DomaineRapprochement::DOUANE,
            $compte,
        );

        $message = null;
        if ($nombre === 0) {
            $message = $force
                ? 'Aucune opération.'
                : 'Aucune opération en cache Postgres — lancez Actualiser sur le rapprochement du mois.';
        }

        return [
            'periode' => $this->serialiserPeriode($periode),
            'compte' => $compte,
            'libelle' => $def->getLibelleCompte(),
            'lot' => null,
            'lignes' => $lignes,
            'nombre' => $nombre,
            'total' => $total,
            'page' => $page,
            'page_size' => $pageSize,
            'pages' => $pages,
            'message' => $message,
            'source' => $source,
            'plage' => ['debut' => $debutIso, 'fin' => $finIso],
            'rapprochement' => $this->serialiserRapprochementDetail($rappro, $compte, $def->getLibelleCompte()),
        ];
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function operationsDepuisSnapshot(string $compte, PlageDates $plage): array
    {
        try {
            $snap = $this->oracleLecture->lireToutes('ig-douanes', $plage, false);
        } catch (\Throwable) {
            return [];
        }

        $ops = [];
        foreach ($snap['lignes'] ?? [] as $op) {
            if (!\is_array($op)) {
                continue;
            }
            $cp = (string) ($op['_compte'] ?? $op['compte'] ?? '');
            if ($cp !== $compte) {
                continue;
            }
            $ops[] = $op;
        }

        return $ops;
    }

    /**
     * @return array{cle: string, libelle: string, montant_domf: string, montant_externe: string, ecart: string, commentaire: ?string, valide: bool}|null
     */
    private function serialiserRapprochementDetail(
        ?Rapprochement $row,
        string $compte,
        string $libelle,
    ): ?array {
        if (!$row instanceof Rapprochement) {
            return [
                'cle' => $compte,
                'libelle' => $libelle,
                'montant_domf' => '0.00',
                'montant_externe' => '0.00',
                'ecart' => '0.00',
                'commentaire' => null,
                'valide' => false,
            ];
        }

        return [
            'cle' => $row->getCle(),
            'libelle' => $libelle,
            'montant_domf' => $row->getMontantDomf(),
            'montant_externe' => $row->getMontantExterne(),
            'ecart' => $row->ecart(),
            'commentaire' => $row->getCommentaire(),
            'valide' => $row->estValide(),
        ];
    }

    private function debutMoisIso(Periode $periode): string
    {
        $annee = $periode->getExercice()->getAnnee();

        return sprintf('%d-%02d-01', $annee, $periode->getMois());
    }

    private function finMoisIso(Periode $periode): string
    {
        $debut = new \DateTimeImmutable($this->debutMoisIso($periode));

        return $debut->modify('last day of this month')->format('Y-m-d');
    }

    /**
     * Extraction Oracle → lots F1 (VIDR) + montant F8 (RUSID).
     *
     * @return array<string, mixed>
     */
    /**
     * @param array{apercu?: bool} $options
     */
    public function importer(string $dateDebut, string $dateFin, ?int $periodeId = null, array $options = []): array
    {
        unset($dateDebut, $dateFin, $periodeId, $options);
        throw new DonneesInvalidesException(
            'Persistance lot désactivée — utilisez GET /api/v1/sof/oracle-live/ig-douanes.',
        );

        @set_time_limit(600);
        [$debut, $fin] = $this->validerPeriode($dateDebut, $dateFin);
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

        $apercu = (bool) ($options['apercu'] ?? false);

        $comptes = array_map(
            static fn (CompteDouane $c): string => $c->getCompte(),
            $this->comptesHorsRusid(),
        );

        $dateDeb = $debut->format('d/m/Y');
        $dateFinFmt = $fin->format('d/m/Y');

        try {
            $brutes = $this->scriptPoolSof->extraireRecettesDouanieresCompte(
                $dateDeb,
                $dateFinFmt,
                $comptes,
            );
        } catch (\Throwable $e) {
            throw new DonneesInvalidesException(
                'Extraction IG VIDR douanes impossible : '.$e->getMessage(),
            );
        }

        /** @var array<string, list<array<string, mixed>>> $parCompte */
        $parCompte = [];
        foreach ($comptes as $cp) {
            $parCompte[$cp] = [];
        }
        foreach ($brutes as $ligne) {
            $n = $this->normaliserLigne($ligne);
            $cp = $n['c_it'] ?? '';
            if ($cp === '' || !isset($parCompte[$cp])) {
                continue;
            }
            // 4784-1* : bancaire seulement (déjà filtré SQL, filet de sécurité)
            if (str_starts_with($cp, '4784-1') && strtoupper((string) ($n['c_nop'] ?? '')) !== 'B') {
                continue;
            }
            $parCompte[$cp][] = $n;
        }

        $acteur = $this->acteur();
        $resultats = [];
        foreach ($this->comptesHorsRusid() as $def) {
            $cp = $def->getCompte();
            $lignes = $parCompte[$cp] ?? [];
            $lot = $this->creerLotCompte($periode, $def, $lignes, $debut, $fin, $acteur, $apercu);
            $resultats[] = [
                'compte' => $cp,
                'libelle' => $def->getLibelleCompte(),
                'lot_id' => $lot->getId(),
                'nb_lignes' => $lot->getNbLignes(),
                'montant_total' => $lot->getMontantTotal(),
            ];
        }

        $rusid = $this->importerRusid($periode, $dateDeb, $dateFinFmt, $debut, $fin, $apercu);

        $this->journalAuditService->enregistrer(
            'IMPORTER',
            'ig_operation',
            'douanes/'.$periode->getId(),
            $acteur,
            null,
            [
                'date_debut' => $debut->format('Y-m-d'),
                'date_fin' => $fin->format('Y-m-d'),
                'comptes' => count($resultats),
                'nb_lignes' => array_sum(array_column($resultats, 'nb_lignes')),
                'rusid' => $rusid['montant'],
            ],
        );

        return [
            'periode' => $this->serialiserPeriode($periode),
            'date_debut' => $debut->format('Y-m-d'),
            'date_fin' => $fin->format('Y-m-d'),
            'comptes' => $resultats,
            'rusid' => $rusid,
            'message' => null,
        ];
    }

    /**
     * @return array{compte: string, montant: string, sens: string, source: string}
     */
    private function importerRusid(
        Periode $periode,
        string $dateDeb,
        string $dateFinFmt,
        ?\DateTimeImmutable $debut = null,
        ?\DateTimeImmutable $fin = null,
        bool $apercu = false,
    ): array {
        try {
            $lignes = $this->scriptPoolSof->extraireRecettesDouanieresRusid($dateDeb, $dateFinFmt);
        } catch (\Throwable $e) {
            throw new DonneesInvalidesException(
                'Extraction RUSID (F8) impossible : '.$e->getMessage(),
            );
        }

        $moisPeriode = $periode->getMois();
        $totalMillions = '0.00';
        foreach ($lignes as $ligne) {
            $mm = (int) ($this->cellule($ligne, 'MM') ?? 0);
            if ($mm !== 0 && $mm !== $moisPeriode) {
                continue;
            }
            $m = $this->montant($this->cellule($ligne, 'M_OPER'));
            $totalMillions = bcadd($totalMillions, $m, 2);
        }
        // MCPT renvoie des millions → FCFA
        $totalFcfa = bcmul($totalMillions, '1000000', 2);

        $pid = $periode->getId() ?? 0;

        // Aperçu : ne pas écraser le montant SROT enregistré.
        if (!$apercu) {
            $row = $this->montantSaisiCompteRepository->trouver(
                $pid,
                self::COMPTE_RUSID,
                SensMontantCompte::RECETTE,
            );
            if (!$row instanceof MontantSaisiCompte) {
                $row = new MontantSaisiCompte(
                    $periode,
                    self::COMPTE_RUSID,
                    SensMontantCompte::RECETTE,
                    $totalFcfa,
                    'F8',
                );
                $this->em->persist($row);
            } else {
                $row->setMontant($totalFcfa);
                $row->setSource('F8');
            }
        }

        // Lot F8 pour historique (ne remplace que les lots du même mode aperçu/enregistré).
        foreach ($this->listerLotsActifsFormat($pid, FormatImport::F8) as $ancien) {
            $p = $ancien->getParametres();
            if (($p['compte'] ?? null) !== self::COMPTE_RUSID
                && ($p['etape'] ?? null) !== 'montant_saisi_compte'
            ) {
                continue;
            }
            if ((bool) ($p['apercu'] ?? false) !== $apercu) {
                continue;
            }
            $ancien->setStatut(StatutLotImport::REMPLACE);
        }
        $this->em->flush();

        $params = [
            'source' => self::SOURCE,
            'source_libelle' => 'RUSID 4663-218',
            'compte' => self::COMPTE_RUSID,
            'etape' => 'montant_saisi_compte',
            'mode' => 'oracle',
            'date_debut' => $debut?->format('Y-m-d'),
            'date_fin' => $fin?->format('Y-m-d'),
        ];
        if ($apercu) {
            $params['apercu'] = true;
            $params['plage_debut'] = $debut?->format('Y-m-d');
            $params['plage_fin'] = $fin?->format('Y-m-d');
        }

        $lot = new LotImport($periode, FormatImport::F8, $params);
        $lot->setNbLignes(1);
        $lot->setMontantTotal($totalFcfa);
        $lot->setFichierNom(sprintf('rusid_%s_%s', $dateDeb, $dateFinFmt));
        $acteur = $this->acteur();
        if ($acteur instanceof Utilisateur) {
            $lot->setImportePar($acteur);
        }
        $this->em->persist($lot);
        $this->em->flush();

        return [
            'compte' => self::COMPTE_RUSID,
            'montant' => $totalFcfa,
            'sens' => SensMontantCompte::RECETTE->value,
            'source' => 'F8',
        ];
    }

    /**
     * @param list<array<string, mixed>> $lignes
     */
    private function creerLotCompte(
        Periode $periode,
        CompteDouane $def,
        array $lignes,
        \DateTimeImmutable $debut,
        \DateTimeImmutable $fin,
        ?Utilisateur $acteur,
        bool $apercu = false,
    ): LotImport {
        $params = [
            'source' => self::SOURCE,
            'source_libelle' => 'Comptes douanes · '.$def->getLibelleCompte(),
            'etape' => self::ETAPE,
            'compte' => $def->getCompte(),
            'mode' => 'oracle',
            'date_debut' => $debut->format('Y-m-d'),
            'date_fin' => $fin->format('Y-m-d'),
        ];
        if ($apercu) {
            $params['apercu'] = true;
            $params['plage_debut'] = $debut->format('Y-m-d');
            $params['plage_fin'] = $fin->format('Y-m-d');
        }

        $anciens = $this->listerLotsActifsCompte($periode->getId() ?? 0, $def->getCompte());
        // Ne jamais remplacer un lot enregistré par un lot vide.
        if ($lignes === [] && !$apercu && $anciens !== []) {
            foreach ($anciens as $a) {
                if (!($a->getParametres()['apercu'] ?? false)) {
                    return $a;
                }
            }
        }

        // Remplace uniquement les lots du même mode (aperçu ↔ aperçu, enregistré ↔ enregistré).
        $aRemplacer = [];
        foreach ($anciens as $ancien) {
            if ((bool) ($ancien->getParametres()['apercu'] ?? false) === $apercu) {
                $aRemplacer[] = $ancien;
            }
        }
        foreach ($aRemplacer as $ancien) {
            $ancien->setStatut(StatutLotImport::REMPLACE);
        }
        if ($aRemplacer !== []) {
            $this->em->flush();
        }

        $total = '0.00';
        foreach ($lignes as $l) {
            $total = bcadd($total, (string) ($l['m_regl'] ?? '0.00'), 2);
        }

        $lot = new LotImport($periode, FormatImport::F1, $params);
        $lot->setNbLignes(count($lignes));
        $lot->setMontantTotal($total);
        $lot->setFichierNom(sprintf(
            'ig_dou_%s_%s_%s',
            str_replace('-', '', $def->getCompte()),
            $debut->format('Ymd'),
            $fin->format('Ymd'),
        ));
        if ($acteur instanceof Utilisateur) {
            $lot->setImportePar($acteur);
        }
        $this->em->persist($lot);
        $this->em->flush();

        foreach ($lignes as $l) {
            $this->em->persist($this->versEntite($lot, $l));
        }
        $this->em->flush();

        return $lot;
    }

    /**
     * @return list<CompteDouane>
     */
    private function comptesHorsRusid(): array
    {
        $date = new \DateTimeImmutable();
        $refs = $this->comptesExtractionProvider->actifs(FamilleCompteExtraction::DOUANE, $date);
        if ($refs !== []) {
            $out = [];
            foreach ($refs as $ref) {
                if ($ref->getCompte() === self::COMPTE_RUSID
                    || $ref->getType() === TypeCompteDouane::RUSID->value) {
                    continue;
                }
                $c = $this->compteDouaneRepository->trouverParCompte($ref->getCompte());
                if ($c instanceof CompteDouane) {
                    $out[] = $c;
                    continue;
                }
                $type = TypeCompteDouane::tryFrom($ref->getType()) ?? TypeCompteDouane::DOUANE_AU_COMPTANT;
                $out[] = new CompteDouane($type, $ref->getCompte(), $ref->getLibelle());
            }

            return $out;
        }

        return array_values(array_filter(
            $this->compteDouaneRepository->listerTous(),
            static fn (CompteDouane $c): bool => $c->getType() !== TypeCompteDouane::RUSID,
        ));
    }

    private function estBancaireSeulement(CompteDouane $c): bool
    {
        $date = new \DateTimeImmutable();
        foreach ($this->comptesExtractionProvider->actifs(FamilleCompteExtraction::DOUANE, $date) as $ref) {
            if ($ref->getCompte() === $c->getCompte()) {
                return $ref->isBancaireSeulement();
            }
        }

        return str_starts_with($c->getCompte(), '4784-1');
    }

    private function exigerCompteHorsRusid(string $compte): CompteDouane
    {
        $c = $this->compteDouaneRepository->trouverParCompte($compte);
        if (!$c instanceof CompteDouane || $c->getType() === TypeCompteDouane::RUSID) {
            throw new DonneesInvalidesException(sprintf('Compte douane inconnu : %s.', $compte));
        }

        return $c;
    }

    private function trouverLotActif(int $periodeId, string $compte): ?LotImport
    {
        return $this->listerLotsActifsCompte($periodeId, $compte)[0] ?? null;
    }

    /**
     * @return list<LotImport>
     */
    private function listerLotsActifsCompte(int $periodeId, string $compte): array
    {
        $out = [];
        foreach ($this->listerLotsActifsFormat($periodeId, FormatImport::F1) as $lot) {
            $p = $lot->getParametres();
            if (($p['source'] ?? null) !== self::SOURCE || ($p['etape'] ?? null) !== self::ETAPE) {
                continue;
            }
            if (($p['compte'] ?? null) === $compte) {
                $out[] = $lot;
            }
        }

        return $out;
    }

    /**
     * @return list<LotImport>
     */
    private function listerLotsActifsFormat(int $periodeId, FormatImport $format): array
    {
        /** @var list<LotImport> $candidats */
        $candidats = $this->lotImportRepository->createQueryBuilder('l')
            ->andWhere('l.periode = :periodeId')
            ->andWhere('l.format = :format')
            ->andWhere('l.statut = :actif')
            ->setParameter('periodeId', $periodeId)
            ->setParameter('format', $format)
            ->setParameter('actif', StatutLotImport::ACTIF)
            ->orderBy('l.importeLe', 'DESC')
            ->getQuery()
            ->getResult();

        return $candidats;
    }

    /**
     * @param array<string, mixed> $l
     */
    private function versEntite(LotImport $lot, array $l): IgOperation
    {
        $e = new IgOperation($lot);
        $e->setCPca($l['c_pca'] ?? null);
        $e->setDCpta($l['d_cpta_obj'] ?? null);
        $e->setNRegl($l['n_regl'] ?? null);
        $e->setNLigR(isset($l['n_lig_r']) ? (int) $l['n_lig_r'] : null);
        $e->setCTypOp($l['c_typ_op'] ?? null);
        $e->setNOp($l['n_op'] ?? null);
        $e->setCGuic($l['c_guic'] ?? null);
        $e->setNMattir($l['n_mattir'] ?? null);
        $e->setLNp($l['l_np'] ?? null);
        $e->setCOpe($l['c_ope'] ?? null);
        $e->setCIt($l['c_it'] ?? null);
        $e->setCNat($l['c_nat'] ?? null);
        $e->setCRef1($l['c_ref1'] ?? null);
        $e->setCRef2($l['c_ref2'] ?? null);
        $e->setMRegl($l['m_regl'] ?? null);
        $e->setCNop($l['c_nop'] ?? null);
        $e->setCMdr($l['c_mdr'] ?? null);
        $e->setNCheq($l['n_cheq'] ?? null);
        $e->setCCais($l['c_cais'] ?? null);
        $e->setLTiers($l['l_tiers'] ?? null);

        return $e;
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
     * @return array<string, mixed>
     */
    private function normaliserLigne(array $ligne): array
    {
        $date = $this->parserDateCellule($this->cellule($ligne, 'D_CPTA'));

        return [
            'c_pca' => $this->texte($this->cellule($ligne, 'C_PCA')),
            'd_cpta' => $date?->format('Y-m-d'),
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
        $debut = \DateTimeImmutable::createFromFormat('Y-m-d', trim($dateDebut))
            ?: \DateTimeImmutable::createFromFormat('d/m/Y', trim($dateDebut));
        $fin = \DateTimeImmutable::createFromFormat('Y-m-d', trim($dateFin))
            ?: \DateTimeImmutable::createFromFormat('d/m/Y', trim($dateFin));
        if (!$debut instanceof \DateTimeImmutable || !$fin instanceof \DateTimeImmutable) {
            throw new DonneesInvalidesException('Dates invalides (attendu AAAA-MM-JJ).');
        }
        $debut = $debut->setTime(0, 0);
        $fin = $fin->setTime(0, 0);
        if ($fin < $debut) {
            throw new DonneesInvalidesException('La date de fin doit être ≥ date de début.');
        }

        return [$debut, $fin];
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

        return $t === '' ? null : $t;
    }

    private function entier(mixed $v): ?int
    {
        if ($v === null || $v === '') {
            return null;
        }
        if (is_numeric($v)) {
            return (int) $v;
        }

        return null;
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

    private function parserDateCellule(mixed $v): ?\DateTimeImmutable
    {
        if ($v instanceof \DateTimeInterface) {
            return \DateTimeImmutable::createFromInterface($v);
        }
        if ($v === null || $v === '') {
            return null;
        }
        $s = trim((string) $v);
        foreach (['Y-m-d', 'd/m/Y', 'd-m-Y'] as $fmt) {
            $d = \DateTimeImmutable::createFromFormat($fmt, $s);
            if ($d instanceof \DateTimeImmutable) {
                return $d->setTime(0, 0);
            }
        }

        return null;
    }
}
