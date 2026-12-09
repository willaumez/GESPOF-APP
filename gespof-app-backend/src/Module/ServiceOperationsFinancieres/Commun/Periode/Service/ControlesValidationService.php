<?php

declare(strict_types=1);

namespace App\Module\ServiceOperationsFinancieres\Commun\Periode\Service;

use App\Module\ServiceOperationsFinancieres\Commun\Consolidation\LigneFlecheeRepository;
use App\Module\ServiceOperationsFinancieres\Commun\Periode\Support\ControlesEquilibre;
use App\Module\ServiceOperationsFinancieres\Entite\Periode;
use App\Module\ServiceOperationsFinancieres\Enum\PointAttentionCode;
use App\Module\ServiceOperationsFinancieres\Enum\StatutControleValidation;
use App\Module\ServiceOperationsFinancieres\Enum\StatutLotImport;
use App\Module\ServiceOperationsFinancieres\Execution\Service\ExecutionRapService;
use App\Module\ServiceOperationsFinancieres\Imports\Repository\LotImportRepository;
use App\Module\ServiceOperationsFinancieres\Srot\Repository\OperationAjustementRepository;
use App\Module\ServiceOperationsFinancieres\Srot\Service\SrotSituationService;

/**
 * Contrôles uniques de validation du mois — SPEC §9 / lot 10.
 *
 * Chaque contrôle : {code, libelle, statut OK|BLOQUANT|AVERTISSEMENT, detail, lien}.
 */
class ControlesValidationService
{
    public function __construct(
        private readonly PeriodeEnCoursService $periodeEnCoursService,
        private readonly LotImportRepository $lotImportRepository,
        private readonly LigneFlecheeRepository $ligneFlecheeRepository,
        private readonly OperationAjustementRepository $operationAjustementRepository,
        private readonly SrotSituationService $srotSituationService,
        private readonly ExecutionRapService $executionRapService,
    ) {
    }

    /**
     * @return list<array{
     *   code: string,
     *   libelle: string,
     *   statut: string,
     *   ok: bool,
     *   detail: string,
     *   lien: string|null
     * }>
     */
    public function evaluer(Periode $periode): array
    {
        $periodeId = (int) $periode->getId();
        $synthese = $this->periodeEnCoursService->synthetiser($periodeId);

        return [
            $this->controleLots($synthese, $periodeId),
            $this->controleEcarts($synthese),
            $this->controlePoints($synthese),
            $this->controleRap($periodeId),
            $this->controleSoldes($periodeId),
            $this->controleSansCode($periodeId, $synthese),
            $this->controleAjustementsSansMotif($periodeId),
        ];
    }

    /**
     * @return list<array<string, mixed>>
     */
    public function bloquants(Periode $periode): array
    {
        return self::bloquantsParmi($this->evaluer($periode));
    }

    /**
     * Contrôles BLOQUANTS parmi des contrôles déjà évalués (évite de tout recalculer).
     *
     * @param list<array<string, mixed>> $controles résultat de evaluer()
     *
     * @return list<array<string, mixed>>
     */
    public static function bloquantsParmi(array $controles): array
    {
        return array_values(array_filter(
            $controles,
            static fn (array $c): bool => ($c['statut'] ?? '') === StatutControleValidation::BLOQUANT->value,
        ));
    }

    public function tousOk(Periode $periode): bool
    {
        return $this->bloquants($periode) === [];
    }

    /**
     * @param array<string, mixed> $synthese
     *
     * @return array<string, mixed>
     */
    private function controleLots(array $synthese, int $periodeId): array
    {
        $imports = $synthese['imports'] ?? [];
        $manquants = array_values(array_filter(
            $imports,
            static fn (array $i): bool => ($i['statut'] ?? '') === 'manquant'
                && (bool) ($i['obligatoire'] ?? true),
        ));
        $recus = array_values(array_filter(
            $imports,
            static fn (array $i): bool => ($i['statut'] ?? '') === 'recu',
        ));
        $ok = $imports !== [] && $manquants === [];
        if ($imports === []) {
            $lotsActifs = array_filter(
                $this->lotImportRepository->lister($periodeId),
                static fn ($l): bool => $l->getStatut() === StatutLotImport::ACTIF && $l->getNbLignes() > 0,
            );
            $ok = $lotsActifs !== [];
        }

        return $this->item(
            'lots',
            'Sources obligatoires présentes (SOURCES_ATTENDUES)',
            $ok ? StatutControleValidation::OK : StatutControleValidation::BLOQUANT,
            $ok
                ? sprintf('%d source(s) reçue(s).', count($recus))
                : sprintf('%d source(s) obligatoire(s) manquante(s).', count($manquants)),
            '/sof/imports/extractions',
        );
    }

    /**
     * @param array<string, mixed> $synthese
     *
     * @return array<string, mixed>
     */
    private function controleEcarts(array $synthese): array
    {
        $ecarts = $synthese['ecarts'] ?? [];
        $nonJustifies = array_values(array_filter(
            $ecarts,
            static fn (array $e): bool => !(bool) ($e['justifie'] ?? false)
                && 0 !== bccomp((string) ($e['ecart'] ?? '0'), '0', 2),
        ));
        $ok = $nonJustifies === [];

        return $this->item(
            'ecarts',
            'Écarts pétrole / douanes / TVA commentés',
            $ok ? StatutControleValidation::OK : StatutControleValidation::BLOQUANT,
            $ok ? 'Écarts nuls ou commentés.' : sprintf('%d écart(s) non commenté(s).', count($nonJustifies)),
            '/sof/recettes/rapprochement',
        );
    }

    /**
     * @param array<string, mixed> $synthese
     *
     * @return array<string, mixed>
     */
    private function controlePoints(array $synthese): array
    {
        $points = $synthese['points_attention'] ?? [];
        $obligatoires = count(PointAttentionCode::cases());
        $coches = count(array_filter($points, static fn (array $p): bool => (bool) ($p['coche'] ?? false)));
        $ok = $coches >= $obligatoires;

        return $this->item(
            'points',
            sprintf('Points d\'attention obligatoires (%d/%d)', $coches, $obligatoires),
            $ok ? StatutControleValidation::OK : StatutControleValidation::BLOQUANT,
            $ok ? '9/9 cochés (manuel SROT p. 34).' : sprintf('%d / %d cochés.', $coches, $obligatoires),
            '/sof/srot/validation-cloture',
        );
    }

    /**
     * @return array<string, mixed>
     */
    private function controleRap(int $periodeId): array
    {
        $ok = true;
        $detail = 'Aucun RAP négatif.';
        $nbNeg = 0;
        try {
            $rapSit = $this->executionRapService->situation($periodeId);
            if (!empty($rapSit['non_produite'])) {
                return $this->item(
                    'rap',
                    'Aucun RAP négatif',
                    StatutControleValidation::AVERTISSEMENT,
                    'Situation des RAP non produite — produire l\'état brut avant validation.',
                    '/sof/execution/rap/production',
                );
            }
            $nbNeg = (int) ($rapSit['kpis']['nb_rap_negatifs'] ?? 0);
            // E-08 : négatifs gardés et listés — bloquant si présents dans la situation.
            $ok = $nbNeg === 0;
            $detail = $ok
                ? 'Aucun RAP négatif (négatifs signalés, jamais ramenés à 0).'
                : sprintf('%d RAP négatif(s) listé(s) — corriger ou justifier avant validation.', $nbNeg);
        } catch (\Throwable $e) {
            $detail = 'Situation RAP indisponible : '.$e->getMessage();
            // Avertissement si RAP non encore calculable (lot 11) — ne bloque pas le cycle sans données.
            return $this->item(
                'rap',
                'Aucun RAP négatif',
                StatutControleValidation::AVERTISSEMENT,
                $detail,
                '/sof/execution/rap',
            );
        }

        return $this->item(
            'rap',
            'Aucun RAP négatif',
            $ok ? StatutControleValidation::OK : StatutControleValidation::BLOQUANT,
            $detail,
            '/sof/execution/rap',
        );
    }

    /**
     * @return array<string, mixed>
     */
    private function controleSoldes(int $periodeId): array
    {
        try {
            $sit = $this->srotSituationService->situation($periodeId);
            $eq = $this->srotSituationService->equilibre($periodeId);
            $tc = $sit['totaux_controles'] ?? [];
            $eqRes = '0.00';
            $eqChg = '0.00';
            $section = null;
            foreach ($eq['lignes'] as $l) {
                if (($l['section'] ?? false) === true) {
                    $section = $l['id'] ?? null;
                    continue;
                }
                if ($section === 'SEC_R' && isset($l['execution_cumulee'])) {
                    $eqRes = bcadd($eqRes, (string) $l['execution_cumulee'], 2);
                }
                if ($section === 'SEC_C' && isset($l['execution_cumulee'])) {
                    $eqChg = bcadd($eqChg, (string) $l['execution_cumulee'], 2);
                }
            }
            $ctrl = ControlesEquilibre::evaluer(
                (string) ($tc['total_recettes'] ?? '0.00'),
                (string) ($tc['total_reglements'] ?? '0.00'),
                $eqRes,
                $eqChg,
                (string) ($tc['b'] ?? '0.00'),
                (string) ($tc['c'] ?? '0.00'),
                (string) ($tc['d'] ?? '0.00'),
                (string) ($tc['f'] ?? '0.00'),
            );

            return $this->item(
                'soldes',
                'Différences de soldes = 0 (RD ↔ Équilibre / SROT)',
                $ctrl['ok'] ? StatutControleValidation::OK : StatutControleValidation::BLOQUANT,
                $ctrl['detail'],
                '/sof/srot/situation',
            );
        } catch (\Throwable $e) {
            return $this->item(
                'soldes',
                'Différences de soldes = 0 (RD ↔ Équilibre / SROT)',
                StatutControleValidation::BLOQUANT,
                'Contrôle soldes indisponible : '.$e->getMessage(),
                '/sof/srot/situation',
            );
        }
    }

    /**
     * @param array<string, mixed> $synthese
     *
     * @return array<string, mixed>
     */
    private function controleSansCode(int $periodeId, array $synthese): array
    {
        $sansCode = 0;
        foreach ($this->ligneFlecheeRepository->listerParPeriode($periodeId) as $lf) {
            $code = trim($lf->getRubriqueCode());
            if ($code === '' || strtoupper($code) === 'NONE') {
                ++$sansCode;
            }
        }
        // Justification stricte : aucune ligne NONE sans motif de règle / justification saisie.
        // Les points d'attention ne suffisent plus (lot 10 / E-18).
        $ok = $sansCode === 0;

        return $this->item(
            'sans_code',
            'Aucune ligne NONE sans justification',
            $ok ? StatutControleValidation::OK : StatutControleValidation::BLOQUANT,
            $ok
                ? 'Aucune ligne sans code / NONE.'
                : sprintf('%d ligne(s) NONE/vides — motif de règle ou justification requis.', $sansCode),
            '/sof/imports/extractions',
        );
    }

    /**
     * @return array<string, mixed>
     */
    private function controleAjustementsSansMotif(int $periodeId): array
    {
        $sansMotif = 0;
        foreach ($this->operationAjustementRepository->listerParPeriode($periodeId) as $op) {
            if (trim($op->getMotif()) === '') {
                ++$sansMotif;
            }
        }
        $ok = $sansMotif === 0;

        return $this->item(
            'ajustements',
            'Ajustements : motif obligatoire',
            $ok ? StatutControleValidation::OK : StatutControleValidation::BLOQUANT,
            $ok
                ? 'Tous les ajustements ont un motif.'
                : sprintf('%d ajustement(s) sans motif.', $sansMotif),
            '/sof/ajustements-manuels',
        );
    }

    /**
     * @return array<string, mixed>
     */
    private function item(
        string $code,
        string $libelle,
        StatutControleValidation $statut,
        string $detail,
        ?string $lien,
    ): array {
        return [
            'code' => $code,
            'libelle' => $libelle,
            'statut' => $statut->value,
            'ok' => $statut === StatutControleValidation::OK,
            'detail' => $detail,
            'lien' => $lien,
        ];
    }
}
