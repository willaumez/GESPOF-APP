<?php

declare(strict_types=1);

namespace App\Tests\Module\ServiceOperationsFinancieres;

use App\Module\ServiceOperationsFinancieres\Enum\DomaineFlechage;
use App\Module\ServiceOperationsFinancieres\Enum\VarianteRegle;
use App\Module\ServiceOperationsFinancieres\Referentiels\Controller\ReferentielReglementsController;
use App\Module\ServiceOperationsFinancieres\Referentiels\Parametrable\Service\ReferentielLecteur;
use App\Module\ServiceOperationsFinancieres\Referentiels\Parametrable\Support\LecteurCsvParametrable;
use App\Module\ServiceOperationsFinancieres\Referentiels\Service\FlechageDeterministeService;
use App\Module\ServiceOperationsFinancieres\Referentiels\Service\RegleFlechageVueLecteur;
use App\Module\ServiceOperationsFinancieres\Referentiels\Service\ReferentielReglementsService;
use App\Module\ServiceOperationsFinancieres\Referentiels\Service\TableReglementsSource;
use App\Shared\Exception\DonneesInvalidesException;
use Doctrine\DBAL\Connection;
use Doctrine\DBAL\Schema\Schema;
use Doctrine\ORM\EntityManagerInterface;
use DoctrineMigrations\Version20261224100000;
use Psr\Log\NullLogger;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Security\Http\Attribute\IsGranted;

/**
 * Référentiel « Règlements sur ordonnances » sur le contenu de la migration, dans une transaction
 * annulée : CRUD, contrôles, ordre des règles, ligne V, et avances au budget (natures ≥ 100) qui
 * lisent les mêmes règles avec le même résultat qu'avec la table paramétrable REGLEMENTS.
 */
final class ReferentielReglementsServiceTest extends KernelTestCase
{
    private Connection $connexion;
    private ReferentielReglementsService $service;
    private FlechageDeterministeService $flechage;

    protected static function getKernelClass(): string
    {
        return \App\Kernel::class;
    }

    protected function setUp(): void
    {
        self::bootKernel();
        $this->connexion = self::getContainer()->get(EntityManagerInterface::class)->getConnection();
        $this->connexion->beginTransaction();
        $this->connexion->executeStatement('DELETE FROM sof_reglement_regle');
        $this->executerMigration();
        $this->service = self::getContainer()->get(ReferentielReglementsService::class);
        $this->flechage = self::getContainer()->get(FlechageDeterministeService::class);
        self::getContainer()->get(ReferentielLecteur::class)->viderCache();
        $this->flechage->reset();
    }

    protected function tearDown(): void
    {
        if ($this->connexion->isTransactionActive()) {
            $this->connexion->rollBack();
        }
        parent::tearDown();
    }

    public function testLaMigrationRejoueeDonneTrenteEtUneRegles(): void
    {
        self::assertSame(0, $this->executerMigration(), 'Rejouée : rien n’est créé.');
        $regles = $this->service->obtenir()['regles'];
        self::assertCount(31, $regles);
        self::assertSame(30, count(array_filter($regles, static fn (array $r): bool => $r['actif'])));
        $v = $this->regle(340);
        self::assertSame(['V', false, ['6051', '6052', '6053']], [$v['code_srot'], $v['actif'], $v['natures']]);
        self::assertSame('Exercice antérieur, titre 2, nature commençant par 661 → A · SOLDE PERM.', $this->regle(120)['phrase']);
        self::assertSame(['Agence comptable', ['REG', 'TPG']], [$this->regle(10)['motif_hors'], $this->regle(10)['categorie_autre_que']]);
        self::assertCount(20, $this->service->obtenir()['doublons']['colonnes']);
    }

    public function testLOrdreCompte661901EnTitre2AnterieurDonneB(): void
    {
        $res = $this->tester('ANT', '2', '661901');
        self::assertSame(['RETENU', 'B', 110], [$res['statut'], $res['code'], $res['regle']['ordre']]);
        self::assertSame(['RETENU', 'A', 120], $this->resume($this->tester('ANT', '2', '661201')));

        // Placée après la règle 120, la règle des natures B ne s'applique plus.
        $this->service->modifier($this->regle(110)['id'], ['ordre' => 125]);
        self::assertSame(['RETENU', 'A', 120], $this->resume($this->tester('ANT', '2', '661901')));
    }

    public function testLaRegleVInactiveLaisse605101EnZActiveEnV(): void
    {
        self::assertSame(['RETENU', 'Z', 370], $this->resume($this->tester('COURANT', '3', '605101')));
        $this->service->modifier($this->regle(340)['id'], ['actif' => true]);
        self::assertSame(['RETENU', 'V', 340], $this->resume($this->tester('COURANT', '3', '605101')));
        self::assertSame(['RETENU', 'Z', 370], $this->resume($this->tester('COURANT', '3', '605401')));
    }

    public function testHorsSrotEtAClasser(): void
    {
        self::assertSame(['HORS_SROT', null, 330], $this->resume($this->tester('COURANT', '2', '661201')));
        self::assertSame(['RETENU', 'O', 310], $this->resume($this->tester('COURANT', '2', '663101')));
        self::assertSame(['HORS_SROT', null, 10], $this->resume($this->tester('ANT', '3', '606301', 'AGC')));
        self::assertSame(['HORS_SROT', null, 20], $this->resume($this->tester('ANT', '3', '606301', 'REG', '710')));
        self::assertSame(['HORS_SROT', null, 900], $this->resume($this->tester('COURANT', '8', '606301')));
        self::assertSame('Titre inconnu', $this->tester('COURANT', '8', '606301')['motif']);

        $vide = $this->tester('COURANT', '3', '');
        self::assertSame(['A_CLASSER', null], [$vide['statut'], $vide['regle']]);
        self::assertStringContainsString('Nature absente', (string) $vide['motif']);
        self::assertSame('A_CLASSER', $this->tester('COURANT', '', '606301')['statut']);
    }

    public function testLeCycleDUneRegle(): void
    {
        $creee = $this->service->creer([
            'ordre' => 345, 'exercice' => 'COURANT', 'titre' => '3', 'nature_condition' => 'COMMENCE',
            'natures' => '6061, 606201', 'code_srot' => 'V', 'note' => 'Essai',
        ]);
        self::assertSame(['COMMENCE', ['6061', '606201'], 'V', true], [$creee['nature_condition']['code'], $creee['natures'], $creee['code_srot'], $creee['actif']]);
        self::assertSame(['RETENU', 'V', 345], $this->resume($this->tester('COURANT', '3', '606105')));
        self::assertSame(['RETENU', 'V', 345], $this->resume($this->tester('COURANT', '3', '606201')));
        self::assertSame(['RETENU', 'Z', 370], $this->resume($this->tester('COURANT', '3', '606202')));

        $hors = $this->service->modifier($creee['id'], ['code_srot' => '', 'motif_hors' => 'Essai hors SROT']);
        self::assertSame([null, 'Essai hors SROT'], [$hors['code_srot'], $hors['motif_hors']]);
        self::assertSame(['HORS_SROT', null, 345], $this->resume($this->tester('COURANT', '3', '606105')));

        self::assertSame(['supprime' => true], $this->service->supprimer($creee['id']));
        self::assertCount(31, $this->service->obtenir()['regles']);
        self::assertSame(['RETENU', 'Z', 370], $this->resume($this->tester('COURANT', '3', '606105')));
        self::assertSame(3, (int) $this->connexion->fetchOne("SELECT count(*) FROM sof_journal_audit WHERE objet_type = 'referentiel_reglements_ordonnances' AND objet_id = :id", ['id' => (string) $creee['id']]));
    }

    public function testLesControlesALEnregistrement(): void
    {
        $base = ['ordre' => 346, 'exercice' => 'COURANT', 'titre' => '3', 'nature_condition' => 'COMMENCE', 'natures' => '6061'];
        $this->assertErreur('code_srot', 'n’est pas une ligne SROT', fn () => $this->service->creer($base + ['code_srot' => 'ZZ9']));
        $this->assertErreur('code_srot', 'n’est pas une ligne SROT', fn () => $this->service->creer($base + ['code_srot' => 'AK']));
        $this->assertErreur('motif_hors', 'besoin de son motif', fn () => $this->service->creer($base + ['code_srot' => '']));
        $this->assertErreur('ordre', 'existe déjà', fn () => $this->service->creer(['ordre' => 370] + $base + ['code_srot' => 'Z']));
        $this->assertErreur('ordre', 'a déjà ces conditions', fn () => $this->service->creer(['ordre' => 347, 'exercice' => 'COURANT', 'titre' => '3', 'nature_condition' => 'COMMENCE', 'natures' => '612', 'code_srot' => 'Z']));
        $this->assertErreur('natures', 'en chiffres', fn () => $this->service->creer(['natures' => '66A'] + $base + ['code_srot' => 'Z']));
        $this->assertErreur('natures', 'au moins une nature', fn () => $this->service->creer(['natures' => ''] + $base + ['code_srot' => 'Z']));
        self::assertCount(31, $this->service->obtenir()['regles']);
    }

    /**
     * Les avances au budget classent leurs natures ≥ 100 par la table REGLEMENTS (CATEG REG, MDR 0) :
     * la table du référentiel donne le même code que la table paramétrable publiée (variante COMPAT),
     * sur toutes les natures, titres et exercices des cas du classeur 2025.
     */
    public function testLesAvancesDonnentLeMemeCodeQuAvant(): void
    {
        $lecteur = self::getContainer()->get(ReferentielLecteur::class);
        $date = new \DateTimeImmutable('2025-06-30');
        $version = $lecteur->versionEnVigueur('REGLEMENTS', $date);
        self::assertNotNull($version);
        $ancienne = $lecteur->compiler($version);
        $nouvelle = self::getContainer()->get(TableReglementsSource::class)->compiler();

        // Natures limites de chaque règle, en plus de celles des cas du classeur.
        $natures = array_fill_keys(['605101', '605201', '605301', '605401', '611101', '612101', '631104', '645101', '645401', '646101', '648101', '661103', '661107', '661201', '661901', '663101', '664905', '669101', '669201'], true);
        foreach (LecteurCsvParametrable::depuisRacineProjet()->casTest('REGLEMENTS') as $cas) {
            $nat = (string) ($cas['entrees']['NAT'] ?? '');
            if ($nat !== '' && (int) $nat >= 100) {
                $natures[$nat] = true;
            }
        }
        self::assertGreaterThan(150, count($natures));
        $compares = 0;
        foreach (array_keys($natures) as $nat) {
            foreach (['ANT', 'EX'] as $exercice) {
                foreach (['1', '2', '3', '4', '5', '6', '7'] as $titre) {
                    $entrees = ['CATEG' => 'REG', 'TYPE' => $exercice, 'TITRE' => $titre, 'NAT' => (string) $nat, 'MDR' => 0];
                    self::assertSame(
                        $ancienne->appliquer($entrees, VarianteRegle::COMPAT)->sorties['CODE'] ?? '',
                        $nouvelle->appliquer($entrees, VarianteRegle::COMPAT)->sorties['CODE'] ?? '',
                        sprintf('%s titre %s nature %s', $exercice, $titre, $nat),
                    );
                    ++$compares;
                }
            }
        }
        self::assertGreaterThan(2000, $compares);

        // Et par le moteur : une avance de nature 631104, titre 4 courant, donne AB.
        $res = $this->flechage->flecherAvec([], [], DomaineFlechage::REGLEMENT, ['categorie' => 'REG', 'type' => 'EX', 'titre' => 4, 'nature' => 631104, 'mdr' => 0], $date);
        self::assertSame('AB', $res['code']);
    }

    public function testLaPageReglesDeFlechageMontreLesReglesActivesDuReferentiel(): void
    {
        $regles = self::getContainer()->get(RegleFlechageVueLecteur::class)->reglesAffichees('REGLEMENTS', new \DateTimeImmutable('2025-06-30'), false, 'D');
        self::assertCount(30, $regles, 'La règle V inactive n\'est pas montrée.');
        $parOrdre = array_column($regles, null, 'priorite');
        self::assertSame(['A', false, 'anterieur'], [$parOrdre[120]['code'], $parOrdre[120]['exclusion'], $parOrdre[120]['segment']]);
        self::assertSame(['', true, 'Agence comptable'], [$parOrdre[10]['code'], $parOrdre[10]['exclusion'], $parOrdre[10]['note']]);
        self::assertStringContainsString('nature commençant par 661', $parOrdre[120]['phrase']);
        self::assertArrayNotHasKey(340, $parOrdre);
    }

    public function testLesReglagesSontReservesAuChefSof(): void
    {
        $classe = new \ReflectionClass(ReferentielReglementsController::class);
        self::assertSame('ROLE_AGENT_SOF', $classe->getAttributes(IsGranted::class)[0]->newInstance()->attribute);
        foreach (['creer', 'modifier', 'supprimer'] as $methode) {
            self::assertSame('ROLE_CHEF_SOF', $classe->getMethod($methode)->getAttributes(IsGranted::class)[0]->newInstance()->attribute, $methode);
        }
        self::assertSame([], $classe->getMethod('tester')->getAttributes(IsGranted::class));
    }

    /**
     * @return array<string, mixed>
     */
    private function tester(string $exercice, string $titre, string $nature, string $categorie = 'REG', string $mode = '101'): array
    {
        return $this->service->tester(['exercice' => $exercice, 'titre' => $titre, 'nature' => $nature, 'categorie' => $categorie, 'mode' => $mode]);
    }

    /**
     * @param array<string, mixed> $res
     *
     * @return array{0: string, 1: ?string, 2: ?int}
     */
    private function resume(array $res): array
    {
        return [$res['statut'], $res['code'], $res['regle']['ordre'] ?? null];
    }

    /**
     * @return array<string, mixed>
     */
    private function regle(int $ordre): array
    {
        foreach ($this->service->obtenir()['regles'] as $r) {
            if ($r['ordre'] === $ordre) {
                return $r;
            }
        }
        self::fail('Règle '.$ordre.' absente.');
    }

    private function executerMigration(): int
    {
        require_once \dirname(__DIR__, 3).'/migrations/Version20261224100000.php';
        $migration = new Version20261224100000($this->connexion, new NullLogger());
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
            self::fail('Refus attendu sur '.$champ.'.');
        } catch (DonneesInvalidesException $e) {
            self::assertArrayHasKey($champ, $e->getErreurs(), $e->getMessage());
            self::assertStringContainsString($extrait, $e->getErreurs()[$champ]);
        }
    }
}
