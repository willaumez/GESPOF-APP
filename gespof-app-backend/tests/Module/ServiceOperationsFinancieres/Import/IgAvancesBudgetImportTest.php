<?php

declare(strict_types=1);

namespace App\Tests\Module\ServiceOperationsFinancieres\Import;

use App\Module\ServiceOperationsFinancieres\Enum\FamilleCompteExtraction;
use App\Module\ServiceOperationsFinancieres\Imports\Service\IgAvancesBudgetService;
use App\Module\ServiceOperationsFinancieres\Imports\Service\LotRemplacementService;
use App\Module\ServiceOperationsFinancieres\Referentiels\Service\ComptesExtractionProvider;
use App\Shared\Exception\DonneesInvalidesException;
use Doctrine\DBAL\Connection;
use Doctrine\ORM\EntityManagerInterface;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\HttpFoundation\File\UploadedFile;

/**
 * Import des avances au budget (exercice 2032, transaction annulée) : dans un classeur à plusieurs
 * feuilles, la feuille du compte demandé est lue ; un compte sans opération donne un lot vide ; des
 * lignes toutes d'un autre compte restent refusées.
 */
final class IgAvancesBudgetImportTest extends KernelTestCase
{
    private const ENTETES = ['C_PCA', 'D_CPTA', 'N_REGL', 'N_LIG_R', 'C_IT', 'C_NAT', 'M_REGL', 'C_NOP'];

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

    public function testChaqueCompteLitSaFeuilleEtUnCompteSansOperationDonneUnLotVide(): void
    {
        // Comme COMPTA.xlsx : « Feuille 1 » (active) pour 4701-5, « Feuille 1 (2) » sans ligne pour 4706-1, « Sheet2 » vide.
        $chemin = $this->classeur([
            'Feuille 1' => [[$this->prefixe('ETAT').'31', 602504, 1000], [$this->prefixe('ETAT').'32', 661901, 500]],
            'Feuille 1 (2)' => [],
            'Sheet2' => null,
        ]);

        $this->importer($chemin, IgAvancesBudgetService::COMPTE_ETAT);
        $this->importer($chemin, IgAvancesBudgetService::COMPTE_POSTE);

        self::assertSame(
            [['ig-avances-4701', 2, '1500.00', null], ['ig-avances-4706', 0, '0.00', IgAvancesBudgetService::MOTIF_LOT_VIDE]],
            array_map(
                static fn (array $l): array => [$l['source'], (int) $l['nb_lignes'], $l['montant_total'], $l['lot_vide']],
                $this->connexion->fetchAllAssociative("SELECT parametres->>'source' AS source, nb_lignes, montant_total, parametres->>'lot_vide' AS lot_vide FROM sof_lot_import WHERE periode_id = :p AND statut = 'ACTIF' ORDER BY 1", ['p' => $this->periode]),
            ),
        );
    }

    public function testLaFeuilleDuCompteEstLueMemeSiElleNEstPasActive(): void
    {
        $chemin = $this->classeur([
            'État' => [[$this->prefixe('ETAT').'32', 602504, 1000]],
            'Postes' => [[$this->prefixe('POSTE').'32', 602504, 700]],
        ]);

        $this->importer($chemin, IgAvancesBudgetService::COMPTE_POSTE);

        self::assertSame('700.00', $this->connexion->fetchOne("SELECT montant_total FROM sof_lot_import WHERE periode_id = :p AND parametres->>'source' = 'ig-avances-4706'", ['p' => $this->periode]));
    }

    public function testDesLignesToutesDUnAutreCompteSontRefusees(): void
    {
        $chemin = $this->classeur(['Feuille 1' => [[$this->prefixe('ETAT').'32', 602504, 1000]]]);

        try {
            $this->importer($chemin, IgAvancesBudgetService::COMPTE_POSTE);
            self::fail('L’import aurait dû être refusé.');
        } catch (DonneesInvalidesException $e) {
            self::assertSame(LotRemplacementService::MESSAGE_LOT_VIDE, $e->getMessage());
        }
        self::assertSame(0, (int) $this->connexion->fetchOne('SELECT count(*) FROM sof_lot_import WHERE periode_id = :p', ['p' => $this->periode]));
    }

    private function prefixe(string $type): string
    {
        $motif = self::getContainer()->get(ComptesExtractionProvider::class)->motifCompte(FamilleCompteExtraction::AVANCES, $type);

        return $motif !== null && $motif !== '' ? rtrim($motif, '%') : ($type === 'POSTE' ? IgAvancesBudgetService::COMPTE_POSTE : IgAvancesBudgetService::COMPTE_ETAT);
    }

    private function importer(string $chemin, string $compte): void
    {
        self::getContainer()->get(IgAvancesBudgetService::class)->importerExcel(new UploadedFile($chemin, 'compta.xlsx', null, null, true), $compte, $this->periode, '2032-01-01', '2032-03-31');
    }

    /**
     * @param array<string, list<array{0: string, 1: int, 2: int}>|null> $feuilles nom → lignes (compte, nature, montant) ; null = feuille vide
     */
    private function classeur(array $feuilles): string
    {
        $classeur = new Spreadsheet();
        $classeur->removeSheetByIndex(0);
        foreach ($feuilles as $nom => $lignes) {
            $feuille = $classeur->createSheet()->setTitle($nom);
            if ($lignes === null) {
                continue;
            }
            $feuille->fromArray([self::ENTETES]);
            foreach ($lignes as $k => [$compte, $nature, $montant]) {
                $feuille->fromArray([['1140', '05/03/2032', 'R'.$k, 1, $compte, $nature, $montant, 'B']], null, 'A'.($k + 2));
            }
        }
        $classeur->setActiveSheetIndex(0);
        $chemin = sys_get_temp_dir().\DIRECTORY_SEPARATOR.'sof_test_avances_'.bin2hex(random_bytes(4)).'.xlsx';
        (new Xlsx($classeur))->save($chemin);
        $this->fichiers[] = $chemin;

        return $chemin;
    }
}
