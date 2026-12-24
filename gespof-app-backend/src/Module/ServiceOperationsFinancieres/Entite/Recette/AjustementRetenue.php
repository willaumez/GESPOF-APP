<?php

declare(strict_types=1);

namespace App\Module\ServiceOperationsFinancieres\Entite\Recette;

use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;

/**
 * Ajustement d'un compte de retenues pour un mois : montant signé ajouté aux mouvements retenus, avec
 * un motif. Il couvre un mois sans fiche de compte (estimation) et la reprise des montants saisis
 * dans « Dépenses manuelles ». Un par compte et par mois. Lu et écrit en SQL.
 */
#[ORM\Entity]
#[ORM\Table(name: 'sof_retenue_ajustement')]
#[ORM\UniqueConstraint(name: 'uniq_sof_retenue_ajustement', columns: ['exercice_annee', 'compte', 'mois'])]
class AjustementRetenue
{
    public const SAISIE = 'SAISIE';
    public const REPRISE = 'REPRISE';

    public const ORIGINES = [
        self::SAISIE => 'Saisie',
        self::REPRISE => 'Reprise de la saisie Dépenses manuelles',
    ];

    #[ORM\Id]
    #[ORM\GeneratedValue(strategy: 'IDENTITY')]
    #[ORM\Column(name: 'id', type: Types::INTEGER)]
    public readonly int $id;

    #[ORM\Column(name: 'exercice_annee', type: Types::INTEGER)]
    public readonly int $exerciceAnnee;

    #[ORM\Column(name: 'compte', type: Types::STRING, length: 16)]
    public readonly string $compte;

    #[ORM\Column(name: 'mois', type: Types::INTEGER)]
    public readonly int $mois;

    #[ORM\Column(name: 'montant', type: Types::DECIMAL, precision: 20, scale: 2)]
    public readonly string $montant;

    #[ORM\Column(name: 'motif', type: Types::STRING, length: 500)]
    public readonly string $motif;

    #[ORM\Column(name: 'origine', type: Types::STRING, length: 8, options: ['default' => self::SAISIE])]
    public readonly string $origine;

    #[ORM\Column(name: 'auteur', type: Types::STRING, length: 255, nullable: true)]
    public readonly ?string $auteur;

    #[ORM\Column(name: 'modifie_le', type: Types::DATETIME_IMMUTABLE)]
    public readonly \DateTimeImmutable $modifieLe;
}
