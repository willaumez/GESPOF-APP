<?php

declare(strict_types=1);

namespace App\Module\ServiceOperationsFinancieres\Entite\Referentiel;

use App\Module\ServiceOperationsFinancieres\Entite\Recette\RubriqueRecette;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;

/**
 * Type de recette pétrolière (8 actifs) : I.S. PETROLE, REDEVANCE superficiaire,
 * DIVIDENDES, RMP, PROFIT OIL, PIPES, DISCOUNT ET BONI, TRANSFERTS.
 * Le couple compte × nature donne le type ; le type donne la ligne SROT.
 */
#[ORM\Entity]
#[ORM\Table(name: 'sof_type_recette_petroliere')]
class TypeRecettePetroliere
{
    #[ORM\Id]
    #[ORM\Column(name: 'code', type: Types::STRING, length: 32)]
    private string $code;

    #[ORM\Column(name: 'libelle', type: Types::STRING, length: 255)]
    private string $libelle;

    /** Ligne de la Nomenclature SROT recettes ; vide tant qu'elle n'est pas confirmée. */
    #[ORM\ManyToOne(targetEntity: RubriqueRecette::class)]
    #[ORM\JoinColumn(name: 'ligne_srot_code', referencedColumnName: 'code', nullable: true)]
    private ?RubriqueRecette $ligneSrot = null;

    #[ORM\Column(name: 'ordre', type: Types::INTEGER, options: ['default' => 0])]
    private int $ordre = 0;

    #[ORM\Column(name: 'actif', type: Types::BOOLEAN, options: ['default' => true])]
    private bool $actif = true;

    public function __construct(string $code, string $libelle)
    {
        $this->code = mb_strtoupper(trim($code));
        $this->libelle = trim($libelle);
    }

    public function getCode(): string
    {
        return $this->code;
    }

    public function getLibelle(): string
    {
        return $this->libelle;
    }

    public function setLibelle(string $libelle): static
    {
        $this->libelle = trim($libelle);

        return $this;
    }

    public function getLigneSrot(): ?RubriqueRecette
    {
        return $this->ligneSrot;
    }

    public function setLigneSrot(?RubriqueRecette $ligneSrot): static
    {
        $this->ligneSrot = $ligneSrot;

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
}
