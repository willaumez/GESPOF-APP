<?php

declare(strict_types=1);

namespace App\Module\ServiceOperationsFinancieres\Execution\Service;

use App\Module\ServiceOperationsFinancieres\Commun\Support\LigneImportUtilitaire;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;

/**
 * Mise en page RAP Global (SPEC-RAP-situation §5) — état final xlsx.
 */
final class RapClasseurFinalWriter
{
    /**
     * @param array<string, mixed> $resultatBrut
     * @param array<string, mixed> $parametres
     *
     * @return array{chemin: string, sha256: string}
     */
    public function ecrire(array $resultatBrut, array $parametres, string $chemin): array
    {
        if (\function_exists('ini_set')) {
            @ini_set('memory_limit', '2048M');
            @ini_set('max_execution_time', '600');
        }

        $dir = dirname($chemin);
        if (!is_dir($dir) && !mkdir($dir, 0775, true) && !is_dir($dir)) {
            throw new \RuntimeException('Impossible de créer le dossier RAP production.');
        }

        $ss = new Spreadsheet();
        $ss->removeSheetByIndex(0);
        $totaux = $resultatBrut['totaux'] ?? [];
        $dateValeur = (string) ($totaux['date_valeur'] ?? '');
        $annee = (int) ($totaux['annee'] ?? date('Y'));

        $this->feuilleGarde($ss, $dateValeur, $annee);
        $this->feuilleSommaire($ss, $resultatBrut, $parametres);
        $this->feuilleSynthese($ss, $resultatBrut, $annee);

        $inclureSynthese2 = (bool) ($parametres['P16'] ?? true);
        if ($inclureSynthese2) {
            $this->feuilleSynthese2($ss, $resultatBrut, $annee);
        }

        $this->feuilleDetail($ss, 'CDEL', RapExtractionsApercuService::COLONNES_CDEL, $resultatBrut['lignes_cdel'] ?? []);

        $garderVides = (($parametres['P17'] ?? 'garder_vide') === 'garder_vide');
        foreach (($resultatBrut['vues'] ?? []) as $nom => $lignes) {
            if (!$garderVides && $lignes === []) {
                continue;
            }
            $titre = mb_substr((string) $nom, 0, 31);
            $this->feuilleDetail($ss, $titre, RapSituationService::COLONNES_RAP, $lignes);
            if ($lignes === [] && $garderVides) {
                $sheet = $ss->getSheetByName($titre);
                $sheet?->setCellValue('A2', 'Aucun reste à payer');
            }
        }

        $writer = new Xlsx($ss);
        $writer->save($chemin);
        $sha = hash_file('sha256', $chemin) ?: '';

        return ['chemin' => $chemin, 'sha256' => $sha];
    }

    private function feuilleGarde(Spreadsheet $ss, string $dateValeur, int $annee): void
    {
        $s = $ss->createSheet();
        $s->setTitle('Garde');
        $s->setCellValue('A1', 'RÉPUBLIQUE GABONAISE');
        $s->setCellValue('A3', 'Situation des restes à payer');
        $s->setCellValue('A4', sprintf('Exercice %d — Date de valeur %s', $annee, $dateValeur));
        $s->getStyle('A1')->getFont()->setBold(true)->setSize(16);
        $s->getStyle('A3')->getFont()->setBold(true)->setSize(14);
    }

    /**
     * @param array<string, mixed> $resultat
     * @param array<string, mixed> $parametres
     */
    private function feuilleSommaire(Spreadsheet $ss, array $resultat, array $parametres): void
    {
        $s = $ss->createSheet();
        $s->setTitle('Sommaire');
        $s->setCellValue('A1', 'Sommaire');
        $s->getStyle('A1')->getFont()->setBold(true);
        $row = 3;
        $feuilles = ['Garde', 'Sommaire', 'RAP Synthèse'];
        if ($parametres['P16'] ?? true) {
            $feuilles[] = 'RAP Synthèse (2)';
        }
        $feuilles[] = 'CDEL';
        foreach (array_keys($resultat['vues'] ?? []) as $nom) {
            $feuilles[] = (string) $nom;
        }
        foreach ($feuilles as $f) {
            $s->setCellValue([1, $row], $f);
            ++$row;
        }
    }

    /**
     * @param array<string, mixed> $resultat
     */
    private function feuilleSynthese(Spreadsheet $ss, array $resultat, int $annee): void
    {
        $s = $ss->createSheet();
        $s->setTitle('RAP Synthèse');
        $matrice = $resultat['synthese']['matrice'] ?? [];
        $totaux = $resultat['synthese']['totaux'] ?? [];

        $s->setCellValue('A1', 'RAP Synthèse');
        $s->getStyle('A1')->getFont()->setBold(true);
        $s->setCellValue('A3', 'Restes à payer sur exercices antérieurs');
        $s->setCellValue('B3', 'Fonctionnement');
        $s->setCellValue('C3', 'Investissement');
        $s->setCellValue('D3', 'Total');
        $s->getStyle('A3:D3')->getFont()->setBold(true);

        $row = 4;
        $libs = [
            'ENT' => 'Entreprises',
            'AGC' => 'Agences comptables',
            'TPG' => 'Mises à disposition',
            'CDEL' => 'Crédits délégués',
        ];
        foreach ($libs as $cat => $lib) {
            [$fct, $inv] = $this->fctInv($matrice, $cat, 'ANT');
            $s->setCellValue([1, $row], $lib);
            $s->setCellValue([2, $row], $fct);
            $s->setCellValue([3, $row], $inv);
            $s->setCellValue([4, $row], bcadd($fct, $inv, 2));
            ++$row;
        }
        $s->setCellValue([1, $row], 'Total général');
        $s->setCellValue([4, $row], (string) ($totaux['antérieurs'] ?? '0'));
        $s->getStyle([1, $row, 4, $row])->getFont()->setBold(true);

        $row += 2;
        $s->setCellValue([1, $row], sprintf('Restes à payer de l\'exercice %d', $annee));
        ++$row;
        $s->setCellValue([1, $row], 'Catégorie');
        $s->setCellValue([2, $row], 'Fonctionnement');
        $s->setCellValue([3, $row], 'Investissement');
        $s->setCellValue([4, $row], 'Total');
        $s->getStyle([1, $row, 4, $row])->getFont()->setBold(true);
        ++$row;
        foreach ($libs as $cat => $lib) {
            [$fct, $inv] = $this->fctInv($matrice, $cat, 'CRN');
            $s->setCellValue([1, $row], $lib);
            $s->setCellValue([2, $row], $fct);
            $s->setCellValue([3, $row], $inv);
            $s->setCellValue([4, $row], bcadd($fct, $inv, 2));
            ++$row;
        }
        $s->setCellValue([1, $row], 'Total général');
        $totalGen = (string) ($totaux['total'] ?? $resultat['totaux']['total_general'] ?? '0');
        $s->setCellValue([4, $row], $totalGen);
        $s->getStyle([1, $row, 4, $row])->getFont()->setBold(true);
    }

    /**
     * @param array<string, mixed> $resultat
     */
    private function feuilleSynthese2(Spreadsheet $ss, array $resultat, int $annee): void
    {
        $s = $ss->createSheet();
        $s->setTitle('RAP Synthèse (2)');
        $s->setCellValue('A1', 'RAP Synthèse (2) — antérieurs par exercice');
        $s->getStyle('A1')->getFont()->setBold(true);

        $parEx = [];
        foreach (($resultat['lignes_rap'] ?? []) as $l) {
            if (($l['EXERCICE'] ?? '') !== 'ANT') {
                continue;
            }
            $ex = (int) ($l['EX'] ?? 0);
            $cat = (string) ($l['C_CATEG'] ?? '');
            $parEx[$ex][$cat] = bcadd($parEx[$ex][$cat] ?? '0.00', (string) ($l['RAP'] ?? '0'), 2);
        }
        ksort($parEx);
        $row = 3;
        foreach ($parEx as $ex => $cats) {
            $s->setCellValue([1, $row], sprintf('Exercice %d', $ex));
            $s->getStyle([1, $row])->getFont()->setBold(true);
            ++$row;
            foreach (['ENT' => 'Entreprises', 'AGC' => 'Agences comptables', 'TPG' => 'Mises à disposition'] as $c => $lib) {
                $s->setCellValue([1, $row], $lib);
                $s->setCellValue([2, $row], $cats[$c] ?? '0.00');
                ++$row;
            }
            $s->setCellValue([1, $row], 'Total');
            $tot = '0.00';
            foreach ($cats as $m) {
                $tot = bcadd($tot, (string) $m, 2);
            }
            $s->setCellValue([2, $row], $tot);
            $row += 2;
        }
        $s->setCellValue([1, $row], sprintf('Exercice courant %d (rappel)', $annee));
    }

    /**
     * @param list<string>               $colonnes
     * @param list<array<string, mixed>> $lignes
     */
    private function feuilleDetail(Spreadsheet $ss, string $titre, array $colonnes, array $lignes): void
    {
        $sheet = $ss->createSheet();
        $sheet->setTitle(mb_substr($titre, 0, 31));
        $c = 1;
        foreach ($colonnes as $col) {
            $sheet->setCellValue([$c, 1], $col);
            ++$c;
        }
        $sheet->getStyle('1:1')->getFont()->setBold(true);
        $sheet->getPageSetup()->setRowsToRepeatAtTopByStartAndEnd(1, 1);
        $r = 2;
        foreach ($lignes as $ligne) {
            $c = 1;
            foreach ($colonnes as $col) {
                $sheet->setCellValue([$c, $r], $ligne[$col] ?? null);
                ++$c;
            }
            ++$r;
        }
    }

    /**
     * @param list<array<string, mixed>> $matrice
     *
     * @return array{0: string, 1: string}
     */
    private function fctInv(array $matrice, string $cat, string $bloc): array
    {
        foreach ($matrice as $m) {
            if (($m['c_categ'] ?? '') === $cat && ($m['bloc'] ?? '') === $bloc) {
                return [
                    LigneImportUtilitaire::montant($m['fct'] ?? '0'),
                    LigneImportUtilitaire::montant($m['inv'] ?? '0'),
                ];
            }
        }

        return ['0.00', '0.00'];
    }
}
