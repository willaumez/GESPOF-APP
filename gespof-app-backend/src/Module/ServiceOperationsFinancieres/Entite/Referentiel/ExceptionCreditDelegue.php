<?php

declare(strict_types=1);

namespace App\Module\ServiceOperationsFinancieres\Entite\Referentiel;

use App\Module\ServiceOperationsFinancieres\Referentiels\Repository\ReferentielCreditsDeleguesRepository;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;

/**
 * Exception du référentiel « Crédits délégués » : l'exercice d'un n° d'AD est forcé (courant ou arriéré),
 * à la place de la règle du préfixe. C'est la saisie que le manuel SROT fait dans « RD Ajustements
 * Manuels ».
 */
#[ORM\Entity(repositoryClass: ReferentielCreditsDeleguesRepository::class)]
#[ORM\Table(name: 'sof_cdel_exception')]
#[ORM\UniqueConstraint(name: 'uniq_sof_cdel_exception_ad', columns: ['numero_ad'])]
class ExceptionCreditDelegue
{
    #[ORM\Id]
    #[ORM\GeneratedValue(strategy: 'IDENTITY')]
    #[ORM\Column(name: 'id', type: Types::INTEGER)]
    private ?int $id = null;

    /** COURANT ou ARRIERE (RegleLigneCreditDelegue::EXERCICES). */
    #[ORM\Column(name: 'exercice', type: Types::STRING, length: 8)]
    private string $exercice;

    #[ORM\Column(name: 'motif', type: Types::STRING, length: 200)]
    private string $motif;

    #[ORM\Column(name: 'cree_par', type: Types::STRING, length: 255, nullable: true)]
    private ?string $creePar = null;

    #[ORM\Column(name: 'cree_le', type: Types::DATETIME_IMMUTABLE)]
    private \DateTimeImmutable $creeLe;

    public function __construct(
        #[ORM\Column(name: 'numero_ad', type: Types::STRING, length: 20)]
        private string $numeroAd,
        string $exercice,
        string $motif,
        ?string $par,
    ) {
        $this->exercice = $exercice;
        $this->motif = $motif;
        $this->creePar = $par;
        $this->creeLe = new \DateTimeImmutable();
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getNumeroAd(): string
    {
        return $this->numeroAd;
    }

    public function setNumeroAd(string $numeroAd): self
    {
        $this->numeroAd = $numeroAd;

        return $this;
    }

    public function getExercice(): string
    {
        return $this->exercice;
    }

    public function setExercice(string $exercice): self
    {
        $this->exercice = $exercice;

        return $this;
    }

    public function getMotif(): string
    {
        return $this->motif;
    }

    public function setMotif(string $motif): self
    {
        $this->motif = $motif;

        return $this;
    }

    public function getCreePar(): ?string
    {
        return $this->creePar;
    }

    public function getCreeLe(): \DateTimeImmutable
    {
        return $this->creeLe;
    }
}
