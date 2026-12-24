<?php

declare(strict_types=1);

namespace App\Tests\Module\ServiceOperationsFinancieres;

use App\Module\ServiceOperationsFinancieres\Imports\Service\IgCreditsDeleguesService;
use Doctrine\DBAL\Connection;
use Doctrine\ORM\EntityManagerInterface;
use PhpOffice\PhpSpreadsheet\Cell\DataType;
use PhpOffice\PhpSpreadsheet\Shared\Date;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\HttpFoundation\File\UploadedFile;

/**
 * Import Excel du VIDR IG des crédits délégués (exercice 2032, transaction annulée) : la date
 * comptable est lue dans la valeur brute de la cellule, quel que soit son format d'affichage.
 */
final class IgCreditsDeleguesImportExcelTest extends KernelTestCase
{
    private Connection $connexion;
    private string $fichier = '';

    protected static function getKernelClass(): string
    {
        return \App\Kernel::class;
    }

    protected function setUp(): void
    {
        self::bootKernel();
        $this->connexion = self::getContainer()->get(EntityManagerInterface::class)->getConnection();
        $this->connexion->beginTransaction();
        $this->connexion->executeStatement("INSERT INTO sof_exercice (annee, balance_initiale, prefixe_ad, delai_arriere_jours, statut) VALUES (2032, 0, 32, 0, 'ouvert')");
        $this->connexion->executeStatement("INSERT INTO sof_periode (exercice_annee, mois, statut) VALUES (2032, 3, 'ouverte')");
    }

    protected function tearDown(): void
    {
        if ($this->connexion->isTransactionActive()) {
            $this->connexion->rollBack();
        }
        if ($this->fichier !== '' && is_file($this->fichier)) {
            unlink($this->fichier);
        }
        parent::tearDown();
    }

    public function testLaDateComptableNeDependPasDuFormatDAffichage(): void
    {
        $periode = (int) $this->connexion->fetchOne('SELECT id FROM sof_periode WHERE exercice_annee = 2032 AND mois = 3');

        self::getContainer()->get(IgCreditsDeleguesService::class)->importerExcel(
            $this->fichierVidr([
                // Affichage américain : relu en j/m/aaaa, le 31 janvier devenait une date vide…
                [1, new \DateTimeImmutable('2032-01-31'), 'mm/dd/yyyy'],
                // … et le 5 février devenait le 2 mai.
                [2, new \DateTimeImmutable('2032-02-05'), 'mm/dd/yyyy'],
                [3, new \DateTimeImmutable('2032-03-14'), 'dd/mm/yyyy'],
                // Date saisie en texte.
                [4, '15/03/2032', null],
            ]),
            $periode,
            '2032-01-01',
            '2032-03-31',
        );

        $dates = $this->connexion->fetchAllKeyValue(
            'SELECT o.n_lig_r, o.d_cpta FROM sof_ig_operation o JOIN sof_lot_import l ON l.id = o.lot_id
              WHERE l.periode_id = :p ORDER BY o.n_lig_r',
            ['p' => $periode],
        );

        self::assertSame([1 => '2032-01-31', 2 => '2032-02-05', 3 => '2032-03-14', 4 => '2032-03-15'], $dates);
    }

    /**
     * @param list<array{0: int, 1: \DateTimeImmutable|string, 2: ?string}> $lignes
     */
    private function fichierVidr(array $lignes): UploadedFile
    {
        $classeur = new Spreadsheet();
        $feuille = $classeur->getActiveSheet();
        $feuille->fromArray([['C_PCA', 'D_CPTA', 'N_REGL', 'N_LIG_R', 'C_IT', 'C_REF1', 'C_REF2', 'M_REGL', 'C_NOP']]);
        foreach ($lignes as $k => [$numero, $date, $format]) {
            $ligne = $k + 2;
            $feuille->fromArray([['3201', null, 'R'.$numero, $numero, '4742-1', '3200000001', '0049  Nat:661909', 1000, 'N']], null, 'A'.$ligne);
            if ($date instanceof \DateTimeImmutable) {
                $feuille->setCellValue('B'.$ligne, Date::PHPToExcel($date));
                $feuille->getStyle('B'.$ligne)->getNumberFormat()->setFormatCode((string) $format);
            } else {
                $feuille->setCellValueExplicit('B'.$ligne, $date, DataType::TYPE_STRING);
            }
        }
        $this->fichier = sys_get_temp_dir().\DIRECTORY_SEPARATOR.'sof_test_vidr_cdel_'.bin2hex(random_bytes(4)).'.xlsx';
        (new Xlsx($classeur))->save($this->fichier);

        return new UploadedFile($this->fichier, 'vidr.xlsx', null, null, true);
    }
}
