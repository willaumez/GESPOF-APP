<?php

declare(strict_types=1);

namespace App\Module\ServiceOperationsFinancieres\Support\Rapports;

/**
 * Table Rapport Fiche SROT — SPEC §11 / CSV 65 (115 variables).
 *
 * Résolution INDEX(Résumé_0!ligne, colonne) avec colonne dérivée du mois
 * (Prévision / Taux / Cumul), comme les formules Excel de la feuille.
 */
final class TableRapportFiche
{
    public const LISTE65 = '65-table-rapport-fiche-srot.csv';
    public const LISTE76 = '76-resume-0-fiche-srot-2025-11-30.csv';

    /**
     * @param list<array<string, mixed>> $definitions
     */
    public function __construct(
        private readonly array $definitions,
    ) {
    }

    public static function depuisCsv(string $chemin): self
    {
        if (!is_file($chemin)) {
            throw new \InvalidArgumentException(sprintf('Table Rapport introuvable : %s', $chemin));
        }
        $fh = fopen($chemin, 'rb');
        if ($fh === false) {
            throw new \RuntimeException(sprintf('Lecture impossible : %s', $chemin));
        }
        $header = fgetcsv($fh, 0, ';', '"', '\\');
        unset($header);
        $defs = [];
        while (($row = fgetcsv($fh, 0, ';', '"', '\\')) !== false) {
            $nom = trim((string) ($row[1] ?? ''));
            if ($nom === '' || $nom === 'Nom') {
                continue;
            }
            $defs[] = [
                'nom' => $nom,
                'document' => trim((string) ($row[2] ?? '')),
                'rapport' => trim((string) ($row[3] ?? '')),
                'mois_ref' => self::parseIntOuNull($row[4] ?? null),
                'c_ref' => self::parseIntOuNull($row[5] ?? null),
                'prevision' => self::parseBool($row[6] ?? null),
                'taux' => self::parseBool($row[7] ?? null),
                'cumul' => self::parseBool($row[8] ?? null),
                'ligne' => self::parseIntOuNull($row[9] ?? null),
                'colonne' => self::parseIntOuNull($row[10] ?? null),
                'valeur_ref' => trim((string) ($row[11] ?? '')),
                'valeur_m_ref' => trim((string) ($row[12] ?? '')),
                'formules' => trim((string) ($row[13] ?? '')),
            ];
        }
        fclose($fh);

        return new self($defs);
    }

    /**
     * @return list<array{
     *   nom: string,
     *   document: string,
     *   rapport: string,
     *   valeur: string,
     *   valeur_brute: string,
     *   ligne: ?int,
     *   colonne: ?int,
     *   source: string
     * }>
     */
    public function resoudre(Resume0Grille $grille, int $mois, int $annee): array
    {
        $out = [];
        foreach ($this->definitions as $d) {
            $ligne = $d['ligne'];
            $colonne = $d['colonne'];
            $source = 'statique';
            $brute = '';

            if ($ligne !== null && $ligne > 0) {
                $colonne = self::colonneIndex(
                    $mois,
                    (bool) $d['prevision'],
                    (bool) $d['taux'],
                    (bool) $d['cumul'],
                );
                $brute = $grille->valeur($ligne, $colonne);
                $source = sprintf('Résumé_0!%d,%d', $ligne, $colonne);
                $valeur = self::formater($brute, (bool) $d['taux'], (string) $d['formules']);
            } else {
                $valeur = match ($d['nom']) {
                    'annee' => (string) $annee,
                    'mois' => self::moisFr($mois),
                    'date' => sprintf('%d %s %d', self::dernierJour($mois, $annee), self::moisFr($mois), $annee),
                    'loi' => sprintf('loi de finances initiale %d', $annee),
                    default => (string) ($d['valeur_ref'] !== '' ? $d['valeur_ref'] : ($d['valeur_m_ref'] ?? '')),
                };
                if ($d['nom'] === 'ressources_globales' && $grille->aLigne(40)) {
                    // LFI col B = 2
                    $brute = $grille->valeur(40, 2);
                    $valeur = self::formaterMilliards($brute);
                    $source = 'Résumé_0!40,2/1000';
                }
            }

            // Commentaires texte (MBCP) — garder la référence.
            if (($d['document'] === 'RD' || $d['document'] === 'COVID' || $d['document'] === 'Appuis' || $d['document'] === 'Projets' || $d['document'] === 'RAP')
                && $ligne === null
                && $d['valeur_ref'] !== ''
                && !in_array($d['nom'], ['annee', 'mois', 'date', 'loi', 'ressources_globales'], true)
                && !str_starts_with((string) $d['formules'], 'K=+TEXT(INDEX')
            ) {
                if ($valeur === '' || $valeur === '0') {
                    $valeur = (string) $d['valeur_ref'];
                    $source = 'table_rapport.K';
                }
            }

            $out[] = [
                'nom' => (string) $d['nom'],
                'document' => (string) $d['document'],
                'rapport' => (string) $d['rapport'],
                'valeur' => $valeur,
                'valeur_brute' => $brute,
                'ligne' => $ligne,
                'colonne' => $colonne,
                'source' => $source,
                'valeur_ref' => (string) $d['valeur_ref'],
            ];
        }

        return $out;
    }

    /**
     * Colonne Excel Résumé_0 pour le mois (formule E / J de Table Rapport).
     */
    public static function colonneIndex(int $mois, bool $prevision, bool $taux, bool $cumul): int
    {
        $mois = max(1, min(12, $mois));
        $e = $mois === 1 ? 4 : 1 + ($mois - 1) * 6;
        $notF = $prevision ? 0 : 1;
        $notFTimesG = $prevision ? 0 : ($taux ? 1 : 0);
        if ($cumul) {
            $extraCumul = $mois > 1 ? 3 : 0;

            return $e + $extraCumul + $notF + $notFTimesG;
        }

        return $e + $notF + $notFTimesG;
    }

    /**
     * @return list<array<string, mixed>>
     */
    public function definitions(): array
    {
        return $this->definitions;
    }

    public function count(): int
    {
        return count($this->definitions);
    }

    private static function formater(string $brute, bool $estTaux, string $formules): string
    {
        if ($brute === '' || !is_numeric($brute)) {
            return $brute;
        }
        // Taux Résumé_0 ≈ 1,055 → « 105,5 % » (ratio, pas fraction Excel).
        if ($estTaux || (str_contains($formules, '%') && str_contains($formules, 'INDEX'))) {
            $pct = bcmul($brute, '100', 4);

            return number_format((float) $pct, 1, ',', ' ').' %';
        }
        $v = $brute;
        if (str_contains($formules, '-INDEX') && bccomp($v, '0', 12) < 0) {
            $v = bcmul($v, '-1', 12);
        }
        if (str_contains($formules, '/1000') || str_contains($formules, 'INDEX')) {
            return self::formaterMilliards($v);
        }

        return self::formaterMilliards($v);
    }

    private static function formaterMilliards(string $millionsFcfa): string
    {
        $m = bcdiv($millionsFcfa, '1000', 6);

        return number_format((float) $m, 2, ',', ' ');
    }

    private static function parseBool(mixed $v): bool
    {
        $s = strtolower(trim((string) $v));

        return in_array($s, ['true', '1', 'vrai', 'yes'], true);
    }

    private static function parseIntOuNull(mixed $v): ?int
    {
        $s = trim((string) $v);
        if ($s === '' || !is_numeric($s)) {
            return null;
        }

        return (int) $s;
    }

    private static function moisFr(int $mois): string
    {
        return [
            1 => 'janvier', 2 => 'février', 3 => 'mars', 4 => 'avril',
            5 => 'mai', 6 => 'juin', 7 => 'juillet', 8 => 'août',
            9 => 'septembre', 10 => 'octobre', 11 => 'novembre', 12 => 'décembre',
        ][$mois] ?? (string) $mois;
    }

    private static function dernierJour(int $mois, int $annee): int
    {
        return (int) (new \DateTimeImmutable(sprintf('%04d-%02d-01', $annee, $mois)))
            ->modify('last day of this month')
            ->format('d');
    }
}
