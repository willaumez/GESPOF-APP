<?php

declare(strict_types=1);

namespace App\Module\ServiceOperationsFinancieres\Entite\Recette;

use App\Module\ServiceOperationsFinancieres\Entite\Referentiel\BailleurAppuiEmprunt;
use App\Module\ServiceOperationsFinancieres\Entite\Referentiel\LigneAppuiEmprunt;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;

/**
 * Opération saisie d'une ligne « Saisie » (emprunt, tirage DTS, décaissement d'un bailleur, avance
 * BEAC) : sa date donne le mois. Montant en FCFA, jamais négatif : une correction modifie
 * l'opération, et le journal d'audit garde l'ancienne valeur. Lue et écrite par
 * TraitementAppuisEmpruntsRepository.
 */
#[ORM\Entity]
#[ORM\Table(name: 'sof_appui_operation')]
#[ORM\Index(name: 'idx_sof_appui_operation_mois', columns: ['exercice_annee', 'mois'])]
class OperationAppuiEmprunt
{
    public const SAISIE = 'SAISIE';
    public const REPRISE = 'REPRISE';

    #[ORM\Id]
    #[ORM\GeneratedValue(strategy: 'IDENTITY')]
    #[ORM\Column(name: 'id', type: Types::INTEGER)]
    private ?int $id = null;

    #[ORM\Column(name: 'exercice_annee', type: Types::INTEGER)]
    private int $exerciceAnnee;

    #[ORM\Column(name: 'mois', type: Types::SMALLINT)]
    private int $mois;

    #[ORM\ManyToOne(targetEntity: LigneAppuiEmprunt::class)]
    #[ORM\JoinColumn(name: 'ligne_id', referencedColumnName: 'id', nullable: false)]
    private LigneAppuiEmprunt $ligne;

    #[ORM\ManyToOne(targetEntity: BailleurAppuiEmprunt::class)]
    #[ORM\JoinColumn(name: 'bailleur_id', referencedColumnName: 'id', nullable: true)]
    private ?BailleurAppuiEmprunt $bailleur = null;

    #[ORM\Column(name: 'date_operation', type: Types::DATE_IMMUTABLE)]
    private \DateTimeImmutable $dateOperation;

    /** N° de convention, d'avis de tirage ou de décaissement. */
    #[ORM\Column(name: 'reference', type: Types::STRING, length: 120, options: ['default' => ''])]
    private string $reference = '';

    #[ORM\Column(name: 'montant', type: Types::DECIMAL, precision: 20, scale: 2)]
    private string $montant = '0.00';

    #[ORM\Column(name: 'commentaire', type: Types::TEXT, nullable: true)]
    private ?string $commentaire = null;

    /** SAISIE, ou REPRISE (saisie « Dépenses manuelles » d'avant la chaîne). */
    #[ORM\Column(name: 'origine', type: Types::STRING, length: 10)]
    private string $origine = self::SAISIE;

    #[ORM\Column(name: 'cree_par', type: Types::STRING, length: 255, nullable: true)]
    private ?string $creePar = null;

    #[ORM\Column(name: 'cree_le', type: Types::DATETIME_IMMUTABLE)]
    private \DateTimeImmutable $creeLe;

    #[ORM\Column(name: 'modifie_par', type: Types::STRING, length: 255, nullable: true)]
    private ?string $modifiePar = null;

    #[ORM\Column(name: 'modifie_le', type: Types::DATETIME_IMMUTABLE, nullable: true)]
    private ?\DateTimeImmutable $modifieLe = null;

    private function __construct()
    {
    }

    public function getId(): ?int
    {
        return $this->id;
    }
}
