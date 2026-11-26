<?php

declare(strict_types=1);

namespace App\Module\ServiceOperationsFinancieres\MessageHandler;

use App\Module\ServiceOperationsFinancieres\Message\SyncExtractionLancementMessage;
use App\Module\ServiceOperationsFinancieres\Service\ExtractionSyncService;
use Psr\Log\LoggerInterface;
use Symfony\Component\Lock\LockFactory;
use Symfony\Component\Messenger\Attribute\AsMessageHandler;

#[AsMessageHandler]
final class SyncExtractionLancementHandler
{
    public function __construct(
        private readonly ExtractionSyncService $syncService,
        private readonly LockFactory $lockFactory,
        private readonly LoggerInterface $logger,
        private readonly int $lockTtlSeconds = 700,
    ) {
    }

    public function __invoke(SyncExtractionLancementMessage $message): void
    {
        if (\function_exists('ini_set')) {
            @ini_set('memory_limit', '512M');
            @ini_set('max_execution_time', '0');
        }
        set_time_limit(0);

        $lockName = $message->preset !== '' && $message->plageCle !== ''
            ? $this->syncService->lockKey($message->preset, $message->plageCle)
            : sprintf('sof_sync_lancement_%d', $message->lancementId);

        $lock = $this->lockFactory->createLock($lockName, $this->lockTtlSeconds);
        if (!$lock->acquire()) {
            $this->logger->info('sof_sync.decision', [
                'origine' => $message->origine,
                'decision' => 'skipped_locked',
                'preset' => $message->preset,
                'plage_cle' => $message->plageCle,
                'lancement_id' => $message->lancementId,
            ]);

            return;
        }

        $debut = microtime(true);
        try {
            $this->logger->info('sof_sync.handler.start', [
                'lancement_id' => $message->lancementId,
                'origine' => $message->origine,
                'preset' => $message->preset,
                'plage_cle' => $message->plageCle,
            ]);

            $resultat = $this->syncService->executerLancementJusquaFin($message->lancementId);

            $this->logger->info('sof_sync.handler.done', [
                'lancement_id' => $message->lancementId,
                'origine' => $message->origine,
                'statut' => $resultat['statut'] ?? null,
                'duree_ms' => (int) round((microtime(true) - $debut) * 1000),
            ]);
        } catch (\Throwable $e) {
            $this->logger->error('sof_sync.handler.error', [
                'lancement_id' => $message->lancementId,
                'origine' => $message->origine,
                'message' => $e->getMessage(),
                'duree_ms' => (int) round((microtime(true) - $debut) * 1000),
            ]);
            throw $e;
        } finally {
            $lock->release();
        }
    }
}
