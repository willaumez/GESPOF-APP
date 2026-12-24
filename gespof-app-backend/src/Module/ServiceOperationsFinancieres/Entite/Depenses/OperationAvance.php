<?php

declare(strict_types=1);

namespace App\Module\ServiceOperationsFinancieres\Entite\Depenses;

use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;

/**
 * Règlement d'un mois traité par la chaîne « Avances au budget » : statut (Retenu, Hors SROT, À classer),
 * exercice de l'avance, ligne SROT ou motif, provenance (natures à 2 chiffres, règles des règlements,
 * opération d'ordre, décision), titre et titre budgétaire. Les lignes d'un mois sont remplacées à chaque
 * calcul ; elles sont écrites en SQL, l'entité ne sert qu'au schéma.
 */
#[ORM\Entity]
#[ORM\Table(name: 'sof_avance_operation')]
#[ORM\Index(name: 'idx_sof_avance_operation_mois', columns: ['exercice_annee', 'mois', 'statut'])]
#[ORM\Index(name: 'idx_sof_avance_operation_code', columns: ['exercice_annee', 'code_srot', 'mois'])]
class OperationAvance
{
    public const RETENU = 'RETENU';
    public const HORS_SROT = 'HORS_SROT';
    public const A_CLASSER = 'A_CLASSER';

    /** @var array<string, string> statut → libellé */
    public const STATUTS = [
        self::RETENU => 'Retenu',
        self::HORS_SROT => 'Hors SROT',
        self::A_CLASSER => 'À classer',
    ];

    public const SOURCE_NATURES = 'NATURES';
    public const SOURCE_REGLEMENTS = 'REGLEMENTS';
    public const SOURCE_ORDRE = 'ORDRE';
    public const SOURCE_DECISION = 'DECISION';

    /** @var array<string, string> provenance du résultat → libellé */
    public const SOURCES = [
        self::SOURCE_NATURES => 'Natures à 2 chiffres',
        self::SOURCE_REGLEMENTS => 'Règles des règlements',
        self::SOURCE_ORDRE => 'Disponibilité',
        self::SOURCE_DECISION => 'Décision',
    ];

    #[ORM\Id]
    #[ORM\GeneratedValue(strategy: 'IDENTITY')]
    #[ORM\Column(name: 'id', type: Types::INTEGER)]
    private ?int $id = null;

    #[ORM\Column(name: 'exercice_annee', type: Types::INTEGER)]
    private int $exerciceAnnee = 0;

    #[ORM\Column(name: 'mois', type: Types::SMALLINT)]
    private int $mois = 0;

    /** Lot d'import ig-avances-4701 ou ig-avances-4706 (sof_lot_import). */
    #[ORM\Column(name: 'lot_id', type: Types::INTEGER)]
    private int $lotId = 0;

    /** Ligne du lot (sof_ig_operation). */
    #[ORM\Column(name: 'ig_operation_id', type: Types::INTEGER)]
    private int $igOperationId = 0;

    /** Poste|date comptable|n° de règlement|n° de ligne : retrouve la décision à la relance. */
    #[ORM\Column(name: 'cle', type: Types::STRING, length: 80)]
    private string $cle = '';

    #[ORM\Column(name: 'statut', type: Types::STRING, length: 12)]
    private string $statut = self::A_CLASSER;

    /** EXERCICE ou ANTERIEURE (2 derniers chiffres du compte). */
    #[ORM\Column(name: 'exercice', type: Types::STRING, length: 10)]
    private string $exercice = '';

    /** NATURES, REGLEMENTS, ORDRE ou DECISION. */
    #[ORM\Column(name: 'source', type: Types::STRING, length: 12)]
    private string $source = '';

    #[ORM\Column(name: 'code_srot', type: Types::STRING, length: 10, nullable: true)]
    private ?string $codeSrot = null;

    /** Motif « Hors SROT » ou raison « À classer ». */
    #[ORM\Column(name: 'motif', type: Types::STRING, length: 120, nullable: true)]
    private ?string $motif = null;

    /** Règle des règlements appliquée (ordre), pour une nature à 6 chiffres. */
    #[ORM\Column(name: 'regle', type: Types::INTEGER, nullable: true)]
    private ?int $regle = null;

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

    #[ORM\Column(name: 'compte', type: Types::STRING, length: 32, nullable: true)]
    private ?string $compte = null;

    /** Nature IG (null : vide ou illisible). */
    #[ORM\Column(name: 'nature', type: Types::INTEGER, nullable: true)]
    private ?int $nature = null;

    /** Titre de la nature (grille du référentiel, mode avance). */
    #[ORM\Column(name: 'titre', type: Types::SMALLINT)]
    private int $titre = 0;

    /** Titre budgétaire pour l'exécution (0 sans ligne SROT). */
    #[ORM\Column(name: 'titre_budgetaire', type: Types::SMALLINT)]
    private int $titreBudgetaire = 0;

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
