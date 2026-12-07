<?php

declare(strict_types=1);

namespace App\Module\ServiceOperationsFinancieres\Entite\Execution;

use App\Module\ServiceOperationsFinancieres\Execution\Repository\ResumeExecutionProductionRepository;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;

#[ORM\Entity(repositoryClass: ResumeExecutionProductionRepository::class)]
#[ORM\Table(name: 'sof_resume_execution_production')]
#[ORM\Index(name: 'idx_sof_resume_exec_prod_ex', columns: ['exercice'])]
class ResumeExecutionProduction
{
    public const STATUT_ACTIVE = 'ACTIVE';
    public const STATUT_REMPLACEE = 'REMPLACEE';
    public const STATUT_SUPPRIMEE = 'SUPPRIMEE';
    public const JOB_EN_COURS = 'EN_COURS';
    public const JOB_OK = 'OK';
    public const JOB_ERREUR = 'ERREUR';

    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column(name: 'id', type: Types::INTEGER)]
    private ?int $id = null;

    #[ORM\Column(name: 'exercice', type: Types::INTEGER)]
    private int $exercice;

    #[ORM\Column(name: 'version', type: Types::INTEGER)]
    private int $version;

    #[ORM\Column(name: 'date_valeur', type: Types::DATE_IMMUTABLE)]
    private \DateTimeImmutable $dateValeur;

    #[ORM\Column(name: 'statut', type: Types::STRING, length: 16)]
    private string $statut = self::STATUT_ACTIVE;

    #[ORM\Column(name: 'etat_job', type: Types::STRING, length: 16)]
    private string $etatJob = self::JOB_EN_COURS;

    #[ORM\Column(name: 'progression', type: Types::INTEGER)]
    private int $progression = 0;

    #[ORM\Column(name: 'message_job', type: Types::TEXT, nullable: true)]
    private ?string $messageJob = null;

    /** @var list<string>|null */
    #[ORM\Column(name: 'erreur', type: Types::JSON, nullable: true)]
    private ?array $erreur = null;

    /** @var array<string, mixed> */
    #[ORM\Column(name: 'options', type: Types::JSON)]
    private array $options = [];

    #[ORM\Column(name: 'exec_production_id', type: Types::INTEGER, nullable: true)]
    private ?int $execProductionId = null;

    #[ORM\Column(name: 'rap_production_id', type: Types::INTEGER, nullable: true)]
    private ?int $rapProductionId = null;

    #[ORM\Column(name: 'fichier_pdf', type: Types::STRING, length: 512, nullable: true)]
    private ?string $fichierPdf = null;

    #[ORM\Column(name: 'auteur', type: Types::STRING, length: 128, nullable: true)]
    private ?string $auteur = null;

    #[ORM\Column(name: 'produit_le', type: Types::DATETIME_IMMUTABLE)]
    private \DateTimeImmutable $produitLe;

    /**
     * @param array<string, mixed> $options
     */
    public function __construct(
        int $exercice,
        int $version,
        \DateTimeImmutable $dateValeur,
        array $options,
        ?int $execProductionId,
        ?int $rapProductionId,
        ?string $auteur = null,
    ) {
        $this->exercice = $exercice;
        $this->version = $version;
        $this->dateValeur = $dateValeur;
        $this->options = $options;
        $this->execProductionId = $execProductionId;
        $this->rapProductionId = $rapProductionId;
        $this->auteur = $auteur;
        $this->produitLe = new \DateTimeImmutable();
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getExercice(): int
    {
        return $this->exercice;
    }

    public function getVersion(): int
    {
        return $this->version;
    }

    public function getDateValeur(): \DateTimeImmutable
    {
        return $this->dateValeur;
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
    public function getErreur(): ?array
    {
        return $this->erreur;
    }

    public function progresser(int $pct, string $message): static
    {
        $this->progression = max(0, min(100, $pct));
        $this->messageJob = $message;
        $this->etatJob = self::JOB_EN_COURS;

        return $this;
    }

    /** @param list<string> $erreurs */
    public function echouer(array $erreurs): static
    {
        $this->etatJob = self::JOB_ERREUR;
        $this->erreur = array_values($erreurs);
        $this->messageJob = $erreurs[0] ?? 'Erreur';
        $this->progression = 100;

        return $this;
    }

    public function reussir(string $message = 'Résumé produit.'): static
    {
        $this->etatJob = self::JOB_OK;
        $this->messageJob = $message;
        $this->progression = 100;
        $this->erreur = null;

        return $this;
    }

    /** @return array<string, mixed> */
    public function getOptions(): array
    {
        return $this->options;
    }

    public function getExecProductionId(): ?int
    {
        return $this->execProductionId;
    }

    public function getRapProductionId(): ?int
    {
        return $this->rapProductionId;
    }

    public function getFichierPdf(): ?string
    {
        return $this->fichierPdf;
    }

    public function setFichierPdf(?string $chemin): static
    {
        $this->fichierPdf = $chemin;

        return $this;
    }

    public function getAuteur(): ?string
    {
        return $this->auteur;
    }

    public function getProduitLe(): \DateTimeImmutable
    {
        return $this->produitLe;
    }
}
