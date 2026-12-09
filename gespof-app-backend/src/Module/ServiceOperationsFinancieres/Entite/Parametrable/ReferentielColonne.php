<?php

declare(strict_types=1);

namespace App\Module\ServiceOperationsFinancieres\Entite\Parametrable;

use App\Module\ServiceOperationsFinancieres\Enum\RoleColonneReferentiel;
use App\Module\ServiceOperationsFinancieres\Enum\TypeColonneReferentiel;
use App\Module\ServiceOperationsFinancieres\Referentiels\Parametrable\Repository\ReferentielColonneRepository;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;

#[ORM\Entity(repositoryClass: ReferentielColonneRepository::class)]
#[ORM\Table(name: 'sof_referentiel_colonne')]
#[ORM\UniqueConstraint(name: 'uniq_sof_referentiel_colonne_ref_code', columns: ['referentiel_id', 'code'])]
#[ORM\Index(name: 'idx_sof_referentiel_colonne_ref', columns: ['referentiel_id'])]
class ReferentielColonne
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column(name: 'id', type: Types::INTEGER)]
    private ?int $id = null;

    #[ORM\ManyToOne(targetEntity: Referentiel::class)]
    #[ORM\JoinColumn(name: 'referentiel_id', referencedColumnName: 'id', nullable: false, onDelete: 'RESTRICT')]
    private Referentiel $referentiel;

    #[ORM\Column(name: 'code', type: Types::STRING, length: 64)]
    private string $code;

    #[ORM\Column(name: 'libelle', type: Types::STRING, length: 255)]
    private string $libelle;

    #[ORM\Column(name: 'type', type: Types::STRING, length: 16, enumType: TypeColonneReferentiel::class)]
    private TypeColonneReferentiel $type;

    #[ORM\Column(name: 'role', type: Types::STRING, length: 12, enumType: RoleColonneReferentiel::class)]
    private RoleColonneReferentiel $role;

    #[ORM\Column(name: 'obligatoire', type: Types::BOOLEAN, options: ['default' => false])]
    private bool $obligatoire = false;

    /** @var list<mixed>|null */
    #[ORM\Column(name: 'valeurs_autorisees', type: Types::JSON, nullable: true, options: ['jsonb' => true])]
    private ?array $valeursAutorisees = null;

    #[ORM\ManyToOne(targetEntity: Referentiel::class)]
    #[ORM\JoinColumn(name: 'referentiel_cible_id', referencedColumnName: 'id', nullable: true, onDelete: 'RESTRICT')]
    private ?Referentiel $referentielCible = null;

    #[ORM\Column(name: 'expression', type: Types::STRING, length: 255, nullable: true)]
    private ?string $expression = null;

    #[ORM\Column(name: 'unite', type: Types::STRING, length: 16, nullable: true)]
    private ?string $unite = null;

    #[ORM\Column(name: 'ordre', type: Types::SMALLINT, options: ['default' => 0])]
    private int $ordre = 0;

    #[ORM\Column(name: 'systeme', type: Types::BOOLEAN, options: ['default' => false])]
    private bool $systeme = false;

    #[ORM\Column(name: 'valide_du', type: Types::DATE_IMMUTABLE, nullable: true)]
    private ?\DateTimeImmutable $valideDu = null;

    #[ORM\Column(name: 'valide_au', type: Types::DATE_IMMUTABLE, nullable: true)]
    private ?\DateTimeImmutable $valideAu = null;

    public function __construct(
        Referentiel $referentiel,
        string $code,
        string $libelle,
        TypeColonneReferentiel $type,
        RoleColonneReferentiel $role,
    ) {
        $this->referentiel = $referentiel;
        $this->code = $code;
        $this->libelle = $libelle;
        $this->type = $type;
        $this->role = $role;
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getReferentiel(): Referentiel
    {
        return $this->referentiel;
    }

    public function setReferentiel(Referentiel $referentiel): static
    {
        $this->referentiel = $referentiel;

        return $this;
    }

    public function getCode(): string
    {
        return $this->code;
    }

    public function setCode(string $code): static
    {
        $this->code = $code;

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

    public function getType(): TypeColonneReferentiel
    {
        return $this->type;
    }

    public function setType(TypeColonneReferentiel $type): static
    {
        $this->type = $type;

        return $this;
    }

    public function getRole(): RoleColonneReferentiel
    {
        return $this->role;
    }

    public function setRole(RoleColonneReferentiel $role): static
    {
        $this->role = $role;

        return $this;
    }

    public function isObligatoire(): bool
    {
        return $this->obligatoire;
    }

    public function setObligatoire(bool $obligatoire): static
    {
        $this->obligatoire = $obligatoire;

        return $this;
    }

    /**
     * @return list<mixed>|null
     */
    public function getValeursAutorisees(): ?array
    {
        return $this->valeursAutorisees;
    }

    /**
     * @param list<mixed>|null $valeursAutorisees
     */
    public function setValeursAutorisees(?array $valeursAutorisees): static
    {
        $this->valeursAutorisees = $valeursAutorisees;

        return $this;
    }

    public function getReferentielCible(): ?Referentiel
    {
        return $this->referentielCible;
    }

    public function setReferentielCible(?Referentiel $referentielCible): static
    {
        $this->referentielCible = $referentielCible;

        return $this;
    }

    public function getExpression(): ?string
    {
        return $this->expression;
    }

    public function setExpression(?string $expression): static
    {
        $this->expression = $expression;

        return $this;
    }

    public function getUnite(): ?string
    {
        return $this->unite;
    }

    public function setUnite(?string $unite): static
    {
        $this->unite = $unite;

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

    public function isSysteme(): bool
    {
        return $this->systeme;
    }

    public function setSysteme(bool $systeme): static
    {
        $this->systeme = $systeme;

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
}