<?php

declare(strict_types=1);

namespace App\Module\ServiceOperationsFinancieres\Entite\Referentiel;

use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;

/**
 * Paramètre de la chaîne des remboursements de TVA (une ligne par clé).
 */
#[ORM\Entity]
#[ORM\Table(name: 'sof_tva_parametre')]
class ParametreTva
{
    /** Règle d'appariement mandat DC ↔ règlement IG : {@see self::APPARIEMENTS}. */
    public const APPARIEMENT = 'appariement';
    /** Ligne SROT d'un mandat émis dans l'exercice. */
    public const LIGNE_COURANTS = 'ligne_srot_courants';
    /** Ligne SROT d'un mandat émis avant l'exercice. */
    public const LIGNE_ARRIERES = 'ligne_srot_arrieres';
    /** Date qui donne le mois : {@see self::RATTACHEMENTS}. */
    public const MOIS_RATTACHEMENT = 'mois_rattachement';

    public const APPARIEMENT_MONTANT = 'MONTANT';
    public const APPARIEMENT_STRICT = 'MONTANT_MATRICULE';

    public const APPARIEMENTS = [
        self::APPARIEMENT_MONTANT => 'Montant seul (classeur Analyse TVA)',
        self::APPARIEMENT_STRICT => 'Montant et matricule (strict)',
    ];

    public const RATTACHEMENT_DC = 'REGLEMENT_DC';
    public const RATTACHEMENT_IG = 'COMPTABILISATION_IG';

    public const RATTACHEMENTS = [
        self::RATTACHEMENT_DC => 'Mois du règlement DC',
        self::RATTACHEMENT_IG => 'Mois de comptabilisation IG',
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
