<?php

declare(strict_types=1);

namespace App\Module\ServiceOperationsFinancieres\Entite\Parametrable;

use App\Module\ServiceOperationsFinancieres\Enum\VarianteRegle;
use App\Module\ServiceOperationsFinancieres\Referentiels\Parametrable\Repository\ReferentielLigneRepository;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;

#[ORM\Entity(repositoryClass: ReferentielLigneRepository::class)]
#[ORM\Table(name: 'sof_referentiel_ligne')]
#[ORM\UniqueConstraint(name: 'uniq_sof_referentiel_ligne_version_cle', columns: ['version_id', 'cle'])]
#[ORM\Index(name: 'idx_sof_referentiel_ligne_version', columns: ['version_id'])]
class ReferentielLigne
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column(name: 'id', type: Types::BIGINT)]
    private ?int $id = null;

    #[ORM\ManyToOne(targetEntity: ReferentielVersion::class, inversedBy: 'lignes')]
    #[ORM\JoinColumn(name: 'version_id', referencedColumnName: 'id', nullable: false, onDelete: 'CASCADE')]
    private ?ReferentielVersion $version = null;

    #[ORM\Column(name: 'cle', type: Types::STRING, length: 255)]
    private string $cle;

    #[ORM\Column(name: 'libelle', type: Types::STRING, length: 255, nullable: true)]
    private ?string $libelle = null;

    /** @var array<string, mixed> */
    #[ORM\Column(name: 'valeurs', type: Types::JSON, options: ['default' => '{}', 'jsonb' => true])]
    private array $valeurs = [];

    #[ORM\Column(name: 'priorite', type: Types::INTEGER, nullable: true)]
    private ?int $priorite = null;

    #[ORM\Column(name: 'variante', type: Types::STRING, length: 16, enumType: VarianteRegle::class, options: ['default' => 'TOUTES'])]
    private VarianteRegle $variante = VarianteRegle::TOUTES;

    #[ORM\Column(name: 'ordre', type: Types::INTEGER, options: ['default' => 0])]
    private int $ordre = 0;

    #[ORM\Column(name: 'actif', type: Types::BOOLEAN, options: ['default' => true])]
    private bool $actif = true;

    #[ORM\Column(name: 'motif', type: Types::TEXT, nullable: true)]
    private ?string $motif = null;

    public function __construct(
        ReferentielVersion $version,
        string $cle,
        array $valeurs = [],
    ) {
        $this->version = $version;
        $this->cle = $cle;
        $this->valeurs = $valeurs;
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getVersion(): ?ReferentielVersion
    {
        return $this->version;
    }

    public function setVersion(?ReferentielVersion $version): static
    {
        $this->version = $version;

        return $this;
    }

    public function getCle(): string
    {
        return $this->cle;
    }

    public function setCle(string $cle): static
    {
        $this->cle = $cle;

        return $this;
    }

    public function getLibelle(): ?string
    {
        return $this->libelle;
    }

    public function setLibelle(?string $libelle): static
    {
        $this->libelle = $libelle;

        return $this;
    }

    /**
     * @return array<string, mixed>
     */
    public function getValeurs(): array
    {
        return $this->valeurs;
    }

    /**
     * @param array<string, mixed> $valeurs
     */
    public function setValeurs(array $valeurs): static
    {
        $this->valeurs = $valeurs;

        return $this;
    }

    public function getPriorite(): ?int
    {
        return $this->priorite;
    }

    public function setPriorite(?int $priorite): static
    {
        $this->priorite = $priorite;

        return $this;
    }

    public function getVariante(): VarianteRegle
    {
        return $this->variante;
    }

    public function setVariante(VarianteRegle $variante): static
    {
        $this->variante = $variante;

        return $this;
    }

    public function getOrdre(): int
    {
        return $this->ordre;
    }

    public function setOrdre(int $ordre): static
    {
        $this->ordre = $ordre;

        return $this;
    }

    public function isActif(): bool
    {
        return $this->actif;
    }

    public function setActif(bool $actif): static
    {
        $this->actif = $actif;

        return $this;
    }

    public function getMotif(): ?string
    {
        return $this->motif;
    }

    public function setMotif(?string $motif): static
    {
        $this->motif = $motif;

        return $this;
    }
}