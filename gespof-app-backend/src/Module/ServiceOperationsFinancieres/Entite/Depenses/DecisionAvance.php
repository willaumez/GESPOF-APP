<?php

declare(strict_types=1);

namespace App\Module\ServiceOperationsFinancieres\Entite\Depenses;

use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;

/**
 * Décision de l'agent sur une avance « à classer » ou sans nature : une ligne SROT, ou hors SROT avec un
 * motif, et un commentaire. Retrouvée à la relance par la clé du règlement.
 */
#[ORM\Entity]
#[ORM\Table(name: 'sof_avance_decision')]
#[ORM\UniqueConstraint(name: 'uniq_sof_avance_decision', columns: ['exercice_annee', 'cle'])]
class DecisionAvance
{
    #[ORM\Id]
    #[ORM\GeneratedValue(strategy: 'IDENTITY')]
    #[ORM\Column(name: 'id', type: Types::INTEGER)]
    private ?int $id = null;

    #[ORM\Column(name: 'code_srot', type: Types::STRING, length: 10, nullable: true)]
    private ?string $codeSrot = null;

    #[ORM\Column(name: 'motif_hors', type: Types::STRING, length: 120, nullable: true)]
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

    public function decider(?string $codeSrot, ?string $motifHors, string $commentaire, ?string $par): void
    {
        $this->codeSrot = $codeSrot;
        $this->motifHors = $codeSrot === null ? $motifHors : null;
        $this->commentaire = $commentaire;
        $this->decidePar = $par;
        $this->decideLe = new \DateTimeImmutable();
    }
}
