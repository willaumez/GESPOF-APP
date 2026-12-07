<?php

declare(strict_types=1);

namespace App\Module\ServiceOperationsFinancieres\Entite\Parametrable;

use App\Module\ServiceOperationsFinancieres\Enum\NatureReferentiel;
use App\Module\ServiceOperationsFinancieres\Referentiels\Parametrable\Repository\ReferentielRepository;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;

/**
 * Définition d'un référentiel paramétrable SOF (liste, table de décision, grille).
 */
#[ORM\Entity(repositoryClass: ReferentielRepository::class)]
#[ORM\Table(name: 'sof_referentiel')]
#[ORM\UniqueConstraint(name: 'uniq_sof_referentiel_code', columns: ['code'])]
class Referentiel
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column(name: 'id', type: Types::INTEGER)]
    private ?int $id = null;

    #[ORM\Column(name: 'code', type: Types::STRING, length: 64, unique: true)]
    private string $code;

    #[ORM\Column(name: 'libelle', type: Types::STRING, length: 255)]
    private string $libelle;

    #[ORM\Column(name: 'nature', type: Types::STRING, length: 32, enumType: NatureReferentiel::class)]
    private NatureReferentiel $nature;

    /** @var list<string> */
    #[ORM\Column(name: 'colonnes_cle', type: Types::JSON, options: ['default' => '[]', 'jsonb' => true])]
    private array $colonnesCle = [];

    #[ORM\Column(name: 'par_exercice', type: Types::BOOLEAN, options: ['default' => false])]
    private bool $parExercice = false;

    #[ORM\Column(name: 'role_modification', type: Types::STRING, length: 32, options: ['default' => 'CHEF_SOF'])]
    private string $roleModification = 'CHEF_SOF';

    #[ORM\Column(name: 'source_origine', type: Types::STRING, length: 255, nullable: true)]
    private ?string $sourceOrigine = null;

    #[ORM\Column(name: 'description', type: Types::TEXT, nullable: true)]
    private ?string $description = null;

    #[ORM\Column(name: 'cree_le', type: Types::DATETIME_IMMUTABLE)]
    private \DateTimeImmutable $creeLe;

    public function __construct(
        string $code,
        string $libelle,
        NatureReferentiel $nature,
    ) {
        $this->code = $code;
        $this->libelle = $libelle;
        $this->nature = $nature;
        $this->colonnesCle = [];
        $this->creeLe = new \DateTimeImmutable();
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getCode(): string
    {
        return $this->code;
    }

    public function setCode(string $code): static
    {
        $this->code = $code;

        return $this;
    }

    public function getLibelle(): string
    {
        return $this->libelle;
    }

    public function setLibelle(string $libelle): static
    {
        $this->libelle = $libelle;

        return $this;
    }

    public function getNature(): NatureReferentiel
    {
        return $this->nature;
    }

    public function setNature(NatureReferentiel $nature): static
    {
        $this->nature = $nature;

        return $this;
    }

    /**
     * @return list<string>
     */
    public function getColonnesCle(): array
    {
        return $this->colonnesCle;
    }

    /**
     * @param list<string> $colonnesCle
     */
    public function setColonnesCle(array $colonnesCle): static
    {
        $this->colonnesCle = array_values($colonnesCle);

        return $this;
    }

    public function isParExercice(): bool
    {
        return $this->parExercice;
    }

    public function setParExercice(bool $parExercice): static
    {
        $this->parExercice = $parExercice;

        return $this;
    }

    public function getRoleModification(): string
    {
        return $this->roleModification;
    }

    public function setRoleModification(string $roleModification): static
    {
        $this->roleModification = $roleModification;

        return $this;
    }

    public function getSourceOrigine(): ?string
    {
        return $this->sourceOrigine;
    }

    public function setSourceOrigine(?string $sourceOrigine): static
    {
        $this->sourceOrigine = $sourceOrigine;

        return $this;
    }

    public function getDescription(): ?string
    {
        return $this->description;
    }

    public function setDescription(?string $description): static
    {
        $this->description = $description;

        return $this;
    }

    public function getCreeLe(): \DateTimeImmutable
    {
        return $this->creeLe;
    }
}