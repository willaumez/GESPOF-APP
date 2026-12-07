<?php

declare(strict_types=1);

namespace App\Module\ServiceOperationsFinancieres\Commun\Page\Service;

use App\Module\ServiceOperationsFinancieres\Commun\Page\Repository\PageSnapshotRepository;
use App\Module\ServiceOperationsFinancieres\Commun\Support\PlageDates;
use App\Module\ServiceOperationsFinancieres\Entite\Page\PageSnapshot;

/**
 * Lecture PG-first des snapshots page (jamais Oracle).
 */
final class PageSnapshotLecteur
{
    public function __construct(
        private readonly PageSnapshotRepository $pageSnapshotRepository,
    ) {
    }

    public function trouver(string $pageCode, PlageDates $plage): ?PageSnapshot
    {
        return $this->pageSnapshotRepository->trouver(
            $pageCode,
            $plage->debut,
            $plage->fin,
        );
    }

    /**
     * @return array{
     *   statut: string,
     *   page_code: string,
     *   plage: array{debut: string, fin: string},
     *   periode_id: int|null,
     *   extrait_le: string|null,
     *   presets: list<string>,
     *   message: string|null,
     *   payload: array<string, mixed>|null
     * }
     */
    public function lire(string $pageCode, PlageDates $plage): array
    {
        $snap = $this->trouver($pageCode, $plage);
        if (!$snap instanceof PageSnapshot || $snap->getStatut() !== PageSnapshot::STATUT_OK || $snap->getPayload() === null) {
            return [
                'statut' => 'vide',
                'page_code' => $pageCode,
                'plage' => ['debut' => $plage->debutIso(), 'fin' => $plage->finIso()],
                'periode_id' => $plage->periode?->getId(),
                'extrait_le' => null,
                'presets' => [],
                'message' => 'Aucune donnée enregistrée pour cette plage — cliquez Actualiser.',
                'payload' => null,
            ];
        }

        return [
            'statut' => 'ok',
            'page_code' => $pageCode,
            'plage' => ['debut' => $plage->debutIso(), 'fin' => $plage->finIso()],
            'periode_id' => $snap->getPeriodeId(),
            'extrait_le' => $snap->getExtraitLe()?->format(\DateTimeInterface::ATOM),
            'presets' => $snap->getPresets(),
            'message' => null,
            'payload' => $snap->getPayload(),
        ];
    }

    /**
     * @return array<string, mixed>|null
     */
    public function payloadOk(string $pageCode, PlageDates $plage): ?array
    {
        $lire = $this->lire($pageCode, $plage);

        return $lire['statut'] === 'ok' ? $lire['payload'] : null;
    }
}
