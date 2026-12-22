<?php

declare(strict_types=1);

namespace App\Module\ServiceOperationsFinancieres\Entite\Referentiel;

use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;

/**
 * Compte de correspondant (« 4663-278 ») ou racine qui inclut ses sous-comptes (« 4742- »).
 *
 * Ses lignes SROT particulières l'emportent sur celles de sa catégorie : null = suit la catégorie,
 * {@see self::HORS_SROT} = jamais compté dans ce sens (motif obligatoire).
 */
#[ORM\Entity]
#[ORM\Table(name: 'sof_correspondant_compte')]
class CompteCorrespondant
{
    public const HORS_SROT = 'HORS_SROT';

    #[ORM\Id]
    #[ORM\Column(name: 'compte', type: Types::STRING, length: 10)]
    private string $compte;

    /** Vide pour les comptes sans libellé dans le fichier DSI. */
    #[ORM\Column(name: 'libelle', type: Types::STRING, length: 255, options: ['default' => ''])]
    private string $libelle = '';

    #[ORM\Column(name: 'inclut_sous_comptes', type: Types::BOOLEAN, options: ['default' => false])]
    private bool $inclutSousComptes = false;

    #[ORM\ManyToOne(targetEntity: CategorieCorrespondant::class)]
    #[ORM\JoinColumn(name: 'categorie_id', referencedColumnName: 'id', nullable: false)]
    private CategorieCorrespondant $categorie;

    #[ORM\Column(name: 'ligne_recettes', type: Types::STRING, length: 10, nullable: true)]
    private ?string $ligneRecettes = null;

    #[ORM\Column(name: 'ligne_depenses', type: Types::STRING, length: 10, nullable: true)]
    private ?string $ligneDepenses = null;

    #[ORM\Column(name: 'motif_hors_srot', type: Types::STRING, length: 255, nullable: true)]
    private ?string $motifHorsSrot = null;

    #[ORM\Column(name: 'actif', type: Types::BOOLEAN, options: ['default' => true])]
    private bool $actif = true;

    public function __construct(string $compte, CategorieCorrespondant $categorie)
    {
        $this->compte = $compte;
        $this->categorie = $categorie;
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

    public function isInclutSousComptes(): bool
    {
        return $this->inclutSousComptes;
    }

    public function setInclutSousComptes(bool $inclutSousComptes): static
    {
        $this->inclutSousComptes = $inclutSousComptes;

        return $this;
    }

    public function getCategorie(): CategorieCorrespondant
    {
        return $this->categorie;
    }

    public function setCategorie(CategorieCorrespondant $categorie): static
    {
        $this->categorie = $categorie;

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

    public function getMotifHorsSrot(): ?string
    {
        return $this->motifHorsSrot;
    }

    public function setMotifHorsSrot(?string $motifHorsSrot): static
    {
        $this->motifHorsSrot = $motifHorsSrot;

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
