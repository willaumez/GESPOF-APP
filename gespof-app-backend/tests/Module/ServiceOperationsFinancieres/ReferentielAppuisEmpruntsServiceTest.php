<?php

declare(strict_types=1);

namespace App\Tests\Module\ServiceOperationsFinancieres;

use App\Module\ServiceOperationsFinancieres\Referentiels\Controller\ReferentielAppuisEmpruntsController;
use App\Module\ServiceOperationsFinancieres\Referentiels\Service\ReferentielAppuisEmpruntsService;
use App\Shared\Exception\ConflitMetierException;
use App\Shared\Exception\DonneesInvalidesException;
use Doctrine\DBAL\Connection;
use Doctrine\DBAL\Schema\Schema;
use Doctrine\ORM\EntityManagerInterface;
use DoctrineMigrations\Version20261223100000;
use Psr\Log\NullLogger;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Security\Http\Attribute\IsGranted;

/**
 * Référentiel « Appuis, avances et emprunts » (lignes et bailleurs), sur le contenu de la migration,
 * dans une transaction annulée.
 */
final class ReferentielAppuisEmpruntsServiceTest extends KernelTestCase
{
    private Connection $connexion;
    private ReferentielAppuisEmpruntsService $service;

    protected static function getKernelClass(): string
    {
        return \App\Kernel::class;
    }

    protected function setUp(): void
    {
        self::bootKernel();
        $this->connexion = self::getContainer()->get(EntityManagerInterface::class)->getConnection();
        $this->connexion->beginTransaction();
        $this->connexion->executeStatement('DELETE FROM sof_appui_ligne');
        $this->connexion->executeStatement('DELETE FROM sof_appui_bailleur');
        $this->executerMigration();
        $this->service = self::getContainer()->get(ReferentielAppuisEmpruntsService::class);
    }

    protected function tearDown(): void
    {
        if ($this->connexion->isTransactionActive()) {
            $this->connexion->rollBack();
        }
        parent::tearDown();
    }

    public function testLaMigrationRejoueeDonneHuitLignesEtSixBailleurs(): void
    {
        self::assertSame(0, $this->executerMigration(), 'Rejouée : rien n’est créé.');
        self::assertSame([8, 6], [
            (int) $this->connexion->fetchOne('SELECT count(*) FROM sof_appui_ligne'),
            (int) $this->connexion->fetchOne('SELECT count(*) FROM sof_appui_bailleur'),
        ]);
        $lignes = $this->service->lister('lignes', ['par_page' => 25])['items'];
        self::assertSame(
            ['83 AUU AAE4', '84 AV AAE1', '85 AW AAE2', '86 AX AAE9', '87 AY AAE7', '88 AY2 AAE6', '89 AY3 AAE8', '- - AAE5'],
            array_map(static fn (array $l): string => sprintf('%s %s %s', $l['ligne_srot']['ligne_rd'] ?? '-', $l['ligne_srot']['code'] ?? '-', $l['code_m']['code']), $lignes),
        );
        self::assertSame([64, 'EMISSION O.T.A'], [$lignes[0]['code_m']['ligne'], $lignes[0]['code_m']['libelle']]);
        self::assertSame(['AUU', 'AV', 'AW', 'AX', 'AY', 'AY2', 'AY3'], array_column($this->service->options()['lignes_srot'], 'code'));
        self::assertTrue($lignes[6]['detail_bailleur']);
        self::assertSame(['BAD', 70], [$this->service->detail('bailleurs', 'BAD')['code'], $this->service->detail('bailleurs', 'BAD')['ligne_imputations']['ligne']]);
    }

    public function testLeCycleDUneLigneEtDUnBailleur(): void
    {
        $this->service->desactiver('lignes', $this->id('AY2'));
        $cree = $this->service->creer('lignes', [
            'ligne_srot' => '88 · AY2', 'libelle_agent' => 'Eurobond', 'alimentation' => 'Saisie d’opérations', 'code_m' => 'AAE6', 'service' => 'Dette publique',
        ]);
        self::assertSame(['AY2', 'SAISIE', 'AAE6', true], [$cree['ligne_srot']['code'], $cree['alimentation']['code'], $cree['code_m']['code'], $cree['actif']]);
        $id = (string) $cree['id'];
        $modifie = $this->service->modifier('lignes', $id, ['libelle_agent' => 'Emprunt obligataire international', 'ordre' => '65']);
        self::assertSame(['Emprunt obligataire international', 65], [$modifie['libelle_agent'], $modifie['ordre']]);
        self::assertSame(['supprime' => true], $this->service->supprimer('lignes', $id));

        $bailleur = $this->service->creer('bailleurs', ['code' => 'bid', 'libelle' => 'Banque islamique de développement']);
        self::assertSame(['BID', null, true], [$bailleur['code'], $bailleur['ligne_imputations'], $bailleur['actif']]);
        self::assertSame(74, $this->service->modifier('bailleurs', 'BID', ['ligne_imputations' => '74 · FMI'])['ligne_imputations']['ligne']);
        $this->assertErreur('code', 'ne se modifie pas', fn () => $this->service->modifier('bailleurs', 'BID', ['code' => 'BIDX']));
        $this->assertErreur('code', 'existe déjà', fn () => $this->service->creer('bailleurs', ['code' => 'BAD', 'libelle' => 'X']));
        self::assertFalse($this->service->desactiver('bailleurs', 'BID')['actif']);
        self::assertSame(['supprime' => true], $this->service->supprimer('bailleurs', 'BID'));
    }

    public function testUnElementUtiliseNeSeSupprimePasEtSeDesactive(): void
    {
        // La chaîne du mois (étape suivante) cite lignes et bailleurs dans ses opérations.
        $this->connexion->executeStatement('CREATE TEMPORARY TABLE sof_appui_operation (ligne_id INT, bailleur_id INT) ON COMMIT DROP');
        $bad = (int) $this->connexion->fetchOne("SELECT id FROM sof_appui_bailleur WHERE code = 'BAD'");
        $this->connexion->insert('sof_appui_operation', ['ligne_id' => (int) $this->id('AY3'), 'bailleur_id' => $bad]);

        $this->assertConflit('déjà servi (1 opération', fn () => $this->service->supprimer('lignes', $this->id('AY3')));
        $this->assertConflit('déjà servi (1 opération', fn () => $this->service->supprimer('bailleurs', 'BAD'));
        self::assertFalse($this->service->desactiver('lignes', $this->id('AY3'))['actif']);
        self::assertFalse($this->service->desactiver('bailleurs', 'BAD')['actif']);
        self::assertSame(['supprime' => true], $this->service->supprimer('bailleurs', 'AFD'), 'Jamais cité : supprimé.');
    }

    public function testLesSaisiesRefusees(): void
    {
        $base = ['libelle_agent' => 'Test', 'alimentation' => 'SAISIE', 'actif' => 'non'];
        $this->assertErreur('ligne_srot', 'bloc Emprunts', fn () => $this->service->creer('lignes', ['ligne_srot' => '98'] + $base));
        $this->assertErreur('ligne_srot', 'bloc Emprunts', fn () => $this->service->creer('lignes', ['ligne_srot' => '410'] + $base));
        $this->assertErreur('code_m', 'besoin de sa ligne de calcul', fn () => $this->service->creer('lignes', ['ligne_srot' => '83', 'alimentation' => 'Calculée'] + $base));
        $this->assertErreur('code_m', 'pas calculée', fn () => $this->service->creer('lignes', ['ligne_srot' => '83', 'alimentation' => 'CALCULEE', 'code_m' => 'AAE7'] + $base));
        $this->assertErreur('code_m', 'CodeM', fn () => $this->service->creer('lignes', ['code_m' => 'ZZ9'] + $base));
        $this->assertErreur('detail_bailleur', 'ligne saisie', fn () => $this->service->creer('lignes', ['alimentation' => 'CALCULEE', 'code_m' => 'AAE4', 'detail_bailleur' => 'oui'] + $base));
        $this->assertErreur('preset_import', 'import', fn () => $this->service->creer('lignes', ['preset_import' => 'inconnu'] + $base));
        $this->assertErreur('alimentation', 'calculée ou saisie', fn () => $this->service->creer('lignes', ['alimentation' => 'Oracle'] + $base));
        $this->assertErreur('ligne_imputations', 'ligne saisie', fn () => $this->service->creer('bailleurs', ['code' => 'X', 'libelle' => 'X', 'ligne_imputations' => '64']));
        self::assertSame(8, (int) $this->connexion->fetchOne('SELECT count(*) FROM sof_appui_ligne'), 'Rien n’est écrit en cas d’erreur.');
    }

    public function testDeuxLignesActivesSurLaMemeLigneSrotSontRefusees(): void
    {
        $base = ['ligne_srot' => 'AUU', 'libelle_agent' => 'OTA bis', 'alimentation' => 'CALCULEE', 'code_m' => 'AAE4'];
        $this->assertErreur('ligne_srot', 'Une autre ligne active alimente déjà la ligne 83 · AUU', fn () => $this->service->creer('lignes', $base));
        $inactive = $this->service->creer('lignes', ['actif' => 'non'] + $base);
        $this->assertConflit('déjà la ligne 83 · AUU', fn () => $this->service->reactiver('lignes', (string) $inactive['id']));
        $this->service->desactiver('lignes', $this->id('AUU'));
        self::assertTrue($this->service->reactiver('lignes', (string) $inactive['id'])['actif']);
        self::assertNotNull($this->service->creer('lignes', ['ligne_srot' => 'Aucune', 'libelle_agent' => 'Autre information', 'alimentation' => 'SAISIE'])['id'], 'Plusieurs lignes « Aucune ».');
    }

    public function testLAncienneCorrespondanceEstReprise(): void
    {
        $comparaison = $this->service->ancienneCorrespondance();
        self::assertSame([11, 0], [$comparaison['identiques'], $comparaison['differences']], json_encode($comparaison['lignes'], JSON_UNESCAPED_UNICODE));

        $this->service->modifier('lignes', $this->id('AX'), ['code_m' => 'AAE5', 'actif' => 'non']);
        $constats = array_column($this->service->ancienneCorrespondance()['lignes'], 'constat', 'code_m');
        self::assertSame('Absente du référentiel', $constats['AAE9']);
    }

    public function testLExportDonneLesLignesDuReferentiel(): void
    {
        $fichier = $this->service->exporter('lignes', []);
        $chemin = tempnam(sys_get_temp_dir(), 'sof_test_appuis_').'.xlsx';
        file_put_contents($chemin, $fichier['contenu']);
        $rangees = \PhpOffice\PhpSpreadsheet\IOFactory::load($chemin)->getActiveSheet()->toArray();
        unlink($chemin);
        self::assertSame(['Ligne SROT', 'Code SROT', 'Libellé agent', 'Alimentation', 'Ligne de calcul', 'Remboursement', 'Détail par bailleur', 'Service', 'Import', 'Ordre', 'Statut'], $rangees[0]);
        self::assertSame(['83', 'AUU', 'OTA · émissions', 'Calculée (dépenses manuelles)', 'AAE4', 'AAE3', 'Non', 'SMC', 'titres-smc', '10', 'Actif'], $rangees[1]);
        self::assertCount(9, $rangees);
    }

    public function testLesAgentsLisentEtLeChefSeulModifie(): void
    {
        $classe = new \ReflectionClass(ReferentielAppuisEmpruntsController::class);
        self::assertSame('ROLE_AGENT_SOF', $classe->getAttributes(IsGranted::class)[0]->newInstance()->attribute);
        foreach (['creer', 'modifier', 'supprimer', 'desactiver', 'reactiver', 'ancienneCorrespondance'] as $methode) {
            self::assertSame('ROLE_CHEF_SOF', $classe->getMethod($methode)->getAttributes(IsGranted::class)[0]->newInstance()->attribute, $methode);
        }
    }

    private function id(string $codeSrot): string
    {
        return (string) $this->connexion->fetchOne('SELECT id FROM sof_appui_ligne WHERE code_srot = :c ORDER BY id LIMIT 1', ['c' => $codeSrot]);
    }

    private function executerMigration(): int
    {
        require_once \dirname(__DIR__, 3).'/migrations/Version20261223100000.php';
        $migration = new Version20261223100000($this->connexion, new NullLogger());
        $migration->up(new Schema());
        $lignes = 0;
        foreach ($migration->getSql() as $requete) {
            $lignes += (int) $this->connexion->executeStatement($requete->getStatement());
        }

        return $lignes;
    }

    private function assertErreur(string $champ, string $extrait, callable $action): void
    {
        try {
            $action();
            self::fail('Saisie acceptée à tort.');
        } catch (DonneesInvalidesException $e) {
            self::assertStringContainsString($extrait, $e->getErreurs()[$champ] ?? '(aucune erreur sur '.$champ.' : '.json_encode($e->getErreurs(), JSON_UNESCAPED_UNICODE).')');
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
}
