<?php

declare(strict_types=1);

namespace App\Module\ServiceOperationsFinancieres\Entite\Referentiel;

use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;

/**
 * Ligne SROT d'un crédit délégué selon son exercice (courant → AI, arriéré → D1) : seules les
 * disponibilités retenues (numéraire, bancaire) y vont ; les autres sont hors SROT avec le motif.
 */
#[ORM\Entity]
#[ORM\Table(name: 'sof_cdel_regle_ligne')]
#[ORM\UniqueConstraint(name: 'uniq_sof_cdel_regle_ligne_exercice', columns: ['exercice'])]
class RegleLigneCreditDelegue
{
    public const COURANT = 'COURANT';
    public const ARRIERE = 'ARRIERE';

    /** @var array<string, string> code → libellé */
    public const EXERCICES = [
        self::COURANT => 'Courant',
        self::ARRIERE => 'Arriéré',
    ];

    /** @var array<string, string> disponibilité IG (C_NOP) → libellé */
    public const DISPONIBILITES = [
        'N' => 'Numéraire',
        'B' => 'Bancaire',
        'R' => 'Opération d’ordre',
    ];

    #[ORM\Id]
    #[ORM\GeneratedValue(strategy: 'IDENTITY')]
    #[ORM\Column(name: 'id', type: Types::INTEGER)]
    private ?int $id = null;

    /** @var list<string> disponibilités retenues (N, B…) */
    #[ORM\Column(name: 'disponibilites', type: Types::JSON, options: ['jsonb' => true])]
    private array $disponibilites = [];

    public function __construct(
        #[ORM\Column(name: 'exercice', type: Types::STRING, length: 8)]
        private string $exercice,
        #[ORM\Column(name: 'code_srot', type: Types::STRING, length: 10)]
        private string $codeSrot,
        /** Motif des règlements dont la disponibilité n'est pas retenue. */
        #[ORM\Column(name: 'motif_hors', type: Types::STRING, length: 80)]
        private string $motifHors,
    ) {
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getExercice(): string
    {
        return $this->exercice;
    }

    public function getCodeSrot(): string
    {
        return $this->codeSrot;
    }

    public function setCodeSrot(string $codeSrot): self
    {
        $this->codeSrot = $codeSrot;

        return $this;
    }

    /**
     * @return list<string>
     */
    public function getDisponibilites(): array
    {
        return array_values(array_map('strval', $this->disponibilites));
    }

    /**
     * @param list<string> $disponibilites
     */
    public function setDisponibilites(array $disponibilites): self
    {
        $this->disponibilites = array_values($disponibilites);

        return $this;
    }

    public function getMotifHors(): string
    {
        return $this->motifHors;
    }

    public function setMotifHors(string $motif): self
    {
        $this->motifHors = $motif;

        return $this;
    }
}
