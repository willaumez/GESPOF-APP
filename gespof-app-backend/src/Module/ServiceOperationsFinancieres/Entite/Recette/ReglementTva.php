<?php

declare(strict_types=1);

namespace App\Module\ServiceOperationsFinancieres\Entite\Recette;

use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;

/**
 * Règlement IG (dépense en numéraire ou bancaire) d'un compte de remboursement de TVA.
 * `admis` : correspond à une ligne active du référentiel, donc proposé à l'appariement ; sinon il est
 * seulement signalé (règlement sans nature).
 */
#[ORM\Entity]
#[ORM\Table(name: 'sof_tva_reglement_ig')]
#[ORM\UniqueConstraint(name: 'uniq_sof_tva_reglement_ig_cle', columns: ['execution_id', 'cle'])]
class ReglementTva
{
    #[ORM\Id]
    #[ORM\GeneratedValue(strategy: 'IDENTITY')]
    #[ORM\Column(name: 'id', type: Types::INTEGER)]
    private ?int $id = null;

    #[ORM\ManyToOne(targetEntity: ExecutionTva::class)]
    #[ORM\JoinColumn(name: 'execution_id', referencedColumnName: 'id', nullable: false, onDelete: 'CASCADE')]
    private ExecutionTva $execution;

    /** Clé stable : c_pca|d_cpta|n_regl|n_lig_r. */
    #[ORM\Column(name: 'cle', type: Types::STRING, length: 64)]
    private string $cle;

    #[ORM\Column(name: 'poste', type: Types::STRING, length: 8)]
    private string $poste;

    #[ORM\Column(name: 'd_cpta', type: Types::DATE_IMMUTABLE)]
    private \DateTimeImmutable $dCpta;

    #[ORM\Column(name: 'n_regl', type: Types::STRING, length: 16)]
    private string $nRegl;

    #[ORM\Column(name: 'n_lig', type: Types::STRING, length: 8)]
    private string $nLig;

    #[ORM\Column(name: 'n_op', type: Types::STRING, length: 16, nullable: true)]
    private ?string $nOp = null;

    #[ORM\Column(name: 'matricule', type: Types::STRING, length: 16, nullable: true)]
    private ?string $matricule = null;

    #[ORM\Column(name: 'tiers', type: Types::STRING, length: 255, nullable: true)]
    private ?string $tiers = null;

    #[ORM\Column(name: 'compte', type: Types::STRING, length: 10)]
    private string $compte;

    #[ORM\Column(name: 'table_nature', type: Types::STRING, length: 4, nullable: true)]
    private ?string $tableNature = null;

    #[ORM\Column(name: 'nature', type: Types::STRING, length: 4, nullable: true)]
    private ?string $nature = null;

    #[ORM\Column(name: 'montant', type: Types::DECIMAL, precision: 20, scale: 2)]
    private string $montant;

    #[ORM\Column(name: 'disponibilite', type: Types::STRING, length: 2, nullable: true)]
    private ?string $disponibilite = null;

    #[ORM\Column(name: 'mode_reglement', type: Types::STRING, length: 8, nullable: true)]
    private ?string $modeReglement = null;

    #[ORM\Column(name: 'admis', type: Types::BOOLEAN, options: ['default' => true])]
    private bool $admis = true;
}
