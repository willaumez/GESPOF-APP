<?php

declare(strict_types=1);

namespace App\Module\ServiceOperationsFinancieres\Entite\Referentiel;

use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;

/**
 * Racine à 4 chiffres surveillée : un compte mouvementé sous elle et absent du référentiel est un
 * nouveau correspondant à classer. La catégorie proposée préremplit ce classement.
 */
#[ORM\Entity]
#[ORM\Table(name: 'sof_correspondant_racine')]
class RacineCorrespondant
{
    #[ORM\Id]
    #[ORM\Column(name: 'racine', type: Types::STRING, length: 4)]
    private string $racine;

    #[ORM\ManyToOne(targetEntity: CategorieCorrespondant::class)]
    #[ORM\JoinColumn(name: 'categorie_id', referencedColumnName: 'id', nullable: true)]
    private ?CategorieCorrespondant $categorie = null;

    #[ORM\Column(name: 'actif', type: Types::BOOLEAN, options: ['default' => true])]
    private bool $actif = true;

    public function __construct(string $racine)
    {
        $this->racine = $racine;
    }

    public function getRacine(): string
    {
        return $this->racine;
    }

    public function getCategorie(): ?CategorieCorrespondant
    {
        return $this->categorie;
    }

    public function setCategorie(?CategorieCorrespondant $categorie): static
    {
        $this->categorie = $categorie;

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
