<?php

declare(strict_types=1);

namespace App\Module\ServiceOperationsFinancieres\Entite\Referentiel;

use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;

/**
 * Nature de recette Oracle (table 52 ou 53 × code, libellés dans GTR.NATU) et son code RF.
 * Sans code RF, la nature porte directement une ligne SROT.
 */
#[ORM\Entity]
#[ORM\Table(name: 'sof_fiscal_nature')]
#[ORM\UniqueConstraint(name: 'uniq_sof_fiscal_nature', columns: ['table_nature', 'nature'])]
class NatureFiscale
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column(name: 'id', type: Types::INTEGER)]
    private ?int $id = null;

    #[ORM\Column(name: 'table_nature', type: Types::STRING, length: 2)]
    private string $tableNature;

    #[ORM\Column(name: 'nature', type: Types::STRING, length: 4)]
    private string $nature;

    #[ORM\Column(name: 'libelle', type: Types::STRING, length: 255)]
    private string $libelle;

    #[ORM\ManyToOne(targetEntity: LigneMatriceFiscale::class)]
    #[ORM\JoinColumn(name: 'code_rf', referencedColumnName: 'code_rf', nullable: true)]
    private ?LigneMatriceFiscale $codeRf = null;

    #[ORM\Column(name: 'ligne_srot_directe_code', type: Types::STRING, length: 10, nullable: true)]
    private ?string $ligneSrotDirecte = null;

    #[ORM\Column(name: 'petroliere', type: Types::BOOLEAN, options: ['default' => false])]
    private bool $petroliere = false;

    /** Correspondance validée par le chef SOF (sinon « à confirmer »). */
    #[ORM\Column(name: 'validee', type: Types::BOOLEAN, options: ['default' => false])]
    private bool $validee = false;

    #[ORM\Column(name: 'actif', type: Types::BOOLEAN, options: ['default' => true])]
    private bool $actif = true;

    public function __construct(string $tableNature, string $nature, string $libelle)
    {
        $this->tableNature = $tableNature;
        $this->nature = $nature;
        $this->libelle = $libelle;
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getTableNature(): string
    {
        return $this->tableNature;
    }

    public function getNature(): string
    {
        return $this->nature;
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

    public function getCodeRf(): ?LigneMatriceFiscale
    {
        return $this->codeRf;
    }

    public function setCodeRf(?LigneMatriceFiscale $codeRf): static
    {
        $this->codeRf = $codeRf;

        return $this;
    }

    public function getLigneSrotDirecte(): ?string
    {
        return $this->ligneSrotDirecte;
    }

    public function setLigneSrotDirecte(?string $ligneSrotDirecte): static
    {
        $this->ligneSrotDirecte = $ligneSrotDirecte;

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
