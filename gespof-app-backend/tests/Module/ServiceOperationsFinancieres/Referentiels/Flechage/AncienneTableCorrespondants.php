<?php

declare(strict_types=1);

namespace App\Tests\Module\ServiceOperationsFinancieres\Referentiels\Flechage;

use App\Module\ServiceOperationsFinancieres\Enum\RoleColonneReferentiel;
use App\Module\ServiceOperationsFinancieres\Enum\VarianteRegle;
use App\Module\ServiceOperationsFinancieres\Referentiels\Parametrable\Support\DefinitionColonne;
use App\Module\ServiceOperationsFinancieres\Referentiels\Parametrable\Support\RegleDecision;
use App\Module\ServiceOperationsFinancieres\Referentiels\Parametrable\Support\TableDecision;

/**
 * Table à colonnes de texte (catégorie, compte) pour les tests de l'ordre et des phrases : celle des
 * correspondants n'est plus amorcée, mais une base ancienne garde ses versions, encore lisibles.
 */
final class AncienneTableCorrespondants
{
    private const REGLES = [
        [100, 'Agences Comptables|ANGT', '', 'AJ'],
        [130, 'Autres Correspondants', '', 'AO'],
        [240, 'Fonds Communs', '4663-278', 'AS'],
        [260, 'Fonds Communs', '', 'AU'],
        [270, 'F.E.R.', '', 'AW'],
        [900, '', '', 'NONE'],
    ];

    public static function table(): TableDecision
    {
        return new TableDecision(
            'CORR_DEPENSES',
            [
                new DefinitionColonne('CATEGORIE', RoleColonneReferentiel::ENTREE, ordre: 1),
                new DefinitionColonne('C_IT', RoleColonneReferentiel::ENTREE, ordre: 2),
                new DefinitionColonne('CODE', RoleColonneReferentiel::SORTIE, ordre: 3),
            ],
            array_map(
                static fn (array $r): RegleDecision => new RegleDecision(
                    $r[0],
                    VarianteRegle::TOUTES,
                    ['CATEGORIE' => $r[1], 'C_IT' => $r[2], 'CODE' => $r[3]],
                    null,
                    sprintf('%05d', $r[0]),
                ),
                self::REGLES,
            ),
        );
    }
}
