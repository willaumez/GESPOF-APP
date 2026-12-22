<?php

declare(strict_types=1);

namespace App\Module\ServiceOperationsFinancieres\Referentiels\Parametrable\Support;

/**
 * Parse et évalue une composition signée de nomenclature SROT
 * (ex. « +184(L21) +185(L22) -400(L23) -401(L24) » ou « +L3 +L13 »).
 *
 * La référence opérationnelle est toujours la ligne RD (Lxx), pas le code SROT.
 * Les totaux d'AGREGAT se calculent uniquement depuis la composition
 * (jamais depuis un arbre parent/enfant). Les lignes DONT et CONTROLE
 * n'entrent dans aucun total.
 */
final class CompositionNomenclature
{
    /**
     * @return list<array{signe: int, ligne: int}>
     */
    public static function parser(string $composition): array
    {
        $composition = trim($composition);
        if ($composition === '') {
            return [];
        }
        $out = [];
        // +103(L4) | +AUU(L83) | +L15 | -L23
        if (preg_match_all(
            '/([+-])?\s*(?:[A-Za-z0-9]*\s*\(\s*L(\d+)\s*\)|L(\d+))/u',
            $composition,
            $m,
            PREG_SET_ORDER,
        ) === false) {
            return [];
        }
        foreach ($m as $match) {
            $signe = (($match[1] ?? '') === '-') ? -1 : 1;
            $ligne = (int) (($match[2] ?? '') !== '' ? $match[2] : ($match[3] ?? '0'));
            if ($ligne < 1) {
                continue;
            }
            $out[] = ['signe' => $signe, 'ligne' => $ligne];
        }

        return $out;
    }

    /**
     * @param array<int|string, string> $montantsParLigneRd montants en texte
     */
    public static function evaluer(string $composition, array $montantsParLigneRd, int $scale = 2): string
    {
        $total = self::zero($scale);
        foreach (self::parser($composition) as $term) {
            $cle = $term['ligne'];
            $brut = $montantsParLigneRd[$cle] ?? $montantsParLigneRd[(string) $cle] ?? '0';
            $montant = self::normaliserMontant($brut, $scale);
            if ($term['signe'] < 0) {
                $montant = bcmul($montant, '-1', $scale);
            }
            $total = bcadd($total, $montant, $scale);
        }

        return $total;
    }

    /**
     * Montants de toutes les lignes RD : ceux des feuilles, puis chaque agrégat selon sa composition.
     * Un agrégat est calculé après ses composants, où qu'ils soient dans la nomenclature (« Recettes
     * hors pétrole », ligne 13, additionne les lignes 15, 52 et 79).
     *
     * @param array<int, string> $compositions composition par ligne RD (agrégats seulement)
     * @param array<int, string> $feuilles     montant par ligne RD
     *
     * @return array<int, string>
     */
    public static function totaliser(array $compositions, array $feuilles, int $scale = 2): array
    {
        $montants = $feuilles;
        $enCours = [];
        $calculer = static function (int $ligne) use (&$calculer, &$montants, &$enCours, $compositions, $scale): void {
            // Déjà connue, sans composition, ou référence circulaire.
            if (isset($montants[$ligne]) || !isset($compositions[$ligne]) || isset($enCours[$ligne])) {
                return;
            }
            $enCours[$ligne] = true;
            foreach (self::parser($compositions[$ligne]) as $terme) {
                $calculer($terme['ligne']);
            }
            $montants[$ligne] = self::evaluer($compositions[$ligne], $montants, $scale);
        };
        foreach (array_keys($compositions) as $ligne) {
            $calculer($ligne);
        }

        return $montants;
    }

    public static function normaliserMontant(mixed $valeur, int $scale = 2): string
    {
        if ($valeur === null || $valeur === '') {
            return self::zero($scale);
        }
        if (\is_int($valeur) || \is_float($valeur)) {
            return bcadd(number_format((float) $valeur, $scale, '.', ''), '0', $scale);
        }
        $s = str_replace([' ', "\u{00A0}", ','], ['', '', '.'], trim((string) $valeur));
        if ($s === '' || !is_numeric($s)) {
            return self::zero($scale);
        }

        return bcadd($s, '0', $scale);
    }

    /**
     * Compare deux montants à 10⁻ⁿ près (bcmath).
     */
    public static function egauxATolerance(string $a, string $b, int $decimals = 6): bool
    {
        $diff = bcsub(
            self::normaliserMontant($a, $decimals),
            self::normaliserMontant($b, $decimals),
            $decimals,
        );
        $abs = ltrim($diff, '-');
        $seuil = '0.'.str_repeat('0', $decimals - 1).'1';

        return bccomp($diff, '0', $decimals) === 0
            || bccomp($abs, $seuil, $decimals) <= 0;
    }

    private static function zero(int $scale): string
    {
        return $scale <= 0 ? '0' : '0.'.str_repeat('0', $scale);
    }
}
