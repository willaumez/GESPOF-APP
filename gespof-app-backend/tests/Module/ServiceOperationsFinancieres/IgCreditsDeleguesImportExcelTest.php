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
 * comptable est lue dans la valeur brute de la cellule, quel que soit son format d'affichage ; le
 * fichier est lu et écrit en continu, par paquets ; un import interrompu laisse l'ancien lot actif.
 */
final class IgCreditsDeleguesImportExcelTest extends KernelTestCase
{
    private Connection $connexion;
    /** @var list<string> */
    private array $fichiers = [];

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
        foreach ($this->fichiers as $fichier) {
            if (is_file($fichier)) {
                unlink($fichier);
            }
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

    public function testUnGrosFichierSEcritParPaquets(): void
    {
        $periode = (int) $this->connexion->fetchOne('SELECT id FROM sof_periode WHERE exercice_annee = 2032 AND mois = 3');
        // Plus de deux paquets de 2 000 lignes, et une ligne d'un autre compte (rejetée).
        $lignes = array_map(static fn (int $n): array => [$n, new \DateTimeImmutable('2032-02-10'), 'dd/mm/yyyy'], range(1, 4501));
        $this->importer($this->fichierVidr($lignes, [4501 => ['E' => '4701-5']]), $periode);

        $lot = $this->connexion->fetchAssociative(
            "SELECT id, statut, nb_lignes, montant_total, parametres->>'premiere_date' AS premiere FROM sof_lot_import WHERE periode_id = :p",
            ['p' => $periode],
        );
        self::assertSame(['ACTIF', 4500, '4500000.00', '2032-02-10'], [$lot['statut'], (int) $lot['nb_lignes'], $lot['montant_total'], $lot['premiere']]);
        self::assertSame(4500, (int) $this->connexion->fetchOne('SELECT count(*) FROM sof_ig_operation WHERE lot_id = :l', ['l' => $lot['id']]));
        self::assertSame(
            [[4502, 'C_IT']],
            array_map(static fn (array $a): array => [(int) $a['ligne'], $a['colonne']], $this->connexion->fetchAllAssociative('SELECT ligne, colonne FROM sof_anomalie_import WHERE lot_id = :l', ['l' => $lot['id']])),
            'N° de ligne dans le fichier (en-tête en ligne 1).',
        );
    }

    public function testUnImportInterrompuLaisseLAncienLotActif(): void
    {
        $periode = (int) $this->connexion->fetchOne('SELECT id FROM sof_periode WHERE exercice_annee = 2032 AND mois = 3');
        $this->importer($this->fichierVidr([[1, new \DateTimeImmutable('2032-01-31'), 'dd/mm/yyyy']]), $periode);
        $ancien = (int) $this->connexion->fetchOne("SELECT id FROM sof_lot_import WHERE periode_id = :p AND statut = 'ACTIF'", ['p' => $periode]);

        // Ligne 2 600, dans le 2e paquet : un n° de ligne hors des bornes de la colonne fait échouer l'écriture.
        $lignes = array_map(static fn (int $n): array => [$n, new \DateTimeImmutable('2032-02-10'), 'dd/mm/yyyy'], range(1, 3000));
        try {
            $this->importer($this->fichierVidr($lignes, [2599 => ['D' => 99999999999]]), $periode);
            self::fail('L’import aurait dû échouer.');
        } catch (\Throwable) {
        }

        self::assertSame(
            [[$ancien, 'ACTIF']],
            array_map(static fn (array $l): array => [(int) $l['id'], $l['statut']], $this->connexion->fetchAllAssociative('SELECT id, statut FROM sof_lot_import WHERE periode_id = :p', ['p' => $periode])),
        );
        self::assertSame(1, (int) $this->connexion->fetchOne('SELECT count(*) FROM sof_ig_operation WHERE lot_id = :l', ['l' => $ancien]));
    }

    private function importer(UploadedFile $fichier, int $periode): void
    {
        self::getContainer()->get(IgCreditsDeleguesService::class)->importerExcel($fichier, $periode, '2032-01-01', '2032-03-31');
    }

    /**
     * @param list<array{0: int, 1: \DateTimeImmutable|string, 2: ?string}> $lignes
     * @param array<int, array<string, mixed>>                              $remplacements n° de ligne de $lignes (1 = première) → colonne → valeur
     */
    private function fichierVidr(array $lignes, array $remplacements = []): UploadedFile
    {
        $classeur = new Spreadsheet();
        $feuille = $classeur->getActiveSheet();
        $feuille->fromArray([['C_PCA', 'D_CPTA', 'N_REGL', 'N_LIG_R', 'C_IT', 'C_REF1', 'C_REF2', 'M_REGL', 'C_NOP']]);
        foreach ($lignes as $k => [$numero, $date, $format]) {
            $ligne = $k + 2;
            $feuille->fromArray([['3201', null, 'R'.$numero, $numero, '4742-1', '3200000001', '0049  Nat:661909', 1000, 'N']], null, 'A'.$ligne);
            foreach ($remplacements[$k + 1] ?? [] as $colonne => $valeur) {
                $feuille->setCellValue($colonne.$ligne, $valeur);
            }
            if ($date instanceof \DateTimeImmutable) {
                $feuille->setCellValue('B'.$ligne, Date::PHPToExcel($date));
                $feuille->getStyle('B'.$ligne)->getNumberFormat()->setFormatCode((string) $format);
            } else {
                $feuille->setCellValueExplicit('B'.$ligne, $date, DataType::TYPE_STRING);
            }
        }
        $chemin = sys_get_temp_dir().\DIRECTORY_SEPARATOR.'sof_test_vidr_cdel_'.bin2hex(random_bytes(4)).'.xlsx';
        (new Xlsx($classeur))->save($chemin);
        $this->fichiers[] = $chemin;

        return new UploadedFile($chemin, 'vidr.xlsx', null, null, true);
    }
}
