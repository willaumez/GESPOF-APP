<?php

declare(strict_types=1);

namespace App\Module\ServiceOperationsFinancieres\Entite\Referentiel;

use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;

/**
 * Titre budgétaire d'une grande nature (2 premiers chiffres d'une nature à 6 chiffres) : la seule grille
 * de titre de GESPOF (table Titre_AB du classeur), pour les avances au budget et pour les crédits
 * délégués, qui diffèrent pour la grande nature 00. La ligne sans grande nature vaut pour « autre ».
 */
#[ORM\Entity]
#[ORM\Table(name: 'sof_titre_grande_nature')]
class TitreGrandeNature
{
    #[ORM\Id]
    #[ORM\GeneratedValue(strategy: 'IDENTITY')]
    #[ORM\Column(name: 'id', type: Types::INTEGER)]
    private ?int $id = null;

    /** @var list<int> grandes natures ; vide : toutes les autres */
    #[ORM\Column(name: 'grandes_natures', type: Types::JSON, options: ['jsonb' => true])]
    private array $grandesNatures = [];

    /**
     * @param list<int> $grandesNatures
     */
    public function __construct(
        array $grandesNatures,
        #[ORM\Column(name: 'titre_avance', type: Types::SMALLINT)]
        private int $titreAvance,
        #[ORM\Column(name: 'titre_credit_delegue', type: Types::SMALLINT)]
        private int $titreCreditDelegue,
        #[ORM\Column(name: 'ordre', type: Types::INTEGER)]
        private int $ordre,
    ) {
        $this->grandesNatures = array_values($grandesNatures);
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    /**
     * @return list<int>
     */
    public function getGrandesNatures(): array
    {
        return array_values(array_map('intval', $this->grandesNatures));
    }

    public function estAutre(): bool
    {
        return $this->grandesNatures === [];
    }

    public function getTitreAvance(): int
    {
        return $this->titreAvance;
    }

    public function getTitreCreditDelegue(): int
    {
        return $this->titreCreditDelegue;
    }

    public function titre(bool $creditDelegue): int
    {
        return $creditDelegue ? $this->titreCreditDelegue : $this->titreAvance;
    }

    public function getOrdre(): int
    {
        return $this->ordre;
    }

    public function modifierTitres(int $titreAvance, int $titreCreditDelegue): self
    {
        $this->titreAvance = $titreAvance;
        $this->titreCreditDelegue = $titreCreditDelegue;

        return $this;
    }
}
