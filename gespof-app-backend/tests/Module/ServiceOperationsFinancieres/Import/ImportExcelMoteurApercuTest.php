<?php

declare(strict_types=1);

namespace App\Tests\Module\ServiceOperationsFinancieres\Import;

use App\Module\ServiceOperationsFinancieres\Imports\Format\ControleEnTetesImport;
use App\Module\ServiceOperationsFinancieres\Imports\Format\FormatImportRegistry;
use App\Module\ServiceOperationsFinancieres\Imports\Format\ImportApercuCache;
use App\Module\ServiceOperationsFinancieres\Imports\Format\ImportExcelDispatch;
use App\Module\ServiceOperationsFinancieres\Imports\Format\ImportExcelMoteur;
use App\Module\ServiceOperationsFinancieres\Imports\Format\ImportLotStubService;
use App\Module\ServiceOperationsFinancieres\Imports\Format\LecteurExcelEnContinu;
use App\Module\ServiceOperationsFinancieres\Imports\Format\LecteurFichierExcelImport;
use App\Module\ServiceOperationsFinancieres\Imports\Extraction\Support\ExtractionRegistry;
use Doctrine\ORM\EntityManagerInterface;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpFoundation\File\UploadedFile;

final class ImportExcelMoteurApercuTest extends TestCase
{
    private EntityManagerInterface&MockObject $em;

    protected function setUp(): void
    {
        $this->em = $this->createMock(EntityManagerInterface::class);
    }

    public function testApercuNeDeclenchePasFlush(): void
    {
        $this->em->expects(self::never())->method('flush');
        $this->em->expects(self::never())->method('persist');

        $registry = new FormatImportRegistry(new ExtractionRegistry());
        $cacheDir = sys_get_temp_dir().\DIRECTORY_SEPARATOR.'sof_test_apercu_'.bin2hex(random_bytes(4));
        $moteur = new ImportExcelMoteur(
            $registry,
            new LecteurFichierExcelImport(new ControleEnTetesImport(), new LecteurExcelEnContinu()),
            new ImportApercuCache($cacheDir),
            $this->createMock(ImportExcelDispatch::class),
            $this->createMock(ImportLotStubService::class),
        );

        $chemin = $this->fichierDgiModeMinimal();
        $upload = new UploadedFile($chemin, 'dgi.xlsx', null, null, true);

        $result = $moteur->apercu('dgi-recettes-codes', $upload);
        self::assertTrue($result['controle']['valide']);
        self::assertNotNull($result['jeton']);
        self::assertSame(1, $result['nb_lignes']);
    }

    private function fichierDgiModeMinimal(): string
    {
        $ss = new Spreadsheet();
        $sheet = $ss->getActiveSheet();
        $sheet->fromArray(['MOIS', 'MODE', 'CODE_SROT', 'MONTANT']);
        $sheet->fromArray([11, 'ETAX', 200, 1000], null, 'A2');
        $chemin = sys_get_temp_dir().\DIRECTORY_SEPARATOR.'sof_test_dgi_'.bin2hex(random_bytes(4)).'.xlsx';
        (new Xlsx($ss))->save($chemin);

        return $chemin;
    }
}