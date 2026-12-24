<?php

declare(strict_types=1);

namespace App\Module\ServiceOperationsFinancieres\Entite\Referentiel;

use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;

/**
 * Paramètre de la chaîne des retenues pension et CNAMGS (une ligne par clé).
 */
#[ORM\Entity]
#[ORM\Table(name: 'sof_retenue_parametre')]
class ParametreRetenue
{
    /** D'où viennent les mouvements des comptes : {@see self::SOURCES}. */
    public const SOURCE = 'source_montants';
    /** Ce que vaut le montant d'un mois : {@see self::MONTANTS}. */
    public const MONTANT = 'montant_retenu';

    public const FICHE = 'FICHE';
    public const ORACLE = 'ORACLE';

    public const SOURCES = [
        self::FICHE => 'Fiche de compte importée',
        self::ORACLE => 'Oracle (IG)',
    ];

    public const CREDITS = 'CREDITS';
    public const CREDITS_MOINS_DEBITS = 'CREDITS_MOINS_DEBITS';

    public const MONTANTS = [
        self::CREDITS => 'Crédits du mois',
        self::CREDITS_MOINS_DEBITS => 'Crédits − débits du mois',
    ];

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
