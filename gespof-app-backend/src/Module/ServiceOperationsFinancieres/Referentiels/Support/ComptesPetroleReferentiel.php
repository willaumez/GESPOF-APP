<?php

declare(strict_types=1);

namespace App\Module\ServiceOperationsFinancieres\Referentiels\Support;

use App\Module\ServiceOperationsFinancieres\Enum\TypeRecetteTransfert;

/**
 * Source unique des couples compte×nature pétrole (Suivi Recettes Pétrole › COMPTES).
 * 15 couples : image de référence + compte 1812-201 — fichier `20-comptes-petrole-suivis.csv`.
 *
 * Huit types de recettes : IS, RS, DIV, RMP, PO, PIPES, DISC (Discount et Boni), TRANSFERT.
 *
 * @phpstan-type Feuille array{
 *   compte: string,
 *   nature: ?string,
 *   libelle: string,
 *   type: string,
 *   fichier: string,
 *   actif: bool,
 *   ordre: int
 * }
 */
final class ComptesPetroleReferentiel
{
    /**
     * 15 couples compte × nature (référence métier + 1812-201).
     *
     * @var list<Feuille>
     */
    public const FEUILLES = [
        ['ordre' => 1, 'compte' => '1812-201', 'nature' => null, 'libelle' => 'Transferts pétroliers', 'type' => 'TRANSFERT', 'fichier' => '1812-201', 'actif' => true],
        ['ordre' => 2, 'compte' => '1812-219', 'nature' => '1', 'libelle' => 'IS Transferts', 'type' => 'IS', 'fichier' => '1812-219-1', 'actif' => true],
        ['ordre' => 3, 'compte' => '4781-11', 'nature' => '4', 'libelle' => 'IS Régularisé', 'type' => 'IS', 'fichier' => '4781-11-4', 'actif' => true],
        ['ordre' => 4, 'compte' => '4781-12', 'nature' => '4', 'libelle' => 'IS Contentieux', 'type' => 'IS', 'fichier' => '4781-12-4', 'actif' => true],
        ['ordre' => 5, 'compte' => '4783-1', 'nature' => '23', 'libelle' => 'Dividendes', 'type' => 'Dividendes', 'fichier' => '4783-1-23', 'actif' => true],
        ['ordre' => 6, 'compte' => '4783-2', 'nature' => '23', 'libelle' => 'Dividendes Contentieux', 'type' => 'Dividendes', 'fichier' => '4783-2-23', 'actif' => true],
        ['ordre' => 7, 'compte' => '4783-1', 'nature' => '1', 'libelle' => 'RMP', 'type' => 'RMP', 'fichier' => '4783-1-1', 'actif' => true],
        ['ordre' => 8, 'compte' => '4751-101', 'nature' => '4', 'libelle' => 'RMP Gaz', 'type' => 'RMP', 'fichier' => '4751-101-4', 'actif' => true],
        ['ordre' => 9, 'compte' => '4783-2', 'nature' => '1', 'libelle' => 'RMP Contentieux', 'type' => 'RMP', 'fichier' => '4783-2-1', 'actif' => true],
        ['ordre' => 10, 'compte' => '4783-1', 'nature' => '6', 'libelle' => 'Redevance Superficiaire', 'type' => 'Redevance Superficiaire', 'fichier' => '4783-1-6', 'actif' => true],
        ['ordre' => 11, 'compte' => '4783-2', 'nature' => '6', 'libelle' => 'Redevance Superficiaire Contentieux', 'type' => 'Redevance Superficiaire', 'fichier' => '4783-2-6', 'actif' => true],
        ['ordre' => 12, 'compte' => '4751-101', 'nature' => '2', 'libelle' => 'Profit Oil', 'type' => 'Profit Oil', 'fichier' => '4751-101-2', 'actif' => true],
        ['ordre' => 13, 'compte' => '4751-101', 'nature' => '3', 'libelle' => 'Discount et Boni', 'type' => 'Discount et Boni', 'fichier' => '4751-101-3', 'actif' => true],
        ['ordre' => 14, 'compte' => '4751-101', 'nature' => '7', 'libelle' => 'Discount et Boni', 'type' => 'Discount et Boni', 'fichier' => '4751-101-7', 'actif' => true],
        ['ordre' => 15, 'compte' => '4751-227', 'nature' => '27', 'libelle' => 'Autres recettes pétrolières', 'type' => 'PIPES', 'fichier' => '4751-227-27', 'actif' => true],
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
     * Couples actifs — utilisés pour l'extraction.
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
            'RMP', 'RMP GAZ' => TypeRecetteTransfert::RMP,
            'REDEVANCE SUPERFICIAIRE' => TypeRecetteTransfert::REDEVANCE_SUP,
            'PROFIT OIL' => TypeRecetteTransfert::PROFIT_OIL,
            'DISCOUNT', 'BONI', 'DISCOUNT ET BONI', 'DISCONT ET BONI' => TypeRecetteTransfert::DISCOUNT_BONI,
            'PIPES', 'VENTE GAZ' => TypeRecetteTransfert::PIPES,
            'TRANSFERT', 'TRANSFERTS' => null,
            default => self::typePourLibelle($type),
        };
    }

    /**
     * Code du type de recette (sof_type_recette_petroliere) depuis la colonne TYPE du CSV.
     */
    public static function codeTypeRecettePourTypeCsv(string $type): ?string
    {
        $t = mb_strtoupper(trim($type));

        return match ($t) {
            'IS' => 'IS',
            'DIVIDENDES' => 'DIV',
            'RMP', 'RMP GAZ' => 'RMP',
            'REDEVANCE SUPERFICIAIRE' => 'RS',
            'PROFIT OIL' => 'PO',
            'DISCOUNT', 'BONI', 'DISCOUNT ET BONI', 'DISCONT ET BONI' => 'DISC',
            'PIPES', 'VENTE GAZ' => 'PIPES',
            'TRANSFERT', 'TRANSFERTS' => 'TRANSFERT',
            default => null,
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
     * Clé fichier = compte[-nature] (colonne FICHIER / cle_fichier).
     */
    public static function cleFichier(string $compte, ?string $nature): string
    {
        if ($nature === null || $nature === '') {
            return $compte;
        }

        return $compte.'-'.$nature;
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
            'BON', 'DISCOUNT', 'DISCOUNT_BONI', 'DISC' => TypeRecetteTransfert::DISCOUNT_BONI,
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
