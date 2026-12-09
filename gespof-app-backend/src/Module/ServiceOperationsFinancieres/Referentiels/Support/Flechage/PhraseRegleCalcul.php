<?php

declare(strict_types=1);

namespace App\Module\ServiceOperationsFinancieres\Referentiels\Support\Flechage;

use App\Module\ServiceOperationsFinancieres\Enum\VarianteRegle;
use App\Module\ServiceOperationsFinancieres\Referentiels\Parametrable\Support\RegleDecision;
use App\Module\ServiceOperationsFinancieres\Referentiels\Parametrable\Support\TableDecision;

/**
 * Une règle de fléchage en phrase, sans syntaxe de cellule ni nom de colonne :
 * « Règlements sur ordonnances de l'exercice, titre 3 · Biens et services, nature commençant
 * par 611 ». La sortie se lit à part (sortieEnMots). Pur.
 */
final class PhraseRegleCalcul
{
    /** Au-delà, une liste s'arrête sur « et N autres ». */
    private const MAX_VALEURS = 4;

    /**
     * Phrases de toutes les règles d'une table, dans l'ordre de $table->regles.
     *
     * @return list<string>
     */
    public static function phrases(TableDecision $table): array
    {
        $segments = SegmentsFlechage::segments($table);
        $out = [];
        foreach ($table->regles as $i => $regle) {
            $out[] = self::phrase($table, $regle, $segments[$i] ?? SegmentsFlechage::PRINCIPAL);
        }

        return $out;
    }

    /** Conditions d'une règle en phrase (sans la sortie). */
    public static function phrase(TableDecision $table, RegleDecision $regle, string $segment): string
    {
        $c = SegmentsFlechage::conditions($table, $regle);
        $code = $table->code;

        [$sujet, $parties] = match ($code) {
            'REGLEMENTS' => self::reglement($c, $segment),
            'ABCD' => [self::sujet($code), self::avance($c)],
            'CDEL_CODE' => [self::sujet($code), self::creditDelegue($c)],
            'CORR_DEPENSES', 'CORR_RECETTES' => [self::sujet($code), self::correspondant($c)],
            'TITRE_AB' => self::titreAb($c),
            'TITRE_AVANCES' => ['Avances', self::titreAvances($c)],
            'CDEL_EXERCICE' => ['Crédits délégués', self::cdelExercice($c)],
            default => [VocabulaireFlechage::libelleTable($code), self::generique($c)],
        };

        $parties = array_values(array_filter($parties, static fn (string $p): bool => $p !== ''));
        if ($parties === []) {
            return $sujet.' : tous les autres';
        }
        if ($segment === SegmentsFlechage::ANTERIEUR && $code === 'REGLEMENTS' && \count($parties) === 1) {
            return $sujet.' '.$parties[0].' : tous les autres';
        }

        return $sujet.' '.implode(', ', $parties);
    }

    /**
     * Sortie en mots : « jamais compté », « à traiter », un code SROT, un titre, un exercice.
     */
    public static function sortieEnMots(string $table, string $sortie): string
    {
        $s = trim($sortie);
        if ($table === 'TITRE_AB' || $table === 'TITRE_AVANCES') {
            if (strtoupper($s) === '=TITRE') {
                return 'le titre déjà connu';
            }

            $titre = VocabulaireFlechage::libelleTitre($s);

            return $titre === 'sans titre' ? $titre : 'titre '.$titre;
        }
        if ($table === 'CDEL_EXERCICE') {
            return mb_strtolower($s) === 'courant' ? "de l'exercice" : "d'un exercice antérieur";
        }
        if ($s === '' || $s === '(vide)') {
            return 'jamais compté';
        }
        if (strtoupper($s) === 'NONE') {
            return 'à traiter';
        }

        return $s;
    }

    /** « phrase → X · Locations » (listes de modifications, effet). */
    public static function phraseComplete(TableDecision $table, RegleDecision $regle, string $segment, ?string $libelleCode = null): string
    {
        $sortie = self::sortieEnMots($table->code, SegmentsFlechage::sortie($table, $regle));
        if ($libelleCode !== null && $libelleCode !== '') {
            $sortie .= ' · '.$libelleCode;
        }

        return self::phrase($table, $regle, $segment).' → '.$sortie;
    }

    /** Note d'une règle, en clair ; règles de variante : note générée. */
    public static function note(RegleDecision $regle): ?string
    {
        return match ($regle->variante) {
            VarianteRegle::COMPAT => 'Comme le classeur Excel, y compris son défaut connu.',
            VarianteRegle::CORRIGEE => 'Correction du défaut connu du classeur Excel.',
            default => VocabulaireFlechage::noteEnClair($regle->motif),
        };
    }

    /**
     * Valeur d'une cellule en mots : « !REG|TPG » → « autre que REG ou TPG », « >=700 » →
     * « 700 ou plus », « 20..26 » → « 20 à 26 », « (vide) » → « vide ».
     */
    public static function celluleEnMots(string $cellule, ?string $guillemets = null): string
    {
        $c = trim($cellule);
        if ($c === '(vide)' || $c === '') {
            return 'vide';
        }
        $neg = str_starts_with($c, '!');
        if ($neg) {
            $c = trim(substr($c, 1));
        }
        if (preg_match('/^(<=|>=|<|>)\s*(-?\d+(?:[.,]\d+)?)$/', $c, $m) === 1) {
            $mots = match ($m[1]) {
                '>=' => $m[2].' ou plus',
                '<=' => $m[2].' ou moins',
                '>' => 'plus de '.$m[2],
                default => 'moins de '.$m[2],
            };

            return $neg ? 'sauf '.$mots : $mots;
        }
        if (preg_match('/^(-?\d+)\.\.(-?\d+)$/', $c, $m) === 1) {
            $mots = $m[1].' à '.$m[2];

            return $neg ? 'hors '.$mots : $mots;
        }
        $mots = match (mb_strtolower($c)) {
            'vrai' => 'oui',
            'faux' => 'non',
            default => self::liste(self::valeurs($c), $guillemets),
        };

        return $neg ? 'autre que '.$mots : $mots;
    }

    /**
     * @param array<string, string> $c
     *
     * @return array{0: string, 1: list<string>}
     */
    private static function reglement(array $c, string $segment): array
    {
        $p = [];
        if (isset($c['CATEG'])) {
            $p[] = self::poste($c['CATEG']);
        }
        if (isset($c['MDR'])) {
            $p[] = 'au mode de règlement '.self::celluleEnMots($c['MDR']);
        }
        $type = strtoupper(trim($c['TYPE'] ?? ''));
        if ($segment === SegmentsFlechage::ANTERIEUR || $type === 'ANT') {
            $p[] = "d'un exercice antérieur";
        } elseif ($segment === SegmentsFlechage::EXERCICE || $type === 'EX') {
            $p[] = "de l'exercice";
        }
        if (isset($c['TITRE'])) {
            $p[] = self::titre($c['TITRE']);
        }
        if (isset($c['NAT'])) {
            $p[] = 'nature '.self::celluleEnMots($c['NAT']);
        }
        foreach (['NAT3', 'NAT4'] as $col) {
            if (isset($c[$col])) {
                $p[] = self::commencantPar('nature', $c[$col]);
            }
        }
        unset($c['CATEG'], $c['MDR'], $c['TYPE'], $c['TITRE'], $c['NAT'], $c['NAT3'], $c['NAT4']);

        return [self::sujet('REGLEMENTS'), [...$p, ...self::generique($c)]];
    }

    /**
     * @param array<string, string> $c
     *
     * @return list<string>
     */
    private static function avance(array $c): array
    {
        $p = [];
        if (isset($c['C_NOP'])) {
            $p[] = self::natureOperation($c['C_NOP']);
        }
        $ex = mb_strtolower(trim($c['AVANCE_EXERCICE'] ?? ''));
        if ($ex === 'vrai') {
            $p[] = "de l'exercice";
        } elseif ($ex === 'faux') {
            $p[] = "d'un exercice antérieur";
        }
        if (isset($c['C_NAT'])) {
            $p[] = 'nature IG '.self::celluleEnMots($c['C_NAT']);
        }
        if (isset($c['C_IT'])) {
            $p[] = self::compte($c['C_IT']);
        }
        unset($c['C_NOP'], $c['AVANCE_EXERCICE'], $c['C_NAT'], $c['C_IT']);

        return [...$p, ...self::generique($c)];
    }

    /**
     * @param array<string, string> $c
     *
     * @return list<string>
     */
    private static function creditDelegue(array $c): array
    {
        $p = [];
        if (isset($c['C_NOP'])) {
            $p[] = self::natureOperation($c['C_NOP']);
        }
        $ex = mb_strtolower(trim($c['EXERCICE'] ?? ''));
        if ($ex === 'courant') {
            $p[] = "de l'exercice (n° d'AD de l'année)";
        } elseif ($ex === 'arriéré' || $ex === 'arriere') {
            $p[] = "d'un exercice antérieur";
        }
        unset($c['C_NOP'], $c['EXERCICE']);

        return [...$p, ...self::generique($c)];
    }

    /**
     * @param array<string, string> $c
     *
     * @return list<string>
     */
    private static function correspondant(array $c): array
    {
        $p = [];
        if (isset($c['CATEGORIE'])) {
            $p[] = 'catégorie '.self::celluleEnMots($c['CATEGORIE'], '«');
        }
        if (isset($c['C_IT'])) {
            $p[] = self::compte($c['C_IT']);
        }
        unset($c['CATEGORIE'], $c['C_IT']);

        return [...$p, ...self::generique($c)];
    }

    /**
     * @param array<string, string> $c
     *
     * @return array{0: string, 1: list<string>}
     */
    private static function titreAb(array $c): array
    {
        $sujet = match (mb_strtolower(trim($c['CDEL'] ?? ''))) {
            'vrai' => 'Crédits délégués',
            'faux' => 'Avances',
            default => 'Avances et crédits délégués',
        };
        $p = [];
        if (isset($c['NAT'])) {
            $p[] = trim($c['NAT']) === '<=100'
                ? 'dont la nature IG a 2 chiffres'
                : 'de nature '.self::celluleEnMots($c['NAT']);
        }
        if (isset($c['GNAT'])) {
            $gnat = trim($c['GNAT']);
            $p[] = str_starts_with($gnat, '!')
                ? 'dont la nature ne commence pas par '.self::celluleEnMots(substr($gnat, 1))
                : 'dont la nature commence par '.self::celluleEnMots($gnat);
        }
        unset($c['CDEL'], $c['NAT'], $c['GNAT']);

        return [$sujet, [...$p, ...self::generique($c)]];
    }

    /**
     * @param array<string, string> $c
     *
     * @return list<string>
     */
    private static function titreAvances(array $c): array
    {
        $p = [];
        $renseigne = mb_strtolower(trim($c['CODE_RENSEIGNE'] ?? ''));
        if ($renseigne === 'faux') {
            $p[] = 'sans ligne SROT';
        } elseif ($renseigne === 'vrai') {
            $p[] = 'avec une ligne SROT';
        }
        if (isset($c['TITRE'])) {
            $p[] = trim($c['TITRE']) === '!0' ? 'dont le titre est déjà connu' : self::titre($c['TITRE']);
        }
        if (isset($c['C_NAT'])) {
            $p[] = 'de nature IG '.self::celluleEnMots($c['C_NAT']);
        }
        if (isset($c['CODE'])) {
            $p[] = 'ligne SROT '.self::celluleEnMots($c['CODE']);
        }
        unset($c['CODE_RENSEIGNE'], $c['TITRE'], $c['C_NAT'], $c['CODE']);

        return [...$p, ...self::generique($c)];
    }

    /**
     * @param array<string, string> $c
     *
     * @return list<string>
     */
    private static function cdelExercice(array $c): array
    {
        $p = [];
        $courant = mb_strtolower(trim($c['EST_COURANT'] ?? ''));
        if ($courant === 'vrai') {
            $p[] = "dont le n° d'AD commence par l'année de l'exercice";
        } elseif ($courant === 'faux') {
            $p[] = "dont le n° d'AD ne commence pas par l'année de l'exercice";
        }
        if (isset($c['PREFIXE'])) {
            $p[] = "n° d'AD commençant par ".self::celluleEnMots($c['PREFIXE']);
        }
        if (isset($c['C_REF1'])) {
            $p[] = "n° d'AD ".self::celluleEnMots($c['C_REF1']);
        }
        unset($c['EST_COURANT'], $c['PREFIXE'], $c['C_REF1']);

        return [...$p, ...self::generique($c)];
    }

    /**
     * Colonnes sans phrase dédiée : leurs mots, puis la valeur en mots.
     *
     * @param array<string, string> $c
     *
     * @return list<string>
     */
    private static function generique(array $c): array
    {
        $p = [];
        foreach ($c as $col => $cellule) {
            $p[] = VocabulaireFlechage::colonneEnMots($col).' '.self::celluleEnMots($cellule);
        }

        return $p;
    }

    private static function sujet(string $table): string
    {
        return VocabulaireFlechage::TYPES[$table]['sujet'] ?? VocabulaireFlechage::libelleTable($table);
    }

    private static function poste(string $cellule): string
    {
        $c = trim($cellule);
        if (str_starts_with($c, '!')) {
            return 'payés par un poste autre que '.self::liste(self::valeurs(substr($c, 1)));
        }
        $v = self::valeurs($c);

        return (\count($v) > 1 ? 'payés par les postes ' : 'payés par le poste ').self::liste($v);
    }

    private static function natureOperation(string $cellule): string
    {
        $c = strtoupper(str_replace(' ', '', trim($cellule)));
        if ($c === '!N|B' || $c === '!B|N') {
            return "qui sont des opérations d'ordre (ni N ni B)";
        }

        return "nature d'opération ".self::celluleEnMots($cellule);
    }

    private static function compte(string $cellule): string
    {
        $c = trim($cellule);
        $v = self::valeurs(ltrim($c, '!'));
        $mot = \count($v) > 1 ? 'comptes ' : 'compte ';

        return $mot.self::celluleEnMots($c);
    }

    private static function titre(string $cellule): string
    {
        $c = trim($cellule);
        $neg = str_starts_with($c, '!');
        $brut = $neg ? substr($c, 1) : $c;
        if (preg_match('/^[\d|\s]+$/', $brut) !== 1) {
            return 'titre '.self::celluleEnMots($c);
        }
        $libelles = array_map(
            static fn (string $t): string => VocabulaireFlechage::libelleTitre($t),
            self::valeurs($brut),
        );

        return ($neg ? 'titre autre que ' : 'titre ').self::liste($libelles);
    }

    private static function commencantPar(string $mot, string $cellule): string
    {
        $c = trim($cellule);
        if (str_starts_with($c, '!')) {
            return $mot.' ne commençant pas par '.self::celluleEnMots(substr($c, 1));
        }

        return $mot.' commençant par '.self::celluleEnMots($c);
    }

    /**
     * @return list<string>
     */
    private static function valeurs(string $cellule): array
    {
        return array_values(array_filter(
            array_map('trim', explode('|', $cellule)),
            static fn (string $v): bool => $v !== '',
        ));
    }

    /**
     * « a », « a ou b », « a, b ou c » ; au-delà de 4 : « a, b, c, d et N autres ».
     *
     * @param list<string> $valeurs
     */
    private static function liste(array $valeurs, ?string $guillemets = null): string
    {
        if ($guillemets !== null) {
            $valeurs = array_map(static fn (string $v): string => '« '.$v.' »', $valeurs);
        }
        $n = \count($valeurs);
        if ($n === 0) {
            return '';
        }
        if ($n > self::MAX_VALEURS) {
            $reste = $n - self::MAX_VALEURS;

            return implode(', ', \array_slice($valeurs, 0, self::MAX_VALEURS)).' et '.$reste.($reste > 1 ? ' autres' : ' autre');
        }
        if ($n === 1) {
            return $valeurs[0];
        }

        return implode(', ', \array_slice($valeurs, 0, -1)).' ou '.$valeurs[$n - 1];
    }
}
