<?php

declare(strict_types=1);

namespace App\Module\ServiceOperationsFinancieres\Entite\Referentiel;

use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;

/**
 * Ligne de la « Matrice des recettes des impôts » : RFn = n-ième ligne. Trois niveaux : rubrique,
 * sous-rubrique, détail. Un détail sans ligne SROT hérite de celle de sa sous-rubrique ; une
 * recette pétrolière n'en a pas (elle est reportée par la chaîne pétrole).
 *
 * La ligne SROT est un code de la Nomenclature SROT recettes, sans clé étrangère : le référentiel
 * se charge aussi sur une base dont la nomenclature n'est pas encore reprise.
 */
#[ORM\Entity]
#[ORM\Table(name: 'sof_fiscal_matrice')]
class LigneMatriceFiscale
{
    public const RUBRIQUE = 'RUBRIQUE';
    public const SOUS_RUBRIQUE = 'SOUS_RUBRIQUE';
    public const DETAIL = 'DETAIL';

    public const NIVEAUX = [
        self::RUBRIQUE => 'Rubrique',
        self::SOUS_RUBRIQUE => 'Sous-rubrique',
        self::DETAIL => 'Détail',
    ];

    /** Niveau attendu du parent. */
    public const NIVEAU_PARENT = [
        self::SOUS_RUBRIQUE => self::RUBRIQUE,
        self::DETAIL => self::SOUS_RUBRIQUE,
    ];

    #[ORM\Id]
    #[ORM\Column(name: 'code_rf', type: Types::STRING, length: 8)]
    private string $codeRf;

    #[ORM\Column(name: 'libelle', type: Types::STRING, length: 255)]
    private string $libelle;

    #[ORM\Column(name: 'niveau', type: Types::STRING, length: 16)]
    private string $niveau;

    #[ORM\ManyToOne(targetEntity: LigneMatriceFiscale::class)]
    #[ORM\JoinColumn(name: 'parent_code', referencedColumnName: 'code_rf', nullable: true)]
    private ?LigneMatriceFiscale $parent = null;

    #[ORM\Column(name: 'ligne_srot_code', type: Types::STRING, length: 10, nullable: true)]
    private ?string $ligneSrot = null;

    #[ORM\Column(name: 'petroliere', type: Types::BOOLEAN, options: ['default' => false])]
    private bool $petroliere = false;

    /** Correspondance validée par le chef SOF (sinon « à confirmer »). */
    #[ORM\Column(name: 'validee', type: Types::BOOLEAN, options: ['default' => false])]
    private bool $validee = false;

    #[ORM\Column(name: 'ordre', type: Types::INTEGER, options: ['default' => 0])]
    private int $ordre = 0;

    #[ORM\Column(name: 'actif', type: Types::BOOLEAN, options: ['default' => true])]
    private bool $actif = true;

    public function __construct(string $codeRf, string $libelle, string $niveau)
    {
        $this->codeRf = $codeRf;
        $this->libelle = $libelle;
        $this->niveau = $niveau;
    }

    public function getCodeRf(): string
    {
        return $this->codeRf;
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

    public function getNiveau(): string
    {
        return $this->niveau;
    }

    public function setNiveau(string $niveau): static
    {
        $this->niveau = $niveau;

        return $this;
    }

    public function getParent(): ?LigneMatriceFiscale
    {
        return $this->parent;
    }

    public function setParent(?LigneMatriceFiscale $parent): static
    {
        $this->parent = $parent;

        return $this;
    }

    public function getLigneSrot(): ?string
    {
        return $this->ligneSrot;
    }

    public function setLigneSrot(?string $ligneSrot): static
    {
        $this->ligneSrot = $ligneSrot;

        return $this;
    }

    public function isPetroliere(): bool
    {
        return $this->petroliere;
    }

    public function setPetroliere(bool $petroliere): static
    {
        $this->petroliere = $petroliere;

        return $this;
    }

    public function isValidee(): bool
    {
        return $this->validee;
    }

    public function setValidee(bool $validee): static
    {
        $this->validee = $validee;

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
