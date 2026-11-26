<?php

declare(strict_types=1);

namespace App\Module\ServiceOperationsFinancieres\Service;

use App\Module\ServiceOperationsFinancieres\Entite\Extraction\ExtractionLancement;
use App\Module\ServiceOperationsFinancieres\Entite\Periode;
use App\Module\ServiceOperationsFinancieres\Enum\OrigineSyncExtraction;
use App\Module\ServiceOperationsFinancieres\Enum\StatutPeriode;
use App\Module\ServiceOperationsFinancieres\Extraction\ExtractionDefinition;
use App\Module\ServiceOperationsFinancieres\Extraction\ExtractionRegistry;
use App\Module\ServiceOperationsFinancieres\Extraction\PeriodeParDefaut;
use App\Module\ServiceOperationsFinancieres\Message\SyncExtractionLancementMessage;
use App\Module\ServiceOperationsFinancieres\Repository\PeriodeRepository;
use App\Module\ServiceOperationsFinancieres\Support\PlageCle;
use App\Module\ServiceOperationsFinancieres\Support\PlageDates;
use App\Shared\Exception\DonneesInvalidesException;
use Psr\Log\LoggerInterface;
use Symfony\Component\Lock\LockFactory;
use Symfony\Component\Messenger\MessageBusInterface;

/**
 * Sync Oracle en fond (Messenger) + sync forcée (attente optionnelle) pour « Recharger ».
 * Sync planifiée conditionnée à l'activité utilisateur (sof_sync_activite).
 */
final class ExtractionSyncService
{
    /** Presets Oracle couverts par les pages métier / synthèse. */
    public const PRESETS_AUTO = [
        'ig-douanes',
        'ig-rusid',
        'ig-beac',
        'ig-petrole-1812-201',
        'ig-petrole-comptes',
        'ig-recettes-fiscales',
        'ig-tva',
        'dc-xrgm-tva',
        'dc-xram-tva',
        'dc-xrgv',
        'ig-cdel-4742',
        'dc-cdel',
        'ig-avances-etat',
        'ig-avances-postes',
        'ig-rcdd',
        'dc-xrav',
        'dc-xlop',
        'ig-mvm-fe',
    ];

    public function __construct(
        private readonly ExtractionAssurerService $assurerService,
        private readonly ExtractionOrchestrateurService $orchestrateur,
        private readonly ExtractionRegistry $registry,
        private readonly PeriodeService $periodeService,
        private readonly PeriodeRepository $periodeRepository,
        private readonly MessageBusInterface $bus,
        private readonly SofSyncActivityChecker $activityChecker,
        private readonly SofSyncActiviteTracker $activiteTracker,
        private readonly LockFactory $lockFactory,
        private readonly LoggerInterface $logger,
        private readonly int $syncIntervalMinutes = 30,
        private readonly int $lockTtlSeconds = 700,
    ) {
    }

    /**
     * @param list<string> $presets
     *
     * @return array{
     *   presets: list<array<string, mixed>>,
     *   plage: array<string, mixed>,
     *   jobs: list<array{lancement_id: int}>,
     *   attendu: bool,
     *   origine: string,
     *   synchro_en_cours: bool,
     *   derniere_synchro_at: string|null
     * }
     */
    public function sync(
        PlageDates $plage,
        array $presets,
        bool $forcer = false,
        bool $attendre = false,
        OrigineSyncExtraction $origine = OrigineSyncExtraction::SCHEDULED,
        ?int $userId = null,
    ): array {
        if ($presets === []) {
            throw new DonneesInvalidesException('Au moins un preset est requis.');
        }

        if ($origine === OrigineSyncExtraction::MANUAL || $forcer) {
            $this->activiteTracker->enregistrerPourPlage($presets, $plage, $userId);
        }

        $plageCle = PlageCle::depuisPlage($plage);
        $res = $this->assurerService->assurer($plage, $presets, $forcer);
        $jobs = [];
        $vus = [];

        foreach ($res['presets'] as $p) {
            if (($p['statut'] ?? '') !== 'en_cours') {
                continue;
            }
            $id = (int) ($p['lancement_id'] ?? 0);
            if ($id <= 0 || isset($vus[$id])) {
                continue;
            }
            $vus[$id] = true;

            $presetCode = (string) ($p['preset'] ?? '');
            $lock = $this->lockFactory->createLock(
                $this->lockKey($presetCode !== '' ? $presetCode : 'lancement', $plageCle),
                $this->lockTtlSeconds,
            );
            if (!$lock->acquire()) {
                $this->logDecision($origine, 'skipped_locked', $presetCode, $plageCle);
                continue;
            }

            // Le verrou est libéré par le handler (async) ou ici (attendre).
            $jobs[] = ['lancement_id' => $id];

            if ($attendre) {
                try {
                    $this->executerLancementJusquaFin($id);
                } finally {
                    $lock->release();
                }
            } else {
                $this->bus->dispatch(new SyncExtractionLancementMessage(
                    $id,
                    $origine->value,
                    $presetCode,
                    $plageCle,
                ));
                $this->logger->info('sof_sync.queued', [
                    'lancement_id' => $id,
                    'origine' => $origine->value,
                    'preset' => $presetCode,
                    'plage_cle' => $plageCle,
                ]);
                // Handler détient / libère via sa propre acquisition ; on libère celui-ci
                // après dispatch pour ne pas bloquer (handler ré-acquiert).
                $lock->release();
            }

            $this->logDecision($origine, 'dispatched', $presetCode, $plageCle);
        }

        if ($attendre && $jobs !== []) {
            $res = $this->assurerService->assurer($plage, $presets, false);
        }

        return $this->enrichirReponse($res, $jobs, $attendre, $origine);
    }

    /**
     * Lecture seule + reprise async si snapshot périmé.
     *
     * @param list<string> $presets
     *
     * @return array<string, mixed>
     */
    public function consulter(PlageDates $plage, array $presets, ?int $userId = null): array
    {
        $res = $this->assurerService->consulter($plage, $presets);
        $dejaEnCours = false;
        $aReprendre = [];
        foreach ($res['presets'] as $p) {
            $st = (string) ($p['statut'] ?? '');
            if ($st === 'en_cours') {
                $dejaEnCours = true;
            }
            if (\in_array($st, ['perime', 'absent'], true)) {
                $aReprendre[] = (string) $p['preset'];
            }
        }

        $jobs = [];
        // Une seule reprise : ne pas re-dispatcher à chaque poll FE.
        if ($aReprendre !== [] && !$dejaEnCours) {
            $periodeId = $plage->periode?->getId();
            if ($periodeId !== null) {
                $existant = $this->orchestrateur->lancementEnCoursPourPeriode($periodeId);
                if ($existant !== null) {
                    $dejaEnCours = true;
                    foreach ($res['presets'] as $i => $p) {
                        if (\in_array((string) ($p['statut'] ?? ''), ['perime', 'absent'], true)) {
                            $res['presets'][$i]['statut'] = 'en_cours';
                            $res['presets'][$i]['lancement_id'] = (int) ($existant['id'] ?? 0) ?: null;
                        }
                    }
                }
            }
        }

        if ($aReprendre !== [] && !$dejaEnCours) {
            // Un preset à la fois (1 lancement EN_COURS / période) ; le reste au poll suivant.
            $aReprendreMaintenant = [(string) $aReprendre[0]];
            try {
                $this->activiteTracker->enregistrerPourPlage($aReprendreMaintenant, $plage, $userId);
                $sync = $this->sync(
                    $plage,
                    $aReprendreMaintenant,
                    false,
                    false,
                    OrigineSyncExtraction::RESUME,
                    $userId,
                );
                $jobs = $sync['jobs'];
                $parPreset = [];
                foreach ($sync['presets'] as $sp) {
                    $parPreset[(string) $sp['preset']] = $sp;
                }
                foreach ($res['presets'] as $i => $p) {
                    $code = (string) ($p['preset'] ?? '');
                    if (isset($parPreset[$code])) {
                        $res['presets'][$i] = $parPreset[$code];
                    }
                }
            } catch (\Throwable $e) {
                // Ne jamais faire échouer l'ouverture de page si la file Messenger / Oracle est KO.
                $this->logger->error('sof_sync.resume_echec', [
                    'presets' => $aReprendreMaintenant,
                    'message' => $e->getMessage(),
                ]);
            }
        }

        return $this->enrichirReponse($res, $jobs, false, OrigineSyncExtraction::RESUME);
    }

    /**
     * @return array<string, mixed>
     */
    public function executerLancementJusquaFin(int $lancementId): array
    {
        if (\function_exists('ini_set')) {
            @ini_set('memory_limit', '512M');
            @ini_set('max_execution_time', '0');
        }
        set_time_limit(0);

        $dernier = null;
        for ($i = 0; $i < 80; ++$i) {
            // Ré-appliquer après chaque étape : certains imports remettent 300 s.
            set_time_limit(0);
            if (\function_exists('ini_set')) {
                @ini_set('max_execution_time', '0');
            }
            $dernier = $this->orchestrateur->avancer($lancementId);
            $statut = (string) ($dernier['statut'] ?? '');
            if ($statut !== ExtractionLancement::EN_COURS) {
                return $dernier;
            }
        }

        return $dernier ?? $this->orchestrateur->obtenirLancement($lancementId);
    }

    /**
     * @return array{periode_id: int|null, plage: array<string, string>|null, dispatches: int, presets: list<string>, message?: string, skipped?: list<array<string, string>>}
     */
    public function planifier(?int $periodeId = null, bool $forcer = false): array
    {
        $meta = $this->periodeService->periodeCourante($periodeId);
        $pid = isset($meta['periode_id']) ? (int) $meta['periode_id'] : 0;
        if ($pid <= 0) {
            return [
                'periode_id' => null,
                'plage' => null,
                'dispatches' => 0,
                'presets' => [],
                'message' => 'Aucune période courante.',
            ];
        }

        $periode = $this->periodeRepository->find($pid);
        if (!$periode instanceof Periode) {
            throw new DonneesInvalidesException(sprintf('Période #%d introuvable.', $pid));
        }

        if (!\in_array($periode->getStatut(), [StatutPeriode::OUVERTE, StatutPeriode::EN_CONTROLE], true)
            && !$forcer
        ) {
            return [
                'periode_id' => $pid,
                'plage' => null,
                'dispatches' => 0,
                'presets' => [],
                'message' => 'Période non ouverte — sync ignorée.',
            ];
        }

        $fin = $periode->getDateSituation()
            ?? (new \DateTimeImmutable(sprintf(
                '%d-%02d-01',
                $periode->getExercice()->getAnnee(),
                $periode->getMois(),
            )))->modify('last day of this month');
        $debut = $fin->modify('first day of this month')->setTime(0, 0);
        $plage = new PlageDates($debut, $fin, $periode);
        $plageCle = PlageCle::depuisMoisPeriode(
            $periode->getExercice()->getAnnee(),
            $periode->getMois(),
        );

        $codes = [];
        foreach (self::PRESETS_AUTO as $code) {
            $def = $this->registry->trouver($code);
            if (!$def instanceof ExtractionDefinition) {
                continue;
            }
            if (!$def->oracleDisponible() || $def->depotExcelUniquement || $def->periode === PeriodeParDefaut::AUCUNE) {
                continue;
            }
            $codes[] = $code;
        }

        $skipped = [];
        $aFaire = [];

        if ($forcer) {
            $aFaire = $codes;
        } else {
            $consultation = $this->assurerService->consulter($plage, $codes);
            $statutParPreset = [];
            foreach ($consultation['presets'] as $p) {
                $statutParPreset[(string) $p['preset']] = (string) ($p['statut'] ?? '');
            }

            foreach ($codes as $code) {
                if (!$this->activityChecker->isActive($code, $plageCle)) {
                    $this->logDecision(OrigineSyncExtraction::SCHEDULED, 'skipped_inactive', $code, $plageCle);
                    $skipped[] = ['preset' => $code, 'decision' => 'skipped_inactive'];
                    continue;
                }

                $st = $statutParPreset[$code] ?? 'absent';
                if ($st === 'frais' || $st === 'excel' || $st === 'fige') {
                    $this->logDecision(OrigineSyncExtraction::SCHEDULED, 'skipped_fresh', $code, $plageCle);
                    $skipped[] = ['preset' => $code, 'decision' => 'skipped_fresh'];
                    continue;
                }

                if (\in_array($st, ['absent', 'perime'], true)) {
                    $aFaire[] = $code;
                } else {
                    $this->logDecision(OrigineSyncExtraction::SCHEDULED, 'skipped_fresh', $code, $plageCle);
                    $skipped[] = ['preset' => $code, 'decision' => 'skipped_fresh'];
                }
            }
        }

        $dispatches = 0;
        $lances = [];
        $differes = [];
        if ($aFaire !== []) {
            // Un seul preset par passage cron ; les autres au tick suivant.
            $premier = (string) array_shift($aFaire);
            $differes = array_values($aFaire);
            foreach ($differes as $codeDiffere) {
                $this->logDecision(OrigineSyncExtraction::SCHEDULED, 'deferred_next_tick', $codeDiffere, $plageCle);
            }
            $res = $this->sync($plage, [$premier], $forcer, false, OrigineSyncExtraction::SCHEDULED);
            $dispatches = \count($res['jobs']);
            $lances = [$premier];
        }

        $this->logger->info('sof_sync.planifie', [
            'periode_id' => $pid,
            'plage_cle' => $plageCle,
            'dispatches' => $dispatches,
            'presets' => $lances,
            'differes' => $differes,
            'skipped' => \count($skipped),
            'interval_minutes' => $this->syncIntervalMinutes,
            'origine' => OrigineSyncExtraction::SCHEDULED->value,
        ]);

        return [
            'periode_id' => $pid,
            'plage' => [
                'debut' => $debut->format('Y-m-d'),
                'fin' => $fin->format('Y-m-d'),
            ],
            'dispatches' => $dispatches,
            'presets' => $lances,
            'differes' => $differes,
            'skipped' => $skipped,
            'message' => $dispatches > 0
                ? sprintf(
                    '%d sync en file (preset %s)%s.',
                    $dispatches,
                    $lances[0] ?? '?',
                    $differes !== [] ? sprintf(', %d reporté(s)', \count($differes)) : '',
                )
                : 'Aucune sync : inactifs, frais, ou rien à faire.',
        ];
    }

    public function syncIntervalMinutes(): int
    {
        return max(1, $this->syncIntervalMinutes);
    }

    public function lockKey(string $preset, string $plageCle): string
    {
        return sprintf('sof_sync_%s_%s', $preset, $plageCle);
    }

    /**
     * @param array{presets: list<array<string, mixed>>, plage: array<string, mixed>} $res
     * @param list<array{lancement_id: int}>                                           $jobs
     *
     * @return array<string, mixed>
     */
    private function enrichirReponse(
        array $res,
        array $jobs,
        bool $attendu,
        OrigineSyncExtraction $origine,
    ): array {
        $derniere = null;
        $enCours = $jobs !== [];
        foreach ($res['presets'] as &$p) {
            if (($p['statut'] ?? '') === 'en_cours') {
                $enCours = true;
            }
            $extrait = $p['extrait_le'] ?? null;
            if (\is_string($extrait) && $extrait !== '') {
                if ($derniere === null || $extrait > $derniere) {
                    $derniere = $extrait;
                }
            }
            $p['derniere_synchro_at'] = $extrait;
            $p['synchro_en_cours'] = ($p['statut'] ?? '') === 'en_cours';
        }
        unset($p);

        return [
            'presets' => $res['presets'],
            'plage' => $res['plage'],
            'jobs' => $jobs,
            'attendu' => $attendu,
            'origine' => $origine->value,
            'synchro_en_cours' => $enCours,
            'derniere_synchro_at' => $derniere,
        ];
    }

    private function logDecision(
        OrigineSyncExtraction $origine,
        string $decision,
        string $preset,
        string $plageCle,
    ): void {
        $this->logger->info('sof_sync.decision', [
            'origine' => $origine->value,
            'decision' => $decision,
            'preset' => $preset,
            'plage_cle' => $plageCle,
        ]);
    }
}
