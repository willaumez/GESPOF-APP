<?php

declare(strict_types=1);

namespace App\Module\ServiceOperationsFinancieres\Entite\Recette;

use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;

/**
 * Ligne extraite pour une exécution de la chaîne douanes. Aucune n'est supprimée : elle est
 * retenue ou écartée (motif). Deux natures :
 *  - Hors RUSID : une opération IG (clé c_pca|d_cpta|n_regl|n_lig_r) ;
 *  - RUSID : un montant par mois, poste comptable et compte (vue MCPT).
 *
 * Données Oracle rafraîchies à chaque relance (clé stable `cle`) ; corrections de l'agent
 * (date d'encaissement retenue, écart) conservées. Le mois d'une ligne est celui de sa date
 * d'encaissement retenue, sinon de sa date comptable.
 *
 * Écrite et lue en masse par TraitementDouaneRepository (DBAL) ; l'entité décrit la table.
 */
#[ORM\Entity]
#[ORM\Table(name: 'sof_douane_operation')]
#[ORM\UniqueConstraint(name: 'uniq_sof_douane_operation_cle', columns: ['execution_id', 'cle'])]
#[ORM\Index(name: 'idx_sof_douane_operation_statut', columns: ['execution_id', 'statut'])]
#[ORM\Index(name: 'idx_sof_douane_operation_compte', columns: ['compte'])]
class OperationDouane
{
    public const RETENUE = 'RETENUE';
    public const ECARTEE = 'ECARTEE';

    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column(name: 'id', type: Types::INTEGER)]
    private ?int $id = null;

    #[ORM\ManyToOne(targetEntity: ExecutionDouane::class)]
    #[ORM\JoinColumn(name: 'execution_id', referencedColumnName: 'id', nullable: false, onDelete: 'CASCADE')]
    private ExecutionDouane $execution;

    #[ORM\Column(name: 'cle', type: Types::STRING, length: 96)]
    private string $cle;

    /** HORS_RUSID ou RUSID : nature du type du compte à l'extraction. */
    #[ORM\Column(name: 'nature', type: Types::STRING, length: 16)]
    private string $nature;

    #[ORM\Column(name: 'compte', type: Types::STRING, length: 40)]
    private string $compte;

    #[ORM\Column(name: 'd_cpta', type: Types::DATE_IMMUTABLE)]
    private \DateTimeImmutable $dCpta;

    /** Poste comptable (C_PCA de l'opération, C_PC du RUSID). */
    #[ORM\Column(name: 'poste', type: Types::STRING, length: 16, nullable: true)]
    private ?string $poste = null;

    #[ORM\Column(name: 'n_regl', type: Types::STRING, length: 32, nullable: true)]
    private ?string $nRegl = null;

    #[ORM\Column(name: 'n_op', type: Types::STRING, length: 32, nullable: true)]
    private ?string $nOp = null;

    /** Nature de recette Oracle (C_NAT), pour information. */
    #[ORM\Column(name: 'c_nat', type: Types::STRING, length: 16, nullable: true)]
    private ?string $cNat = null;

    #[ORM\Column(name: 'matricule', type: Types::STRING, length: 64, nullable: true)]
    private ?string $matricule = null;

    /** Tiers (Hors RUSID) ou libellé du poste comptable (RUSID). */
    #[ORM\Column(name: 'libelle', type: Types::STRING, length: 255, nullable: true)]
    private ?string $libelle = null;

    /** N (numéraire) ou B (bancaire) ; vide pour le RUSID. */
    #[ORM\Column(name: 'disponibilite', type: Types::STRING, length: 1, nullable: true)]
    private ?string $disponibilite = null;

    /** Lignes Oracle agrégées (RUSID) ; 1 pour une opération. */
    #[ORM\Column(name: 'nb_lignes', type: Types::INTEGER, options: ['default' => 1])]
    private int $nbLignes = 1;

    #[ORM\Column(name: 'montant', type: Types::DECIMAL, precision: 20, scale: 2)]
    private string $montant = '0.00';

    #[ORM\Column(name: 'statut', type: Types::STRING, length: 16, options: ['default' => self::RETENUE])]
    private string $statut = self::RETENUE;

    /** Correction : date d'encaissement retenue (recette comptabilisée sur une autre période). */
    #[ORM\Column(name: 'date_encaissement', type: Types::DATE_IMMUTABLE, nullable: true)]
    private ?\DateTimeImmutable $dateEncaissement = null;

    #[ORM\Column(name: 'motif', type: Types::STRING, length: 500, nullable: true)]
    private ?string $motif = null;

    #[ORM\Column(name: 'decide_par', type: Types::STRING, length: 255, nullable: true)]
    private ?string $decidePar = null;

    #[ORM\Column(name: 'decide_le', type: Types::DATETIME_IMMUTABLE, nullable: true)]
    private ?\DateTimeImmutable $decideLe = null;

    public function __construct(ExecutionDouane $execution, string $cle, string $nature, string $compte, \DateTimeImmutable $dCpta)
    {
        $this->execution = $execution;
        $this->cle = $cle;
        $this->nature = $nature;
        $this->compte = $compte;
        $this->dCpta = $dCpta;
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getExecution(): ExecutionDouane
    {
        return $this->execution;
    }

    public function getCle(): string
    {
        return $this->cle;
    }

    public function getNature(): string
    {
        return $this->nature;
    }

    public function getCompte(): string
    {
        return $this->compte;
    }

    public function getDCpta(): \DateTimeImmutable
    {
        return $this->dCpta;
    }

    public function getPoste(): ?string
    {
        return $this->poste;
    }

    public function getNRegl(): ?string
    {
        return $this->nRegl;
    }

    public function getNOp(): ?string
    {
        return $this->nOp;
    }

    public function getCNat(): ?string
    {
        return $this->cNat;
    }

    public function getMatricule(): ?string
    {
        return $this->matricule;
    }

    public function getLibelle(): ?string
    {
        return $this->libelle;
    }

    public function getDisponibilite(): ?string
    {
        return $this->disponibilite;
    }

    public function getNbLignes(): int
    {
        return $this->nbLignes;
    }

    public function getMontant(): string
    {
        return $this->montant;
    }

    public function getStatut(): string
    {
        return $this->statut;
    }

    public function getDateEncaissement(): ?\DateTimeImmutable
    {
        return $this->dateEncaissement;
    }

    public function getMotif(): ?string
    {
        return $this->motif;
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
