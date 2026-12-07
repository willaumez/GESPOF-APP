<?php

declare(strict_types=1);

namespace App\Module\ServiceOperationsFinancieres\Entite\Parametrable;

use App\Module\ServiceOperationsFinancieres\Referentiels\Parametrable\Repository\ImportMappingRepository;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;

#[ORM\Entity(repositoryClass: ImportMappingRepository::class)]
#[ORM\Table(name: 'sof_import_mapping')]
#[ORM\UniqueConstraint(name: 'uniq_sof_import_mapping_cible_col', columns: ['cible', 'colonne_cible'])]
class ImportMapping
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column(name: 'id', type: Types::INTEGER)]
    private ?int $id = null;

    #[ORM\Column(name: 'cible', type: Types::STRING, length: 64)]
    private string $cible;

    #[ORM\Column(name: 'colonne_cible', type: Types::STRING, length: 64)]
    private string $colonneCible;

    #[ORM\Column(name: 'entete_source', type: Types::STRING, length: 255)]
    private string $enteteSource;

    /** @var list<string> */
    #[ORM\Column(name: 'alias', type: Types::JSON, options: ['default' => '[]', 'jsonb' => true])]
    private array $alias = [];

    #[ORM\Column(name: 'transformation', type: Types::STRING, length: 64, nullable: true)]
    private ?string $transformation = null;

    public function __construct(
        string $cible,
        string $colonneCible,
        string $enteteSource,
    ) {
        $this->cible = $cible;
        $this->colonneCible = $colonneCible;
        $this->enteteSource = $enteteSource;
        $this->alias = [];
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getCible(): string
    {
        return $this->cible;
    }

    public function setCible(string $cible): static
    {
        $this->cible = $cible;

        return $this;
    }

    public function getColonneCible(): string
    {
        return $this->colonneCible;
    }

    public function setColonneCible(string $colonneCible): static
    {
        $this->colonneCible = $colonneCible;

        return $this;
    }

    public function getEnteteSource(): string
    {
        return $this->enteteSource;
    }

    public function setEnteteSource(string $enteteSource): static
    {
        $this->enteteSource = $enteteSource;

        return $this;
    }

    /**
     * @return list<string>
     */
    public function getAlias(): array
    {
        return $this->alias;
    }

    /**
     * @param list<string> $alias
     */
    public function setAlias(array $alias): static
    {
        $this->alias = array_values($alias);

        return $this;
    }

    public function getTransformation(): ?string
    {
        return $this->transformation;
    }

    public function setTransformation(?string $transformation): static
    {
        $this->transformation = $transformation;

        return $this;
    }
}