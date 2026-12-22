<?php

declare(strict_types=1);

namespace App\Module\ServiceOperationsFinancieres\Entite\Referentiel;

use App\Module\ServiceOperationsFinancieres\Entite\Recette\RubriqueRecette;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;

/**
 * Type de compte douanier (Douane à crédit, au comptant, manuelle, RUSID, compte de transfert).
 * Un bloc du RD Model › Douanes par type. La nature dit quelle requête Oracle extrait ses comptes :
 * liste fermée, une requête par nature. Les comptes du type sont dans sof_compte_extraction
 * (famille DOUANE), colonne `type` = code du type.
 */
#[ORM\Entity]
#[ORM\Table(name: 'sof_type_compte_douane')]
class TypeCompteDouanier
{
    /** Opérations IG (GTR.DOPE, LREG, REGL…) : une ligne par opération. */
    public const NATURE_HORS_RUSID = 'HORS_RUSID';
    /** Vue MCPT GTR.V_FMI : montants par mois et par poste comptable. */
    public const NATURE_RUSID = 'RUSID';

    /** Libellés à l'écran (nature = mode de récupération, pas la nature de recette Oracle). */
    public const NATURES = [
        self::NATURE_HORS_RUSID => 'Hors RUSID',
        self::NATURE_RUSID => 'RUSID',
    ];

    #[ORM\Id]
    #[ORM\Column(name: 'code', type: Types::STRING, length: 32)]
    private string $code;

    #[ORM\Column(name: 'libelle', type: Types::STRING, length: 255)]
    private string $libelle;

    /** Ligne de total du bloc dans le RD Model (ex. Total Douane à Crédit). */
    #[ORM\Column(name: 'libelle_total', type: Types::STRING, length: 255)]
    private string $libelleTotal;

    #[ORM\Column(name: 'nature', type: Types::STRING, length: 16)]
    private string $nature;

    /** Valeur proposée aux nouveaux comptes du type (disponibilité B seulement). */
    #[ORM\Column(name: 'bancaire_seulement', type: Types::BOOLEAN, options: ['default' => false])]
    private bool $bancaireSeulement = false;

    /** Ligne de la Nomenclature SROT recettes où le type est reporté. */
    #[ORM\ManyToOne(targetEntity: RubriqueRecette::class)]
    #[ORM\JoinColumn(name: 'ligne_srot_code', referencedColumnName: 'code', nullable: true)]
    private ?RubriqueRecette $ligneSrot = null;

    /** Début des numéros de compte du type, pour signaler les comptes non référencés (ex. 4784-1). */
    #[ORM\Column(name: 'prefixe_controle', type: Types::STRING, length: 20, nullable: true)]
    private ?string $prefixeControle = null;

    #[ORM\Column(name: 'ordre', type: Types::INTEGER, options: ['default' => 0])]
    private int $ordre = 0;

    #[ORM\Column(name: 'actif', type: Types::BOOLEAN, options: ['default' => true])]
    private bool $actif = true;

    public function __construct(string $code, string $libelle, string $libelleTotal, string $nature)
    {
        $this->code = mb_strtoupper(trim($code));
        $this->libelle = trim($libelle);
        $this->libelleTotal = trim($libelleTotal);
        $this->nature = $nature;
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

    public function getLibelleTotal(): string
    {
        return $this->libelleTotal;
    }

    public function setLibelleTotal(string $libelleTotal): static
    {
        $this->libelleTotal = trim($libelleTotal);

        return $this;
    }

    public function getNature(): string
    {
        return $this->nature;
    }

    public function setNature(string $nature): static
    {
        $this->nature = $nature;

        return $this;
    }

    public function isBancaireSeulement(): bool
    {
        return $this->bancaireSeulement;
    }

    public function setBancaireSeulement(bool $bancaireSeulement): static
    {
        $this->bancaireSeulement = $bancaireSeulement;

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

    public function getPrefixeControle(): ?string
    {
        return $this->prefixeControle;
    }

    public function setPrefixeControle(?string $prefixeControle): static
    {
        $prefixe = $prefixeControle !== null ? trim($prefixeControle) : '';
        $this->prefixeControle = $prefixe !== '' ? $prefixe : null;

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
