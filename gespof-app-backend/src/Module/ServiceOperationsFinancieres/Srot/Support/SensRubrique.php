<?php

declare(strict_types=1);

namespace App\Module\ServiceOperationsFinancieres\Srot\Support;

use App\Module\ServiceOperationsFinancieres\Enum\SensMontantCompte;

/**
 * Sens d'un code SROT. Neuf codes (AV à AZ, AAA à AAD) existent dans les deux nomenclatures avec un
 * sens différent : AZ est « Agences comptables » en recettes, « Capital dette extérieure » en
 * dépenses. Pour eux, seul le sens enregistré avec le montant fait foi.
 */
final class SensRubrique
{
    /** @var array<string, array<string, true>>|null */
    private static ?array $codes = null;

    /** Le code existe en recettes et en dépenses. */
    public static function partage(string $code): bool
    {
        return isset(self::codes()['RECETTE'][$code], self::codes()['DEPENSE'][$code]);
    }

    /** Sens d'un code propre à une nomenclature ; $defaut pour un code partagé ou inconnu. */
    public static function pour(string $code, SensMontantCompte $defaut): SensMontantCompte
    {
        $recette = isset(self::codes()['RECETTE'][$code]);

        return match (true) {
            $recette === isset(self::codes()['DEPENSE'][$code]) => $defaut,
            $recette => SensMontantCompte::RECETTE,
            default => SensMontantCompte::DEPENSE,
        };
    }

    /**
     * @return array<string, array<string, true>>
     */
    private static function codes(): array
    {
        if (self::$codes === null) {
            self::$codes = ['RECETTE' => [], 'DEPENSE' => []];
            foreach (NomenclatureSrotLoader::tout() as $sens => $lignes) {
                foreach ($lignes as $l) {
                    if ($l['code'] !== '') {
                        self::$codes[$sens][$l['code']] = true;
                    }
                }
            }
        }

        return self::$codes;
    }
}
