<?php

declare(strict_types=1);

namespace App\Module\ServiceOperationsFinancieres\Entite\Referentiel;

use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;

/**
 * Groupe de comptes des recettes fiscales. Le rôle pilote l'appariement : un transfert (1812-2*)
 * prend la nature de la prise en charge (4781, 4783) de même matricule et de même montant.
 * La table de nature (52 fiscales, 53 domaniales) est celle des opérations de ses comptes.
 */
#[ORM\Entity]
#[ORM\Table(name: 'sof_fiscal_groupe')]
class GroupeCompteFiscal
{
    public const ROLE_TRANSFERT = 'TRANSFERT';
    public const ROLE_PRISE_EN_CHARGE = 'PRISE_EN_CHARGE';

    /** Libellés à l'écran (liste fermée). */
    public const ROLES = [
        self::ROLE_TRANSFERT => 'Transfert',
        self::ROLE_PRISE_EN_CHARGE => 'Prise en charge',
    ];

    /** Tables de nature Oracle (GTR.NATU). */
    public const TABLES = ['52' => '52 · Recettes fiscales', '53' => '53 · Recettes domaniales'];

    #[ORM\Id]
    #[ORM\Column(name: 'code', type: Types::STRING, length: 32)]
    private string $code;

    #[ORM\Column(name: 'libelle', type: Types::STRING, length: 255)]
    private string $libelle;

    #[ORM\Column(name: 'role', type: Types::STRING, length: 16)]
    private string $role;

    #[ORM\Column(name: 'table_nature', type: Types::STRING, length: 2, nullable: true)]
    private ?string $tableNature = null;

    #[ORM\Column(name: 'ordre', type: Types::INTEGER, options: ['default' => 0])]
    private int $ordre = 0;

    #[ORM\Column(name: 'actif', type: Types::BOOLEAN, options: ['default' => true])]
    private bool $actif = true;

    public function __construct(string $code, string $libelle, string $role)
    {
        $this->code = $code;
        $this->libelle = $libelle;
        $this->role = $role;
    }

    public function getCode(): string
    {
        return $this->code;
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

    public function getRole(): string
    {
        return $this->role;
    }

    public function setRole(string $role): static
    {
        $this->role = $role;

        return $this;
    }

    public function getTableNature(): ?string
    {
        return $this->tableNature;
    }

    public function setTableNature(?string $tableNature): static
    {
        $this->tableNature = $tableNature;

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
