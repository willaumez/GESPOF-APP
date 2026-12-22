<?php

declare(strict_types=1);

namespace App\Module\ServiceOperationsFinancieres\Entite\Referentiel;

use App\Module\ServiceOperationsFinancieres\Enum\FamilleCompteExtraction;
use App\Module\ServiceOperationsFinancieres\Referentiels\Repository\CompteExtractionRepository;
use App\Shared\Entite\Utilisateur;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;

/**
 * Référentiel unique des comptes d'extraction (§6.2).
 */
#[ORM\Entity(repositoryClass: CompteExtractionRepository::class)]
#[ORM\Table(name: 'sof_compte_extraction')]
#[ORM\Index(name: 'idx_sof_compte_extraction_famille', columns: ['famille'])]
#[ORM\Index(name: 'idx_sof_compte_extraction_actif', columns: ['actif'])]
#[ORM\UniqueConstraint(name: 'uniq_sof_compte_extraction_actif', columns: ['famille', 'compte', 'nature'])]
class CompteExtraction
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column(name: 'id', type: Types::INTEGER)]
    private ?int $id = null;

    #[ORM\Column(name: 'famille', type: Types::STRING, length: 32, enumType: FamilleCompteExtraction::class)]
    private FamilleCompteExtraction $famille;

    #[ORM\Column(name: 'compte', type: Types::STRING, length: 40)]
    private string $compte;

    #[ORM\Column(name: 'nature', type: Types::STRING, length: 16, nullable: true)]
    private ?string $nature = null;

    #[ORM\Column(name: 'libelle', type: Types::STRING, length: 255)]
    private string $libelle;

    /** Texte libre historique (toutes familles) ; lu par les calculs existants. */
    #[ORM\Column(name: 'type', type: Types::STRING, length: 64, nullable: true)]
    private ?string $type = null;

    /** Famille PETROLE : type de recette du référentiel (vide pour les autres familles). */
    #[ORM\ManyToOne(targetEntity: TypeRecettePetroliere::class)]
    #[ORM\JoinColumn(name: 'type_recette_code', referencedColumnName: 'code', nullable: true)]
    private ?TypeRecettePetroliere $typeRecette = null;

    #[ORM\Column(name: 'code_srot', type: Types::STRING, length: 16, nullable: true)]
    private ?string $codeSrot = null;

    #[ORM\Column(name: 'bancaire_seulement', type: Types::BOOLEAN, options: ['default' => false])]
    private bool $bancaireSeulement = false;

    #[ORM\Column(name: 'regroupement', type: Types::STRING, length: 32, nullable: true)]
    private ?string $regroupement = null;

    #[ORM\Column(name: 'actif', type: Types::BOOLEAN, options: ['default' => true])]
    private bool $actif = true;

    #[ORM\Column(name: 'ordre', type: Types::INTEGER, options: ['default' => 0])]
    private int $ordre = 0;

    #[ORM\Column(name: 'valide_du', type: Types::DATE_IMMUTABLE, nullable: true)]
    private ?\DateTimeImmutable $valideDu = null;

    #[ORM\Column(name: 'valide_au', type: Types::DATE_IMMUTABLE, nullable: true)]
    private ?\DateTimeImmutable $valideAu = null;

    #[ORM\Column(name: 'fichier', type: Types::STRING, length: 128, nullable: true)]
    private ?string $fichier = null;

    #[ORM\Column(name: 'feuille', type: Types::STRING, length: 128, nullable: true)]
    private ?string $feuille = null;

    #[ORM\ManyToOne(targetEntity: Utilisateur::class)]
    #[ORM\JoinColumn(name: 'cree_par_id', referencedColumnName: 'id', nullable: true)]
    private ?Utilisateur $creePar = null;

    #[ORM\ManyToOne(targetEntity: Utilisateur::class)]
    #[ORM\JoinColumn(name: 'modifie_par_id', referencedColumnName: 'id', nullable: true)]
    private ?Utilisateur $modifiePar = null;

    #[ORM\Column(name: 'cree_le', type: Types::DATETIME_IMMUTABLE)]
    private \DateTimeImmutable $creeLe;

    #[ORM\Column(name: 'modifie_le', type: Types::DATETIME_IMMUTABLE, nullable: true)]
    private ?\DateTimeImmutable $modifieLe = null;

    public function __construct(
        FamilleCompteExtraction $famille,
        string $compte,
        string $libelle,
        ?string $nature = null,
    ) {
        $this->famille = $famille;
        $this->compte = $compte;
        $this->libelle = $libelle;
        $this->nature = $nature;
        $this->creeLe = new \DateTimeImmutable();
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getFamille(): FamilleCompteExtraction
    {
        return $this->famille;
    }

    public function setFamille(FamilleCompteExtraction $famille): static
    {
        $this->famille = $famille;

        return $this;
    }

    public function getCompte(): string
    {
        return $this->compte;
    }

    public function setCompte(string $compte): static
    {
        $this->compte = $compte;

        return $this;
    }

    public function getNature(): ?string
    {
        return $this->nature;
    }

    public function setNature(?string $nature): static
    {
        $this->nature = $nature;

        return $this;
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

    public function getType(): ?string
    {
        return $this->type;
    }

    public function setType(?string $type): static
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

    public function getCodeSrot(): ?string
    {
        return $this->codeSrot;
    }

    public function setCodeSrot(?string $codeSrot): static
    {
        $this->codeSrot = $codeSrot;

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

    public function getRegroupement(): ?string
    {
        return $this->regroupement;
    }

    public function setRegroupement(?string $regroupement): static
    {
        $this->regroupement = $regroupement;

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

    public function getOrdre(): int
    {
        return $this->ordre;
    }

    public function setOrdre(int $ordre): static
    {
        $this->ordre = $ordre;

        return $this;
    }

    public function getValideDu(): ?\DateTimeImmutable
    {
        return $this->valideDu;
    }

    public function setValideDu(?\DateTimeImmutable $valideDu): static
    {
        $this->valideDu = $valideDu;

        return $this;
    }

    public function getValideAu(): ?\DateTimeImmutable
    {
        return $this->valideAu;
    }

    public function setValideAu(?\DateTimeImmutable $valideAu): static
    {
        $this->valideAu = $valideAu;

        return $this;
    }

    public function getFichier(): ?string
    {
        return $this->fichier;
    }

    public function setFichier(?string $fichier): static
    {
        $this->fichier = $fichier;

        return $this;
    }

    public function getFeuille(): ?string
    {
        return $this->feuille;
    }

    public function setFeuille(?string $feuille): static
    {
        $this->feuille = $feuille;

        return $this;
    }

    public function getCreePar(): ?Utilisateur
    {
        return $this->creePar;
    }

    public function setCreePar(?Utilisateur $creePar): static
    {
        $this->creePar = $creePar;

        return $this;
    }

    public function getModifiePar(): ?Utilisateur
    {
        return $this->modifiePar;
    }

    public function setModifiePar(?Utilisateur $modifiePar): static
    {
        $this->modifiePar = $modifiePar;
        $this->modifieLe = new \DateTimeImmutable();

        return $this;
    }

    public function getCreeLe(): \DateTimeImmutable
    {
        return $this->creeLe;
    }

    public function getModifieLe(): ?\DateTimeImmutable
    {
        return $this->modifieLe;
    }

    public function estValideA(\DateTimeInterface $date): bool
    {
        if (!$this->actif) {
            return false;
        }
        $j = \DateTimeImmutable::createFromInterface($date)->setTime(0, 0);
        if ($this->valideDu instanceof \DateTimeImmutable && $j < $this->valideDu) {
            return false;
        }
        if ($this->valideAu instanceof \DateTimeImmutable && $j > $this->valideAu) {
            return false;
        }

        return true;
    }

    /**
     * @return array<string, mixed>
     */
    public function serialiser(): array
    {
        return [
            'id' => $this->id,
            'famille' => $this->famille->value,
            'famille_libelle' => $this->famille->libelle(),
            'compte' => $this->compte,
            'nature' => $this->nature,
            'libelle' => $this->libelle,
            'type' => $this->type,
            'code_srot' => $this->codeSrot,
            'bancaire_seulement' => $this->bancaireSeulement,
            'regroupement' => $this->regroupement,
            'actif' => $this->actif,
            'ordre' => $this->ordre,
            'valide_du' => $this->valideDu?->format('Y-m-d'),
            'valide_au' => $this->valideAu?->format('Y-m-d'),
            'fichier' => $this->fichier,
            'feuille' => $this->feuille,
        ];
    }
}
