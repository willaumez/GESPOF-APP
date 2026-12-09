<?php

declare(strict_types=1);

namespace App\Module\ServiceOperationsFinancieres\Referentiels\Parametrable\Support;

use App\Shared\Exception\DonneesInvalidesException;

/**
 * Évaluation des expressions de colonnes DERIVEE — liste fermée, jamais d'eval.
 */
final class ExpressionDerivee
{
    /**
     * @param array<string, mixed> $contexte
     * @param array<string, mixed> $parametres
     */
    public static function evaluer(string $expression, array $contexte, array $parametres = []): mixed
    {
        $expr = trim($expression);
        if ($expr === '') {
            return '';
        }

        if (preg_match('/^(\w+)\((.*)\)$/s', $expr, $m) === 1) {
            return self::appliquerFonction($m[1], $m[2], $contexte, $parametres);
        }

        if (str_starts_with($expr, '@')) {
            $cle = substr($expr, 1);
            if (!\array_key_exists($cle, $parametres)) {
                throw new DonneesInvalidesException(sprintf('Paramètre inconnu @%s.', $cle));
            }

            return $parametres[$cle];
        }

        if (preg_match("/^'(.*)'$/s", $expr, $m) === 1) {
            return $m[1];
        }

        if (preg_match('/^-?\d+(\.\d+)?$/', $expr) === 1) {
            return str_contains($expr, '.') ? (float) $expr : (int) $expr;
        }

        return $contexte[$expr] ?? '';
    }

    public static function validerSyntaxe(string $expression): void
    {
        self::evaluer($expression, [], [
            'annee' => 2025,
            'annee2' => '25',
            'prefixe_ad' => 25,
        ]);
    }

    /**
     * @param array<string, mixed> $contexte
     * @param array<string, mixed> $parametres
     */
    private static function appliquerFonction(
        string $fonction,
        string $argsBruts,
        array $contexte,
        array $parametres,
    ): mixed {
        $args = self::decouperArgs($argsBruts);

        return match ($fonction) {
            'ent' => self::ent($args, $contexte, $parametres),
            'droite' => self::droite($args, $contexte, $parametres),
            'gauche' => self::gauche($args, $contexte, $parametres),
            'longueur' => self::longueur($args, $contexte, $parametres),
            'egal' => self::egal($args, $contexte, $parametres),
            'superieur' => self::superieur($args, $contexte, $parametres),
            default => throw new DonneesInvalidesException(sprintf('Fonction inconnue « %s ».', $fonction)),
        };
    }

    /**
     * @return list<string>
     */
    private static function decouperArgs(string $args): array
    {
        if ($args === '') {
            return [];
        }
        $parts = [];
        $buf = '';
        $depth = 0;
        $len = \strlen($args);
        for ($i = 0; $i < $len; ++$i) {
            $ch = $args[$i];
            if ($ch === '(') {
                ++$depth;
                $buf .= $ch;
            } elseif ($ch === ')') {
                --$depth;
                $buf .= $ch;
            } elseif ($ch === ',' && $depth === 0) {
                $parts[] = trim($buf);
                $buf = '';
            } else {
                $buf .= $ch;
            }
        }
        $parts[] = trim($buf);

        return $parts;
    }

    /**
     * @param list<string>         $args
     * @param array<string, mixed> $contexte
     * @param array<string, mixed> $parametres
     */
    private static function ent(array $args, array $contexte, array $parametres): int
    {
        if (\count($args) === 1 && str_contains($args[0], '/')) {
            [$a, $b] = array_map('trim', explode('/', $args[0], 2));
            $x = Valeur::numerique(self::evaluer($a, $contexte, $parametres)) ?? 0.0;
            $n = Valeur::numerique(self::evaluer($b, $contexte, $parametres)) ?? 0.0;
            if ($n == 0.0) {
                throw new DonneesInvalidesException('Division par zéro dans ent().');
            }

            return (int) floor($x / $n);
        }
        throw new DonneesInvalidesException('ent() attend la forme ent(X/n).');
    }

    /**
     * @param list<string>         $args
     * @param array<string, mixed> $contexte
     * @param array<string, mixed> $parametres
     */
    private static function droite(array $args, array $contexte, array $parametres): string
    {
        if (\count($args) !== 2) {
            throw new DonneesInvalidesException('droite(X,n) attend 2 arguments.');
        }
        $s = Valeur::normaliser(self::evaluer($args[0], $contexte, $parametres));
        $n = (int) (Valeur::numerique(self::evaluer($args[1], $contexte, $parametres)) ?? 0);

        return $n <= 0 ? '' : substr($s, -$n);
    }

    /**
     * @param list<string>         $args
     * @param array<string, mixed> $contexte
     * @param array<string, mixed> $parametres
     */
    private static function gauche(array $args, array $contexte, array $parametres): string
    {
        if (\count($args) !== 2) {
            throw new DonneesInvalidesException('gauche(X,n) attend 2 arguments.');
        }
        $s = Valeur::normaliser(self::evaluer($args[0], $contexte, $parametres));
        $n = (int) (Valeur::numerique(self::evaluer($args[1], $contexte, $parametres)) ?? 0);

        return $n <= 0 ? '' : substr($s, 0, $n);
    }

    /**
     * @param list<string>         $args
     * @param array<string, mixed> $contexte
     * @param array<string, mixed> $parametres
     */
    private static function longueur(array $args, array $contexte, array $parametres): int
    {
        if (\count($args) !== 1) {
            throw new DonneesInvalidesException('longueur(X) attend 1 argument.');
        }

        return \strlen(Valeur::normaliser(self::evaluer($args[0], $contexte, $parametres)));
    }

    /**
     * @param list<string>         $args
     * @param array<string, mixed> $contexte
     * @param array<string, mixed> $parametres
     */
    private static function egal(array $args, array $contexte, array $parametres): bool
    {
        if (\count($args) !== 2) {
            throw new DonneesInvalidesException('egal(A,B) attend 2 arguments.');
        }
        $a = mb_strtolower(Valeur::normaliser(self::evaluer($args[0], $contexte, $parametres)));
        $b = mb_strtolower(Valeur::normaliser(self::evaluer($args[1], $contexte, $parametres)));

        return $a === $b;
    }

    /**
     * @param list<string>         $args
     * @param array<string, mixed> $contexte
     * @param array<string, mixed> $parametres
     */
    private static function superieur(array $args, array $contexte, array $parametres): bool
    {
        if (\count($args) !== 2) {
            throw new DonneesInvalidesException('superieur(A,B) attend 2 arguments.');
        }
        $a = Valeur::numerique(self::evaluer($args[0], $contexte, $parametres)) ?? 0.0;
        $b = Valeur::numerique(self::evaluer($args[1], $contexte, $parametres)) ?? 0.0;

        return $a > $b;
    }
}
