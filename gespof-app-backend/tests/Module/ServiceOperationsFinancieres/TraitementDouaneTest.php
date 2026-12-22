<?php

declare(strict_types=1);

namespace App\Tests\Module\ServiceOperationsFinancieres;

use App\Module\ServiceOperationsFinancieres\Commun\Oracle\ScriptPoolSof;
use App\Module\ServiceOperationsFinancieres\Commun\Support\PlageDates;
use App\Module\ServiceOperationsFinancieres\Recettes\Douanes\TraitementDouaneService;
use App\Module\ServiceOperationsFinancieres\Recettes\RapprochementService;
use App\Shared\Exception\DonneesInvalidesException;
use Doctrine\DBAL\Connection;
use Doctrine\DBAL\Schema\Schema;
use Doctrine\ORM\EntityManagerInterface;
use DoctrineMigrations\Version20261214170000;
use Psr\Log\NullLogger;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;

/**
 * Chaîne des recettes douanières sur un jeu construit à la main (Oracle simulé, transaction
 * annulée) : requête selon la nature du type, disponibilité B des comptes « bancaire
 * seulement », compte non référencé signalé et non compté, corrections, conservation, RD Model,
 * report SROT et DOMF du rapprochement SRD/DRHP.
 */
final class TraitementDouaneTest extends KernelTestCase
{
    private Connection $connexion;

    /** @var array<string, list<mixed>> appels Oracle reçus, par méthode */
    private array $appels = [];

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
        $this->preparerReferentiel();
    }

    protected function tearDown(): void
    {
        if ($this->connexion->isTransactionActive()) {
            $this->connexion->rollBack();
        }
        parent::tearDown();
    }

    public function testChaqueCompteEstExtraitParLaRequeteDeSaNature(): void
    {
        $this->service()->extraire($this->janvier());

        [$debut, $fin, $comptes, $bancaires] = $this->appels['extraireRecettesDouanieresCompte'];
        self::assertSame(['01/01/2022', '31/01/2022'], [$debut, $fin]);
        self::assertNotContains('4663-218', $comptes, 'Le RUSID ne passe pas par la requête IG.');
        self::assertContains('4784-101', $comptes);
        self::assertContains('1812-101', $comptes);
        self::assertCount(12, $bancaires, 'Les 12 comptes 4784-1xx sont en disponibilité B seulement.');
        self::assertSame(['4663-218'], $this->appels['extraireRecettesDouanieresRusid'][2]);

        $natures = $this->connexion->fetchAllKeyValue('SELECT DISTINCT compte, nature FROM sof_douane_operation');
        ksort($natures);
        self::assertSame(['4663-218' => 'RUSID', '4784-101' => 'HORS_RUSID', '4784-201' => 'HORS_RUSID'], $natures);
    }

    public function testUnCompteBancaireSeulementNeRemonteQueLesDisponibilitesB(): void
    {
        $this->service()->extraire($this->janvier());

        $lignes = $this->connexion->fetchAllAssociative(
            "SELECT disponibilite, montant FROM sof_douane_operation WHERE compte = '4784-101' ORDER BY montant",
        );
        self::assertSame([['disponibilite' => 'B', 'montant' => '1000000.00']], $lignes, 'La ligne N du 4784-101 est écartée.');
        self::assertSame(2, (int) $this->connexion->fetchOne("SELECT count(*) FROM sof_douane_operation WHERE compte = '4784-201'"), 'N et B pour un compte au comptant.');
    }

    public function testUnCompteNonReferenceEstSignaleEtNonCompte(): void
    {
        $synthese = $this->service()->extraire($this->janvier());

        $alertes = array_values(array_filter($synthese['alertes'], static fn (array $a): bool => $a['genre'] === 'compte_non_reference'));
        self::assertCount(1, $alertes);
        self::assertSame('Compte douanier non référencé : 4784-114', $alertes[0]['titre']);
        self::assertSame('7000000.00', $alertes[0]['montant']);
        self::assertFalse((bool) $this->connexion->fetchOne("SELECT 1 FROM sof_douane_operation WHERE compte = '4784-114'"));
        // 1 000 000 (4784-101 B) + 500 000 + 250 000 (4784-201) + 36 850 000 (RUSID).
        self::assertSame('38600000.00', $synthese['total']['montant']);

        [, , $prefixes, $references] = $this->appels['extraireRecettesDouanieresNonReferences'];
        self::assertSame(['4784-1', '4784-2', '4784-3', '1812-1'], $prefixes);
        self::assertContains('4784-101', $references);
    }

    public function testLeRusidEstEnFcfaParMoisEtPoste(): void
    {
        $this->service()->extraire($this->janvier());

        $rusid = $this->connexion->fetchAllAssociative(
            "SELECT poste, libelle, nb_lignes, montant, d_cpta FROM sof_douane_operation WHERE nature = 'RUSID' ORDER BY poste",
        );
        self::assertSame([
            ['poste' => '2100', 'libelle' => 'TP DE LIBREVILLE', 'nb_lignes' => 1, 'montant' => '1435000.00', 'd_cpta' => '2022-01-01'],
            ['poste' => '2103', 'libelle' => 'RECETTE PERCEPTION D\'OWENDO', 'nb_lignes' => 2, 'montant' => '35415000.00', 'd_cpta' => '2022-01-01'],
        ], $rusid);
    }

    public function testLaCorrectionDeDateChangeLeMoisEtEstJournalisee(): void
    {
        $service = $this->service();
        $service->extraire($this->janvier());
        $id = (int) $this->connexion->fetchOne("SELECT id FROM sof_douane_operation WHERE compte = '4784-101'");

        try {
            $service->decider($this->janvier(), ['action' => 'corriger_date', 'ids' => [$id], 'date_encaissement' => '03/02/2022']);
            self::fail('Le motif est obligatoire.');
        } catch (DonneesInvalidesException $e) {
            self::assertArrayHasKey('motif', $e->getErreurs());
        }

        $service->decider($this->janvier(), [
            'action' => 'corriger_date',
            'ids' => [$id],
            'date_encaissement' => '03/02/2022',
            'motif' => 'Encaissée le 3 février (avis de la Direction des Recettes).',
        ]);

        $janvier = $service->synthese($this->janvier());
        self::assertSame('37600000.00', $janvier['total']['montant'], 'Le million part sur février.');
        self::assertContains('date_reportee', array_column($janvier['alertes'], 'genre'));
        $fevrier = $service->synthese(new PlageDates(new \DateTimeImmutable('2022-02-01'), new \DateTimeImmutable('2022-02-28')));
        self::assertSame('1000000.00', $fevrier['total']['montant']);

        $rd = $service->rdModel($this->janvier());
        $credit = $rd['blocs'][0];
        self::assertSame('DOUANE_A_CREDIT', $credit['type']);
        self::assertSame(['0.00', '1000000.00'], array_slice($credit['montants'], 0, 2));
        self::assertSame('Total Douane à Crédit', $credit['libelle_total']);
        self::assertSame('38600000.00', $rd['total_douane']['total']);

        self::assertSame(1, (int) $this->connexion->fetchOne(
            "SELECT count(*) FROM sof_journal_audit WHERE action = 'CORRIGER_DATE' AND objet_type = 'douane_operation' AND objet_id = :id",
            ['id' => (string) $id],
        ));

        // Relancer garde la correction (clé stable).
        $service->extraire($this->janvier());
        self::assertSame('2022-02-03', $this->connexion->fetchOne("SELECT date_encaissement FROM sof_douane_operation WHERE id = :id", ['id' => $id]));
    }

    public function testConservationExtraitEgalRetenuPlusEcarte(): void
    {
        $service = $this->service();
        $service->extraire($this->janvier());
        $id = (int) $this->connexion->fetchOne("SELECT id FROM sof_douane_operation WHERE compte = '4784-201' AND montant = 500000");
        $service->decider($this->janvier(), ['action' => 'ecarter', 'ids' => [$id], 'motif' => 'Erreur de comptabilisation signalée.']);

        $synthese = $service->synthese($this->janvier());
        $c = $synthese['conservation'];
        self::assertSame('38600000.00', $c['extrait']);
        self::assertSame('38100000.00', $c['retenu']);
        self::assertSame('500000.00', $c['ecarte']);
        self::assertTrue($c['equilibre']);
        self::assertSame(bcadd($c['retenu'], $c['ecarte'], 2), $c['extrait']);
        self::assertSame('38100000.00', $synthese['total']['montant']);
        self::assertSame(5, (int) $this->connexion->fetchOne('SELECT count(*) FROM sof_douane_operation'), 'Aucune ligne supprimée.');

        $service->decider($this->janvier(), ['action' => 'annuler', 'ids' => [$id]]);
        self::assertSame('38600000.00', $service->synthese($this->janvier())['total']['montant']);
    }

    public function testLeReportSrotEtLeRapprochementLisentLaChaine(): void
    {
        $this->service()->extraire($this->janvier());

        $fleches = [];
        foreach ($this->connexion->fetchAllAssociative(
            "SELECT source_id, rubrique_code, montant FROM sof_ligne_flechee WHERE source_table = 'douane_traitement'",
        ) as $l) {
            $fleches[$l['source_id']] = $l['rubrique_code'].' · '.$l['montant'];
        }
        ksort($fleches);
        self::assertSame([
            'DOUANE_AU_COMPTANT:2022-01' => '300 · 750000.00',
            'DOUANE_A_CREDIT:2022-01' => '300 · 1000000.00',
            'RUSID:2022-01' => '300 · 36850000.00',
        ], $fleches);
        self::assertSame(0, (int) $this->connexion->fetchOne("SELECT count(*) FROM sof_ligne_flechee WHERE source_table = 'ig-douanes'"), 'L’ancienne alimentation est retirée.');

        /** @var RapprochementService $rapprochement */
        $rapprochement = self::getContainer()->get(RapprochementService::class);
        $etat = $rapprochement->listerDouane($this->periode(1));
        $domf = array_column($etat['lignes'], 'montant_domf', 'cle');
        self::assertSame('1000000.00', $domf['4784-101']);
        self::assertSame('750000.00', $domf['4784-201']);
        self::assertSame('36850000.00', $domf['4663-218']);
        self::assertSame('0.00', $domf['4784-102']);
        self::assertSame('DOUANE A CRÉDIT', $etat['groupes'][0]['libelle']);
        self::assertSame('Total Douane à Crédit', $etat['groupes'][0]['libelle_total']);
    }

    private function janvier(): PlageDates
    {
        return new PlageDates(new \DateTimeImmutable('2022-01-01'), new \DateTimeImmutable('2022-01-31'));
    }

    private function service(): TraitementDouaneService
    {
        $ig = static fn (string $regl, string $compte, string $nop, string $montant): array => [
            'C_PCA' => '210', 'D_CPTA' => '05/01/2022', 'N_REGL' => $regl, 'N_LIG_R' => '1', 'N_OP' => 'OP'.$regl,
            'N_MATTIR' => '100', 'C_IT' => $compte, 'C_NAT' => '12', 'M_REGL' => $montant, 'C_NOP' => $nop,
            'L_TIERS' => null, 'L_NP' => 'Déclarant '.$regl,
        ];
        $rusid = static fn (string $pc, string $libelle, string $nb, string $montant): array => [
            'MM' => '1', 'AAAA' => '2022', 'MOIS' => 'Janvier', 'C_PCA' => '210', 'C_PC' => $pc, 'LIBELLE' => $libelle,
            'C_IT' => '4663-218', 'L_COMPTE' => 'RUSID', 'M_OPER' => $montant, 'NB_LIGNES' => $nb, 'OPERATION' => 'RECETTES',
        ];

        $oracle = $this->createMock(ScriptPoolSof::class);
        $oracle->method('extraireRecettesDouanieresCompte')->willReturnCallback(function (...$args) use ($ig): array {
            $this->appels['extraireRecettesDouanieresCompte'] = $args;

            return [
                $ig('1', '4784-101', 'B', '1000000'),
                // Ligne N d'un compte « bancaire seulement » : le filet PHP l'écarte.
                $ig('2', '4784-101', 'N', '999'),
                $ig('3', '4784-201', 'N', '500000'),
                $ig('4', '4784-201', 'B', '250000'),
            ];
        });
        $oracle->method('extraireRecettesDouanieresRusid')->willReturnCallback(function (...$args) use ($rusid): array {
            $this->appels['extraireRecettesDouanieresRusid'] = $args;

            return [
                $rusid('2100', 'TP DE LIBREVILLE', '1', '1435000'),
                $rusid('2103', 'RECETTE PERCEPTION D\'OWENDO', '2', '35415000'),
            ];
        });
        $oracle->method('extraireRecettesDouanieresNonReferences')->willReturnCallback(function (...$args): array {
            $this->appels['extraireRecettesDouanieresNonReferences'] = $args;

            return [['C_IT' => '4784-114', 'NB_LIGNES' => '3', 'M_OPER' => '7000000']];
        });
        self::getContainer()->set(ScriptPoolSof::class, $oracle);

        /** @var TraitementDouaneService $service */
        $service = self::getContainer()->get(TraitementDouaneService::class);

        return $service;
    }

    private function preparerReferentiel(): void
    {
        $this->connexion->executeStatement(
            "INSERT INTO sof_rubrique_recette (code, libelle, niveau, section, code_synthetique, ordre, actif)
             VALUES ('300', '. A. DOUANES', 4, 'recettes_fiscales', false, 0, true) ON CONFLICT (code) DO UPDATE SET actif = true",
        );
        $this->connexion->executeStatement('DELETE FROM sof_douane_execution');
        $this->connexion->executeStatement("DELETE FROM sof_compte_extraction WHERE famille = 'DOUANE'");
        $this->connexion->executeStatement('DELETE FROM sof_type_compte_douane');
        require_once dirname(__DIR__, 3).'/migrations/Version20261214170000.php';
        $migration = new Version20261214170000($this->connexion, new NullLogger());
        $migration->up(new Schema());
        foreach ($migration->getSql() as $requete) {
            $this->connexion->executeStatement($requete->getStatement(), $requete->getParameters(), $requete->getTypes());
        }

        $this->connexion->executeStatement(
            "INSERT INTO sof_exercice (annee, balance_initiale, prefixe_ad, delai_arriere_jours, statut)
             VALUES (2022, 0, 22, 0, 'ouvert') ON CONFLICT (annee) DO NOTHING",
        );
        foreach ([1, 2] as $mois) {
            $this->connexion->executeStatement(
                "INSERT INTO sof_periode (exercice_annee, mois, statut) SELECT 2022, :mois, 'ouverte'
                 WHERE NOT EXISTS (SELECT 1 FROM sof_periode WHERE exercice_annee = 2022 AND mois = :mois)",
                ['mois' => $mois],
            );
        }
        $this->connexion->executeStatement(
            "INSERT INTO sof_ligne_flechee (source_table, source_id, periode_id, sens, rubrique_code, mois, montant)
             VALUES ('ig-douanes', '300#1', :p, 'RECETTE', '300', 1, 12345)",
            ['p' => $this->periode(1)],
        );
    }

    private function periode(int $mois): int
    {
        return (int) $this->connexion->fetchOne(
            'SELECT id FROM sof_periode WHERE exercice_annee = 2022 AND mois = :mois',
            ['mois' => $mois],
        );
    }
}
