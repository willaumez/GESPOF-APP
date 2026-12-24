<?php

declare(strict_types=1);

namespace App\Module\ServiceOperationsFinancieres\Entite\Recette;

use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;

/**
 * Chaîne des retenues pension et CNAMGS : une exécution par exercice. Lire la source relit les mois
 * non clôturés jusqu'à la date de fin de la topbar ; clôturer fige les mois jusqu'à `moisCloture` :
 * ils ne sont plus ni relus, ni recalculés, ni ajustés.
 */
#[ORM\Entity]
#[ORM\Table(name: 'sof_retenue_execution')]
#[ORM\UniqueConstraint(name: 'uniq_sof_retenue_execution_exercice', columns: ['exercice_annee'])]
class ExecutionRetenue
{
    #[ORM\Id]
    #[ORM\GeneratedValue(strategy: 'IDENTITY')]
    #[ORM\Column(name: 'id', type: Types::INTEGER)]
    private ?int $id = null;

    /** Dernier jour lu (AAAA-MM-JJ). */
    #[ORM\Column(name: 'lu_jusquau', type: Types::DATE_IMMUTABLE, nullable: true)]
    private ?\DateTimeImmutable $luJusquau = null;

    /** Dernier mois clôturé (0 : aucun). */
    #[ORM\Column(name: 'mois_cloture', type: Types::INTEGER, options: ['default' => 0])]
    private int $moisCloture = 0;

    #[ORM\Column(name: 'extrait_le', type: Types::DATETIME_IMMUTABLE, nullable: true)]
    private ?\DateTimeImmutable $extraitLe = null;

    #[ORM\Column(name: 'extrait_par', type: Types::STRING, length: 255, nullable: true)]
    private ?string $extraitPar = null;

    /** Référentiel et paramètres du dernier calcul : s'ils changent, il faut recalculer. */
    #[ORM\Column(name: 'empreinte', type: Types::STRING, length: 32, nullable: true)]
    private ?string $empreinte = null;

    /** Reprise des saisies « Dépenses manuelles » faite (une seule fois par exercice). */
    #[ORM\Column(name: 'reprise_le', type: Types::DATETIME_IMMUTABLE, nullable: true)]
    private ?\DateTimeImmutable $repriseLe = null;

    #[ORM\Column(name: 'cloture_le', type: Types::DATETIME_IMMUTABLE, nullable: true)]
    private ?\DateTimeImmutable $clotureLe = null;

    #[ORM\Column(name: 'cloture_par', type: Types::STRING, length: 255, nullable: true)]
    private ?string $cloturePar = null;

    public function __construct(
        #[ORM\Column(name: 'exercice_annee', type: Types::INTEGER)]
        private readonly int $exerciceAnnee,
        /** Source de la dernière lecture : fiche de compte importée, ou Oracle (IG). */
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

    public function getLuJusquau(): ?\DateTimeImmutable
    {
        return $this->luJusquau;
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

    public function marquerLue(string $source, \DateTimeImmutable $jusquau, ?string $par, \DateTimeImmutable $le): static
    {
        $this->source = $source;
        $this->luJusquau = $jusquau;
        $this->extraitPar = $par;
        $this->extraitLe = $le;

        return $this;
    }

    public function marquerCalculee(string $empreinte): static
    {
        $this->empreinte = $empreinte;

        return $this;
    }

    public function marquerReprise(\DateTimeImmutable $le): static
    {
        $this->repriseLe = $le;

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
