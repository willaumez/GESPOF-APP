<?php

declare(strict_types=1);

namespace App\Tests\Module\ServiceOperationsFinancieres;

use App\Module\ServiceOperationsFinancieres\Entite\Recette\SocietePetroliere;
use App\Module\ServiceOperationsFinancieres\Entite\Referentiel\CompteExtraction;
use App\Module\ServiceOperationsFinancieres\Enum\FamilleCompteExtraction;
use App\Module\ServiceOperationsFinancieres\Referentiels\Service\CompteExtractionService;
use App\Module\ServiceOperationsFinancieres\Referentiels\Service\ReferentielPetroleService;
use App\Shared\Exception\DonneesInvalidesException;
use Doctrine\DBAL\Connection;
use Doctrine\DBAL\Schema\Schema;
use Doctrine\ORM\EntityManagerInterface;
use DoctrineMigrations\Version20261211170000;
use PHPUnit\Framework\Attributes\DataProvider;
use Psr\Log\NullLogger;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;

/**
 * Référentiel des recettes pétrolières : liste (pagination, tri, recherche, filtres),
 * règles de saisie, désactivation et migration (données construites dans une transaction annulée).
 */
final class ReferentielPetroleServiceTest extends KernelTestCase
{
    private EntityManagerInterface $em;
    private Connection $connexion;
    private ReferentielPetroleService $service;

    protected static function getKernelClass(): string
    {
        return \App\Kernel::class;
    }

    protected function setUp(): void
    {
        self::bootKernel();
        $this->em = self::getContainer()->get('doctrine')->getManager();
        $this->connexion = $this->em->getConnection();
        $this->em->beginTransaction();
        $this->service = self::getContainer()->get(ReferentielPetroleService::class);

        // Schéma (base de test neuve), puis jeu d'avant migration, puis migration des données.
        $this->executerMigration();
        $this->creerJeuDeDonnees();
        $this->executerMigration();
        $this->em->clear();
    }

    protected function tearDown(): void
    {
        if ($this->connexion->isTransactionActive()) {
            $this->em->rollback();
        }
        parent::tearDown();
    }

    // --- Pagination et tri -------------------------------------------------

    /**
     * @return iterable<string, array{0: mixed, 1: int}>
     */
    public static function taillesDePage(): iterable
    {
        yield '10' => [10, 10];
        yield '25' => [25, 25];
        yield '50' => [50, 50];
        yield '100' => [100, 100];
        yield 'hors liste' => [7, 25];
        yield 'texte' => ['tout', 25];
        yield 'au-delà du plafond' => [500, 25];
    }

    #[DataProvider('taillesDePage')]
    public function testLaTailleDePageEstLimiteeAuxValeursProposees(mixed $demande, int $attendu): void
    {
        self::assertSame($attendu, $this->service->lister('comptes', ['par_page' => $demande])['par_page']);
    }

    public function testUnePageAuDelaDeLaDerniereRameneALaDernierePage(): void
    {
        $tous = $this->service->lister('comptes', ['statut' => 'tous', 'par_page' => 10]);
        $resultat = $this->service->lister('comptes', ['statut' => 'tous', 'par_page' => 10, 'page' => 99]);

        self::assertSame($tous['pages'], $resultat['page']);
        self::assertSame($tous['total'], $resultat['total']);
        self::assertCount($tous['total'] - 10 * ($tous['pages'] - 1), $resultat['items']);
    }

    public function testUnTriHorsListeBlancheEstRefuse(): void
    {
        $this->expectException(DonneesInvalidesException::class);
        $this->service->lister('comptes', ['tri' => 'c.id; DROP TABLE sof_compte_extraction']);
    }

    public function testLeTriParNatureDescendantEstApplique(): void
    {
        $natures = array_map(
            static fn (?string $n): int => (int) $n,
            array_column($this->service->lister('comptes', ['statut' => 'tous', 'tri' => 'nature', 'ordre' => 'desc', 'par_page' => 100])['items'], 'nature'),
        );
        $attendues = $natures;
        rsort($attendues);

        self::assertSame($attendues, $natures);
        self::assertSame(6, $natures[0]);
    }

    // --- Recherche et filtres ----------------------------------------------

    public function testLaRecherchePerencoTrouveLesDeuxMatricules(): void
    {
        $matricules = array_column($this->service->lister('societes', ['q' => 'perenco', 'statut' => 'tous'])['items'], 'matricule');
        sort($matricules);

        self::assertSame(['774715', '796937'], $matricules);
    }

    public function testLaRechercheIgnoreLesAccents(): void
    {
        $noms = array_column($this->service->lister('societes', ['q' => 'société gabonaise', 'statut' => 'tous'])['items'], 'nom');

        self::assertSame(['SOCIETE GABONAISE DE RAFFINAGE'], $noms);
    }

    public function testLaRecherche4783TrouveLesCouples4783(): void
    {
        $comptes = array_column($this->service->lister('comptes', ['q' => '4783', 'statut' => 'tous'])['items'], 'compte');

        self::assertNotEmpty($comptes);
        foreach ($comptes as $compte) {
            self::assertStringStartsWith('4783-', $compte);
        }
        self::assertContains('4783-1', $comptes);
        self::assertContains('4783-51', $comptes);
    }

    public function testLeFiltreValideAuRenvoieAussiLesAnciensComptes(): void
    {
        $aujourdhui = array_column($this->service->lister('comptes', ['par_page' => 100])['items'], 'compte');
        $en2022 = array_column($this->service->lister('comptes', ['valide_au' => '2022-01-31', 'par_page' => 100])['items'], 'compte');

        self::assertNotContains('4781-11', $aujourdhui);
        self::assertContains('4781-11', $en2022);
        self::assertContains('4783-1', $en2022);
        self::assertContains('4783-51', $en2022);
    }

    public function testLeStatutParDefautNeMontreQueLesActifs(): void
    {
        $actifs = $this->service->lister('comptes', []);
        $tous = $this->service->lister('comptes', ['statut' => 'tous']);
        $inactifs = $this->service->lister('comptes', ['statut' => 'inactifs']);

        self::assertSame($tous['total'], $actifs['total'] + $inactifs['total']);
        self::assertSame(2, $inactifs['total']);
    }

    public function testLeCodeSrotDuCompteVientDuType(): void
    {
        $this->service->modifier('types', 'IS', ['ligne_srot' => '103']);

        foreach ($this->service->lister('comptes', ['type' => 'IS', 'statut' => 'tous'])['items'] as $compte) {
            self::assertSame('103', $compte['ligne_srot']['code'] ?? null, $compte['compte']);
        }
    }

    // --- Règles de saisie ---------------------------------------------------

    public function testUneSocieteSansMatriculeEstRefusee(): void
    {
        try {
            $this->service->creer('societes', ['nif' => '012345K', 'nom' => 'SOCIÉTÉ DE TEST']);
            self::fail('Le matricule aurait dû être exigé.');
        } catch (DonneesInvalidesException $e) {
            self::assertArrayHasKey('matricule', $e->getErreurs());
        }
    }

    public function testUnDoublonCompteNatureEstRefuse(): void
    {
        try {
            $this->service->creer('comptes', [
                'type' => 'RMP', 'compte' => '4783-51', 'nature' => '1', 'libelle' => 'RMP bis',
                'valide_du' => '2026-01-01',
            ]);
            self::fail('Le doublon aurait dû être refusé.');
        } catch (DonneesInvalidesException $e) {
            self::assertArrayHasKey('compte', $e->getErreurs());
        }
    }

    public function testUnDoublonTypeSocieteEstRefuse(): void
    {
        try {
            $this->service->creer('societes-types', ['type' => 'IS', 'societe' => '774715']);
            self::fail('Le doublon aurait dû être refusé.');
        } catch (DonneesInvalidesException $e) {
            self::assertArrayHasKey('societe', $e->getErreurs());
        }
    }

    public function testUneSocietePeutPayerPlusieursTypes(): void
    {
        $ligne = $this->service->creer('societes-types', ['type' => 'RS', 'societe' => '790243']);

        self::assertSame('RS', $ligne['type']['code']);
        self::assertSame('SOCIETE GABONAISE DE RAFFINAGE', $ligne['societe']['nom']);
    }

    public function testLeCompteDoitRespecterLeFormat(): void
    {
        try {
            $this->service->creer('comptes', ['type' => 'IS', 'compte' => '47831', 'libelle' => 'Mauvais format']);
            self::fail('Le format aurait dû être refusé.');
        } catch (DonneesInvalidesException $e) {
            self::assertArrayHasKey('compte', $e->getErreurs());
        }
    }

    // --- Désactivation -----------------------------------------------------

    public function testDesactiverUnCompteRenseigneSaFinDeValiditeSansLeSupprimer(): void
    {
        $id = (string) $this->idCompte('4783-51', '6');
        $compte = $this->service->desactiver('comptes', $id, '2026-06-30');

        self::assertSame('2026-06-30', $compte['valide_au']);
        $en2026 = array_column($this->service->lister('comptes', ['valide_au' => '2026-03-31', 'par_page' => 100])['items'], 'id');
        $en2027 = array_column($this->service->lister('comptes', ['valide_au' => '2027-01-31', 'par_page' => 100])['items'], 'id');
        self::assertContains((int) $id, $en2026);
        self::assertNotContains((int) $id, $en2027);
    }

    public function testDesactiverUneSocieteLaGardeEnInactif(): void
    {
        $this->service->desactiver('societes', '790243');

        $inactives = array_column($this->service->lister('societes', ['statut' => 'inactifs'])['items'], 'matricule');
        self::assertContains('790243', $inactives);
    }

    // --- Colonnes historiques lues par les calculs --------------------------

    public function testLaLigneSrotDuTypeAlimenteLeTypeDeQualificationDesComptesEtCodesBeac(): void
    {
        self::assertSame('Discount', $this->typeHistorique('4751-101', '3'), 'La migration ne modifie pas le texte historique.');

        $this->service->modifier('types', 'DISC', ['ligne_srot' => '264', 'codes_beac' => ['DSC']]);

        self::assertSame('DISCOUNT_BONI', $this->typeHistorique('4751-101', '3'));
        self::assertSame('DISCOUNT_BONI', $this->connexion->fetchOne("SELECT type FROM sof_code_beac WHERE code = 'DSC'"));
    }

    public function testUnCodeBeacSansLigneSrotPetroliereEstRefuse(): void
    {
        try {
            // TRANSFERTS : pas de ligne SROT (qualification opération par opération).
            $this->service->modifier('types', 'TRANSFERT', ['codes_beac' => ['CRMP']]);
            self::fail('Le code BEAC aurait dû être refusé.');
        } catch (DonneesInvalidesException $e) {
            self::assertArrayHasKey('codes_beac', $e->getErreurs());
        }
    }

    public function testLancienEcranNeModifiePlusLesComptesPetroliers(): void
    {
        $this->expectException(DonneesInvalidesException::class);
        self::getContainer()->get(CompteExtractionService::class)->creer([
            'famille' => 'PETROLE', 'compte' => '4783-56', 'libelle' => 'Hors référentiel',
        ]);
    }

    // --- Import -----------------------------------------------------------

    public function testLimportMontreLesLignesACreerModifierEtEnErreur(): void
    {
        $apercu = $this->service->apercuImport('comptes', [
            ['type' => 'RMP', 'compte' => '4783-51', 'nature' => '1', 'libelle' => 'RMP renommé'],
            ['type' => 'RS', 'compte' => '4783-56', 'nature' => '6', 'libelle' => 'Redevance superficiaire nouvelle'],
            ['type' => 'INCONNU', 'compte' => '4783-57', 'libelle' => 'Type inconnu'],
        ]);

        self::assertSame(['modifier', 'creer', 'erreur'], array_column($apercu['apercu'], 'action'));
        self::assertSame([1, 1, 1], [$apercu['crees'], $apercu['modifies'], $apercu['ignores']]);

        $resultat = $this->service->importer('comptes', [
            ['type' => 'RS', 'compte' => '4783-56', 'nature' => '6', 'libelle' => 'Redevance superficiaire nouvelle'],
            ['type' => 'INCONNU', 'compte' => '4783-57', 'libelle' => 'Type inconnu'],
        ]);
        self::assertSame(1, $resultat['crees']);
        self::assertSame(1, $resultat['ignores']);
        self::assertNotNull($this->idCompte('4783-56', '6'));
    }

    // --- Migration -----------------------------------------------------------

    public function testLaMigrationRejoueeNeCreeNiNeModifieRien(): void
    {
        self::assertSame(0, $this->executerMigration());
    }

    public function testLaMigrationRattacheChaqueCompteASonType(): void
    {
        $types = $this->connexion->fetchAllKeyValue(
            "SELECT compte || '|' || coalesce(nature, ''), type_recette_code FROM sof_compte_extraction WHERE famille = 'PETROLE'",
        );

        self::assertSame('TRANSFERT', $types['1812-201|']);
        self::assertSame('IS', $types['4781-11|4']);
        self::assertSame('RS', $types['4783-51|6']);
        self::assertSame('DISC', $types['4751-101|3']);
        self::assertSame('2024-12-31', $this->connexion->fetchOne("SELECT valide_au FROM sof_compte_extraction WHERE compte = '4781-11'"));
        self::assertSame('774715', $this->connexion->fetchOne("SELECT societe_principale_matricule FROM sof_societe_petroliere WHERE matricule = '796937'"));
    }

    // ------------------------------------------------------------------------

    /**
     * Comptes et sociétés tels qu'avant la migration (types en texte libre).
     */
    private function creerJeuDeDonnees(): void
    {
        foreach (['103' => 'I.S. PETROLE', '263' => 'REDEVANCE superficiaire', '264' => 'DISCOUNT ET BONI'] as $code => $libelle) {
            $this->connexion->executeStatement(
                "INSERT INTO sof_rubrique_recette (code, libelle, niveau, section, code_synthetique, ordre, actif)
                 VALUES (:code, :libelle, 4, 'petrole', false, 0, true) ON CONFLICT (code) DO NOTHING",
                ['code' => $code, 'libelle' => '. '.$libelle],
            );
        }

        $this->connexion->executeStatement(
            "DELETE FROM sof_compte_extraction WHERE famille = 'PETROLE'"
        );
        $comptes = [
            ['1812-219', '1', 'IS Transferts BGFI', 'IS', true],
            ['1812-201', null, 'Transferts pétroliers', 'TRANSFERT', true],
            ['4781-11', '4', 'IS Régularisé', 'IS', false],
            ['4783-1', '1', 'RMP', 'RMP', false],
            ['4783-51', '1', 'RMP', 'RMP', true],
            ['4783-51', '6', 'Redevance Superficiaire', 'Redevance Superficiaire', true],
            ['4751-101', '3', 'Discount', 'Discount', true],
        ];
        foreach ($comptes as $i => [$compte, $nature, $libelle, $type, $actif]) {
            $entite = new CompteExtraction(FamilleCompteExtraction::PETROLE, $compte, $libelle, $nature);
            $entite->setType($type)->setActif($actif)->setOrdre($i + 1);
            $this->em->persist($entite);
        }

        $societes = [
            ['774715', 'PERENCO', '774715A'],
            ['796937', 'PERENCO', null],
            ['790243', 'SOCIETE GABONAISE DE RAFFINAGE', '790243E'],
            ['730280', 'GABON OIL COMPANY', '730280 E'],
        ];
        foreach ($societes as [$matricule, $nom, $nif]) {
            if ($this->em->find(SocietePetroliere::class, $matricule) === null) {
                $this->em->persist(new SocietePetroliere($matricule, $nom, $nif));
            }
        }
        $this->em->flush();
    }

    /**
     * Exécute les requêtes de la migration ; renvoie le nombre de lignes créées ou modifiées.
     */
    private function executerMigration(): int
    {
        require_once dirname(__DIR__, 3).'/migrations/Version20261211170000.php';
        $migration = new Version20261211170000($this->connexion, new NullLogger());
        $migration->up(new Schema());

        $lignes = 0;
        foreach ($migration->getSql() as $requete) {
            $lignes += (int) $this->connexion->executeStatement(
                $requete->getStatement(),
                $requete->getParameters(),
                $requete->getTypes(),
            );
        }

        return $lignes;
    }

    private function idCompte(string $compte, ?string $nature): ?int
    {
        $id = $this->connexion->fetchOne(
            "SELECT id FROM sof_compte_extraction WHERE famille = 'PETROLE' AND compte = :c AND coalesce(nature, '') = :n",
            ['c' => $compte, 'n' => $nature ?? ''],
        );

        return $id !== false ? (int) $id : null;
    }

    private function typeHistorique(string $compte, string $nature): ?string
    {
        $type = $this->connexion->fetchOne(
            "SELECT type FROM sof_compte_extraction WHERE famille = 'PETROLE' AND compte = :c AND nature = :n",
            ['c' => $compte, 'n' => $nature],
        );

        return $type !== false ? (string) $type : null;
    }
}
