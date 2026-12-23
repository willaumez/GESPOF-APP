<?php

declare(strict_types=1);

namespace App\Module\ServiceOperationsFinancieres\Entite\Recette;

use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;

/**
 * Chaîne Appuis, avances et emprunts : une exécution par exercice. Calculer reporte dans la SROT les
 * lignes 83 à 89 de chaque mois ; clôturer fige les mois jusqu'à `moisCloture` : leurs opérations et
 * confirmations ne changent plus, et leur montant reste celui de l'instantané pris à la clôture.
 */
#[ORM\Entity]
#[ORM\Table(name: 'sof_appui_execution')]
#[ORM\UniqueConstraint(name: 'uniq_sof_appui_execution_exercice', columns: ['exercice_annee'])]
class ExecutionAppuiEmprunt
{
    #[ORM\Id]
    #[ORM\GeneratedValue(strategy: 'IDENTITY')]
    #[ORM\Column(name: 'id', type: Types::INTEGER)]
    private ?int $id = null;

    /** Dernier mois clôturé (0 : aucun). */
    #[ORM\Column(name: 'mois_cloture', type: Types::INTEGER, options: ['default' => 0])]
    private int $moisCloture = 0;

    #[ORM\Column(name: 'calcule_le', type: Types::DATETIME_IMMUTABLE, nullable: true)]
    private ?\DateTimeImmutable $calculeLe = null;

    #[ORM\Column(name: 'calcule_par', type: Types::STRING, length: 255, nullable: true)]
    private ?string $calculePar = null;

    /** Reprise des saisies « Dépenses manuelles » faite (une seule fois par exercice). */
    #[ORM\Column(name: 'reprise_le', type: Types::DATETIME_IMMUTABLE, nullable: true)]
    private ?\DateTimeImmutable $repriseLe = null;

    #[ORM\Column(name: 'cloture_le', type: Types::DATETIME_IMMUTABLE, nullable: true)]
    private ?\DateTimeImmutable $clotureLe = null;

    #[ORM\Column(name: 'cloture_par', type: Types::STRING, length: 255, nullable: true)]
    private ?string $cloturePar = null;

    /**
     * Montants du dernier calcul, par ligne du référentiel et par mois (« id » → « mois » → montant).
     * Ceux des mois clôturés ne sont plus recalculés.
     *
     * @var array<string, array<string, string>>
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

    public function getCalculeLe(): ?\DateTimeImmutable
    {
        return $this->calculeLe;
    }

    public function getCalculePar(): ?string
    {
        return $this->calculePar;
    }

    public function getRepriseLe(): ?\DateTimeImmutable
    {
        return $this->repriseLe;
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
     * @return array<string, array<string, string>>
     */
    public function getInstantane(): array
    {
        return $this->instantane;
    }

    /**
     * @param array<string, array<string, string>> $instantane
     */
    public function marquerCalculee(array $instantane, ?string $par, \DateTimeImmutable $le): void
    {
        $this->instantane = $instantane;
        $this->calculePar = $par;
        $this->calculeLe = $le;
    }

    public function marquerReprise(\DateTimeImmutable $le): void
    {
        $this->repriseLe = $le;
    }

    public function cloturer(int $mois, ?string $par, \DateTimeImmutable $le): void
    {
        $this->moisCloture = $mois;
        $this->cloturePar = $par;
        $this->clotureLe = $le;
    }
}
