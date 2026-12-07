<?php

declare(strict_types=1);

namespace App\Module\ServiceOperationsFinancieres\Commun\Periode\Service;

use App\Module\ServiceOperationsFinancieres\Entite\Periode;
use Dompdf\Dompdf;
use Dompdf\Options;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;

/**
 * Génération PDF (Dompdf) + xlsx (PhpSpreadsheet) pour publication SROT — lot 10.
 *
 * Choix Dompdf : PDF réel (pas HTML renommé), CSS simple, sans binaire externe.
 * Limite : pas de rendu Excel avancé ; les tableaux denses passent mieux en xlsx.
 */
class PublicationDocumentService
{
    /**
     * @param array<string, mixed> $composition
     */
    public function genererPdfSrot(Periode $periode, array $composition): string
    {
        $html = $this->htmlDocument($periode, $composition);
        $options = new Options();
        $options->set('isRemoteEnabled', false);
        $options->set('defaultFont', 'DejaVu Sans');
        $dompdf = new Dompdf($options);
        $dompdf->loadHtml($html, 'UTF-8');
        $dompdf->setPaper('A4', 'landscape');
        $dompdf->render();

        return $dompdf->output() ?? '';
    }

    /**
     * @param array<string, mixed> $composition
     */
    public function genererXlsxSrot(Periode $periode, array $composition): string
    {
        $ss = new Spreadsheet();
        $sheet = $ss->getActiveSheet();
        $sheet->setTitle('SROT');
        $sheet->setCellValue('A1', sprintf(
            'SROT %02d/%d',
            $periode->getMois(),
            $periode->getExercice()->getAnnee(),
        ));
        $sheet->setCellValue('A2', 'Sections');
        $row = 3;
        foreach ($composition['sections'] ?? [] as $sec) {
            $sheet->setCellValue('A'.$row, (string) $sec);
            ++$row;
        }
        $row += 1;
        $sheet->setCellValue('A'.$row, 'Situation');
        ++$row;
        $sheet->fromArray(['Code', 'Libellé', 'Mois', 'Cumul'], null, 'A'.$row);
        ++$row;
        foreach ($composition['situation']['lignes'] ?? [] as $l) {
            $sheet->fromArray([
                (string) ($l['id'] ?? ''),
                (string) ($l['libelle'] ?? ''),
                (string) ($l['mois'] ?? ''),
                (string) ($l['cumul'] ?? ''),
            ], null, 'A'.$row);
            ++$row;
        }

        $tmp = tempnam(sys_get_temp_dir(), 'srot_xlsx_');
        if ($tmp === false) {
            throw new \RuntimeException('Impossible de créer un fichier temporaire xlsx.');
        }
        $writer = new Xlsx($ss);
        $writer->save($tmp);
        $body = file_get_contents($tmp);
        @unlink($tmp);

        return $body !== false ? $body : '';
    }

    /**
     * @param array<string, mixed> $composition
     */
    private function htmlDocument(Periode $periode, array $composition): string
    {
        $annee = $periode->getExercice()->getAnnee();
        $mois = $periode->getMois();
        $sections = $composition['sections'] ?? [];
        $lignes = $composition['situation']['lignes'] ?? [];

        $rows = '';
        foreach ($lignes as $l) {
            $rows .= sprintf(
                '<tr><td>%s</td><td>%s</td><td style="text-align:right">%s</td><td style="text-align:right">%s</td></tr>',
                htmlspecialchars((string) ($l['id'] ?? ''), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'),
                htmlspecialchars((string) ($l['libelle'] ?? ''), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'),
                htmlspecialchars((string) ($l['mois'] ?? ''), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'),
                htmlspecialchars((string) ($l['cumul'] ?? ''), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'),
            );
        }

        $sommaire = '';
        foreach ($sections as $i => $sec) {
            $sommaire .= sprintf('<li>%d. %s</li>', $i + 1, htmlspecialchars((string) $sec, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'));
        }

        return <<<HTML
<!DOCTYPE html>
<html lang="fr">
<head>
<meta charset="UTF-8">
<style>
  body { font-family: DejaVu Sans, sans-serif; font-size: 10pt; color: #0f172a; }
  h1 { font-size: 16pt; margin: 0 0 8px; }
  h2 { font-size: 12pt; margin: 18px 0 6px; color: #1e6650; }
  .meta { color: #64748b; font-size: 9pt; margin-bottom: 12px; }
  table { width: 100%; border-collapse: collapse; }
  th, td { border: 1px solid #e2e8f0; padding: 4px 6px; }
  th { background: #f8fafc; text-align: left; }
  ul { margin: 0; padding-left: 18px; }
  .page-break { page-break-before: always; }
</style>
</head>
<body>
  <h1>GESPOF · SROT</h1>
  <div class="meta">Situation résumée des opérations du Trésor — {$mois}/{$annee}</div>
  <h2>Garde</h2>
  <p>Document officiel figé à la publication. Empreinte archive liée à la période.</p>
  <h2>Sommaire</h2>
  <ul>{$sommaire}</ul>
  <div class="page-break"></div>
  <h2>Situation</h2>
  <table>
    <thead><tr><th>Code</th><th>Libellé</th><th>Mois</th><th>Cumul</th></tr></thead>
    <tbody>{$rows}</tbody>
  </table>
</body>
</html>
HTML;
    }
}
