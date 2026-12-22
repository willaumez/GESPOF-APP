<?php

declare(strict_types=1);

namespace App\Tests\Module\ServiceOperationsFinancieres;

use App\Module\ServiceOperationsFinancieres\Enum\DomaineFlechage;
use App\Module\ServiceOperationsFinancieres\Referentiels\Controller\ReferentielCorrespondantsController;
use App\Module\ServiceOperationsFinancieres\Referentiels\Service\FlechageDeterministeService;
use App\Module\ServiceOperationsFinancieres\Referentiels\Service\ReferentielCorrespondantsService;
use App\Shared\Exception\ConflitMetierException;
use App\Shared\Exception\DonneesInvalidesException;
use Doctrine\DBAL\Connection;
use Doctrine\DBAL\Schema\Schema;
use Doctrine\ORM\EntityManagerInterface;
use DoctrineMigrations\Version20261221150000;
use Psr\Log\NullLogger;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Security\Http\Attribute\IsGranted;

/**
 * Référentiel des correspondants : migration, saisie des trois onglets, lignes SROT effectives,
 * fléchage par sens (données construites dans une transaction annulée).
 */
final class ReferentielCorrespondantsServiceTest extends KernelTestCase
{
    private EntityManagerInterface $em;
    private Connection $connexion;
    private ReferentielCorrespondantsService $service;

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
        foreach (['racine', 'compte', 'categorie'] as $table) {
            $this->connexion->executeStatement('DELETE FROM sof_correspondant_'.$table);
        }
        $this->executerMigration();
        $this->service = self::getContainer()->get(ReferentielCorrespondantsService::class);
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
        $attendus = ['categorie' => 37, 'compte' => 469, 'racine' => 10];
        self::assertSame($attendus, $this->comptages());
        self::assertSame(0, $this->executerMigration(), 'rejouée, la migration ne crée ni ne modifie rien');
        self::assertSame($attendus, $this->comptages());
    }

    public function testLeCompteLEmporteSurSaCategorieEtLesDeuxSensSontIndependants(): void
    {
        foreach (['4663-278' => 'AS', '4663-273' => 'AT', '4444-310' => 'AU'] as $compte => $depenses) {
            $c = $this->service->detail('comptes', $compte);
            self::assertSame('Fonds Communs', $c['categorie']['libelle']);
            self::assertSame($depenses, $c['depenses']['code'], $compte);
            self::assertSame($compte !== '4444-310', $c['depenses']['exception'], $compte);
            self::assertSame('AAE', $c['recettes']['code'], $compte);
            self::assertFalse($c['recettes']['exception'], $compte);
            self::assertSame($depenses, $this->flecher('D', $compte)['code']);
            self::assertSame('AAE', $this->flecher('R', $compte)['code']);
        }
        $filtres = $this->service->lister('comptes', ['depenses' => 'AT', 'exception' => 'oui', 'par_page' => 50]);
        self::assertSame(8, $filtres['total'], '4663-270 à 4663-277');
    }

    public function testUneRacineRattacheSesSousComptesEtLeCompteExactLEmporte(): void
    {
        $f = $this->flecher('D', '4742-101');
        self::assertSame('NONE', $f['code']);
        self::assertSame(FlechageDeterministeService::MOTIF_HORS_SROT, $f['motif']);
        self::assertSame('Comptés dans Dépenses › Crédits délégués', $f['meta']['motif_regle']);

        $this->service->creer('comptes', ['compte' => '4742-101', 'categorie' => 'Cautions']);
        self::assertSame('AP', $this->flecher('D', '4742-101')['code']);
        self::assertSame('NONE', $this->flecher('D', '4742-102')['code'], 'Les autres restent sous la racine.');
    }

    public function testDeuxRacinesQuiSeRecouvrentSontRefusees(): void
    {
        $this->assertErreur('inclut_sous_comptes', 'en recouvrir une autre : 4742-', fn () => $this->service->creer(
            'comptes',
            ['compte' => '4742-10', 'inclut_sous_comptes' => 'oui', 'categorie' => 'Cautions'],
        ));
        $this->assertErreur('inclut_sous_comptes', 'inclut toujours', fn () => $this->service->creer(
            'comptes',
            ['compte' => '4999-', 'inclut_sous_comptes' => 'non', 'categorie' => 'Cautions'],
        ));
        self::assertTrue($this->service->creer('comptes', ['compte' => '4999-', 'categorie' => 'Cautions'])['inclut_sous_comptes']);
    }

    public function testLaCategorieSeCompareParLibelleExact(): void
    {
        self::assertSame('AL', $this->flecher('D', '', 'Assurance Maladie CNAMGS')['code']);
        foreach (['CNAMGS', 'assurance maladie cnamgs', 'Excedents'] as $libelle) {
            $f = $this->flecher('D', '', $libelle);
            self::assertSame('NONE', $f['code'], $libelle);
            self::assertSame(FlechageDeterministeService::MOTIF_CATEGORIE_INCONNUE, $f['motif'], $libelle);
        }
        $this->assertErreur('categorie', 'libellé exact', fn () => $this->service->creer('comptes', ['compte' => '4999-001', 'categorie' => 'CNAMGS']));
    }

    public function testUneCategorieHorsSrotExigeUnMotifEtUneLigneInconnueEstRefusee(): void
    {
        $base = ['categorie' => 'Essai', 'ligne_recettes' => 'AAF', 'ligne_depenses' => 'Hors SROT'];
        $this->assertErreur('motif_depenses', 'motif est obligatoire', fn () => $this->service->creer('categories', $base));
        $this->assertErreur('ligne_recettes', 'Nomenclature SROT recettes', fn () => $this->service->creer('categories', ['ligne_recettes' => 'ZZZ'] + $base));
        // AJ est une ligne de dépenses : refusée en recettes.
        $this->assertErreur('ligne_recettes', 'Nomenclature SROT recettes', fn () => $this->service->creer('categories', ['ligne_recettes' => 'AJ'] + $base));
        $this->assertErreur('ligne_recettes', 'Choisissez', fn () => $this->service->creer('categories', ['ligne_recettes' => ''] + $base));

        $c = $this->service->creer('categories', $base + ['motif_depenses' => 'Suivie ailleurs']);
        self::assertSame(['code' => 'AAF', 'libelle' => 'Fonds divers', 'motif' => null, 'exception' => false], $c['recettes']);
        self::assertSame(['code' => null, 'libelle' => 'Hors SROT', 'motif' => 'Suivie ailleurs', 'exception' => false], $c['depenses']);
        self::assertSame(38, $c['ordre']);

        // Une ligne choisie efface le motif.
        $c = $this->service->modifier('categories', (string) $c['id'], ['ligne_depenses' => 'AV · Fonds divers']);
        self::assertSame('AV', $c['depenses']['code']);
        self::assertNull($c['depenses']['motif']);
        self::assertSame(['supprime' => true], $this->service->supprimer('categories', (string) $c['id']));
    }

    public function testUneCategorieUtiliseeNeSeSupprimePasMaisSeDesactive(): void
    {
        $id = (string) $this->connexion->fetchOne("SELECT id FROM sof_correspondant_categorie WHERE libelle = 'Cautions'");
        try {
            $this->service->supprimer('categories', $id);
            self::fail('Suppression acceptée');
        } catch (ConflitMetierException $e) {
            self::assertStringContainsString('4 comptes, 1 racine surveillée', $e->getMessage());
        }
        self::assertFalse($this->service->desactiver('categories', $id)['actif']);
        self::assertSame(FlechageDeterministeService::MOTIF_CATEGORIE_INCONNUE, $this->flecher('D', '', 'Cautions')['motif']);
        self::assertTrue($this->service->reactiver('categories', $id)['actif']);
        self::assertSame('AP', $this->flecher('D', '', 'Cautions')['code']);
        self::assertGreaterThan(0, (int) $this->connexion->fetchOne("SELECT count(*) FROM sof_journal_audit WHERE objet_type = 'referentiel_correspondants_categories' AND action = 'DESACTIVER'"));
    }

    public function testUnCompteHorsSrotExigeUnMotif(): void
    {
        $this->assertErreur('motif_hors_srot', 'motif est obligatoire', fn () => $this->service->modifier('comptes', '4663-218', ['ligne_recettes' => 'HORS_SROT']));
        $c = $this->service->modifier('comptes', '4663-218', ['ligne_recettes' => 'HORS_SROT', 'motif_hors_srot' => 'Compté dans les douanes']);
        self::assertNull($c['recettes']['code']);
        self::assertTrue($c['recettes']['exception']);
        self::assertSame('Compté dans les douanes', $c['recettes']['motif']);
        self::assertSame('AU', $c['depenses']['code'], 'Seul le sens choisi change.');
        self::assertSame('Compté dans les douanes', $this->flecher('R', '4663-218')['meta']['motif_regle']);

        $c = $this->service->modifier('comptes', '4663-218', ['ligne_recettes' => '']);
        self::assertSame('AAE', $c['recettes']['code']);
        self::assertNull($c['motif_hors_srot']);
        $this->assertErreur('compte', 'ne se modifie pas', fn () => $this->service->modifier('comptes', '4663-218', ['compte' => '4663-219']));
    }

    public function testAussiSuiviDansNommeLesAutresReferentiels(): void
    {
        $this->connexion->executeStatement("DELETE FROM sof_compte_extraction WHERE famille IN ('DOUANE', 'AVANCES', 'CREDITS_DELEGUES')");
        foreach ([['DOUANE', '4663-218'], ['AVANCES', '4701-5%'], ['CREDITS_DELEGUES', '4742-%']] as [$famille, $compte]) {
            $this->connexion->executeStatement(
                "INSERT INTO sof_compte_extraction (famille, compte, libelle, bancaire_seulement, actif, ordre, cree_le) VALUES (:f, :c, 'Essai', false, true, 0, NOW())",
                ['f' => $famille, 'c' => $compte],
            );
        }
        self::assertSame(['Recettes douanes'], $this->service->detail('comptes', '4663-218')['suivi_ailleurs']);
        self::assertSame(['Avances au budget'], $this->service->detail('comptes', '4701-524')['suivi_ailleurs']);
        self::assertSame(['Crédits délégués'], $this->service->detail('comptes', '4742-')['suivi_ailleurs']);
        self::assertSame([], $this->service->detail('comptes', '4663-278')['suivi_ailleurs']);
    }

    public function testLesRacinesSurveillees(): void
    {
        self::assertNull($this->service->detail('racines', '4663')['categorie']);
        self::assertSame('Agences Comptables', $this->service->detail('racines', '4443')['categorie']['libelle']);
        self::assertSame(122, $this->service->detail('racines', '4443')['nb_comptes']);
        $this->assertErreur('racine', '4 chiffres', fn () => $this->service->creer('racines', ['racine' => '44-']));
        self::assertSame('Cautions', $this->service->creer('racines', ['racine' => '4999', 'categorie' => 'Cautions'])['categorie']['libelle']);
        self::assertSame(['supprime' => true], $this->service->supprimer('racines', '4999'));
    }

    public function testImporterUnFichierExporteNeChangeRienEtUneLigneFausseEstIgnoree(): void
    {
        $avant = $this->service->lister('comptes', ['q' => '4663-27', 'par_page' => 100])['items'];
        $lignes = array_map(static fn (array $c): array => [
            'compte' => $c['compte'], 'libelle' => $c['libelle'], 'categorie' => $c['categorie']['libelle'],
            'ligne_depenses_particuliere' => (string) $c['ligne_depenses_particuliere'], 'inclut_les_sous_comptes' => 'Non', 'statut' => 'Actif',
        ], $avant);
        $lignes[] = ['compte' => '46-1', 'categorie' => 'Cautions'];

        self::assertSame([0, 9, 1], $this->bilan($this->service->apercuImport('comptes', $lignes)));
        $resultat = $this->service->importer('comptes', $lignes);
        self::assertSame([0, 9, 1], $this->bilan($resultat));
        self::assertSame(11, $resultat['erreurs'][0]['ligne']);
        self::assertSame($avant, $this->service->lister('comptes', ['q' => '4663-27', 'par_page' => 100])['items']);
        self::assertStringStartsWith('PK', $this->service->exporter('categories', [])['contenu']);
    }

    public function testLesAgentsLisentEtLeChefSeulModifie(): void
    {
        $classe = new \ReflectionClass(ReferentielCorrespondantsController::class);
        self::assertSame('ROLE_AGENT_SOF', $classe->getAttributes(IsGranted::class)[0]->newInstance()->attribute);
        foreach (['creer', 'modifier', 'supprimer', 'desactiver', 'reactiver', 'apercuImport', 'importer', 'libelleOracle'] as $methode) {
            self::assertSame('ROLE_CHEF_SOF', $classe->getMethod($methode)->getAttributes(IsGranted::class)[0]->newInstance()->attribute, $methode);
        }
        foreach (['lister', 'detail', 'exporter', 'options'] as $methode) {
            self::assertSame([], $classe->getMethod($methode)->getAttributes(IsGranted::class), $methode);
        }
    }

    /**
     * @return array{code: string, motif: ?string, titre: ?int, meta: array<string, mixed>}
     */
    private function flecher(string $sens, string $compte, ?string $categorie = null): array
    {
        return self::getContainer()->get(FlechageDeterministeService::class)->flecher(
            $sens === 'R' ? DomaineFlechage::CORRESP_RECETTE : DomaineFlechage::CORRESP_DEPENSE,
            ['compte' => $compte, 'categorie' => $categorie],
            new \DateTimeImmutable('2023-01-31'),
        );
    }

    private function assertErreur(string $champ, string $message, callable $action): void
    {
        try {
            $action();
            self::fail(sprintf('Saisie acceptée : %s attendu.', $message));
        } catch (DonneesInvalidesException $e) {
            self::assertStringContainsString($message, $e->getErreurs()[$champ] ?? '', json_encode($e->getErreurs(), JSON_UNESCAPED_UNICODE) ?: '');
        }
    }

    /**
     * @param array<string, mixed> $r
     *
     * @return list<int>
     */
    private function bilan(array $r): array
    {
        return [$r['crees'], $r['modifies'], $r['ignores']];
    }

    /**
     * @return array<string, int>
     */
    private function comptages(): array
    {
        $out = [];
        foreach (['categorie', 'compte', 'racine'] as $table) {
            $out[$table] = (int) $this->connexion->fetchOne('SELECT count(*) FROM sof_correspondant_'.$table);
        }

        return $out;
    }

    /** Lignes créées ou modifiées. */
    private function executerMigration(): int
    {
        require_once \dirname(__DIR__, 3).'/migrations/Version20261221150000.php';
        $migration = new Version20261221150000($this->connexion, new NullLogger());
        $migration->up(new Schema());
        $lignes = 0;
        foreach ($migration->getSql() as $requete) {
            $lignes += (int) $this->connexion->executeStatement($requete->getStatement());
        }

        return $lignes;
    }
}
