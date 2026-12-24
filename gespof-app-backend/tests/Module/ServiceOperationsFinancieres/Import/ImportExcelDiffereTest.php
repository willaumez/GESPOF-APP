<?php

declare(strict_types=1);

namespace App\Tests\Module\ServiceOperationsFinancieres\Import;

use App\Module\ServiceOperationsFinancieres\Commun\TraitementDiffere\TraitementDiffereService;
use App\Module\ServiceOperationsFinancieres\Enum\FamilleCompteExtraction;
use App\Module\ServiceOperationsFinancieres\Imports\Service\IgAvancesBudgetService;
use App\Module\ServiceOperationsFinancieres\Referentiels\Service\ComptesExtractionProvider;
use App\Shared\Entite\Utilisateur;
use App\Shared\Enum\RoleAcces;
use Doctrine\DBAL\Connection;
use Doctrine\ORM\EntityManagerInterface;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\HttpFoundation\File\UploadedFile;
use Symfony\Component\HttpFoundation\Request;

/**
 * Import de fichier hors de la requête HTTP (exercice 2032, transaction annulée) : le fichier des
 * avances est déposé, le worker (appel direct d'executer) rejoue l'import d'origine et rend sa
 * réponse ; un import en échec laisse l'ancien lot actif.
 */
final class ImportExcelDiffereTest extends KernelTestCase
{
    private const CHEMIN = '/api/v1/sof/imports/ig/avances/importer-excel';

    private Connection $connexion;
    private TraitementDiffereService $service;
    private Utilisateur $chef;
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
        $em = self::getContainer()->get(EntityManagerInterface::class);
        $this->connexion = $em->getConnection();
        $this->connexion->beginTransaction();
        $this->connexion->executeStatement("INSERT INTO sof_exercice (annee, balance_initiale, prefixe_ad, delai_arriere_jours, statut) VALUES (2032, 0, 32, 0, 'ouvert')");
        $this->connexion->executeStatement("INSERT INTO sof_periode (exercice_annee, mois, statut) VALUES (2032, 3, 'ouverte')");
        $this->periode = (int) $this->connexion->fetchOne('SELECT id FROM sof_periode WHERE exercice_annee = 2032 AND mois = 3');

        $this->chef = (new Utilisateur())->setMatricule('TD2032')->setEmail('td2032@gespof.local')->setNom('Test')->setPrenom('Chef')->setMotDePasseHash('x');
        $this->chef->setRolesAcces([RoleAcces::CHEF_SOF]);
        $this->chef->setActif(true);
        $em->persist($this->chef);
        $em->flush();
        $this->service = self::getContainer()->get(TraitementDiffereService::class);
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

    public function testLeFichierDeposeEstImporteParLeWorker(): void
    {
        $cree = $this->deposer($this->classeur([[$this->prefixe().'32', 602504, 1000], [$this->prefixe().'31', 661901, 500]]));
        self::assertSame(TraitementDiffereService::EN_ATTENTE, $cree['etat']);
        self::assertSame(0, $this->lotsActifs(), 'Rien n’est importé avant le passage du worker.');

        $this->service->executer($cree['id']);
        $fin = $this->service->statut($cree['id'], $this->chef);

        self::assertSame([TraitementDiffereService::OK, 201], [$fin['etat'], $fin['statut_http']], (string) $fin['message']);
        self::assertSame([['ig-avances-4701', 2, '1500.00']], $this->lots());
        $resume = array_values(array_filter($fin['reponse']->comptes, static fn (object $c): bool => $c->compte === IgAvancesBudgetService::COMPTE_ETAT))[0];
        self::assertSame(2, $resume->nombre, 'Même réponse que l’import direct.');
        self::assertSame([], glob(self::getContainer()->getParameter('kernel.project_dir').'/var/sof/traitements-differes/'.$cree['id'].'*') ?: [], 'Fichier déposé effacé, même lu par un lecteur de classeur.');
    }

    public function testUnImportEnEchecLaisseLAncienLotActif(): void
    {
        $premier = $this->deposer($this->classeur([[$this->prefixe().'32', 602504, 1000]]));
        $this->service->executer($premier['id']);

        $illisible = $this->deposer($this->classeur([], ['COLONNE', 'INCONNUE']));
        $this->service->executer($illisible['id']);
        $fin = $this->service->statut($illisible['id'], $this->chef);

        self::assertSame(TraitementDiffereService::ERREUR, $fin['etat']);
        self::assertGreaterThanOrEqual(400, (int) $fin['statut_http']);
        self::assertSame([['ig-avances-4701', 1, '1000.00']], $this->lots(), 'L’ancien lot reste actif.');
        self::assertSame([], glob(self::getContainer()->getParameter('kernel.project_dir').'/var/sof/traitements-differes/'.$illisible['id'].'*') ?: []);
    }

    /**
     * @return array<string, mixed>
     */
    private function deposer(string $chemin): array
    {
        $copie = tempnam(sys_get_temp_dir(), 'sof_depot_');
        copy($chemin, $copie);
        $requete = new Request();
        $requete->headers->set('X-SOF-Periode', '2032-03');

        return $this->service->creer(
            $this->chef,
            'POST',
            self::CHEMIN,
            null,
            $requete,
            ['compte' => IgAvancesBudgetService::COMPTE_ETAT, 'periode_id' => (string) $this->periode, 'date_debut' => '2032-01-01', 'date_fin' => '2032-03-31'],
            new UploadedFile($copie, 'COMPTA.xlsx', null, null, true),
        );
    }

    /**
     * @return list<array{0: string, 1: int, 2: string}>
     */
    private function lots(): array
    {
        return array_map(
            static fn (array $l): array => [(string) $l['source'], (int) $l['nb_lignes'], (string) $l['montant_total']],
            $this->connexion->fetchAllAssociative("SELECT parametres->>'source' AS source, nb_lignes, montant_total FROM sof_lot_import WHERE periode_id = :p AND statut = 'ACTIF' ORDER BY id", ['p' => $this->periode]),
        );
    }

    private function lotsActifs(): int
    {
        return \count($this->lots());
    }

    private function prefixe(): string
    {
        $motif = self::getContainer()->get(ComptesExtractionProvider::class)->motifCompte(FamilleCompteExtraction::AVANCES, 'ETAT');

        return $motif !== null && $motif !== '' ? rtrim($motif, '%') : IgAvancesBudgetService::COMPTE_ETAT;
    }

    /**
     * @param list<array{0: string, 1: int, 2: int}> $lignes  compte, nature, montant
     * @param list<string>|null                    $entetes
     */
    private function classeur(array $lignes, ?array $entetes = null): string
    {
        $classeur = new Spreadsheet();
        $feuille = $classeur->getActiveSheet()->setTitle('Feuille 1');
        $feuille->fromArray([$entetes ?? ['C_PCA', 'D_CPTA', 'N_REGL', 'N_LIG_R', 'C_IT', 'C_NAT', 'M_REGL', 'C_NOP']]);
        foreach ($lignes as $k => [$compte, $nature, $montant]) {
            $feuille->fromArray([['1140', '05/03/2032', 'R'.$k, 1, $compte, $nature, $montant, 'B']], null, 'A'.($k + 2));
        }
        $chemin = sys_get_temp_dir().\DIRECTORY_SEPARATOR.'sof_test_differe_'.bin2hex(random_bytes(4)).'.xlsx';
        (new Xlsx($classeur))->save($chemin);
        $this->fichiers[] = $chemin;

        return $chemin;
    }
}
