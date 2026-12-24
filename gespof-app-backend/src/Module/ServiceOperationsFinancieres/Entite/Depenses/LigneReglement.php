<?php

declare(strict_types=1);

namespace App\Module\ServiceOperationsFinancieres\Entite\Depenses;

use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;

/**
 * Règlement d'un mois traité par la chaîne « Règlements sur ordonnances », avec son statut (Retenu,
 * Hors SROT, À classer, Doublon), sa ligne SROT ou son motif, et la règle ou la décision appliquée.
 * Les lignes d'un mois sont remplacées à chaque calcul ; elles sont écrites en SQL (des milliers par
 * mois), l'entité ne sert qu'au schéma.
 */
#[ORM\Entity]
#[ORM\Table(name: 'sof_reglement_ligne')]
#[ORM\Index(name: 'idx_sof_reglement_ligne_mois', columns: ['exercice_annee', 'mois', 'statut'])]
#[ORM\Index(name: 'idx_sof_reglement_ligne_code', columns: ['exercice_annee', 'code_srot', 'mois'])]
class LigneReglement
{
    public const RETENU = 'RETENU';
    public const HORS_SROT = 'HORS_SROT';
    public const A_CLASSER = 'A_CLASSER';
    public const DOUBLON = 'DOUBLON';

    /** @var array<string, string> statut → libellé */
    public const STATUTS = [
        self::RETENU => 'Retenu',
        self::HORS_SROT => 'Hors SROT',
        self::A_CLASSER => 'À classer',
        self::DOUBLON => 'Doublon',
    ];

    #[ORM\Id]
    #[ORM\GeneratedValue(strategy: 'IDENTITY')]
    #[ORM\Column(name: 'id', type: Types::INTEGER)]
    private ?int $id = null;

    #[ORM\Column(name: 'exercice_annee', type: Types::INTEGER)]
    private int $exerciceAnnee = 0;

    #[ORM\Column(name: 'mois', type: Types::SMALLINT)]
    private int $mois = 0;

    /** Lot d'import dc-regl lu (sof_lot_import). */
    #[ORM\Column(name: 'lot_id', type: Types::INTEGER)]
    private int $lotId = 0;

    /** Ligne du lot (sof_dc_reglement). */
    #[ORM\Column(name: 'dc_reglement_id', type: Types::INTEGER)]
    private int $dcReglementId = 0;

    /** Ordonnance|n° de règlement|date : retrouve la décision à la relance. */
    #[ORM\Column(name: 'cle', type: Types::STRING, length: 80)]
    private string $cle = '';

    #[ORM\Column(name: 'statut', type: Types::STRING, length: 10)]
    private string $statut = self::A_CLASSER;

    #[ORM\Column(name: 'code_srot', type: Types::STRING, length: 10, nullable: true)]
    private ?string $codeSrot = null;

    /** Motif « Hors SROT ». */
    #[ORM\Column(name: 'motif', type: Types::STRING, length: 80, nullable: true)]
    private ?string $motif = null;

    /** Pourquoi la ligne est (ou était) à classer. */
    #[ORM\Column(name: 'raison', type: Types::STRING, length: 160, nullable: true)]
    private ?string $raison = null;

    /** Ordre de la règle du référentiel appliquée. */
    #[ORM\Column(name: 'regle_ordre', type: Types::INTEGER, nullable: true)]
    private ?int $regleOrdre = null;

    #[ORM\Column(name: 'decision_id', type: Types::INTEGER, nullable: true)]
    private ?int $decisionId = null;

    #[ORM\Column(name: 'date_reglement', type: Types::DATE_IMMUTABLE, nullable: true)]
    private ?\DateTimeImmutable $dateReglement = null;

    #[ORM\Column(name: 'ordonnance', type: Types::STRING, length: 32, nullable: true)]
    private ?string $ordonnance = null;

    #[ORM\Column(name: 'numero_reglement', type: Types::STRING, length: 32, nullable: true)]
    private ?string $numeroReglement = null;

    /** ANT (antérieur) ou COURANT. */
    #[ORM\Column(name: 'exercice', type: Types::STRING, length: 8)]
    private string $exercice = '';

    #[ORM\Column(name: 'titre', type: Types::STRING, length: 16, nullable: true)]
    private ?string $titre = null;

    #[ORM\Column(name: 'nature', type: Types::STRING, length: 16, nullable: true)]
    private ?string $nature = null;

    #[ORM\Column(name: 'libelle_nature', type: Types::STRING, length: 255, nullable: true)]
    private ?string $libelleNature = null;

    #[ORM\Column(name: 'mode', type: Types::STRING, length: 16, nullable: true)]
    private ?string $mode = null;

    #[ORM\Column(name: 'categorie', type: Types::STRING, length: 32, nullable: true)]
    private ?string $categorie = null;

    #[ORM\Column(name: 'beneficiaire', type: Types::STRING, length: 255, nullable: true)]
    private ?string $beneficiaire = null;

    #[ORM\Column(name: 'montant', type: Types::DECIMAL, precision: 20, scale: 2)]
    private string $montant = '0.00';

    public function getId(): ?int
    {
        return $this->id;
    }
}
