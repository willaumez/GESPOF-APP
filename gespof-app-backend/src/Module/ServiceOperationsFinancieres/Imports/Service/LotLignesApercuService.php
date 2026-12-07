<?php

declare(strict_types=1);

namespace App\Module\ServiceOperationsFinancieres\Imports\Service;

use App\Module\ServiceOperationsFinancieres\Entite\Import\CorrespondantMouvement;
use App\Module\ServiceOperationsFinancieres\Entite\Import\DcMandat;
use App\Module\ServiceOperationsFinancieres\Entite\Import\DcReglement;
use App\Module\ServiceOperationsFinancieres\Entite\Import\IgOperation;
use App\Module\ServiceOperationsFinancieres\Entite\Import\LotImport;
use App\Module\ServiceOperationsFinancieres\Entite\Import\RecapBeac;
use App\Module\ServiceOperationsFinancieres\Enum\FormatImport;
use App\Module\ServiceOperationsFinancieres\Enum\StatutLotImport;
use App\Module\ServiceOperationsFinancieres\Imports\Repository\DcMandatRepository;
use App\Module\ServiceOperationsFinancieres\Imports\Repository\DcReglementRepository;
use App\Module\ServiceOperationsFinancieres\Imports\Repository\IgOperationRepository;
use App\Module\ServiceOperationsFinancieres\Imports\Repository\LotImportRepository;
use App\Module\ServiceOperationsFinancieres\Recettes\Beac\RecapBeacRepository;
use App\Module\ServiceOperationsFinancieres\Recettes\Correspondants\CorrespondantMouvementRepository;
use App\Module\ServiceOperationsFinancieres\Referentiels\Exception\RubriqueIntrouvableException;

/**
 * Aperçu des lignes métier d'un lot (colonnes attendues du format).
 */
class LotLignesApercuService
{
    /** Colonnes VIDR génériques (écrans crédits / avances / TVA). */
    private const COLS_VIDR = [
        'C_PCA', 'D_CPTA', 'N_REGL', 'N_LIG_R', 'C_TYP_OP', 'N_OP', 'C_GUIC',
        'N_MATTIR', 'L_NP', 'C_OPE', 'C_IT', 'C_NAT', 'C_REF1', 'C_REF2',
        'M_REGL', 'C_NOP', 'C_MDR', 'N_CHEQ', 'C_CAIS', 'L_TIERS',
    ];

    /**
     * Ordre des colonnes de model-automatise-recettes-douanieres.sql (requête 1).
     * N_LIG_OP / M_OPER non persistés → absents ; M_REGL = lreg.m_lig.
     */
    private const COLS_SQL_DOUANES = [
        'C_PCA', 'N_OP', 'C_GUIC', 'N_MATTIR', 'L_TIERS', 'L_NP',
        'C_OPE', 'C_IT', 'C_NAT', 'C_REF1', 'C_REF2',
        'N_REGL', 'N_LIG_R', 'M_REGL', 'C_NOP', 'C_MDR', 'N_CHEQ', 'D_CPTA', 'C_CAIS',
    ];

    /** Sources multi-lots (1 lot / compte) à agréger pour l'aperçu d'extraction. */
    private const SOURCES_MULTI_LOTS = ['ig-douanes', 'ig-petrole'];

    private const COLS_XRGV = [
        'TYPE', 'CATEG', 'EX', 'DAT_REGL', 'ORDONNANCE', 'N_REGL', 'D_EMIS',
        'MIN', 'MISSION', 'PROG', 'TITRE', 'NAT', 'MDR', 'NOM', 'M_REGL', 'OBJET',
    ];

    private const COLS_DC_MANDAT = [
        'DAT_REGL', 'N_EMIS', 'N_REGL', 'D_EMIS', 'COMPTE', 'NAT', 'PC', 'MDR',
        'MATRIC', 'NOM', 'MONTANT', 'M_NET', 'NUM_BV',
    ];

    private const COLS_BEAC = ['CODE', 'TYPE_RECETTE', 'MONTANT'];

    private const COLS_CORR = [
        'SENS', 'CATEGORIE', 'C_IT', 'LIBELLE', 'MOIS', 'MONTANT',
    ];

    public function __construct(
        private readonly LotImportRepository $lotImportRepository,
        private readonly IgOperationRepository $igOperationRepository,
        private readonly DcReglementRepository $dcReglementRepository,
        private readonly DcMandatRepository $dcMandatRepository,
        private readonly RecapBeacRepository $recapBeacRepository,
        private readonly CorrespondantMouvementRepository $correspondantMouvementRepository,
    ) {
    }

    /**
     * @return array{
     *   lot_id: int,
     *   format: string,
     *   format_libelle: string,
     *   colonnes: list<string>,
     *   lignes: list<array<string, scalar|null>>,
     *   total: int,
     *   limite: int,
     *   tronque: bool
     * }
     */
    public function apercu(int $lotId, int $limite = 100): array
    {
        $lot = $this->lotImportRepository->find($lotId);
        if (!$lot instanceof LotImport || $lot->getId() === null) {
            throw new RubriqueIntrouvableException(sprintf('Lot #%d introuvable.', $lotId));
        }

        $limite = max(1, min(500, $limite));
        $format = $lot->getFormat();

        return match ($format) {
            FormatImport::F1, FormatImport::F8, FormatImport::F9, FormatImport::F13 => $this->apercuIg($lot, $limite),
            FormatImport::F2 => $this->apercuDcReglement($lot, $limite),
            FormatImport::F4, FormatImport::F5 => $this->apercuDcMandat($lot, $limite),
            FormatImport::F7 => $this->apercuBeac($lot, $limite),
            FormatImport::F10, FormatImport::F14 => $this->apercuCorrespondants($lot, $limite),
            default => [
                'lot_id' => $lot->getId(),
                'format' => $format->value,
                'format_libelle' => $format->libelle(),
                'colonnes' => ['INFO'],
                'lignes' => [[
                    'INFO' => sprintf(
                        'Aperçu tabulaire non disponible pour le format %s — ouvrez le lot dans l\'historique.',
                        $format->value,
                    ),
                ]],
                'total' => $lot->getNbLignes(),
                'limite' => $limite,
                'tronque' => false,
            ],
        };
    }

    /**
     * @return array<string, mixed>
     */
    private function apercuIg(LotImport $lot, int $limite): array
    {
        $params = $lot->getParametres();
        $source = (string) ($params['source'] ?? '');
        $lotIds = $this->resoudreLotsIg($lot);
        $colonnes = $source === 'ig-douanes' ? self::COLS_SQL_DOUANES : self::COLS_VIDR;

        $total = $this->igOperationRepository->compterParLots($lotIds);
        $ops = $this->igOperationRepository->listerParLots($lotIds, $limite);
        $lignes = [];
        foreach ($ops as $e) {
            if (!$e instanceof IgOperation) {
                continue;
            }
            $row = [
                'C_PCA' => $e->getCPca(),
                'D_CPTA' => $e->getDCpta()?->format('d/m/Y'),
                'N_REGL' => $e->getNRegl(),
                'N_LIG_R' => $e->getNLigR(),
                'C_TYP_OP' => $e->getCTypOp(),
                'N_OP' => $e->getNOp(),
                'C_GUIC' => $e->getCGuic(),
                'N_MATTIR' => $e->getNMattir(),
                'L_NP' => $e->getLNp(),
                'C_OPE' => $e->getCOpe(),
                'C_IT' => $e->getCIt(),
                'C_NAT' => $e->getCNat(),
                'C_REF1' => $e->getCRef1(),
                'C_REF2' => $e->getCRef2(),
                'M_REGL' => $e->getMRegl(),
                'C_NOP' => $e->getCNop(),
                'C_MDR' => $e->getCMdr(),
                'N_CHEQ' => $e->getNCheq(),
                'C_CAIS' => $e->getCCais(),
                'L_TIERS' => $e->getLTiers(),
            ];
            $filtre = [];
            foreach ($colonnes as $col) {
                $filtre[$col] = $row[$col] ?? null;
            }
            $lignes[] = $filtre;
        }

        $payload = $this->reponse($lot, $colonnes, $lignes, $total, $limite);
        $payload['lot_ids'] = $lotIds;
        $payload['lots_agreges'] = count($lotIds);
        $payload['sql_file'] = $source === 'ig-douanes'
            ? 'model-automatise-recettes-douanieres.sql'
            : null;
        $payload['synthese_comptes'] = $source === 'ig-douanes'
            ? $this->syntheseComptesDouanes($lotIds)
            : [];
        $payload['vue'] = $source === 'ig-douanes' ? 'totaux_comptes' : 'lignes';

        return $payload;
    }

    /**
     * Totaux DOMF par compte (somme M_REGL du lot) — format feuille rapprochement.
     *
     * @param list<int> $lotIds
     *
     * @return list<array{compte: string, libelle: string, type: string, nb_lignes: int, montant_domf: string, lot_id: int}>
     */
    private function syntheseComptesDouanes(array $lotIds): array
    {
        if ($lotIds === []) {
            return [];
        }

        /** @var list<LotImport> $lots */
        $lots = $this->lotImportRepository->createQueryBuilder('l')
            ->andWhere('l.id IN (:ids)')
            ->setParameter('ids', $lotIds)
            ->orderBy('l.id', 'ASC')
            ->getQuery()
            ->getResult();

        $out = [];
        foreach ($lots as $l) {
            if ($l->getId() === null) {
                continue;
            }
            $p = $l->getParametres();
            $compte = (string) ($p['compte'] ?? '');
            if ($compte === '') {
                continue;
            }
            $libelle = (string) ($p['source_libelle'] ?? '');
            $libelle = preg_replace('/^Comptes douanes\s*·\s*/u', '', $libelle) ?: $compte;
            $out[] = [
                'compte' => $compte,
                'libelle' => $libelle,
                'type' => $this->typeCompteDouaneDepuisNumero($compte),
                'nb_lignes' => $l->getNbLignes(),
                'montant_domf' => $l->getMontantTotal(),
                'lot_id' => $l->getId(),
            ];
        }

        usort(
            $out,
            static fn (array $a, array $b): int => strcmp($a['compte'], $b['compte']),
        );

        return $out;
    }

    private function typeCompteDouaneDepuisNumero(string $compte): string
    {
        if (str_starts_with($compte, '4784-1')) {
            return 'DOUANE A CRÉDIT';
        }
        if (str_starts_with($compte, '4784-2')) {
            return 'DOUANE AU COMPTANT';
        }
        if (str_starts_with($compte, '4784-3')) {
            return 'DOUANE MANUELLE';
        }
        if ($compte === '4663-218') {
            return 'RUSID';
        }
        if (str_starts_with($compte, '1812')) {
            return 'COMPTE DE TRANSFERT';
        }

        return 'AUTRE';
    }

    /**
     * Pour les extractions multi-comptes (douanes / pétrole), agrège tous les lots
     * actifs de la même vague (même source + mêmes dates).
     *
     * @return list<int>
     */
    private function resoudreLotsIg(LotImport $lot): array
    {
        $id = $lot->getId() ?? 0;
        $params = $lot->getParametres();
        $source = (string) ($params['source'] ?? '');
        if (!\in_array($source, self::SOURCES_MULTI_LOTS, true)) {
            return [$id];
        }

        $periodeId = $lot->getPeriode()->getId();
        if ($periodeId === null) {
            return [$id];
        }

        $debut = $params['date_debut'] ?? null;
        $fin = $params['date_fin'] ?? null;
        $etape = $params['etape'] ?? null;

        /** @var list<LotImport> $candidats */
        $candidats = $this->lotImportRepository->createQueryBuilder('l')
            ->andWhere('l.periode = :periodeId')
            ->andWhere('l.format = :format')
            ->andWhere('l.statut = :actif')
            ->setParameter('periodeId', $periodeId)
            ->setParameter('format', FormatImport::F1)
            ->setParameter('actif', StatutLotImport::ACTIF)
            ->orderBy('l.id', 'ASC')
            ->getQuery()
            ->getResult();

        $ids = [];
        foreach ($candidats as $cand) {
            $p = $cand->getParametres();
            if (($p['source'] ?? null) !== $source) {
                continue;
            }
            if ($etape !== null && ($p['etape'] ?? null) !== $etape) {
                continue;
            }
            if ($debut !== null && ($p['date_debut'] ?? null) !== $debut) {
                continue;
            }
            if ($fin !== null && ($p['date_fin'] ?? null) !== $fin) {
                continue;
            }
            if ($cand->getId() !== null) {
                $ids[] = $cand->getId();
            }
        }

        return $ids !== [] ? $ids : [$id];
    }

    /**
     * @return array<string, mixed>
     */
    private function apercuDcReglement(LotImport $lot, int $limite): array
    {
        $id = $lot->getId() ?? 0;
        $tous = $this->dcReglementRepository->listerParLots([$id]);
        $total = count($tous);
        $slice = array_slice($tous, 0, $limite);
        $lignes = [];
        foreach ($slice as $e) {
            if (!$e instanceof DcReglement) {
                continue;
            }
            $lignes[] = [
                'TYPE' => $e->getType(),
                'CATEG' => $e->getCateg(),
                'EX' => $e->getEx(),
                'DAT_REGL' => $e->getDatRegl()?->format('d/m/Y'),
                'ORDONNANCE' => $e->getOrdonnance(),
                'N_REGL' => $e->getNRegl(),
                'D_EMIS' => $e->getDEmis()?->format('d/m/Y'),
                'MIN' => $e->getMin(),
                'MISSION' => $e->getMission(),
                'PROG' => $e->getProg(),
                'TITRE' => $e->getTitre(),
                'NAT' => $e->getNat(),
                'MDR' => $e->getMdr(),
                'NOM' => $e->getNom(),
                'M_REGL' => $e->getMRegl(),
                'OBJET' => $e->getObjet(),
            ];
        }

        return $this->reponse($lot, self::COLS_XRGV, $lignes, $total, $limite);
    }

    /**
     * @return array<string, mixed>
     */
    private function apercuDcMandat(LotImport $lot, int $limite): array
    {
        $id = $lot->getId() ?? 0;
        $tous = $this->dcMandatRepository->listerParLot($id);
        $total = count($tous);
        $slice = array_slice($tous, 0, $limite);
        $lignes = [];
        foreach ($slice as $e) {
            if (!$e instanceof DcMandat) {
                continue;
            }
            $lignes[] = [
                'DAT_REGL' => $e->getDatRegl()?->format('d/m/Y'),
                'N_EMIS' => $e->getNEmis(),
                'N_REGL' => $e->getNRegl(),
                'D_EMIS' => $e->getDEmis()?->format('d/m/Y'),
                'COMPTE' => $e->getCompte(),
                'NAT' => $e->getNat(),
                'PC' => $e->getPc(),
                'MDR' => $e->getMdr(),
                'MATRIC' => $e->getMatric(),
                'NOM' => $e->getNom(),
                'MONTANT' => $e->getMontant(),
                'M_NET' => $e->getMNet(),
                'NUM_BV' => $e->getNumBv(),
            ];
        }

        return $this->reponse($lot, self::COLS_DC_MANDAT, $lignes, $total, $limite);
    }

    /**
     * @return array<string, mixed>
     */
    private function apercuBeac(LotImport $lot, int $limite): array
    {
        $id = $lot->getId() ?? 0;
        $tous = $this->recapBeacRepository->listerParLot($id);
        $total = count($tous);
        $slice = array_slice($tous, 0, $limite);
        $lignes = [];
        foreach ($slice as $e) {
            if (!$e instanceof RecapBeac) {
                continue;
            }
            $lignes[] = [
                'CODE' => $e->getCode(),
                'TYPE_RECETTE' => $e->getTypeRecette(),
                'MONTANT' => $e->getMontant(),
            ];
        }

        return $this->reponse($lot, self::COLS_BEAC, $lignes, $total, $limite);
    }

    /**
     * @return array<string, mixed>
     */
    private function apercuCorrespondants(LotImport $lot, int $limite): array
    {
        $id = $lot->getId() ?? 0;
        $tous = $this->correspondantMouvementRepository->listerParLot($id);
        $total = count($tous);
        $slice = array_slice($tous, 0, $limite);
        $lignes = [];
        foreach ($slice as $e) {
            if (!$e instanceof CorrespondantMouvement) {
                continue;
            }
            $lignes[] = [
                'SENS' => $e->getSens()->value,
                'CATEGORIE' => $e->getCategorie(),
                'C_IT' => $e->getCompte(),
                'LIBELLE' => $e->getLibelle(),
                'MOIS' => $e->getMois(),
                'MONTANT' => $e->getMontant(),
            ];
        }

        return $this->reponse($lot, self::COLS_CORR, $lignes, $total, $limite);
    }

    /**
     * @param list<string>                    $colonnes
     * @param list<array<string, scalar|null>> $lignes
     *
     * @return array<string, mixed>
     */
    private function reponse(LotImport $lot, array $colonnes, array $lignes, int $total, int $limite): array
    {
        return [
            'lot_id' => $lot->getId(),
            'format' => $lot->getFormat()->value,
            'format_libelle' => $lot->getFormat()->libelle(),
            'colonnes' => $colonnes,
            'lignes' => $lignes,
            'total' => $total,
            'limite' => $limite,
            'tronque' => $total > count($lignes),
        ];
    }
}
