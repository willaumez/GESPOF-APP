<?php

declare(strict_types=1);

namespace App\Module\ServiceOperationsFinancieres\Entite\Referentiel;

use App\Module\ServiceOperationsFinancieres\Referentiels\Repository\ReferentielAvancesBudgetRepository;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;

/**
 * Natures à 2 chiffres d'une avance au budget (table ABCD du classeur) : ligne SROT selon l'exercice
 * de l'avance (ou hors SROT avec un motif) et titre budgétaire utilisé quand le titre de la nature
 * vaut 0. Une ligne sans nature décrit les règlements dont la nature est vide.
 */
#[ORM\Entity(repositoryClass: ReferentielAvancesBudgetRepository::class)]
#[ORM\Table(name: 'sof_avance_nature')]
class NatureAvance
{
    public const EXERCICE = 'EXERCICE';
    public const ANTERIEURE = 'ANTERIEURE';

    /** @var array<string, string> exercice de l'avance → libellé */
    public const EXERCICES = [
        self::EXERCICE => 'Avance de l’exercice',
        self::ANTERIEURE => 'Avance antérieure',
    ];

    #[ORM\Id]
    #[ORM\GeneratedValue(strategy: 'IDENTITY')]
    #[ORM\Column(name: 'id', type: Types::INTEGER)]
    private ?int $id = null;

    /** @var list<string> natures à 2 chiffres ; vide : règlements sans nature */
    #[ORM\Column(name: 'natures', type: Types::JSON, options: ['jsonb' => true])]
    private array $natures = [];

    #[ORM\Column(name: 'modifie_le', type: Types::DATETIME_IMMUTABLE)]
    private \DateTimeImmutable $modifieLe;

    /**
     * @param list<string> $natures
     */
    public function __construct(
        array $natures,
        #[ORM\Column(name: 'code_exercice', type: Types::STRING, length: 10, nullable: true)]
        private ?string $codeExercice,
        #[ORM\Column(name: 'motif_exercice', type: Types::STRING, length: 120, nullable: true)]
        private ?string $motifExercice,
        #[ORM\Column(name: 'code_anterieure', type: Types::STRING, length: 10, nullable: true)]
        private ?string $codeAnterieure,
        #[ORM\Column(name: 'motif_anterieure', type: Types::STRING, length: 120, nullable: true)]
        private ?string $motifAnterieure,
        #[ORM\Column(name: 'titre_budgetaire', type: Types::SMALLINT)]
        private int $titreBudgetaire,
        #[ORM\Column(name: 'ordre', type: Types::INTEGER)]
        private int $ordre,
        #[ORM\Column(name: 'actif', type: Types::BOOLEAN)]
        private bool $actif = true,
        #[ORM\Column(name: 'modifie_par', type: Types::STRING, length: 255, nullable: true)]
        private ?string $modifiePar = null,
    ) {
        $this->natures = array_values($natures);
        $this->modifieLe = new \DateTimeImmutable();
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    /**
     * @return list<string>
     */
    public function getNatures(): array
    {
        return array_values(array_map('strval', $this->natures));
    }

    public function estNatureVide(): bool
    {
        return $this->natures === [];
    }

    /** Ligne SROT de l'exercice d'avance donné (EXERCICE, ANTERIEURE), null si hors SROT. */
    public function code(string $exercice): ?string
    {
        return $exercice === self::EXERCICE ? $this->codeExercice : $this->codeAnterieure;
    }

    public function motif(string $exercice): ?string
    {
        return $exercice === self::EXERCICE ? $this->motifExercice : $this->motifAnterieure;
    }

    public function getTitreBudgetaire(): int
    {
        return $this->titreBudgetaire;
    }

    public function getOrdre(): int
    {
        return $this->ordre;
    }

    public function estActif(): bool
    {
        return $this->actif;
    }

    public function getModifiePar(): ?string
    {
        return $this->modifiePar;
    }

    public function getModifieLe(): \DateTimeImmutable
    {
        return $this->modifieLe;
    }

    /**
     * @param list<string> $natures
     */
    public function modifier(array $natures, ?string $codeExercice, ?string $motifExercice, ?string $codeAnterieure, ?string $motifAnterieure, int $titreBudgetaire, bool $actif, ?string $par): self
    {
        $this->natures = array_values($natures);
        $this->codeExercice = $codeExercice;
        $this->motifExercice = $motifExercice;
        $this->codeAnterieure = $codeAnterieure;
        $this->motifAnterieure = $motifAnterieure;
        $this->titreBudgetaire = $titreBudgetaire;
        $this->actif = $actif;
        $this->modifiePar = $par;
        $this->modifieLe = new \DateTimeImmutable();

        return $this;
    }
}
