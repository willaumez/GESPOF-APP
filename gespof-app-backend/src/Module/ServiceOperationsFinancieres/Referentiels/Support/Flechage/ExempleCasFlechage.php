<?php

declare(strict_types=1);

namespace App\Module\ServiceOperationsFinancieres\Referentiels\Support\Flechage;

/**
 * Un cas de test ou une opération en quelques mots, pour les exemples de l'effet d'une
 * modification : « exercice, titre 3, nature 613100 ». Pur.
 */
final class ExempleCasFlechage
{
    /**
     * @param array<string, mixed> $entrees
     */
    public static function texte(string $table, array $entrees): string
    {
        $v = static fn (string $col): string => trim((string) ($entrees[$col] ?? ''));

        $parties = match ($table) {
            'REGLEMENTS' => [
                strtoupper($v('TYPE')) === 'ANT' ? 'antérieur' : 'exercice',
                $v('TITRE') !== '' ? 'titre '.$v('TITRE') : '',
                $v('NAT') !== '' ? 'nature '.$v('NAT') : '',
                $v('CATEG') !== '' && strtoupper($v('CATEG')) !== 'REG' ? 'poste '.$v('CATEG') : '',
            ],
            'ABCD' => [
                $v('C_IT') !== '' ? 'compte '.$v('C_IT') : '',
                $v('C_NAT') !== '' ? 'nature IG '.$v('C_NAT') : '',
            ],
            'CORR_DEPENSES', 'CORR_RECETTES' => [
                $v('CATEGORIE') !== '' ? '« '.$v('CATEGORIE').' »' : '',
                $v('C_IT') !== '' ? 'compte '.$v('C_IT') : '',
            ],
            'CDEL_CODE' => [
                mb_strtolower($v('EXERCICE')) === 'courant' ? "de l'exercice" : 'antérieur',
                $v('C_NOP') !== '' ? "nature d'opération ".$v('C_NOP') : '',
            ],
            'TITRE_AB' => [
                mb_strtolower($v('CDEL')) === 'vrai' ? 'crédit délégué' : 'avance',
                $v('NAT') !== '' ? 'nature '.$v('NAT') : '',
            ],
            'TITRE_AVANCES' => [
                $v('C_NAT') !== '' ? 'nature IG '.$v('C_NAT') : '',
                $v('CODE') !== '' ? 'ligne '.$v('CODE') : 'sans ligne SROT',
            ],
            'CDEL_EXERCICE' => [$v('C_REF1') !== '' ? "n° d'AD ".$v('C_REF1') : ''],
            default => [],
        };

        return implode(', ', array_values(array_filter($parties, static fn (string $p): bool => $p !== '')));
    }
}
