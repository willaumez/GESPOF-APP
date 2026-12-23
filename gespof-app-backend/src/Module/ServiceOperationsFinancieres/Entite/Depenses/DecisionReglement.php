<?php

declare(strict_types=1);

namespace App\Module\ServiceOperationsFinancieres\Entite\Depenses;

use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;

/**
 * Décision de l'agent sur un règlement qu'aucune règle ne classe : une ligne SROT, ou « Hors SROT »
 * avec un motif. Retrouvée à la relance par la clé du règlement (ordonnance|n° de règlement|date).
 */
#[ORM\Entity]
#[ORM\Table(name: 'sof_reglement_decision')]
#[ORM\UniqueConstraint(name: 'uniq_sof_reglement_decision', columns: ['exercice_annee', 'cle'])]
class DecisionReglement
{
    #[ORM\Id]
    #[ORM\GeneratedValue(strategy: 'IDENTITY')]
    #[ORM\Column(name: 'id', type: Types::INTEGER)]
    private ?int $id = null;

    #[ORM\Column(name: 'code_srot', type: Types::STRING, length: 10, nullable: true)]
    private ?string $codeSrot = null;

    #[ORM\Column(name: 'motif_hors', type: Types::STRING, length: 80, nullable: true)]
    private ?string $motifHors = null;

    #[ORM\Column(name: 'commentaire', type: Types::STRING, length: 500)]
    private string $commentaire = '';

    #[ORM\Column(name: 'decide_le', type: Types::DATETIME_IMMUTABLE)]
    private \DateTimeImmutable $decideLe;

    #[ORM\Column(name: 'decide_par', type: Types::STRING, length: 255, nullable: true)]
    private ?string $decidePar = null;

    public function __construct(
        #[ORM\Column(name: 'exercice_annee', type: Types::INTEGER)]
        private readonly int $exerciceAnnee,
        #[ORM\Column(name: 'cle', type: Types::STRING, length: 80)]
        private readonly string $cle,
    ) {
        $this->decideLe = new \DateTimeImmutable();
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getExerciceAnnee(): int
    {
        return $this->exerciceAnnee;
    }

    public function getCle(): string
    {
        return $this->cle;
    }

    public function getCodeSrot(): ?string
    {
        return $this->codeSrot;
    }

    public function getMotifHors(): ?string
    {
        return $this->motifHors;
    }

    public function getCommentaire(): string
    {
        return $this->commentaire;
    }

    public function getDecideLe(): \DateTimeImmutable
    {
        return $this->decideLe;
    }

    public function getDecidePar(): ?string
    {
        return $this->decidePar;
    }

    public function decider(?string $codeSrot, ?string $motifHors, string $commentaire, ?string $par): void
    {
        $this->codeSrot = $codeSrot;
        $this->motifHors = $codeSrot === null ? $motifHors : null;
        $this->commentaire = $commentaire;
        $this->decidePar = $par;
        $this->decideLe = new \DateTimeImmutable();
    }
}
