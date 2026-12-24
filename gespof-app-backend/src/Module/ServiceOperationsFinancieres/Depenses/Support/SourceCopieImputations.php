<?php

declare(strict_types=1);

namespace App\Module\ServiceOperationsFinancieres\Depenses\Support;

use Symfony\Component\DependencyInjection\Attribute\AutoconfigureTag;

/**
 * Chaîne qui remplit, en lecture seule, des lignes de rôle CHAINE du modèle Imputations (CSV 42) :
 * retenues pension et CNAMGS, appuis, avances et emprunts. Chaque source ne renvoie que les lignes
 * qu'elle reconnaît ; une ligne qu'aucune source ne reconnaît vaut 0.
 */
#[AutoconfigureTag(self::TAG)]
interface SourceCopieImputations
{
    public const TAG = 'sof.imputations.copie';

    /**
     * @param array<int, array{libelle: string, code_srot: ?string}> $lignes lignes CHAINE du modèle, par numéro
     *
     * @return array<int, list<string>> numéro de ligne → 12 montants (janvier à décembre), lignes reconnues seulement
     */
    public function copieDesLignes(int $annee, array $lignes): array;
}
