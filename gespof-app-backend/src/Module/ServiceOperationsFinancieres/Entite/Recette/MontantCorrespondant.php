<?php

declare(strict_types=1);

namespace App\Module\ServiceOperationsFinancieres\Entite\Recette;

use App\Module\ServiceOperationsFinancieres\Enum\SensMontantCompte;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;

/**
 * Montant d'un compte de correspondant pour un mois et un sens. Lu et écrit en SQL par
 * TraitementCorrespondantsRepository ; clé stable : sens, compte, mois. La décision de l'agent
 * (motif d'écart) est conservée quand le montant est relu.
 */
#[ORM\Entity]
#[ORM\Table(name: 'sof_correspondant_montant')]
#[ORM\UniqueConstraint(name: 'uniq_sof_correspondant_montant_cle', columns: ['execution_id', 'sens', 'compte', 'mois'])]
class MontantCorrespondant
{
    public const RETENU = 'RETENU';
    public const HORS_SROT = 'HORS_SROT';
    public const SUIVI_AILLEURS = 'SUIVI_AILLEURS';
    public const A_CLASSER = 'A_CLASSER';
    public const ECARTE = 'ECARTE';

    public const STATUTS = [
        self::RETENU => 'Retenu',
        self::HORS_SROT => 'Hors SROT',
        self::SUIVI_AILLEURS => 'Suivi ailleurs',
        self::A_CLASSER => 'À classer',
        self::ECARTE => 'Écarté',
    ];

    #[ORM\Id]
    #[ORM\GeneratedValue(strategy: 'IDENTITY')]
    #[ORM\Column(name: 'id', type: Types::INTEGER)]
    public readonly int $id;

    #[ORM\ManyToOne(targetEntity: ExecutionCorrespondant::class)]
    #[ORM\JoinColumn(name: 'execution_id', referencedColumnName: 'id', nullable: false, onDelete: 'CASCADE')]
    public readonly ExecutionCorrespondant $execution;

    #[ORM\Column(name: 'sens', type: Types::STRING, length: 8, enumType: SensMontantCompte::class)]
    public readonly SensMontantCompte $sens;

    #[ORM\Column(name: 'compte', type: Types::STRING, length: 32)]
    public readonly string $compte;

    #[ORM\Column(name: 'mois', type: Types::INTEGER)]
    public readonly int $mois;

    #[ORM\Column(name: 'montant', type: Types::DECIMAL, precision: 20, scale: 2)]
    public readonly string $montant;

    /** Nombre de règlements Oracle ; 0 pour le fichier DSI. */
    #[ORM\Column(name: 'nb_lignes', type: Types::INTEGER, options: ['default' => 0])]
    public readonly int $nbLignes;

    /** Libellé Oracle ou DSI, affiché quand le référentiel n'en a pas. */
    #[ORM\Column(name: 'libelle', type: Types::STRING, length: 255, nullable: true)]
    public readonly ?string $libelle;

    #[ORM\Column(name: 'statut', type: Types::STRING, length: 16, options: ['default' => self::A_CLASSER])]
    public readonly string $statut;

    #[ORM\Column(name: 'ligne_srot', type: Types::STRING, length: 10, nullable: true)]
    public readonly ?string $ligneSrot;

    /** Catégorie du référentiel, ou catégorie proposée pour un compte à classer. */
    #[ORM\Column(name: 'categorie', type: Types::STRING, length: 128, nullable: true)]
    public readonly ?string $categorie;

    /** Pourquoi le montant n'est pas compté : motif hors SROT, ou référentiels qui suivent le compte. */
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
