<?php

declare(strict_types=1);

namespace App\Module\ServiceOperationsFinancieres\Entite\Recette;

use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;

/**
 * Chaîne des correspondants (recettes et dépenses) : une exécution par exercice, lue mois par mois.
 * Relancer ne relit que les mois absents et le mois affiché ; clôturer fige les mois jusqu'à
 * `moisCloture` : ils ne sont plus ni relus, ni recalculés.
 */
#[ORM\Entity]
#[ORM\Table(name: 'sof_correspondant_execution')]
#[ORM\UniqueConstraint(name: 'uniq_sof_correspondant_execution_exercice', columns: ['exercice_annee'])]
class ExecutionCorrespondant
{
    public const ORACLE = 'ORACLE';
    public const DSI = 'DSI';

    #[ORM\Id]
    #[ORM\GeneratedValue(strategy: 'IDENTITY')]
    #[ORM\Column(name: 'id', type: Types::INTEGER)]
    private ?int $id = null;

    /** @var array<int|string, string> mois lu → dernier jour lu (AAAA-MM-JJ) */
    #[ORM\Column(name: 'mois_lus', type: Types::JSONB, options: ['default' => '{}'])]
    private array $moisLus = [];

    /** Dernier mois clôturé (0 : aucun). */
    #[ORM\Column(name: 'mois_cloture', type: Types::INTEGER, options: ['default' => 0])]
    private int $moisCloture = 0;

    #[ORM\Column(name: 'extrait_le', type: Types::DATETIME_IMMUTABLE, nullable: true)]
    private ?\DateTimeImmutable $extraitLe = null;

    #[ORM\Column(name: 'extrait_par', type: Types::STRING, length: 255, nullable: true)]
    private ?string $extraitPar = null;

    /** Référentiels utilisés par le dernier calcul : s'ils changent, il faut recalculer. */
    #[ORM\Column(name: 'empreinte', type: Types::STRING, length: 32, nullable: true)]
    private ?string $empreinte = null;

    #[ORM\Column(name: 'cloture_le', type: Types::DATETIME_IMMUTABLE, nullable: true)]
    private ?\DateTimeImmutable $clotureLe = null;

    #[ORM\Column(name: 'cloture_par', type: Types::STRING, length: 255, nullable: true)]
    private ?string $cloturePar = null;

    public function __construct(
        #[ORM\Column(name: 'exercice_annee', type: Types::INTEGER)]
        private readonly int $exerciceAnnee,
        /** Origine des montants : Oracle (IG) ou fichier DSI importé. */
        #[ORM\Column(name: 'source', type: Types::STRING, length: 8)]
        private string $source,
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

    public function getSource(): string
    {
        return $this->source;
    }

    /**
     * @return array<int|string, string>
     */
    public function getMoisLus(): array
    {
        return $this->moisLus;
    }

    /** Dernier jour lu d'un mois, ou null. */
    public function luJusquau(int $mois): ?string
    {
        return $this->moisLus[$mois] ?? null;
    }

    public function getMoisCloture(): int
    {
        return $this->moisCloture;
    }

    public function getExtraitLe(): ?\DateTimeImmutable
    {
        return $this->extraitLe;
    }

    public function getExtraitPar(): ?string
    {
        return $this->extraitPar;
    }

    public function getEmpreinte(): ?string
    {
        return $this->empreinte;
    }

    public function getClotureLe(): ?\DateTimeImmutable
    {
        return $this->clotureLe;
    }

    public function getCloturePar(): ?string
    {
        return $this->cloturePar;
    }

    /** Autre source : les mois non clôturés sont à relire. */
    public function changerSource(string $source): static
    {
        if ($source !== $this->source) {
            $this->source = $source;
            $this->moisLus = array_filter($this->moisLus, fn (int|string $m): bool => (int) $m <= $this->moisCloture, \ARRAY_FILTER_USE_KEY);
        }

        return $this;
    }

    public function marquerLu(int $mois, string $jusquau, ?string $par, \DateTimeImmutable $le): static
    {
        $lus = $this->moisLus;
        $lus[$mois] = $jusquau;
        ksort($lus);
        $this->moisLus = $lus;
        $this->extraitPar = $par;
        $this->extraitLe = $le;

        return $this;
    }

    public function marquerCalculee(string $empreinte): static
    {
        $this->empreinte = $empreinte;

        return $this;
    }

    public function cloturer(int $mois, ?string $par, \DateTimeImmutable $le): static
    {
        $this->moisCloture = $mois;
        $this->cloturePar = $par;
        $this->clotureLe = $le;

        return $this;
    }
}
