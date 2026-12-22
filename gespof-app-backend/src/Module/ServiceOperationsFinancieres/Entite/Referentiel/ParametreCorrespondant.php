<?php

declare(strict_types=1);

namespace App\Module\ServiceOperationsFinancieres\Entite\Referentiel;

use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;

/** Réglage de la chaîne des correspondants. */
#[ORM\Entity]
#[ORM\Table(name: 'sof_correspondant_parametre')]
class ParametreCorrespondant
{
    /** Source des montants : ORACLE ou DSI (fichier importé). */
    public const SOURCE = 'source_montants';

    public function __construct(
        #[ORM\Id]
        #[ORM\Column(name: 'cle', type: Types::STRING, length: 48)]
        private readonly string $cle,
        #[ORM\Column(name: 'valeur', type: Types::STRING, length: 64)]
        private string $valeur,
    ) {
    }

    public function getCle(): string
    {
        return $this->cle;
    }

    public function getValeur(): string
    {
        return $this->valeur;
    }

    public function setValeur(string $valeur): static
    {
        $this->valeur = $valeur;

        return $this;
    }
}
