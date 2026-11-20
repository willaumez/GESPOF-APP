<?php

declare(strict_types=1);

namespace App\Module\ServiceOperationsFinancieres\Support\Recette;

/**
 * Lot 16 — lit criteres-2025-11.csv, correspondances et écarts acceptés.
 */
final class CriteresRecetteLecteur
{
    public function __construct(
        private readonly string $dossierRecette,
    ) {
    }

    public static function depuisRacineProjet(?string $root = null): self
    {
        $base = $root ?? \dirname(__DIR__, 5);

        return new self($base.'/resources/sof/recette');
    }

    /**
     * @return list<array{etat: string, cle: string, attendu: string, unite: string, tolerance: string}>
     */
    public function criteres(string $fichier = 'criteres-2025-11.csv'): array
    {
        $path = $this->dossierRecette.'/'.$fichier;
        $out = [];
        foreach ($this->lireCsv($path) as $r) {
            $out[] = [
                'etat' => (string) ($r['etat'] ?? ''),
                'cle' => (string) ($r['cle'] ?? ''),
                'attendu' => $this->normaliserNombre((string) ($r['attendu'] ?? '0')),
                'unite' => (string) ($r['unite'] ?? 'fcfa'),
                'tolerance' => $this->normaliserNombre((string) ($r['tolerance'] ?? '0')),
            ];
        }

        return $out;
    }

    /**
     * @return list<array{etat: string, ligne: string, colonne: string, motif: string, reference_ecart: string}>
     */
    public function ecartsAcceptes(): array
    {
        $path = $this->dossierRecette.'/ecarts-acceptes.csv';
        $out = [];
        foreach ($this->lireCsv($path) as $r) {
            $out[] = [
                'etat' => (string) ($r['etat'] ?? ''),
                'ligne' => (string) ($r['ligne'] ?? ''),
                'colonne' => (string) ($r['colonne'] ?? ''),
                'motif' => (string) ($r['motif'] ?? ''),
                'reference_ecart' => (string) ($r['reference_ecart'] ?? ''),
            ];
        }

        return $out;
    }

    /**
     * Valeurs de référence extraites du CSV résumé 55 (colonne cumul E).
     *
     * @return array<string, string> libellé → montant
     */
    public function resumeDepuisListe55(string $cheminCsv55): array
    {
        $map = [];
        foreach ($this->lireCsv($cheminCsv55) as $r) {
            $lib = trim((string) ($r['A'] ?? ''));
            if ($lib === '' || str_starts_with($lib, '(')) {
                continue;
            }
            // CSV 55/56 : D = cumul à fin mois (E souvent vide).
            $val = '';
            foreach (['D', 'E', 'C', 'B'] as $col) {
                $cand = trim((string) ($r[$col] ?? ''));
                if ($cand !== '' && is_numeric(str_replace([',', ' '], ['.', ''], $cand))) {
                    $val = $cand;
                    break;
                }
            }
            if ($val === '') {
                continue;
            }
            $map[$lib] = $this->normaliserNombre($val);
        }

        return $map;
    }

    /**
     * @return list<array<string, string>>
     */
    private function lireCsv(string $path): array
    {
        if (!is_file($path)) {
            return [];
        }
        $fh = fopen($path, 'rb');
        if ($fh === false) {
            return [];
        }
        $header = fgetcsv($fh, 0, ';', '"', '\\');
        if (!\is_array($header)) {
            fclose($fh);

            return [];
        }
        $header = array_map(static fn ($h) => trim((string) $h), $header);
        $rows = [];
        while (($data = fgetcsv($fh, 0, ';', '"', '\\')) !== false) {
            if ($data === [null] || $data === false) {
                continue;
            }
            $row = [];
            foreach ($header as $i => $col) {
                $row[$col] = isset($data[$i]) ? trim((string) $data[$i]) : '';
            }
            if (implode('', $row) === '') {
                continue;
            }
            $rows[] = $row;
        }
        fclose($fh);

        return $rows;
    }

    public function normaliserNombre(string $v): string
    {
        $v = str_replace(["\u{00A0}", ' ', ','], ['', '', '.'], trim($v));
        if ($v === '' || !is_numeric($v)) {
            return '0';
        }
        // Éviter les artefacts float (278446.960000000021) : bc via string.
        if (str_contains($v, '.')) {
            [$ent, $dec] = explode('.', $v, 2);
            $dec = substr(rtrim($dec, '0').str_repeat('0', 12), 0, 12);

            return $ent.'.'.$dec;
        }

        return $v.'.000000000000';
    }
}
