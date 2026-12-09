<?php

declare(strict_types=1);

namespace App\Module\ServiceOperationsFinancieres\Entite\Rap;

use App\Module\ServiceOperationsFinancieres\Execution\Repository\RapProductionLigneRepository;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;

#[ORM\Entity(repositoryClass: RapProductionLigneRepository::class)]
#[ORM\Table(name: 'sof_rap_production_ligne')]
class RapProductionLigne
{
    public const SOURCE_BOP = 'BOP';
    public const SOURCE_AVANT_BOP = 'AVANT_BOP';
    public const SOURCE_CDEL = 'CDEL';

    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column(name: 'id', type: Types::BIGINT)]
    private ?string $id = null;

    #[ORM\ManyToOne(targetEntity: RapProduction::class)]
    #[ORM\JoinColumn(name: 'production_id', referencedColumnName: 'id', nullable: false, onDelete: 'CASCADE')]
    private RapProduction $production;

    #[ORM\Column(name: 'source', type: Types::STRING, length: 16)]
    private string $source;

    /** @var array<string, mixed> */
    #[ORM\Column(name: 'colonnes', type: Types::JSON)]
    private array $colonnes;

    #[ORM\Column(name: 'etape_exclusion', type: Types::STRING, length: 64, nullable: true)]
    private ?string $etapeExclusion = null;

    /**
     * @param array<string, mixed> $colonnes
     */
    public function __construct(
        RapProduction $production,
        string $source,
        array $colonnes,
        ?string $etapeExclusion = null,
    ) {
        $this->production = $production;
        $this->source = $source;
        $this->colonnes = $colonnes;
        $this->etapeExclusion = $etapeExclusion;
    }

    public function getId(): ?string
    {
        return $this->id;
    }

    public function getProduction(): RapProduction
    {
        return $this->production;
    }

    public function getSource(): string
    {
        return $this->source;
    }

    /** @return array<string, mixed> */
    public function getColonnes(): array
    {
        return $this->colonnes;
    }

    public function getEtapeExclusion(): ?string
    {
        return $this->etapeExclusion;
    }
}
