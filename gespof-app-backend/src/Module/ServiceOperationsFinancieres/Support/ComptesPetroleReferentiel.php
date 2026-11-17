<?php

declare(strict_types=1);

namespace App\Module\ServiceOperationsFinancieres\Support;

use App\Module\ServiceOperationsFinancieres\Enum\TypeRecetteTransfert;

/**
 * Source unique des feuilles / couples compte×nature pétrole (SROT p. 26-27).
 */
final class ComptesPetroleReferentiel
{
    /**
     * Toutes les feuilles F1 (1812-201 + 14 couples).
     *
     * @var list<array{compte: string, nature: ?string, libelle: string}>
     */
    public const FEUILLES = [
        ['compte' => '1812-201', 'nature' => null, 'libelle' => 'Transferts pétroliers'],
        ['compte' => '1812-219', 'nature' => '1', 'libelle' => 'IS Transferts'],
        ['compte' => '4781-11', 'nature' => '4', 'libelle' => 'IS Régularisé'],
        ['compte' => '4781-12', 'nature' => '4', 'libelle' => 'IS Contentieux'],
        ['compte' => '4783-1', 'nature' => '23', 'libelle' => 'Dividendes'],
        ['compte' => '4783-2', 'nature' => '23', 'libelle' => 'Dividendes Contentieux'],
        ['compte' => '4783-1', 'nature' => '1', 'libelle' => 'RMP'],
        ['compte' => '4751-101', 'nature' => '4', 'libelle' => 'RMP Gaz'],
        ['compte' => '4783-2', 'nature' => '1', 'libelle' => 'RMP Contentieux'],
        ['compte' => '4783-1', 'nature' => '6', 'libelle' => 'Redevance Superficiaire'],
        ['compte' => '4783-2', 'nature' => '6', 'libelle' => 'Redevance Superficiaire Contentieux'],
        ['compte' => '4751-101', 'nature' => '2', 'libelle' => 'Profit Oil'],
        ['compte' => '4751-101', 'nature' => '3', 'libelle' => 'Discount et Boni'],
        ['compte' => '4751-101', 'nature' => '7', 'libelle' => 'Discount et Boni'],
        ['compte' => '4751-227', 'nature' => '27', 'libelle' => 'Autres recettes pétrolières'],
    ];

    /** @return list<array{compte: string, nature: ?string, libelle: string}> */
    public static function toutesFeuilles(): array
    {
        return self::FEUILLES;
    }

    /** Feuille transferts 1812-201 uniquement. */
    /** @return list<array{compte: string, nature: ?string, libelle: string}> */
    public static function feuille1812201(): array
    {
        return array_values(array_filter(
            self::FEUILLES,
            static fn (array $f): bool => $f['compte'] === '1812-201' && $f['nature'] === null,
        ));
    }

    /** 14 couples compte×nature (hors 1812-201). */
    /** @return list<array{compte: string, nature: ?string, libelle: string}> */
    public static function couplesAutresComptes(): array
    {
        return array_values(array_filter(
            self::FEUILLES,
            static fn (array $f): bool => !($f['compte'] === '1812-201' && $f['nature'] === null),
        ));
    }

    /**
     * Format ExtractionRegistry (nature en int).
     *
     * @return list<array{compte: string, nature: int, libelle: string}>
     */
    public static function couplesPourRegistry(): array
    {
        $out = [];
        foreach (self::couplesAutresComptes() as $f) {
            if ($f['nature'] === null) {
                continue;
            }
            $out[] = [
                'compte' => $f['compte'],
                'nature' => (int) $f['nature'],
                'libelle' => $f['libelle'],
            ];
        }

        return $out;
    }

    public static function typePourLibelle(string $libelle): ?TypeRecetteTransfert
    {
        $depuis = TypeRecetteTransfert::depuisLibelleCompte($libelle);
        if ($depuis instanceof TypeRecetteTransfert) {
            return $depuis;
        }
        // PIPES / Autres recettes pétrolières
        $u = mb_strtoupper(trim($libelle));
        if (str_contains($u, 'AUTRES RECETTES') || str_contains($u, 'PIPE')) {
            return TypeRecetteTransfert::PIPES;
        }

        return null;
    }

    public static function typePourCompteNature(string $compte, ?string $nature): ?TypeRecetteTransfert
    {
        foreach (self::FEUILLES as $f) {
            if ($f['compte'] !== $compte) {
                continue;
            }
            if ($f['nature'] === null) {
                continue;
            }
            if (self::naturesEgales($nature, $f['nature'])) {
                return self::typePourLibelle($f['libelle']);
            }
        }

        return null;
    }

    /**
     * Codes agrégés OP BEAC (VM_REC_BEAC) → type qualification.
     */
    public static function typeDepuisCodeBeac(?string $code): ?TypeRecetteTransfert
    {
        if ($code === null || trim($code) === '') {
            return null;
        }
        $c = strtoupper(trim($code));

        return match ($c) {
            'ISP', 'IS' => TypeRecetteTransfert::IS,
            'DIV', 'DIVIDENDES' => TypeRecetteTransfert::DIVIDENDES,
            'RMP' => TypeRecetteTransfert::RMP,
            'RSU', 'RS' => TypeRecetteTransfert::REDEVANCE_SUP,
            'PRO', 'PROFIT_OIL' => TypeRecetteTransfert::PROFIT_OIL,
            'BON', 'DISCOUNT', 'DISCOUNT_BONI' => TypeRecetteTransfert::DISCOUNT_BONI,
            'PIPES', 'PIPE' => TypeRecetteTransfert::PIPES,
            default => TypeRecetteTransfert::depuisLibelleCompte($c),
        };
    }

    public static function naturesEgales(?string $a, ?string $b): bool
    {
        $na = $a === null ? '' : ltrim(trim($a), '0');
        $nb = $b === null ? '' : ltrim(trim($b), '0');
        if ($na === '') {
            $na = '0';
        }
        if ($nb === '') {
            $nb = '0';
        }

        return $na === $nb;
    }

    public static function cleFeuille(string $compte, ?string $nature): string
    {
        return $nature === null || $nature === ''
            ? $compte
            : $compte.'|'.$nature;
    }
}
