<?php

declare(strict_types=1);

namespace App\Module\ServiceOperationsFinancieres\Support\Parametrable;

use App\Module\ServiceOperationsFinancieres\Enum\NatureReferentiel;
use App\Module\ServiceOperationsFinancieres\Enum\RoleColonneReferentiel;
use App\Module\ServiceOperationsFinancieres\Enum\TypeColonneReferentiel;

/**
 * Définition des référentiels LISTE / MODELE_GRILLE du lot 3.
 *
 * @phpstan-type ColDef array{
 *   code: string,
 *   libelle: string,
 *   type: TypeColonneReferentiel,
 *   role: RoleColonneReferentiel,
 *   systeme?: bool,
 *   obligatoire?: bool,
 *   valeurs_autorisees?: list<string>|null
 * }
 * @phpstan-type RefDef array{
 *   code: string,
 *   libelle: string,
 *   nature: NatureReferentiel,
 *   colonnes_cle: list<string>,
 *   par_exercice?: bool,
 *   fichier?: string|null,
 *   colonnes: list<ColDef>,
 *   lignes_attendues?: int|null
 * }
 */
final class CatalogueListesSof
{
    /** Codes proposés pour les 9 lignes de dépenses sans code (à valider SOF). */
    public const CODES_DEPENSES_PROPOSES = [
        21 => ['code' => 'G1', 'ajustement' => '1D5'],
        30 => ['code' => 'L1', 'ajustement' => '1G'],
        48 => ['code' => 'U1', 'ajustement' => '2B5'],
        63 => ['code' => 'AE1', 'ajustement' => '2D6'],
        64 => ['code' => 'AE2', 'ajustement' => '2D7'],
        65 => ['code' => 'AE3', 'ajustement' => '2D8'],
        67 => ['code' => 'AF1', 'ajustement' => '2Db'],
        72 => ['code' => 'AH1', 'ajustement' => '2F'],
        97 => ['code' => 'AR1', 'ajustement' => '3I'],
    ];

    /** Codes TOFE attendus (depuis rubrique_tofe des recettes). */
    public const CODES_TOFE = ['4', '7', '9', '10', '11', '12', '13', '16', '17', '19', '20'];

    /** MDR exclus du RAP. */
    public const EXCLUSIONS_RAP_MDR = ['710', '730', '750', '780', '800', '850', '900'];

    /** Types de recettes pétrolières (spec §6.2). */
    public const TYPES_RECETTE_PETROLIERE = [
        ['TYPE' => 'IS', 'CODE_SROT' => '103', 'CLE_BLOC_RD' => 'IS', 'A_CONFIRMER' => 'faux'],
        ['TYPE' => 'RMP', 'CODE_SROT' => '261', 'CLE_BLOC_RD' => 'RMP', 'A_CONFIRMER' => 'faux'],
        ['TYPE' => 'RS', 'CODE_SROT' => '263', 'CLE_BLOC_RD' => 'RS', 'A_CONFIRMER' => 'faux'],
        ['TYPE' => 'DIV', 'CODE_SROT' => '211', 'CLE_BLOC_RD' => 'DIV', 'A_CONFIRMER' => 'faux'],
        ['TYPE' => 'PO', 'CODE_SROT' => '262', 'CLE_BLOC_RD' => 'PO', 'A_CONFIRMER' => 'faux'],
        ['TYPE' => 'RMP Gaz', 'CODE_SROT' => '265', 'CLE_BLOC_RD' => 'RMP_GAZ', 'A_CONFIRMER' => 'faux'],
        ['TYPE' => 'Boni/Discount', 'CODE_SROT' => '264', 'CLE_BLOC_RD' => 'BONI', 'A_CONFIRMER' => 'faux'],
        ['TYPE' => 'PIPES', 'CODE_SROT' => '266', 'CLE_BLOC_RD' => 'PIPES', 'A_CONFIRMER' => 'faux'],
        ['TYPE' => 'Vente Gaz', 'CODE_SROT' => '266', 'CLE_BLOC_RD' => 'VENTE_GAZ', 'A_CONFIRMER' => 'faux'],
        ['TYPE' => 'Controle RMP', 'CODE_SROT' => '', 'CLE_BLOC_RD' => 'CTRL_RMP', 'A_CONFIRMER' => 'vrai'],
    ];

    /** Postes hors référentiel Oracle à conserver. */
    public const POSTES_HORS_ORACLE = ['0', '4207', '4221', '4229', '4230', '4369', '4610', '4667', '4669', '4847', '4867', '4872'];

    /**
     * @return list<RefDef>
     */
    public static function tous(): array
    {
        return [
            self::parametresExercice(),
            self::sourcesAttendues(),
            self::nomenclatureRecettes(),
            self::nomenclatureDepenses(),
            self::naturesLfRecettes(),
            self::lfFinancement(),
            self::codesTofe(),
            self::comptesExtraction(),
            self::typesRecettePetroliere(),
            self::societesPetrolieres(),
            self::postesComptables(),
            self::ficheDepotsLignes(),
            self::tauxAffectation(),
            self::imputationsDepensesManuelles(),
            self::previsionsRecettes(),
            self::plansExercice(),
            self::exclusionsRap(),
            self::pointsAttention(),
            self::execTitres(),
            self::execGrandesNatures(),
            self::execMissions(),
            self::execImputationsManuelles(),
            self::execBlocs(),
            self::execNaturesRegles(),
            self::execCategoriesRegles(),
        ];
    }

    /** @return RefDef */
    private static function parametresExercice(): array
    {
        return [
            'code' => 'PARAMETRES_EXERCICE',
            'libelle' => 'Paramètres techniques par exercice',
            'nature' => NatureReferentiel::LISTE,
            'colonnes_cle' => ['PARAMETRE'],
            'par_exercice' => true,
            'fichier' => null,
            'lignes_attendues' => 13,
            'colonnes' => [
                self::col('PARAMETRE', 'Paramètre', TypeColonneReferentiel::TEXTE, RoleColonneReferentiel::CLE, true),
                self::col('VALEUR', 'Valeur', TypeColonneReferentiel::TEXTE, RoleColonneReferentiel::ATTRIBUT, true),
                self::col('TYPE', 'Type', TypeColonneReferentiel::LISTE, RoleColonneReferentiel::ATTRIBUT, false, ['booleen', 'entier', 'decimal', 'texte']),
            ],
        ];
    }

    /** @return RefDef */
    private static function sourcesAttendues(): array
    {
        return [
            'code' => 'SOURCES_ATTENDUES',
            'libelle' => 'Sources / lots attendus par période',
            'nature' => NatureReferentiel::LISTE,
            'colonnes_cle' => ['SOURCE'],
            'fichier' => null,
            'lignes_attendues' => null,
            'colonnes' => [
                self::col('SOURCE', 'Source', TypeColonneReferentiel::TEXTE, RoleColonneReferentiel::CLE, true),
                self::col('FORMAT', 'Format', TypeColonneReferentiel::TEXTE, RoleColonneReferentiel::ATTRIBUT, true),
                self::col('PAGE', 'Page cycle mensuel', TypeColonneReferentiel::TEXTE, RoleColonneReferentiel::ATTRIBUT, true),
                self::col('MODE_CUMUL', 'Mode de cumul', TypeColonneReferentiel::LISTE, RoleColonneReferentiel::ATTRIBUT, true, ['CUMUL_EXERCICE', 'MENSUEL']),
                self::col('SERVICE_FOURNISSEUR', 'Service fournisseur', TypeColonneReferentiel::TEXTE, RoleColonneReferentiel::ATTRIBUT),
                self::col('OBLIGATOIRE', 'Obligatoire', TypeColonneReferentiel::BOOLEEN, RoleColonneReferentiel::ATTRIBUT, true),
                self::col('PERIODICITE', 'Périodicité', TypeColonneReferentiel::TEXTE, RoleColonneReferentiel::ATTRIBUT),
            ],
        ];
    }

    /** @return RefDef */
    private static function nomenclatureRecettes(): array
    {
        return [
            'code' => 'NOMENCLATURE_RECETTES',
            'libelle' => 'Nomenclature SROT recettes',
            'nature' => NatureReferentiel::LISTE,
            'colonnes_cle' => ['LIGNE_RD'],
            'fichier' => '10-nomenclature-srot-recettes.csv',
            'lignes_attendues' => 89,
            'colonnes' => [
                self::col('LIGNE_RD', 'Ligne RD', TypeColonneReferentiel::ENTIER, RoleColonneReferentiel::CLE, true),
                self::col('CODE', 'Code SROT', TypeColonneReferentiel::TEXTE, RoleColonneReferentiel::ATTRIBUT, true),
                self::col('LIBELLE', 'Libellé', TypeColonneReferentiel::TEXTE, RoleColonneReferentiel::ATTRIBUT),
                self::col('TYPE', 'Type', TypeColonneReferentiel::TEXTE, RoleColonneReferentiel::ATTRIBUT, true),
                self::col('COMPOSITION', 'Composition', TypeColonneReferentiel::TEXTE, RoleColonneReferentiel::ATTRIBUT, true),
                self::col('SOURCE', 'Source', TypeColonneReferentiel::TEXTE, RoleColonneReferentiel::ATTRIBUT, true),
                self::col('CODE_TOFE', 'Code TOFE', TypeColonneReferentiel::TEXTE, RoleColonneReferentiel::ATTRIBUT, true),
                self::col('PARENT_LIGNE_RD', 'Parent', TypeColonneReferentiel::ENTIER, RoleColonneReferentiel::ATTRIBUT),
                self::col('STATUT', 'Statut', TypeColonneReferentiel::TEXTE, RoleColonneReferentiel::ATTRIBUT),
            ],
        ];
    }

    /** @return RefDef */
    private static function nomenclatureDepenses(): array
    {
        return [
            'code' => 'NOMENCLATURE_DEPENSES',
            'libelle' => 'Nomenclature SROT dépenses',
            'nature' => NatureReferentiel::LISTE,
            'colonnes_cle' => ['LIGNE_RD'],
            'fichier' => '11-nomenclature-srot-depenses.csv',
            'lignes_attendues' => 85,
            'colonnes' => [
                self::col('LIGNE_RD', 'Ligne RD', TypeColonneReferentiel::ENTIER, RoleColonneReferentiel::CLE, true),
                self::col('CODE', 'Code SROT', TypeColonneReferentiel::TEXTE, RoleColonneReferentiel::ATTRIBUT, true),
                self::col('CODE_SYNTHESE', 'Code synthèse', TypeColonneReferentiel::TEXTE, RoleColonneReferentiel::ATTRIBUT, true),
                self::col('LIBELLE', 'Libellé', TypeColonneReferentiel::TEXTE, RoleColonneReferentiel::ATTRIBUT),
                self::col('TYPE', 'Type', TypeColonneReferentiel::TEXTE, RoleColonneReferentiel::ATTRIBUT, true),
                self::col('COMPOSITION', 'Composition', TypeColonneReferentiel::TEXTE, RoleColonneReferentiel::ATTRIBUT, true),
                self::col('SOURCE', 'Source', TypeColonneReferentiel::TEXTE, RoleColonneReferentiel::ATTRIBUT, true),
                self::col('PARENT_LIGNE_RD', 'Parent', TypeColonneReferentiel::ENTIER, RoleColonneReferentiel::ATTRIBUT),
                self::col('CODE_AJUSTEMENT', 'Code ajustement', TypeColonneReferentiel::TEXTE, RoleColonneReferentiel::ATTRIBUT),
                self::col('STATUT', 'Statut', TypeColonneReferentiel::TEXTE, RoleColonneReferentiel::ATTRIBUT),
            ],
        ];
    }

    /** @return RefDef */
    private static function naturesLfRecettes(): array
    {
        return [
            'code' => 'NATURES_LF_RECETTES',
            'libelle' => 'Natures LF recettes',
            'nature' => NatureReferentiel::LISTE,
            'colonnes_cle' => ['LIGNE'],
            'fichier' => '13-nomenclature-lf-recettes.csv',
            'lignes_attendues' => 79,
            'colonnes' => [
                self::col('LIGNE', 'Ligne', TypeColonneReferentiel::ENTIER, RoleColonneReferentiel::CLE, true),
                self::col('NATURE', 'Nature', TypeColonneReferentiel::TEXTE, RoleColonneReferentiel::ATTRIBUT, true),
                self::col('LIBELLE', 'Libellé', TypeColonneReferentiel::TEXTE, RoleColonneReferentiel::ATTRIBUT),
                self::col('TYPE', 'Type', TypeColonneReferentiel::TEXTE, RoleColonneReferentiel::ATTRIBUT, true),
                self::col('LIGNES_RD_EXECUTION', 'Lignes RD exécution', TypeColonneReferentiel::TEXTE, RoleColonneReferentiel::ATTRIBUT, true),
            ],
        ];
    }

    /** @return RefDef */
    private static function lfFinancement(): array
    {
        return [
            'code' => 'LF_FINANCEMENT_STRUCTURE',
            'libelle' => 'Structure LF dépenses / financement',
            'nature' => NatureReferentiel::LISTE,
            'colonnes_cle' => ['LIGNE'],
            'fichier' => '14-lf-depenses-financement.csv',
            'lignes_attendues' => 184,
            'colonnes' => [
                self::col('LIGNE', 'Ligne', TypeColonneReferentiel::ENTIER, RoleColonneReferentiel::CLE, true),
                self::col('LIBELLE', 'Libellé', TypeColonneReferentiel::TEXTE, RoleColonneReferentiel::ATTRIBUT, true),
                self::col('NIVEAU_INDICATIF', 'Niveau', TypeColonneReferentiel::TEXTE, RoleColonneReferentiel::ATTRIBUT),
                self::col('LFI_2025', 'LFI 2025', TypeColonneReferentiel::MONTANT, RoleColonneReferentiel::ATTRIBUT),
                self::col('LFR_2025', 'LFR 2025', TypeColonneReferentiel::MONTANT, RoleColonneReferentiel::ATTRIBUT),
            ],
        ];
    }

    /** @return RefDef */
    private static function codesTofe(): array
    {
        return [
            'code' => 'CODES_TOFE',
            'libelle' => 'Codes TOFE',
            'nature' => NatureReferentiel::LISTE,
            'colonnes_cle' => ['CODE'],
            'fichier' => null,
            'lignes_attendues' => 11,
            'colonnes' => [
                self::col('CODE', 'Code', TypeColonneReferentiel::TEXTE, RoleColonneReferentiel::CLE, true),
                self::col('LIBELLE', 'Libellé', TypeColonneReferentiel::TEXTE, RoleColonneReferentiel::ATTRIBUT),
            ],
        ];
    }

    /** @return RefDef */
    private static function comptesExtraction(): array
    {
        return [
            'code' => 'COMPTES_EXTRACTION',
            'libelle' => 'Comptes d\'extraction',
            'nature' => NatureReferentiel::LISTE,
            'colonnes_cle' => ['FAMILLE', 'COMPTE', 'NATURE'],
            'fichier' => null,
            'lignes_attendues' => null,
            'colonnes' => [
                self::col('FAMILLE', 'Famille', TypeColonneReferentiel::TEXTE, RoleColonneReferentiel::CLE, true),
                self::col('COMPTE', 'Compte', TypeColonneReferentiel::TEXTE, RoleColonneReferentiel::CLE, true),
                self::col('NATURE', 'Nature', TypeColonneReferentiel::TEXTE, RoleColonneReferentiel::CLE, true),
                self::col('TYPE', 'Type', TypeColonneReferentiel::TEXTE, RoleColonneReferentiel::ATTRIBUT, true),
                self::col('LIBELLE', 'Libellé', TypeColonneReferentiel::TEXTE, RoleColonneReferentiel::ATTRIBUT),
                self::col('ACTIF', 'Actif', TypeColonneReferentiel::BOOLEEN, RoleColonneReferentiel::ATTRIBUT, true),
                self::col('BANCAIRE_SEULEMENT', 'Bancaire seulement', TypeColonneReferentiel::BOOLEEN, RoleColonneReferentiel::ATTRIBUT, true),
                self::col('CODE_SROT', 'Code SROT', TypeColonneReferentiel::TEXTE, RoleColonneReferentiel::ATTRIBUT),
            ],
        ];
    }

    /** @return RefDef */
    private static function typesRecettePetroliere(): array
    {
        return [
            'code' => 'TYPES_RECETTE_PETROLIERE',
            'libelle' => 'Types de recettes pétrolières',
            'nature' => NatureReferentiel::LISTE,
            'colonnes_cle' => ['TYPE'],
            'fichier' => null,
            'lignes_attendues' => 10,
            'colonnes' => [
                self::col('TYPE', 'Type', TypeColonneReferentiel::TEXTE, RoleColonneReferentiel::CLE, true),
                self::col('CODE_SROT', 'Code SROT', TypeColonneReferentiel::TEXTE, RoleColonneReferentiel::ATTRIBUT, true),
                self::col('CLE_BLOC_RD', 'Clé bloc RD', TypeColonneReferentiel::TEXTE, RoleColonneReferentiel::ATTRIBUT, true),
                self::col('A_CONFIRMER', 'À confirmer', TypeColonneReferentiel::BOOLEEN, RoleColonneReferentiel::ATTRIBUT),
            ],
        ];
    }

    /** @return RefDef */
    private static function societesPetrolieres(): array
    {
        return [
            'code' => 'SOCIETES_PETROLIERES',
            'libelle' => 'Sociétés pétrolières',
            'nature' => NatureReferentiel::LISTE,
            'colonnes_cle' => ['MATRICULE'],
            'fichier' => '22-societes-petrolieres.csv',
            'lignes_attendues' => 28,
            'colonnes' => [
                self::col('MATRICULE', 'Matricule', TypeColonneReferentiel::TEXTE, RoleColonneReferentiel::CLE, true),
                self::col('NIF', 'NIF', TypeColonneReferentiel::TEXTE, RoleColonneReferentiel::ATTRIBUT, true),
                self::col('NOM_TVA', 'Nom TVA', TypeColonneReferentiel::TEXTE, RoleColonneReferentiel::ATTRIBUT),
                self::col('NOM_SUIVI', 'Nom suivi', TypeColonneReferentiel::TEXTE, RoleColonneReferentiel::ATTRIBUT),
                self::col('USAGE_TVA', 'Usage TVA', TypeColonneReferentiel::BOOLEEN, RoleColonneReferentiel::ATTRIBUT, true),
                self::col('USAGE_PETROLE', 'Usage pétrole', TypeColonneReferentiel::BOOLEEN, RoleColonneReferentiel::ATTRIBUT, true),
            ],
        ];
    }

    /** @return RefDef */
    private static function postesComptables(): array
    {
        return [
            'code' => 'POSTES_COMPTABLES',
            'libelle' => 'Postes comptables Oracle',
            'nature' => NatureReferentiel::LISTE,
            'colonnes_cle' => ['C_PC'],
            'fichier' => '31-postes-comptables-oracle.csv',
            'lignes_attendues' => 336,
            'colonnes' => [
                self::col('C_PC', 'Code poste', TypeColonneReferentiel::TEXTE, RoleColonneReferentiel::CLE, true),
                self::col('L_PC', 'Libellé', TypeColonneReferentiel::TEXTE, RoleColonneReferentiel::ATTRIBUT),
                self::col('C_TYP', 'Type', TypeColonneReferentiel::TEXTE, RoleColonneReferentiel::ATTRIBUT, true),
                self::col('CATEGORIE_DEFAUT', 'Catégorie défaut', TypeColonneReferentiel::TEXTE, RoleColonneReferentiel::ATTRIBUT, true),
                self::col('HORS_ORACLE', 'Hors Oracle', TypeColonneReferentiel::BOOLEEN, RoleColonneReferentiel::ATTRIBUT),
            ],
        ];
    }

    /** @return RefDef */
    private static function ficheDepotsLignes(): array
    {
        return [
            'code' => 'FICHE_DEPOTS_LIGNES',
            'libelle' => 'Modèle Fiche de dépôts',
            'nature' => NatureReferentiel::MODELE_GRILLE,
            'colonnes_cle' => ['ORDRE'],
            'fichier' => '40-fiche-depots-lignes.csv',
            'lignes_attendues' => 48,
            'colonnes' => [
                self::col('ORDRE', 'Ordre', TypeColonneReferentiel::ENTIER, RoleColonneReferentiel::CLE, true),
                self::col('SECTION', 'Section', TypeColonneReferentiel::TEXTE, RoleColonneReferentiel::ATTRIBUT, true),
                self::col('ROLE', 'Rôle', TypeColonneReferentiel::TEXTE, RoleColonneReferentiel::ATTRIBUT, true),
                self::col('DOMICILIATION', 'Domiciliation', TypeColonneReferentiel::TEXTE, RoleColonneReferentiel::ATTRIBUT),
                self::col('LIBELLE', 'Libellé', TypeColonneReferentiel::TEXTE, RoleColonneReferentiel::ATTRIBUT),
                self::col('DEVISE', 'Devise', TypeColonneReferentiel::TEXTE, RoleColonneReferentiel::ATTRIBUT),
            ],
        ];
    }

    /** @return RefDef */
    private static function tauxAffectation(): array
    {
        return [
            'code' => 'TAUX_AFFECTATION',
            'libelle' => 'Taux d\'affectation des recettes',
            'nature' => NatureReferentiel::LISTE,
            'colonnes_cle' => ['LIGNE'],
            'par_exercice' => true,
            'fichier' => '41-recettes-affectees-taux.csv',
            'lignes_attendues' => null,
            'colonnes' => [
                self::col('LIGNE', 'Ligne', TypeColonneReferentiel::ENTIER, RoleColonneReferentiel::CLE, true),
                self::col('CODE_RECETTE', 'Code recette', TypeColonneReferentiel::TEXTE, RoleColonneReferentiel::ATTRIBUT, true),
                self::col('TAUX', 'Taux', TypeColonneReferentiel::DECIMAL, RoleColonneReferentiel::ATTRIBUT, true),
                self::col('BENEFICIAIRE', 'Bénéficiaire', TypeColonneReferentiel::TEXTE, RoleColonneReferentiel::ATTRIBUT, true),
                self::col('NATURE_RECETTE', 'Nature', TypeColonneReferentiel::TEXTE, RoleColonneReferentiel::ATTRIBUT),
                self::col('ROLE', 'Rôle', TypeColonneReferentiel::TEXTE, RoleColonneReferentiel::ATTRIBUT),
            ],
        ];
    }

    /** @return RefDef */
    private static function imputationsDepensesManuelles(): array
    {
        return [
            'code' => 'IMPUTATIONS_DEPENSES_MANUELLES',
            'libelle' => 'Imputations dépenses manuelles',
            'nature' => NatureReferentiel::MODELE_GRILLE,
            'colonnes_cle' => ['LIGNE'],
            'fichier' => '42-depenses-manuelles-imputations.csv',
            'lignes_attendues' => 79,
            'colonnes' => [
                self::col('LIGNE', 'Ligne', TypeColonneReferentiel::ENTIER, RoleColonneReferentiel::CLE, true),
                self::col('LIBELLE', 'Libellé', TypeColonneReferentiel::TEXTE, RoleColonneReferentiel::ATTRIBUT),
                self::col('ROLE', 'Rôle', TypeColonneReferentiel::TEXTE, RoleColonneReferentiel::ATTRIBUT, true),
                self::col('CODE_SROT', 'Code SROT', TypeColonneReferentiel::TEXTE, RoleColonneReferentiel::ATTRIBUT, true),
                self::col('FORMULE', 'Formule', TypeColonneReferentiel::TEXTE, RoleColonneReferentiel::ATTRIBUT, true),
            ],
        ];
    }

    /** @return RefDef */
    private static function previsionsRecettes(): array
    {
        return [
            'code' => 'PREVISIONS_RECETTES_LIGNES',
            'libelle' => 'Lignes prévisions de recettes',
            'nature' => NatureReferentiel::MODELE_GRILLE,
            'colonnes_cle' => ['LIGNE'],
            'fichier' => '43-previsions-recettes-lignes.csv',
            'lignes_attendues' => 153,
            'colonnes' => [
                self::col('LIGNE', 'Ligne', TypeColonneReferentiel::ENTIER, RoleColonneReferentiel::CLE, true),
                self::col('BLOC', 'Bloc', TypeColonneReferentiel::TEXTE, RoleColonneReferentiel::ATTRIBUT),
                self::col('LIBELLE', 'Libellé', TypeColonneReferentiel::TEXTE, RoleColonneReferentiel::ATTRIBUT),
                self::col('CODE', 'Code', TypeColonneReferentiel::TEXTE, RoleColonneReferentiel::ATTRIBUT, true),
                self::col('SOURCE', 'Source', TypeColonneReferentiel::TEXTE, RoleColonneReferentiel::ATTRIBUT, true),
            ],
        ];
    }

    /** @return RefDef */
    private static function plansExercice(): array
    {
        return [
            'code' => 'PLANS_EXERCICE_LIGNES',
            'libelle' => 'Grilles plans d\'exercice',
            'nature' => NatureReferentiel::MODELE_GRILLE,
            'colonnes_cle' => ['FEUILLE', 'LIGNE'],
            'fichier' => '44-grilles-plans-exercice.csv',
            'lignes_attendues' => 72,
            'colonnes' => [
                self::col('FEUILLE', 'Feuille', TypeColonneReferentiel::TEXTE, RoleColonneReferentiel::CLE, true),
                self::col('LIGNE', 'Ligne', TypeColonneReferentiel::ENTIER, RoleColonneReferentiel::CLE, true),
                self::col('LIBELLE', 'Libellé', TypeColonneReferentiel::TEXTE, RoleColonneReferentiel::ATTRIBUT),
                self::col('ROLE', 'Rôle', TypeColonneReferentiel::TEXTE, RoleColonneReferentiel::ATTRIBUT, true),
            ],
        ];
    }

    /** @return RefDef */
    private static function exclusionsRap(): array
    {
        return [
            'code' => 'EXCLUSIONS_RAP',
            'libelle' => 'Exclusions RAP',
            'nature' => NatureReferentiel::LISTE,
            'colonnes_cle' => ['TYPE', 'CODE'],
            'fichier' => null,
            'lignes_attendues' => 7,
            'colonnes' => [
                self::col('TYPE', 'Type', TypeColonneReferentiel::TEXTE, RoleColonneReferentiel::CLE, true),
                self::col('CODE', 'Code', TypeColonneReferentiel::TEXTE, RoleColonneReferentiel::CLE, true),
                self::col('LIBELLE', 'Libellé', TypeColonneReferentiel::TEXTE, RoleColonneReferentiel::ATTRIBUT),
            ],
        ];
    }

    /**
     * 9 points d'attention du manuel SROT p. 34 — SPEC §9 / lot 10.
     *
     * @return RefDef
     */
    private static function pointsAttention(): array
    {
        return [
            'code' => 'POINTS_ATTENTION',
            'libelle' => 'Points d\'attention SROT',
            'nature' => NatureReferentiel::LISTE,
            'colonnes_cle' => ['NUMERO'],
            'par_exercice' => true,
            'fichier' => '80-points-attention.csv',
            'lignes_attendues' => 9,
            'colonnes' => [
                self::col('NUMERO', 'Numéro', TypeColonneReferentiel::ENTIER, RoleColonneReferentiel::CLE, true),
                self::col('LIBELLE', 'Libellé', TypeColonneReferentiel::TEXTE, RoleColonneReferentiel::ATTRIBUT, true),
                self::col('OBLIGATOIRE', 'Obligatoire', TypeColonneReferentiel::BOOLEEN, RoleColonneReferentiel::ATTRIBUT, true),
            ],
        ];
    }

    /** @return RefDef */
    private static function execTitres(): array
    {
        return [
            'code' => 'EXEC_TITRES',
            'libelle' => 'Exécution · Titres budgétaires',
            'nature' => NatureReferentiel::LISTE,
            'colonnes_cle' => ['TITRE'],
            'par_exercice' => true,
            'fichier' => '90-exec-titres.csv',
            'lignes_attendues' => 6,
            'colonnes' => [
                self::col('TITRE', 'Titre', TypeColonneReferentiel::TEXTE, RoleColonneReferentiel::CLE, true),
                self::col('LIBELLE', 'Libellé', TypeColonneReferentiel::TEXTE, RoleColonneReferentiel::ATTRIBUT, true),
                self::col('ORDRE', 'Ordre', TypeColonneReferentiel::ENTIER, RoleColonneReferentiel::ATTRIBUT),
                self::col('TYPE_DEPENSE', 'Type de dépense', TypeColonneReferentiel::LISTE, RoleColonneReferentiel::ATTRIBUT, false, ['FCT', 'INV']),
            ],
        ];
    }

    /** @return RefDef */
    private static function execGrandesNatures(): array
    {
        return [
            'code' => 'EXEC_GRANDES_NATURES',
            'libelle' => 'Exécution · Grandes natures',
            'nature' => NatureReferentiel::LISTE,
            'colonnes_cle' => ['TITRE', 'G_NAT'],
            'par_exercice' => true,
            'fichier' => '91-exec-grandes-natures.csv',
            'lignes_attendues' => 20,
            'colonnes' => [
                self::col('TITRE', 'Titre', TypeColonneReferentiel::TEXTE, RoleColonneReferentiel::CLE, true),
                self::col('G_NAT', 'Grande nature', TypeColonneReferentiel::ENTIER, RoleColonneReferentiel::CLE, true),
                self::col('LIBELLE', 'Libellé', TypeColonneReferentiel::TEXTE, RoleColonneReferentiel::ATTRIBUT, true),
                self::col('ORDRE', 'Ordre', TypeColonneReferentiel::ENTIER, RoleColonneReferentiel::ATTRIBUT),
            ],
        ];
    }

    /** @return RefDef */
    private static function execMissions(): array
    {
        return [
            'code' => 'EXEC_MISSIONS',
            'libelle' => 'Exécution · Surcharges missions / programmes',
            'nature' => NatureReferentiel::LISTE,
            'colonnes_cle' => ['MISSION', 'PROG'],
            'par_exercice' => true,
            'fichier' => '92-exec-missions.csv',
            'lignes_attendues' => 0,
            'colonnes' => [
                self::col('MISSION', 'Mission', TypeColonneReferentiel::TEXTE, RoleColonneReferentiel::CLE, true),
                self::col('PROG', 'Programme (0 = mission)', TypeColonneReferentiel::TEXTE, RoleColonneReferentiel::CLE, true),
                self::col('LIBELLE', 'Libellé', TypeColonneReferentiel::TEXTE, RoleColonneReferentiel::ATTRIBUT),
                self::col('ORDRE', 'Ordre', TypeColonneReferentiel::ENTIER, RoleColonneReferentiel::ATTRIBUT),
                self::col('AFFICHER', 'Afficher', TypeColonneReferentiel::BOOLEEN, RoleColonneReferentiel::ATTRIBUT),
            ],
        ];
    }

    /** @return RefDef */
    private static function execImputationsManuelles(): array
    {
        return [
            'code' => 'EXEC_IMPUTATIONS_MANUELLES',
            'libelle' => 'Exécution · Imputations manuelles',
            'nature' => NatureReferentiel::LISTE,
            'colonnes_cle' => ['CODE'],
            'par_exercice' => true,
            'fichier' => '93-exec-imputations-manuelles.csv',
            'lignes_attendues' => 3,
            'colonnes' => [
                self::col('CODE', 'Code', TypeColonneReferentiel::TEXTE, RoleColonneReferentiel::CLE, true),
                self::col('ROLE_GRILLE', 'Rôle grille', TypeColonneReferentiel::TEXTE, RoleColonneReferentiel::ATTRIBUT, true),
                self::col('PARAMETRE_JOUR', 'Paramètre jour fictif', TypeColonneReferentiel::TEXTE, RoleColonneReferentiel::ATTRIBUT),
                self::col('MODE', 'Mode', TypeColonneReferentiel::LISTE, RoleColonneReferentiel::ATTRIBUT, false, ['FIXE', 'PRORATA_LF']),
                self::col('MIN', 'Ministère', TypeColonneReferentiel::TEXTE, RoleColonneReferentiel::ATTRIBUT),
                self::col('MISSION', 'Mission', TypeColonneReferentiel::TEXTE, RoleColonneReferentiel::ATTRIBUT),
                self::col('PROG', 'Programme', TypeColonneReferentiel::TEXTE, RoleColonneReferentiel::ATTRIBUT),
                self::col('TITRE', 'Titre', TypeColonneReferentiel::TEXTE, RoleColonneReferentiel::ATTRIBUT),
                self::col('NAT', 'Nature', TypeColonneReferentiel::TEXTE, RoleColonneReferentiel::ATTRIBUT),
                self::col('L_MIN', 'Libellé ministère', TypeColonneReferentiel::TEXTE, RoleColonneReferentiel::ATTRIBUT),
                self::col('L_MIS', 'Libellé mission', TypeColonneReferentiel::TEXTE, RoleColonneReferentiel::ATTRIBUT),
                self::col('L_PROG', 'Libellé programme', TypeColonneReferentiel::TEXTE, RoleColonneReferentiel::ATTRIBUT),
                self::col('L_NAT', 'Libellé nature', TypeColonneReferentiel::TEXTE, RoleColonneReferentiel::ATTRIBUT),
            ],
        ];
    }

    /** @return RefDef */
    private static function execBlocs(): array
    {
        return [
            'code' => 'EXEC_BLOCS',
            'libelle' => 'Exécution · Blocs et trésorerie',
            'nature' => NatureReferentiel::MODELE_GRILLE,
            'colonnes_cle' => ['LIGNE'],
            'par_exercice' => true,
            'fichier' => '94-exec-blocs.csv',
            'lignes_attendues' => 30,
            'colonnes' => [
                self::col('LIGNE', 'Ligne', TypeColonneReferentiel::TEXTE, RoleColonneReferentiel::CLE, true),
                self::col('BLOC', 'Bloc', TypeColonneReferentiel::TEXTE, RoleColonneReferentiel::ATTRIBUT, true),
                self::col('PARENT', 'Parent', TypeColonneReferentiel::TEXTE, RoleColonneReferentiel::ATTRIBUT),
                self::col('LIBELLE', 'Libellé', TypeColonneReferentiel::TEXTE, RoleColonneReferentiel::ATTRIBUT, true),
                self::col('ROLE', 'Rôle', TypeColonneReferentiel::LISTE, RoleColonneReferentiel::ATTRIBUT, false, ['DETAIL', 'SOUS_TOTAL', 'TOTAL']),
                self::col('SOURCE', 'Source', TypeColonneReferentiel::LISTE, RoleColonneReferentiel::ATTRIBUT, false, ['AVANCES', 'CDEL', 'SROT', 'AJUSTEMENT', 'LF_FINANCEMENT']),
                self::col('CODES_EX', 'Codes exercice', TypeColonneReferentiel::TEXTE, RoleColonneReferentiel::ATTRIBUT),
                self::col('CODES_ANT', 'Codes antérieurs', TypeColonneReferentiel::TEXTE, RoleColonneReferentiel::ATTRIBUT),
                self::col('CODES_EX_COMPAT', 'Codes exercice (compat Excel)', TypeColonneReferentiel::TEXTE, RoleColonneReferentiel::ATTRIBUT),
                self::col('TITRE', 'Titre', TypeColonneReferentiel::TEXTE, RoleColonneReferentiel::ATTRIBUT),
                self::col('CODE_LF_FINANCEMENT', 'Code LF financement', TypeColonneReferentiel::TEXTE, RoleColonneReferentiel::ATTRIBUT),
                self::col('ORDRE', 'Ordre', TypeColonneReferentiel::ENTIER, RoleColonneReferentiel::ATTRIBUT),
            ],
        ];
    }

    /** @return RefDef */
    private static function execNaturesRegles(): array
    {
        return [
            'code' => 'EXEC_NATURES_REGLES',
            'libelle' => 'Exécution · Natures à règle',
            'nature' => NatureReferentiel::LISTE,
            'colonnes_cle' => ['NATURE', 'REGLE'],
            'par_exercice' => true,
            'fichier' => '95-exec-natures-regles.csv',
            'lignes_attendues' => 4,
            'colonnes' => [
                self::col('NATURE', 'Nature', TypeColonneReferentiel::TEXTE, RoleColonneReferentiel::CLE, true),
                self::col('REGLE', 'Règle', TypeColonneReferentiel::TEXTE, RoleColonneReferentiel::CLE, true),
                self::col('LIBELLE', 'Libellé', TypeColonneReferentiel::TEXTE, RoleColonneReferentiel::ATTRIBUT, true),
            ],
        ];
    }

    /** @return RefDef */
    private static function execCategoriesRegles(): array
    {
        return [
            'code' => 'EXEC_CATEGORIES_REGLES',
            'libelle' => 'Exécution · Comptes, MDR, matricules',
            'nature' => NatureReferentiel::LISTE,
            'colonnes_cle' => ['CODE'],
            'par_exercice' => true,
            'fichier' => '96-exec-categories-regles.csv',
            'lignes_attendues' => 10,
            'colonnes' => [
                self::col('CODE', 'Code', TypeColonneReferentiel::TEXTE, RoleColonneReferentiel::CLE, true),
                self::col('LIBELLE', 'Libellé', TypeColonneReferentiel::TEXTE, RoleColonneReferentiel::ATTRIBUT, true),
                self::col('VALEURS', 'Valeurs', TypeColonneReferentiel::TEXTE, RoleColonneReferentiel::ATTRIBUT, true),
                self::col('REQUETES', 'Requêtes', TypeColonneReferentiel::TEXTE, RoleColonneReferentiel::ATTRIBUT),
            ],
        ];
    }

    /**
     * @param list<string>|null $valeurs
     *
     * @return ColDef
     */
    private static function col(
        string $code,
        string $libelle,
        TypeColonneReferentiel $type,
        RoleColonneReferentiel $role,
        bool $systeme = false,
        ?array $valeurs = null,
    ): array {
        return [
            'code' => $code,
            'libelle' => $libelle,
            'type' => $type,
            'role' => $role,
            'systeme' => $systeme,
            'obligatoire' => $role === RoleColonneReferentiel::CLE,
            'valeurs_autorisees' => $valeurs,
        ];
    }
}
