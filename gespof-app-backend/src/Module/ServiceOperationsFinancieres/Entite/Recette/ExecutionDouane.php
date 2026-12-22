<?php

declare(strict_types=1);

namespace App\Module\ServiceOperationsFinancieres\Entite\Recette;

use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;

/**
 * Exécution de la chaîne des recettes douanières pour une période (un mois en général) :
 * extraction Oracle (Hors RUSID et RUSID), corrections de l'agent, clôture.
 * Une exécution clôturée ne se relance plus et ses opérations ne se corrigent plus.
 */
#[ORM\Entity]
#[ORM\Table(name: 'sof_douane_execution')]
#[ORM\UniqueConstraint(name: 'uniq_sof_douane_execution_dates', columns: ['date_debut', 'date_fin'])]
class ExecutionDouane
{
    public const OUVERTE = 'OUVERTE';
    public const CLOTUREE = 'CLOTUREE';

    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column(name: 'id', type: Types::INTEGER)]
    private ?int $id = null;

    #[ORM\Column(name: 'date_debut', type: Types::DATE_IMMUTABLE)]
    private \DateTimeImmutable $dateDebut;

    #[ORM\Column(name: 'date_fin', type: Types::DATE_IMMUTABLE)]
    private \DateTimeImmutable $dateFin;

    #[ORM\Column(name: 'statut', type: Types::STRING, length: 16, options: ['default' => self::OUVERTE])]
    private string $statut = self::OUVERTE;

    #[ORM\Column(name: 'extrait_le', type: Types::DATETIME_IMMUTABLE, nullable: true)]
    private ?\DateTimeImmutable $extraitLe = null;

    #[ORM\Column(name: 'extrait_par', type: Types::STRING, length: 255, nullable: true)]
    private ?string $extraitPar = null;

    #[ORM\Column(name: 'cloture_le', type: Types::DATETIME_IMMUTABLE, nullable: true)]
    private ?\DateTimeImmutable $clotureLe = null;

    #[ORM\Column(name: 'cloture_par', type: Types::STRING, length: 255, nullable: true)]
    private ?string $cloturePar = null;

    /**
     * Comptes douaniers non référencés vus à l'extraction (signalés, jamais comptés).
     *
     * @var list<array{compte: string, nombre: int, montant: string}>
     */
    #[ORM\Column(name: 'comptes_non_references', type: Types::JSON, options: ['jsonb' => true])]
    private array $comptesNonReferences = [];

    public function __construct(\DateTimeImmutable $dateDebut, \DateTimeImmutable $dateFin)
    {
        $this->dateDebut = $dateDebut;
        $this->dateFin = $dateFin;
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getDateDebut(): \DateTimeImmutable
    {
        return $this->dateDebut;
    }

    public function getDateFin(): \DateTimeImmutable
    {
        return $this->dateFin;
    }

    public function getStatut(): string
    {
        return $this->statut;
    }

    public function estCloturee(): bool
    {
        return $this->statut === self::CLOTUREE;
    }

    public function cloturer(?string $par, \DateTimeImmutable $le): static
    {
        $this->statut = self::CLOTUREE;
        $this->cloturePar = $par;
        $this->clotureLe = $le;

        return $this;
    }

    public function getExtraitLe(): ?\DateTimeImmutable
    {
        return $this->extraitLe;
    }

    public function getExtraitPar(): ?string
    {
        return $this->extraitPar;
    }

    public function marquerExtraite(?string $par, \DateTimeImmutable $le): static
    {
        $this->extraitPar = $par;
        $this->extraitLe = $le;

        return $this;
    }

    public function getClotureLe(): ?\DateTimeImmutable
    {
        return $this->clotureLe;
    }

    public function getCloturePar(): ?string
    {
        return $this->cloturePar;
    }

    /**
     * @return list<array{compte: string, nombre: int, montant: string}>
     */
    public function getComptesNonReferences(): array
    {
        return $this->comptesNonReferences;
    }

    /**
     * @param list<array{compte: string, nombre: int, montant: string}> $comptes
     */
    public function setComptesNonReferences(array $comptes): static
    {
        $this->comptesNonReferences = $comptes;

        return $this;
    }
}
