<?php

declare(strict_types=1);

namespace App\Module\ServiceOperationsFinancieres\Imports\Format;

use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;

final class ModeleExcelGenerateur
{
    public function generer(FormatImportDefinition $format): string
    {
        $spreadsheet = new Spreadsheet();
        $donnees = $spreadsheet->getActiveSheet();
        if ($format->nomFeuille() !== null) {
            $donnees->setTitle(mb_substr($format->nomFeuille(), 0, 31));
        } else {
            $donnees->setTitle('Données');
        }

        $ligneEntete = $format->ligneEnTete();
        $col = 1;
        foreach ($format->colonnes() as $definition) {
            $donnees->setCellValue([$col, $ligneEntete], $definition->nomCanonique);
            ++$col;
        }

        $ligne = $ligneEntete + 1;
        foreach ($format->lignesModele() as $prefill) {
            $donnees->setCellValue([1, $ligne], $prefill['code']);
            $donnees->setCellValue([2, $ligne], $prefill['libelle']);
            ++$ligne;
        }

        $notice = $spreadsheet->createSheet();
        $notice->setTitle('Notice');
        $notice->setCellValue('A1', 'Format '.$format->code().' — '.$format->libelle());
        $notice->setCellValue('A3', 'Unité des montants : '.$format->uniteMontant()->value);
        $notice->setCellValue('A5', 'Ligne d\'en-tête : '.$format->ligneEnTete());
        $notice->setCellValue('A7', 'Colonnes obligatoires :');
        $row = 8;
        foreach ($format->colonnes() as $c) {
            if ($c->obligatoire) {
                $notice->setCellValue('A'.$row, '• '.$c->nomCanonique);
                ++$row;
            }
        }
        $notice->setCellValue('A'.($row + 1), 'Les colonnes inconnues sont ignorées (avertissement à l\'aperçu).');

        $chemin = sys_get_temp_dir().\DIRECTORY_SEPARATOR.'sof_modele_'.$format->code().'_'.bin2hex(random_bytes(4)).'.xlsx';
        (new Xlsx($spreadsheet))->save($chemin);

        return $chemin;
    }
}