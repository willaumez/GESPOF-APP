<?php

declare(strict_types=1);

namespace App\Module\ServiceOperationsFinancieres\Entite\Recette;

use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;

/**
 * Décision de l'agent sur un mandat de remboursement de TVA. Rattachée à l'exercice et à la clé du
 * mandat : elle survit à toutes les relances, même si Oracle ne renvoie plus le mandat un temps.
 */
#[ORM\Entity]
#[ORM\Table(name: 'sof_tva_decision')]
#[ORM\UniqueConstraint(name: 'uniq_sof_tva_decision_mandat', columns: ['exercice_annee', 'cle_mandat'])]
class DecisionTva
{
    /** Le mandat ne compte pas (motif obligatoire). */
    public const ECARTER = 'ECARTER';
    /** L'appariement est défait : ne pas en chercher un autre. */
    public const DESAPPARIER = 'DESAPPARIER';
    /** Règlement IG choisi (`cleReglement`). */
    public const APPARIER = 'APPARIER';

    #[ORM\Id]
    #[ORM\GeneratedValue(strategy: 'IDENTITY')]
    #[ORM\Column(name: 'id', type: Types::INTEGER)]
    private ?int $id = null;

    #[ORM\Column(name: 'exercice_annee', type: Types::INTEGER)]
    private int $exerciceAnnee;

    #[ORM\Column(name: 'cle_mandat', type: Types::STRING, length: 64)]
    private string $cleMandat;

    #[ORM\Column(name: 'decision', type: Types::STRING, length: 16)]
    private string $decision;

    #[ORM\Column(name: 'cle_reglement', type: Types::STRING, length: 64, nullable: true)]
    private ?string $cleReglement = null;

    #[ORM\Column(name: 'motif', type: Types::STRING, length: 500, nullable: true)]
    private ?string $motif = null;

    #[ORM\Column(name: 'decide_par', type: Types::STRING, length: 255, nullable: true)]
    private ?string $decidePar = null;

    #[ORM\Column(name: 'decide_le', type: Types::DATETIME_IMMUTABLE)]
    private \DateTimeImmutable $decideLe;
}
