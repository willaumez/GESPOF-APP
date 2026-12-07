<?php

declare(strict_types=1);

namespace App\Module\ServiceOperationsFinancieres\Commun\Support;

/**
 * Normalisation commune des lignes Oracle / Excel (imports SOF).
 */
final class LigneImportUtilitaire
{
    /**
     * @param array<string, mixed> $ligne
     */
    public static function cellule(array $ligne, string $cle): mixed
    {
        $u = strtoupper($cle);
        foreach ($ligne as $k => $v) {
            if (strtoupper((string) $k) === $u) {
                return $v;
            }
        }

        return null;
    }

    public static function texte(mixed $v, int $max = 255): ?string
    {
        if ($v === null) {
            return null;
        }
        $s = trim((string) $v);
        if ($s === '') {
            return null;
        }

        return mb_strlen($s) > $max ? mb_substr($s, 0, $max) : $s;
    }

    public static function montant(mixed $v): string
    {
        if ($v === null || $v === '') {
            return '0.00';
        }
        if (is_int($v) || is_float($v)) {
            return number_format((float) $v, 2, '.', '');
        }
        $s = str_replace([' ', "\xc2\xa0"], '', (string) $v);
        $s = str_replace(',', '.', $s);
        if ($s === '' || !is_numeric($s)) {
            return '0.00';
        }

        return Montant::normaliser($s);
    }

    public static function entier(mixed $v): ?int
    {
        if ($v === null || $v === '') {
            return null;
        }
        if (is_int($v)) {
            return $v;
        }
        $s = trim((string) $v);
        if ($s === '' || !is_numeric($s)) {
            return null;
        }

        return (int) $s;
    }

    public static function parserDate(mixed $v): ?\DateTimeImmutable
    {
        if ($v instanceof \DateTimeInterface) {
            return \DateTimeImmutable::createFromInterface($v);
        }
        if ($v === null || $v === '') {
            return null;
        }
        if (is_numeric($v)) {
            $base = new \DateTimeImmutable('1899-12-30');
            $days = (int) $v;

            return $base->modify('+'.$days.' days');
        }
        $s = trim((string) $v);
        if ($s === '') {
            return null;
        }
        foreach (['Y-m-d', 'd/m/Y', 'd-m-Y', 'm/d/Y'] as $fmt) {
            $d = \DateTimeImmutable::createFromFormat($fmt, $s);
            if ($d instanceof \DateTimeImmutable) {
                return $d;
            }
        }
        $ts = strtotime($s);

        return $ts !== false ? (new \DateTimeImmutable())->setTimestamp($ts) : null;
    }

    /**
     * F6 / CDEL : ne conserver que RESTE_A_PAYER strictement positif.
     */
    public static function cdelRapPositif(string $rap): bool
    {
        return bccomp(Montant::normaliser($rap), '0.00', 2) > 0;
    }

    /**
     * XRAV / avant BOP : les montants RAP négatifs sont conservés (E-08).
     */
    public static function rapXravConserve(mixed $rap): string
    {
        return self::montant($rap);
    }
}