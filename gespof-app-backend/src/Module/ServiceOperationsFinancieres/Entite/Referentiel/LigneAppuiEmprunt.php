<?php

declare(strict_types=1);

namespace App\Module\ServiceOperationsFinancieres\Entite\Referentiel;

use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;

/**
 * Ligne du référentiel « Appuis, avances et emprunts » : une ligne SROT du bloc Emprunts (83 à 89), ou
 * aucune (avance BEAC, information), et d'où vient son montant du mois. « Calculée » : la valeur d'une
 * ligne CodeM des dépenses manuelles (sa formule reste dans le CSV 42). « Saisie » : la somme des
 * opérations saisies. « Actif » vaut pour toutes les périodes.
 */
#[ORM\Entity]
#[ORM\Table(name: 'sof_appui_ligne')]
class LigneAppuiEmprunt
{
    public const CALCULEE = 'CALCULEE';
    public const SAISIE = 'SAISIE';

    /** @var array<string, string> code → libellé */
    public const ALIMENTATIONS = [
        self::CALCULEE => 'Calculée (dépenses manuelles)',
        self::SAISIE => 'Saisie d’opérations',
    ];

    #[ORM\Id]
    #[ORM\GeneratedValue(strategy: 'IDENTITY')]
    #[ORM\Column(name: 'id', type: Types::INTEGER)]
    private ?int $id = null;

    /** Ligne de la Nomenclature SROT recettes (83 à 89) ; vide : information, rien n'est reporté. */
    #[ORM\Column(name: 'ligne_rd', type: Types::INTEGER, nullable: true)]
    private ?int $ligneRd = null;

    /** Code de cette ligne SROT (AUU, AV…), repris de la nomenclature à l'enregistrement. */
    #[ORM\Column(name: 'code_srot', type: Types::STRING, length: 10, nullable: true)]
    private ?string $codeSrot = null;

    /**
     * Ligne CodeM du modèle Imputations (CSV 42). Calculée : la source du montant. Saisie : la ligne
     * que la chaîne recopie, en lecture seule, dans la page Imputations.
     */
    #[ORM\Column(name: 'code_m', type: Types::STRING, length: 10, nullable: true)]
    private ?string $codeM = null;

    /** Ligne CodeM du remboursement (dépense), montrée grisée pour information. */
    #[ORM\Column(name: 'code_m_remboursement', type: Types::STRING, length: 10, nullable: true)]
    private ?string $codeMRemboursement = null;

    /** Saisie : le bailleur est obligatoire sur chaque opération (appuis budgétaires). */
    #[ORM\Column(name: 'detail_bailleur', type: Types::BOOLEAN, options: ['default' => false])]
    private bool $detailBailleur = false;

    /** Service qui envoie l'état (SMC, SCR, Dette publique, Prévision), affiché dans la checklist. */
    #[ORM\Column(name: 'service', type: Types::STRING, length: 60, options: ['default' => ''])]
    private string $service = '';

    /** Import qui apporte l'état du service (titres-smc…) : statut « Reçu » et lien vers la page. */
    #[ORM\Column(name: 'preset_import', type: Types::STRING, length: 40, nullable: true)]
    private ?string $presetImport = null;

    #[ORM\Column(name: 'ordre', type: Types::INTEGER, options: ['default' => 0])]
    private int $ordre = 0;

    #[ORM\Column(name: 'actif', type: Types::BOOLEAN, options: ['default' => true])]
    private bool $actif = true;

    public function __construct(
        /** Ce que l'agent lit : « OTA · émissions », « Facilités · tirages »… */
        #[ORM\Column(name: 'libelle_agent', type: Types::STRING, length: 120)]
        private string $libelleAgent,
        #[ORM\Column(name: 'alimentation', type: Types::STRING, length: 10)]
        private string $alimentation,
    ) {
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getLigneRd(): ?int
    {
        return $this->ligneRd;
    }

    public function getCodeSrot(): ?string
    {
        return $this->codeSrot;
    }

    public function setLigneSrot(?int $ligneRd, ?string $codeSrot): static
    {
        $this->ligneRd = $ligneRd;
        $this->codeSrot = $codeSrot;

        return $this;
    }

    public function getLibelleAgent(): string
    {
        return $this->libelleAgent;
    }

    public function setLibelleAgent(string $libelleAgent): static
    {
        $this->libelleAgent = $libelleAgent;

        return $this;
    }

    public function getAlimentation(): string
    {
        return $this->alimentation;
    }

    public function setAlimentation(string $alimentation): static
    {
        $this->alimentation = $alimentation;

        return $this;
    }

    public function getCodeM(): ?string
    {
        return $this->codeM;
    }

    public function setCodeM(?string $codeM): static
    {
        $this->codeM = $codeM;

        return $this;
    }

    public function getCodeMRemboursement(): ?string
    {
        return $this->codeMRemboursement;
    }

    public function setCodeMRemboursement(?string $codeMRemboursement): static
    {
        $this->codeMRemboursement = $codeMRemboursement;

        return $this;
    }

    public function isDetailBailleur(): bool
    {
        return $this->detailBailleur;
    }

    public function setDetailBailleur(bool $detailBailleur): static
    {
        $this->detailBailleur = $detailBailleur;

        return $this;
    }

    public function getService(): string
    {
        return $this->service;
    }

    public function setService(string $service): static
    {
        $this->service = $service;

        return $this;
    }

    public function getPresetImport(): ?string
    {
        return $this->presetImport;
    }

    public function setPresetImport(?string $presetImport): static
    {
        $this->presetImport = $presetImport;

        return $this;
    }

    public function getOrdre(): int
    {
        return $this->ordre;
    }

    public function setOrdre(int $ordre): static
    {
        $this->ordre = $ordre;

        return $this;
    }

    public function isActif(): bool
    {
        return $this->actif;
    }

    public function setActif(bool $actif): static
    {
        $this->actif = $actif;

        return $this;
    }
}
