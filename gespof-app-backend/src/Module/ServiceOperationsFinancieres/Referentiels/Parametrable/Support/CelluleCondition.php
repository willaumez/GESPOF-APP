<?php

declare(strict_types=1);

namespace App\Module\ServiceOperationsFinancieres\Referentiels\Parametrable\Support;

/**
 * Test d'une cellule de condition de règle (ENTREE / DERIVEE).
 */
final class CelluleCondition
{
    public static function correspond(string $cellule, mixed $valeur): bool
    {
        $c = trim($cellule);
        if ($c === '' || $c === '*') {
            return true;
        }

        $neg = str_starts_with($c, '!');
        if ($neg) {
            $c = substr($c, 1);
        }

        $v = Valeur::normaliser($valeur);
        $ok = self::testerPositif($c, $v);

        return $neg ? !$ok : $ok;
    }

    public static function validerSyntaxe(string $cellule): void
    {
        $c = trim($cellule);
        if ($c === '' || $c === '*') {
            return;
        }
        if (str_starts_with($c, '!')) {
            $c = substr($c, 1);
        }
        if (preg_match('/^(<=|>=|<|>)\s*-?\d+(?:\.\d+)?$/', $c) === 1) {
            return;
        }
        if (preg_match('/^-?\d+\.\.-?\d+$/', $c) === 1) {
            return;
        }
        // liste A|B|… ou vrai/faux ou littéral
    }

    private static function testerPositif(string $c, string $v): bool
    {
        if (preg_match('/^(<=|>=|<|>)\s*(-?\d+(?:\.\d+)?)$/', $c, $m) === 1) {
            $x = Valeur::numerique($v);
            if ($x === null) {
                return false;
            }
            $seuil = (float) $m[2];

            return match ($m[1]) {
                '<' => $x < $seuil,
                '<=' => $x <= $seuil,
                '>' => $x > $seuil,
                '>=' => $x >= $seuil,
                default => false,
            };
        }

        if (preg_match('/^(-?\d+)\.\.(-?\d+)$/', $c, $m) === 1) {
            $x = Valeur::numerique($v);
            if ($x === null) {
                return false;
            }

            return $x >= (float) $m[1] && $x <= (float) $m[2];
        }

        $parties = array_map(
            static fn (string $p): string => mb_strtolower(trim($p)),
            explode('|', $c),
        );

        return \in_array(mb_strtolower($v), $parties, true);
    }
}
