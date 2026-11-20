<?php

declare(strict_types=1);

namespace App\Module\ServiceOperationsFinancieres\Enum;

/**
 * Type de recette pétrolière pour la qualification des transferts 1812-201.
 */
enum TypeRecetteTransfert: string
{
    case IS = 'IS';
    case DIVIDENDES = 'DIVIDENDES';
    case RMP = 'RMP';
    case RMP_GAZ = 'RMP_GAZ';
    case GAZ = 'GAZ';
    case REDEVANCE_SUP = 'REDEVANCE_SUP';
    case PROFIT_OIL = 'PROFIT_OIL';
    case DISCOUNT_BONI = 'DISCOUNT_BONI';
    case PIPES = 'PIPES';
    case NON_QUALIFIE = 'NON_QUALIFIE';
    case NA = 'N/A';

    public function libelle(): string
    {
        return match ($this) {
            self::IS => 'IS',
            self::DIVIDENDES => 'Dividendes',
            self::RMP => 'RMP',
            self::RMP_GAZ => 'RMP gaz',
            self::GAZ => 'Gaz',
            self::REDEVANCE_SUP => 'Redevance superficiaire',
            self::PROFIT_OIL => 'Profit oil',
            self::DISCOUNT_BONI => 'Discount et boni',
            self::PIPES => 'PIPES',
            self::NON_QUALIFIE => 'Non qualifié',
            self::NA => 'N/A',
        };
    }

    /** Rubrique SROT (SPEC §5.1) : IS→103, RMP→261, gaz→265, RS→263, DIV→211, PO→262, bonus→264, pipes→266. */
    public function rubriqueCode(): ?string
    {
        return match ($this) {
            self::IS => '103',
            self::DIVIDENDES => '211',
            self::RMP => '261',
            self::RMP_GAZ, self::GAZ => '265',
            self::REDEVANCE_SUP => '263',
            self::PROFIT_OIL => '262',
            self::DISCOUNT_BONI => '264',
            self::PIPES => '266',
            self::NON_QUALIFIE, self::NA => null,
        };
    }

    /**
     * Résout le type depuis un libellé compte_suivi / feuille pétrole (E-11).
     */
    public static function depuisLibelleCompte(string $libelle): ?self
    {
        $u = mb_strtoupper(trim($libelle));
        if ($u === '') {
            return null;
        }
        if (str_contains($u, 'RMP') && str_contains($u, 'GAZ')) {
            return self::RMP_GAZ;
        }
        // Vente État gaz → code SROT 266 (PIPES), pas 265
        if (str_contains($u, 'VENTE') && str_contains($u, 'GAZ')) {
            return self::PIPES;
        }
        if (str_contains($u, 'CONTROLE') && str_contains($u, 'RMP')) {
            return null;
        }
        if (str_contains($u, 'GAZ') && !str_contains($u, 'RMP')) {
            return self::GAZ;
        }
        if (str_starts_with($u, 'IS') || str_contains($u, 'IS ')) {
            return self::IS;
        }
        if (str_contains($u, 'DIVIDEND')) {
            return self::DIVIDENDES;
        }
        if (str_contains($u, 'RMP')) {
            return self::RMP;
        }
        if (str_contains($u, 'REDEVANCE') || str_contains($u, 'SUPERFICIA')) {
            return self::REDEVANCE_SUP;
        }
        if (str_contains($u, 'PROFIT')) {
            return self::PROFIT_OIL;
        }
        if (str_contains($u, 'DISCOUNT') || str_contains($u, 'BONI')) {
            return self::DISCOUNT_BONI;
        }
        if (str_contains($u, 'PIPE') || str_contains($u, 'AUTRES RECETTES')) {
            return self::PIPES;
        }

        return null;
    }

    public function consolider(): bool
    {
        return $this->rubriqueCode() !== null;
    }
}
