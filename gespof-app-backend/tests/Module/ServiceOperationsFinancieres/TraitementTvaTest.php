<?php

declare(strict_types=1);

namespace App\Tests\Module\ServiceOperationsFinancieres;

use App\Module\ServiceOperationsFinancieres\Commun\Oracle\LectureOracleException;
use App\Module\ServiceOperationsFinancieres\Commun\Oracle\ScriptPoolSof;
use App\Module\ServiceOperationsFinancieres\Commun\Support\PlageDates;
use App\Module\ServiceOperationsFinancieres\Enum\FamilleCompteExtraction;
use App\Module\ServiceOperationsFinancieres\Recettes\Tva\ConversionTvaService;
use App\Module\ServiceOperationsFinancieres\Recettes\Tva\TraitementTvaService;
use App\Module\ServiceOperationsFinancieres\Recettes\Tva\TvaRecettesService;
use App\Module\ServiceOperationsFinancieres\Referentiels\Repository\ReferentielTvaRepository;
use App\Module\ServiceOperationsFinancieres\Referentiels\Service\ComptesExtractionProvider;
use App\Shared\Exception\DonneesInvalidesException;
use App\Shared\ExternalSource\DatabaseReader;
use Doctrine\DBAL\Connection;
use Doctrine\DBAL\Schema\Schema;
use Doctrine\ORM\EntityManagerInterface;
use DoctrineMigrations\Version20261218210000;
use Psr\Log\NullLogger;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;

/**
 * Chaîne des remboursements de TVA sur un jeu construit à la main, une ligne par cas (Oracle simulé,
 * transaction annulée) : appariement, classement, décisions conservées, clôture, restes à payer,
 * report SROT, TVA nette et synthèse TOFE.
 */
final class TraitementTvaTest extends KernelTestCase
{
    private Connection $connexion;

    /** @var array<string, list<array<string, mixed>>> lignes Oracle simulées : mandats, reglements, restes */
    private array $oracle = [];

    /** @var list<array{sql: string, params: array<string, mixed>}> */
    private array $requetes = [];

    protected static function getKernelClass(): string
    {
        return \App\Kernel::class;
    }

    protected function setUp(): void
    {
        self::bootKernel();
        $lecteur = $this->createMock(DatabaseReader::class);
        $lecteur->method('executeQuery')->willReturnCallback(function (string $sql, array $params = []): array {
            $this->requetes[] = ['sql' => $sql, 'params' => $params];
            $fin = \DateTimeImmutable::createFromFormat('!d/m/Y', (string) $params['d_fin'])->format('Y-m-d');
            [$jeu, $date] = match (true) {
                str_contains($sql, 'GTR.DOPE') => ['reglements', 'D_CPTA'],
                str_contains($sql, "'PAYE_APRES'") => ['restes', 'D_EMIS'],
                default => ['mandats', 'DAT_REGL'],
            };

            return array_values(array_filter($this->oracle[$jeu], static fn (array $l): bool => $l[$date] <= $fin));
        });
        self::getContainer()->set(ScriptPoolSof::class, new ScriptPoolSof($lecteur));

        /** @var EntityManagerInterface $em */
        $em = self::getContainer()->get(EntityManagerInterface::class);
        $this->connexion = $em->getConnection();
        $this->connexion->beginTransaction();
        foreach (['decision', 'execution', 'compte', 'parametre'] as $table) {
            $this->connexion->executeStatement('DELETE FROM sof_tva_'.$table);
        }
        foreach (['184', '185', '400', '401'] as $code) {
            $this->connexion->executeStatement(
                "INSERT INTO sof_rubrique_recette (code, libelle, niveau, section, code_synthetique, ordre, actif)
                 VALUES (:code, :code, 4, 'recettes_fiscales', false, 0, true) ON CONFLICT (code) DO UPDATE SET actif = true",
                ['code' => $code],
            );
        }
        $this->connexion->executeStatement("INSERT INTO sof_exercice (annee, balance_initiale, prefixe_ad, delai_arriere_jours, statut) VALUES (2022, 0, 22, 0, 'ouvert') ON CONFLICT (annee) DO NOTHING");
        foreach ([1, 2] as $mois) {
            $this->connexion->executeStatement(
                "INSERT INTO sof_periode (exercice_annee, mois, statut) SELECT 2022, :mois, 'ouverte' WHERE NOT EXISTS (SELECT 1 FROM sof_periode WHERE exercice_annee = 2022 AND mois = :mois)",
                ['mois' => $mois],
            );
        }
        $this->connexion->executeStatement('DELETE FROM sof_ligne_flechee WHERE periode_id IN (SELECT id FROM sof_periode WHERE exercice_annee = 2022)');
        $this->connexion->executeStatement('DELETE FROM sof_montant_mensuel WHERE exercice_annee = 2022');
        $this->connexion->executeStatement('DELETE FROM sof_taux_change WHERE exercice_annee = 2022');
        $this->connexion->executeStatement('DELETE FROM sof_hors_srot_valeur WHERE exercice_annee = 2022');
        $this->connexion->executeStatement("DELETE FROM sof_societe_petroliere WHERE matricule IN ('774715', '0774715', '730280')");
        // Pétrolière hors « Liste TVA » : ses remboursements restent hors pétrole.
        foreach (['0774715' => 'true', '730280' => 'false'] as $matricule => $listeTva) {
            $this->societe((string) $matricule, $listeTva);
        }
        $this->referentiel();

        $this->oracle = [
            'mandats' => [
                $this->mandat(1, '2022-01-10', '2022-01-03', 'M1', 100),      // émis dans l'exercice
                $this->mandat(2, '2022-01-11', '2021-11-20', 'M2', 200),      // émis l'année précédente
                $this->mandat(3, '2022-01-12', '2022-01-04', 'M3', 300),      // absent d'IG
                $this->mandat(4, '2022-01-14', '2022-01-05', 'M4', 50),       // même montant que le suivant
                $this->mandat(5, '2022-01-13', '2022-01-05', 'M5', 50),
                $this->mandat(6, '2022-01-15', '2022-01-06', '774715', 70),   // liste TVA (matricule sans zéro)
                $this->mandat(7, '2022-01-16', '2022-01-06', 'M7', 900, ['MDR' => '720', 'MDR_LIBELLE' => 'COMPENSATION PPA', 'MDR_DISPONIBILITE' => 'R']),
                $this->mandat(8, '2022-01-17', '2022-01-07', 'M8', 80),       // payé dans IG sans nature
                $this->mandat(9, '2022-02-03', '2022-01-08', 'M9', 90),       // février
            ],
            'reglements' => [
                $this->reglement(1, '2022-01-10', 'M1', 100),
                $this->reglement(2, '2022-01-11', 'M2', 200),
                $this->reglement(3, '2022-01-13', 'M5', 50),
                $this->reglement(4, '2022-01-14', 'M4', 50),
                $this->reglement(5, '2022-01-15', '0774715', 70, ['C_TYPNAT' => null]),
                $this->reglement(6, '2022-01-17', 'M8', 80, ['C_TYPNAT' => null, 'C_NAT' => null]),
                $this->reglement(7, '2022-01-18', 'MX', 999),                 // sans mandat
                $this->reglement(8, '2022-02-03', 'M9', 90),
                $this->reglement(9, '2022-01-19', 'M3', 300, ['C_TYPNAT' => '53']), // 81 de la table 53 : pénalités domaines
            ],
            'restes' => [
                $this->reste('SOLDE', 20, '2021-12-01', 'M1', 1000),
                $this->reste('SOLDE', 21, '2022-01-05', '774715', 400),
                $this->reste('ORDONNE', 22, '2022-02-01', 'M2', 30, ['N_REGL' => '1']),
            ],
        ];
    }

    protected function tearDown(): void
    {
        if ($this->connexion->isTransactionActive()) {
            $this->connexion->rollBack();
        }
        parent::tearDown();
    }

    public function testChaqueMandatRecoitSonStatutEtSonClassement(): void
    {
        $synthese = $this->service()->extraire($this->mois(1));

        self::assertSame([
            '1' => 'RETENU COURANT 400 1',
            '2' => 'RETENU ANTERIEUR 401 1',
            '3' => 'NON_RETROUVE COURANT',
            '4' => 'RETENU COURANT 400 1',
            '5' => 'RETENU COURANT 400 1',
            '6' => 'RETENU COURANT 400 1 PETROLE',
            '7' => 'NON_RETROUVE COURANT COMPENSATION',
            '8' => 'NON_RETROUVE COURANT SANS_NATURE',
        ], $this->etats());
        // Un pour un, dans l'ordre des dates, même si les mandats arrivent dans le désordre.
        self::assertSame(['4' => '4', '5' => '3'], array_intersect_key($this->paires(), ['4' => 1, '5' => 1]));
        self::assertSame(['total_dc' => '1750.00', 'reparti' => '1750.00', 'ecart' => '0.00', 'equilibre' => true], $synthese['conservation']);
        self::assertSame(['nombre' => 1, 'montant' => '999.00'], $synthese['reglements_sans_mandat'], 'Listé, non compté.');
        self::assertSame(['7'], array_column($this->service()->reglementsSansMandat($this->mois(1), [])['lignes'], 'n_regl'));
        self::assertEqualsCanonicalizing(
            ['sans_nature', 'non_retrouve', 'reglement_sans_mandat', 'montant_multiple', 'compensation'],
            array_column($synthese['alertes'], 'genre'),
        );
        self::assertSame(['400' => '270.00', '401' => '200.00'], $this->srot(1));
    }

    /** Le libellé de nature n'est jamais joint : 81 a 21 lignes dans GTR.NATU. */
    public function testLesRequetesLisentLeReferentielEtPasLeLibelleDeNature(): void
    {
        $this->service()->extraire($this->mois(1));

        self::assertCount(3, $this->requetes);
        foreach ($this->requetes as ['sql' => $sql, 'params' => $params]) {
            self::assertStringNotContainsString('GTR.NATU', $sql);
            self::assertStringNotContainsString('{{', $sql);
            self::assertStringNotContainsString('4781-31', $sql);
            self::assertSame(['4781-31', '81', '31/01/2022'], [$params['compte_0'], $params['nature_0'], $params['d_fin']]);
        }
        self::assertSame('01/01/2022', $this->requetes[0]['params']['d_debut'], 'Exercice à date.');
        self::assertStringNotContainsString('GTR.CONT', $this->requetes[1]['sql']);
    }

    public function testLeModeStrictExigeLeMatricule(): void
    {
        $this->oracle['reglements'][0]['N_MATTIR'] = 'AUTRE';
        $service = $this->service();
        $alertes = array_column($service->extraire($this->mois(1))['alertes'], null, 'genre');
        self::assertSame('RETENU COURANT 400 1', $this->etats()['1']);
        self::assertSame([1, '100.00'], [$alertes['matricule_different']['nombre'], $alertes['matricule_different']['montant']]);
        self::assertSame([1, '100.00'], [$alertes['modes']['nombre'], $alertes['modes']['montant']], 'Mandats qui changeraient de statut.');

        $this->connexion->update('sof_tva_parametre', ['valeur' => 'MONTANT_MATRICULE'], ['cle' => 'appariement']);
        self::assertTrue($service->synthese($this->mois(1))['a_recalculer']);
        $service->decider($this->mois(1), ['action' => 'recalculer']);
        self::assertSame('NON_RETROUVE COURANT', $this->etats()['1']);
        self::assertSame('RETENU COURANT 400 1', $this->etats()['4']);
        self::assertSame('4', $this->paires()['4'], 'Montant identique : départagés par le matricule.');
        self::assertFalse($service->synthese($this->mois(1))['a_recalculer']);
    }

    public function testUneSeuleExecutionParExerciceQuiGardeLesDecisions(): void
    {
        $service = $this->service();
        $service->extraire($this->mois(1));
        $this->assertRefus('motif', fn () => $service->decider($this->mois(1), ['action' => 'ecarter', 'ids' => [$this->id(1)]]), true);
        $service->decider($this->mois(1), ['action' => 'ecarter', 'ids' => [$this->id(1)], 'motif' => 'Doublon']);
        $service->decider($this->mois(1), ['action' => 'desapparier', 'ids' => [$this->id(2)]]);
        self::assertSame(['400' => '170.00'], $this->srot(1));
        self::assertSame(['ECARTE COURANT', 'NON_RETROUVE ANTERIEUR'], [$this->etats()['1'], $this->etats()['2']]);
        self::assertTrue($service->synthese($this->mois(1))['conservation']['equilibre'], 'DC = retenu + non retrouvé + écarté.');

        $synthese = $service->extraire($this->mois(2));
        self::assertSame(1, (int) $this->connexion->fetchOne('SELECT count(*) FROM sof_tva_execution'));
        self::assertSame('2022-02-28', $synthese['execution']['date_situation']);
        self::assertSame(['ECARTE COURANT', 'NON_RETROUVE ANTERIEUR'], [$this->etats()['1'], $this->etats()['2']], 'Décisions conservées.');
        self::assertSame(['400' => '170.00'], $this->srot(1), 'Janvier n’est pas compté deux fois.');
        self::assertSame(['400' => '90.00'], $this->srot(2));

        // Relancer depuis janvier ne recule pas la date de situation ; la vue de janvier s'arrête au 31.
        $janvier = $service->extraire($this->mois(1));
        self::assertSame('2022-02-28', $janvier['execution']['date_situation']);
        self::assertSame('1750.00', $janvier['conservation']['total_dc']);
        self::assertSame(['400' => '90.00'], $this->srot(2));

        $service->decider($this->mois(2), ['action' => 'annuler', 'ids' => [$this->id(1), $this->id(2)]]);
        self::assertSame(['400' => '270.00', '401' => '200.00'], $this->srot(1));
    }

    public function testLAgentChoisitUnAutreReglement(): void
    {
        $this->oracle['reglements'][] = $this->reglement(10, '2022-01-20', 'M1', 100);
        $service = $this->service();
        $service->extraire($this->mois(1));
        $ligne = $this->ligne($service, 1);
        self::assertSame(['10'], array_column($ligne['candidats'], 'n_regl'), 'Seuls les règlements libres de même montant.');

        $service->decider($this->mois(1), ['action' => 'apparier', 'ids' => [$this->id(1)], 'reglement_id' => $ligne['candidats'][0]['id']]);
        self::assertSame('10', $this->paires()['1']);
        $service->extraire($this->mois(1));
        self::assertSame('10', $this->paires()['1'], 'Choix conservé à la relance.');

        $pris = (int) $this->connexion->fetchOne("SELECT id FROM sof_tva_reglement_ig WHERE n_regl = '2'");
        $this->assertRefus('déjà apparié', fn () => $service->decider($this->mois(1), ['action' => 'apparier', 'ids' => [$this->id(3)], 'reglement_id' => $pris]));
        $libre = (int) $this->connexion->fetchOne("SELECT id FROM sof_tva_reglement_ig WHERE n_regl = '7'");
        $this->assertRefus('même montant', fn () => $service->decider($this->mois(1), ['action' => 'apparier', 'ids' => [$this->id(3)], 'reglement_id' => $libre]));
    }

    public function testLaLigneSansNatureDuReferentielFaitCompterCesReglements(): void
    {
        $service = $this->service();
        $service->extraire($this->mois(1));
        $this->connexion->executeStatement("UPDATE sof_tva_compte SET actif = true WHERE nature = ''");
        $service->decider($this->mois(1), ['action' => 'recalculer']);
        self::assertSame('RETENU COURANT 400 1', $this->etats()['8']);
        self::assertSame('350.00', $this->srot(1)['400']);
        self::assertNotContains('sans_nature', array_column($service->synthese($this->mois(1))['alertes'], 'genre'));
    }

    public function testUnMoisClotureNeBougePlus(): void
    {
        $service = $this->service();
        $service->extraire($this->mois(1));
        $this->assertRefus('s’arrête au 31/01/2022', fn () => $service->cloturer($this->mois(2)));
        self::assertSame(1, $service->cloturer($this->mois(1))['execution']['mois_cloture']);
        $this->assertRefus('déjà clôturé', fn () => $service->cloturer($this->mois(1)));
        $this->assertRefus('Janvier est clôturé', fn () => $service->decider($this->mois(1), ['action' => 'ecarter', 'ids' => [$this->id(1)], 'motif' => 'X']));

        // Oracle change après coup : la SROT garde le montant clôturé, l'écart est signalé.
        $this->oracle['mandats'][0]['M_REGL'] = '130';
        $this->oracle['reglements'][0]['M_REGL'] = '130';
        $synthese = $service->extraire($this->mois(2));
        self::assertSame(['400' => '270.00', '401' => '200.00'], $this->srot(1));
        self::assertSame('90.00', $this->srot(2)['400'], 'Les mois ouverts suivent.');
        self::assertSame('30.00', array_column($synthese['alertes'], 'montant', 'genre')['cloture_ecart']);
        self::assertSame('270.00', $service->etatSrot($this->mois(2))['lignes'][0]['total'][0]);
    }

    public function testLesRestesAPayerSeLisentAUneDatePassee(): void
    {
        $service = $this->service();
        $service->extraire($this->mois(2));
        $fevrier = $service->restesAPayer($this->mois(2), []);
        self::assertSame(['petrole' => '400.00', 'hors_petrole' => '1030.00', 'total' => '1430.00', 'nombre' => 3], $fevrier['totaux']);
        self::assertSame(['Année 2021', 'Janvier 2022', 'Février 2022'], array_column($fevrier['par_emission'], 'libelle'));

        // Au 31 janvier : le mandat 22 n'est pas émis, et le mandat 9, réglé en février, restait à payer.
        $janvier = $service->restesAPayer($this->mois(1), []);
        self::assertSame('1490.00', $janvier['totaux']['total']);
        self::assertSame(['1000.00', '400.00', '90.00'], array_column($janvier['lignes'], 'montant'));
        self::assertSame('PAYE_APRES', $janvier['lignes'][2]['genre']);
        self::assertSame(['400.00'], array_column($service->restesAPayer($this->mois(1), ['petrole' => 'oui'])['lignes'], 'montant'));
    }

    public function testLEtatSrotLaTvaNetteEtLaSyntheseTofe(): void
    {
        foreach (['184' => 5000, '185' => 600] as $code => $montant) {
            $this->connexion->insert('sof_montant_mensuel', ['exercice_annee' => 2022, 'mois' => 1, 'rubrique_code' => $code, 'origine' => 'MANUEL', 'montant' => $montant]);
        }
        $service = $this->service();
        $service->extraire($this->mois(2));
        $etat = $service->etatSrot($this->mois(2));
        self::assertSame(['400', '401'], array_column($etat['lignes'], 'code'));
        self::assertSame(['70.00', '200.00', '270.00'], [$etat['lignes'][0]['petrole'][0], $etat['lignes'][0]['hors_petrole'][0], $etat['lignes'][0]['total'][0]]);
        self::assertSame('560.00', $etat['total']['cumul']);
        self::assertSame(['+184', '+185', '-400', '-401'], array_map(static fn (array $c): string => ($c['signe'] > 0 ? '+' : '-').$c['code'], $etat['tva_nette']['composantes']));
        self::assertSame('5130.00', $etat['tva_nette']['montants'][0], '5000 + 600 − 270 − 200.');
        self::assertSame([2], $etat['tva_nette']['mois_sans_brute'], 'Remboursements sans TVA brute.');
        self::assertSame('470.00', $service->etatSrot($this->mois(1))['total']['cumul'], 'Vue de janvier : février n’y est pas.');

        $tofe = $service->tofe($this->mois(2))['natures'];
        self::assertSame(['mois' => '90.00', 'cumul' => '290.00'], $tofe['hors_petrole']['reglements_courants']);
        self::assertSame(['mois' => '0.00', 'cumul' => '200.00'], $tofe['hors_petrole']['reglements_arrieres']);
        self::assertSame(['mois' => '1120.00', 'cumul' => '1320.00'], $tofe['hors_petrole']['liquidations'], 'Restes à payer + règlements courants.');
        self::assertSame('400.00', $tofe['petrole']['restes_a_payer']);
        self::assertNull($tofe['petrole']['recettes_a_repartir']);
    }

    public function testLaRmpAssalaSuitLeTauxDuMois(): void
    {
        $conversion = self::getContainer()->get(ConversionTvaService::class);
        $avant = $conversion->conversion(2022, 1);
        self::assertSame([false, null, null], [$avant['rmp_assala_saisie'], $avant['taux_usd_xaf'], $avant['rmp_assala_xaf']]);

        $conversion->enregistrerTauxChange(2022, [['mois' => 1, 'devise' => 'usd', 'taux' => '580,25']]);
        $periode = (int) $this->connexion->fetchOne('SELECT id FROM sof_periode WHERE exercice_annee = 2022 AND mois = 1');
        self::assertSame(
            ['annee' => 2022, 'mois' => 1, 'devise' => 'USD', 'taux_usd_xaf' => '580.250000', 'rmp_assala_usd' => '2000000.00', 'rmp_assala_saisie' => true, 'rmp_assala_xaf' => '1160500000.00'],
            $conversion->enregistrerRmpAssala($periode, '2 000 000'),
        );
        self::assertSame('1160500000.00', $this->service()->tofe($this->mois(1))['conversion']['rmp_assala_xaf']);

        try {
            $conversion->enregistrerTauxChange(2022, [['mois' => 2, 'devise' => 'USD', 'taux' => '600'], ['mois' => 3, 'devise' => 'USD', 'taux' => 'x']]);
            self::fail('Taux illisible accepté.');
        } catch (DonneesInvalidesException) {
            self::assertNull($conversion->conversion(2022, 2)['taux_usd_xaf'], 'Rien n’est écrit si un taux est invalide.');
        }
        $this->assertRefus('période SROT', fn () => $conversion->enregistrerRmpAssala(null, '1'));
    }

    public function testLeMoisDeRattachementPeutSuivreIg(): void
    {
        $this->oracle['reglements'][0]['D_CPTA'] = '2022-02-01';
        $service = $this->service();
        $service->extraire($this->mois(2));
        self::assertSame('270.00', $this->srot(1)['400']);
        $this->connexion->update('sof_tva_parametre', ['valeur' => 'COMPTABILISATION_IG'], ['cle' => 'mois_rattachement']);
        $service->decider($this->mois(2), ['action' => 'recalculer']);
        self::assertSame(['170.00', '190.00'], [$this->srot(1)['400'], $this->srot(2)['400']]);
    }

    public function testUneLectureDouteuseNeModifieRien(): void
    {
        $service = $this->service();
        $service->extraire($this->mois(1));
        $avant = $this->etats();
        foreach ([$this->mandat(1, '2022-01-10', '2022-01-03', 'M1', 100), $this->mandat(30, '2022-01-20', '2022-01-03', 'M1', 'abc')] as $ligne) {
            $this->oracle['mandats'][9] = $ligne;
            try {
                $service->extraire($this->mois(1));
                self::fail('Extraction acceptée à tort.');
            } catch (LectureOracleException) {
                self::assertSame($avant, $this->etats());
            }
        }
    }

    public function testLAncienReportNeSAjoutePasEtLImportIgLitLeReferentiel(): void
    {
        $this->service()->extraire($this->mois(1));
        $periode = (int) $this->connexion->fetchOne('SELECT id FROM sof_periode WHERE exercice_annee = 2022 AND mois = 1');
        self::assertSame(0, self::getContainer()->get(TvaRecettesService::class)->recalculerRemboursementsSrot($periode)['nb_lignes']);
        self::assertSame(['400' => '270.00', '401' => '200.00'], $this->srot(1));

        $provider = self::getContainer()->get(ComptesExtractionProvider::class);
        self::assertSame(['4781-31'], $provider->motifsCompte(FamilleCompteExtraction::TVA));
        self::assertSame([81], $provider->naturesTva());
        self::assertCount(1, self::getContainer()->get(ReferentielTvaRepository::class)->lignesActives('REGLEMENTS_IG'));
    }

    public function testLesFiltresDesMandats(): void
    {
        $service = $this->service();
        $service->extraire($this->mois(2));
        $numeros = fn (array $requete, int $mois = 2): array => array_column($service->mandats($this->mois($mois), $requete)['lignes'], 'n_emis');
        self::assertCount(9, $numeros([]));
        self::assertCount(8, $numeros([], 1), 'Jusqu’à la date de fin.');
        self::assertSame(['2'], $numeros(['exercice' => 'ANTERIEUR']));
        self::assertSame(['6'], $numeros(['petrole' => 'oui']));
        self::assertSame(['7'], $numeros(['alerte' => 'COMPENSATION']));
        self::assertSame(['3'], $numeros(['alerte' => 'INTROUVABLE']));
        self::assertSame(['9'], $numeros(['ligne_srot' => '400', 'mois' => '2']));
        self::assertSame(['5', '4'], $numeros(['alerte' => 'MONTANT_MULTIPLE']));
        self::assertSame(['7', '3', '8'], $numeros(['statut' => 'NON_RETROUVE', 'tri' => 'montant', 'ordre' => 'desc']));
        self::assertSame(['3'], $numeros(['recherche' => '300']));
    }

    // ------------------------------------------------------------------ outils

    private function service(): TraitementTvaService
    {
        return self::getContainer()->get(TraitementTvaService::class);
    }

    private function mois(int $mois): PlageDates
    {
        $debut = new \DateTimeImmutable(sprintf('2022-%02d-01', $mois));

        return new PlageDates($debut, $debut->modify('last day of this month'));
    }

    /**
     * @param array<string, mixed> $plus
     *
     * @return array<string, mixed>
     */
    private function mandat(int $emis, string $regle, string $emisLe, string $matricule, int|string $montant, array $plus = []): array
    {
        return $plus + [
            'DAT_REGL' => $regle, 'N_EMIS' => (string) $emis, 'N_REGL' => '1', 'D_EMIS' => $emisLe, 'COMPTE' => '4781-31', 'C_TYPNAT' => '52', 'NAT' => '81',
            'PC' => '10', 'MDR' => '320', 'MDR_LIBELLE' => 'BANQUE', 'MDR_DISPONIBILITE' => 'B', 'MATRIC' => $matricule, 'NOM' => 'SOCIETE '.$matricule,
            'M_REGL' => (string) $montant, 'M_NET' => (string) $montant, 'NUM_BV' => null, 'D_VISA' => null, 'OBJET' => 'REMB TVA',
        ];
    }

    /**
     * @param array<string, mixed> $plus
     *
     * @return array<string, mixed>
     */
    private function reglement(int $numero, string $date, string $matricule, int $montant, array $plus = []): array
    {
        return $plus + [
            'C_PCA' => '1140', 'D_CPTA' => $date, 'N_REGL' => (string) $numero, 'N_LIG_R' => '1', 'N_OP' => (string) $numero, 'N_MATTIR' => $matricule, 'L_NP' => 'SOCIETE '.$matricule,
            'C_IT' => '4781-31', 'C_TYPNAT' => '52', 'C_NAT' => '81', 'M_REGL' => (string) $montant, 'C_NOP' => 'B', 'C_MDR' => '320',
        ];
    }

    /**
     * @param array<string, mixed> $plus
     *
     * @return array<string, mixed>
     */
    private function reste(string $genre, int $emis, string $emisLe, string $matricule, int $montant, array $plus = []): array
    {
        return $plus + [
            'GENRE' => $genre, 'N_EMIS' => (string) $emis, 'N_REGL' => null, 'D_EMIS' => $emisLe, 'D_REGL' => null, 'COMPTE' => '4781-31', 'C_TYPNAT' => '52', 'NAT' => '81',
            'PC' => '10', 'MDR' => null, 'MATRIC' => $matricule, 'NOM' => 'SOCIETE '.$matricule, 'RAP' => (string) $montant, 'OBJET' => 'REMB TVA', 'L_BLOCAG' => null,
        ];
    }

    private function societe(string $matricule, string $listeTva): void
    {
        $colonnes = $this->connexion->fetchAllAssociative(
            "SELECT column_name, data_type FROM information_schema.columns WHERE table_name = 'sof_societe_petroliere' AND is_nullable = 'NO' AND column_default IS NULL AND is_identity = 'NO'",
        );
        $valeurs = ['matricule' => $matricule, 'nom' => 'SOCIETE '.$matricule, 'liste_tva' => $listeTva, 'actif' => 'true'];
        foreach ($colonnes as $c) {
            $valeurs[$c['column_name']] ??= match (true) {
                str_contains((string) $c['data_type'], 'timestamp') => '2022-01-01 00:00:00',
                $c['data_type'] === 'boolean' => 'true',
                default => '0',
            };
        }
        $this->connexion->insert('sof_societe_petroliere', $valeurs);
    }

    /**
     * @return array<int|string, string> « STATUT EXERCICE ligne mois MOTIF PETROLE » par n° d'émission
     */
    private function etats(): array
    {
        $out = [];
        foreach ($this->connexion->fetchAllAssociative('SELECT n_emis, statut, exercice, ligne_srot, mois, motif_non_retrouve, petrole FROM sof_tva_mandat ORDER BY CAST(n_emis AS INT)') as $l) {
            $out[(string) $l['n_emis']] = implode(' ', array_filter([$l['statut'], $l['exercice'], $l['ligne_srot'], $l['mois'], $l['motif_non_retrouve'], $l['petrole'] ? 'PETROLE' : null]));
        }

        return $out;
    }

    /**
     * @return array<int|string, string> n° de règlement IG par n° d'émission
     */
    private function paires(): array
    {
        return array_map('strval', $this->connexion->fetchAllKeyValue(
            'SELECT m.n_emis, r.n_regl FROM sof_tva_mandat m JOIN sof_tva_reglement_ig r ON r.id = m.reglement_id ORDER BY CAST(m.n_emis AS INT)',
        ));
    }

    /**
     * @return array<string, mixed>
     */
    private function ligne(TraitementTvaService $service, int $emis): array
    {
        return array_column($service->mandats($this->mois(1), [])['lignes'], null, 'n_emis')[$emis];
    }

    private function id(int $emis): int
    {
        return (int) $this->connexion->fetchOne('SELECT id FROM sof_tva_mandat WHERE n_emis = :n', ['n' => (string) $emis]);
    }

    /**
     * @return array<int|string, string> montants du RD Model sur les lignes de remboursements
     */
    private function srot(int $mois): array
    {
        return $this->connexion->fetchAllKeyValue(
            "SELECT rubrique_code, sum(montant) FROM sof_montant_mensuel
             WHERE exercice_annee = 2022 AND mois = :mois AND origine IN ('AUTO', 'MANUEL') AND rubrique_code IN ('400', '401') GROUP BY 1 HAVING sum(montant) <> 0 ORDER BY 1",
            ['mois' => $mois],
        );
    }

    private function assertRefus(string $message, callable $action, bool $champ = false): void
    {
        try {
            $action();
            self::fail(sprintf('Un refus est attendu (%s).', $message));
        } catch (DonneesInvalidesException $e) {
            $champ ? self::assertArrayHasKey($message, $e->getErreurs()) : self::assertStringContainsString($message, $e->getMessage());
        }
    }

    private function referentiel(): void
    {
        require_once dirname(__DIR__, 3).'/migrations/Version20261218210000.php';
        $migration = new Version20261218210000($this->connexion, new NullLogger());
        $migration->up(new Schema());
        foreach ($migration->getSql() as $requete) {
            $this->connexion->executeStatement($requete->getStatement(), $requete->getParameters(), $requete->getTypes());
        }
    }
}
