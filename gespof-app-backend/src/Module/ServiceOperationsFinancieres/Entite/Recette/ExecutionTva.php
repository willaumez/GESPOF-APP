<?php

declare(strict_types=1);

namespace App\Module\ServiceOperationsFinancieres\Entite\Recette;

use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;

/**
 * Chaîne des remboursements de TVA : une exécution par exercice, du 1er janvier à la date de
 * situation. Relancer avance cette date ; clôturer fige les mois jusqu'à `moisCloture`.
 *
 * `montantsClotures` garde les montants reportés des mois clôturés : si Oracle change ensuite, la
 * SROT ne bouge pas et l'écart est signalé.
 */
#[ORM\Entity]
#[ORM\Table(name: 'sof_tva_execution')]
#[ORM\UniqueConstraint(name: 'uniq_sof_tva_execution_exercice', columns: ['exercice_annee'])]
class ExecutionTva
{
    #[ORM\Id]
    #[ORM\GeneratedValue(strategy: 'IDENTITY')]
    #[ORM\Column(name: 'id', type: Types::INTEGER)]
    private ?int $id = null;

    /** Dernier mois clôturé (0 : aucun). */
    #[ORM\Column(name: 'mois_cloture', type: Types::INTEGER, options: ['default' => 0])]
    private int $moisCloture = 0;

    /** @var array<string, string> « ligne|mois|P ou H » → montant */
    #[ORM\Column(name: 'montants_clotures', type: Types::JSONB, options: ['default' => '{}'])]
    private array $montantsClotures = [];

    #[ORM\Column(name: 'extrait_le', type: Types::DATETIME_IMMUTABLE, nullable: true)]
    private ?\DateTimeImmutable $extraitLe = null;

    #[ORM\Column(name: 'extrait_par', type: Types::STRING, length: 255, nullable: true)]
    private ?string $extraitPar = null;

    #[ORM\Column(name: 'calcule_le', type: Types::DATETIME_IMMUTABLE, nullable: true)]
    private ?\DateTimeImmutable $calculeLe = null;

    /** Référentiel et liste des sociétés utilisés par le dernier calcul : s'ils changent, il faut recalculer. */
    #[ORM\Column(name: 'empreinte', type: Types::STRING, length: 32, nullable: true)]
    private ?string $empreinte = null;

    #[ORM\Column(name: 'cloture_le', type: Types::DATETIME_IMMUTABLE, nullable: true)]
    private ?\DateTimeImmutable $clotureLe = null;

    #[ORM\Column(name: 'cloture_par', type: Types::STRING, length: 255, nullable: true)]
    private ?string $cloturePar = null;

    public function __construct(
        #[ORM\Column(name: 'exercice_annee', type: Types::INTEGER)]
        private readonly int $exerciceAnnee,
        #[ORM\Column(name: 'date_situation', type: Types::DATE_IMMUTABLE)]
        private \DateTimeImmutable $dateSituation,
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

    public function getDateSituation(): \DateTimeImmutable
    {
        return $this->dateSituation;
    }

    public function getMoisCloture(): int
    {
        return $this->moisCloture;
    }

    /**
     * @return array<string, string>
     */
    public function getMontantsClotures(): array
    {
        return $this->montantsClotures;
    }

    public function getExtraitLe(): ?\DateTimeImmutable
    {
        return $this->extraitLe;
    }

    public function getExtraitPar(): ?string
    {
        return $this->extraitPar;
    }

    public function getCalculeLe(): ?\DateTimeImmutable
    {
        return $this->calculeLe;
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

    public function marquerExtraite(\DateTimeImmutable $situation, ?string $par, \DateTimeImmutable $le): static
    {
        $this->dateSituation = $situation;
        $this->extraitPar = $par;
        $this->extraitLe = $le;

        return $this;
    }

    public function marquerCalculee(string $empreinte, \DateTimeImmutable $le): static
    {
        $this->empreinte = $empreinte;
        $this->calculeLe = $le;

        return $this;
    }

    /**
     * @param array<string, string> $montants montants reportés de tous les mois clôturés
     */
    public function cloturer(int $mois, array $montants, ?string $par, \DateTimeImmutable $le): static
    {
        $this->moisCloture = $mois;
        $this->montantsClotures = $montants;
        $this->cloturePar = $par;
        $this->clotureLe = $le;

        return $this;
    }
}
