<?php

declare(strict_types=1);

namespace App\Tests\Module\ServiceOperationsFinancieres;

use App\Module\ServiceOperationsFinancieres\Referentiels\Repository\ReferentielFiscalRepository;
use App\Module\ServiceOperationsFinancieres\Referentiels\Service\ReferentielFiscalService;
use App\Shared\Exception\ActionInterditeException;
use App\Shared\Exception\ConflitMetierException;
use App\Shared\Exception\DonneesInvalidesException;
use Doctrine\DBAL\Connection;
use Doctrine\DBAL\Schema\Schema;
use Doctrine\ORM\EntityManagerInterface;
use DoctrineMigrations\Version20261218110000;
use DoctrineMigrations\Version20261218170000;
use Psr\Log\AbstractLogger;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Security\Core\Authentication\Token\Storage\TokenStorageInterface;
use Symfony\Component\Security\Core\Authentication\Token\UsernamePasswordToken;
use Symfony\Component\Security\Core\User\InMemoryUser;

/**
 * Référentiel des recettes fiscales : migration et reprise, saisie de chaque onglet, héritage de
 * la ligne SROT, suppression refusée d'un élément utilisé, validation réservée au chef SOF
 * (données construites dans une transaction annulée).
 */
final class ReferentielFiscalServiceTest extends KernelTestCase
{
    private const TABLES = ['nature', 'matrice', 'compte', 'groupe', 'mode_reglement', 'parametre'];

    private EntityManagerInterface $em;
    private Connection $connexion;
    private ReferentielFiscalService $service;

    /** @var list<string> avertissements de la migration */
    private array $avertissements = [];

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

        // Base de test : référentiel repris de zéro, et les lignes SROT utiles.
        foreach (self::TABLES as $table) {
            $this->connexion->executeStatement('DELETE FROM sof_fiscal_'.$table);
        }
        foreach (['140' => 'IRVM', '184' => 'RECETTES BRUTES', '185' => 'TVA Précomptée', '187' => 'ACTIV.FINANCIERES', '200' => 'Recettes à répartir'] as $code => $libelle) {
            $this->connexion->executeStatement(
                "INSERT INTO sof_rubrique_recette (code, libelle, niveau, section, code_synthetique, ordre, actif)
                 VALUES (:code, :libelle, 4, 'recettes_fiscales', false, 0, true) ON CONFLICT (code) DO UPDATE SET actif = true",
                ['code' => (string) $code, 'libelle' => '. '.$libelle],
            );
        }
        $this->executerMigration();
        $this->em->clear();
        $this->service = self::getContainer()->get(ReferentielFiscalService::class);
        $this->connecter('ROLE_CHEF_SOF');
    }

    protected function tearDown(): void
    {
        if ($this->connexion->isTransactionActive()) {
            $this->em->rollback();
        }
        parent::tearDown();
    }

    public function testLaMigrationRejoueeNeCreeNiNeModifieRien(): void
    {
        $attendus = ['groupe' => 4, 'compte' => 15, 'matrice' => 135, 'nature' => 118, 'mode_reglement' => 2, 'parametre' => 6];
        self::assertSame($attendus, $this->comptages());

        self::assertSame(0, $this->executerMigration(), 'rejouée, la migration ne crée ni ne modifie rien');
        self::assertSame($attendus, $this->comptages());
        self::assertSame(32, (int) $this->connexion->fetchOne('SELECT count(*) FROM sof_fiscal_nature WHERE validee = false'));
        self::assertSame(0, (int) $this->connexion->fetchOne("SELECT count(*) FROM sof_compte_extraction WHERE famille = 'RECETTES_FISCALES'"));
    }

    public function testLaMigrationReprendLesAnciennesTablesEtLeCsvPrime(): void
    {
        $this->connexion->executeStatement("INSERT INTO sof_table_fiscale_compte (compte, table_code) VALUES ('4781-11', '53'), ('4781-99', '52'), ('4781-51', '52')");
        $this->connexion->executeStatement("INSERT INTO sof_table_fiscale_ligne (table_code, nature, code_rf) VALUES ('52', '81', 'RF3'), ('52', '99', 'RF2')");

        $this->avertissements = [];
        $this->executerMigration();

        self::assertSame('IMPOTS_COURANT', $this->connexion->fetchOne("SELECT groupe_code FROM sof_fiscal_compte WHERE compte = '4781-11'"));
        self::assertSame('IMPOTS_COURANT', $this->connexion->fetchOne("SELECT groupe_code FROM sof_fiscal_compte WHERE compte = '4781-99'"));
        self::assertFalse($this->connexion->fetchOne("SELECT 1 FROM sof_fiscal_compte WHERE compte = '4781-51'"), 'Compte pétrole non repris.');
        self::assertSame('RF2', $this->connexion->fetchOne("SELECT code_rf FROM sof_fiscal_nature WHERE table_nature = '52' AND nature = '81'"));
        self::assertFalse((bool) $this->connexion->fetchOne("SELECT validee FROM sof_fiscal_nature WHERE table_nature = '52' AND nature = '99'"), 'Reprise « à confirmer ».');
        $messages = implode(' ', $this->avertissements);
        self::assertStringContainsString('4781-11 : table 53 → 52', $messages);
        self::assertStringContainsString('52/81 : RF3 → RF2', $messages);
    }

    public function testLaLigneSrotDUnDetailEstHeriteeDeSaSousRubrique(): void
    {
        $rf63 = $this->service->detail('matrice', 'RF63');
        self::assertSame('140', $rf63['ligne_srot']['code']);
        self::assertTrue($rf63['ligne_srot_heritee']);
        self::assertSame('RF62', $rf63['parent']['code']);
        self::assertFalse($this->service->detail('matrice', 'RF62')['ligne_srot_heritee']);
        self::assertNull($this->service->detail('matrice', 'RF76')['ligne_srot'], 'Une recette pétrolière n’hérite pas de 213.');

        // La nature suit son code RF.
        self::assertSame('140', $this->service->detail('natures', '53-21')['ligne_srot']['code']);
    }

    public function testUneNatureSansCodeRfPorteSaLigneDirecte(): void
    {
        $nature = $this->service->detail('natures', '52-84');
        self::assertNull($nature['code_rf']);
        self::assertSame('187', $nature['ligne_srot']['code']);
        self::assertSame('187', $nature['ligne_srot_directe']);

        try {
            $this->service->modifier('natures', '52-84', ['code_rf' => 'RF2', 'ligne_srot_directe' => '187']);
            self::fail('Code RF et ligne directe ne vont pas ensemble.');
        } catch (DonneesInvalidesException $e) {
            self::assertArrayHasKey('ligne_srot_directe', $e->getErreurs());
        }
        $modifiee = $this->service->modifier('natures', '52-84', ['code_rf' => 'RF2 · TVA brute', 'ligne_srot_directe' => '']);
        self::assertSame('184', $modifiee['ligne_srot']['code']);
        self::assertNull($modifiee['ligne_srot_directe']);
    }

    public function testLesGroupes(): void
    {
        $cree = $this->service->creer('groupes', ['code' => 'essai', 'libelle' => 'GROUPE ESSAI', 'role' => 'Prise en charge', 'table_nature' => '52']);
        self::assertSame('ESSAI', $cree['code']);
        self::assertSame('PRISE_EN_CHARGE', $cree['role']['code']);
        self::assertSame(5, $cree['ordre']);
        self::assertSame('NOUVEAU NOM', $this->service->modifier('groupes', 'ESSAI', ['libelle' => 'NOUVEAU NOM'])['libelle']);
        self::assertSame(['supprime' => true], $this->service->supprimer('groupes', 'ESSAI'));

        $this->assertErreur('table_nature', fn () => $this->service->creer('groupes', ['code' => 'SANS_TABLE', 'libelle' => 'X', 'role' => 'PRISE_EN_CHARGE']));
        $this->assertConflit('6 comptes', fn () => $this->service->supprimer('groupes', 'IMPOTS_COURANT'));
        self::assertFalse($this->service->desactiver('groupes', 'IMPOTS_COURANT')['actif']);
        $repository = self::getContainer()->get(ReferentielFiscalRepository::class);
        self::assertNotContains('4781-11', $repository->comptesAExtraire()['comptes'], 'Un groupe inactif n’est plus extrait.');
    }

    public function testLesComptes(): void
    {
        $cree = $this->service->creer('comptes', ['compte' => '4781-17', 'libelle' => 'ESSAI', 'groupe' => 'IMPOTS_COURANT', 'exercice' => 'Courant']);
        self::assertSame('52', $cree['table_nature'], 'La table vient du groupe.');
        self::assertSame('PRISE_EN_CHARGE', $cree['role']['code'], 'Le rôle vient du groupe.');
        self::assertFalse($cree['controle_contentieux']);
        self::assertTrue($this->service->modifier('comptes', '4781-17', ['controle_contentieux' => 'oui'])['controle_contentieux']);
        self::assertSame(['supprime' => true], $this->service->supprimer('comptes', '4781-17'));

        $this->assertErreur('compte', fn () => $this->service->creer('comptes', ['compte' => '478111', 'libelle' => 'X', 'groupe' => 'IMPOTS_COURANT']));
        $this->assertErreur('compte', fn () => $this->service->creer('comptes', ['compte' => '4781-11', 'libelle' => 'X', 'groupe' => 'IMPOTS_COURANT']), 'existe déjà');
    }

    /** Depuis 2023, les receveurs des impôts utilisent 4781-5x et 4783-5x. */
    public function testLesComptesDesReceveursDepuis2023SontAjoutes(): void
    {
        self::assertSame(10, $this->executerMigration(Version20261218170000::class));
        self::assertSame(0, $this->executerMigration(Version20261218170000::class), 'Rejouée : rien ne change.');
        $declarations = $this->service->detail('comptes', '4781-51');
        self::assertSame(['52', false], [$declarations['table_nature'], $declarations['controle_contentieux']]);
        $penalites = $this->service->detail('comptes', '4783-55');
        self::assertSame(['53', true, 'ANTERIEUR'], [$penalites['table_nature'], $penalites['controle_contentieux'], $penalites['exercice']['code']]);
    }

    public function testUnElementUtiliseNeSeSupprimePasMaisSeDesactive(): void
    {
        $this->importerOperation('4781-11', '81', '299');

        $this->assertConflit('1 opération', fn () => $this->service->supprimer('comptes', '4781-11'), 'désactivez-le');
        $this->assertConflit('1 opération', fn () => $this->service->supprimer('natures', '52-81'), 'désactivez-la');
        $this->assertConflit('1 opération', fn () => $this->service->supprimer('modes', '299'));
        foreach (['comptes' => '4781-11', 'natures' => '52-81', 'modes' => '299'] as $ressource => $cle) {
            self::assertFalse($this->service->desactiver($ressource, $cle)['actif']);
            self::assertTrue($this->service->reactiver($ressource, $cle)['actif']);
        }
        self::assertSame(['supprime' => true], $this->service->supprimer('natures', '52-82'), 'Jamais utilisée.');
    }

    public function testLaMatrice(): void
    {
        $cree = $this->service->creer('matrice', ['code_rf' => 'RF139', 'libelle' => 'ESSAI', 'niveau' => 'Détail', 'parent' => 'RF62', 'ligne_srot' => '140']);
        self::assertTrue($cree['ligne_srot_heritee'], 'Même ligne que le parent : héritée.');
        self::assertSame(139, $cree['ordre']);
        self::assertFalse($cree['validee']);
        self::assertSame('184', $this->service->modifier('matrice', 'RF139', ['ligne_srot' => '184'])['ligne_srot']['code']);
        self::assertSame(['supprime' => true], $this->service->supprimer('matrice', 'RF139'));

        $this->assertErreur('code_rf', fn () => $this->service->creer('matrice', ['code_rf' => 'RF2', 'libelle' => 'X', 'niveau' => 'RUBRIQUE']), 'existe déjà');
        $this->assertErreur('parent', fn () => $this->service->creer('matrice', ['code_rf' => 'RF140', 'libelle' => 'X', 'niveau' => 'DETAIL', 'parent' => 'RF1']));
        $this->assertErreur('ligne_srot', fn () => $this->service->creer('matrice', ['code_rf' => 'RF140', 'libelle' => 'X', 'niveau' => 'RUBRIQUE', 'ligne_srot' => '184']));
        $this->assertErreur('ligne_srot', fn () => $this->service->creer('matrice', ['code_rf' => 'RF140', 'libelle' => 'X', 'niveau' => 'SOUS_RUBRIQUE', 'parent' => 'RF1', 'ligne_srot' => '300']));

        $this->assertConflit('2 lignes enfants', fn () => $this->service->supprimer('matrice', 'RF62'));
        $this->assertConflit('1 nature', fn () => $this->service->desactiver('matrice', 'RF63'));
        $this->assertConflit('paramètres de la chaîne', fn () => $this->service->supprimer('matrice', 'RF137'));
    }

    public function testLaMatriceEstListeeDansLOrdreDeLArbre(): void
    {
        $codes = array_column($this->service->lister('matrice', ['par_page' => 10])['items'], 'code_rf');
        self::assertSame(['RF1', 'RF2', 'RF3', 'RF4', 'RF5', 'RF6', 'RF7', 'RF8', 'RF9', 'RF10'], $codes);

        // Un nouveau détail se range sous sa sous-rubrique, pas en fin de liste.
        $this->service->creer('matrice', ['code_rf' => 'RF139', 'libelle' => 'ESSAI', 'niveau' => 'DETAIL', 'parent' => 'RF3']);
        $codes = array_column($this->service->lister('matrice', ['par_page' => 10])['items'], 'code_rf');
        self::assertSame(['RF3', 'RF4', 'RF5', 'RF139', 'RF6'], array_slice($codes, 2, 5));
    }

    public function testLesNatures(): void
    {
        $this->assertErreur('nature', fn () => $this->service->creer('natures', ['table_nature' => '52', 'nature' => '081', 'libelle' => 'Doublon', 'code_rf' => 'RF2']), 'existe déjà');
        $this->assertErreur('code_rf', fn () => $this->service->creer('natures', ['table_nature' => '52', 'nature' => '99', 'libelle' => 'X']));
        $this->assertErreur('code_rf', fn () => $this->service->creer('natures', ['table_nature' => '52', 'nature' => '99', 'libelle' => 'X', 'code_rf' => 'RF1']), 'Détail ou Sous-rubrique');
        $cree = $this->service->creer('natures', ['table_nature' => '53', 'nature' => '99', 'libelle' => 'ESSAI', 'code_rf' => 'RF80']);
        self::assertSame('53-99', $cree['cle']);
        self::assertTrue($cree['petroliere'], 'Proposée depuis le code RF.');
        self::assertNull($cree['ligne_srot']);
        self::assertSame(['supprime' => true], $this->service->supprimer('natures', '53-99'));
    }

    public function testLesFiltresDesNatures(): void
    {
        self::assertSame(32, $this->service->lister('natures', ['correspondance' => 'A_CONFIRMER'])['total']);
        $cles = fn (array $requete): array => array_column($this->service->lister('natures', $requete)['items'], 'cle');
        self::assertSame(['52-74', '52-75', '52-76', '52-78'], $cles(['q' => 'i.c.a.i']));
        self::assertSame(['52-81', '52-87'], $cles(['q' => 'Valeur Ajoutée', 'table' => '52']), 'Sans accents ni casse, libellé du code RF compris.');
        self::assertSame(['52-81', '52-82'], $cles(['ligne_srot' => '184']));
    }

    public function testLesModesDeReglement(): void
    {
        $cree = $this->service->creer('modes', ['code' => '101', 'libelle' => 'Espèces', 'mode_recouvrement' => 'Numéraire']);
        self::assertSame('NUMERAIRE', $cree['mode_recouvrement']['code']);
        self::assertFalse($cree['prise_en_charge_transfert']);
        self::assertSame(['supprime' => true], $this->service->supprimer('modes', '101'));
        $this->assertErreur('mode_recouvrement', fn () => $this->service->creer('modes', ['code' => '102', 'libelle' => 'X', 'mode_recouvrement' => 'Troc']));
    }

    public function testLesParametresDeLaChaine(): void
    {
        self::assertSame([
            'prefixe_poste_receveur' => '6',
            'exclure_controles_contentieux' => false,
            'source_ligne_a_repartir' => 'DRHP',
            'ligne_srot_a_repartir' => '200',
            'code_rf_a_repartir' => 'RF137',
            'code_rf_disponibilite_ordre' => 'RF5',
        ], $this->service->parametres());

        $modifies = $this->service->enregistrerParametres(['exclure_controles_contentieux' => true, 'source_ligne_a_repartir' => 'CHAINE']);
        self::assertTrue($modifies['exclure_controles_contentieux']);
        self::assertSame('CHAINE', $modifies['source_ligne_a_repartir']);
        self::assertSame('6', $modifies['prefixe_poste_receveur'], 'Un paramètre absent garde sa valeur.');
        $this->assertErreur('prefixe_poste_receveur', fn () => $this->service->enregistrerParametres(['prefixe_poste_receveur' => 'A']));
        $this->assertErreur('code_rf_a_repartir', fn () => $this->service->enregistrerParametres(['code_rf_a_repartir' => 'RF999']));
    }

    public function testSeulLeChefSofValideUneCorrespondance(): void
    {
        $this->connecter('ROLE_AGENT_SOF');
        foreach (['natures' => '52-77', 'matrice' => 'RF4'] as $ressource => $cle) {
            try {
                $this->service->modifier($ressource, $cle, ['validee' => true]);
                self::fail('La validation est réservée au chef SOF.');
            } catch (ActionInterditeException $e) {
                self::assertStringContainsString('chef SOF', $e->getMessage());
            }
            self::assertFalse($this->service->detail($ressource, $cle)['validee']);
        }

        $this->connecter('ROLE_CHEF_SOF');
        self::assertTrue($this->service->modifier('natures', '52-77', ['validee' => 'Validée'])['validee']);
        $journal = $this->connexion->fetchAssociative(
            "SELECT * FROM sof_journal_audit WHERE objet_type = 'referentiel_fiscal_natures' AND objet_id = '52-77' ORDER BY id DESC LIMIT 1",
        );
        self::assertIsArray($journal);
        self::assertSame('MODIFIER', $journal['action']);
    }

    public function testLExportSeReimporteSansChangement(): void
    {
        foreach (ReferentielFiscalRepository::RESSOURCES as $ressource) {
            self::assertStringStartsWith('PK', $this->service->exporter($ressource, ['statut' => 'tous'])['contenu']);
        }
        $apercu = $this->service->apercuImport('natures', [
            ['table' => '52', 'nature' => '81', 'libelle' => 'TVA', 'code_rf' => 'RF2', 'correspondance' => 'Validée'],
            ['table' => '52', 'nature' => '99', 'libelle' => 'NOUVELLE', 'code_rf' => 'RF2', 'correspondance' => 'À confirmer'],
            ['table' => '52', 'nature' => '98x', 'libelle' => 'ERREUR', 'code_rf' => 'RF2'],
        ]);
        self::assertSame([1, 1, 1], [$apercu['crees'], $apercu['modifies'], $apercu['ignores']]);
        self::assertSame(118, $this->comptages()['nature'], 'L’aperçu n’écrit rien.');

        $import = $this->service->importer('comptes', [
            ['compte' => '4783-9', 'libelle' => 'ESSAI', 'groupe' => 'DOMAINES', 'exercice' => 'Antérieur', 'controle_contentieux' => 'Oui'],
            ['compte' => '4783-8', 'libelle' => 'GROUPE INCONNU', 'groupe' => 'AUTRE'],
        ]);
        self::assertSame([1, 0, 1], [$import['crees'], $import['modifies'], $import['ignores']]);
        self::assertSame(3, $import['erreurs'][0]['ligne']);
        self::assertSame('ANTERIEUR', $this->service->detail('comptes', '4783-9')['exercice']['code']);
    }

    public function testLeReferentielCompletServiLaChaine(): void
    {
        $repository = self::getContainer()->get(ReferentielFiscalRepository::class);
        $referentiel = $repository->referentielComplet();
        self::assertSame('185', $referentiel['codes_rf']['RF5']['ligne_srot']);
        self::assertSame('140', $referentiel['natures']['53|21']['ligne_srot']);
        self::assertSame('187', $referentiel['natures']['52|84']['ligne_srot']);
        self::assertNull($referentiel['natures']['52|4']['ligne_srot'], 'IS pétrole : reporté par la chaîne pétrole.');
        self::assertTrue($referentiel['modes']['299']['prise_en_charge_transfert']);
        self::assertSame(['1812-211'], $repository->comptesAExtraire()['disponibilite_ordre']);
        self::assertCount(15, $repository->comptesAExtraire()['comptes']);
    }

    /**
     * @return array<string, int>
     */
    private function comptages(): array
    {
        $out = [];
        foreach (['groupe', 'compte', 'matrice', 'nature', 'mode_reglement', 'parametre'] as $table) {
            $out[$table] = (int) $this->connexion->fetchOne('SELECT count(*) FROM sof_fiscal_'.$table);
        }

        return $out;
    }

    private function assertErreur(string $champ, callable $action, string $message = ''): void
    {
        try {
            $action();
        } catch (DonneesInvalidesException $e) {
            self::assertArrayHasKey($champ, $e->getErreurs());
            self::assertStringContainsString($message, $e->getErreurs()[$champ]);

            return;
        }
        self::fail(sprintf('Une erreur est attendue sur « %s ».', $champ));
    }

    private function assertConflit(string $message, callable $action, string $suite = ''): void
    {
        try {
            $action();
        } catch (ConflitMetierException $e) {
            self::assertStringContainsString($message, $e->getMessage());
            self::assertStringContainsString($suite, $e->getMessage());

            return;
        }
        self::fail('Un refus (409) est attendu.');
    }

    private function connecter(string $role): void
    {
        self::getContainer()->get(TokenStorageInterface::class)->setToken(
            new UsernamePasswordToken(new InMemoryUser('test', null, [$role]), 'main', [$role]),
        );
    }

    private function importerOperation(string $compte, string $nature, string $mode): void
    {
        $this->connexion->executeStatement(
            "INSERT INTO sof_exercice (annee, balance_initiale, prefixe_ad, delai_arriere_jours, statut)
             VALUES (2022, 0, 22, 0, 'ouvert') ON CONFLICT (annee) DO NOTHING",
        );
        $this->connexion->executeStatement(
            "INSERT INTO sof_periode (exercice_annee, mois, statut) SELECT 2022, 1, 'ouverte'
             WHERE NOT EXISTS (SELECT 1 FROM sof_periode WHERE exercice_annee = 2022 AND mois = 1)",
        );
        $lot = (int) $this->connexion->fetchOne(
            "INSERT INTO sof_lot_import (periode_id, format, parametres, statut, importe_le)
             SELECT id, 'F1', '{\"source\": \"ig-fiscal\"}', 'actif', NOW() FROM sof_periode WHERE exercice_annee = 2022 AND mois = 1
             RETURNING id",
        );
        $this->connexion->insert('sof_ig_operation', [
            'lot_id' => $lot, 'c_it' => $compte, 'c_nat' => $nature, 'c_mdr' => $mode, 'm_regl' => '1000',
        ]);
    }

    /**
     * Exécute les requêtes d'une migration ; renvoie le nombre de lignes créées, modifiées ou supprimées.
     *
     * @param class-string<\Doctrine\Migrations\AbstractMigration> $classe
     */
    private function executerMigration(string $classe = Version20261218110000::class): int
    {
        require_once dirname(__DIR__, 3).'/migrations/'.substr((string) strrchr($classe, '\\'), 1).'.php';
        $journal = new class($this->avertissements) extends AbstractLogger {
            /** @param list<string> $messages */
            public function __construct(private array &$messages)
            {
            }

            public function log($level, string|\Stringable $message, array $context = []): void
            {
                $this->messages[] = strtr((string) $message, ['{message}' => (string) ($context['message'] ?? '')]);
            }
        };
        $migration = new $classe($this->connexion, $journal);
        $migration->up(new Schema());

        $lignes = 0;
        foreach ($migration->getSql() as $requete) {
            $lignes += (int) $this->connexion->executeStatement($requete->getStatement(), $requete->getParameters(), $requete->getTypes());
        }

        return $lignes;
    }
}
