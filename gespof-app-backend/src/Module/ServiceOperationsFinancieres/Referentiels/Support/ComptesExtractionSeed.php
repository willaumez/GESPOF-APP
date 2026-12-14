<?php

declare(strict_types=1);

namespace App\Module\ServiceOperationsFinancieres\Referentiels\Support;

use App\Module\ServiceOperationsFinancieres\Enum\FamilleCompteExtraction;

/**
 * Valeurs de départ du référentiel comptes d'extraction (constantes migrées).
 * Non-régression : 15 couples pétrole = ComptesPetroleReferentiel::FEUILLES (CSV 20).
 *
 * @phpstan-type LigneSeed array{
 *   famille: FamilleCompteExtraction,
 *   compte: string,
 *   nature: ?string,
 *   libelle: string,
 *   type: ?string,
 *   code_srot: ?string,
 *   fichier?: ?string,
 *   bancaire_seulement?: bool,
 *   regroupement?: ?string,
 *   actif?: bool,
 *   ordre?: int
 * }
 */
final class ComptesExtractionSeed
{
    /**
     * @return list<LigneSeed>
     */
    public static function toutes(): array
    {
        return [
            ...self::petrole(),
            ...self::tva(),
            ...self::avances(),
            ...self::creditsDelegues(),
            ...self::recettesFiscales(),
            ...self::mouvementsFonds(),
            ...self::fichesComptes(),
            ...self::deversements(),
        ];
    }

    /**
     * 15 couples — miroir exact de ComptesPetroleReferentiel::FEUILLES.
     *
     * @return list<LigneSeed>
     */
    public static function petrole(): array
    {
        $out = [];
        foreach (ComptesPetroleReferentiel::FEUILLES as $f) {
            $type = ComptesPetroleReferentiel::typePourTypeCsv($f['type']);
            $out[] = [
                'famille' => FamilleCompteExtraction::PETROLE,
                'compte' => $f['compte'],
                'nature' => $f['nature'],
                'libelle' => $f['libelle'],
                'type' => $type?->value ?? ($f['type'] !== '' ? $f['type'] : null),
                'code_srot' => ComptesPetroleReferentiel::codeSrotPourTypeCsv($f['type']),
                'fichier' => $f['fichier'],
                'actif' => $f['actif'],
                'ordre' => $f['ordre'],
            ];
        }

        return $out;
    }

    /** @return list<LigneSeed> */
    public static function tva(): array
    {
        return [[
            'famille' => FamilleCompteExtraction::TVA,
            'compte' => '4781-31',
            'nature' => '81',
            'libelle' => 'Règlements TVA IG',
            'type' => null,
            'code_srot' => null,
            'ordre' => 0,
        ]];
    }

    /** @return list<LigneSeed> */
    public static function avances(): array
    {
        return [
            [
                'famille' => FamilleCompteExtraction::AVANCES,
                'compte' => '4701-5%',
                'nature' => null,
                'libelle' => 'Avances au budget de l\'État',
                'type' => 'ETAT',
                'code_srot' => null,
                'ordre' => 0,
            ],
            [
                'famille' => FamilleCompteExtraction::AVANCES,
                'compte' => '4706-1%',
                'nature' => null,
                'libelle' => 'Avances au budget des postes',
                'type' => 'POSTE',
                'code_srot' => null,
                'ordre' => 1,
            ],
        ];
    }

    /** @return list<LigneSeed> */
    public static function creditsDelegues(): array
    {
        return [[
            'famille' => FamilleCompteExtraction::CREDITS_DELEGUES,
            'compte' => '4742-%',
            'nature' => null,
            'libelle' => 'Paiements crédits délégués',
            'type' => null,
            'code_srot' => null,
            'ordre' => 0,
        ]];
    }

    /** @return list<LigneSeed> */
    public static function recettesFiscales(): array
    {
        return [
            [
                'famille' => FamilleCompteExtraction::RECETTES_FISCALES,
                'compte' => '1812%',
                'nature' => null,
                'libelle' => 'Recettes fiscales 1812',
                'type' => null,
                'code_srot' => null,
                'ordre' => 0,
            ],
            [
                'famille' => FamilleCompteExtraction::RECETTES_FISCALES,
                'compte' => '4781%',
                'nature' => null,
                'libelle' => 'Recettes fiscales 4781',
                'type' => null,
                'code_srot' => null,
                'ordre' => 1,
            ],
            [
                'famille' => FamilleCompteExtraction::RECETTES_FISCALES,
                'compte' => '4783%',
                'nature' => null,
                'libelle' => 'Recettes fiscales 4783',
                'type' => null,
                'code_srot' => null,
                'ordre' => 2,
            ],
            [
                'famille' => FamilleCompteExtraction::RECETTES_FISCALES,
                'compte' => '1812-211',
                'nature' => null,
                'libelle' => 'Précompte TVA (toute disponibilité)',
                'type' => 'PRECOMPTE_TVA',
                'code_srot' => null,
                'ordre' => 3,
            ],
        ];
    }

    /** @return list<LigneSeed> */
    public static function mouvementsFonds(): array
    {
        $map = [
            '581' => 'Fonds',
            '582' => 'Fonds',
            '583' => 'Effets',
            '584' => 'Cartes',
            '181' => 'Transferts',
            '512' => 'Virements',
        ];
        $out = [];
        $ordre = 0;
        foreach ($map as $prefixe => $lib) {
            $out[] = [
                'famille' => FamilleCompteExtraction::MOUVEMENTS_FONDS,
                'compte' => $prefixe.'%',
                'nature' => null,
                'libelle' => $lib.' ('.$prefixe.')',
                'type' => null,
                'code_srot' => null,
                'regroupement' => $prefixe,
                'ordre' => $ordre++,
            ];
        }

        return $out;
    }

    /** @return list<LigneSeed> */
    public static function fichesComptes(): array
    {
        return [
            [
                'famille' => FamilleCompteExtraction::FICHES_COMPTES,
                'compte' => '4311-1',
                'nature' => null,
                'libelle' => 'Retenue pension 4311-1',
                'type' => 'RETENUE_PENSION',
                'code_srot' => '410',
                'ordre' => 0,
            ],
            [
                'famille' => FamilleCompteExtraction::FICHES_COMPTES,
                'compte' => '4311-2',
                'nature' => null,
                'libelle' => 'Retenue pension 4311-2',
                'type' => 'RETENUE_PENSION',
                'code_srot' => '410',
                'ordre' => 1,
            ],
            [
                'famille' => FamilleCompteExtraction::FICHES_COMPTES,
                'compte' => '7251-3',
                'nature' => null,
                'libelle' => 'Retenue pension 7251-3',
                'type' => 'RETENUE_PENSION',
                'code_srot' => '410',
                'ordre' => 2,
            ],
            [
                'famille' => FamilleCompteExtraction::FICHES_COMPTES,
                'compte' => '4663-317',
                'nature' => null,
                'libelle' => 'Assurance maladie CNAMGS',
                'type' => 'ASSURANCE_MALADIE',
                'code_srot' => '420',
                'ordre' => 3,
            ],
            [
                'famille' => FamilleCompteExtraction::FICHES_COMPTES,
                'compte' => '7251-1',
                'nature' => null,
                'libelle' => 'Retenue pension 7251-1 (manuel SROT)',
                'type' => 'RETENUE_PENSION',
                'code_srot' => '410',
                'actif' => false,
                'ordre' => 4,
            ],
            [
                'famille' => FamilleCompteExtraction::FICHES_COMPTES,
                'compte' => '7251-2',
                'nature' => null,
                'libelle' => 'Retenue pension 7251-2 (manuel SROT)',
                'type' => 'RETENUE_PENSION',
                'code_srot' => '410',
                'actif' => false,
                'ordre' => 5,
            ],
        ];
    }

    /** @return list<LigneSeed> */
    public static function deversements(): array
    {
        return [
            [
                'famille' => FamilleCompteExtraction::DEVERSEMENTS,
                'compte' => 'SOLDE',
                'nature' => null,
                'libelle' => 'SOLDE ETAT',
                'type' => 'SOLDE ETAT',
                'code_srot' => 'N',
                'ordre' => 0,
            ],
            [
                'famille' => FamilleCompteExtraction::DEVERSEMENTS,
                'compte' => 'PENSIONS',
                'nature' => null,
                'libelle' => 'PENSIONS',
                'type' => 'PENSIONS',
                'code_srot' => 'AF',
                'ordre' => 1,
            ],
        ];
    }

    /**
     * Seed codes BEAC depuis typeDepuisCodeBeac().
     *
     * @return list<array{code: string, type: string}>
     */
    public static function codesBeac(): array
    {
        $codes = ['ISP', 'IS', 'DIV', 'DIVIDENDES', 'RMP', 'RSU', 'RS', 'PRO', 'PROFIT_OIL', 'BON', 'DISCOUNT', 'DISCOUNT_BONI', 'PIPES', 'PIPE'];
        $out = [];
        foreach ($codes as $code) {
            $type = ComptesPetroleReferentiel::typeDepuisCodeBeac($code);
            if ($type === null) {
                continue;
            }
            $out[] = ['code' => $code, 'type' => $type->value];
        }

        return $out;
    }
}
