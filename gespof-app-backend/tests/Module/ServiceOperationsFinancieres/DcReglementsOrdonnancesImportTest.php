<?php

declare(strict_types=1);

namespace App\Tests\Module\ServiceOperationsFinancieres;

use App\Module\ServiceOperationsFinancieres\Imports\Service\DcReglementsOrdonnancesService;
use Doctrine\DBAL\Connection;
use Doctrine\ORM\EntityManagerInterface;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\HttpFoundation\File\UploadedFile;

/**
 * Import F2 « dc-regl » d'un fichier XRGV : les règlements sont écrits dans sof_dc_reglement, les
 * doublons (20 colonnes) gardés avec leur indicateur. Exercice 2032, transaction annulée.
 */
final class DcReglementsOrdonnancesImportTest extends KernelTestCase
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

    public function testLesReglementsEtLeurIndicateurDeDoublonSontEcrits(): void
    {
        $entetes = ['TYPE', 'TYPE_1', 'CATEG', 'EX', 'DAT_REGL', 'ORDONNANCE', 'N_REGL', 'D_EMIS', 'MIN', 'MISSION', 'PROG', 'ACTION', 'TITRE', 'BOP', 'UO', 'NAT', 'MDR', 'MATRIC', 'NOM', 'M_REGL', 'D_ECHE'];
        $ligne = ['EX', 'FCT', 'REG', '2032', '10/03/2032', '32000001', '1', '01/02/2032', '51', '3', '619', '1', '3', '1', '1', '606301', '101', '', 'FOURNISSEUR', '1000', '10/03/2032'];
        $autre = $ligne;
        $autre[5] = '32000002';
        $this->fichier = $this->classeur([$entetes, $ligne, $ligne, $autre]);

        $periodeId = (int) $this->connexion->fetchOne('SELECT id FROM sof_periode WHERE exercice_annee = 2032 AND mois = 3');
        self::getContainer()->get(DcReglementsOrdonnancesService::class)->importerExcel(
            new UploadedFile($this->fichier, 'REGL.xlsx', null, null, true),
            $periodeId,
            '2032-01-01',
            '2032-03-31',
        );

        $lot = (int) $this->connexion->fetchOne("SELECT max(id) FROM sof_lot_import WHERE periode_id = :p AND format = 'F2'", ['p' => $periodeId]);
        self::assertSame(
            ['32000001' => [2, 1], '32000002' => [1, 0]],
            array_map(
                static fn (array $l): array => [(int) $l['nb'], (int) $l['doublons']],
                $this->connexion->fetchAllAssociativeIndexed('SELECT ordonnance, count(*) AS nb, count(*) FILTER (WHERE est_doublon) AS doublons FROM sof_dc_reglement WHERE lot_id = :l GROUP BY ordonnance ORDER BY ordonnance', ['l' => $lot]),
            ),
        );
    }

    /**
     * @param list<list<string>> $lignes
     */
    private function classeur(array $lignes): string
    {
        $classeur = new Spreadsheet();
        $classeur->getActiveSheet()->fromArray($lignes);
        $chemin = sys_get_temp_dir().\DIRECTORY_SEPARATOR.'sof_test_regl_'.bin2hex(random_bytes(4)).'.xlsx';
        (new Xlsx($classeur))->save($chemin);

        return $chemin;
    }
}
