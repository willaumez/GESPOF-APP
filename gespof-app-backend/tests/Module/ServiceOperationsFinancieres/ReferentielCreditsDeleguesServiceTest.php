<?php

declare(strict_types=1);

namespace App\Tests\Module\ServiceOperationsFinancieres;

use App\Module\ServiceOperationsFinancieres\Enum\DomaineFlechage;
use App\Module\ServiceOperationsFinancieres\Referentiels\Controller\ReferentielCreditsDeleguesController;
use App\Module\ServiceOperationsFinancieres\Referentiels\Parametrable\Service\ReferentielLecteur;
use App\Module\ServiceOperationsFinancieres\Referentiels\Repository\ReferentielCreditsDeleguesRepository;
use App\Module\ServiceOperationsFinancieres\Referentiels\Service\FlechageDeterministeService;
use App\Module\ServiceOperationsFinancieres\Referentiels\Service\ReferentielCreditsDeleguesService;
use App\Module\ServiceOperationsFinancieres\Referentiels\Service\RegleFlechageVueLecteur;
use App\Module\ServiceOperationsFinancieres\Referentiels\Support\TableCreditsDeleguesCalcul;
use App\Shared\Exception\DonneesInvalidesException;
use Doctrine\DBAL\Connection;
use Doctrine\DBAL\Schema\Schema;
use Doctrine\ORM\EntityManagerInterface;
use DoctrineMigrations\Version20261224120000;
use Psr\Log\NullLogger;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Security\Http\Attribute\IsGranted;

/**
 * Référentiel « Crédits délégués » sur le contenu de la migration, dans une transaction annulée :
 * exercice par le préfixe AD et par exception, ligne SROT selon la disponibilité, contrôles, moteur
 * de fléchage branché sur le référentiel.
 */
final class ReferentielCreditsDeleguesServiceTest extends KernelTestCase
{
    private Connection $connexion;
    private ReferentielCreditsDeleguesService $service;

    protected static function getKernelClass(): string
    {
        return \App\Kernel::class;
    }

    protected function setUp(): void
    {
        self::bootKernel();
        $this->connexion = self::getContainer()->get(EntityManagerInterface::class)->getConnection();
        $this->connexion->beginTransaction();
        $this->connexion->executeStatement('DELETE FROM sof_cdel_exception');
        $this->connexion->executeStatement('DELETE FROM sof_cdel_regle_ligne');
        $this->executerMigration();
        $this->service = self::getContainer()->get(ReferentielCreditsDeleguesService::class);
        self::getContainer()->get(ReferentielLecteur::class)->viderCache();
        self::getContainer()->get(FlechageDeterministeService::class)->reset();
    }

    protected function tearDown(): void
    {
        if ($this->connexion->isTransactionActive()) {
            $this->connexion->rollBack();
        }
        parent::tearDown();
    }

    public function testLaMigrationRejoueeGardeLeMemeContenu(): void
    {
        self::assertSame(0, $this->executerMigration(), 'Rejouée : rien n’est créé.');
        $ref = $this->service->obtenir(null);
        self::assertSame(
            [['COURANT', 'AI', ['N', 'B'], 'Opération d’ordre'], ['ARRIERE', 'D1', ['N', 'B'], 'Opération d’ordre']],
            array_map(static fn (array $l): array => [$l['exercice']['code'], $l['code_srot'], $l['disponibilites'], $l['motif_hors']], $ref['lignes']),
        );
        self::assertSame([], $ref['exceptions']);
        self::assertSame(['ARRIERE', 10], [$ref['ad_non_conforme']['exercice_propose']['code'], $ref['ad_non_conforme']['chiffres']]);
        // Grille du référentiel « Avances au budget », en mode crédit délégué : grandes natures 66 et 00 → titre 2.
        self::assertContains(['grandes_natures' => '66', 'titre' => '2', 'libelle' => $this->libelleTitre($ref, '2')], $ref['titres']);
        self::assertContains(['grandes_natures' => '00', 'titre' => '2', 'libelle' => $this->libelleTitre($ref, '2')], $ref['titres']);
    }

    public function testExerciceParLePrefixeEtLigneSrot(): void
    {
        $lignes = self::getContainer()->get(ReferentielCreditsDeleguesRepository::class)->lignes();
        self::assertSame(['exercice' => 'COURANT', 'source' => 'PREFIXE'], TableCreditsDeleguesCalcul::exercice('2527000027', 25, []));
        self::assertSame(['exercice' => 'ARRIERE', 'source' => 'PREFIXE'], TableCreditsDeleguesCalcul::exercice('2421001041', 25, []));
        self::assertSame(['exercice' => 'ARRIERE', 'source' => 'NON_CONFORME'], TableCreditsDeleguesCalcul::exercice('323000754', 25, []));
        self::assertSame(['code_srot' => 'AI', 'motif' => null], TableCreditsDeleguesCalcul::ligneSrot('COURANT', 'N', $lignes));
        self::assertSame(['code_srot' => null, 'motif' => 'Opération d’ordre'], TableCreditsDeleguesCalcul::ligneSrot('ARRIERE', 'R', $lignes));

        // Par le moteur de fléchage, avec le titre de TITRE_AB.
        self::assertSame(['AI', 'courant', 2], $this->flecher('2527000027', 'N'));
        self::assertSame(['D1', 'arriéré', 2], $this->flecher('2421001041', 'B'));
        self::assertSame(['D1', 'arriéré', 2], $this->flecher('323000754', 'B'));
        self::assertSame(['NONE', 'arriéré', 2], $this->flecher('2421001041', 'R'));
    }

    public function testUneExceptionForceLExercice(): void
    {
        $creee = $this->service->creerException(['numero_ad' => '2421001041', 'exercice' => 'COURANT', 'motif' => 'AD de 2024 reconduit sur 2025']);
        self::assertSame(['2421001041', 'COURANT', true], [$creee['numero_ad'], $creee['exercice']['code'], $creee['conforme']]);
        self::assertSame(['AI', 'courant', 2], $this->flecher('2421001041', 'N'));
        self::assertSame(['exercice' => 'COURANT', 'source' => 'EXCEPTION'], TableCreditsDeleguesCalcul::exercice('2421001041', 25, ['2421001041' => 'COURANT']));

        $this->assertErreur('numero_ad', 'déjà une exception', fn () => $this->service->creerException(['numero_ad' => '2421001041', 'exercice' => 'ARRIERE', 'motif' => 'x']));
        $this->assertErreur('motif', 'obligatoire', fn () => $this->service->creerException(['numero_ad' => '2421001042', 'exercice' => 'ARRIERE', 'motif' => '']));
        $this->assertErreur('numero_ad', 'en chiffres', fn () => $this->service->creerException(['numero_ad' => '24-21', 'exercice' => 'ARRIERE', 'motif' => 'x']));

        $this->service->modifierException($creee['id'], ['exercice' => 'ARRIERE']);
        self::assertSame(['D1', 'arriéré', 2], $this->flecher('2421001041', 'N'));
        self::assertSame(['supprime' => true], $this->service->supprimerException($creee['id']));
        self::assertSame(3, (int) $this->connexion->fetchOne("SELECT count(*) FROM sof_journal_audit WHERE objet_type = 'referentiel_credits_delegues_exception' AND objet_id = :id", ['id' => (string) $creee['id']]));
    }

    public function testLesLignesSrotEtLesDisponibilites(): void
    {
        $this->assertErreur('code_srot', 'n’est pas une ligne SROT', fn () => $this->service->modifierLigne('COURANT', ['code_srot' => 'ZZ9']));
        $this->assertErreur('disponibilites', 'inconnue', fn () => $this->service->modifierLigne('COURANT', ['disponibilites' => ['X']]));
        $this->assertErreur('motif_hors', 'obligatoire', fn () => $this->service->modifierLigne('COURANT', ['motif_hors' => '']));

        // R retenu pour les arriérés : le règlement R arriéré va en D1.
        $ligne = $this->service->modifierLigne('ARRIERE', ['disponibilites' => ['R', 'N', 'B']]);
        self::assertSame(['N', 'B', 'R'], $ligne['disponibilites']);
        self::assertSame(['D1', 'arriéré', 2], $this->flecher('2421001041', 'R'));
        self::assertSame(['NONE', 'courant', 2], $this->flecher('2527000027', 'R'));
    }

    public function testLaPageReglesDeFlechageMontreLesReglesDuReferentiel(): void
    {
        $regles = self::getContainer()->get(RegleFlechageVueLecteur::class)->reglesAffichees('CDEL_CODE', new \DateTimeImmutable('2025-06-30'), false, 'D');
        self::assertSame(['AI', 'D1'], array_values(array_filter(array_column($regles, 'code'))));
    }

    public function testLesReglagesSontReservesAuChefSof(): void
    {
        $classe = new \ReflectionClass(ReferentielCreditsDeleguesController::class);
        self::assertSame('ROLE_AGENT_SOF', $classe->getAttributes(IsGranted::class)[0]->newInstance()->attribute);
        foreach (['creerException', 'modifierException', 'supprimerException', 'modifierLigne'] as $methode) {
            self::assertSame('ROLE_CHEF_SOF', $classe->getMethod($methode)->getAttributes(IsGranted::class)[0]->newInstance()->attribute, $methode);
        }
    }

    /**
     * @return array{0: string, 1: string, 2: ?int} code, exercice, titre
     */
    private function flecher(string $ad, string $disponibilite): array
    {
        $res = self::getContainer()->get(FlechageDeterministeService::class)->flecher(DomaineFlechage::CREDIT_DELEGUE, [
            'c_ref1' => $ad, 'c_ref2' => '0049  Nat:661909', 'c_nop' => $disponibilite, 'prefixe_ad' => 25,
        ], new \DateTimeImmutable('2025-03-31'));

        return [$res['code'], $res['meta']['type_exercice'], $res['titre']];
    }

    /**
     * @param array<string, mixed> $ref
     */
    private function libelleTitre(array $ref, string $titre): string
    {
        foreach ($ref['titres'] as $t) {
            if ($t['titre'] === $titre) {
                return $t['libelle'];
            }
        }

        return '';
    }

    private function executerMigration(): int
    {
        require_once \dirname(__DIR__, 3).'/migrations/Version20261224120000.php';
        $migration = new Version20261224120000($this->connexion, new NullLogger());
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
