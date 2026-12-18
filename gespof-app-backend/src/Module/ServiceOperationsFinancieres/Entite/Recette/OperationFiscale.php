<?php

declare(strict_types=1);

namespace App\Module\ServiceOperationsFinancieres\Entite\Recette;

use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;

/**
 * Opération IG extraite pour une exécution de la chaîne des recettes fiscales. Aucune n'est
 * supprimée : chacune porte un statut (retenue ou écartée, avec sa raison).
 *
 * Trois groupes de colonnes :
 *  - données Oracle (rafraîchies à chaque relance, clé stable `cle`) ;
 *  - résultat du calcul (statut, prise en charge appariée, code RF, ligne SROT…), recalculé ;
 *  - décisions de l'agent (écart, prise en charge choisie), conservées.
 *
 * Écrite et lue en masse par TraitementFiscalRepository (DBAL) ; l'entité décrit la table.
 */
#[ORM\Entity]
#[ORM\Table(name: 'sof_fiscal_operation')]
#[ORM\UniqueConstraint(name: 'uniq_sof_fiscal_operation_cle', columns: ['execution_id', 'cle'])]
#[ORM\Index(name: 'idx_sof_fiscal_operation_statut', columns: ['execution_id', 'statut'])]
#[ORM\Index(name: 'idx_sof_fiscal_operation_compte', columns: ['compte'])]
#[ORM\Index(name: 'idx_sof_fiscal_operation_matricule', columns: ['matricule', 'montant'])]
#[ORM\Index(name: 'idx_sof_fiscal_operation_pec_choisie', columns: ['pec_choisie'])]
class OperationFiscale
{
    public const RETENUE = 'RETENUE';
    public const ECARTEE_PETROLE = 'ECARTEE_PETROLE';
    public const ECARTEE_SANS_NATURE = 'ECARTEE_SANS_NATURE';
    public const ECARTEE_CONTROLE = 'ECARTEE_CONTROLE';
    public const ECARTEE_PEC_TRANSFERT = 'ECARTEE_PEC_TRANSFERT';
    public const ECARTEE_MOTIF = 'ECARTEE_MOTIF';

    /** Retenue dans les recettes à répartir : transfert sans prise en charge. */
    public const ANOMALIE_SANS_PEC = 'SANS_PEC';
    /** Retenue dans les recettes à répartir : table × nature absente (ou inactive) du référentiel. */
    public const ANOMALIE_NATURE_INCONNUE = 'NATURE_INCONNUE';
    /** Retenue sans ligne SROT : nature pétrolière restée dans les impôts. */
    public const ANOMALIE_NATURE_PETROLIERE = 'NATURE_PETROLIERE';

    public const DECISION_ECARTEE = 'ECARTEE';

    /** Valeur de `pec_choisie` : l'agent a défait l'appariement, ne pas en chercher un autre. */
    public const PEC_AUCUNE = 'AUCUNE';

    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column(name: 'id', type: Types::INTEGER)]
    private ?int $id = null;

    #[ORM\ManyToOne(targetEntity: ExecutionFiscale::class)]
    #[ORM\JoinColumn(name: 'execution_id', referencedColumnName: 'id', nullable: false, onDelete: 'CASCADE')]
    private ExecutionFiscale $execution;

    /** Clé stable : c_pca|d_cpta|n_regl|n_lig_r. */
    #[ORM\Column(name: 'cle', type: Types::STRING, length: 96)]
    private string $cle;

    #[ORM\Column(name: 'c_pca', type: Types::STRING, length: 16)]
    private string $poste;

    #[ORM\Column(name: 'd_cpta', type: Types::DATE_IMMUTABLE)]
    private \DateTimeImmutable $dCpta;

    #[ORM\Column(name: 'n_regl', type: Types::STRING, length: 32)]
    private string $nRegl;

    #[ORM\Column(name: 'n_lig_r', type: Types::STRING, length: 16)]
    private string $nLigR;

    #[ORM\Column(name: 'matricule', type: Types::STRING, length: 64, nullable: true)]
    private ?string $matricule = null;

    #[ORM\Column(name: 'tiers', type: Types::STRING, length: 255, nullable: true)]
    private ?string $tiers = null;

    #[ORM\Column(name: 'compte', type: Types::STRING, length: 10)]
    private string $compte;

    /** Table de nature saisie dans Oracle (52, 22, 62…) : pour information, le calcul prend celle du groupe du compte. */
    #[ORM\Column(name: 'c_typnat', type: Types::STRING, length: 4, nullable: true)]
    private ?string $cTypnat = null;

    #[ORM\Column(name: 'nature', type: Types::STRING, length: 4, nullable: true)]
    private ?string $nature = null;

    #[ORM\Column(name: 'montant', type: Types::DECIMAL, precision: 20, scale: 2)]
    private string $montant;

    #[ORM\Column(name: 'disponibilite', type: Types::STRING, length: 4, nullable: true)]
    private ?string $disponibilite = null;

    #[ORM\Column(name: 'mode_reglement', type: Types::STRING, length: 8, nullable: true)]
    private ?string $modeReglement = null;

    // ---- calcul

    #[ORM\Column(name: 'statut', type: Types::STRING, length: 32, options: ['default' => self::RETENUE])]
    private string $statut = self::RETENUE;

    /** Prise en charge appariée à un transfert (au plus un transfert par prise en charge). */
    #[ORM\ManyToOne(targetEntity: self::class)]
    #[ORM\JoinColumn(name: 'pec_id', referencedColumnName: 'id', nullable: true, onDelete: 'SET NULL')]
    private ?self $pec = null;

    #[ORM\Column(name: 'table_retenue', type: Types::STRING, length: 2, nullable: true)]
    private ?string $tableRetenue = null;

    #[ORM\Column(name: 'nature_retenue', type: Types::STRING, length: 4, nullable: true)]
    private ?string $natureRetenue = null;

    #[ORM\Column(name: 'code_rf', type: Types::STRING, length: 8, nullable: true)]
    private ?string $codeRf = null;

    #[ORM\Column(name: 'ligne_srot', type: Types::STRING, length: 10, nullable: true)]
    private ?string $ligneSrot = null;

    #[ORM\Column(name: 'correspondance_validee', type: Types::BOOLEAN, options: ['default' => true])]
    private bool $correspondanceValidee = true;

    #[ORM\Column(name: 'controle_contentieux', type: Types::BOOLEAN, options: ['default' => false])]
    private bool $controleContentieux = false;

    #[ORM\Column(name: 'mode_recouvrement', type: Types::STRING, length: 16, nullable: true)]
    private ?string $modeRecouvrement = null;

    #[ORM\Column(name: 'anomalie', type: Types::STRING, length: 24, nullable: true)]
    private ?string $anomalie = null;

    // ---- décisions de l'agent

    #[ORM\Column(name: 'decision', type: Types::STRING, length: 16, nullable: true)]
    private ?string $decision = null;

    /** Clé de la prise en charge choisie, ou PEC_AUCUNE ; null : appariement automatique. */
    #[ORM\Column(name: 'pec_choisie', type: Types::STRING, length: 96, nullable: true)]
    private ?string $pecChoisie = null;

    #[ORM\Column(name: 'motif', type: Types::STRING, length: 500, nullable: true)]
    private ?string $motif = null;

    #[ORM\Column(name: 'decide_par', type: Types::STRING, length: 255, nullable: true)]
    private ?string $decidePar = null;

    #[ORM\Column(name: 'decide_le', type: Types::DATETIME_IMMUTABLE, nullable: true)]
    private ?\DateTimeImmutable $decideLe = null;

    public function getId(): ?int
    {
        return $this->id;
    }
}
