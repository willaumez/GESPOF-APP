<?php

declare(strict_types=1);

namespace App\Module\ServiceOperationsFinancieres\Entite\Referentiel;

use App\Module\ServiceOperationsFinancieres\Entite\Recette\SocietePetroliere;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;

/**
 * Ligne d'un bloc du RD Model › Pétrole : une société qui paie un type.
 * Une société peut payer plusieurs types ; le couple type × société est unique sur une période.
 */
#[ORM\Entity]
#[ORM\Table(name: 'sof_societe_type_petrole')]
#[ORM\UniqueConstraint(name: 'uniq_sof_societe_type_petrole', columns: ['type_code', 'societe_matricule', 'valide_du'])]
class SocieteTypePetrole
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column(name: 'id', type: Types::INTEGER)]
    private ?int $id = null;

    #[ORM\ManyToOne(targetEntity: TypeRecettePetroliere::class)]
    #[ORM\JoinColumn(name: 'type_code', referencedColumnName: 'code', nullable: false)]
    private TypeRecettePetroliere $type;

    #[ORM\ManyToOne(targetEntity: SocietePetroliere::class)]
    #[ORM\JoinColumn(name: 'societe_matricule', referencedColumnName: 'matricule', nullable: false)]
    private SocietePetroliere $societe;

    #[ORM\Column(name: 'ordre', type: Types::INTEGER, options: ['default' => 0])]
    private int $ordre = 0;

    #[ORM\Column(name: 'valide_du', type: Types::DATE_IMMUTABLE, nullable: true)]
    private ?\DateTimeImmutable $valideDu = null;

    #[ORM\Column(name: 'valide_au', type: Types::DATE_IMMUTABLE, nullable: true)]
    private ?\DateTimeImmutable $valideAu = null;

    public function __construct(TypeRecettePetroliere $type, SocietePetroliere $societe)
    {
        $this->type = $type;
        $this->societe = $societe;
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getType(): TypeRecettePetroliere
    {
        return $this->type;
    }

    public function setType(TypeRecettePetroliere $type): static
    {
        $this->type = $type;

        return $this;
    }

    public function getSociete(): SocietePetroliere
    {
        return $this->societe;
    }

    public function setSociete(SocietePetroliere $societe): static
    {
        $this->societe = $societe;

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
}
