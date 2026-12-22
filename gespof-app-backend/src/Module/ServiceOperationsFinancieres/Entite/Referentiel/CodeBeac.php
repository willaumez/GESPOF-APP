<?php

declare(strict_types=1);

namespace App\Module\ServiceOperationsFinancieres\Entite\Referentiel;

use App\Module\ServiceOperationsFinancieres\Referentiels\Repository\CodeBeacRepository;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;

/**
 * Correspondance code BEAC → type de recette pétrole (§6.3).
 */
#[ORM\Entity(repositoryClass: CodeBeacRepository::class)]
#[ORM\Table(name: 'sof_code_beac')]
class CodeBeac
{
    #[ORM\Id]
    #[ORM\Column(name: 'code', type: Types::STRING, length: 32)]
    private string $code;

    /** Type de qualification historique (valeur de TypeRecetteTransfert), lu par les calculs existants. */
    #[ORM\Column(name: 'type', type: Types::STRING, length: 64)]
    private string $type;

    #[ORM\Column(name: 'libelle', type: Types::STRING, length: 255, nullable: true)]
    private ?string $libelle = null;

    /** Type de recette du référentiel pétrolier auquel le code OP BEAC est rattaché. */
    #[ORM\ManyToOne(targetEntity: TypeRecettePetroliere::class)]
    #[ORM\JoinColumn(name: 'type_recette_code', referencedColumnName: 'code', nullable: true)]
    private ?TypeRecettePetroliere $typeRecette = null;

    public function __construct(string $code, string $type, ?string $libelle = null)
    {
        $this->code = strtoupper(trim($code));
        $this->type = $type;
        $this->libelle = $libelle;
    }

    public function getCode(): string
    {
        return $this->code;
    }

    public function getType(): string
    {
        return $this->type;
    }

    public function setType(string $type): static
    {
        $this->type = $type;

        return $this;
    }

    public function getTypeRecette(): ?TypeRecettePetroliere
    {
        return $this->typeRecette;
    }

    public function setTypeRecette(?TypeRecettePetroliere $typeRecette): static
    {
        $this->typeRecette = $typeRecette;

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
     * @return array{code: string, type: string, libelle: ?string}
     */
    public function serialiser(): array
    {
        return [
            'code' => $this->code,
            'type' => $this->type,
            'libelle' => $this->libelle,
        ];
    }
}
