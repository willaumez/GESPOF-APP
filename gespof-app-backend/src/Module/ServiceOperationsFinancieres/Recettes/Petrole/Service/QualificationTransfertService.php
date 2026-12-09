<?php

declare(strict_types=1);

namespace App\Module\ServiceOperationsFinancieres\Recettes\Petrole\Service;

use App\Module\ServiceOperationsFinancieres\Commun\Periode\Repository\PeriodeRepository;
use App\Module\ServiceOperationsFinancieres\Entite\Import\IgOperation;
use App\Module\ServiceOperationsFinancieres\Entite\Import\LotImport;
use App\Module\ServiceOperationsFinancieres\Entite\Periode;
use App\Module\ServiceOperationsFinancieres\Entite\Recette\QualificationTransfert;
use App\Module\ServiceOperationsFinancieres\Enum\FormatImport;
use App\Module\ServiceOperationsFinancieres\Enum\Mois;
use App\Module\ServiceOperationsFinancieres\Enum\StatutLotImport;
use App\Module\ServiceOperationsFinancieres\Enum\TypeRecetteTransfert;
use App\Module\ServiceOperationsFinancieres\Imports\Repository\IgOperationRepository;
use App\Module\ServiceOperationsFinancieres\Imports\Repository\LotImportRepository;
use App\Module\ServiceOperationsFinancieres\Recettes\Petrole\Repository\QualificationTransfertRepository;
use App\Module\ServiceOperationsFinancieres\Referentiels\Repository\SocietePetroliereRepository;
use App\Module\ServiceOperationsFinancieres\Referentiels\Service\ComptesExtractionProvider;
use App\Module\ServiceOperationsFinancieres\Referentiels\Support\ComptesPetroleReferentiel;
use App\Shared\Entite\Utilisateur;
use App\Shared\Exception\DonneesInvalidesException;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\SecurityBundle\Security;

/**
 * Qualification des transferts 1812-201 (Recettes › Pétrolières).
 */
class QualificationTransfertService
{
    public function __construct(
        private readonly PeriodeRepository $periodeRepository,
        private readonly LotImportRepository $lotImportRepository,
        private readonly IgOperationRepository $igOperationRepository,
        private readonly QualificationTransfertRepository $qualificationRepository,
        private readonly SocietePetroliereRepository $societeRepository,
        private readonly RecettesPetrolieresService $recettesPetrolieresService,
        private readonly EntityManagerInterface $em,
        private readonly Security $security,
        private readonly ComptesExtractionProvider $comptesExtractionProvider,
    ) {
    }

    /**
     * @return array<string, mixed>
     */
    public function lister(
        ?int $periodeId = null,
        bool $afficherNa = false,
        int $page = 1,
        int $pageSize = 100,
    ): array {
        $page = max(1, $page);
        $pageSize = min(200, max(1, $pageSize));

        $periode = $this->resoudrePeriode($periodeId);
        if (!$periode instanceof Periode || $periode->getId() === null) {
            return $this->reponseVide(null, $pageSize, 'Aucune période SROT.');
        }

        $lot = $this->trouverLot1812201($periode->getId());
        if (!$lot instanceof LotImport || $lot->getId() === null) {
            return $this->reponseVide(
                $this->serialiserPeriode($periode),
                $pageSize,
                'Aucun lot F1 actif pour 1812-201. Importez d\'abord Extractions IG › Comptes pétrole.',
            );
        }

        $lotId = $lot->getId();
        /** @var list<array{id: int|string, nMattir: ?string}> $opsMeta */
        $opsMeta = $this->em->createQueryBuilder()
            ->select('o.id AS id, o.nMattir AS nMattir')
            ->from(IgOperation::class, 'o')
            ->andWhere('o.lot = :lotId')
            ->setParameter('lotId', $lotId)
            ->orderBy('o.dCpta', 'ASC')
            ->addOrderBy('o.nRegl', 'ASC')
            ->addOrderBy('o.id', 'ASC')
            ->getQuery()
            ->getArrayResult();

        /** @var list<int> $ids */
        $ids = array_map(static fn (array $row): int => (int) $row['id'], $opsMeta);
        $qualifs = $this->qualificationRepository->indexerParOperations($ids);
        $contribuables = $this->societeRepository->indexerMatriculesContribuables();

        $idsVisibles = [];
        $nonQual = 0;
        $bgfi = 0;
        foreach ($opsMeta as $row) {
            $id = (int) $row['id'];
            $q = $qualifs[$id] ?? null;
            $type = $this->typeEffectif(
                $q?->getTypeRecette(),
                $q?->getSocieteMatricule() ?? (isset($row['nMattir']) ? (string) $row['nMattir'] : null),
                $contribuables,
            );
            if (!$afficherNa && $type === TypeRecetteTransfert::NA) {
                continue;
            }
            $idsVisibles[] = $id;
            if ($type === TypeRecetteTransfert::NON_QUALIFIE) {
                ++$nonQual;
            }
            if ($q?->isVerifieBgfi()) {
                ++$bgfi;
            }
        }

        $nombre = count($idsVisibles);
        $pages = $nombre > 0 ? (int) ceil($nombre / $pageSize) : 0;
        if ($pages > 0 && $page > $pages) {
            $page = $pages;
        }

        $pageIds = $nombre > 0
            ? array_slice($idsVisibles, ($page - 1) * $pageSize, $pageSize)
            : [];

        /** @var array<int, IgOperation> $opsParId */
        $opsParId = [];
        if ($pageIds !== []) {
            /** @var list<IgOperation> $ops */
            $ops = $this->igOperationRepository->createQueryBuilder('o')
                ->andWhere('o.id IN (:ids)')
                ->setParameter('ids', $pageIds)
                ->getQuery()
                ->getResult();
            foreach ($ops as $op) {
                $oid = $op->getId();
                if ($oid !== null) {
                    $opsParId[$oid] = $op;
                }
            }
        }

        $indexBeac = $this->indexerBeacPeriode($periode);

        $lignes = [];
        foreach ($pageIds as $id) {
            $op = $opsParId[$id] ?? null;
            if (!$op instanceof IgOperation) {
                continue;
            }
            $q = $qualifs[$id] ?? null;
            $matricule = $q?->getSocieteMatricule() ?? $op->getNMattir();
            $type = $this->typeEffectif(
                $q?->getTypeRecette(),
                $matricule,
                $contribuables,
            );
            $societe = $matricule !== null && $matricule !== ''
                ? $this->societeRepository->trouverParMatricule($matricule)
                : null;

            // N/A : affichage manuel uniquement — pas de rapprochement / suggestion BEAC.
            $typeSuggere = null;
            if ($type !== TypeRecetteTransfert::NA) {
                $match = $this->meilleurMatchBeac($op, $indexBeac);
                $typeSuggere = $match['type'] ?? null;
            }

            $lignes[] = [
                'ig_operation_id' => $id,
                'd_cpta' => $op->getDCpta()?->format('Y-m-d'),
                'n_regl' => $op->getNRegl(),
                'n_mattir' => $op->getNMattir(),
                'societe_matricule' => $matricule,
                'societe_nom' => $societe?->getNom() ?? $op->getLTiers(),
                'montant' => $op->getMRegl() ?? '0.00',
                'mode' => $this->libelleMode($op->getCNop()),
                'c_nop' => $op->getCNop(),
                'type_recette' => $type->value,
                'type_recette_libelle' => $type->libelle(),
                'type_suggere' => $typeSuggere?->value,
                'type_suggere_libelle' => $typeSuggere?->libelle(),
                'est_na' => $type === TypeRecetteTransfert::NA,
                'verifie_bgfi' => $q?->isVerifieBgfi() ?? false,
                'exclu' => $q?->isExclu() ?? false,
                'motif' => $q?->getMotif()
                    ?? ($type === TypeRecetteTransfert::NA
                        ? 'Hors compagnies contribuables (référentiel sociétés pétrolières)'
                        : null),
                'par' => $q?->getPar(),
                'le' => $q?->getLe()?->format(\DateTimeInterface::ATOM),
            ];
        }

        return [
            'periode' => $this->serialiserPeriode($periode),
            'lot' => [
                'id' => $lot->getId(),
                'reference' => $lot->reference(),
                'nb_lignes' => $lot->getNbLignes(),
                'montant_total' => $lot->getMontantTotal(),
            ],
            'lignes' => $lignes,
            'kpis' => [
                'operations' => $nombre,
                'non_qualifiees' => $nonQual,
                'verifiees_bgfi' => $bgfi,
            ],
            'types' => $this->typesDisponibles(),
            'nombre' => $nombre,
            'page' => $page,
            'page_size' => $pageSize,
            'pages' => $pages,
            'message' => null,
        ];
    }

    /**
     * Détail OP BEAC / E-TAX pour une opération 1812-201.
     *
     * @return array<string, mixed>
     */
    public function detailBeac(int $igOperationId): array
    {
        $op = $this->igOperationRepository->find($igOperationId);
        if (!$op instanceof IgOperation) {
            throw new DonneesInvalidesException(sprintf('Opération #%d introuvable.', $igOperationId));
        }

        $periode = $op->getLot()->getPeriode();
        if (!$periode instanceof Periode) {
            throw new DonneesInvalidesException('Période introuvable pour cette opération.');
        }

        $qExistante = $this->qualificationRepository->trouverParOperation($igOperationId);
        $typeEffectif = $this->typeEffectif(
            $qExistante?->getTypeRecette(),
            $qExistante?->getSocieteMatricule() ?? $op->getNMattir(),
            $this->societeRepository->indexerMatriculesContribuables(),
        );
        if ($typeEffectif === TypeRecetteTransfert::NA) {
            return [
                'ig_operation_id' => $igOperationId,
                'operation' => [
                    'n_regl' => $op->getNRegl(),
                    'd_cpta' => $op->getDCpta()?->format('Y-m-d'),
                    'montant' => $op->getMRegl() ?? '0.00',
                    'n_mattir' => $op->getNMattir(),
                    'l_tiers' => $op->getLTiers(),
                    'c_nop' => $op->getCNop(),
                ],
                'candidats' => [],
                'details_etax' => [],
                'type_suggere' => null,
                'type_suggere_libelle' => null,
                'message' => 'Ligne N/A — affichage manuel uniquement, sans rapprochement OP BEAC.',
            ];
        }

        $index = $this->indexerBeacPeriode($periode);
        $candidats = $this->candidatsBeac($op, $index);
        $meilleur = $candidats[0] ?? null;
        $typeSuggere = $meilleur['type'] ?? null;

        $candidatsSerialises = [];
        foreach ($candidats as $c) {
            $l = $c['ligne'];
            $refEtax = isset($l['ref_etax']) ? (string) $l['ref_etax'] : '';
            $detailsEtax = [];
            if ($refEtax !== '') {
                $detailsEtax = $index['details_etax'][$refEtax]['lignes'] ?? [];
                if (!is_array($detailsEtax) || $detailsEtax === []) {
                    try {
                        $det = $this->recettesPetrolieresService->extraireDetailEtax($refEtax);
                        $detailsEtax = $det['lignes'] ?? [];
                    } catch (\Throwable) {
                        $detailsEtax = [];
                    }
                }
            }
            $candidatsSerialises[] = [
                'score' => $c['score'],
                'd_oper' => $l['d_oper'] ?? null,
                'd_cpta' => $l['d_cpta'] ?? null,
                'n_regl' => $l['n_regl'] ?? null,
                'montant' => $l['montant'] ?? '0.00',
                'l_tiers' => $l['l_tiers'] ?? null,
                'compte' => $l['compte'] ?? null,
                'libelle_compte' => $l['libelle_compte'] ?? null,
                'ref_etax' => $l['ref_etax'] ?? null,
                'motif_etax' => $l['motif_etax'] ?? null,
                'l_obj' => $l['l_obj'] ?? null,
                'l_com' => $l['l_com'] ?? null,
                'type_suggere' => $c['type']?->value,
                'type_suggere_libelle' => $c['type']?->libelle(),
                'details_etax' => $detailsEtax,
            ];
        }

        return [
            'ig_operation_id' => $igOperationId,
            'operation' => [
                'n_regl' => $op->getNRegl(),
                'd_cpta' => $op->getDCpta()?->format('Y-m-d'),
                'montant' => $op->getMRegl() ?? '0.00',
                'n_mattir' => $op->getNMattir(),
                'l_tiers' => $op->getLTiers(),
                'c_nop' => $op->getCNop(),
            ],
            'candidats' => $candidatsSerialises,
            'details_etax' => $candidatsSerialises[0]['details_etax'] ?? [],
            'type_suggere' => $typeSuggere?->value,
            'type_suggere_libelle' => $typeSuggere?->libelle(),
            'message' => $candidats === []
                ? 'Aucun montant OP BEAC correspondant. Vérifiez le relevé BGFI.'
                : null,
        ];
    }

    /**
     * @param array<string, mixed>|null $periode
     *
     * @return array<string, mixed>
     */
    private function reponseVide(?array $periode, int $pageSize, string $message): array
    {
        return [
            'periode' => $periode,
            'lot' => null,
            'lignes' => [],
            'kpis' => ['operations' => 0, 'non_qualifiees' => 0, 'verifiees_bgfi' => 0],
            'types' => $this->typesDisponibles(),
            'nombre' => 0,
            'page' => 1,
            'page_size' => $pageSize,
            'pages' => 0,
            'message' => $message,
        ];
    }

    /**
     * @param array<string, mixed> $donnees
     *
     * @return array<string, mixed>
     */
    public function enregistrer(int $igOperationId, array $donnees): array
    {
        $op = $this->igOperationRepository->find($igOperationId);
        if (!$op instanceof IgOperation) {
            throw new DonneesInvalidesException(sprintf('Opération #%d introuvable.', $igOperationId));
        }

        $q = $this->qualificationRepository->trouverParOperation($igOperationId);
        if (!$q instanceof QualificationTransfert) {
            $q = new QualificationTransfert($op);
            $this->em->persist($q);
        }

        if (array_key_exists('type_recette', $donnees)) {
            $q->setTypeRecette($this->parserType((string) $donnees['type_recette']));
        }
        if (array_key_exists('societe_matricule', $donnees)) {
            $mat = trim((string) ($donnees['societe_matricule'] ?? ''));
            $q->setSocieteMatricule($mat !== '' ? $mat : null);
        }
        if (array_key_exists('verifie_bgfi', $donnees)) {
            $q->setVerifieBgfi($this->parserBool($donnees['verifie_bgfi']));
        }
        if (array_key_exists('exclu', $donnees)) {
            $q->setExclu($this->parserBool($donnees['exclu']));
        }
        if (array_key_exists('motif', $donnees)) {
            $motif = trim((string) ($donnees['motif'] ?? ''));
            $q->setMotif($motif !== '' ? $motif : null);
        }

        $acteur = $this->acteur();
        $q->setPar($acteur !== null ? trim($acteur->getPrenom().' '.$acteur->getNom()) : null);
        $q->setLe(new \DateTimeImmutable());

        $this->em->flush();

        return [
            'ig_operation_id' => $igOperationId,
            'type_recette' => $q->getTypeRecette()->value,
            'type_recette_libelle' => $q->getTypeRecette()->libelle(),
            'societe_matricule' => $q->getSocieteMatricule(),
            'verifie_bgfi' => $q->isVerifieBgfi(),
            'exclu' => $q->isExclu(),
            'motif' => $q->getMotif(),
            'par' => $q->getPar(),
            'le' => $q->getLe()?->format(\DateTimeInterface::ATOM),
        ];
    }

    /**
     * @return list<array{valeur: string, libelle: string}>
     */
    private function typesDisponibles(): array
    {
        return array_map(
            static fn (TypeRecetteTransfert $t): array => [
                'valeur' => $t->value,
                'libelle' => $t->libelle(),
            ],
            TypeRecetteTransfert::cases(),
        );
    }

    /**
     * Charge et indexe les lignes OP BEAC de la période (cache requête).
     *
     * @return array{
     *   lignes: list<array<string, mixed>>,
     *   details_etax: array<string, array<string, mixed>>,
     *   par_n_regl: array<string, list<array<string, mixed>>>,
     * }
     */
    private function indexerBeacPeriode(Periode $periode): array
    {
        static $cache = [];
        $pid = $periode->getId() ?? 0;
        if (isset($cache[$pid])) {
            return $cache[$pid];
        }

        [$debutIso, $finIso] = $this->bornesPeriode($periode);
        try {
            $extract = $this->recettesPetrolieresService->extraireEtatParCompte($debutIso, $finIso, relireOracle: true);
        } catch (\Throwable) {
            $extract = ['lignes' => [], 'details_etax' => []];
        }

        /** @var list<array<string, mixed>> $lignes */
        $lignes = $extract['lignes'] ?? [];
        /** @var array<string, array<string, mixed>> $details */
        $details = $extract['details_etax'] ?? [];

        /** @var array<string, list<array<string, mixed>>> $parRegl */
        $parRegl = [];
        foreach ($lignes as $l) {
            $nr = trim((string) ($l['n_regl'] ?? ''));
            if ($nr === '') {
                continue;
            }
            $parRegl[$nr][] = $l;
        }

        return $cache[$pid] = [
            'lignes' => $lignes,
            'details_etax' => $details,
            'par_n_regl' => $parRegl,
        ];
    }

    /**
     * @param array{
     *   lignes: list<array<string, mixed>>,
     *   details_etax: array<string, array<string, mixed>>,
     *   par_n_regl: array<string, list<array<string, mixed>>>,
     * } $index
     *
     * @return list<array{score: int, ligne: array<string, mixed>, type: ?TypeRecetteTransfert}>
     */
    private function candidatsBeac(IgOperation $op, array $index): array
    {
        $nRegl = trim((string) ($op->getNRegl() ?? ''));
        $montant = (float) ($op->getMRegl() ?? '0');
        $date = $op->getDCpta()?->format('Y-m-d');
        $mattir = trim((string) ($op->getNMattir() ?? ''));

        /** @var list<array{score: int, ligne: array<string, mixed>, type: ?TypeRecetteTransfert}> $out */
        $out = [];
        $vus = [];

        $ajouter = function (array $ligne, int $score) use (&$out, &$vus, $index): void {
            $cle = ($ligne['n_regl'] ?? '').'|'.($ligne['montant'] ?? '').'|'.($ligne['d_oper'] ?? '');
            if (isset($vus[$cle]) && $vus[$cle] >= $score) {
                return;
            }
            $vus[$cle] = $score;
            $out[] = [
                'score' => $score,
                'ligne' => $ligne,
                'type' => $this->typeDepuisLigneBeac($ligne, $index),
            ];
        };

        if ($nRegl !== '') {
            foreach ($index['par_n_regl'][$nRegl] ?? [] as $l) {
                $ajouter($l, 100);
            }
        }

        foreach ($index['lignes'] as $l) {
            $m = (float) ($l['montant'] ?? 0);
            if (abs($m - $montant) > 0.005) {
                continue;
            }
            $dBeac = $l['d_cpta'] ?? $l['d_oper'] ?? null;
            if ($date !== null && $dBeac === $date) {
                $ajouter($l, 70);
                continue;
            }
            $mattirBeac = trim((string) ($l['n_mattir'] ?? ''));
            if ($mattir !== '' && $mattirBeac !== '' && $mattir === $mattirBeac) {
                $ajouter($l, 50);
            }
        }

        usort($out, static fn (array $a, array $b): int => $b['score'] <=> $a['score']);

        return $out;
    }

    /**
     * @param array{
     *   lignes: list<array<string, mixed>>,
     *   details_etax: array<string, array<string, mixed>>,
     *   par_n_regl: array<string, list<array<string, mixed>>>,
     * } $index
     *
     * @return array{score: int, ligne: array<string, mixed>, type: ?TypeRecetteTransfert}|null
     */
    private function meilleurMatchBeac(IgOperation $op, array $index): ?array
    {
        $c = $this->candidatsBeac($op, $index);

        return $c[0] ?? null;
    }

    /**
     * @param array<string, mixed> $ligne
     * @param array{details_etax: array<string, array<string, mixed>>} $index
     */
    private function typeDepuisLigneBeac(array $ligne, array $index): ?TypeRecetteTransfert
    {
        $compte = isset($ligne['compte']) ? (string) $ligne['compte'] : '';
        $ref = isset($ligne['ref_etax']) ? (string) $ligne['ref_etax'] : '';
        if ($compte !== '' && $ref !== '') {
            $det = $index['details_etax'][$ref]['lignes'] ?? [];
            if (is_array($det) && $det !== []) {
                $nat = isset($det[0]['nature']) ? (string) $det[0]['nature'] : null;
                $t = ComptesPetroleReferentiel::typePourCompteNature($compte, $nat);
                if ($t instanceof TypeRecetteTransfert) {
                    return $t;
                }
                $lib = isset($det[0]['libelle_nature']) ? (string) $det[0]['libelle_nature'] : '';
                $t2 = ComptesPetroleReferentiel::typePourLibelle($lib);
                if ($t2 instanceof TypeRecetteTransfert) {
                    return $t2;
                }
            }
        }
        if ($compte !== '') {
            foreach (ComptesPetroleReferentiel::couplesAutresComptes() as $f) {
                if ($f['compte'] === $compte) {
                    $t = ComptesPetroleReferentiel::typePourLibelle($f['libelle']);
                    if ($t instanceof TypeRecetteTransfert) {
                        return $t;
                    }
                }
            }
        }
        $motif = isset($ligne['motif_etax']) ? (string) $ligne['motif_etax'] : '';
        if ($motif !== '') {
            return ComptesPetroleReferentiel::typePourLibelle($motif)
                ?? $this->comptesExtractionProvider->typeDepuisCodeBeac($motif);
        }

        return null;
    }

    /**
     * @return array{0: string, 1: string} ISO Y-m-d
     */
    private function bornesPeriode(Periode $periode): array
    {
        $annee = $periode->getExercice()->getAnnee();
        $mois = $periode->getMois();
        $debut = sprintf('%04d-%02d-01', $annee, $mois);
        $fin = $periode->getDateSituation()?->format('Y-m-d');
        if ($fin === null) {
            $fin = (new \DateTimeImmutable($debut))->modify('last day of this month')->format('Y-m-d');
        }

        return [$debut, $fin];
    }

    private function trouverLot1812201(int $periodeId): ?LotImport
    {
        /** @var list<LotImport> $candidats */
        $candidats = $this->lotImportRepository->createQueryBuilder('l')
            ->andWhere('l.periode = :pid')
            ->andWhere('l.format = :format')
            ->andWhere('l.statut = :actif')
            ->setParameter('pid', $periodeId)
            ->setParameter('format', FormatImport::F1)
            ->setParameter('actif', StatutLotImport::ACTIF)
            ->orderBy('l.importeLe', 'DESC')
            ->getQuery()
            ->getResult();

        foreach ($candidats as $lot) {
            $p = $lot->getParametres();
            if (($p['compte'] ?? null) === '1812-201'
                && ($p['etape'] ?? null) === 'ig_operation'
            ) {
                return $lot;
            }
        }

        return null;
    }

    private function parserType(string $valeur): TypeRecetteTransfert
    {
        $normalise = strtoupper(str_replace([' ', '-'], '_', trim($valeur)));
        $alias = match ($normalise) {
            'NA', 'N/A', 'N_A' => 'N/A',
            'NON_QUALIFIE', 'NONQUALIFIE', 'NON_QUALIFIÉ' => 'NON_QUALIFIE',
            'DIVIDENDE' => 'DIVIDENDES',
            'PROFIT_OIL', 'PROFIT_OIL', 'PRO' => 'PROFIT_OIL',
            'REDEVANCE_SUPERFICIAIRE', 'REDEVANCE_SUP', 'RSU' => 'REDEVANCE_SUP',
            'DISCOUNT', 'DISCOUNT_ET_BONI', 'DISCOUNT_BONI', 'BON' => 'DISCOUNT_BONI',
            'ISP' => 'IS',
            default => $normalise,
        };
        $t = TypeRecetteTransfert::tryFrom($alias);
        if ($t instanceof TypeRecetteTransfert) {
            return $t;
        }

        throw new DonneesInvalidesException('Type de recette invalide.');
    }

    private function parserBool(mixed $valeur): bool
    {
        if (is_bool($valeur)) {
            return $valeur;
        }
        $s = strtolower(trim((string) $valeur));

        return in_array($s, ['1', 'true', 'oui', 'yes', 'o'], true);
    }

    private function libelleMode(?string $nop): string
    {
        return match ($nop) {
            'B' => 'Bancaire',
            'N' => 'Numéraire',
            default => $nop ?? '—',
        };
    }

    /**
     * Type affiché / filtré : N/A explicite, ou non qualifié hors compagnies contribuables.
     *
     * @param array<string, true> $contribuables
     */
    private function typeEffectif(
        ?TypeRecetteTransfert $typeEnregistre,
        ?string $matricule,
        array $contribuables,
    ): TypeRecetteTransfert {
        $type = $typeEnregistre ?? TypeRecetteTransfert::NON_QUALIFIE;
        if ($type === TypeRecetteTransfert::NA) {
            return TypeRecetteTransfert::NA;
        }
        if ($type !== TypeRecetteTransfert::NON_QUALIFIE) {
            return $type;
        }
        $m = trim((string) $matricule);

        return ($m === '' || !isset($contribuables[$m]))
            ? TypeRecetteTransfert::NA
            : TypeRecetteTransfert::NON_QUALIFIE;
    }

    private function resoudrePeriode(?int $periodeId): ?Periode
    {
        if ($periodeId !== null) {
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
     * @return array<string, mixed>
     */
    private function serialiserPeriode(Periode $p): array
    {
        $mois = Mois::tryFrom($p->getMois());

        return [
            'id' => $p->getId(),
            'exercice_annee' => $p->getExercice()->getAnnee(),
            'mois' => $p->getMois(),
            'mois_libelle' => $mois?->libelle(),
            'date_situation' => $p->getDateSituation()?->format('Y-m-d'),
        ];
    }

    private function acteur(): ?Utilisateur
    {
        $u = $this->security->getUser();

        return $u instanceof Utilisateur ? $u : null;
    }
}
