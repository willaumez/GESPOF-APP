<?php

declare(strict_types=1);

namespace App\Module\ServiceOperationsFinancieres\Entite\Referentiel;

use App\Module\ServiceOperationsFinancieres\Commun\Support\Montant;
use App\Module\ServiceOperationsFinancieres\Srot\Repository\FicheDepotValeurRepository;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;

/**
 * Valeur datée d'une ligne du modèle Fiche de dépôts (lot 3).
 */
#[ORM\Entity(repositoryClass: FicheDepotValeurRepository::class)]
#[ORM\Table(name: 'sof_fiche_depot_valeur')]
#[ORM\UniqueConstraint(name: 'uniq_sof_fiche_depot_valeur', columns: ['exercice_annee', 'ordre', 'date_valeur'])]
#[ORM\Index(name: 'idx_sof_fiche_depot_valeur_ex', columns: ['exercice_annee', 'date_valeur'])]
class FicheDepotValeur
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column(name: 'id', type: Types::INTEGER)]
    private ?int $id = null;

    #[ORM\Column(name: 'exercice_annee', type: Types::INTEGER)]
    private int $exerciceAnnee;

    #[ORM\Column(name: 'ordre', type: Types::INTEGER)]
    private int $ordre;

    #[ORM\Column(name: 'date_valeur', type: Types::DATE_IMMUTABLE)]
    private \DateTimeImmutable $dateValeur;

    #[ORM\Column(name: 'montant', type: Types::DECIMAL, precision: 20, scale: 2)]
    private string $montant = '0.00';

    public function __construct(
        int $exerciceAnnee,
        int $ordre,
        \DateTimeImmutable $dateValeur,
        string $montant = '0.00',
    ) {
        $this->exerciceAnnee = $exerciceAnnee;
        $this->ordre = $ordre;
        $this->dateValeur = $dateValeur;
        $this->montant = Montant::normaliser($montant);
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getExerciceAnnee(): int
    {
        return $this->exerciceAnnee;
    }

    public function getOrdre(): int
    {
        return $this->ordre;
    }

    public function getDateValeur(): \DateTimeImmutable
    {
        return $this->dateValeur;
    }

    public function getMontant(): string
    {
        return $this->montant;
    }

    public function setMontant(string $montant): static
    {
        $this->montant = Montant::normaliser($montant);

        return $this;
    }
}
