<?php

declare(strict_types=1);

namespace App\Module\ServiceOperationsFinancieres\Entite\Parametrable;

use App\Module\ServiceOperationsFinancieres\Referentiels\Parametrable\Repository\ChaineFlechageRepository;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;

#[ORM\Entity(repositoryClass: ChaineFlechageRepository::class)]
#[ORM\Table(name: 'sof_chaine_flechage')]
#[ORM\UniqueConstraint(name: 'uniq_sof_chaine_flechage_chaine_etape', columns: ['chaine', 'etape'])]
#[ORM\Index(name: 'idx_sof_chaine_flechage_ref', columns: ['referentiel_id'])]
class ChaineFlechage
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column(name: 'id', type: Types::INTEGER)]
    private ?int $id = null;

    #[ORM\Column(name: 'chaine', type: Types::STRING, length: 64)]
    private string $chaine;

    #[ORM\Column(name: 'etape', type: Types::SMALLINT)]
    private int $etape;

    #[ORM\ManyToOne(targetEntity: Referentiel::class)]
    #[ORM\JoinColumn(name: 'referentiel_id', referencedColumnName: 'id', nullable: false, onDelete: 'RESTRICT')]
    private Referentiel $referentiel;

    /** @var array<string, mixed> */
    #[ORM\Column(name: 'mapping_entrees', type: Types::JSON, options: ['jsonb' => true])]
    private array $mappingEntrees;

    #[ORM\Column(name: 'condition_etape', type: Types::STRING, length: 255, nullable: true)]
    private ?string $conditionEtape = null;

    #[ORM\Column(name: 'sortie', type: Types::STRING, length: 64)]
    private string $sortie;

    /**
     * @param array<string, mixed> $mappingEntrees
     */
    public function __construct(
        string $chaine,
        int $etape,
        Referentiel $referentiel,
        array $mappingEntrees,
        string $sortie,
    ) {
        $this->chaine = $chaine;
        $this->etape = $etape;
        $this->referentiel = $referentiel;
        $this->mappingEntrees = $mappingEntrees;
        $this->sortie = $sortie;
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getChaine(): string
    {
        return $this->chaine;
    }

    public function setChaine(string $chaine): static
    {
        $this->chaine = $chaine;

        return $this;
    }

    public function getEtape(): int
    {
        return $this->etape;
    }

    public function setEtape(int $etape): static
    {
        $this->etape = $etape;

        return $this;
    }

    public function getReferentiel(): Referentiel
    {
        return $this->referentiel;
    }

    public function setReferentiel(Referentiel $referentiel): static
    {
        $this->referentiel = $referentiel;

        return $this;
    }

    /**
     * @return array<string, mixed>
     */
    public function getMappingEntrees(): array
    {
        return $this->mappingEntrees;
    }

    /**
     * @param array<string, mixed> $mappingEntrees
     */
    public function setMappingEntrees(array $mappingEntrees): static
    {
        $this->mappingEntrees = $mappingEntrees;

        return $this;
    }

    public function getConditionEtape(): ?string
    {
        return $this->conditionEtape;
    }

    public function setConditionEtape(?string $conditionEtape): static
    {
        $this->conditionEtape = $conditionEtape;

        return $this;
    }

    public function getSortie(): string
    {
        return $this->sortie;
    }

    public function setSortie(string $sortie): static
    {
        $this->sortie = $sortie;

        return $this;
    }
}