<?php

declare(strict_types=1);

namespace App\Module\ServiceOperationsFinancieres\Entite\Recette;

use App\Module\ServiceOperationsFinancieres\Entite\Referentiel\LigneAppuiEmprunt;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;

/**
 * « Néant confirmé » : l'agent confirme qu'une ligne n'a rien pour un mois (pas d'état, pas
 * d'opération). Tracé (auteur, date). Lue et écrite par TraitementAppuisEmpruntsRepository.
 */
#[ORM\Entity]
#[ORM\Table(name: 'sof_appui_confirmation')]
#[ORM\UniqueConstraint(name: 'uniq_sof_appui_confirmation', columns: ['ligne_id', 'exercice_annee', 'mois'])]
class ConfirmationAppuiEmprunt
{
    #[ORM\Id]
    #[ORM\GeneratedValue(strategy: 'IDENTITY')]
    #[ORM\Column(name: 'id', type: Types::INTEGER)]
    private ?int $id = null;

    #[ORM\ManyToOne(targetEntity: LigneAppuiEmprunt::class)]
    #[ORM\JoinColumn(name: 'ligne_id', referencedColumnName: 'id', nullable: false)]
    private LigneAppuiEmprunt $ligne;

    #[ORM\Column(name: 'exercice_annee', type: Types::INTEGER)]
    private int $exerciceAnnee;

    #[ORM\Column(name: 'mois', type: Types::SMALLINT)]
    private int $mois;

    #[ORM\Column(name: 'confirme_par', type: Types::STRING, length: 255, nullable: true)]
    private ?string $confirmePar = null;

    #[ORM\Column(name: 'confirme_le', type: Types::DATETIME_IMMUTABLE)]
    private \DateTimeImmutable $confirmeLe;

    private function __construct()
    {
    }

    public function getId(): ?int
    {
        return $this->id;
    }
}
