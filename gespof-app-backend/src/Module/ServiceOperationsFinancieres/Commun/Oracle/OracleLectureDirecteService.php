<?php

declare(strict_types=1);

namespace App\Module\ServiceOperationsFinancieres\Commun\Oracle;

use App\Module\ServiceOperationsFinancieres\Commun\Page\Repository\OracleSnapshotRepository;
use App\Module\ServiceOperationsFinancieres\Commun\Support\PlageDates;
use App\Module\ServiceOperationsFinancieres\Depenses\Service\DepensesOracleService;
use App\Module\ServiceOperationsFinancieres\Entite\Page\OracleSnapshot;
use App\Module\ServiceOperationsFinancieres\Imports\Extraction\Service\IgMouvementsFondsService;
use App\Module\ServiceOperationsFinancieres\Imports\Extraction\Support\ExtractionRegistry;
use App\Module\ServiceOperationsFinancieres\Recettes\Douanes\RecettesDouanieresService;
use App\Module\ServiceOperationsFinancieres\Recettes\Petrole\Service\RecettesPetrolieresService;
use App\Module\ServiceOperationsFinancieres\Recettes\Tva\TvaOracleService;
use App\Module\ServiceOperationsFinancieres\Referentiels\Repository\ReferentielFiscalRepository;
use App\Module\ServiceOperationsFinancieres\Referentiels\Service\ComptesExtractionPrerequis;
use App\Shared\Exception\DonneesInvalidesException;

/**
 * Lecture Oracle par preset.
 * force=false : snapshot Postgres (sof_oracle_snapshot) uniquement — jamais Oracle live.
 * force=true  : lecture Oracle via le cache sof.oracle.cache (job Actualiser, préchargement) ;
 *               relireOracle=false réutilise une lecture de moins de SOF_SYNC_FRESHNESS minutes,
 *               relireOracle=true relit Oracle dans tous les cas.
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
        private readonly OracleSnapshotRepository $oracleSnapshotRepository,
        private readonly ComptesExtractionPrerequis $comptesExtractionPrerequis,
        private readonly ReferentielFiscalRepository $referentielFiscal,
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

        $charge = $this->chargerLignes($preset, $plage, $force);
        $brutes = $charge['lignes'];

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
            'source' => $charge['source'],
        ];
    }

    /**
     * Toutes les lignes Oracle (sans pagination) — exécution des dépenses SPEC §2.
     * Source : postgres | vide (force=false), oracle_live (lu à l'instant) | cache_oracle (lecture récente réutilisée).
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
        bool $relireOracle = true,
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
        if ($force) {
            $blocage = $this->comptesExtractionPrerequis->messagePourPreset($preset);
            if ($blocage !== null) {
                throw new DonneesInvalidesException($blocage);
            }
        }

        $debut = $plage->debutIso();
        $fin = $plage->finIso();
        $charge = $this->chargerLignes($preset, $plage, $force, $relireOracle);

        return [
            'preset' => $preset,
            'libelle' => $def->libelle,
            'plage' => ['debut' => $debut, 'fin' => $fin],
            'nombre' => \count($charge['lignes']),
            'lignes' => $charge['lignes'],
            'extrait_le' => $charge['extrait_le'],
            'source' => $charge['source'],
        ];
    }

    /**
     * @return array{lignes: list<array<string, mixed>>, source: string, extrait_le: string}
     */
    private function chargerLignes(string $preset, PlageDates $plage, bool $force, bool $relireOracle = true): array
    {
        if (!$force) {
            $snap = $this->oracleSnapshotRepository->trouver($preset, $plage->debut, $plage->fin);
            if ($snap instanceof OracleSnapshot) {
                return [
                    'lignes' => $snap->getLignes(),
                    'source' => 'postgres',
                    'extrait_le' => $snap->getExtraitLe()->format(\DateTimeInterface::ATOM),
                ];
            }

            return [
                'lignes' => [],
                'source' => 'vide',
                'extrait_le' => (new \DateTimeImmutable())->format(\DateTimeInterface::ATOM),
            ];
        }

        $debut = $plage->debutIso();
        $fin = $plage->finIso();
        $debutFr = $plage->debut->format('d/m/Y');
        $finFr = $plage->fin->format('d/m/Y');
        $cle = $this->cleCache($preset, $plage);

        try {
            $lecture = $this->oracleCache->obtenirAvecDate(
                $cle,
                fn (): array => $this->extraire($preset, $debut, $fin, $debutFr, $finFr, $plage, $relireOracle),
                $relireOracle,
                SofOracleLignesCache::tags($preset, $plage->debut, $plage->fin),
            );
        } catch (\Throwable $e) {
            throw new DonneesInvalidesException(
                sprintf('Lecture Oracle %s impossible : %s', $preset, $e->getMessage()),
            );
        }

        /** @var list<array<string, mixed>> $brutes */
        $brutes = $lecture['valeur'];

        return [
            'lignes' => $brutes,
            'source' => $lecture['depuis_cache'] ? 'cache_oracle' : 'oracle_live',
            'extrait_le' => $lecture['extrait_le']->format(\DateTimeInterface::ATOM),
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
        bool $relireOracle = true,
    ): array {
        // Les lectures passées par un service (douanes, BEAC, TVA IG) ont leur propre cache :
        // la demande de relecture leur est transmise.
        return match ($preset) {
            'ig-douanes' => $this->aplatirDouanes(
                $this->recettesDouanieresService->extraireLot($debut, $fin, $relireOracle),
            ),
            'ig-rusid' => $this->recettesDouanieresService->lireRusidBrut($debutFr, $finFr),
            'ig-beac' => (array) ($this->recettesPetrolieresService->extraireOpBeac($debut, $fin, $relireOracle)['lignes'] ?? []),
            'ig-petrole-1812-201' => $this->scriptPoolSof->extraireRecettesPetrolieres1812201($debutFr, $finFr),
            'ig-petrole-comptes' => $this->scriptPoolSof->extraireRecettesPetrolieresEtatParCompte($debutFr, $finFr),
            'ig-recettes-fiscales' => $this->scriptPoolSof->extraireRecettesFiscalesVidr(
                $debutFr,
                $finFr,
                ...array_values($this->referentielFiscal->comptesAExtraire()),
            ),
            'ig-tva' => (array) ($this->tvaOracleService->extraireRemboursementsIg($debut, $fin, $relireOracle)['lignes'] ?? []),
            'dc-xrgm-tva' => $this->scriptPoolSof->extraireDepensesRemboursementsTvaExercice($debutFr, $finFr),
            'dc-xram-tva' => $this->scriptPoolSof->extraireDepensesResteAPayer478131($debutFr, $finFr),
            'dc-xrgv' => $this->scriptPoolSof->extraireDepensesReglementsOrdonnancesXrgv($debutFr, $finFr),
            // Via DepensesOracleService → même clé sof.ora.{preset}.* (évite double extract).
            // force=true : extraire() n’est appelé que pendant Actualiser (éviter relecture PG vide).
            'ig-cdel-4742' => (array) ($this->depensesOracleService->extraireCreditsDelegues($debut, $fin, true)['lignes'] ?? []),
            'dc-cdel' => $this->scriptPoolSof->extraireDcSituationCreditsDelegues(
                (int) $plage->fin->format('Y'),
                null,
            ),
            'ig-avances-etat' => (array) ($this->depensesOracleService->extraireAvancesEtat($debut, $fin, true)['lignes'] ?? []),
            'ig-avances-postes' => (array) ($this->depensesOracleService->extraireAvancesPoste($debut, $fin, true)['lignes'] ?? []),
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
