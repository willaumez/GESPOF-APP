<?php

declare(strict_types=1);

namespace App\Module\ServiceOperationsFinancieres\Referentiels\Support;

use App\Module\ServiceOperationsFinancieres\Enum\TypeRecetteTransfert;

/**
 * Source unique des couples compte×nature pétrole (Suivi Recettes Pétrole › COMPTES).
 * 39 couples, tous actifs (Suivi Recettes Pétrole › COMPTES) — fichier `20-comptes-petrole-suivis.csv`.
 * « Actif » vaut pour toutes les périodes : pas de dates de validité.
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
     * 39 couples compte × nature : les 15 de la référence métier (dont 1812-201), puis les 24
     * comptes 4781-5x / 4783-5x / 4751 qui portent les recettes depuis 2022.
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
        ['ordre' => 16, 'compte' => '4781-51', 'nature' => '4', 'libelle' => 'IS Régularisé', 'type' => 'IS', 'fichier' => '4781-51-4', 'actif' => true],
        ['ordre' => 17, 'compte' => '4781-52', 'nature' => '4', 'libelle' => 'IS Contentieux Courant', 'type' => 'IS', 'fichier' => '4781-52-4', 'actif' => true],
        ['ordre' => 18, 'compte' => '4781-53', 'nature' => '4', 'libelle' => 'IS Contentieux Antérieur', 'type' => 'IS', 'fichier' => '4781-53-4', 'actif' => true],
        ['ordre' => 19, 'compte' => '4781-54', 'nature' => '4', 'libelle' => 'IS Pénalités Courant', 'type' => 'IS', 'fichier' => '4781-54-4', 'actif' => true],
        ['ordre' => 20, 'compte' => '4781-55', 'nature' => '4', 'libelle' => 'IS Pénalités Antérieur', 'type' => 'IS', 'fichier' => '4781-55-4', 'actif' => true],
        ['ordre' => 21, 'compte' => '4783-51', 'nature' => '1', 'libelle' => 'RMP', 'type' => 'RMP', 'fichier' => '4783-51-1', 'actif' => true],
        ['ordre' => 22, 'compte' => '4783-51', 'nature' => '6', 'libelle' => 'Redevance Superficiaire', 'type' => 'Redevance Superficiaire', 'fichier' => '4783-51-6', 'actif' => true],
        ['ordre' => 23, 'compte' => '4783-51', 'nature' => '23', 'libelle' => 'Dividendes', 'type' => 'Dividendes', 'fichier' => '4783-51-23', 'actif' => true],
        ['ordre' => 24, 'compte' => '4783-51', 'nature' => '21', 'libelle' => 'Dividendes', 'type' => 'Dividendes', 'fichier' => '4783-51-21', 'actif' => true],
        ['ordre' => 25, 'compte' => '4783-52', 'nature' => '1', 'libelle' => 'RMP Contentieux Courant', 'type' => 'RMP', 'fichier' => '4783-52-1', 'actif' => true],
        ['ordre' => 26, 'compte' => '4783-53', 'nature' => '1', 'libelle' => 'RMP Contentieux Antérieur', 'type' => 'RMP', 'fichier' => '4783-53-1', 'actif' => true],
        ['ordre' => 27, 'compte' => '4783-54', 'nature' => '1', 'libelle' => 'RMP Pénalités Courant', 'type' => 'RMP', 'fichier' => '4783-54-1', 'actif' => true],
        ['ordre' => 28, 'compte' => '4783-55', 'nature' => '1', 'libelle' => 'RMP Pénalites Antérieur', 'type' => 'RMP', 'fichier' => '4783-55-1', 'actif' => true],
        ['ordre' => 29, 'compte' => '4783-52', 'nature' => '6', 'libelle' => 'Redevance Superficiaire Contentieux Courant', 'type' => 'Redevance Superficiaire', 'fichier' => '4783-52-6', 'actif' => true],
        ['ordre' => 30, 'compte' => '4783-53', 'nature' => '6', 'libelle' => 'Redevance Superficiaire Contentieux Antérieur', 'type' => 'Redevance Superficiaire', 'fichier' => '4783-53-6', 'actif' => true],
        ['ordre' => 31, 'compte' => '4783-54', 'nature' => '6', 'libelle' => 'Redevance Superficiaire Pénalités Courant', 'type' => 'Redevance Superficiaire', 'fichier' => '4783-54-6', 'actif' => true],
        ['ordre' => 32, 'compte' => '4783-55', 'nature' => '6', 'libelle' => 'Redevance Superficiaire Pénalites Antérieur', 'type' => 'Redevance Superficiaire', 'fichier' => '4783-55-6', 'actif' => true],
        ['ordre' => 33, 'compte' => '4783-52', 'nature' => '23', 'libelle' => 'Dividendes Contentieux Courant', 'type' => 'Dividendes', 'fichier' => '4783-52-23', 'actif' => true],
        ['ordre' => 34, 'compte' => '4783-53', 'nature' => '23', 'libelle' => 'Dividendes Contentieux Antérieur', 'type' => 'Dividendes', 'fichier' => '4783-53-23', 'actif' => true],
        ['ordre' => 35, 'compte' => '4783-54', 'nature' => '23', 'libelle' => 'Dividendes Pénalités Courant', 'type' => 'Dividendes', 'fichier' => '4783-54-23', 'actif' => true],
        ['ordre' => 36, 'compte' => '4783-55', 'nature' => '23', 'libelle' => 'Dividendes Pénalites Antérieur', 'type' => 'Dividendes', 'fichier' => '4783-55-23', 'actif' => true],
        ['ordre' => 37, 'compte' => '4751-227', 'nature' => '2', 'libelle' => 'Controle RMP', 'type' => 'RMP', 'fichier' => '4751-227-2', 'actif' => true],
        ['ordre' => 38, 'compte' => '4751-101', 'nature' => '48', 'libelle' => 'Autres recettes pétrolières', 'type' => 'PIPES', 'fichier' => '4751-101-48', 'actif' => true],
        ['ordre' => 39, 'compte' => '4751-101', 'nature' => '83', 'libelle' => 'Vente Etat Gaz', 'type' => 'PIPES', 'fichier' => '4751-101-83', 'actif' => true],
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

    /** Code du type « compte de transfert » (à qualifier ; ex. 1812-201, d’autres possibles). */
    public const TYPE_TRANSFERT = 'TRANSFERT';

    public static function estCompteTransfert(string $type): bool
    {
        return mb_strtoupper(trim($type)) === self::TYPE_TRANSFERT;
    }

    /**
     * Comptes de transfert (type TRANSFERT) — ex. 1812-201 ; d’autres comptes peuvent s’y ajouter.
     *
     * @return list<array{compte: string, nature: ?string, libelle: string}>
     */
    public static function comptesTransfert(): array
    {
        return self::feuillesParRole(true);
    }

    /** @deprecated Utiliser comptesTransfert() — le compte 1812-201 n’est plus le seul transfert possible. */
    /** @return list<array{compte: string, nature: ?string, libelle: string}> */
    public static function feuille1812201(): array
    {
        return self::comptesTransfert();
    }

    /**
     * Comptes de recettes (tous les couples actifs hors type TRANSFERT).
     *
     * @return list<array{compte: string, nature: ?string, libelle: string}>
     */
    public static function couplesAutresComptes(): array
    {
        return self::feuillesParRole(false);
    }

    /**
     * @return list<array{compte: string, nature: ?string, libelle: string}>
     */
    private static function feuillesParRole(bool $transfert): array
    {
        $out = [];
        foreach (self::FEUILLES as $f) {
            if (!$f['actif'] || self::estCompteTransfert($f['type']) !== $transfert) {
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
     * Clé de bloc RD Model = compte + « N » + nature sur 2 chiffres (ex. 4781-11 × 4 → 4781-11N04).
     */
    public static function cleBloc(string $compte, ?string $nature): string
    {
        if ($nature === null || trim($nature) === '') {
            return $compte;
        }

        return $compte.'N'.str_pad(trim($nature), 2, '0', \STR_PAD_LEFT);
    }

    /**
     * Clé de bloc d’un type : premier couple actif hors comptes 1812 (sinon premier couple du type).
     *
     * @param list<array{compte: string, nature: ?string, type: string, ...}> $couples
     */
    public static function cleBlocPourType(string $type, array $couples): ?string
    {
        $type = mb_strtoupper(trim($type));
        $candidats = [];
        foreach ($couples as $c) {
            if (mb_strtoupper((string) ($c['type'] ?? '')) !== $type) {
                continue;
            }
            $candidats[] = $c;
        }
        if ($candidats === []) {
            return null;
        }
        foreach ($candidats as $c) {
            if (!str_starts_with((string) $c['compte'], '1812')) {
                return self::cleBloc((string) $c['compte'], $c['nature'] ?? null);
            }
        }

        return self::cleBloc((string) $candidats[0]['compte'], $candidats[0]['nature'] ?? null);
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
