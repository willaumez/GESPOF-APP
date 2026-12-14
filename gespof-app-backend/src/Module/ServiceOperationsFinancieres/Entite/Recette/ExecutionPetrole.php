<?php

declare(strict_types=1);

namespace App\Module\ServiceOperationsFinancieres\Entite\Recette;

use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;

/**
 * Exécution de la chaîne des recettes pétrolières sur une période (en général un mois) :
 * extraction IG et OP BEAC, codage, qualification, doublons, consolidation, report SROT.
 *
 * Relancée, elle ré-extrait et recode sans perdre les décisions de l'agent (portées par
 * les opérations, clé stable Oracle). Clôturée, elle n'est plus modifiable.
 */
#[ORM\Entity]
#[ORM\Table(name: 'sof_petrole_execution')]
#[ORM\UniqueConstraint(name: 'uniq_sof_petrole_execution_dates', columns: ['date_debut', 'date_fin'])]
class ExecutionPetrole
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
     * Paiements OP BEAC de la période dont le code motif est rattaché à un type (preuves).
     *
     * @var list<array<string, mixed>>
     */
    #[ORM\Column(name: 'paiements_beac', type: Types::JSON, options: ['jsonb' => true])]
    private array $paiementsBeac = [];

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
     * @return list<array<string, mixed>>
     */
    public function getPaiementsBeac(): array
    {
        return $this->paiementsBeac;
    }

    /**
     * @param list<array<string, mixed>> $paiements
     */
    public function setPaiementsBeac(array $paiements): static
    {
        $this->paiementsBeac = $paiements;

        return $this;
    }
}
