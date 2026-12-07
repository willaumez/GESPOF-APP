<?php

declare(strict_types=1);

namespace App\Module\ServiceOperationsFinancieres\Entite\Rap;

use App\Module\ServiceOperationsFinancieres\Execution\Repository\RapProductionRepository;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;

#[ORM\Entity(repositoryClass: RapProductionRepository::class)]
#[ORM\Table(name: 'sof_rap_production')]
class RapProduction
{
    public const TYPE_BRUT = 'BRUT';
    public const TYPE_FINAL = 'FINAL';
    public const STATUT_ACTIVE = 'ACTIVE';
    public const STATUT_REMPLACEE = 'REMPLACEE';
    public const JOB_EN_COURS = 'EN_COURS';
    public const JOB_OK = 'OK';
    public const JOB_ERREUR = 'ERREUR';

    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column(name: 'id', type: Types::INTEGER)]
    private ?int $id = null;

    #[ORM\Column(name: 'exercice', type: Types::INTEGER)]
    private int $exercice;

    #[ORM\Column(name: 'type', type: Types::STRING, length: 16)]
    private string $type;

    #[ORM\Column(name: 'version', type: Types::INTEGER)]
    private int $version;

    #[ORM\Column(name: 'date_debut', type: Types::DATE_IMMUTABLE)]
    private \DateTimeImmutable $dateDebut;

    #[ORM\Column(name: 'date_fin', type: Types::DATE_IMMUTABLE)]
    private \DateTimeImmutable $dateFin;

    #[ORM\ManyToOne(targetEntity: self::class)]
    #[ORM\JoinColumn(name: 'production_brut_id', referencedColumnName: 'id', nullable: true, onDelete: 'SET NULL')]
    private ?self $productionBrut = null;

    #[ORM\Column(name: 'statut', type: Types::STRING, length: 16)]
    private string $statut = self::STATUT_ACTIVE;

    #[ORM\Column(name: 'etat_job', type: Types::STRING, length: 16)]
    private string $etatJob = self::JOB_EN_COURS;

    #[ORM\Column(name: 'progression', type: Types::INTEGER)]
    private int $progression = 0;

    #[ORM\Column(name: 'message_job', type: Types::TEXT, nullable: true)]
    private ?string $messageJob = null;

    /** @var list<string>|null */
    #[ORM\Column(name: 'erreurs', type: Types::JSON, nullable: true)]
    private ?array $erreurs = null;

    /** @var array<string, mixed> */
    #[ORM\Column(name: 'parametres', type: Types::JSON)]
    private array $parametres = [];

    #[ORM\Column(name: 'extraction_xrav_at', type: Types::DATETIME_IMMUTABLE, nullable: true)]
    private ?\DateTimeImmutable $extractionXravAt = null;

    #[ORM\Column(name: 'extraction_cdel_at', type: Types::DATETIME_IMMUTABLE, nullable: true)]
    private ?\DateTimeImmutable $extractionCdelAt = null;

    #[ORM\Column(name: 'lot_avant_bop', type: Types::STRING, length: 255, nullable: true)]
    private ?string $lotAvantBop = null;

    /** @var array<string, mixed>|null */
    #[ORM\Column(name: 'totaux', type: Types::JSON, nullable: true)]
    private ?array $totaux = null;

    #[ORM\Column(name: 'chemin_fichier', type: Types::STRING, length: 512, nullable: true)]
    private ?string $cheminFichier = null;

    #[ORM\Column(name: 'empreinte_sha256', type: Types::STRING, length: 64, nullable: true)]
    private ?string $empreinteSha256 = null;

    #[ORM\Column(name: 'auteur', type: Types::STRING, length: 128, nullable: true)]
    private ?string $auteur = null;

    #[ORM\Column(name: 'cree_le', type: Types::DATETIME_IMMUTABLE)]
    private \DateTimeImmutable $creeLe;

    /**
     * @param array<string, mixed> $parametres
     */
    public function __construct(
        int $exercice,
        string $type,
        int $version,
        \DateTimeImmutable $dateDebut,
        \DateTimeImmutable $dateFin,
        array $parametres,
        ?string $auteur = null,
    ) {
        $this->exercice = $exercice;
        $this->type = $type;
        $this->version = $version;
        $this->dateDebut = $dateDebut;
        $this->dateFin = $dateFin;
        $this->parametres = $parametres;
        $this->auteur = $auteur;
        $this->creeLe = new \DateTimeImmutable();
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getExercice(): int
    {
        return $this->exercice;
    }

    public function getType(): string
    {
        return $this->type;
    }

    public function getVersion(): int
    {
        return $this->version;
    }

    public function getDateDebut(): \DateTimeImmutable
    {
        return $this->dateDebut;
    }

    public function getDateFin(): \DateTimeImmutable
    {
        return $this->dateFin;
    }

    public function getProductionBrut(): ?self
    {
        return $this->productionBrut;
    }

    public function setProductionBrut(?self $productionBrut): static
    {
        $this->productionBrut = $productionBrut;

        return $this;
    }

    public function getStatut(): string
    {
        return $this->statut;
    }

    public function setStatut(string $statut): static
    {
        $this->statut = $statut;

        return $this;
    }

    public function getEtatJob(): string
    {
        return $this->etatJob;
    }

    public function getProgression(): int
    {
        return $this->progression;
    }

    public function getMessageJob(): ?string
    {
        return $this->messageJob;
    }

    /** @return list<string>|null */
    public function getErreurs(): ?array
    {
        return $this->erreurs;
    }

    public function progresser(int $pct, string $message): static
    {
        $this->progression = max(0, min(100, $pct));
        $this->messageJob = $message;
        $this->etatJob = self::JOB_EN_COURS;

        return $this;
    }

    /**
     * @param list<string> $erreurs
     */
    public function echouer(array $erreurs): static
    {
        $this->etatJob = self::JOB_ERREUR;
        $this->erreurs = $erreurs;
        $this->messageJob = $erreurs[0] ?? 'Erreur de production';
        $this->progression = 100;

        return $this;
    }

    public function reussir(string $message = 'Procédure exécutée avec succès.'): static
    {
        $this->etatJob = self::JOB_OK;
        $this->messageJob = $message;
        $this->progression = 100;
        $this->erreurs = null;

        return $this;
    }

    /** @return array<string, mixed> */
    public function getParametres(): array
    {
        return $this->parametres;
    }

    public function getExtractionXravAt(): ?\DateTimeImmutable
    {
        return $this->extractionXravAt;
    }

    public function setExtractionXravAt(?\DateTimeImmutable $at): static
    {
        $this->extractionXravAt = $at;

        return $this;
    }

    public function getExtractionCdelAt(): ?\DateTimeImmutable
    {
        return $this->extractionCdelAt;
    }

    public function setExtractionCdelAt(?\DateTimeImmutable $at): static
    {
        $this->extractionCdelAt = $at;

        return $this;
    }

    public function getLotAvantBop(): ?string
    {
        return $this->lotAvantBop;
    }

    public function setLotAvantBop(?string $lotAvantBop): static
    {
        $this->lotAvantBop = $lotAvantBop;

        return $this;
    }

    /** @return array<string, mixed>|null */
    public function getTotaux(): ?array
    {
        return $this->totaux;
    }

    /** @param array<string, mixed>|null $totaux */
    public function setTotaux(?array $totaux): static
    {
        $this->totaux = $totaux;

        return $this;
    }

    public function getCheminFichier(): ?string
    {
        return $this->cheminFichier;
    }

    public function setCheminFichier(?string $chemin): static
    {
        $this->cheminFichier = $chemin;

        return $this;
    }

    public function getEmpreinteSha256(): ?string
    {
        return $this->empreinteSha256;
    }

    public function setEmpreinteSha256(?string $sha): static
    {
        $this->empreinteSha256 = $sha;

        return $this;
    }

    public function getAuteur(): ?string
    {
        return $this->auteur;
    }

    public function getCreeLe(): \DateTimeImmutable
    {
        return $this->creeLe;
    }
}
