<?php

declare(strict_types=1);

namespace App\Module\ServiceOperationsFinancieres\Entite\Referentiel;

use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;

/**
 * Catégorie de correspondants : le libellé exact du fichier DSI, et une ligne SROT par sens.
 * Sans ligne, la catégorie est « Hors SROT » dans ce sens : affichée avec son motif, jamais comptée.
 */
#[ORM\Entity]
#[ORM\Table(name: 'sof_correspondant_categorie')]
#[ORM\UniqueConstraint(name: 'uniq_sof_correspondant_categorie', columns: ['libelle'])]
class CategorieCorrespondant
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column(name: 'id', type: Types::INTEGER)]
    private ?int $id = null;

    #[ORM\Column(name: 'libelle', type: Types::STRING, length: 128)]
    private string $libelle;

    #[ORM\Column(name: 'ligne_recettes', type: Types::STRING, length: 10, nullable: true)]
    private ?string $ligneRecettes = null;

    #[ORM\Column(name: 'ligne_depenses', type: Types::STRING, length: 10, nullable: true)]
    private ?string $ligneDepenses = null;

    #[ORM\Column(name: 'motif_recettes', type: Types::STRING, length: 255, nullable: true)]
    private ?string $motifRecettes = null;

    #[ORM\Column(name: 'motif_depenses', type: Types::STRING, length: 255, nullable: true)]
    private ?string $motifDepenses = null;

    #[ORM\Column(name: 'ordre', type: Types::INTEGER, options: ['default' => 0])]
    private int $ordre = 0;

    #[ORM\Column(name: 'actif', type: Types::BOOLEAN, options: ['default' => true])]
    private bool $actif = true;

    public function __construct(string $libelle)
    {
        $this->libelle = $libelle;
    }

    public function getId(): ?int
    {
        return $this->id;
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

    public function getLigneRecettes(): ?string
    {
        return $this->ligneRecettes;
    }

    public function setLigneRecettes(?string $ligneRecettes): static
    {
        $this->ligneRecettes = $ligneRecettes;

        return $this;
    }

    public function getLigneDepenses(): ?string
    {
        return $this->ligneDepenses;
    }

    public function setLigneDepenses(?string $ligneDepenses): static
    {
        $this->ligneDepenses = $ligneDepenses;

        return $this;
    }

    public function getMotifRecettes(): ?string
    {
        return $this->motifRecettes;
    }

    public function setMotifRecettes(?string $motifRecettes): static
    {
        $this->motifRecettes = $motifRecettes;

        return $this;
    }

    public function getMotifDepenses(): ?string
    {
        return $this->motifDepenses;
    }

    public function setMotifDepenses(?string $motifDepenses): static
    {
        $this->motifDepenses = $motifDepenses;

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
