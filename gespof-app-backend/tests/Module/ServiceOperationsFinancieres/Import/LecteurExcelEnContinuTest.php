<?php

declare(strict_types=1);

namespace App\Tests\Module\ServiceOperationsFinancieres\Import;

use App\Module\ServiceOperationsFinancieres\Imports\Format\LecteurExcelEnContinu;
use PhpOffice\PhpSpreadsheet\Cell\DataType;
use PhpOffice\PhpSpreadsheet\Shared\Date;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer\Xls;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use PHPUnit\Framework\TestCase;

/**
 * Lecture en continu : valeurs brutes (date typée en « AAAA-MM-JJ » quel que soit l'affichage,
 * formule calculée, nombres et texte tels quels), lignes vides gardées pour les n° de ligne, choix de
 * la feuille active, CSV et ancien format .xls.
 */
final class LecteurExcelEnContinuTest extends TestCase
{
    /** @var list<string> */
    private array $fichiers = [];

    protected function tearDown(): void
    {
        foreach ($this->fichiers as $f) {
            @unlink($f);
        }
    }

    public function testValeursBrutesEtNumerosDeLigne(): void
    {
        $lignes = iterator_to_array((new LecteurExcelEnContinu())->lignes($this->classeur(static fn (Spreadsheet $c) => new Xlsx($c), 'xlsx')));

        self::assertSame(['D_CPTA', 'CODE', 'MONTANT', 'DOUBLE'], $lignes[1]);
        // 3 janvier affiché à l'américaine (01/03/2025) : la valeur reste le 3 janvier.
        self::assertSame(['2025-01-03', '0049', 1500, 3000], $lignes[2]);
        self::assertSame(['03/01/2025', 'A', 12.5, 25], $lignes[3]);
        self::assertSame([], array_filter($lignes[4], static fn ($v) => $v !== null && $v !== ''), 'Ligne vide gardée.');
        self::assertSame('2025-12-31', $lignes[5][0]);
    }

    public function testFeuilleActiveEtNomsDesFeuilles(): void
    {
        $lecteur = new LecteurExcelEnContinu();
        $chemin = $this->classeur(static fn (Spreadsheet $c) => new Xlsx($c), 'xlsx', active: 1);

        self::assertSame(['AUTRE'], iterator_to_array($lecteur->lignes($chemin))[1]);
        $feuilles = [];
        foreach ($lecteur->feuilles($chemin) as $f) {
            $feuilles[] = [$f['nom'], $f['active']];
        }
        self::assertSame([['Données', false], ['Seconde', true]], $feuilles);
    }

    public function testCsvAuPointVirgule(): void
    {
        $chemin = sys_get_temp_dir().\DIRECTORY_SEPARATOR.'sof_test_continu_'.bin2hex(random_bytes(3)).'.csv';
        file_put_contents($chemin, "D_CPTA;MONTANT\n03/01/2025;1500\n");
        $this->fichiers[] = $chemin;

        self::assertSame([1 => ['D_CPTA', 'MONTANT'], 2 => ['03/01/2025', '1500']], iterator_to_array((new LecteurExcelEnContinu())->lignes($chemin)));
    }

    public function testAncienFormatXls(): void
    {
        $lignes = iterator_to_array((new LecteurExcelEnContinu())->lignes($this->classeur(static fn (Spreadsheet $c) => new Xls($c), 'xls')));

        self::assertSame('2025-01-03', $lignes[2][0]);
        self::assertSame(3000, (int) $lignes[2][3]);
    }

    /**
     * @param callable(Spreadsheet): (Xlsx|Xls) $ecrivain
     */
    private function classeur(callable $ecrivain, string $extension, int $active = 0): string
    {
        $classeur = new Spreadsheet();
        $feuille = $classeur->getActiveSheet();
        $feuille->setTitle('Données');
        $feuille->fromArray([['D_CPTA', 'CODE', 'MONTANT', 'DOUBLE']]);
        $feuille->setCellValue('A2', Date::PHPToExcel(new \DateTimeImmutable('2025-01-03')));
        $feuille->getStyle('A2')->getNumberFormat()->setFormatCode('mm/dd/yyyy');
        $feuille->setCellValueExplicit('B2', '0049', DataType::TYPE_STRING);
        $feuille->setCellValue('C2', 1500);
        $feuille->setCellValue('D2', '=C2*2');
        $feuille->setCellValueExplicit('A3', '03/01/2025', DataType::TYPE_STRING);
        $feuille->setCellValue('B3', 'A');
        $feuille->setCellValue('C3', 12.5);
        $feuille->setCellValue('D3', '=C3*2');
        $feuille->setCellValue('A5', Date::PHPToExcel(new \DateTimeImmutable('2025-12-31')));
        $feuille->getStyle('A5')->getNumberFormat()->setFormatCode('dd/mm/yyyy');
        $classeur->createSheet()->setTitle('Seconde')->fromArray([['AUTRE']]);
        $classeur->setActiveSheetIndex($active);

        $chemin = sys_get_temp_dir().\DIRECTORY_SEPARATOR.'sof_test_continu_'.bin2hex(random_bytes(3)).'.'.$extension;
        $ecrivain($classeur)->save($chemin);
        $this->fichiers[] = $chemin;

        return $chemin;
    }
}
