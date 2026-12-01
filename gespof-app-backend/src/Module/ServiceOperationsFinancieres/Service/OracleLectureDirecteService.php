<?php

declare(strict_types=1);

namespace App\Module\ServiceOperationsFinancieres\Service;

use App\Module\ServiceOperationsFinancieres\Extraction\ExtractionRegistry;
use App\Module\ServiceOperationsFinancieres\Repository\ScriptPoolSof;
use App\Module\ServiceOperationsFinancieres\Support\OracleExtractionParallele;
use App\Module\ServiceOperationsFinancieres\Support\PlageDates;
use App\Module\ServiceOperationsFinancieres\Support\SofOracleLignesCache;
use App\Shared\Exception\DonneesInvalidesException;

/**
 * Lecture Oracle directe par preset (sans sof_lot_import).
 */
final class OracleLectureDirecteService
{
    public function __construct(
        private readonly ScriptPoolSof $scriptPoolSof,
        private readonly ExtractionRegistry $registry,
        private readonly RecettesDouanieresService $recettesDouanieresService,
        private readonly RecettesPetrolieresService $recettesPetrolieresService,
        private readonly DepensesOracleService $depensesOracleService,
        private readonly TvaOracleService $tvaOracleService,
        private readonly IgMouvementsFondsService $igMouvementsFondsService,
        private readonly SofOracleLignesCache $oracleCache,
        private readonly OracleExtractionParallele $extractionParallele,
    ) {
    }

    /**
     * Préchauffe plusieurs presets en parallèle (workers console).
     * Si le cache est déjà chaud, chaque worker revient immédiatement.
     *
     * @param list<string> $presets
     */
    public function prechauffer(array $presets, PlageDates $plage, bool $force = false): void
    {
        $presets = array_values(array_unique(array_filter(
            array_map(static fn (mixed $p): string => trim((string) $p), $presets),
            static fn (string $p): bool => $p !== '',
        )));
        if ($presets === []) {
            return;
        }

        if (\count($presets) === 1) {
            $this->lireToutes($presets[0], $plage, $force);

            return;
        }

        $jobs = [];
        foreach ($presets as $preset) {
            $argv = [
                'sof:oracle:lire-preset',
                $preset,
                '--debut='.$plage->debutIso(),
                '--fin='.$plage->finIso(),
            ];
            if ($force) {
                $argv[] = '--force';
            }
            $jobs[] = $argv;
        }

        $this->extractionParallele->executer($jobs);
    }

    private function cleCache(string $preset, PlageDates $plage): string
    {
        return 'sof.ora.live.'.$preset.'.'.$plage->debut->format('Ymd').'.'.$plage->fin->format('Ymd');
    }

    /**
     * @return array{
     *   preset: string,
     *   libelle: string,
     *   plage: array{debut: string, fin: string},
     *   nombre: int,
     *   page: int,
     *   page_size: int,
     *   pages: int,
     *   lignes: list<array<string, mixed>>,
     *   source: string
     * }
     */
    public function lire(
        string $preset,
        PlageDates $plage,
        int $page = 1,
        int $pageSize = 50,
        bool $force = false,
    ): array {
        if (\function_exists('ini_set')) {
            @ini_set('memory_limit', '2048M');
            @ini_set('max_execution_time', '0');
        }
        @set_time_limit(0);

        $def = $this->registry->trouver($preset);
        if ($def === null) {
            throw new DonneesInvalidesException(sprintf('Preset inconnu : %s', $preset));
        }
        if (!$def->oracleDisponible()) {
            throw new DonneesInvalidesException(sprintf(
                'Le preset %s n’a pas de source Oracle (dépôt fichier uniquement).',
                $preset,
            ));
        }

        $page = max(1, $page);
        $pageSize = min(200, max(1, $pageSize));
        $debut = $plage->debutIso();
        $fin = $plage->finIso();
        $debutFr = $plage->debut->format('d/m/Y');
        $finFr = $plage->fin->format('d/m/Y');
        $cle = $this->cleCache($preset, $plage);

        try {
            /** @var list<array<string, mixed>> $brutes */
            $brutes = $this->oracleCache->obtenir(
                $cle,
                fn (): array => $this->extraire($preset, $debut, $fin, $debutFr, $finFr, $plage),
                $force,
            );
        } catch (\Throwable $e) {
            throw new DonneesInvalidesException(
                sprintf('Lecture Oracle %s impossible : %s', $preset, $e->getMessage()),
            );
        }

        $nombre = \count($brutes);
        $pages = $nombre > 0 ? (int) ceil($nombre / $pageSize) : 0;
        if ($pages > 0 && $page > $pages) {
            $page = $pages;
        }
        $slice = $nombre > 0
            ? \array_slice($brutes, ($page - 1) * $pageSize, $pageSize)
            : [];

        return [
            'preset' => $preset,
            'libelle' => $def->libelle,
            'plage' => ['debut' => $debut, 'fin' => $fin],
            'nombre' => $nombre,
            'page' => $page,
            'page_size' => $pageSize,
            'pages' => $pages,
            'lignes' => $slice,
            'source' => 'oracle_live',
        ];
    }

    /**
     * Toutes les lignes Oracle (sans pagination) — exécution des dépenses SPEC §2.
     *
     * @return array{
     *   preset: string,
     *   libelle: string,
     *   plage: array{debut: string, fin: string},
     *   nombre: int,
     *   lignes: list<array<string, mixed>>,
     *   extrait_le: string,
     *   source: string
     * }
     */
    public function lireToutes(
        string $preset,
        PlageDates $plage,
        bool $force = false,
    ): array {
        if (\function_exists('ini_set')) {
            @ini_set('memory_limit', '2048M');
            @ini_set('max_execution_time', '0');
        }
        @set_time_limit(0);

        $def = $this->registry->trouver($preset);
        if ($def === null) {
            throw new DonneesInvalidesException(sprintf('Preset inconnu : %s', $preset));
        }
        if (!$def->oracleDisponible()) {
            throw new DonneesInvalidesException(sprintf(
                'Le preset %s n’a pas de source Oracle (dépôt fichier uniquement).',
                $preset,
            ));
        }

        $debut = $plage->debutIso();
        $fin = $plage->finIso();
        $debutFr = $plage->debut->format('d/m/Y');
        $finFr = $plage->fin->format('d/m/Y');
        $cle = $this->cleCache($preset, $plage);
        $extraitLe = (new \DateTimeImmutable())->format(\DateTimeInterface::ATOM);

        try {
            /** @var list<array<string, mixed>> $brutes */
            $brutes = $this->oracleCache->obtenir(
                $cle,
                fn (): array => $this->extraire($preset, $debut, $fin, $debutFr, $finFr, $plage),
                $force,
            );
        } catch (\Throwable $e) {
            throw new DonneesInvalidesException(
                sprintf('Lecture Oracle %s impossible : %s', $preset, $e->getMessage()),
            );
        }

        return [
            'preset' => $preset,
            'libelle' => $def->libelle,
            'plage' => ['debut' => $debut, 'fin' => $fin],
            'nombre' => \count($brutes),
            'lignes' => $brutes,
            'extrait_le' => $extraitLe,
            'source' => 'oracle_live',
        ];
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function extraire(
        string $preset,
        string $debut,
        string $fin,
        string $debutFr,
        string $finFr,
        PlageDates $plage,
    ): array {
        return match ($preset) {
            'ig-douanes' => $this->aplatirDouanes(
                $this->recettesDouanieresService->extraireLot($debut, $fin),
            ),
            'ig-rusid' => $this->scriptPoolSof->extraireRecettesDouanieresRusid($debutFr, $finFr),
            'ig-beac' => (array) ($this->recettesPetrolieresService->extraireOpBeac($debut, $fin)['lignes'] ?? []),
            'ig-petrole-1812-201' => $this->scriptPoolSof->extraireRecettesPetrolieres1812201($debutFr, $finFr),
            'ig-petrole-comptes' => $this->scriptPoolSof->extraireRecettesPetrolieresEtatParCompte($debutFr, $finFr),
            'ig-recettes-fiscales' => $this->scriptPoolSof->extraireRecettesFiscalesVidr($debutFr, $finFr),
            'ig-tva' => (array) ($this->tvaOracleService->extraireRemboursementsIg($debut, $fin)['lignes'] ?? []),
            'dc-xrgm-tva' => $this->scriptPoolSof->extraireDepensesRemboursementsTvaExercice($debutFr, $finFr),
            'dc-xram-tva' => $this->scriptPoolSof->extraireDepensesResteAPayer478131($debutFr, $finFr),
            'dc-xrgv' => $this->scriptPoolSof->extraireDepensesReglementsOrdonnancesXrgv($debutFr, $finFr),
            'ig-cdel-4742' => $this->scriptPoolSof->extraireDepensesCreditsDelegues($debutFr, $finFr),
            'dc-cdel' => $this->scriptPoolSof->extraireDcSituationCreditsDelegues(
                (int) $plage->fin->format('Y'),
                null,
            ),
            'ig-avances-etat' => (array) ($this->depensesOracleService->extraireAvancesEtat($debut, $fin)['lignes'] ?? []),
            'ig-avances-postes' => (array) ($this->depensesOracleService->extraireAvancesPoste($debut, $fin)['lignes'] ?? []),
            'ig-rcdd' => $this->scriptPoolSof->extraireDepensesEtatsLiquidation($debutFr, $finFr),
            'dc-xrav' => $this->scriptPoolSof->extraireDcRapModeBop($debutFr, $finFr),
            'dc-xlop' => $this->scriptPoolSof->extraireDcOrdonnancesVisees(
                $debutFr,
                $finFr,
                (int) $plage->fin->format('Y'),
            ),
            'ig-mvm-fe' => $this->igMouvementsFondsService->lireOracle($debut, $fin),
            default => throw new DonneesInvalidesException(sprintf('Preset Oracle non branché : %s', $preset)),
        };
    }

    /**
     * @param array<string, mixed> $extraction
     *
     * @return list<array<string, mixed>>
     */
    private function aplatirDouanes(array $extraction): array
    {
        $out = [];
        foreach ($extraction['comptes'] ?? [] as $entree) {
            $compte = $entree['compte'] ?? null;
            foreach ($entree['operations'] ?? [] as $op) {
                $op['_compte'] = $compte;
                $out[] = $op;
            }
            foreach ($entree['rusid'] ?? [] as $op) {
                $op['_compte'] = $compte;
                $out[] = $op;
            }
        }

        return $out;
    }
}
