<?php

declare(strict_types=1);

namespace App\Tests\Module\ServiceOperationsFinancieres;

use App\Module\ServiceOperationsFinancieres\Commun\Audit\JournalAuditService;
use App\Module\ServiceOperationsFinancieres\Commun\Oracle\ScriptPoolSof;
use App\Module\ServiceOperationsFinancieres\Commun\Oracle\SofOracleLignesCache;
use App\Module\ServiceOperationsFinancieres\Referentiels\Repository\ReferentielTvaRepository;
use App\Module\ServiceOperationsFinancieres\Referentiels\Service\ReferentielTvaService;
use App\Shared\Config\AppConfig;
use App\Shared\Exception\ConflitMetierException;
use App\Shared\Exception\DonneesInvalidesException;
use App\Shared\ExternalSource\DatabaseReader;
use Doctrine\DBAL\Connection;
use Doctrine\DBAL\Schema\Schema;
use Doctrine\ORM\EntityManagerInterface;
use DoctrineMigrations\Version20261218210000;
use Psr\Log\NullLogger;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Bundle\SecurityBundle\Security;
use Symfony\Component\Cache\Adapter\ArrayAdapter;
use Symfony\Component\Cache\Adapter\TagAwareAdapter;
use Symfony\Component\Clock\MockClock;

/**
 * Référentiel des remboursements de TVA : contenu initial et migration rejouée, unicité, champs
 * figés, dernière ligne active d'un rôle, ligne utilisée, « Sans nature », import et paramètres
 * (données construites dans une transaction annulée).
 */
final class ReferentielTvaServiceTest extends KernelTestCase
{
    private Connection $connexion;
    private ReferentielTvaService $service;

    protected static function getKernelClass(): string
    {
        return \App\Kernel::class;
    }

    protected function setUp(): void
    {
        self::bootKernel();
        /** @var EntityManagerInterface $em */
        $em = self::getContainer()->get(EntityManagerInterface::class);
        $this->connexion = $em->getConnection();
        $this->connexion->beginTransaction();
        $this->connexion->executeStatement('DELETE FROM sof_tva_compte');
        $this->connexion->executeStatement('DELETE FROM sof_tva_parametre');
        foreach (['184', '400', '401'] as $code) {
            $this->connexion->executeStatement(
                "INSERT INTO sof_rubrique_recette (code, libelle, niveau, section, code_synthetique, ordre, actif)
                 VALUES (:code, :code, 4, 'recettes_fiscales', false, 0, true) ON CONFLICT (code) DO UPDATE SET actif = true",
                ['code' => $code],
            );
        }
        $this->executerMigration();
        $this->service = self::getContainer()->get(ReferentielTvaService::class);
    }

    protected function tearDown(): void
    {
        if ($this->connexion->isTransactionActive()) {
            $this->connexion->rollBack();
        }
        parent::tearDown();
    }

    public function testLeContenuInitialEtLaMigrationRejouee(): void
    {
        self::assertSame([
            '4781-31|52|81|MANDATS_DC||actif',
            '4781-31|52|81|REGLEMENTS_IG|NB|actif',
            '4781-31|||REGLEMENTS_IG|NB|inactif',
        ], $this->lignes());
        self::assertSame(
            ['appariement' => 'MONTANT', 'ligne_srot_courants' => '400', 'ligne_srot_arrieres' => '401', 'mois_rattachement' => 'REGLEMENT_DC'],
            $this->service->parametres(),
        );

        $this->service->enregistrerParametres(['appariement' => 'MONTANT_MATRICULE']);
        self::assertSame(0, $this->executerMigration(), 'Rejouée : ni création, ni retour aux valeurs initiales.');
        self::assertSame('MONTANT_MATRICULE', $this->service->parametres()['appariement']);
    }

    public function testLeCycleDUneLigne(): void
    {
        $cree = $this->service->creer('comptes', ['compte' => '4781-32', 'table_nature' => '52', 'nature' => '081', 'role' => 'Règlements IG', 'libelle' => 'ESSAI']);
        self::assertSame(['81', 'NB', true], [$cree['nature'], $cree['disponibilites']['code'], $cree['actif']]);
        $cle = (string) $cree['id'];
        $modifie = $this->service->modifier('comptes', $cle, ['compte' => '4781-32', 'nature' => '81', 'libelle' => 'NOUVEAU', 'disponibilites' => 'B']);
        self::assertSame(['NOUVEAU', 'B'], [$modifie['libelle'], $modifie['disponibilites']['code']]);
        $this->assertErreur('compte', 'ne se modifie pas', fn () => $this->service->modifier('comptes', $cle, ['compte' => '4781-33']));
        self::assertFalse($this->service->desactiver('comptes', $cle)['actif']);
        self::assertTrue($this->service->reactiver('comptes', $cle)['actif']);
        self::assertSame(['supprime' => true], $this->service->supprimer('comptes', $cle));

        $mandat = $this->service->creer('comptes', ['compte' => '4781-32', 'table_nature' => '52', 'nature' => '81', 'role' => 'MANDATS_DC', 'libelle' => 'X', 'disponibilites' => 'B']);
        self::assertNull($mandat['disponibilites'], 'Les disponibilités ne concernent que les règlements IG.');
    }

    public function testLesSaisiesRefusees(): void
    {
        $base = ['compte' => '4781-31', 'table_nature' => '52', 'nature' => '81', 'role' => 'REGLEMENTS_IG', 'libelle' => 'X'];
        $this->assertErreur('compte', 'existe déjà', fn () => $this->service->creer('comptes', $base));
        $this->assertErreur('compte', '9999-999', fn () => $this->service->creer('comptes', ['compte' => '478131'] + $base));
        $this->assertErreur('table_nature', '52 ou 53', fn () => $this->service->creer('comptes', ['table_nature' => '22'] + $base));
        $this->assertErreur('nature', 'Sans nature', fn () => $this->service->creer('comptes', ['nature' => ''] + $base));
        $this->assertErreur('nature', 'règlements IG', fn () => $this->service->creer('comptes', ['nature' => 'Sans nature', 'role' => 'MANDATS_DC'] + $base));
        self::assertSame('82', $this->service->creer('comptes', ['nature' => '82'] + $base)['nature'], 'Même compte, autre nature.');
    }

    public function testChaqueRoleGardeUneLigneActive(): void
    {
        $mandats = $this->cle('MANDATS_DC', '81');
        $this->assertConflit('dernière ligne active', fn () => $this->service->desactiver('comptes', $mandats));
        $this->assertConflit('dernière ligne active', fn () => $this->service->modifier('comptes', $mandats, ['actif' => 'non']));
        $this->assertConflit('dernière ligne active', fn () => $this->service->supprimer('comptes', $mandats));

        $this->service->reactiver('comptes', $this->cle('REGLEMENTS_IG', ''));
        self::assertFalse($this->service->desactiver('comptes', $this->cle('REGLEMENTS_IG', '81'))['actif']);
    }

    public function testUneLigneUtiliseeNeSeSupprimePas(): void
    {
        $this->service->reactiver('comptes', $this->cle('REGLEMENTS_IG', ''));
        $this->connexion->executeStatement(
            "INSERT INTO sof_exercice (annee, balance_initiale, prefixe_ad, delai_arriere_jours, statut) VALUES (2022, 0, 22, 0, 'ouvert') ON CONFLICT (annee) DO NOTHING",
        );
        $this->connexion->executeStatement("INSERT INTO sof_periode (exercice_annee, mois, statut) SELECT 2022, 1, 'ouverte' WHERE NOT EXISTS (SELECT 1 FROM sof_periode WHERE exercice_annee = 2022 AND mois = 1)");
        $lot = $this->connexion->fetchOne(
            "INSERT INTO sof_lot_import (periode_id, format, statut, nb_lignes, montant_total, parametres, importe_le)
             SELECT id, 'F1', 'ACTIF', 1, 1, '{\"source\": \"ig-tva\"}', now() FROM sof_periode WHERE exercice_annee = 2022 AND mois = 1 RETURNING id",
        );
        $this->connexion->insert('sof_ig_operation', ['lot_id' => $lot, 'c_it' => '4781-31', 'c_nat' => '81']);

        $this->assertConflit('déjà servi (1 opération)', fn () => $this->service->supprimer('comptes', $this->cle('REGLEMENTS_IG', '81')));
        self::assertSame(['supprime' => true], $this->service->supprimer('comptes', $this->cle('REGLEMENTS_IG', '')), 'Même compte, jamais utilisé sans nature.');
    }

    public function testLesParametres(): void
    {
        self::assertSame('COMPTABILISATION_IG', $this->service->enregistrerParametres(['mois_rattachement' => 'Mois de comptabilisation IG'])['mois_rattachement']);
        $this->assertErreur('appariement', 'règle', fn () => $this->service->enregistrerParametres(['appariement' => 'AUTRE']));
        $this->assertErreur('ligne_srot_courants', 'Nomenclature', fn () => $this->service->enregistrerParametres(['ligne_srot_courants' => 'ZZZ']));
        $this->assertErreur('ligne_srot_arrieres', 'chacun leur ligne', fn () => $this->service->enregistrerParametres(['ligne_srot_arrieres' => '400']));
        self::assertSame('401', $this->service->parametres()['ligne_srot_arrieres'], 'Rien n’est écrit en cas d’erreur.');
    }

    public function testLExportSeReimporteSansRienChanger(): void
    {
        $fichier = $this->service->exporter('comptes', ['statut' => 'tous']);
        $chemin = tempnam(sys_get_temp_dir(), 'sof_test_tva_').'.xlsx';
        file_put_contents($chemin, $fichier['contenu']);
        $rangees = \PhpOffice\PhpSpreadsheet\IOFactory::load($chemin)->getActiveSheet()->toArray();
        unlink($chemin);
        $entetes = ['compte', 'table', 'nature', 'libelle', 'role', 'disponibilites_ig', 'statut'];
        $lignes = array_map(static fn (array $r): array => array_combine($entetes, $r), array_slice($rangees, 1));

        $avant = $this->lignes();
        self::assertSame([0, 3, 0], array_values(array_intersect_key($this->service->apercuImport('comptes', $lignes), ['crees' => 0, 'modifies' => 0, 'ignores' => 0])));
        self::assertSame(['crees' => 0, 'modifies' => 3, 'ignores' => 0, 'erreurs' => []], $this->service->importer('comptes', $lignes));
        self::assertSame($avant, $this->lignes());

        $resultat = $this->service->importer('comptes', [['compte' => '4781-40', 'table' => '52', 'libelle' => 'NATURE OUBLIEE', 'role' => 'Règlements IG']]);
        self::assertSame(1, $resultat['ignores'], 'Une nature oubliée n’est pas lue comme « Sans nature ».');
        self::assertSame(2, $resultat['erreurs'][0]['ligne']);
    }

    /** Le code 81 existe dans 21 tables Oracle : sans la table, chaque ligne serait multipliée. */
    public function testLeLibelleDeNatureSeLitAvecSaTable(): void
    {
        $requetes = [];
        $lecteur = $this->createMock(DatabaseReader::class);
        $lecteur->method('executeQuery')->willReturnCallback(static function (string $sql, array $params = []) use (&$requetes): array {
            $requetes[] = $params;

            return [['LIBELLE' => isset($params['compte']) ? 'REMBOURSEMENT TVA' : 'TAXE SUR LA VALEUR AJOUTEE']];
        });
        $c = self::getContainer();
        $service = new ReferentielTvaService(
            $c->get(ReferentielTvaRepository::class),
            $c->get(EntityManagerInterface::class),
            $c->get(JournalAuditService::class),
            $c->get(Security::class),
            new ScriptPoolSof($lecteur),
            new SofOracleLignesCache(new TagAwareAdapter(new ArrayAdapter()), $c->get('sof.lock.factory'), $c->get(AppConfig::class), new MockClock(), new NullLogger()),
        );

        self::assertSame('REMBOURSEMENT TVA · TAXE SUR LA VALEUR AJOUTEE', $service->libelleOracle(['compte' => '4781-31', 'table' => '52', 'nature' => '81'])['libelle']);
        self::assertSame(['table_nature' => 52, 'nature' => 81], $requetes[1]);
        self::assertSame('REMBOURSEMENT TVA', $service->libelleOracle(['compte' => '4781-31', 'nature' => '81'])['libelle'], 'Sans la table, la nature n’est pas lue.');
        self::assertCount(2, $requetes, 'Compte déjà lu : pris dans le cache.');
    }

    /**
     * @return list<string>
     */
    private function lignes(): array
    {
        return $this->connexion->fetchFirstColumn(
            "SELECT concat_ws('|', compte, table_nature, nature, role, coalesce(disponibilites, ''), CASE WHEN actif THEN 'actif' ELSE 'inactif' END)
             FROM sof_tva_compte ORDER BY role, nature DESC",
        );
    }

    private function cle(string $role, string $nature): string
    {
        return (string) $this->connexion->fetchOne('SELECT id FROM sof_tva_compte WHERE role = :r AND nature = :n', ['r' => $role, 'n' => $nature]);
    }

    private function assertErreur(string $champ, string $extrait, callable $action): void
    {
        try {
            $action();
            self::fail('Saisie acceptée à tort.');
        } catch (DonneesInvalidesException $e) {
            self::assertStringContainsString($extrait, $e->getErreurs()[$champ] ?? '(aucune erreur sur '.$champ.')');
        }
    }

    private function assertConflit(string $extrait, callable $action): void
    {
        try {
            $action();
            self::fail('Action acceptée à tort.');
        } catch (ConflitMetierException $e) {
            self::assertStringContainsString($extrait, $e->getMessage());
        }
    }

    private function executerMigration(): int
    {
        require_once dirname(__DIR__, 3).'/migrations/Version20261218210000.php';
        $migration = new Version20261218210000($this->connexion, new NullLogger());
        $migration->up(new Schema());
        $lignes = 0;
        foreach ($migration->getSql() as $requete) {
            $lignes += (int) $this->connexion->executeStatement($requete->getStatement(), $requete->getParameters(), $requete->getTypes());
        }

        return $lignes;
    }
}
