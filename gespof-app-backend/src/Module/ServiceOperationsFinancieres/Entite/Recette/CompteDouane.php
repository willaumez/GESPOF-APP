<?php

declare(strict_types=1);

namespace App\Module\ServiceOperationsFinancieres\Entite\Recette;

use App\Module\ServiceOperationsFinancieres\Recettes\Douanes\CompteDouaneRepository;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;

/**
 * Ancienne table des comptes douaniers (sof_compte_douane), conservée pour RecetteDouaniere
 * (DiscriminatorMap de Recette) : elle n'est plus lue ni écrite. Les comptes douane sont dans
 * sof_compte_extraction (famille DOUANE), référentiel « Recettes douanes ».
 * Clé primaire = numéro de compte métier.
 */
#[ORM\Entity(repositoryClass: CompteDouaneRepository::class)]
#[ORM\Table(name: 'sof_compte_douane')]
#[ORM\Index(name: 'idx_sof_compte_douane_type', columns: ['type'])]
class CompteDouane
{
    #[ORM\Id]
    #[ORM\Column(name: 'compte', type: Types::STRING, length: 20)]
    private string $compte;

    /** Code du type de compte (sof_type_compte_douane). */
    #[ORM\Column(name: 'type', type: Types::STRING, length: 40)]
    private string $type;

    #[ORM\Column(name: 'libelle_compte', type: Types::STRING, length: 255)]
    private string $libelleCompte;

    /** Désactiver plutôt que supprimer si des recettes existent. */
    #[ORM\Column(name: 'actif', type: Types::BOOLEAN, options: ['default' => true])]
    private bool $actif = true;

    public function __construct(string $type, string $compte, string $libelleCompte)
    {
        $this->type = $type;
        $this->compte = $compte;
        $this->libelleCompte = $libelleCompte;
    }

    public function getCompte(): string
    {
        return $this->compte;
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

    public function getLibelleCompte(): string
    {
        return $this->libelleCompte;
    }

    public function setLibelleCompte(string $libelleCompte): static
    {
        $this->libelleCompte = $libelleCompte;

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
