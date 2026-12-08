<?php

declare(strict_types=1);

namespace App\Module\ServiceOperationsFinancieres\Entite\Page;

use App\Module\ServiceOperationsFinancieres\Commun\Page\Repository\OracleSnapshotRepository;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;

#[ORM\Entity(repositoryClass: OracleSnapshotRepository::class)]
#[ORM\Table(name: 'sof_oracle_snapshot')]
#[ORM\UniqueConstraint(name: 'uniq_sof_ora_snap_preset_plage', columns: ['preset', 'date_debut', 'date_fin'])]
#[ORM\Index(name: 'idx_sof_ora_snap_preset', columns: ['preset'])]
class OracleSnapshot
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column(name: 'id', type: Types::INTEGER)]
    private ?int $id = null;

    #[ORM\Column(name: 'preset', type: Types::STRING, length: 64)]
    private string $preset;

    #[ORM\Column(name: 'date_debut', type: Types::DATE_IMMUTABLE)]
    private \DateTimeImmutable $dateDebut;

    #[ORM\Column(name: 'date_fin', type: Types::DATE_IMMUTABLE)]
    private \DateTimeImmutable $dateFin;

    /** @var list<array<string, mixed>> */
    #[ORM\Column(name: 'lignes', type: Types::JSON)]
    private array $lignes = [];

    #[ORM\Column(name: 'nb_lignes', type: Types::INTEGER)]
    private int $nbLignes = 0;

    #[ORM\Column(name: 'extrait_le', type: Types::DATETIME_IMMUTABLE)]
    private \DateTimeImmutable $extraitLe;

    #[ORM\Column(name: 'empreinte', type: Types::STRING, length: 64, nullable: true)]
    private ?string $empreinte = null;

    /**
     * @param list<array<string, mixed>> $lignes
     */
    public function __construct(
        string $preset,
        \DateTimeImmutable $dateDebut,
        \DateTimeImmutable $dateFin,
        array $lignes,
        ?string $empreinte = null,
    ) {
        $this->preset = $preset;
        $this->dateDebut = $dateDebut;
        $this->dateFin = $dateFin;
        $this->remplacerLignes($lignes, $empreinte);
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getPreset(): string
    {
        return $this->preset;
    }

    public function getDateDebut(): \DateTimeImmutable
    {
        return $this->dateDebut;
    }

    public function getDateFin(): \DateTimeImmutable
    {
        return $this->dateFin;
    }

    /**
     * @return list<array<string, mixed>>
     */
    public function getLignes(): array
    {
        return $this->lignes;
    }

    public function getNbLignes(): int
    {
        return $this->nbLignes;
    }

    public function getExtraitLe(): \DateTimeImmutable
    {
        return $this->extraitLe;
    }

    public function getEmpreinte(): ?string
    {
        return $this->empreinte;
    }

    /**
     * @param list<array<string, mixed>> $lignes
     */
    public function remplacerLignes(array $lignes, ?string $empreinte = null, ?\DateTimeImmutable $extraitLe = null): void
    {
        $this->lignes = $lignes;
        $this->nbLignes = \count($lignes);
        // Lecture réutilisée depuis le cache Oracle : garder sa vraie date d'extraction.
        $this->extraitLe = $extraitLe ?? new \DateTimeImmutable();
        $this->empreinte = $empreinte ?? hash('sha256', (string) json_encode($lignes));
    }
}
