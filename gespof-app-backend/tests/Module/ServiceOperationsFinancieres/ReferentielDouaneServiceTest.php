<?php

declare(strict_types=1);

namespace App\Tests\Module\ServiceOperationsFinancieres;

use App\Module\ServiceOperationsFinancieres\Referentiels\Service\ReferentielDouaneService;
use App\Shared\Exception\ConflitMetierException;
use App\Shared\Exception\DonneesInvalidesException;
use Doctrine\DBAL\Connection;
use Doctrine\DBAL\Schema\Schema;
use Doctrine\ORM\EntityManagerInterface;
use DoctrineMigrations\Version20261214170000;
use Psr\Log\NullLogger;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;

/**
 * Référentiel des recettes douanes : migration, saisie, suppression d'une ligne jamais utilisée,
 * refus et désactivation sinon (données construites dans une transaction annulée).
 */
final class ReferentielDouaneServiceTest extends KernelTestCase
{
    private EntityManagerInterface $em;
    private Connection $connexion;
    private ReferentielDouaneService $service;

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
        $this->service = self::getContainer()->get(ReferentielDouaneService::class);

        // Base de test : schéma par la migration, puis référentiel repris de zéro.
        $this->executerMigration();
        $this->connexion->executeStatement("DELETE FROM sof_compte_extraction WHERE famille = 'DOUANE'");
        $this->connexion->executeStatement('DELETE FROM sof_type_compte_douane');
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

    public function testLaMigrationRejoueeDeuxFoisDonneCinqTypesEt30ComptesSansRienCreer(): void
    {
        self::assertSame(5, (int) $this->connexion->fetchOne('SELECT count(*) FROM sof_type_compte_douane'));
        self::assertSame(30, (int) $this->connexion->fetchOne("SELECT count(*) FROM sof_compte_extraction WHERE famille = 'DOUANE' AND actif = true"));

        self::assertSame(0, $this->executerMigration(), 'rejouée, la migration ne crée ni ne modifie rien');
        self::assertSame(5, (int) $this->connexion->fetchOne('SELECT count(*) FROM sof_type_compte_douane'));
        self::assertSame(30, (int) $this->connexion->fetchOne("SELECT count(*) FROM sof_compte_extraction WHERE famille = 'DOUANE' AND actif = true"));

        // 10 comptes 4784-1xx en bancaire seulement, RUSID seul type de nature RUSID.
        self::assertSame(10, (int) $this->connexion->fetchOne(
            "SELECT count(*) FROM sof_compte_extraction WHERE famille = 'DOUANE' AND actif = true AND bancaire_seulement = true",
        ));
        self::assertSame(['RUSID'], $this->connexion->fetchFirstColumn("SELECT code FROM sof_type_compte_douane WHERE nature = 'RUSID'"));
    }

    public function testCreerModifierEtSupprimerUnCompteJamaisUtilise(): void
    {
        $cree = $this->service->creer('comptes', [
            'compte' => '4784-114',
            'libelle' => 'DOUANE A CRD NOUVEAU BUREAU',
            'type' => 'DOUANE_A_CREDIT',
        ]);
        self::assertSame('4784-114', $cree['compte']);
        self::assertTrue($cree['bancaire_seulement'], 'Proposé depuis le type.');
        self::assertSame('HORS_RUSID', $cree['nature']['code'], 'La nature vient du type.');
        self::assertSame(11, $cree['ordre'], 'Dernier du bloc Douane à crédit.');

        $modifie = $this->service->modifier('comptes', '4784-114', ['libelle' => 'DOUANE A CRD BUREAU X', 'bancaire_seulement' => 'non']);
        self::assertSame('DOUANE A CRD BUREAU X', $modifie['libelle']);
        self::assertFalse($modifie['bancaire_seulement']);

        self::assertSame(['supprime' => true], $this->service->supprimer('comptes', '4784-114'));
        self::assertFalse((bool) $this->connexion->fetchOne(
            "SELECT 1 FROM sof_compte_extraction WHERE famille = 'DOUANE' AND compte = '4784-114'",
        ));
        self::assertSame(2, (int) $this->connexion->fetchOne(
            "SELECT count(*) FROM sof_journal_audit WHERE objet_type = 'referentiel_douane_comptes' AND objet_id = '4784-114' AND action IN ('CREER', 'SUPPRIMER')",
        ));
    }

    public function testSupprimerUnCompteUtiliseEstRefuseMaisLeDesactiverFonctionne(): void
    {
        $periode = $this->periode();
        $this->connexion->executeStatement(
            "INSERT INTO sof_rapprochement (periode_id, domaine, cle, montant_domf, montant_externe)
             VALUES (:p, 'DOUANE', '4784-101', 1500000, 0)",
            ['p' => $periode],
        );

        try {
            $this->service->supprimer('comptes', '4784-101');
            self::fail('La suppression d’un compte utilisé doit être refusée.');
        } catch (ConflitMetierException $e) {
            self::assertStringContainsString('Ce compte a des opérations', $e->getMessage());
            self::assertStringContainsString('désactivez-le', $e->getMessage());
        }

        $desactive = $this->service->desactiver('comptes', '4784-101');
        self::assertFalse($desactive['actif']);
        self::assertTrue((bool) $this->connexion->fetchOne(
            "SELECT 1 FROM sof_compte_extraction WHERE famille = 'DOUANE' AND compte = '4784-101' AND actif = false",
        ), 'Désactivé, pas supprimé.');
        self::assertTrue($this->service->reactiver('comptes', '4784-101')['actif']);
    }

    public function testUneLigneDeRapprochementVideNeBloquePasLaSuppression(): void
    {
        $this->service->creer('comptes', ['compte' => '4784-115', 'libelle' => 'NOUVEAU', 'type' => 'DOUANE_AU_COMPTANT']);
        $this->connexion->executeStatement(
            "INSERT INTO sof_rapprochement (periode_id, domaine, cle, montant_domf, montant_externe)
             VALUES (:p, 'DOUANE', '4784-115', 0, 0)",
            ['p' => $this->periode()],
        );

        self::assertSame(['supprime' => true], $this->service->supprimer('comptes', '4784-115'));
    }

    public function testSupprimerUnTypeAvecDesComptesEstRefuseAvecLeNombreDeComptes(): void
    {
        try {
            $this->service->supprimer('types', 'DOUANE_AU_COMPTANT');
            self::fail('La suppression d’un type avec comptes doit être refusée.');
        } catch (ConflitMetierException $e) {
            self::assertStringContainsString('10 comptes', $e->getMessage());
        }

        $this->service->creer('types', [
            'code' => 'DOUANE_TEST',
            'libelle' => 'DOUANE TEST',
            'libelle_total' => 'Total Douane Test',
            'nature' => 'Hors RUSID',
        ]);
        self::assertSame(['supprime' => true], $this->service->supprimer('types', 'DOUANE_TEST'));
    }

    public function testLeCompteDoitRespecterLeFormatEtEtreUnique(): void
    {
        foreach (['4784101', '47-101', '4784-1011'] as $mauvais) {
            try {
                $this->service->creer('comptes', ['compte' => $mauvais, 'libelle' => 'X', 'type' => 'RUSID']);
                self::fail(sprintf('Le compte « %s » doit être refusé.', $mauvais));
            } catch (DonneesInvalidesException $e) {
                self::assertArrayHasKey('compte', $e->getErreurs());
            }
        }

        try {
            $this->service->creer('comptes', ['compte' => '4663-218', 'libelle' => 'Doublon', 'type' => 'RUSID']);
            self::fail('Un compte existant doit être refusé.');
        } catch (DonneesInvalidesException $e) {
            self::assertStringContainsString('existe déjà', $e->getErreurs()['compte'] ?? '');
        }
    }

    public function testLaNatureEstUneListeFermeeDeDeuxValeurs(): void
    {
        try {
            $this->service->creer('types', ['code' => 'AUTRE', 'libelle' => 'AUTRE', 'libelle_total' => 'Total autre', 'nature' => 'MANUELLE']);
            self::fail('Une nature hors liste doit être refusée.');
        } catch (DonneesInvalidesException $e) {
            self::assertArrayHasKey('nature', $e->getErreurs());
        }

        $options = $this->service->options();
        self::assertSame(['HORS_RUSID', 'RUSID'], array_column($options['natures'], 'code'));
    }

    public function testLaListeFiltreParNatureEtCherche(): void
    {
        $rusid = $this->service->lister('comptes', ['nature' => 'RUSID']);
        self::assertSame(['4663-218'], array_column($rusid['items'], 'compte'));

        $recherche = $this->service->lister('comptes', ['q' => 'tri postal']);
        self::assertSame(['4784-107', '4784-207'], array_column($recherche['items'], 'compte'));
        $credit = $this->service->lister('comptes', ['q' => 'CREDIT']);
        self::assertSame(10, $credit['total'], 'Sans accents ni casse, sur le libellé du type aussi (DOUANE A CRÉDIT).');

        $premiere = $this->service->lister('comptes', ['par_page' => 10]);
        self::assertSame(30, $premiere['total']);
        self::assertSame('4784-101', $premiere['items'][0]['compte'], 'Ordre des blocs puis ordre dans le bloc.');
    }

    /**
     * Exécute les requêtes de la migration ; renvoie le nombre de lignes créées ou modifiées.
     */
    private function executerMigration(): int
    {
        require_once dirname(__DIR__, 3).'/migrations/Version20261214170000.php';
        $migration = new Version20261214170000($this->connexion, new NullLogger());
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

    private function periode(): int
    {
        $this->connexion->executeStatement(
            "INSERT INTO sof_exercice (annee, balance_initiale, prefixe_ad, delai_arriere_jours, statut)
             VALUES (2022, 0, 22, 0, 'ouvert') ON CONFLICT (annee) DO NOTHING",
        );
        $this->connexion->executeStatement(
            "INSERT INTO sof_periode (exercice_annee, mois, statut) SELECT 2022, 1, 'ouverte'
             WHERE NOT EXISTS (SELECT 1 FROM sof_periode WHERE exercice_annee = 2022 AND mois = 1)",
        );

        return (int) $this->connexion->fetchOne('SELECT id FROM sof_periode WHERE exercice_annee = 2022 AND mois = 1');
    }
}
