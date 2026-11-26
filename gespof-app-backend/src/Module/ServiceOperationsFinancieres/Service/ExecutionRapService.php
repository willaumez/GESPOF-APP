<?php

declare(strict_types=1);

namespace App\Module\ServiceOperationsFinancieres\Service;

use App\Module\ServiceOperationsFinancieres\Entite\Import\IgOperation;
use App\Module\ServiceOperationsFinancieres\Entite\Periode;
use App\Module\ServiceOperationsFinancieres\Entite\Referentiel\RapAnterieurLigne;
use App\Module\ServiceOperationsFinancieres\Enum\StatutLotImport;
use App\Module\ServiceOperationsFinancieres\Entite\Import\DcCdel;
use App\Module\ServiceOperationsFinancieres\Entite\Import\DcRapLigne;
use App\Module\ServiceOperationsFinancieres\Repository\DcCdelRepository;
use App\Module\ServiceOperationsFinancieres\Repository\DcRapLigneRepository;
use App\Module\ServiceOperationsFinancieres\Repository\IgOperationRepository;
use App\Module\ServiceOperationsFinancieres\Repository\LotImportRepository;
use App\Module\ServiceOperationsFinancieres\Support\LigneImportUtilitaire;
use App\Module\ServiceOperationsFinancieres\Repository\PeriodeRepository;
use App\Module\ServiceOperationsFinancieres\Repository\RapAnterieurLotRepository;
use App\Module\ServiceOperationsFinancieres\Support\ClassementCreditDelegue;
use App\Module\ServiceOperationsFinancieres\Support\ExecutionRapCalcul;
use App\Module\ServiceOperationsFinancieres\Support\RapSyntheseBuilder;
use App\Shared\Exception\DonneesInvalidesException;

/**
 * Situation des RAP — SPEC §10.1 (Lot 8 / E-08).
 *
 * Sources attendues : XRAV (dc-rap-bop), RAP avant BOP, CDEL (dc-cdel, colonne RESTE_A_PAYER).
 * Tant que les lots DC / requêtes Oracle manquent :
 *  - RAP antérieurs = proxy mode BOP (+ heuristique avant BOP) ;
 *  - ig-cdel (M_REGL) = proxy CDEL (pas un vrai reste à payer).
 * Les RAP négatifs XRAV / avant BOP sont conservés et signalés (KPI + validation).
 */
class ExecutionRapService
{
    public function __construct(
        private readonly PeriodeRepository $periodeRepository,
        private readonly RapAnterieurLotRepository $rapAnterieurLotRepository,
        private readonly LotImportRepository $lotImportRepository,
        private readonly IgOperationRepository $igOperationRepository,
        private readonly DcRapLigneRepository $dcRapLigneRepository,
        private readonly DcCdelRepository $dcCdelRepository,
        private readonly CalculRapService $calculRapService,
    ) {
    }

    /**
     * @return array<string, mixed>
     */
    public function situation(
        ?int $periodeId = null,
        ?string $vue = null,
        int $page = 1,
        int $pageSize = 50,
    ): array {
        $page = max(1, $page);
        $pageSize = min(200, max(1, $pageSize));
        $periode = $this->exigerPeriode($periodeId);
        $annee = $periode->getExercice()->getAnnee();
        $dateValeur = $periode->getDateSituation()
            ?? new \DateTimeImmutable(sprintf('%d-%02d-28', $annee, $periode->getMois()));
        $delai = $periode->getExercice()->getDelaiArriereJours();

        $lignes = [];
        $exclus = ['rap_negatif' => 0, 'filtre' => 0];
        $sourcesActives = [];

        $aLotXrav = $this->aLotSource($periode->getId(), 'dc-rap-bop');
        $aLotAvantBop = $this->aLotSource($periode->getId(), 'dc-rap-avant-bop');
        $aLotDcCdel = $this->aLotSource($periode->getId(), 'dc-cdel');

        // 1. RAP DC (XRAV / avant BOP) — prioritaire sur le proxy rap_anterieur (E-08 : négatifs conservés).
        $lignesDcRap = $this->lireLignesRapDc($periode);
        if ($lignesDcRap !== []) {
            if ($aLotXrav) {
                $sourcesActives[] = 'dc-rap-bop (XRAV)';
            }
            if ($aLotAvantBop) {
                $sourcesActives[] = 'dc-rap-avant-bop';
            }
            foreach ($lignesDcRap as $l) {
                if (!$l instanceof DcRapLigne) {
                    continue;
                }
                $avantBop = strtoupper($l->getOrigineFichier()) === 'AVANT';
                $payload = $l->getPayload() ?? [];
                $filtre = $this->calculRapService->filtrer([
                    'nature' => $l->getNat(),
                    'c_categ' => $l->getCCateg(),
                    'mdr' => $l->getMdr(),
                    'ordonnance' => $l->getOrdonnance(),
                    'exercice' => (int) ($l->getEx() ?? $annee),
                    'rap' => $l->getRap(),
                ], $avantBop, !$avantBop, false);
                if (!$filtre['retenue']) {
                    ++$exclus['filtre'];
                    continue;
                }
                $lignes[] = $this->normaliserLigneRap(
                    source: $avantBop ? 'avant_bop' : 'xrav',
                    ordonnance: (string) ($l->getOrdonnance() ?? ''),
                    nLig: null,
                    echeance: $l->getEcheance(),
                    dEmis: $l->getDEmis(),
                    exercice: (int) ($l->getEx() ?? $annee),
                    titre: $l->getTit(),
                    nature: $l->getNat(),
                    cCateg: $l->getCCateg(),
                    ministere: LigneImportUtilitaire::texte($payload['MIN'] ?? $payload['min'] ?? null, 64),
                    beneficiaire: LigneImportUtilitaire::texte($payload['NOM'] ?? $payload['nom'] ?? null, 255),
                    brut: $l->getRap(),
                    rap: $l->getRap(),
                    anneeValeur: $annee,
                    dateValeur: $dateValeur,
                    delai: $delai,
                );
            }
        }

        // Proxy rap_anterieur si aucun lot DC RAP en lecture.
        $lotRap = $lignesDcRap === [] ? $this->rapAnterieurLotRepository->trouverDernier($annee) : null;
        if ($lotRap !== null) {
            $sourcesActives[] = 'rap_anterieur (proxy XRAV / avant BOP)';
            foreach ($lotRap->getLignes() as $l) {
                if (!$l instanceof RapAnterieurLigne) {
                    continue;
                }
                $payload = $l->getPayload() ?? [];
                $avantBopExplicite = ($payload['avant_bop'] ?? null) === true
                    || strcasecmp((string) ($payload['source'] ?? ''), 'avant_bop') === 0
                    || strcasecmp((string) ($payload['source'] ?? ''), 'dc-rap-avant-bop') === 0;
                $avantBop = $avantBopExplicite
                    || (strtoupper((string) $l->getCCateg()) === 'ENT' && $l->getExercice() < $annee);
                $filtre = $this->calculRapService->filtrer([
                    'nature' => $l->getNature(),
                    'c_categ' => $l->getCCateg(),
                    'mdr' => $payload['mdr'] ?? null,
                    'ordonnance' => $l->getOrdonnance(),
                    'exercice' => $l->getExercice(),
                    'rap' => $l->getRap(),
                ], $avantBop, !$avantBop, false);
                if (!$filtre['retenue']) {
                    ++$exclus['filtre'];
                    continue;
                }
                // E-08 : ne plus écarter les RAP négatifs (signalés en KPI).
                $lignes[] = $this->normaliserLigneRap(
                    source: $avantBop ? 'avant_bop' : 'xrav_proxy',
                    ordonnance: $l->getOrdonnance(),
                    nLig: $l->getNLig(),
                    echeance: $l->getEcheance(),
                    dEmis: null,
                    exercice: $l->getExercice(),
                    titre: $l->getTitre(),
                    nature: $l->getNature(),
                    cCateg: $l->getCCateg(),
                    ministere: $l->getMinistere(),
                    beneficiaire: $l->getBeneficiaire(),
                    brut: $l->getBrut(),
                    rap: $l->getRap(),
                    anneeValeur: $annee,
                    dateValeur: $dateValeur,
                    delai: $delai,
                );
            }
        }

        // 2. CDEL — dc-cdel (RAP>0) prioritaire ; sinon proxy ig-cdel.
        if ($aLotDcCdel) {
            $sourcesActives[] = 'dc-cdel (RESTE_A_PAYER)';
            foreach ($this->lireCdelDc($periode) as $cdel) {
                if (!$cdel instanceof DcCdel) {
                    continue;
                }
                $montant = $cdel->getRap();
                if (!LigneImportUtilitaire::cdelRapPositif($montant)) {
                    ++$exclus['rap_negatif'];
                    continue;
                }
                $payload = $cdel->getPayload() ?? [];
                // SPEC §10.1 : CDEL en CRN si AAGEST = exercice, sinon ANT.
                $exCdel = $cdel->getAagest() ?? $annee;
                $filtre = $this->calculRapService->filtrer([
                    'nature' => null,
                    'c_categ' => 'CDEL',
                    'mdr' => null,
                    'ordonnance' => (string) ($cdel->getNAd() ?? ''),
                    'exercice' => $exCdel,
                    'rap' => $montant,
                ], false, false, true);
                if (!$filtre['retenue']) {
                    ++$exclus['filtre'];
                    continue;
                }
                $lignes[] = $this->normaliserLigneRap(
                    source: 'cdel',
                    ordonnance: (string) ($cdel->getNAd() ?? ''),
                    nLig: null,
                    echeance: null,
                    dEmis: null,
                    exercice: $exCdel,
                    titre: $cdel->getCTitr(),
                    nature: null,
                    cCateg: 'CDEL',
                    ministere: null,
                    beneficiaire: LigneImportUtilitaire::texte($payload['L_MIS'] ?? null, 255),
                    brut: $montant,
                    rap: $montant,
                    anneeValeur: $annee,
                    dateValeur: $dateValeur,
                    delai: $delai,
                );
            }
        }

        $opsCdel = $aLotDcCdel ? [] : $this->lignesCdel($periode, prefererDc: false);
        if ($opsCdel !== []) {
            $sourcesActives[] = 'ig-cdel (proxy CDEL)';
        }
        foreach ($opsCdel as $op) {
            $montant = $op->getMRegl() ?? '0.00';
            $filtre = $this->calculRapService->filtrer([
                'nature' => $op->getCNat(),
                'c_categ' => 'ENT',
                'mdr' => $op->getCMdr(),
                'ordonnance' => $op->getNOp() ?? $op->getNRegl(),
                'exercice' => $annee,
                'rap' => $montant,
            ], false, false, true);
            if (!$filtre['retenue']) {
                if ($filtre['motif'] === 'RAP_NEGATIF_OU_NUL') {
                    ++$exclus['rap_negatif'];
                } else {
                    ++$exclus['filtre'];
                }
                continue;
            }
            $classement = ClassementCreditDelegue::classer(
                $op->getCRef1(),
                $periode->getExercice()->getPrefixeAd(),
            );
            $exLigne = $classement['type_exercice'] === ClassementCreditDelegue::TYPE_COURANT
                ? $annee
                : $annee - 1;
            $lignes[] = $this->normaliserLigneRap(
                source: 'cdel',
                ordonnance: (string) ($op->getNOp() ?? $op->getNRegl() ?? ''),
                nLig: $op->getNLigR() !== null ? (string) $op->getNLigR() : null,
                echeance: $op->getDCpta(),
                dEmis: $op->getDCpta(),
                exercice: $exLigne,
                titre: null,
                nature: $op->getCNat(),
                cCateg: 'CDEL',
                ministere: null,
                beneficiaire: $op->getLTiers(),
                brut: $montant,
                rap: $montant,
                anneeValeur: $annee,
                dateValeur: $dateValeur,
                delai: $delai,
            );
        }

        usort(
            $lignes,
            static function (array $a, array $b): int {
                $t = ($a['type'] ?? '') <=> ($b['type'] ?? '');
                if ($t !== 0) {
                    return $t;
                }

                return ($a['echeance'] ?? '') <=> ($b['echeance'] ?? '');
            },
        );

        $vues = $this->agregerVues($lignes);
        $synthese = $this->syntheseRap($lignes);
        $vueNorm = $vue !== null && $vue !== '' ? strtoupper($vue) : null;
        $lignesFiltrees = $vueNorm === null
            ? $lignes
            : array_values(array_filter(
                $lignes,
                static fn (array $l): bool => ($l['vue'] ?? '') === $vueNorm,
            ));

        $nombreFiltre = count($lignesFiltrees);
        $pages = $nombreFiltre > 0 ? (int) ceil($nombreFiltre / $pageSize) : 0;
        if ($pages > 0 && $page > $pages) {
            $page = $pages;
        }
        $offset = ($page - 1) * $pageSize;
        $lignesPage = $nombreFiltre > 0
            ? array_slice($lignesFiltrees, $offset, $pageSize)
            : [];

        $totalRap = '0.00';
        $totalNegatifs = 0;
        foreach ($lignes as $l) {
            $totalRap = bcadd($totalRap, (string) $l['rap'], 2);
            if (bccomp((string) $l['rap'], '0.00', 2) < 0) {
                ++$totalNegatifs;
            }
        }

        $note = $sourcesActives === []
            ? 'Aucune source RAP. Importez XRAV, RAP avant BOP, dc-cdel et/ou ig-cdel. SPEC §10.1.'
            : sprintf('Sources : %s. SPEC §10.1.', implode(' · ', $sourcesActives));

        return [
            'periode' => [
                'id' => $periode->getId(),
                'exercice_annee' => $annee,
                'mois' => $periode->getMois(),
                'date_valeur' => $dateValeur->format('Y-m-d'),
                'delai_arriere_jours' => $delai,
            ],
            'note' => $note,
            'sources' => [
                'dc_rap_bop' => $aLotXrav,
                'dc_rap_avant_bop' => $aLotAvantBop,
                'dc_cdel' => $aLotDcCdel,
                'actives' => $sourcesActives,
            ],
            'kpis' => [
                'nb_lignes' => count($lignes),
                'total_rap' => $totalRap,
                'nb_rap_negatifs' => $totalNegatifs,
                'exclus_filtre' => $exclus['filtre'],
                'exclus_rap_negatif' => $exclus['rap_negatif'],
            ],
            'vues' => array_keys($vues),
            'vue' => $vueNorm,
            'agrege_vues' => $vues,
            'synthese' => $synthese,
            'nombre' => count($lignes),
            'nombre_filtre' => $nombreFiltre,
            'page' => $page,
            'page_size' => $pageSize,
            'pages' => $pages,
            'lignes' => $lignesPage,
            'lignes_tronquees' => $nombreFiltre > $pageSize,
        ];
    }

    /**
     * True si un RAP négatif subsiste dans la situation (blocage validation §9).
     * Les exclus CDEL (RAP ≤ 0 filtrés) ne bloquent pas.
     */
    public function aRapNegatif(?int $periodeId = null): bool
    {
        $s = $this->situation($periodeId);

        return ((int) ($s['kpis']['nb_rap_negatifs'] ?? 0)) > 0;
    }

    private function aLotSource(?int $periodeId, string $source): bool
    {
        if ($periodeId === null || $periodeId <= 0) {
            return false;
        }
        foreach ($this->lotImportRepository->lister($periodeId, StatutLotImport::ACTIF) as $lot) {
            $src = (string) ($lot->getParametres()['source'] ?? '');
            if ($src === $source || str_starts_with($src, $source)) {
                return $lot->getNbLignes() > 0;
            }
        }

        return false;
    }

    /**
     * @return list<DcRapLigne>
     */
    private function lireLignesRapDc(Periode $periode): array
    {
        $ids = [];
        foreach ($this->lotImportRepository->lister($periode->getId(), StatutLotImport::ACTIF) as $lot) {
            $src = (string) ($lot->getParametres()['source'] ?? '');
            if (in_array($src, ['dc-rap-bop', 'dc-rap-avant-bop'], true)) {
                $ids[] = (int) $lot->getId();
            }
        }

        return $this->dcRapLigneRepository->listerParLots($ids);
    }

    /**
     * @return list<DcCdel>
     */
    private function lireCdelDc(Periode $periode): array
    {
        $ids = [];
        foreach ($this->lotImportRepository->lister($periode->getId(), StatutLotImport::ACTIF) as $lot) {
            if ((string) ($lot->getParametres()['source'] ?? '') === 'dc-cdel') {
                $ids[] = (int) $lot->getId();
            }
        }

        return $this->dcCdelRepository->listerParLots($ids);
    }

    /**
     * @return list<IgOperation>
     */
    private function lignesCdel(Periode $periode, bool $prefererDc = false): array
    {
        unset($prefererDc);

        $lots = $this->lotImportRepository->lister($periode->getId(), StatutLotImport::ACTIF);
        $ids = [];
        foreach ($lots as $lot) {
            $source = (string) ($lot->getParametres()['source'] ?? '');
            if ($source === 'ig-cdel' || str_starts_with($source, 'ig-cdel')) {
                $ids[] = (int) $lot->getId();
            }
        }
        if ($ids === []) {
            return [];
        }

        /** @var list<IgOperation> $ops */
        $ops = $this->igOperationRepository->createQueryBuilder('o')
            ->andWhere('o.lot IN (:ids)')
            ->setParameter('ids', $ids)
            ->getQuery()
            ->getResult();

        return $ops;
    }

    /**
     * @return array<string, mixed>
     */
    private function normaliserLigneRap(
        string $source,
        string $ordonnance,
        ?string $nLig,
        ?\DateTimeInterface $echeance,
        ?\DateTimeInterface $dEmis,
        int $exercice,
        ?string $titre,
        ?string $nature,
        ?string $cCateg,
        ?string $ministere,
        ?string $beneficiaire,
        string $brut,
        string $rap,
        int $anneeValeur,
        \DateTimeInterface $dateValeur,
        int $delai,
    ): array {
        $decoupe = ExecutionRapCalcul::decouperRap($rap, $echeance, $dateValeur, $delai);
        $exLabel = ExecutionRapCalcul::exerciceCrnAnt($exercice, $anneeValeur);
        $type = ExecutionRapCalcul::typeTitre($titre);
        $categ = strtoupper(trim((string) $cCateg));
        if ($categ === '') {
            $categ = 'ENT';
        }

        return [
            'source' => $source,
            'ordonnance' => $ordonnance,
            'n_lig' => $nLig,
            'echeance' => $echeance?->format('Y-m-d'),
            'd_emis' => $dEmis?->format('Y-m-d'),
            'mois' => $dEmis?->format('n'),
            'exercice' => $exercice,
            'exercice_label' => $exLabel,
            'type' => $type,
            'invest' => ExecutionRapCalcul::estInvestissement($nature) ? 'Investissement' : 'Fonctionnement',
            'titre' => $titre,
            'nature' => $nature,
            'g_nat' => ExecutionRapCalcul::grandeNature($nature),
            'c_categ' => $categ,
            'ministere' => $ministere,
            'beneficiaire' => $beneficiaire,
            'brut' => $brut,
            'rap' => $rap,
            'arrieres' => $decoupe['arrieres'],
            'instances' => $decoupe['instances'],
            'statut' => $decoupe['statut'],
            'time_to_rap' => $decoupe['time_to_rap'],
            'vue' => ExecutionRapCalcul::cleVue($exLabel, $categ),
        ];
    }

    /**
     * @param list<array<string, mixed>> $lignes
     *
     * @return array<string, array{nb: int, rap: string, brut: string}>
     */
    private function agregerVues(array $lignes): array
    {
        $out = [];
        foreach ($lignes as $l) {
            $k = (string) $l['vue'];
            if (!isset($out[$k])) {
                $out[$k] = ['nb' => 0, 'rap' => '0.00', 'brut' => '0.00'];
            }
            ++$out[$k]['nb'];
            $out[$k]['rap'] = bcadd($out[$k]['rap'], (string) $l['rap'], 2);
            $out[$k]['brut'] = bcadd($out[$k]['brut'], (string) $l['brut'], 2);
        }
        ksort($out);

        return $out;
    }

    /**
     * RAP Synthèse — SPEC §10.1 / CSV 60 (ANT/CRN × ENT/AGC/TPG/CDEL × FCT/INV).
     *
     * @param list<array<string, mixed>> $lignes
     *
     * @return array{
     *   lignes: list<array<string, mixed>>,
     *   matrice: list<array<string, mixed>>,
     *   totaux: array<string, string>
     * }
     */
    private function syntheseRap(array $lignes): array
    {
        return RapSyntheseBuilder::depuisLignes($lignes);
    }

    private function exigerPeriode(?int $periodeId): Periode
    {
        if ($periodeId !== null && $periodeId > 0) {
            $p = $this->periodeRepository->find($periodeId);
            if (!$p instanceof Periode) {
                throw new DonneesInvalidesException(sprintf('Période #%d introuvable.', $periodeId));
            }

            return $p;
        }
        $periodes = $this->periodeRepository->createQueryBuilder('p')
            ->leftJoin('p.exercice', 'e')->addSelect('e')
            ->orderBy('e.annee', 'DESC')->addOrderBy('p.mois', 'DESC')
            ->setMaxResults(1)->getQuery()->getResult();
        if ($periodes === []) {
            throw new DonneesInvalidesException('Aucune période SROT.');
        }

        return $periodes[0];
    }
}
