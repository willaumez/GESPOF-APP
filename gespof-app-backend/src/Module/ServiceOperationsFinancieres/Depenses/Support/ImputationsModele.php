<?php

declare(strict_types=1);

namespace App\Module\ServiceOperationsFinancieres\Depenses\Support;

/**
 * Modèle 79 lignes Imputations Dépenses (CSV 42 / MODELE_GRILLE, lot 6).
 *
 * @phpstan-type LigneModele array{
 *   ligne: int,
 *   libelle: string,
 *   brute: ?string,
 *   role: string,
 *   code_srot: ?string,
 *   feuilles_sources: ?string,
 *   formule: ?string,
 *   remarque: ?string
 * }
 */
final class ImputationsModele
{
    /** @var list<LigneModele>|null */
    private static ?array $cache = null;

    /**
     * @return list<LigneModele>
     */
    public static function lignes(?string $cheminCsv = null): array
    {
        if (self::$cache !== null && $cheminCsv === null) {
            return self::$cache;
        }

        $chemin = $cheminCsv ?? self::cheminDefaut();
        if (!is_file($chemin)) {
            throw new \RuntimeException('Modèle imputations introuvable : '.$chemin);
        }

        $fh = fopen($chemin, 'rb');
        if ($fh === false) {
            throw new \RuntimeException('Lecture impossible : '.$chemin);
        }

        $entete = fgetcsv($fh, 0, ';', '"', '\\');
        if (!\is_array($entete)) {
            fclose($fh);
            throw new \RuntimeException('CSV imputations vide.');
        }

        $out = [];
        while (($row = fgetcsv($fh, 0, ';', '"', '\\')) !== false) {
            if ($row === [null] || $row === []) {
                continue;
            }
            $ligne = (int) ($row[0] ?? 0);
            if ($ligne < 3) {
                continue;
            }
            $code = trim((string) ($row[4] ?? ''));
            $formule = trim((string) ($row[6] ?? ''));
            $out[] = [
                'ligne' => $ligne,
                'libelle' => trim((string) ($row[1] ?? '')),
                'brute' => ($b = trim((string) ($row[2] ?? ''))) !== '' ? $b : null,
                'role' => strtoupper(trim((string) ($row[3] ?? 'AGREGAT'))),
                'code_srot' => $code !== '' ? $code : null,
                'feuilles_sources' => ($f = trim((string) ($row[5] ?? ''))) !== '' ? $f : null,
                'formule' => $formule !== '' ? $formule : null,
                'remarque' => ($r = trim((string) ($row[7] ?? ''))) !== '' ? $r : null,
            ];
        }
        fclose($fh);

        if ($cheminCsv === null) {
            self::$cache = $out;
        }

        return $out;
    }

    public static function cheminDefaut(): string
    {
        return \dirname(__DIR__, 5).'/resources/sof/parametrable/listes/42-depenses-manuelles-imputations.csv';
    }

    /**
     * Lignes 76–80 : la macro Excel ne les efface pas (à confirmer).
     */
    public static function estProtegeeInitialisation(int $ligne): bool
    {
        return $ligne >= 76 && $ligne <= 80;
    }
}
