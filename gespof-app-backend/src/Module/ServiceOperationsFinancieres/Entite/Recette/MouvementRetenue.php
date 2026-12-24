<?php

declare(strict_types=1);

namespace App\Module\ServiceOperationsFinancieres\Entite\Recette;

use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;

/**
 * Mouvement d'un compte de retenues (débit ou crédit), lu dans la source. Lu et écrit en SQL par
 * TraitementRetenuesRepository. Clé stable : compte, date, pièce, sens, montant et rang ; la décision
 * de l'agent (motif d'écart) est conservée quand la source est relue. Aucune ligne n'est supprimée
 * pour la compter autrement : son statut dit si elle compte.
 */
#[ORM\Entity]
#[ORM\Table(name: 'sof_retenue_mouvement')]
#[ORM\UniqueConstraint(name: 'uniq_sof_retenue_mouvement_cle', columns: ['execution_id', 'cle'])]
#[ORM\Index(name: 'idx_sof_retenue_mouvement_mois', columns: ['execution_id', 'mois'])]
class MouvementRetenue
{
    public const RETENU = 'RETENU';
    public const NON_COMPTE = 'NON_COMPTE';
    public const ECARTE = 'ECARTE';
    public const HORS_REFERENTIEL = 'HORS_REFERENTIEL';

    public const STATUTS = [
        self::RETENU => 'Retenu',
        self::NON_COMPTE => 'Non compté (débit)',
        self::ECARTE => 'Écarté · motif saisi',
        self::HORS_REFERENTIEL => 'Hors référentiel · non compté',
    ];

    public const CREDIT = 'C';
    public const DEBIT = 'D';

    #[ORM\Id]
    #[ORM\GeneratedValue(strategy: 'IDENTITY')]
    #[ORM\Column(name: 'id', type: Types::INTEGER)]
    public readonly int $id;

    #[ORM\ManyToOne(targetEntity: ExecutionRetenue::class)]
    #[ORM\JoinColumn(name: 'execution_id', referencedColumnName: 'id', nullable: false, onDelete: 'CASCADE')]
    public readonly ExecutionRetenue $execution;

    #[ORM\Column(name: 'cle', type: Types::STRING, length: 160)]
    public readonly string $cle;

    #[ORM\Column(name: 'compte', type: Types::STRING, length: 16)]
    public readonly string $compte;

    #[ORM\Column(name: 'd_cpta', type: Types::DATE_IMMUTABLE)]
    public readonly \DateTimeImmutable $dCpta;

    #[ORM\Column(name: 'mois', type: Types::INTEGER)]
    public readonly int $mois;

    #[ORM\Column(name: 'piece', type: Types::STRING, length: 64, nullable: true)]
    public readonly ?string $piece;

    #[ORM\Column(name: 'libelle', type: Types::STRING, length: 255, nullable: true)]
    public readonly ?string $libelle;

    /** C : crédit (retenue), D : débit (reversement). */
    #[ORM\Column(name: 'sens', type: Types::STRING, length: 1)]
    public readonly string $sens;

    /** Montant lu, toujours positif. */
    #[ORM\Column(name: 'montant', type: Types::DECIMAL, precision: 20, scale: 2)]
    public readonly string $montant;

    /** Part comptée dans le mois, signée (débit déduit) ; 0 si le mouvement ne compte pas. */
    #[ORM\Column(name: 'montant_retenu', type: Types::DECIMAL, precision: 20, scale: 2, options: ['default' => 0])]
    public readonly string $montantRetenu;

    /** Fichier déposé (source « fiche ») d'où vient la ligne. */
    #[ORM\Column(name: 'origine', type: Types::STRING, length: 255, nullable: true)]
    public readonly ?string $origine;

    #[ORM\Column(name: 'statut', type: Types::STRING, length: 16, options: ['default' => self::RETENU])]
    public readonly string $statut;

    /** Pourquoi le mouvement ne compte pas : débit, compte inactif ou inconnu. */
    #[ORM\Column(name: 'explication', type: Types::STRING, length: 255, nullable: true)]
    public readonly ?string $explication;

    /** Décision de l'agent : renseigné = écarté. */
    #[ORM\Column(name: 'motif_ecart', type: Types::STRING, length: 500, nullable: true)]
    public readonly ?string $motifEcart;

    #[ORM\Column(name: 'decide_par', type: Types::STRING, length: 255, nullable: true)]
    public readonly ?string $decidePar;

    #[ORM\Column(name: 'decide_le', type: Types::DATETIME_IMMUTABLE, nullable: true)]
    public readonly ?\DateTimeImmutable $decideLe;
}
