<?php

declare(strict_types=1);

namespace App\Module\ServiceOperationsFinancieres\Referentiels\Support\Flechage;

use App\Module\ServiceOperationsFinancieres\Enum\VarianteRegle;
use App\Module\ServiceOperationsFinancieres\Referentiels\Parametrable\Support\LecteurCsvParametrable;
use App\Module\ServiceOperationsFinancieres\Referentiels\Parametrable\Support\Valeur;

/**
 * E-25 — Titre_AB (macro VBA) via table TITRE_AB.
 * Le paramètre CDEL est obligatoire (pas de défaut false).
 */
final class TitreAb
{
    /**
     * @param int|string $nat  nature / grande nature
     * @param bool       $cdel crédit délégué (obligatoire — aligné macro True)
     */
    public static function titre(int|string $nat, bool $cdel): int
    {
        $lecteur = LecteurCsvParametrable::depuisRacineProjet();
        $table = $lecteur->compilerTable('TITRE_AB');
        $res = $table->appliquer(
            [
                'NAT' => $nat,
                'CDEL' => $cdel ? 'vrai' : 'faux',
            ],
            VarianteRegle::COMPAT,
            [
                'annee' => (int) date('Y'),
                'annee2' => date('y'),
                'prefixe_ad' => (int) date('y'),
            ],
        );

        return (int) Valeur::normaliser($res->sorties['TITRE'] ?? '0');
    }
}
