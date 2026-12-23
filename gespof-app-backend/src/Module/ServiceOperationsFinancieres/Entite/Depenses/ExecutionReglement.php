<?php

declare(strict_types=1);

namespace App\Module\ServiceOperationsFinancieres\Entite\Depenses;

use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;

/**
 * Chaîne « Règlements sur ordonnances » : une exécution par exercice. Chaque calcul d'un mois garde
 * dans l'instantané le lot utilisé, les totaux et les écarts du report SROT. Clôturer fige les mois
 * jusqu'à `moisCloture` : ils ne se recalculent plus et leurs décisions ne changent plus.
 */
#[ORM\Entity]
#[ORM\Table(name: 'sof_reglement_execution')]
#[ORM\UniqueConstraint(name: 'uniq_sof_reglement_execution_exercice', columns: ['exercice_annee'])]
class ExecutionReglement
{
    #[ORM\Id]
    #[ORM\GeneratedValue(strategy: 'IDENTITY')]
    #[ORM\Column(name: 'id', type: Types::INTEGER)]
    private ?int $id = null;

    /** Dernier mois clôturé (0 : aucun). */
    #[ORM\Column(name: 'mois_cloture', type: Types::INTEGER, options: ['default' => 0])]
    private int $moisCloture = 0;

    #[ORM\Column(name: 'cloture_le', type: Types::DATETIME_IMMUTABLE, nullable: true)]
    private ?\DateTimeImmutable $clotureLe = null;

    #[ORM\Column(name: 'cloture_par', type: Types::STRING, length: 255, nullable: true)]
    private ?string $cloturePar = null;

    /**
     * Dernier calcul de chaque mois (« mois » → calculé le, par, lot, totaux, écarts du report).
     *
     * @var array<string, array<string, mixed>>
     */
    #[ORM\Column(name: 'instantane', type: Types::JSON, options: ['default' => '{}'])]
    private array $instantane = [];

    public function __construct(
        #[ORM\Column(name: 'exercice_annee', type: Types::INTEGER)]
        private readonly int $exerciceAnnee,
    ) {
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getExerciceAnnee(): int
    {
        return $this->exerciceAnnee;
    }

    public function getMoisCloture(): int
    {
        return $this->moisCloture;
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
     * @return array<string, mixed>|null
     */
    public function calculDuMois(int $mois): ?array
    {
        $calcul = $this->instantane[(string) $mois] ?? null;

        return is_array($calcul) ? $calcul : null;
    }

    /**
     * @return list<int> mois calculés, dans l'ordre
     */
    public function moisCalcules(): array
    {
        $mois = array_map('intval', array_keys($this->instantane));
        sort($mois);

        return $mois;
    }

    /**
     * @param array<string, mixed> $calcul
     */
    public function enregistrerCalcul(int $mois, array $calcul): void
    {
        $instantane = $this->instantane;
        $instantane[(string) $mois] = $calcul;
        ksort($instantane, SORT_NUMERIC);
        $this->instantane = $instantane;
    }

    public function cloturer(int $mois, ?string $par, \DateTimeImmutable $le): void
    {
        $this->moisCloture = $mois;
        $this->cloturePar = $par;
        $this->clotureLe = $le;
    }
}
