<?php

declare(strict_types=1);

namespace App\Module\ServiceOperationsFinancieres\Entite\Referentiel;

use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;

/**
 * Paramètre de la chaîne des recettes fiscales (une ligne par clé).
 */
#[ORM\Entity]
#[ORM\Table(name: 'sof_fiscal_parametre')]
class ParametreFiscal
{
    /** Début du code des postes des receveurs des impôts (règle « prise en charge de transfert »). */
    public const PREFIXE_POSTE = 'prefixe_poste_receveur';
    /** oui / non : écarter les comptes « contrôle ou contentieux ». */
    public const EXCLURE_CONTROLES = 'exclure_controles_contentieux';
    /** Source de la ligne « recettes à répartir » : {@see self::SOURCES_A_REPARTIR}. */
    public const SOURCE_A_REPARTIR = 'source_ligne_a_repartir';
    /** Ligne SROT des recettes à répartir. */
    public const LIGNE_A_REPARTIR = 'ligne_srot_a_repartir';
    /** Code RF d'une opération sans nature, ou de nature inconnue. */
    public const CODE_RF_A_REPARTIR = 'code_rf_a_repartir';
    /** Code RF des comptes « disponibilité d'ordre » (précomptes TVA du Trésor). */
    public const CODE_RF_DISPONIBILITE_ORDRE = 'code_rf_disponibilite_ordre';

    public const SOURCES_A_REPARTIR = [
        'DRHP' => 'Montant DRHP saisi',
        'CHAINE' => 'Calculé par la chaîne',
    ];

    #[ORM\Id]
    #[ORM\Column(name: 'cle', type: Types::STRING, length: 48)]
    private string $cle;

    #[ORM\Column(name: 'valeur', type: Types::STRING, length: 64)]
    private string $valeur;

    public function __construct(string $cle, string $valeur)
    {
        $this->cle = $cle;
        $this->valeur = $valeur;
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
