<?php

declare(strict_types=1);

namespace App\Module\ServiceOperationsFinancieres\Entite\Recette;

use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;

/**
 * Mandat de remboursement de TVA réglé dans DC (une ligne par règlement). Aucun n'est supprimé :
 * chacun est retenu, non retrouvé dans IG ou écarté.
 *
 * Données Oracle rafraîchies à chaque relance (clé stable `cle`), résultat du calcul réécrit ; les
 * décisions de l'agent sont dans {@see DecisionTva}. Écrit et lu par TraitementTvaRepository (DBAL).
 */
#[ORM\Entity]
#[ORM\Table(name: 'sof_tva_mandat')]
#[ORM\UniqueConstraint(name: 'uniq_sof_tva_mandat_cle', columns: ['execution_id', 'cle'])]
#[ORM\Index(name: 'idx_sof_tva_mandat_statut', columns: ['execution_id', 'statut'])]
#[ORM\Index(name: 'idx_sof_tva_mandat_reglement', columns: ['reglement_id'])]
class MandatTva
{
    public const RETENU = 'RETENU';
    public const NON_RETROUVE = 'NON_RETROUVE';
    public const ECARTE = 'ECARTE';

    public const COURANT = 'COURANT';
    public const ANTERIEUR = 'ANTERIEUR';

    /** Non retrouvé : réglé par un mode sans décaissement (compensation). */
    public const MOTIF_COMPENSATION = 'COMPENSATION';
    /** Non retrouvé : un règlement IG de même matricule et même montant existe, mais sans nature. */
    public const MOTIF_SANS_NATURE = 'SANS_NATURE';

    #[ORM\Id]
    #[ORM\GeneratedValue(strategy: 'IDENTITY')]
    #[ORM\Column(name: 'id', type: Types::INTEGER)]
    private ?int $id = null;

    #[ORM\ManyToOne(targetEntity: ExecutionTva::class)]
    #[ORM\JoinColumn(name: 'execution_id', referencedColumnName: 'id', nullable: false, onDelete: 'CASCADE')]
    private ExecutionTva $execution;

    /** Clé stable : n_emis|n_regl|dat_regl. */
    #[ORM\Column(name: 'cle', type: Types::STRING, length: 64)]
    private string $cle;

    #[ORM\Column(name: 'dat_regl', type: Types::DATE_IMMUTABLE)]
    private \DateTimeImmutable $datRegl;

    #[ORM\Column(name: 'n_emis', type: Types::STRING, length: 16)]
    private string $nEmis;

    #[ORM\Column(name: 'n_regl', type: Types::STRING, length: 16)]
    private string $nRegl;

    #[ORM\Column(name: 'd_emis', type: Types::DATE_IMMUTABLE, nullable: true)]
    private ?\DateTimeImmutable $dEmis = null;

    #[ORM\Column(name: 'compte', type: Types::STRING, length: 10)]
    private string $compte;

    #[ORM\Column(name: 'nature', type: Types::STRING, length: 4)]
    private string $nature;

    #[ORM\Column(name: 'poste', type: Types::STRING, length: 8, nullable: true)]
    private ?string $poste = null;

    #[ORM\Column(name: 'mode_reglement', type: Types::STRING, length: 8, nullable: true)]
    private ?string $modeReglement = null;

    #[ORM\Column(name: 'mode_libelle', type: Types::STRING, length: 64, nullable: true)]
    private ?string $modeLibelle = null;

    /** Disponibilité du mode de règlement (C_NOP) : R = sans décaissement. */
    #[ORM\Column(name: 'mode_disponibilite', type: Types::STRING, length: 2, nullable: true)]
    private ?string $modeDisponibilite = null;

    #[ORM\Column(name: 'matricule', type: Types::STRING, length: 16, nullable: true)]
    private ?string $matricule = null;

    #[ORM\Column(name: 'beneficiaire', type: Types::STRING, length: 255, nullable: true)]
    private ?string $beneficiaire = null;

    #[ORM\Column(name: 'montant', type: Types::DECIMAL, precision: 20, scale: 2)]
    private string $montant;

    #[ORM\Column(name: 'montant_net', type: Types::DECIMAL, precision: 20, scale: 2)]
    private string $montantNet;

    #[ORM\Column(name: 'num_bv', type: Types::STRING, length: 32, nullable: true)]
    private ?string $numBv = null;

    #[ORM\Column(name: 'd_visa', type: Types::DATE_IMMUTABLE, nullable: true)]
    private ?\DateTimeImmutable $dVisa = null;

    #[ORM\Column(name: 'objet', type: Types::STRING, length: 255, nullable: true)]
    private ?string $objet = null;

    // ---------------------------------------------------------------- calcul

    #[ORM\Column(name: 'statut', type: Types::STRING, length: 16, options: ['default' => self::NON_RETROUVE])]
    private string $statut = self::NON_RETROUVE;

    #[ORM\ManyToOne(targetEntity: ReglementTva::class)]
    #[ORM\JoinColumn(name: 'reglement_id', referencedColumnName: 'id', nullable: true, onDelete: 'SET NULL')]
    private ?ReglementTva $reglement = null;

    /** COURANT (émis dans l'exercice) ou ANTERIEUR. */
    #[ORM\Column(name: 'exercice', type: Types::STRING, length: 12, nullable: true)]
    private ?string $exercice = null;

    /** Ligne SROT et mois de report d'un mandat retenu. */
    #[ORM\Column(name: 'ligne_srot', type: Types::STRING, length: 10, nullable: true)]
    private ?string $ligneSrot = null;

    #[ORM\Column(name: 'mois', type: Types::INTEGER, nullable: true)]
    private ?int $mois = null;

    #[ORM\Column(name: 'petrole', type: Types::BOOLEAN, options: ['default' => false])]
    private bool $petrole = false;

    #[ORM\Column(name: 'matricule_different', type: Types::BOOLEAN, options: ['default' => false])]
    private bool $matriculeDifferent = false;

    #[ORM\Column(name: 'montant_multiple', type: Types::BOOLEAN, options: ['default' => false])]
    private bool $montantMultiple = false;

    #[ORM\Column(name: 'motif_non_retrouve', type: Types::STRING, length: 16, nullable: true)]
    private ?string $motifNonRetrouve = null;
}
