<?php

declare(strict_types=1);

namespace App\Module\ServiceOperationsFinancieres\Entite\Rap;

use App\Module\ServiceOperationsFinancieres\Parametrage\Repository\RapParametreRepository;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;

#[ORM\Entity(repositoryClass: RapParametreRepository::class)]
#[ORM\Table(name: 'sof_rap_parametre')]
#[ORM\UniqueConstraint(name: 'uniq_sof_rap_parametre_ex_cle', columns: ['exercice', 'cle'])]
class RapParametre
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column(name: 'id', type: Types::INTEGER)]
    private ?int $id = null;

    #[ORM\Column(name: 'exercice', type: Types::INTEGER)]
    private int $exercice;

    #[ORM\Column(name: 'cle', type: Types::STRING, length: 8)]
    private string $cle;

    /** @var mixed */
    #[ORM\Column(name: 'valeur', type: Types::JSON)]
    private mixed $valeur;

    /** @var mixed */
    #[ORM\Column(name: 'valeur_script', type: Types::JSON)]
    private mixed $valeurScript;

    #[ORM\Column(name: 'modifie_par', type: Types::STRING, length: 128, nullable: true)]
    private ?string $modifiePar = null;

    #[ORM\Column(name: 'modifie_le', type: Types::DATETIME_IMMUTABLE, nullable: true)]
    private ?\DateTimeImmutable $modifieLe = null;

    public function __construct(int $exercice, string $cle, mixed $valeur, mixed $valeurScript)
    {
        $this->exercice = $exercice;
        $this->cle = $cle;
        $this->valeur = $valeur;
        $this->valeurScript = $valeurScript;
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getExercice(): int
    {
        return $this->exercice;
    }

    public function getCle(): string
    {
        return $this->cle;
    }

    public function getValeur(): mixed
    {
        return $this->valeur;
    }

    public function setValeur(mixed $valeur): static
    {
        $this->valeur = $valeur;

        return $this;
    }

    public function getValeurScript(): mixed
    {
        return $this->valeurScript;
    }

    public function getModifiePar(): ?string
    {
        return $this->modifiePar;
    }

    public function getModifieLe(): ?\DateTimeImmutable
    {
        return $this->modifieLe;
    }

    public function marquerModification(?string $auteur): static
    {
        $this->modifiePar = $auteur;
        $this->modifieLe = new \DateTimeImmutable();

        return $this;
    }
}
