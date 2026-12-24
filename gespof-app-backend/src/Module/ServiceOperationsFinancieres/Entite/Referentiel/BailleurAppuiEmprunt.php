<?php

declare(strict_types=1);

namespace App\Module\ServiceOperationsFinancieres\Entite\Referentiel;

use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;

/**
 * Bailleur des appuis budgétaires (BAD, Banque mondiale…). Le code identifie le bailleur et ne se
 * modifie pas. Un bailleur déjà cité par une opération ne se supprime pas : il se désactive.
 */
#[ORM\Entity]
#[ORM\Table(name: 'sof_appui_bailleur')]
#[ORM\UniqueConstraint(name: 'uniq_sof_appui_bailleur', columns: ['code'])]
class BailleurAppuiEmprunt
{
    #[ORM\Id]
    #[ORM\GeneratedValue(strategy: 'IDENTITY')]
    #[ORM\Column(name: 'id', type: Types::INTEGER)]
    private ?int $id = null;

    /** Ligne du modèle Imputations (CSV 42) qui porte ce bailleur : copie en lecture seule, reprise. */
    #[ORM\Column(name: 'ligne_imputations', type: Types::INTEGER, nullable: true)]
    private ?int $ligneImputations = null;

    #[ORM\Column(name: 'ordre', type: Types::INTEGER, options: ['default' => 0])]
    private int $ordre = 0;

    #[ORM\Column(name: 'actif', type: Types::BOOLEAN, options: ['default' => true])]
    private bool $actif = true;

    public function __construct(
        #[ORM\Column(name: 'code', type: Types::STRING, length: 20)]
        private readonly string $code,
        #[ORM\Column(name: 'libelle', type: Types::STRING, length: 120)]
        private string $libelle,
    ) {
    }

    public function getId(): ?int
    {
        return $this->id;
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
        $this->libelle = $libelle;

        return $this;
    }

    public function getLigneImputations(): ?int
    {
        return $this->ligneImputations;
    }

    public function setLigneImputations(?int $ligneImputations): static
    {
        $this->ligneImputations = $ligneImputations;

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
