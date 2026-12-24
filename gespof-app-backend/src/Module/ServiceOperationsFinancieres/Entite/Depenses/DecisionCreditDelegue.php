<?php

declare(strict_types=1);

namespace App\Module\ServiceOperationsFinancieres\Entite\Depenses;

use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;

/**
 * Décision de l'agent sur un crédit délégué dont le n° d'AD n'est pas conforme : l'exercice du crédit
 * (courant ou arriéré). Retrouvée à la relance par la clé du règlement.
 */
#[ORM\Entity]
#[ORM\Table(name: 'sof_cdel_decision')]
#[ORM\UniqueConstraint(name: 'uniq_sof_cdel_decision', columns: ['exercice_annee', 'cle'])]
class DecisionCreditDelegue
{
    #[ORM\Id]
    #[ORM\GeneratedValue(strategy: 'IDENTITY')]
    #[ORM\Column(name: 'id', type: Types::INTEGER)]
    private ?int $id = null;

    /** COURANT ou ARRIERE. */
    #[ORM\Column(name: 'exercice', type: Types::STRING, length: 8)]
    private string $exercice = '';

    #[ORM\Column(name: 'commentaire', type: Types::STRING, length: 500, options: ['default' => ''])]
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

    public function getExercice(): string
    {
        return $this->exercice;
    }

    public function getCommentaire(): string
    {
        return $this->commentaire;
    }

    public function decider(string $exercice, string $commentaire, ?string $par): void
    {
        $this->exercice = $exercice;
        $this->commentaire = $commentaire;
        $this->decidePar = $par;
        $this->decideLe = new \DateTimeImmutable();
    }
}
