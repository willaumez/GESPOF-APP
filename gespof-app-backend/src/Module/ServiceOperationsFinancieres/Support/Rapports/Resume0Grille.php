<?php

declare(strict_types=1);

namespace App\Module\ServiceOperationsFinancieres\Support\Rapports;

/**
 * Grille Résumé_0 (colonnes A…BX) pour INDEX(Table Rapport) — lot 12 / CSV 76.
 *
 * Indexation 1-based comme Excel : cellule (ligne, colonne).
 */
final class Resume0Grille
{
    /** @param array<int, array<int, string>> $cells */
    public function __construct(
        private readonly array $cells,
    ) {
    }

    public static function depuisCsv(string $chemin): self
    {
        if (!is_file($chemin)) {
            throw new \InvalidArgumentException(sprintf('Résumé_0 introuvable : %s', $chemin));
        }
        $fh = fopen($chemin, 'rb');
        if ($fh === false) {
            throw new \RuntimeException(sprintf('Lecture impossible : %s', $chemin));
        }
        $header = fgetcsv($fh, 0, ';', '"', '\\');
        unset($header);
        $cells = [];
        while (($row = fgetcsv($fh, 0, ';', '"', '\\')) !== false) {
            $ligneExcel = (int) ($row[0] ?? 0);
            if ($ligneExcel <= 0) {
                continue;
            }
            // Colonnes CSV : 0=ligne, 1=A, 2=B, … → Excel col = index CSV
            for ($i = 1, $n = count($row); $i < $n; ++$i) {
                $brut = trim((string) $row[$i]);
                if ($brut === '' || $brut === '#REF!') {
                    continue;
                }
                $cells[$ligneExcel][$i] = self::normaliserNombre($brut);
            }
        }
        fclose($fh);

        return new self($cells);
    }

    public function valeur(int $ligne, int $colonne): string
    {
        return $this->cells[$ligne][$colonne] ?? '0';
    }

    public function aLigne(int $ligne): bool
    {
        return isset($this->cells[$ligne]);
    }

    /**
     * @return array<int, array<int, string>>
     */
    public function toutes(): array
    {
        return $this->cells;
    }

    private static function normaliserNombre(string $brut): string
    {
        $s = str_replace(["\u{00A0}", ' ', ','], ['', '', '.'], $brut);
        if (!preg_match('/^-?\d+(\.\d+)?$/', $s)) {
            return $brut;
        }

        return bcadd($s, '0', 12);
    }
}
