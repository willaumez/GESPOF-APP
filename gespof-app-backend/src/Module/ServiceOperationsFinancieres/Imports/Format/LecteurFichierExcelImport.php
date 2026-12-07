<?php

declare(strict_types=1);

namespace App\Module\ServiceOperationsFinancieres\Imports\Format;

use App\Module\ServiceOperationsFinancieres\Imports\Format\Enum\ModeFeuilleImport;
use App\Module\ServiceOperationsFinancieres\Imports\Format\Enum\TypeColonneImport;
use App\Shared\Exception\DonneesInvalidesException;
use PhpOffice\PhpSpreadsheet\IOFactory;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;

final class LecteurFichierExcelImport
{
    public function __construct(
        private readonly ControleEnTetesImport $controleEnTetesImport,
    ) {
    }

    /**
     * @return array{
     *   controle: array<string, mixed>,
     *   nb_lignes: int,
     *   apercu: list<array<string, mixed>>,
     *   anomalies: list<array<string, mixed>>,
     *   montant_total: string
     * }
     */
    public function analyser(string $cheminFichier, FormatImportDefinition $format): array
    {
        try {
            $spreadsheet = IOFactory::load($cheminFichier);
        } catch (\Throwable $e) {
            throw new DonneesInvalidesException('Impossible de lire le fichier Excel : '.$e->getMessage());
        }

        $feuilles = $this->selectionnerFeuilles($spreadsheet, $format);
        if ($feuilles === []) {
            throw new DonneesInvalidesException('Aucune feuille exploitable dans le fichier.');
        }

        $lignes = [];
        $controle = ['valide' => true, 'manquantes' => [], 'inconnues' => [], 'colonnes' => []];
        $anomalies = [];

        foreach ($feuilles as $feuille) {
            $rows = $feuille->toArray(null, true, true, false);
            if ($rows === []) {
                continue;
            }
            $idxEntete = max(0, $format->ligneEnTete() - 1);
            if (!isset($rows[$idxEntete]) || !\is_array($rows[$idxEntete])) {
                throw new DonneesInvalidesException('Ligne d\'en-tête introuvable.');
            }
            $entetes = array_map(static fn ($c) => (string) ($c ?? ''), $rows[$idxEntete]);
            $controleFeuille = $this->controleEnTetesImport->controler($format, $entetes);
            $controle = $controleFeuille;
            if (!$controleFeuille['valide']) {
                continue;
            }
            $map = $controleFeuille['map'];
            for ($i = $idxEntete + 1, $n = \count($rows); $i < $n; ++$i) {
                $row = $rows[$i];
                if (!\is_array($row) || $this->ligneVide($row)) {
                    continue;
                }
                $assoc = [];
                foreach ($map as $col => $idx) {
                    $assoc[$col] = $row[$idx] ?? null;
                }
                $assoc['_ligne'] = $i + 1;
                $lignes[] = $assoc;
                $anomalies = array_merge($anomalies, $this->anomaliesLigne($format, $assoc));
            }
        }

        if (!$controle['valide']) {
            return [
                'controle' => $controle,
                'nb_lignes' => 0,
                'apercu' => [],
                'anomalies' => [],
                'montant_total' => '0.00',
            ];
        }

        $montantTotal = $this->totaliserMontants($format, $lignes);

        return [
            'controle' => $controle,
            'nb_lignes' => \count($lignes),
            'apercu' => \array_slice($lignes, 0, 20),
            'anomalies' => \array_slice($anomalies, 0, 200),
            'montant_total' => $montantTotal,
        ];
    }

    /**
     * Lecture complète (validation import métier, hors jeton d'aperçu).
     *
     * @return list<array<string, mixed>>
     */
    public function lireComplet(string $cheminFichier, FormatImportDefinition $format): array
    {
        $resultat = $this->analyser($cheminFichier, $format);
        if (!($resultat['controle']['valide'] ?? false)) {
            $manq = $resultat['controle']['manquantes'] ?? [];
            throw new DonneesInvalidesException(
                'Colonnes obligatoires manquantes : '.implode(', ', (array) $manq),
            );
        }

        try {
            $spreadsheet = IOFactory::load($cheminFichier);
        } catch (\Throwable $e) {
            throw new DonneesInvalidesException('Impossible de lire le fichier Excel : '.$e->getMessage());
        }

        $feuilles = $this->selectionnerFeuilles($spreadsheet, $format);
        $lignes = [];
        foreach ($feuilles as $feuille) {
            $rows = $feuille->toArray(null, true, true, false);
            if ($rows === []) {
                continue;
            }
            $idxEntete = max(0, $format->ligneEnTete() - 1);
            if (!isset($rows[$idxEntete]) || !\is_array($rows[$idxEntete])) {
                continue;
            }
            $entetes = array_map(static fn ($c) => (string) ($c ?? ''), $rows[$idxEntete]);
            $controleFeuille = $this->controleEnTetesImport->controler($format, $entetes);
            if (!($controleFeuille['valide'] ?? false)) {
                continue;
            }
            $map = $controleFeuille['map'];
            for ($i = $idxEntete + 1, $n = \count($rows); $i < $n; ++$i) {
                $row = $rows[$i];
                if (!\is_array($row) || $this->ligneVide($row)) {
                    continue;
                }
                $assoc = [];
                foreach ($map as $col => $idx) {
                    $assoc[$col] = $row[$idx] ?? null;
                }
                $assoc['_ligne'] = $i + 1;
                $lignes[] = $assoc;
            }
        }

        return $lignes;
    }

    /**
     * @return list<Worksheet>
     */
    private function selectionnerFeuilles(\PhpOffice\PhpSpreadsheet\Spreadsheet $spreadsheet, FormatImportDefinition $format): array
    {
        if ($format->modeFeuille() === ModeFeuilleImport::TOUTES) {
            return $spreadsheet->getAllSheets();
        }
        if ($format->modeFeuille() === ModeFeuilleImport::PAR_MOIS) {
            $out = [];
            foreach ($spreadsheet->getAllSheets() as $sheet) {
                if (!$this->ligneVide($sheet->toArray(null, true, true, false)[0] ?? [])) {
                    $out[] = $sheet;
                }
            }

            return $out;
        }
        if ($format->modeFeuille() === ModeFeuilleImport::NOM_EXACT) {
            $nom = $format->nomFeuille();
            if ($nom !== null) {
                foreach ($spreadsheet->getAllSheets() as $sheet) {
                    if (strcasecmp(trim($sheet->getTitle()), $nom) === 0) {
                        return [$sheet];
                    }
                }
            }
        }

        return [$spreadsheet->getActiveSheet()];
    }

    /**
     * @param list<mixed> $row
     */
    private function ligneVide(array $row): bool
    {
        foreach ($row as $c) {
            if (trim((string) ($c ?? '')) !== '') {
                return false;
            }
        }

        return true;
    }

    /**
     * @param array<string, mixed> $ligne
     *
     * @return list<array<string, mixed>>
     */
    private function anomaliesLigne(FormatImportDefinition $format, array $ligne): array
    {
        $out = [];
        $no = (int) ($ligne['_ligne'] ?? 0);
        foreach ($format->colonnes() as $col) {
            if (!\array_key_exists($col->nomCanonique, $ligne)) {
                continue;
            }
            $v = $ligne[$col->nomCanonique];
            if ($v === null || $v === '') {
                continue;
            }
            if ($col->type === TypeColonneImport::MONTANT && !$this->estMontantValide($v)) {
                $out[] = [
                    'ligne' => $no,
                    'colonne' => $col->nomCanonique,
                    'severite' => 'erreur',
                    'message' => 'Montant non numérique.',
                ];
            }
            if ($col->type === TypeColonneImport::DATE && !$this->estDateValide($v)) {
                $out[] = [
                    'ligne' => $no,
                    'colonne' => $col->nomCanonique,
                    'severite' => 'avertissement',
                    'message' => 'Date invalide ou non reconnue.',
                ];
            }
        }

        if ($format->code() === 'FICHE-COMPTE') {
            $deb = trim((string) ($ligne['DEBIT'] ?? ''));
            $cred = trim((string) ($ligne['CREDIT'] ?? ''));
            if ($deb === '' && $cred === '') {
                $out[] = [
                    'ligne' => $no,
                    'colonne' => 'DEBIT/CREDIT',
                    'severite' => 'erreur',
                    'message' => 'Débit ou crédit requis.',
                ];
            }
        }

        return $out;
    }

    /**
     * @param list<array<string, mixed>> $lignes
     */
    private function totaliserMontants(FormatImportDefinition $format, array $lignes): string
    {
        $colonnes = array_filter(
            $format->colonnes(),
            static fn (ColonneDefinition $c): bool => $c->type === TypeColonneImport::MONTANT,
        );
        $total = '0.00';
        foreach ($lignes as $ligne) {
            foreach ($colonnes as $col) {
                $v = $ligne[$col->nomCanonique] ?? null;
                if ($this->estMontantValide($v)) {
                    $total = bcadd($total, $this->normaliserMontant($v), 2);
                }
            }
        }

        return $total;
    }

    private function estMontantValide(mixed $v): bool
    {
        if (is_int($v) || is_float($v)) {
            return true;
        }
        $s = str_replace([' ', "\xc2\xa0"], '', (string) $v);
        $s = str_replace(',', '.', $s);

        return $s !== '' && is_numeric($s);
    }

    private function normaliserMontant(mixed $v): string
    {
        if (is_int($v) || is_float($v)) {
            return number_format((float) $v, 2, '.', '');
        }
        $s = str_replace([' ', "\xc2\xa0"], '', (string) $v);
        $s = str_replace(',', '.', $s);

        return number_format((float) $s, 2, '.', '');
    }

    private function estDateValide(mixed $v): bool
    {
        if ($v instanceof \DateTimeInterface) {
            return true;
        }
        if (is_numeric($v)) {
            return true;
        }
        $s = trim((string) $v);
        if ($s === '') {
            return false;
        }

        return strtotime($s) !== false || preg_match('#\d{1,2}/\d{1,2}/\d{2,4}#', $s) === 1;
    }
}