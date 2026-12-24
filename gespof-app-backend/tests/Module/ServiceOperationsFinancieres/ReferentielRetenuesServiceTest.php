<?php

declare(strict_types=1);

namespace App\Tests\Module\ServiceOperationsFinancieres;

use App\Module\ServiceOperationsFinancieres\Referentiels\Controller\ReferentielRetenuesController;
use App\Module\ServiceOperationsFinancieres\Referentiels\Service\ReferentielRetenuesService;
use App\Shared\Exception\ConflitMetierException;
use App\Shared\Exception\DonneesInvalidesException;
use Doctrine\DBAL\Connection;
use Doctrine\DBAL\Schema\Schema;
use Doctrine\ORM\EntityManagerInterface;
use DoctrineMigrations\Version20261222100000;
use DoctrineMigrations\Version20261222120000;
use DoctrineMigrations\Version20261222130000;
use Psr\Log\NullLogger;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Security\Http\Attribute\IsGranted;

/**
 * Référentiel des retenues pension et CNAMGS : reprise de la famille « Fiches de comptes » et
 * migration rejouée, saisie des comptes, ligne SROT, compte utilisé, paramètres, import (données
 * construites dans une transaction annulée).
 */
final class ReferentielRetenuesServiceTest extends KernelTestCase
{
    private Connection $connexion;
    private ReferentielRetenuesService $service;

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
        $this->connexion->executeStatement('DELETE FROM sof_retenue_compte');
        $this->connexion->executeStatement('DELETE FROM sof_retenue_parametre');
        // État avant la migration : l'ancien écran « Comptes d'extraction », dont 7251-1 réactivé et un compte ajouté.
        foreach ([['4311-1', '410', true], ['4663-317', '420', true], ['7251-1', '410', true], ['4311-9', '410', true], ['4311-8', null, true]] as [$compte, $code, $actif]) {
            $this->connexion->insert('sof_compte_extraction', [
                'famille' => 'FICHES_COMPTES', 'compte' => $compte, 'libelle' => 'Ajouté '.$compte, 'code_srot' => $code,
                'bancaire_seulement' => false, 'actif' => $actif, 'ordre' => 1, 'cree_le' => '2026-01-01 00:00:00',
            ], ['bancaire_seulement' => 'boolean', 'actif' => 'boolean']);
        }
        $this->executerMigration();
        $this->service = self::getContainer()->get(ReferentielRetenuesService::class);
    }

    protected function tearDown(): void
    {
        if ($this->connexion->isTransactionActive()) {
            $this->connexion->rollBack();
        }
        parent::tearDown();
    }

    public function testLaMigrationRepriseLaFamilleEtRejoueeNeChangeRien(): void
    {
        $attendu = [
            '4311-1|Régime général|410|actif',
            '4311-2|Régime particulier|410|actif',
            '7251-3|Régime contractuel|410|actif',
            '4663-317|Assurance maladie (CNAMGS)|420|actif',
            '7251-1|Régime général (manuel SROT)|410|inactif',
            '7251-2|Régime particulier (manuel SROT)|410|inactif',
            '4311-9|Ajouté 4311-9|410|actif',
        ];
        self::assertSame($attendu, $this->lignes(), 'Statut du classeur 2025 (7251-1 inactif, même réactivé dans l’ancien écran), et le compte ajouté à la main.');
        self::assertSame(['source_montants' => 'FICHE', 'montant_retenu' => 'CREDITS'], $this->service->parametres());
        self::assertSame(0, (int) $this->connexion->fetchOne("SELECT count(*) FROM sof_compte_extraction WHERE famille = 'FICHES_COMPTES'"), 'Famille vidée.');

        $this->service->enregistrerParametres(['montant_retenu' => 'CREDITS_MOINS_DEBITS']);
        self::assertSame(0, $this->executerMigration(), 'Rejouée : ni création, ni retour aux valeurs initiales.');
        self::assertSame($attendu, $this->lignes());
        self::assertSame('CREDITS_MOINS_DEBITS', $this->service->parametres()['montant_retenu']);
        self::assertCount(2, $this->connexion->fetchFirstColumn('SELECT cle FROM sof_retenue_parametre'));
    }

    public function testLeCycleDUnCompte(): void
    {
        $cree = $this->service->creer('comptes', ['compte' => '7251-4', 'libelle_ligne' => 'Nouveau régime', 'ligne_srot' => '410 · PENSIONS', 'ordre' => '70']);
        self::assertSame(['410', 'PENSIONS', 70, true], [$cree['ligne_srot']['code'], $cree['ligne_srot']['libelle'], $cree['ordre'], $cree['actif']]);
        $modifie = $this->service->modifier('comptes', '7251-4', ['libelle_ligne' => 'Régime renuméroté', 'libelle' => 'COTISATIONS', 'ligne_srot' => '420']);
        self::assertSame(['Régime renuméroté', 'COTISATIONS', '420'], [$modifie['libelle_ligne'], $modifie['libelle'], $modifie['ligne_srot']['code']]);
        $this->assertErreur('compte', 'ne se modifie pas', fn () => $this->service->modifier('comptes', '7251-4', ['compte' => '7251-5']));
        self::assertFalse($this->service->desactiver('comptes', '7251-4')['actif']);
        self::assertTrue($this->service->reactiver('comptes', '7251-4')['actif']);
        self::assertSame(['supprime' => true], $this->service->supprimer('comptes', '7251-4'));
        self::assertSame(['420', '410'], array_column($this->service->options()['lignes_srot'], 'code'), 'Ordre de la nomenclature.');
    }

    public function testLesSaisiesRefusees(): void
    {
        $base = ['compte' => '4311-5', 'libelle_ligne' => 'X', 'ligne_srot' => '410'];
        $this->assertErreur('compte', 'existe déjà', fn () => $this->service->creer('comptes', ['compte' => '4311-1'] + $base));
        $this->assertErreur('compte', '9999-9', fn () => $this->service->creer('comptes', ['compte' => '43111'] + $base));
        $this->assertErreur('compte', '9999-9', fn () => $this->service->creer('comptes', ['compte' => '4311-1234'] + $base));
        $this->assertErreur('libelle_ligne', 'obligatoire', fn () => $this->service->creer('comptes', ['libelle_ligne' => ' '] + $base));
        $this->assertErreur('ligne_srot', '420, 410', fn () => $this->service->creer('comptes', ['ligne_srot' => 'AL'] + $base));
        $this->assertErreur('ordre', 'entier', fn () => $this->service->creer('comptes', ['ordre' => '-2'] + $base));
    }

    public function testUnCompteUtiliseNeSeSupprimePasEtSeDesactive(): void
    {
        // La chaîne du mois (étape suivante) cite les comptes dans ses mouvements.
        $this->connexion->executeStatement('CREATE TEMPORARY TABLE sof_retenue_mouvement (compte VARCHAR(10)) ON COMMIT DROP');
        $this->connexion->insert('sof_retenue_mouvement', ['compte' => '4311-1']);

        $this->assertConflit('déjà servi (1 mouvement', fn () => $this->service->supprimer('comptes', '4311-1'));
        self::assertFalse($this->service->desactiver('comptes', '4311-1')['actif']);
        self::assertSame(['supprime' => true], $this->service->supprimer('comptes', '7251-2'), 'Jamais lu : supprimé.');
    }

    public function testLaSourceOracleEstRefuseeTantQuElleNExistePas(): void
    {
        $this->assertErreur('source_montants', 'Source Oracle pas encore disponible', fn () => $this->service->enregistrerParametres(['source_montants' => 'Oracle (IG)']));
        $this->assertErreur('montant_retenu', 'montant retenu', fn () => $this->service->enregistrerParametres(['montant_retenu' => 'TOUT']));
        self::assertSame('FICHE', $this->service->parametres()['source_montants'], 'Rien n’est écrit en cas d’erreur.');
        self::assertSame('CREDITS_MOINS_DEBITS', $this->service->enregistrerParametres(['montant_retenu' => 'Crédits − débits du mois'])['montant_retenu']);
        $sources = array_column($this->service->options()['sources'], 'disponible', 'code');
        self::assertSame(['FICHE' => true, 'ORACLE' => false], $sources);
    }

    public function testLExportSeReimporteSansRienChanger(): void
    {
        $fichier = $this->service->exporter('comptes', ['statut' => 'tous']);
        $chemin = tempnam(sys_get_temp_dir(), 'sof_test_retenues_').'.xlsx';
        file_put_contents($chemin, $fichier['contenu']);
        $rangees = \PhpOffice\PhpSpreadsheet\IOFactory::load($chemin)->getActiveSheet()->toArray();
        unlink($chemin);
        self::assertSame(['Compte', 'Libellé de ligne', 'Libellé Oracle', 'Ligne SROT', 'Ordre', 'Statut'], $rangees[0]);
        $entetes = ['compte', 'libelle_de_ligne', 'libelle_oracle', 'ligne_srot', 'ordre', 'statut'];
        $lignes = array_map(static fn (array $r): array => array_combine($entetes, $r), array_slice($rangees, 1));

        $avant = $this->lignes();
        self::assertSame(['crees' => 0, 'modifies' => 7, 'ignores' => 0, 'erreurs' => []], $this->service->importer('comptes', $lignes));
        self::assertSame($avant, $this->lignes());

        $resultat = $this->service->importer('comptes', [['compte' => '4311-6', 'libelle_de_ligne' => 'Sans ligne']]);
        self::assertSame([1, 2], [$resultat['ignores'], $resultat['erreurs'][0]['ligne']]);
    }

    public function testLesAgentsLisentEtLeChefSeulModifie(): void
    {
        $classe = new \ReflectionClass(ReferentielRetenuesController::class);
        self::assertSame('ROLE_AGENT_SOF', $classe->getAttributes(IsGranted::class)[0]->newInstance()->attribute);
        foreach (['creer', 'modifier', 'supprimer', 'desactiver', 'reactiver', 'importer', 'apercuImport', 'enregistrerParametres', 'libelleOracle'] as $methode) {
            self::assertSame('ROLE_CHEF_SOF', $classe->getMethod($methode)->getAttributes(IsGranted::class)[0]->newInstance()->attribute, $methode);
        }
    }

    /**
     * @return list<string>
     */
    private function lignes(): array
    {
        return $this->connexion->fetchFirstColumn(
            "SELECT concat_ws('|', compte, libelle_ligne, ligne_srot, CASE WHEN actif THEN 'actif' ELSE 'inactif' END)
             FROM sof_retenue_compte ORDER BY ordre, compte",
        );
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

    public function testLaCnamgsSortDesRecettesDesCorrespondantsEtResteEnDepenses(): void
    {
        $this->connexion->executeStatement("DELETE FROM sof_correspondant_compte WHERE compte = '4663-317'");
        $this->connexion->insert('sof_correspondant_categorie', ['libelle' => 'Test CNAMGS', 'ligne_recettes' => 'AAA', 'ligne_depenses' => 'AL', 'ordre' => 999]);
        $categorie = (int) $this->connexion->lastInsertId();
        $this->connexion->insert('sof_correspondant_compte', ['compte' => '4663-317', 'libelle' => 'COTISATIONS CNAMGS', 'categorie_id' => $categorie]);
        $effectif = fn (): array => $this->connexion->fetchNumeric(
            "SELECT coalesce(c.ligne_recettes, k.ligne_recettes), coalesce(c.ligne_depenses, k.ligne_depenses), c.motif_hors_srot
             FROM sof_correspondant_compte c JOIN sof_correspondant_categorie k ON k.id = c.categorie_id WHERE c.compte = '4663-317'",
        );

        require_once dirname(__DIR__, 3).'/migrations/Version20261222130000.php';
        $executer = function (): int {
            $migration = new Version20261222130000($this->connexion, new NullLogger());
            $migration->up(new Schema());
            $lignes = 0;
            foreach ($migration->getSql() as $requete) {
                $lignes += (int) $this->connexion->executeStatement($requete->getStatement());
            }

            return $lignes;
        };
        self::assertSame(1, $executer());
        self::assertSame(['HORS_SROT', 'AL', 'Compté en 420 (Retenues pension et CNAMGS)'], $effectif(), 'Recettes hors SROT avec motif ; dépenses de la catégorie.');
        self::assertSame(0, $executer(), 'Rejouée : rien ne change.');
    }

    private function executerMigration(): int
    {
        require_once dirname(__DIR__, 3).'/migrations/Version20261222100000.php';
        require_once dirname(__DIR__, 3).'/migrations/Version20261222120000.php';
        $lignes = 0;
        foreach ([new Version20261222100000($this->connexion, new NullLogger()), new Version20261222120000($this->connexion, new NullLogger())] as $migration) {
            $migration->up(new Schema());
            foreach ($migration->getSql() as $requete) {
                $lignes += (int) $this->connexion->executeStatement($requete->getStatement(), $requete->getParameters(), $requete->getTypes());
            }
        }

        return $lignes;
    }
}
