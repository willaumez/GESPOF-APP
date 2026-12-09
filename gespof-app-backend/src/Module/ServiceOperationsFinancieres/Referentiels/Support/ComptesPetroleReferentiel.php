<?php

declare(strict_types=1);

namespace App\Module\ServiceOperationsFinancieres\Referentiels\Support;

use App\Module\ServiceOperationsFinancieres\Enum\TypeRecetteTransfert;

/**
 * Source unique des couples compte×nature pétrole (Suivi Recettes Pétrole › COMPTES).
 * 39 couples dont 31 actifs en 2025 — fichier `20-comptes-petrole-suivis.csv`.
 *
 * @phpstan-type Feuille array{
 *   compte: string,
 *   nature: ?string,
 *   libelle: string,
 *   type: string,
 *   actif: bool,
 *   ordre: int
 * }
 */
final class ComptesPetroleReferentiel
{
    /**
     * 39 couples compte × nature (actif = colonne ACTIF du classeur 2025).
     *
     * @var list<Feuille>
     */
    public const FEUILLES = [
        ['ordre' => 1, 'compte' => '1812-219', 'nature' => '1', 'libelle' => 'IS Transferts BGFI', 'type' => 'IS', 'actif' => true],
        ['ordre' => 2, 'compte' => '1812-201', 'nature' => null, 'libelle' => 'IS Tansferts', 'type' => 'IS', 'actif' => true],
        ['ordre' => 3, 'compte' => '4781-11', 'nature' => '4', 'libelle' => 'IS Régularisé', 'type' => 'IS', 'actif' => false],
        ['ordre' => 4, 'compte' => '4781-12', 'nature' => '4', 'libelle' => 'IS Contentieux', 'type' => 'IS', 'actif' => false],
        ['ordre' => 5, 'compte' => '4783-1', 'nature' => '23', 'libelle' => 'Dividendes', 'type' => 'Dividendes', 'actif' => false],
        ['ordre' => 6, 'compte' => '4783-2', 'nature' => '23', 'libelle' => 'Dividendes Contentieux', 'type' => 'Dividendes', 'actif' => false],
        ['ordre' => 7, 'compte' => '4783-1', 'nature' => '1', 'libelle' => 'RMP', 'type' => 'RMP', 'actif' => false],
        ['ordre' => 8, 'compte' => '4751-101', 'nature' => '4', 'libelle' => 'RMP Gaz', 'type' => 'RMP Gaz', 'actif' => true],
        ['ordre' => 9, 'compte' => '4751-101', 'nature' => '83', 'libelle' => 'Vente Etat Gaz', 'type' => 'Vente Gaz', 'actif' => true],
        ['ordre' => 10, 'compte' => '4751-101', 'nature' => '48', 'libelle' => 'Autres recettes pétrolières', 'type' => 'PIPES', 'actif' => true],
        ['ordre' => 11, 'compte' => '4783-2', 'nature' => '1', 'libelle' => 'RMP Contentieux', 'type' => 'RMP', 'actif' => false],
        ['ordre' => 12, 'compte' => '4783-1', 'nature' => '6', 'libelle' => 'Redevance Superficiaire', 'type' => 'Redevance Superficiaire', 'actif' => false],
        ['ordre' => 13, 'compte' => '4783-2', 'nature' => '6', 'libelle' => 'Redevance Superficiaire Contentieux', 'type' => 'Redevance Superficiaire', 'actif' => false],
        ['ordre' => 14, 'compte' => '4751-101', 'nature' => '2', 'libelle' => 'Profit Oil', 'type' => 'Profit Oil', 'actif' => true],
        ['ordre' => 15, 'compte' => '4751-101', 'nature' => '3', 'libelle' => 'Discount', 'type' => 'Discount', 'actif' => true],
        ['ordre' => 16, 'compte' => '4751-101', 'nature' => '7', 'libelle' => 'Boni', 'type' => 'Boni', 'actif' => true],
        ['ordre' => 17, 'compte' => '4751-227', 'nature' => '2', 'libelle' => 'Controle RMP', 'type' => 'Controle RMP', 'actif' => true],
        ['ordre' => 18, 'compte' => '4751-227', 'nature' => '27', 'libelle' => 'Autres recettes pétrolières', 'type' => 'PIPES', 'actif' => true],
        ['ordre' => 19, 'compte' => '4781-51', 'nature' => '4', 'libelle' => 'IS Régularisé', 'type' => 'IS', 'actif' => true],
        ['ordre' => 20, 'compte' => '4781-52', 'nature' => '4', 'libelle' => 'IS Contentieux Courant', 'type' => 'IS', 'actif' => true],
        ['ordre' => 21, 'compte' => '4781-53', 'nature' => '4', 'libelle' => 'IS Contentieux Antérieur', 'type' => 'IS', 'actif' => true],
        ['ordre' => 22, 'compte' => '4781-54', 'nature' => '4', 'libelle' => 'IS Pénalités Courant', 'type' => 'IS', 'actif' => true],
        ['ordre' => 23, 'compte' => '4781-55', 'nature' => '4', 'libelle' => 'IS Pénalités Antérieur', 'type' => 'IS', 'actif' => true],
        ['ordre' => 24, 'compte' => '4783-51', 'nature' => '1', 'libelle' => 'RMP', 'type' => 'RMP', 'actif' => true],
        ['ordre' => 25, 'compte' => '4783-51', 'nature' => '6', 'libelle' => 'Redevance Superficiaire', 'type' => 'Redevance Superficiaire', 'actif' => true],
        ['ordre' => 26, 'compte' => '4783-51', 'nature' => '23', 'libelle' => 'Dividendes', 'type' => 'Dividendes', 'actif' => true],
        ['ordre' => 27, 'compte' => '4783-51', 'nature' => '21', 'libelle' => 'Dividendes', 'type' => 'Dividendes', 'actif' => true],
        ['ordre' => 28, 'compte' => '4783-52', 'nature' => '1', 'libelle' => 'RMP Contentieux Courant', 'type' => 'RMP', 'actif' => true],
        ['ordre' => 29, 'compte' => '4783-53', 'nature' => '1', 'libelle' => 'RMP Contentieux Antérieur', 'type' => 'RMP', 'actif' => true],
        ['ordre' => 30, 'compte' => '4783-54', 'nature' => '1', 'libelle' => 'RMP Pénalités Courant', 'type' => 'RMP', 'actif' => true],
        ['ordre' => 31, 'compte' => '4783-55', 'nature' => '1', 'libelle' => 'RMP Pénalites Antérieur', 'type' => 'RMP', 'actif' => true],
        ['ordre' => 32, 'compte' => '4783-52', 'nature' => '6', 'libelle' => 'Redevance Superficiaire Contentieux Courant', 'type' => 'Redevance Superficiaire', 'actif' => true],
        ['ordre' => 33, 'compte' => '4783-53', 'nature' => '6', 'libelle' => 'Redevance Superficiaire Contentieux Antérieur', 'type' => 'Redevance Superficiaire', 'actif' => true],
        ['ordre' => 34, 'compte' => '4783-54', 'nature' => '6', 'libelle' => 'Redevance Superficiaire Pénalités Courant', 'type' => 'Redevance Superficiaire', 'actif' => true],
        ['ordre' => 35, 'compte' => '4783-55', 'nature' => '6', 'libelle' => 'Redevance Superficiaire Pénalites Antérieur', 'type' => 'Redevance Superficiaire', 'actif' => true],
        ['ordre' => 36, 'compte' => '4783-52', 'nature' => '23', 'libelle' => 'Dividendes Contentieux Courant', 'type' => 'Dividendes', 'actif' => true],
        ['ordre' => 37, 'compte' => '4783-53', 'nature' => '23', 'libelle' => 'Dividendes Contentieux Antérieur', 'type' => 'Dividendes', 'actif' => true],
        ['ordre' => 38, 'compte' => '4783-54', 'nature' => '23', 'libelle' => 'Dividendes Pénalités Courant', 'type' => 'Dividendes', 'actif' => true],
        ['ordre' => 39, 'compte' => '4783-55', 'nature' => '23', 'libelle' => 'Dividendes Pénalites Antérieur', 'type' => 'Dividendes', 'actif' => true],
    ];

    /** @return list<array{compte: string, nature: ?string, libelle: string}> */
    public static function toutesFeuilles(): array
    {
        return self::feuillesActives();
    }

    /** @return list<Feuille> */
    public static function toutesCouples(): array
    {
        return self::FEUILLES;
    }

    /**
     * Couples actifs 2025 (31) — utilisés pour l'extraction.
     *
     * @return list<array{compte: string, nature: ?string, libelle: string}>
     */
    public static function feuillesActives(): array
    {
        $out = [];
        foreach (self::FEUILLES as $f) {
            if (!$f['actif']) {
                continue;
            }
            $out[] = [
                'compte' => $f['compte'],
                'nature' => $f['nature'],
                'libelle' => $f['libelle'],
            ];
        }

        return $out;
    }

    /** Feuille transferts 1812-201 uniquement. */
    /** @return list<array{compte: string, nature: ?string, libelle: string}> */
    public static function feuille1812201(): array
    {
        return array_values(array_filter(
            self::feuillesActives(),
            static fn (array $f): bool => $f['compte'] === '1812-201' && $f['nature'] === null,
        ));
    }

    /** Couples compte×nature actifs hors 1812-201. */
    /** @return list<array{compte: string, nature: ?string, libelle: string}> */
    public static function couplesAutresComptes(): array
    {
        return array_values(array_filter(
            self::feuillesActives(),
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
        $u = mb_strtoupper(trim($libelle));
        if (str_contains($u, 'AUTRES RECETTES') || str_contains($u, 'PIPE')) {
            return TypeRecetteTransfert::PIPES;
        }

        return null;
    }

    public static function typePourTypeCsv(string $type): ?TypeRecetteTransfert
    {
        $t = mb_strtoupper(trim($type));

        return match ($t) {
            'IS' => TypeRecetteTransfert::IS,
            'DIVIDENDES' => TypeRecetteTransfert::DIVIDENDES,
            'RMP' => TypeRecetteTransfert::RMP,
            'RMP GAZ' => TypeRecetteTransfert::RMP_GAZ,
            'REDEVANCE SUPERFICIAIRE' => TypeRecetteTransfert::REDEVANCE_SUP,
            'PROFIT OIL' => TypeRecetteTransfert::PROFIT_OIL,
            'DISCOUNT', 'BONI' => TypeRecetteTransfert::DISCOUNT_BONI,
            'PIPES', 'VENTE GAZ' => TypeRecetteTransfert::PIPES,
            // Controle RMP : code SROT à confirmer avec le SOF
            'CONTROLE RMP' => null,
            default => self::typePourLibelle($type),
        };
    }

    public static function typePourCompteNature(string $compte, ?string $nature): ?TypeRecetteTransfert
    {
        foreach (self::FEUILLES as $f) {
            if ($f['compte'] !== $compte) {
                continue;
            }
            if ($f['nature'] === null && ($nature === null || $nature === '')) {
                return self::typePourTypeCsv($f['type']);
            }
            if ($f['nature'] !== null && self::naturesEgales($nature, $f['nature'])) {
                return self::typePourTypeCsv($f['type']);
            }
        }

        return null;
    }

    public static function codeSrotPourTypeCsv(string $type): ?string
    {
        return self::typePourTypeCsv($type)?->rubriqueCode();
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
