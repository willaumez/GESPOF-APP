<?php

declare(strict_types=1);

namespace App\Tests\Module\ServiceOperationsFinancieres\Import;

use App\Module\ServiceOperationsFinancieres\Enum\FamilleCompteExtraction;
use App\Module\ServiceOperationsFinancieres\Enum\TypeDcMandat;
use App\Module\ServiceOperationsFinancieres\Imports\Format\FormatImportRegistry;
use App\Module\ServiceOperationsFinancieres\Imports\Format\LecteurFichierExcelImport;
use App\Module\ServiceOperationsFinancieres\Imports\Format\Enum\TypeColonneImport;
use App\Module\ServiceOperationsFinancieres\Imports\Service\DcReglementsOrdonnancesService;
use App\Module\ServiceOperationsFinancieres\Imports\Service\DcReglementsTvaService;
use App\Module\ServiceOperationsFinancieres\Imports\Service\IgAvancesBudgetService;
use App\Module\ServiceOperationsFinancieres\Imports\Service\IgCreditsDeleguesService;
use App\Module\ServiceOperationsFinancieres\Imports\Service\IgReglementsTvaService;
use App\Module\ServiceOperationsFinancieres\Referentiels\Service\ComptesExtractionProvider;
use App\Shared\Exception\DonneesInvalidesException;
use Doctrine\DBAL\Connection;
use Doctrine\ORM\EntityManagerInterface;
use PhpOffice\PhpSpreadsheet\Cell\Coordinate;
use PhpOffice\PhpSpreadsheet\Cell\DataType;
use PhpOffice\PhpSpreadsheet\Shared\Date;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use PHPUnit\Framework\Attributes\DataProvider;
use App\Module\ServiceOperationsFinancieres\Command\DatesSuspectesImportCommand;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Console\Tester\CommandTester;
use Symfony\Component\HttpFoundation\File\UploadedFile;

/**
 * Dates des imports Excel (exercice 2032, transaction annulée), pour chaque import de lot et pour le
 * lecteur commun : une date typée 03/01/2032 affichée à l'américaine est le 3 janvier, le texte
 * « 03/01/2032 » aussi ; « 2032-13-45 » est refusée avec son n° de ligne (ligne rejetée en anomalie du
 * lot ; import refusé pour le lecteur commun).
 */
final class DatesImportsTest extends KernelTestCase
{
    private Connection $connexion;
    private int $periode;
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
        $this->periode = (int) $this->connexion->fetchOne('SELECT id FROM sof_periode WHERE exercice_annee = 2032 AND mois = 3');
    }

    protected function tearDown(): void
    {
        if ($this->connexion->isTransactionActive()) {
            $this->connexion->rollBack();
        }
        foreach ($this->fichiers as $f) {
            @unlink($f);
        }
        parent::tearDown();
    }

    /**
     * @return iterable<string, array{0: string, 1: list<string>, 2: string, 3: string}>
     */
    public static function imports(): iterable
    {
        yield 'crédits délégués IG' => ['ig-cdel', ['C_PCA', 'D_CPTA', 'N_REGL', 'N_LIG_R', 'C_IT', 'C_REF1', 'C_REF2', 'M_REGL', 'C_NOP'], 'D_CPTA', 'SELECT d_cpta FROM sof_ig_operation WHERE lot_id = :l ORDER BY id'];
        yield 'TVA IG' => ['ig-tva', ['D_CPTA', 'N_REGL', 'N_LIG_R', 'M_REGL'], 'D_CPTA', 'SELECT d_cpta FROM sof_ig_operation WHERE lot_id = :l ORDER BY id'];
        yield 'avances IG' => ['ig-avances', ['D_CPTA', 'N_REGL', 'N_LIG_R', 'C_IT', 'M_REGL'], 'D_CPTA', 'SELECT d_cpta FROM sof_ig_operation WHERE lot_id = :l ORDER BY id'];
        yield 'règlements DC' => ['dc-regl', ['ORDONNANCE', 'N_REGL', 'DAT_REGL', 'M_REGL'], 'DAT_REGL', 'SELECT dat_regl FROM sof_dc_reglement WHERE lot_id = :l ORDER BY id'];
        yield 'TVA DC' => ['dc-tva', ['N_EMIS', 'N_REGL', 'DAT_REGL', 'M_REGL'], 'DAT_REGL', 'SELECT dat_regl FROM sof_dc_mandat WHERE lot_id = :l ORDER BY id'];
    }

    /**
     * @param list<string> $entetes
     */
    #[DataProvider('imports')]
    public function testDatesDUnImportDeLot(string $import, array $entetes, string $colonneDate, string $requete): void
    {
        $this->importer($import, $this->fichier($entetes, $colonneDate, $this->valeursDeBase($import)));

        $lot = (int) $this->connexion->fetchOne("SELECT id FROM sof_lot_import WHERE periode_id = :p AND statut = 'ACTIF'", ['p' => $this->periode]);
        self::assertSame(['2032-01-03', '2032-01-03'], $this->connexion->fetchFirstColumn($requete, ['l' => $lot]), 'Date typée affichée 01/03/2032, puis texte « 03/01/2032 ».');
        $anomalies = $this->connexion->fetchAllAssociative('SELECT ligne, colonne, motif FROM sof_anomalie_import WHERE lot_id = :l', ['l' => $lot]);
        self::assertCount(1, $anomalies);
        self::assertSame([4, $colonneDate], [(int) $anomalies[0]['ligne'], $anomalies[0]['colonne']]);
        self::assertStringContainsString('« 2032-13-45 »', $anomalies[0]['motif']);
    }

    public function testDatesDuLecteurCommun(): void
    {
        $format = self::getContainer()->get(FormatImportRegistry::class)->format('F1');
        $lecteur = self::getContainer()->get(LecteurFichierExcelImport::class);
        $entetes = ['D_CPTA', 'N_REGL', 'C_IT', 'M_REGL', 'C_NOP'];
        $base = ['N_REGL' => 'R1', 'C_IT' => '4742-1', 'M_REGL' => 1000, 'C_NOP' => 'N'];

        $lisible = $this->fichier($entetes, 'D_CPTA', $base, illisible: false);
        self::assertSame(['2032-01-03', '2032-01-03'], array_column($lecteur->lireComplet($lisible, $format), 'D_CPTA'));

        $avecIllisible = $this->fichier($entetes, 'D_CPTA', $base);
        $analyse = $lecteur->analyser($avecIllisible, $format);
        self::assertSame([[4, 'D_CPTA', 'erreur']], array_map(static fn (array $a): array => [$a['ligne'], $a['colonne'], $a['severite']], array_values(array_filter($analyse['anomalies'], static fn (array $a): bool => $a['colonne'] === 'D_CPTA'))));
        try {
            $lecteur->lireComplet($avecIllisible, $format);
            self::fail('L’import aurait dû être refusé.');
        } catch (DonneesInvalidesException $e) {
            self::assertStringContainsString('ligne 4, D_CPTA « 2032-13-45 »', $e->getMessage());
        }
    }

    /**
     * Formats du lecteur commun qui ont une colonne de date, avec la colonne testée.
     *
     * @return iterable<string, array{0: string, 1: string}>
     */
    public static function formatsDates(): iterable
    {
        yield 'F1 opérations IG' => ['F1', 'D_CPTA'];
        yield 'F2 règlements XRGV' => ['F2', 'DAT_REGL'];
        yield 'F3 ordonnances XLOP' => ['F3', 'D_VISA'];
        yield 'F4 règlements mandats TVA' => ['F4', 'DAT_REGL'];
        yield 'F5 RAP mandats TVA' => ['F5', 'DAT_REGL'];
        yield 'F8 RUSID' => ['F8', 'D_CPTA'];
        yield 'F9 déversements RCDD' => ['F9', 'D_DEV'];
        yield 'F14 RAP mode BOP' => ['F14-BOP', 'D_VISA'];
        yield 'F14 RAP avant BOP' => ['F14-AVANT', 'D_VISA'];
        yield 'fiches de comptes' => ['FICHE-COMPTE', 'D_CPTA'];
    }

    #[DataProvider('formatsDates')]
    public function testDatesDeChaqueFormatDuLecteurCommun(string $code, string $colonneDate): void
    {
        $format = self::getContainer()->get(FormatImportRegistry::class)->format($code);
        $lecteur = self::getContainer()->get(LecteurFichierExcelImport::class);
        $entetes = [];
        $base = [];
        foreach ($format->colonnes() as $colonne) {
            $entetes[] = $colonne->nomCanonique;
            $base[$colonne->nomCanonique] = match ($colonne->type) {
                TypeColonneImport::MONTANT => 1000,
                TypeColonneImport::DATE => '15/02/2032',
                default => 'X1',
            };
        }
        self::assertContains($colonneDate, $entetes);

        $lisible = $this->fichier($entetes, $colonneDate, $base, illisible: false);
        self::assertSame(['2032-01-03', '2032-01-03'], array_column($lecteur->lireComplet($lisible, $format), $colonneDate), 'Date typée affichée 01/03/2032, puis texte « 03/01/2032 ».');

        try {
            $lecteur->lireComplet($this->fichier($entetes, $colonneDate, $base), $format);
            self::fail('L’import aurait dû être refusé.');
        } catch (DonneesInvalidesException $e) {
            self::assertStringContainsString(sprintf('ligne 4, %s « 2032-13-45 »', $colonneDate), $e->getMessage());
        }
    }

    public function testLaCommandeListeLesDatesSuspectes(): void
    {
        $this->importer('ig-cdel', $this->fichier(['C_PCA', 'D_CPTA', 'N_REGL', 'N_LIG_R', 'C_IT', 'C_REF1', 'C_REF2', 'M_REGL', 'C_NOP'], 'D_CPTA', $this->valeursDeBase('ig-cdel'), illisible: false));
        $lot = (int) $this->connexion->fetchOne("SELECT id FROM sof_lot_import WHERE periode_id = :p AND statut = 'ACTIF'", ['p' => $this->periode]);
        $ids = $this->connexion->fetchFirstColumn('SELECT id FROM sof_ig_operation WHERE lot_id = :l ORDER BY id', ['l' => $lot]);
        // Lot du 1er janvier au 31 mars : le 2 mai sort de la plage, le 5 février (inversé) y entre.
        $this->connexion->executeStatement("UPDATE sof_ig_operation SET d_cpta = '2032-05-02' WHERE id = :i", ['i' => $ids[0]]);
        $this->connexion->executeStatement('UPDATE sof_ig_operation SET d_cpta = NULL WHERE id = :i', ['i' => $ids[1]]);

        $commande = new CommandTester(self::getContainer()->get(DatesSuspectesImportCommand::class));
        $commande->execute([]);

        $ligne = array_values(array_filter(explode("\n", $commande->getDisplay()), static fn (string $l): bool => preg_match('/^\s*'.$lot.'\s/', $l) === 1));
        self::assertCount(1, $ligne);
        self::assertSame([(string) $lot, 'ig-cdel', 'excel', '2', '1', '1'], array_values(array_diff_key(preg_split('/\s{2,}/', trim($ligne[0])), [3 => true])));
    }

    /**
     * @return array<string, mixed>
     */
    private function valeursDeBase(string $import): array
    {
        return match ($import) {
            'ig-cdel' => ['C_PCA' => '3201', 'N_REGL' => 'R1', 'N_LIG_R' => 1, 'C_IT' => '4742-1', 'C_REF1' => '3200000001', 'C_REF2' => '0049  Nat:661909', 'M_REGL' => 1000, 'C_NOP' => 'N'],
            'ig-tva' => ['N_REGL' => 'R1', 'N_LIG_R' => 1, 'M_REGL' => 1000],
            'ig-avances' => ['N_REGL' => 'R1', 'N_LIG_R' => 1, 'C_IT' => $this->compteAvancesEtat(), 'M_REGL' => 1000],
            'dc-regl' => ['ORDONNANCE' => '32000001', 'N_REGL' => 'R', 'M_REGL' => 1000],
            'dc-tva' => ['N_EMIS' => 'M1', 'N_REGL' => 'R', 'M_REGL' => 1000],
        };
    }

    private function compteAvancesEtat(): string
    {
        $motif = self::getContainer()->get(ComptesExtractionProvider::class)->motifCompte(FamilleCompteExtraction::AVANCES, 'ETAT');

        return $motif !== null && $motif !== '' ? rtrim($motif, '%') : IgAvancesBudgetService::COMPTE_ETAT;
    }

    private function importer(string $import, string $chemin): void
    {
        $fichier = new UploadedFile($chemin, 'import.xlsx', null, null, true);
        $c = self::getContainer();
        match ($import) {
            'ig-cdel' => $c->get(IgCreditsDeleguesService::class)->importerExcel($fichier, $this->periode, '2032-01-01', '2032-03-31'),
            'ig-tva' => $c->get(IgReglementsTvaService::class)->importerExcel($fichier, $this->periode, '2032-01-01', '2032-03-31'),
            'ig-avances' => $c->get(IgAvancesBudgetService::class)->importerExcel($fichier, IgAvancesBudgetService::COMPTE_ETAT, $this->periode, '2032-01-01', '2032-03-31'),
            'dc-regl' => $c->get(DcReglementsOrdonnancesService::class)->importerExcel($fichier, $this->periode, '2032-01-01', '2032-03-31'),
            'dc-tva' => $c->get(DcReglementsTvaService::class)->importerExcel($fichier, $this->periode, '2032-01-01', '2032-03-31', TypeDcMandat::REGLE),
        };
    }

    /**
     * Trois lignes (2 à 4) : date typée 3 janvier 2032 affichée « 01/03/2032 », texte « 03/01/2032 »,
     * texte « 2032-13-45 » (sauf si $illisible est faux).
     *
     * @param list<string>         $entetes
     * @param array<string, mixed> $base
     */
    private function fichier(array $entetes, string $colonneDate, array $base, bool $illisible = true): string
    {
        $classeur = new Spreadsheet();
        $feuille = $classeur->getActiveSheet();
        $feuille->fromArray([$entetes]);
        $lettre = Coordinate::stringFromColumnIndex((int) array_search($colonneDate, $entetes, true) + 1);
        $dates = [Date::PHPToExcel(new \DateTimeImmutable('2032-01-03')), '03/01/2032'];
        if ($illisible) {
            $dates[] = '2032-13-45';
        }
        foreach ($dates as $k => $date) {
            $ligne = $k + 2;
            foreach ($entetes as $i => $nom) {
                if ($nom !== $colonneDate) {
                    $valeur = $base[$nom] ?? null;
                    $feuille->setCellValue(Coordinate::stringFromColumnIndex($i + 1).$ligne, \is_string($valeur) && str_starts_with($valeur, 'R') ? $valeur.$ligne : $valeur);
                }
            }
            if (\is_string($date)) {
                $feuille->setCellValueExplicit($lettre.$ligne, $date, DataType::TYPE_STRING);
            } else {
                $feuille->setCellValue($lettre.$ligne, $date);
                $feuille->getStyle($lettre.$ligne)->getNumberFormat()->setFormatCode('mm/dd/yyyy');
            }
        }
        $chemin = sys_get_temp_dir().\DIRECTORY_SEPARATOR.'sof_test_dates_'.bin2hex(random_bytes(4)).'.xlsx';
        (new Xlsx($classeur))->save($chemin);
        $this->fichiers[] = $chemin;

        return $chemin;
    }
}
