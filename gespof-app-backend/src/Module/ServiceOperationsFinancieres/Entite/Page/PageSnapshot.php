<?php

declare(strict_types=1);

namespace App\Module\ServiceOperationsFinancieres\Entite\Page;

use App\Module\ServiceOperationsFinancieres\Commun\Page\Repository\PageSnapshotRepository;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;

#[ORM\Entity(repositoryClass: PageSnapshotRepository::class)]
#[ORM\Table(name: 'sof_page_snapshot')]
#[ORM\UniqueConstraint(name: 'uniq_sof_page_snap_plage', columns: ['page_code', 'date_debut', 'date_fin'])]
#[ORM\Index(name: 'idx_sof_page_snap_code', columns: ['page_code'])]
class PageSnapshot
{
    public const STATUT_VIDE = 'VIDE';
    public const STATUT_OK = 'OK';
    public const STATUT_ERREUR = 'ERREUR';

    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column(name: 'id', type: Types::INTEGER)]
    private ?int $id = null;

    #[ORM\Column(name: 'page_code', type: Types::STRING, length: 96)]
    private string $pageCode;

    #[ORM\Column(name: 'date_debut', type: Types::DATE_IMMUTABLE)]
    private \DateTimeImmutable $dateDebut;

    #[ORM\Column(name: 'date_fin', type: Types::DATE_IMMUTABLE)]
    private \DateTimeImmutable $dateFin;

    #[ORM\Column(name: 'periode_id', type: Types::INTEGER, nullable: true)]
    private ?int $periodeId = null;

    /** @var array<string, mixed>|null */
    #[ORM\Column(name: 'payload', type: Types::JSON, nullable: true)]
    private ?array $payload = null;

    /** @var list<string> */
    #[ORM\Column(name: 'presets', type: Types::JSON)]
    private array $presets = [];

    #[ORM\Column(name: 'extrait_le', type: Types::DATETIME_IMMUTABLE, nullable: true)]
    private ?\DateTimeImmutable $extraitLe = null;

    #[ORM\Column(name: 'statut', type: Types::STRING, length: 16)]
    private string $statut = self::STATUT_VIDE;

    #[ORM\Column(name: 'message', type: Types::TEXT, nullable: true)]
    private ?string $message = null;

    /**
     * @param list<string> $presets
     */
    public function __construct(
        string $pageCode,
        \DateTimeImmutable $dateDebut,
        \DateTimeImmutable $dateFin,
        array $presets = [],
        ?int $periodeId = null,
    ) {
        $this->pageCode = $pageCode;
        $this->dateDebut = $dateDebut;
        $this->dateFin = $dateFin;
        $this->presets = $presets;
        $this->periodeId = $periodeId;
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getPageCode(): string
    {
        return $this->pageCode;
    }

    public function getDateDebut(): \DateTimeImmutable
    {
        return $this->dateDebut;
    }

    public function getDateFin(): \DateTimeImmutable
    {
        return $this->dateFin;
    }

    public function getPeriodeId(): ?int
    {
        return $this->periodeId;
    }

    /**
     * @return array<string, mixed>|null
     */
    public function getPayload(): ?array
    {
        return $this->payload;
    }

    /**
     * @return list<string>
     */
    public function getPresets(): array
    {
        return $this->presets;
    }

    public function getExtraitLe(): ?\DateTimeImmutable
    {
        return $this->extraitLe;
    }

    public function getStatut(): string
    {
        return $this->statut;
    }

    public function getMessage(): ?string
    {
        return $this->message;
    }

    /**
     * @param array<string, mixed> $payload
     * @param list<string>         $presets
     */
    public function enregistrerOk(array $payload, array $presets, ?int $periodeId = null): void
    {
        $this->payload = $payload;
        $this->presets = $presets;
        $this->periodeId = $periodeId ?? $this->periodeId;
        $this->extraitLe = new \DateTimeImmutable();
        $this->statut = self::STATUT_OK;
        $this->message = null;
    }

    /**
     * Synchronisation automatique sans écart : les données enregistrées sont confirmées par
     * Oracle à cette date (affichée « Actualisé HH:MM » sur la page), sans changer le payload.
     */
    public function marquerVerifie(\DateTimeImmutable $verifieLe): void
    {
        if ($this->statut === self::STATUT_OK) {
            $this->extraitLe = $verifieLe;
        }
    }

    public function marquerErreur(string $message): void
    {
        $this->statut = self::STATUT_ERREUR;
        $this->message = $message;
        $this->extraitLe = new \DateTimeImmutable();
    }
}
