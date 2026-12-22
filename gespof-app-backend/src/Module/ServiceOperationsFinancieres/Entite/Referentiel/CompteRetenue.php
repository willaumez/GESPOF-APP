<?php

declare(strict_types=1);

namespace App\Module\ServiceOperationsFinancieres\Entite\Referentiel;

use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;

/**
 * Compte de retenues sur la solde (pension, assurance maladie) et la ligne SROT qu'il alimente. Le
 * compte identifie la ligne et ne se modifie pas. « Actif » vaut pour toutes les périodes.
 */
#[ORM\Entity]
#[ORM\Table(name: 'sof_retenue_compte')]
#[ORM\UniqueConstraint(name: 'uniq_sof_retenue_compte', columns: ['compte'])]
class CompteRetenue
{
    #[ORM\Id]
    #[ORM\GeneratedValue(strategy: 'IDENTITY')]
    #[ORM\Column(name: 'id', type: Types::INTEGER)]
    private ?int $id = null;

    /** Libellé Oracle (GTR.VBAL), vide tant qu'il n'est pas repris. */
    #[ORM\Column(name: 'libelle', type: Types::STRING, length: 255, options: ['default' => ''])]
    private string $libelle = '';

    #[ORM\Column(name: 'ordre', type: Types::INTEGER, options: ['default' => 0])]
    private int $ordre = 0;

    #[ORM\Column(name: 'actif', type: Types::BOOLEAN, options: ['default' => true])]
    private bool $actif = true;

    public function __construct(
        #[ORM\Column(name: 'compte', type: Types::STRING, length: 10)]
        private readonly string $compte,
        /** Ce que l'agent lit dans les tableaux : « Régime général », « Assurance maladie »… */
        #[ORM\Column(name: 'libelle_ligne', type: Types::STRING, length: 120)]
        private string $libelleLigne,
        #[ORM\Column(name: 'ligne_srot', type: Types::STRING, length: 10)]
        private string $ligneSrot,
    ) {
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getCompte(): string
    {
        return $this->compte;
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

    public function getLibelleLigne(): string
    {
        return $this->libelleLigne;
    }

    public function setLibelleLigne(string $libelleLigne): static
    {
        $this->libelleLigne = $libelleLigne;

        return $this;
    }

    public function getLigneSrot(): string
    {
        return $this->ligneSrot;
    }

    public function setLigneSrot(string $ligneSrot): static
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
