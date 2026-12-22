<?php

declare(strict_types=1);

namespace App\Module\ServiceOperationsFinancieres\Entite\Recette;

use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;

/**
 * Montant saisi sur une ligne SROT des impôts, par mois :
 *  - AJUSTEMENT : ajouté au montant de la chaîne (motif obligatoire) ;
 *  - REPRISE : total d'un mois saisi avant la chaîne, conservé tant que le chef SOF ne le lève pas
 *    (l'ajustement de reprise vaut ce total moins le montant calculé) ;
 *  - DRHP : recettes à répartir communiquées par la DRHP, reportées si le paramètre de la chaîne le dit.
 */
#[ORM\Entity]
#[ORM\Table(name: 'sof_fiscal_saisie')]
#[ORM\UniqueConstraint(name: 'uniq_sof_fiscal_saisie', columns: ['exercice_annee', 'mois', 'ligne_srot', 'genre'])]
class SaisieFiscale
{
    public const AJUSTEMENT = 'AJUSTEMENT';
    public const REPRISE = 'REPRISE';
    public const DRHP = 'DRHP';

    public const GENRES = [
        self::AJUSTEMENT => 'Ajustement',
        self::REPRISE => 'Reprise d’une saisie',
        self::DRHP => 'Montant DRHP',
    ];

    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column(name: 'id', type: Types::INTEGER)]
    private ?int $id = null;

    #[ORM\Column(name: 'exercice_annee', type: Types::INTEGER)]
    private int $exerciceAnnee;

    #[ORM\Column(name: 'mois', type: Types::INTEGER)]
    private int $mois;

    #[ORM\Column(name: 'ligne_srot', type: Types::STRING, length: 10)]
    private string $ligneSrot;

    #[ORM\Column(name: 'genre', type: Types::STRING, length: 16)]
    private string $genre;

    #[ORM\Column(name: 'montant', type: Types::DECIMAL, precision: 20, scale: 2)]
    private string $montant;

    #[ORM\Column(name: 'motif', type: Types::STRING, length: 500, nullable: true)]
    private ?string $motif = null;

    #[ORM\Column(name: 'saisi_par', type: Types::STRING, length: 255, nullable: true)]
    private ?string $saisiPar = null;

    #[ORM\Column(name: 'saisi_le', type: Types::DATETIME_IMMUTABLE)]
    private \DateTimeImmutable $saisiLe;

    public function getId(): ?int
    {
        return $this->id;
    }
}
