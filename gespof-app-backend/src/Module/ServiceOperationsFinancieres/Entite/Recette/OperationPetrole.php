<?php

declare(strict_types=1);

namespace App\Module\ServiceOperationsFinancieres\Entite\Recette;

use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;

/**
 * Opération IG extraite pour une exécution de la chaîne pétrole. Aucune n'est supprimée :
 * chacune porte un statut (retenue, à qualifier, écartée…) et, le cas échéant, son motif.
 *
 * Trois groupes de colonnes :
 *  - données Oracle (rafraîchies à chaque relance, clé stable `cle`) ;
 *  - codage automatique (type, société, statut, proposition OP BEAC, doublon), recalculé ;
 *  - décisions de l'agent (qualification, écart, doublon annulé, exceptionnelle), conservées.
 *
 * Écrite et lue en masse par TraitementPetroleRepository (DBAL) ; l'entité décrit la table.
 */
#[ORM\Entity]
#[ORM\Table(name: 'sof_petrole_operation')]
#[ORM\UniqueConstraint(name: 'uniq_sof_petrole_operation_cle', columns: ['execution_id', 'cle'])]
#[ORM\Index(name: 'idx_sof_petrole_operation_statut', columns: ['execution_id', 'statut'])]
#[ORM\Index(name: 'idx_sof_petrole_operation_compte', columns: ['execution_id', 'compte', 'nature'])]
class OperationPetrole
{
    public const RETENUE = 'RETENUE';
    public const A_QUALIFIER = 'A_QUALIFIER';
    public const QUALIFIEE = 'QUALIFIEE';
    public const HORS_COUPLE = 'HORS_COUPLE';
    public const ECARTEE_NON_PETROLIERE = 'ECARTEE_NON_PETROLIERE';
    public const ECARTEE_NON_QUALIFIEE = 'ECARTEE_NON_QUALIFIEE';
    public const ECARTEE_DOUBLON = 'ECARTEE_DOUBLON';
    public const ECARTEE_MOTIF = 'ECARTEE_MOTIF';

    /** Décision de l'agent. */
    public const DECISION_VALIDEE = 'VALIDEE';
    public const DECISION_ECARTEE = 'ECARTEE';

    /** Nature de la preuve d'une qualification. */
    public const PREUVE_OP_BEAC = 'OP_BEAC';
    public const PREUVE_BGFI = 'BGFI';

    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column(name: 'id', type: Types::INTEGER)]
    private ?int $id = null;

    #[ORM\ManyToOne(targetEntity: ExecutionPetrole::class)]
    #[ORM\JoinColumn(name: 'execution_id', referencedColumnName: 'id', nullable: false, onDelete: 'CASCADE')]
    private ExecutionPetrole $execution;

    /** Clé stable Oracle : c_pca|d_cpta|n_regl|n_lig_r (ligne de règlement GTR.LREG). */
    #[ORM\Column(name: 'cle', type: Types::STRING, length: 96)]
    private string $cle;

    #[ORM\Column(name: 'd_cpta', type: Types::DATE_IMMUTABLE, nullable: true)]
    private ?\DateTimeImmutable $dCpta = null;

    #[ORM\Column(name: 'n_regl', type: Types::STRING, length: 32, nullable: true)]
    private ?string $nRegl = null;

    #[ORM\Column(name: 'n_op', type: Types::STRING, length: 32, nullable: true)]
    private ?string $nOp = null;

    #[ORM\Column(name: 'compte', type: Types::STRING, length: 40)]
    private string $compte;

    #[ORM\Column(name: 'nature', type: Types::STRING, length: 16, nullable: true)]
    private ?string $nature = null;

    /** Matricule tiers Oracle (N_MATTIR) tel qu'extrait. */
    #[ORM\Column(name: 'matricule', type: Types::STRING, length: 64, nullable: true)]
    private ?string $matricule = null;

    #[ORM\Column(name: 'tiers', type: Types::STRING, length: 255, nullable: true)]
    private ?string $tiers = null;

    #[ORM\Column(name: 'montant', type: Types::DECIMAL, precision: 20, scale: 2)]
    private string $montant = '0.00';

    /** N (numéraire) ou B (bancaire). */
    #[ORM\Column(name: 'disponibilite', type: Types::STRING, length: 1, nullable: true)]
    private ?string $disponibilite = null;

    /** Type effectif : type du couple, ou type décidé pour un transfert qualifié. */
    #[ORM\Column(name: 'type_code', type: Types::STRING, length: 32, nullable: true)]
    private ?string $typeCode = null;

    /** Société pétrolière retenue (société principale si la société est rattachée). */
    #[ORM\Column(name: 'societe_matricule', type: Types::STRING, length: 32, nullable: true)]
    private ?string $societeMatricule = null;

    #[ORM\Column(name: 'statut', type: Types::STRING, length: 32)]
    private string $statut = self::RETENUE;

    #[ORM\Column(name: 'type_propose', type: Types::STRING, length: 32, nullable: true)]
    private ?string $typePropose = null;

    /** Clé du paiement OP BEAC rapproché (proposition ou preuve). */
    #[ORM\Column(name: 'beac_cle', type: Types::STRING, length: 64, nullable: true)]
    private ?string $beacCle = null;

    #[ORM\Column(name: 'score', type: Types::SMALLINT, nullable: true)]
    private ?int $score = null;

    #[ORM\ManyToOne(targetEntity: self::class)]
    #[ORM\JoinColumn(name: 'doublon_de_id', referencedColumnName: 'id', nullable: true, onDelete: 'SET NULL')]
    private ?self $doublonDe = null;

    #[ORM\Column(name: 'decision', type: Types::STRING, length: 16, nullable: true)]
    private ?string $decision = null;

    #[ORM\Column(name: 'type_decide', type: Types::STRING, length: 32, nullable: true)]
    private ?string $typeDecide = null;

    #[ORM\Column(name: 'preuve', type: Types::STRING, length: 255, nullable: true)]
    private ?string $preuve = null;

    #[ORM\Column(name: 'preuve_type', type: Types::STRING, length: 16, nullable: true)]
    private ?string $preuveType = null;

    #[ORM\Column(name: 'motif', type: Types::STRING, length: 500, nullable: true)]
    private ?string $motif = null;

    #[ORM\Column(name: 'doublon_annule', type: Types::BOOLEAN, options: ['default' => false])]
    private bool $doublonAnnule = false;

    #[ORM\Column(name: 'exceptionnelle', type: Types::BOOLEAN, options: ['default' => false])]
    private bool $exceptionnelle = false;

    #[ORM\Column(name: 'decide_par', type: Types::STRING, length: 255, nullable: true)]
    private ?string $decidePar = null;

    #[ORM\Column(name: 'decide_le', type: Types::DATETIME_IMMUTABLE, nullable: true)]
    private ?\DateTimeImmutable $decideLe = null;

    public function __construct(ExecutionPetrole $execution, string $cle, string $compte)
    {
        $this->execution = $execution;
        $this->cle = $cle;
        $this->compte = $compte;
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getExecution(): ExecutionPetrole
    {
        return $this->execution;
    }

    public function getCle(): string
    {
        return $this->cle;
    }

    public function getCompte(): string
    {
        return $this->compte;
    }

    public function getNature(): ?string
    {
        return $this->nature;
    }

    public function getMontant(): string
    {
        return $this->montant;
    }

    public function getStatut(): string
    {
        return $this->statut;
    }

    public function getTypeCode(): ?string
    {
        return $this->typeCode;
    }

    public function getSocieteMatricule(): ?string
    {
        return $this->societeMatricule;
    }

    public function getDecision(): ?string
    {
        return $this->decision;
    }

    public function getDoublonDe(): ?self
    {
        return $this->doublonDe;
    }

    public function getDCpta(): ?\DateTimeImmutable
    {
        return $this->dCpta;
    }

    public function getNRegl(): ?string
    {
        return $this->nRegl;
    }

    public function getNOp(): ?string
    {
        return $this->nOp;
    }

    public function getMatricule(): ?string
    {
        return $this->matricule;
    }

    public function getTiers(): ?string
    {
        return $this->tiers;
    }

    public function getDisponibilite(): ?string
    {
        return $this->disponibilite;
    }

    public function getTypePropose(): ?string
    {
        return $this->typePropose;
    }

    public function getBeacCle(): ?string
    {
        return $this->beacCle;
    }

    public function getScore(): ?int
    {
        return $this->score;
    }

    public function getTypeDecide(): ?string
    {
        return $this->typeDecide;
    }

    public function getPreuve(): ?string
    {
        return $this->preuve;
    }

    public function getPreuveType(): ?string
    {
        return $this->preuveType;
    }

    public function getMotif(): ?string
    {
        return $this->motif;
    }

    public function isDoublonAnnule(): bool
    {
        return $this->doublonAnnule;
    }

    public function isExceptionnelle(): bool
    {
        return $this->exceptionnelle;
    }

    public function getDecidePar(): ?string
    {
        return $this->decidePar;
    }

    public function getDecideLe(): ?\DateTimeImmutable
    {
        return $this->decideLe;
    }
}
