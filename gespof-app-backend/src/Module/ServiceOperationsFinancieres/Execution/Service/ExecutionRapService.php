<?php

declare(strict_types=1);

namespace App\Module\ServiceOperationsFinancieres\Execution\Service;

use App\Module\ServiceOperationsFinancieres\Commun\Periode\Repository\PeriodeRepository;
use App\Module\ServiceOperationsFinancieres\Commun\Support\LigneImportUtilitaire;
use App\Module\ServiceOperationsFinancieres\Entite\Periode;
use App\Module\ServiceOperationsFinancieres\Entite\Rap\RapProductionLigne;
use App\Module\ServiceOperationsFinancieres\Execution\Support\ExecutionRapCalcul;
use App\Module\ServiceOperationsFinancieres\Execution\Support\RapSyntheseBuilder;
use App\Shared\Exception\DonneesInvalidesException;

/**
 * Situation des RAP — lit la dernière production BRUT ACTIVE (SPEC-RAP-production §5).
 */
class ExecutionRapService
{
    public function __construct(
        private readonly PeriodeRepository $periodeRepository,
        private readonly RapProductionService $rapProductionService,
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

        $pack = $this->rapProductionService->lignesBrutActives($annee, $dateValeur);
        if ($pack['production'] === null) {
            return [
                'periode' => [
                    'id' => $periode->getId(),
                    'exercice_annee' => $annee,
                    'mois' => $periode->getMois(),
                    'date_valeur' => $dateValeur->format('Y-m-d'),
                    'delai_arriere_jours' => $periode->getExercice()->getDelaiArriereJours(),
                ],
                'note' => 'Situation des RAP non produite',
                'non_produite' => true,
                'sources' => [
                    'production' => null,
                    'actives' => [],
                ],
                'kpis' => [
                    'nb_lignes' => 0,
                    'total_rap' => '0.00',
                    'nb_rap_negatifs' => 0,
                    'exclus_filtre' => 0,
                    'exclus_rap_negatif' => 0,
                ],
                'vues' => [],
                'vue' => null,
                'agrege_vues' => [],
                'synthese' => RapSyntheseBuilder::depuisLignes([]),
                'nombre' => 0,
                'nombre_filtre' => 0,
                'page' => 1,
                'page_size' => $pageSize,
                'pages' => 0,
                'lignes' => [],
                'lignes_tronquees' => false,
            ];
        }

        $lignes = [];
        foreach ($pack['lignes'] as $cols) {
            $sourceEntite = (string) ($cols['_source_entite'] ?? RapProductionLigne::SOURCE_BOP);
            unset($cols['_source_entite']);
            if ($sourceEntite === RapProductionLigne::SOURCE_CDEL) {
                $lignes[] = $this->depuisCdelProduction($cols, $annee);
            } else {
                $lignes[] = $this->depuisRapProduction($cols, $sourceEntite);
            }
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
        $synthese = RapSyntheseBuilder::depuisLignes($lignes);
        $vueNorm = $vue !== null && $vue !== '' ? strtoupper($vue) : null;
        $lignesFiltrees = $vueNorm === null
            ? $lignes
            : array_values(array_filter(
                $lignes,
                static fn (array $l): bool => ($l['vue'] ?? '') === $vueNorm,
            ));

        $nombreFiltre = \count($lignesFiltrees);
        $pages = $nombreFiltre > 0 ? (int) ceil($nombreFiltre / $pageSize) : 0;
        if ($pages > 0 && $page > $pages) {
            $page = $pages;
        }
        $offset = ($page - 1) * $pageSize;
        $lignesPage = $nombreFiltre > 0
            ? \array_slice($lignesFiltrees, $offset, $pageSize)
            : [];

        $totalRap = '0.00';
        $totalNegatifs = 0;
        foreach ($lignes as $l) {
            $totalRap = bcadd($totalRap, (string) $l['rap'], 2);
            if (bccomp((string) $l['rap'], '0.00', 2) < 0) {
                ++$totalNegatifs;
            }
        }

        $prod = $pack['production'];

        return [
            'periode' => [
                'id' => $periode->getId(),
                'exercice_annee' => $annee,
                'mois' => $periode->getMois(),
                'date_valeur' => $dateValeur->format('Y-m-d'),
                'delai_arriere_jours' => $periode->getExercice()->getDelaiArriereJours(),
            ],
            'note' => sprintf(
                'Production BRUT v%d du %s (date de valeur %s).',
                $prod['version'] ?? 0,
                $prod['cree_le'] ?? '',
                $prod['date_fin'] ?? '',
            ),
            'non_produite' => false,
            'sources' => [
                'production_id' => $prod['id'] ?? null,
                'actives' => ['sof_rap_production BRUT'],
            ],
            'kpis' => [
                'nb_lignes' => \count($lignes),
                'total_rap' => $totalRap,
                'nb_rap_negatifs' => $totalNegatifs,
                'exclus_filtre' => 0,
                'exclus_rap_negatif' => 0,
            ],
            'vues' => array_keys($vues),
            'vue' => $vueNorm,
            'agrege_vues' => $vues,
            'synthese' => $synthese,
            'nombre' => \count($lignes),
            'nombre_filtre' => $nombreFiltre,
            'page' => $page,
            'page_size' => $pageSize,
            'pages' => $pages,
            'lignes' => $lignesPage,
            'lignes_tronquees' => $nombreFiltre > $pageSize,
            'production' => $prod,
        ];
    }

    public function aRapNegatif(?int $periodeId = null): bool
    {
        $s = $this->situation($periodeId);

        return ((int) ($s['kpis']['nb_rap_negatifs'] ?? 0)) > 0;
    }

    /**
     * @param array<string, mixed> $cols
     *
     * @return array<string, mixed>
     */
    private function depuisRapProduction(array $cols, string $sourceEntite): array
    {
        $exLabel = (string) ($cols['EXERCICE'] ?? 'ANT');
        $categ = strtoupper(trim((string) ($cols['C_CATEG'] ?? 'ENT')));
        $type = (string) ($cols['TYPE'] ?? 'FCT');
        $rap = LigneImportUtilitaire::montant($cols['RAP'] ?? '0');
        $source = $sourceEntite === RapProductionLigne::SOURCE_AVANT_BOP ? 'avant_bop' : 'xrav';

        return [
            'source' => $source,
            'ordonnance' => (string) ($cols['ORDONNANCE'] ?? ''),
            'n_lig' => isset($cols['N_LIG']) ? (string) $cols['N_LIG'] : null,
            'echeance' => $cols['ECHÉANCE'] ?? null,
            'd_emis' => $cols['D_EMIS'] ?? null,
            'mois' => $cols['Mois'] ?? null,
            'exercice' => (int) ($cols['EX'] ?? 0),
            'exercice_label' => $exLabel,
            'type' => $type,
            'invest' => (string) ($cols['Invest'] ?? ''),
            'titre' => isset($cols['TIT']) ? (string) $cols['TIT'] : null,
            'nature' => isset($cols['NAT']) ? (string) $cols['NAT'] : null,
            'g_nat' => ExecutionRapCalcul::grandeNature(isset($cols['NAT']) ? (string) $cols['NAT'] : null),
            'c_categ' => $categ,
            'ministere' => isset($cols['MIN']) ? (string) $cols['MIN'] : null,
            'beneficiaire' => isset($cols['NOM']) ? (string) $cols['NOM'] : null,
            'brut' => LigneImportUtilitaire::montant($cols['M_BRUT'] ?? $rap),
            'rap' => $rap,
            'arrieres' => LigneImportUtilitaire::montant($cols['Arriérés'] ?? '0'),
            'instances' => LigneImportUtilitaire::montant($cols['Instances'] ?? '0'),
            'statut' => (string) ($cols['STATUT'] ?? ''),
            'time_to_rap' => $cols['time_to_RAP'] ?? null,
            'vue' => ExecutionRapCalcul::cleVue($exLabel, $categ),
        ];
    }

    /**
     * @param array<string, mixed> $cols
     *
     * @return array<string, mixed>
     */
    private function depuisCdelProduction(array $cols, int $annee): array
    {
        $rap = LigneImportUtilitaire::montant($cols['RAP'] ?? '0');
        $aagest = (int) ($cols['AAGEST'] ?? $annee);
        $exLabel = $aagest === $annee ? 'CRN' : 'ANT';

        return [
            'source' => 'cdel',
            'ordonnance' => (string) ($cols['N_AD'] ?? ''),
            'n_lig' => null,
            'echeance' => null,
            'd_emis' => null,
            'mois' => null,
            'exercice' => $aagest,
            'exercice_label' => $exLabel,
            'type' => 'FCT',
            'invest' => 'Fonctionnement',
            'titre' => isset($cols['C_TITR']) ? (string) $cols['C_TITR'] : null,
            'nature' => null,
            'g_nat' => null,
            'c_categ' => 'CDEL',
            'ministere' => null,
            'beneficiaire' => isset($cols['L_MIS']) ? (string) $cols['L_MIS'] : null,
            'brut' => $rap,
            'rap' => $rap,
            'arrieres' => $exLabel === 'ANT' ? $rap : '0.00',
            'instances' => $exLabel === 'CRN' ? $rap : '0.00',
            'statut' => $exLabel === 'ANT' ? 'Arriérés' : 'Instances',
            'time_to_rap' => 0,
            'vue' => ExecutionRapCalcul::cleVue($exLabel, 'CDEL'),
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
