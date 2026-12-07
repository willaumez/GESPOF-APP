<?php

declare(strict_types=1);

namespace App\Module\ServiceOperationsFinancieres\Entite\Extraction;

use App\Module\ServiceOperationsFinancieres\Imports\Extraction\Repository\SofSyncActiviteRepository;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;

/**
 * Dernière consultation réelle d'un preset Oracle pour une plage (garde sync planifiée).
 */
#[ORM\Entity(repositoryClass: SofSyncActiviteRepository::class)]
#[ORM\Table(name: 'sof_sync_activite')]
class SofSyncActivite
{
    #[ORM\Id]
    #[ORM\Column(name: 'preset', type: Types::STRING, length: 64)]
    private string $preset;

    #[ORM\Id]
    #[ORM\Column(name: 'plage_cle', type: Types::STRING, length: 64)]
    private string $plageCle;

    #[ORM\Column(name: 'last_activity_at', type: Types::DATETIMETZ_IMMUTABLE)]
    private \DateTimeImmutable $lastActivityAt;

    #[ORM\Column(name: 'last_user_id', type: Types::INTEGER, nullable: true)]
    private ?int $lastUserId = null;

    public function __construct(string $preset, string $plageCle, \DateTimeImmutable $lastActivityAt, ?int $lastUserId = null)
    {
        $this->preset = $preset;
        $this->plageCle = $plageCle;
        $this->lastActivityAt = $lastActivityAt;
        $this->lastUserId = $lastUserId;
    }

    public function getPreset(): string
    {
        return $this->preset;
    }

    public function getPlageCle(): string
    {
        return $this->plageCle;
    }

    public function getLastActivityAt(): \DateTimeImmutable
    {
        return $this->lastActivityAt;
    }

    public function getLastUserId(): ?int
    {
        return $this->lastUserId;
    }

    public function toucher(\DateTimeImmutable $at, ?int $userId): void
    {
        $this->lastActivityAt = $at;
        $this->lastUserId = $userId;
    }
}
