<?php

declare(strict_types=1);

namespace App\Module\ServiceOperationsFinancieres\Imports\Extraction\Service;

use App\Module\ServiceOperationsFinancieres\Commun\Support\PlageDates;
use App\Module\ServiceOperationsFinancieres\Enum\OrigineSyncExtraction;
use App\Shared\Exception\DonneesInvalidesException;

/** Façade lecture seule des snapshots locaux (sync Oracle fond retirée). */
final class ExtractionSyncService
{
    public const MESSAGE_SYNC_DESACTIVEE = 'Extraction sync désactivée — affichage lecture seule depuis les lots en base.';

    public function __construct(
        private readonly ExtractionAssurerService $assurerService,
    ) {
    }

    /**
     * @param list<string> $presets
     *
     * @return array<string, mixed>
     */
    public function sync(
        PlageDates $plage,
        array $presets,
        bool $forcer = false,
        bool $attendre = false,
        OrigineSyncExtraction $origine = OrigineSyncExtraction::SCHEDULED,
        ?int $userId = null,
    ): array {
        unset($plage, $presets, $forcer, $attendre, $origine, $userId);
        throw new DonneesInvalidesException(self::MESSAGE_SYNC_DESACTIVEE);
    }

    /**
     * @param list<string> $presets
     *
     * @return array<string, mixed>
     */
    public function consulter(PlageDates $plage, array $presets, ?int $userId = null): array
    {
        unset($userId);
        $res = $this->assurerService->consulter($plage, $presets);

        return $this->enrichirReponse($res);
    }

    /**
     * @return array{periode_id: int|null, plage: array<string, string>|null, dispatches: int, presets: list<string>, message?: string}
     */
    public function planifier(?int $periodeId = null, bool $forcer = false): array
    {
        unset($forcer);

        return [
            'periode_id' => $periodeId,
            'plage' => null,
            'dispatches' => 0,
            'presets' => [],
            'message' => self::MESSAGE_SYNC_DESACTIVEE,
        ];
    }

    /**
     * @param array{presets: list<array<string, mixed>>, plage: array<string, mixed>} $res
     *
     * @return array<string, mixed>
     */
    private function enrichirReponse(array $res): array
    {
        $derniere = null;
        foreach ($res['presets'] as &$p) {
            $extrait = $p['extrait_le'] ?? null;
            if (\is_string($extrait) && $extrait !== '') {
                if ($derniere === null || $extrait > $derniere) {
                    $derniere = $extrait;
                }
            }
            $p['derniere_synchro_at'] = $extrait;
            $p['synchro_en_cours'] = false;
        }
        unset($p);

        return [
            'presets' => $res['presets'],
            'plage' => $res['plage'],
            'jobs' => [],
            'attendu' => false,
            'origine' => OrigineSyncExtraction::RESUME->value,
            'synchro_en_cours' => false,
            'derniere_synchro_at' => $derniere,
        ];
    }
}
