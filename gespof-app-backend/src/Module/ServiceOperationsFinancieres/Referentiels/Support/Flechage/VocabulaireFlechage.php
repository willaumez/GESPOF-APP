<?php

declare(strict_types=1);

namespace App\Module\ServiceOperationsFinancieres\Referentiels\Support\Flechage;

/**
 * Vocabulaire de la page « Règles de fléchage » simple : titres budgétaires, types d'opération,
 * réglages avancés, libellés SROT en casse normale et notes sans nom de colonne. Seul endroit
 * où ces mots sont écrits côté serveur. Pur.
 */
final class VocabulaireFlechage
{
    /** Titres budgétaires (TITRE des règlements, TITRE_AB, TITRE_AVANCES). */
    public const TITRES = [
        1 => 'Charges financières de la dette',
        2 => 'Personnel',
        3 => 'Biens et services',
        4 => 'Transferts',
        5 => 'Investissement',
        6 => 'Autres dépenses',
    ];

    /**
     * Types d'opération : chacun a une table de décision qui donne sa ligne SROT.
     *
     * @var array<string, array{libelle: string, court: string, sujet: string, sens: 'D'|'R', description: string, ajout: bool}>
     */
    public const TYPES = [
        'REGLEMENTS' => [
            'libelle' => 'Règlements sur ordonnances',
            'court' => 'Règlement',
            'sujet' => 'Règlements sur ordonnances',
            'sens' => 'D',
            'description' => 'Paiements des ordonnances. Les avances au budget dont la nature IG a 6 chiffres suivent aussi ces règles. Elles se modifient dans Référentiels › Règlements sur ordonnances.',
            'ajout' => false,
        ],
        'ABCD' => [
            'libelle' => 'Avances au budget',
            'court' => 'Avance',
            'sujet' => 'Avances au budget',
            'sens' => 'D',
            'description' => 'Avances dont la nature IG a 2 chiffres.',
            'ajout' => true,
        ],
        'CDEL_CODE' => [
            'libelle' => 'Crédits délégués',
            'court' => 'Crédit délégué',
            'sujet' => 'Crédits délégués',
            'sens' => 'D',
            'description' => "Crédits délégués. L'exercice se lit dans le n° d'AD. Ces règles se modifient dans Référentiels › Crédits délégués.",
            'ajout' => false,
        ],
        'CORR_DEPENSES' => [
            'libelle' => 'Correspondants (dépenses)',
            'court' => 'Correspondant',
            'sujet' => 'Correspondants',
            'sens' => 'D',
            'description' => 'Opérations des comptes de correspondants, côté dépenses. Ces règles se modifient dans Référentiels › Correspondants.',
            'ajout' => false,
        ],
        'CORR_RECETTES' => [
            'libelle' => 'Correspondants (recettes)',
            'court' => 'Correspondant',
            'sujet' => 'Correspondants',
            'sens' => 'R',
            'description' => 'Opérations des comptes de correspondants, côté recettes. Ces règles se modifient dans Référentiels › Correspondants.',
            'ajout' => false,
        ],
    ];

    /** Tables rangées dans « Réglages avancés ». */
    public const REGLAGES = [
        'TITRE_AB' => 'Titre budgétaire selon la nature',
        'TITRE_AVANCES' => "Titre budgétaire d'une avance",
        'CDEL_EXERCICE' => "Exercice d'un crédit délégué",
    ];

    /** Sigles gardés en majuscules dans les libellés SROT. */
    private const SIGLES = [
        'CNSS', 'ANGT', 'DGCP', 'BTA', 'B.T.A.', 'DTS', 'BEAC', 'COVID', 'COVID-19', 'P.R.', 'F.E.R.',
        'LBV', 'CNAMGS', 'FCFA', 'IG', 'AD', 'REG', 'TPG', 'AGC', 'TVA', 'RMP',
    ];

    /** Noms de colonnes qu'une note peut citer, et leurs mots. */
    private const COLONNES_EN_MOTS = [
        'NAT3' => 'nature à 3 chiffres',
        'NAT4' => 'nature à 4 chiffres',
        'GNAT' => 'grande nature',
        'C_NOP' => "nature d'opération",
        'C_NAT' => 'nature IG',
        'C_IT' => 'compte',
        'C_REF1' => "n° d'AD",
        'C_REF2' => 'référence de nature',
        'CATEG' => 'poste payeur',
        'MDR' => 'mode de règlement',
        'AVANCE_EXERCICE' => "avance de l'exercice",
        'EST_COURANT' => "n° d'AD de l'année",
        'CODE_RENSEIGNE' => 'ligne SROT connue',
        'TITRE_BUD' => 'titre budgétaire',
        'PREFIXE' => "début du n° d'AD",
    ];

    /** Tables qui donnent une ligne SROT (types d'opération), d'un sens. */
    public static function tablesDuSens(string $sens): array
    {
        return array_keys(array_filter(self::TYPES, static fn (array $t): bool => $t['sens'] === $sens));
    }

    public static function estTypeOperation(string $table): bool
    {
        return isset(self::TYPES[$table]);
    }

    public static function libelleTable(string $table): string
    {
        return self::TYPES[$table]['libelle'] ?? self::REGLAGES[$table] ?? $table;
    }

    /** « 3 · Biens et services » ; 0 ou inconnu : « sans titre ». */
    public static function libelleTitre(int|string $titre): string
    {
        $t = (int) trim((string) $titre);

        return isset(self::TITRES[$t]) ? sprintf('%d · %s', $t, self::TITRES[$t]) : 'sans titre';
    }

    /**
     * Libellé SROT en casse normale : « MAIN D'OEUVRE NON PERM. » → « Main d'oeuvre non perm. ».
     * Les sigles, les repères de section (« A. », « C1. ») et les mots déjà en casse mixte
     * restent tels quels.
     */
    public static function libelleSrot(string $libelle): string
    {
        $texte = trim((string) preg_replace('/^\.\s*/', '', trim($libelle)));
        if ($texte === '') {
            return '';
        }

        $mots = preg_split('/\s+/', $texte) ?: [];
        $sortie = [];
        foreach ($mots as $i => $mot) {
            $sortie[] = $i === 0 && preg_match('/^[A-I]\d?\.$/', $mot) === 1
                ? $mot
                : self::motEnClair($mot);
        }

        $phrase = implode(' ', $sortie);
        // Première lettre en majuscule (hors repère de section).
        if (preg_match('/^[A-I]\d?\.\s/', $phrase) === 1) {
            [$repere, $reste] = explode(' ', $phrase, 2);

            return $repere.' '.self::majusculeInitiale($reste);
        }

        return self::majusculeInitiale($phrase);
    }

    /** Note d'une règle : les noms de colonnes cités deviennent des mots. */
    public static function noteEnClair(?string $note): ?string
    {
        if ($note === null || trim($note) === '') {
            return null;
        }
        $texte = trim($note);
        foreach (self::COLONNES_EN_MOTS as $colonne => $mots) {
            $texte = (string) preg_replace('/\b'.preg_quote($colonne, '/').'\b/u', $mots, $texte);
        }

        return $texte;
    }

    /** Mots d'un nom de colonne (repli des phrases). */
    public static function colonneEnMots(string $colonne): string
    {
        return self::COLONNES_EN_MOTS[$colonne] ?? mb_strtolower(str_replace('_', ' ', $colonne));
    }

    private static function motEnClair(string $mot): string
    {
        if (\in_array($mot, self::SIGLES, true) || \in_array(rtrim($mot, ',;:'), self::SIGLES, true)) {
            return $mot;
        }
        // Mots composés (« BEAC/FACILITES », « COVID-19 ») : chaque partie séparément.
        if (preg_match('#[/]#', $mot) === 1) {
            return implode('/', array_map(self::motEnClair(...), explode('/', $mot)));
        }
        $lettres = preg_replace('/[^\p{L}]/u', '', $mot) ?? '';
        if ($lettres !== '' && mb_strtoupper($lettres) === $lettres) {
            return mb_strtolower($mot);
        }

        return $mot;
    }

    private static function majusculeInitiale(string $texte): string
    {
        if ($texte === '') {
            return '';
        }

        return mb_strtoupper(mb_substr($texte, 0, 1)).mb_substr($texte, 1);
    }
}
