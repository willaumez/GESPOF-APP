<?php

declare(strict_types=1);

namespace App\Module\ServiceOperationsFinancieres\Entite\Referentiel;

use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;

/**
 * Compte et nature des remboursements de TVA, extraits quand la ligne est active. Le rôle dit d'où :
 * mandats DC et restes à payer (XRGM, XRAM), ou règlements IG (VIDR).
 *
 * Table et nature vides : opérations sans nature (règlements IG seulement).
 */
#[ORM\Entity]
#[ORM\Table(name: 'sof_tva_compte')]
#[ORM\UniqueConstraint(name: 'uniq_sof_tva_compte', columns: ['compte', 'table_nature', 'nature', 'role'])]
class CompteTva
{
    public const MANDATS_DC = 'MANDATS_DC';
    public const REGLEMENTS_IG = 'REGLEMENTS_IG';

    public const ROLES = [
        self::MANDATS_DC => 'Mandats DC et RAP',
        self::REGLEMENTS_IG => 'Règlements IG',
    ];

    public const TABLES = [
        '52' => '52 · Recettes fiscales',
        '53' => '53 · Recettes domaniales',
    ];

    /** Disponibilités IG (C_NOP) d'une ligne « Règlements IG ». */
    public const DISPONIBILITES = [
        'NB' => 'Numéraire et bancaire',
        'N' => 'Numéraire',
        'B' => 'Bancaire',
    ];

    #[ORM\Id]
    #[ORM\GeneratedValue(strategy: 'IDENTITY')]
    #[ORM\Column(name: 'id', type: Types::INTEGER)]
    private ?int $id = null;

    #[ORM\Column(name: 'libelle', type: Types::STRING, length: 255)]
    private string $libelle;

    /** Vide pour les mandats DC. */
    #[ORM\Column(name: 'disponibilites', type: Types::STRING, length: 2, nullable: true)]
    private ?string $disponibilites = null;

    #[ORM\Column(name: 'actif', type: Types::BOOLEAN, options: ['default' => true])]
    private bool $actif = true;

    public function __construct(
        #[ORM\Column(name: 'compte', type: Types::STRING, length: 10)]
        private readonly string $compte,
        #[ORM\Column(name: 'table_nature', type: Types::STRING, length: 2, options: ['default' => ''])]
        private readonly string $tableNature,
        #[ORM\Column(name: 'nature', type: Types::STRING, length: 4, options: ['default' => ''])]
        private readonly string $nature,
        #[ORM\Column(name: 'role', type: Types::STRING, length: 16)]
        private readonly string $role,
        string $libelle,
    ) {
        $this->libelle = $libelle;
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getCompte(): string
    {
        return $this->compte;
    }

    public function getTableNature(): string
    {
        return $this->tableNature;
    }

    public function getNature(): string
    {
        return $this->nature;
    }

    public function getRole(): string
    {
        return $this->role;
    }

    public function getLibelle(): string
    {
        return $this->libelle;
    }

    public function setLibelle(string $libelle): static
    {
        $this->libelle = $libelle;

        return $this;
    }

    public function getDisponibilites(): ?string
    {
        return $this->disponibilites;
    }

    public function setDisponibilites(?string $disponibilites): static
    {
        $this->disponibilites = $disponibilites;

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
