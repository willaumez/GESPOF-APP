<?php

declare(strict_types=1);

namespace App\Module\ServiceOperationsFinancieres\Entite\Depenses;

use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;

/**
 * Règlement d'un mois traité par la chaîne « Crédits délégués » : statut (Retenu, Hors SROT, À
 * confirmer), exercice du crédit et sa provenance (préfixe, exception, décision, proposition), ligne
 * SROT ou motif, titre budgétaire. Les lignes d'un mois sont remplacées à chaque calcul ; elles sont
 * écrites en SQL, l'entité ne sert qu'au schéma.
 */
#[ORM\Entity]
#[ORM\Table(name: 'sof_cdel_operation')]
#[ORM\Index(name: 'idx_sof_cdel_operation_mois', columns: ['exercice_annee', 'mois', 'statut'])]
#[ORM\Index(name: 'idx_sof_cdel_operation_code', columns: ['exercice_annee', 'code_srot', 'mois'])]
class OperationCreditDelegue
{
    public const RETENU = 'RETENU';
    public const HORS_SROT = 'HORS_SROT';
    public const A_CONFIRMER = 'A_CONFIRMER';

    /** @var array<string, string> statut → libellé */
    public const STATUTS = [
        self::RETENU => 'Retenu',
        self::HORS_SROT => 'Hors SROT',
        self::A_CONFIRMER => 'À confirmer',
    ];

    #[ORM\Id]
    #[ORM\GeneratedValue(strategy: 'IDENTITY')]
    #[ORM\Column(name: 'id', type: Types::INTEGER)]
    private ?int $id = null;

    #[ORM\Column(name: 'exercice_annee', type: Types::INTEGER)]
    private int $exerciceAnnee = 0;

    #[ORM\Column(name: 'mois', type: Types::SMALLINT)]
    private int $mois = 0;

    /** Lot d'import ig-cdel lu (sof_lot_import). */
    #[ORM\Column(name: 'lot_id', type: Types::INTEGER)]
    private int $lotId = 0;

    /** Ligne du lot (sof_ig_operation). */
    #[ORM\Column(name: 'ig_operation_id', type: Types::INTEGER)]
    private int $igOperationId = 0;

    /** Poste|date comptable|n° de règlement|n° de ligne : retrouve la décision à la relance. */
    #[ORM\Column(name: 'cle', type: Types::STRING, length: 80)]
    private string $cle = '';

    #[ORM\Column(name: 'statut', type: Types::STRING, length: 12)]
    private string $statut = self::A_CONFIRMER;

    /** COURANT ou ARRIERE (pour une ligne à confirmer : la proposition). */
    #[ORM\Column(name: 'exercice', type: Types::STRING, length: 8)]
    private string $exercice = '';

    /** PREFIXE, EXCEPTION, DECISION ou NON_CONFORME. */
    #[ORM\Column(name: 'source_exercice', type: Types::STRING, length: 12)]
    private string $sourceExercice = '';

    /** Ligne SROT (pour une ligne à confirmer : celle de la proposition). */
    #[ORM\Column(name: 'code_srot', type: Types::STRING, length: 10, nullable: true)]
    private ?string $codeSrot = null;

    /** Motif « Hors SROT ». */
    #[ORM\Column(name: 'motif', type: Types::STRING, length: 80, nullable: true)]
    private ?string $motif = null;

    #[ORM\Column(name: 'decision_id', type: Types::INTEGER, nullable: true)]
    private ?int $decisionId = null;

    #[ORM\Column(name: 'date_comptable', type: Types::DATE_IMMUTABLE, nullable: true)]
    private ?\DateTimeImmutable $dateComptable = null;

    #[ORM\Column(name: 'poste', type: Types::STRING, length: 16, nullable: true)]
    private ?string $poste = null;

    #[ORM\Column(name: 'numero_reglement', type: Types::STRING, length: 32, nullable: true)]
    private ?string $numeroReglement = null;

    #[ORM\Column(name: 'numero_ligne', type: Types::INTEGER, nullable: true)]
    private ?int $numeroLigne = null;

    #[ORM\Column(name: 'numero_ad', type: Types::STRING, length: 64, nullable: true)]
    private ?string $numeroAd = null;

    /** Référence 2 brute (« 0049  Nat:661909 »). */
    #[ORM\Column(name: 'reference', type: Types::STRING, length: 64, nullable: true)]
    private ?string $reference = null;

    /** 6 derniers caractères de la référence 2 ; null : illisible. */
    #[ORM\Column(name: 'nature', type: Types::INTEGER, nullable: true)]
    private ?int $nature = null;

    /** Titre budgétaire (0 : inconnu). */
    #[ORM\Column(name: 'titre', type: Types::SMALLINT)]
    private int $titre = 0;

    /** Disponibilité IG (C_NOP : N, B, R…). */
    #[ORM\Column(name: 'disponibilite', type: Types::STRING, length: 8, nullable: true)]
    private ?string $disponibilite = null;

    #[ORM\Column(name: 'beneficiaire', type: Types::STRING, length: 255, nullable: true)]
    private ?string $beneficiaire = null;

    #[ORM\Column(name: 'montant', type: Types::DECIMAL, precision: 20, scale: 2)]
    private string $montant = '0.00';

    public function getId(): ?int
    {
        return $this->id;
    }
}
