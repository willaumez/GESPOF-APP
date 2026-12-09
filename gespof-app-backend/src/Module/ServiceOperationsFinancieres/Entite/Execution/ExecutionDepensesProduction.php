<?php

declare(strict_types=1);

namespace App\Module\ServiceOperationsFinancieres\Entite\Execution;

use App\Module\ServiceOperationsFinancieres\Execution\Repository\ExecutionDepensesProductionRepository;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;

/**
 * Production versionnée de l'exécution des dépenses (A10).
 * Mirroir du mécanisme RapProduction : une version figée par exercice et date de valeur.
 */
#[ORM\Entity(repositoryClass: ExecutionDepensesProductionRepository::class)]
#[ORM\Table(name: 'sof_exec_depenses_production')]
#[ORM\Index(name: 'idx_sof_exec_dep_prod_ex', columns: ['exercice'])]
#[ORM\Index(name: 'idx_sof_exec_dep_prod_ref', columns: ['exercice', 'date_valeur', 'statut'])]
class ExecutionDepensesProduction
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

    #[ORM\Column(name: 'date_debut', type: Types::DATE_IMMUTABLE)]
    private \DateTimeImmutable $dateDebut;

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
    #[ORM\Column(name: 'params', type: Types::JSON)]
    private array $params = [];

    /** @var array<string, mixed>|null */
    #[ORM\Column(name: 'sources', type: Types::JSON, nullable: true)]
    private ?array $sources = null;

    /**
     * Snapshot figé : 3 états + stats + contrôles + résumé des lignes normalisées.
     *
     * @var array<string, mixed>|null
     */
    #[ORM\Column(name: 'snapshot', type: Types::JSON, nullable: true)]
    private ?array $snapshot = null;

    #[ORM\Column(name: 'fichier_excel', type: Types::STRING, length: 512, nullable: true)]
    private ?string $fichierExcel = null;

    #[ORM\Column(name: 'empreinte_sha256', type: Types::STRING, length: 64, nullable: true)]
    private ?string $empreinteSha256 = null;

    #[ORM\Column(name: 'auteur', type: Types::STRING, length: 128, nullable: true)]
    private ?string $auteur = null;

    #[ORM\Column(name: 'produit_le', type: Types::DATETIME_IMMUTABLE)]
    private \DateTimeImmutable $produitLe;

    /**
     * @param array<string, mixed> $params
     */
    public function __construct(
        int $exercice,
        int $version,
        \DateTimeImmutable $dateDebut,
        \DateTimeImmutable $dateValeur,
        array $params,
        ?string $auteur = null,
    ) {
        $this->exercice = $exercice;
        $this->version = $version;
        $this->dateDebut = $dateDebut;
        $this->dateValeur = $dateValeur;
        $this->params = $params;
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

    public function getDateDebut(): \DateTimeImmutable
    {
        return $this->dateDebut;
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

    /**
     * @param list<string> $erreurs
     */
    public function echouer(array $erreurs): static
    {
        $this->etatJob = self::JOB_ERREUR;
        $this->erreur = array_values($erreurs);
        $this->messageJob = $erreurs[0] ?? 'Erreur de production';
        $this->progression = 100;

        return $this;
    }

    public function reussir(string $message = 'Situation d\'exécution produite avec succès.'): static
    {
        $this->etatJob = self::JOB_OK;
        $this->messageJob = $message;
        $this->progression = 100;
        $this->erreur = null;

        return $this;
    }

    /** @return array<string, mixed> */
    public function getParams(): array
    {
        return $this->params;
    }

    /** @return array<string, mixed>|null */
    public function getSources(): ?array
    {
        return $this->sources;
    }

    /** @param array<string, mixed>|null $sources */
    public function setSources(?array $sources): static
    {
        $this->sources = $sources;

        return $this;
    }

    /** @return array<string, mixed>|null */
    public function getSnapshot(): ?array
    {
        return $this->snapshot;
    }

    /** @param array<string, mixed>|null $snapshot */
    public function setSnapshot(?array $snapshot): static
    {
        $this->snapshot = $snapshot;

        return $this;
    }

    public function getFichierExcel(): ?string
    {
        return $this->fichierExcel;
    }

    public function setFichierExcel(?string $chemin): static
    {
        $this->fichierExcel = $chemin;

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

    public function getProduitLe(): \DateTimeImmutable
    {
        return $this->produitLe;
    }
}
