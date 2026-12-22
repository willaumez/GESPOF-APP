<?php

declare(strict_types=1);

namespace App\Tests\Module\ServiceOperationsFinancieres;

use App\Module\ServiceOperationsFinancieres\Commun\Oracle\ScriptPoolSof;
use App\Module\ServiceOperationsFinancieres\Commun\Prechargement\Service\PrechargeurTraitementsMois;
use App\Module\ServiceOperationsFinancieres\Commun\Support\PlageDates;
use App\Module\ServiceOperationsFinancieres\Imports\Format\ImportExcelMoteur;
use App\Module\ServiceOperationsFinancieres\Recettes\Fiscales\RapprochementFiscalService;
use App\Module\ServiceOperationsFinancieres\Recettes\Fiscales\Service\DgiDrhpService;
use App\Module\ServiceOperationsFinancieres\Recettes\Fiscales\TraitementFiscalService;
use App\Module\ServiceOperationsFinancieres\Referentiels\Service\ReferentielFiscalService;
use App\Module\ServiceOperationsFinancieres\Srot\Service\RdModelCumulService;
use App\Shared\Exception\DonneesInvalidesException;
use DoctrineMigrations\Version20261218110000;
use DoctrineMigrations\Version20261218150000;
use Doctrine\DBAL\Connection;
use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;
use Doctrine\ORM\EntityManagerInterface;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use Psr\Log\NullLogger;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\HttpFoundation\File\UploadedFile;

/**
 * Chaîne des recettes fiscales sur un jeu construit à la main, une ligne par cas (Oracle simulé,
 * transaction annulée) : statuts, appariement, code RF et ligne SROT, décisions conservées,
 * clôture, ajustements, reprise des saisies, report SROT.
 */
final class TraitementFiscalTest extends KernelTestCase
{
    private Connection $connexion;

    /** @var array<string, array<string, array<string, mixed>>> opérations Oracle simulées, par mois (MM/AAAA) */
    private array $oracle = [];

    private bool $oracleBranche = false;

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

        foreach (['operation', 'execution', 'saisie', 'nature', 'matrice', 'compte', 'groupe', 'mode_reglement', 'parametre'] as $table) {
            $this->connexion->executeStatement('DELETE FROM sof_fiscal_'.$table);
        }
        $this->connexion->executeStatement('DELETE FROM sof_petrole_execution');
        $this->connexion->executeStatement('DELETE FROM sof_montant_mensuel WHERE exercice_annee = 2022');
        $this->executer(Version20261218110000::class);
        foreach (['119', '147', '184', '185', '200', '300'] as $code) {
            $this->connexion->executeStatement(
                "INSERT INTO sof_rubrique_recette (code, libelle, niveau, section, code_synthetique, ordre, actif)
                 VALUES (:code, :code, 4, 'recettes_fiscales', false, 0, true) ON CONFLICT (code) DO UPDATE SET actif = true",
                ['code' => $code],
            );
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
        $this->connexion->executeStatement('DELETE FROM sof_ligne_flechee WHERE periode_id IN (SELECT id FROM sof_periode WHERE exercice_annee = 2022)');
        $this->chainePetrole(['PETRO']);
        $this->oracle['01/2022'] = [
            'tva' => $this->op('1', '4781-11', '81', 100),
            'precompte' => $this->op('2', '1812-211', null, 20, ['C_NOP' => 'R', 'C_MDR' => '800']),
            'domaines' => $this->op('3', '4783-1', '31', 30),
            'sans_nature' => $this->op('4', '4781-14', null, 7),
            'pec_orpheline' => $this->op('5', '4781-11', '81', 11, ['C_MDR' => '299', 'C_PCA' => '6102']),
            'transfert' => $this->op('6', '1812-201', null, 500, ['N_MATTIR' => 'M1', 'C_MDR' => '299']),
            'transfert_bis' => $this->op('7', '1812-201', null, 500, ['N_MATTIR' => 'M1', 'C_MDR' => '299', 'D_CPTA' => '06/01/2022']),
            'pec' => $this->op('8', '4781-11', '3', 500, ['N_MATTIR' => 'M1', 'C_MDR' => '299', 'C_PCA' => '6102', 'D_CPTA' => '07/01/2022']),
            'petrole' => $this->op('PETRO', '1812-219', null, 900),
            'inconnue' => $this->op('9', '4781-11', '99', 40),
            'controle' => $this->op('10', '4781-12', '81', 60),
            // Exercice antérieur : C_TYPNAT 22 dans Oracle, mais la table du groupe est 52.
            'anterieur' => $this->op('12', '4781-41', '81', 5, ['C_TYPNAT' => '22']),
        ];
    }

    protected function tearDown(): void
    {
        if ($this->connexion->isTransactionActive()) {
            $this->connexion->rollBack();
        }
        parent::tearDown();
    }

    public function testChaqueCasRecoitSonStatutSonCodeRfEtSaLigneSrot(): void
    {
        $this->service()->extraire($this->mois(1));

        self::assertSame($this->trier([
            '1' => 'RETENUE RF2 184',
            '10' => 'RETENUE RF2 184',
            '12' => 'RETENUE RF2 184',
            '2' => 'RETENUE RF5 185',
            '3' => 'RETENUE RF51 147',
            '4' => 'ECARTEE_SANS_NATURE',
            '5' => 'ECARTEE_PEC_TRANSFERT',
            '6' => 'RETENUE RF32 119',
            '7' => 'RETENUE RF137 200 SANS_PEC',
            '8' => 'ECARTEE_PEC_TRANSFERT',
            '9' => 'RETENUE RF137 200 NATURE_INCONNUE',
            'PETRO' => 'ECARTEE_PETROLE',
        ]), $this->etats());
        self::assertTrue((bool) $this->connexion->fetchOne("SELECT controle_contentieux FROM sof_fiscal_operation WHERE n_regl = '10'"));
        self::assertSame('ETAX', $this->connexion->fetchOne("SELECT mode_recouvrement FROM sof_fiscal_operation WHERE n_regl = '6'"));
        self::assertSame('NUMERAIRE', $this->connexion->fetchOne("SELECT mode_recouvrement FROM sof_fiscal_operation WHERE n_regl = '1'"));
        self::assertSame(
            '8',
            $this->connexion->fetchOne("SELECT p.n_regl FROM sof_fiscal_operation t JOIN sof_fiscal_operation p ON p.id = t.pec_id WHERE t.n_regl = '6'"),
        );
        self::assertSame(1, (int) $this->connexion->fetchOne('SELECT count(*) FROM sof_fiscal_operation WHERE pec_id IS NOT NULL'), 'Une prise en charge, un seul transfert.');
    }

    public function testExtraitEgalRetenuPlusEcarteEtLesAlertes(): void
    {
        $synthese = $this->service()->extraire($this->mois(1));

        self::assertSame(
            ['extrait' => '2673.00', 'retenu' => '1255.00', 'ecarte' => '1418.00', 'ecart' => '0.00', 'equilibre' => true],
            $synthese['conservation'],
        );
        self::assertSame(
            ['119' => '500.00', '147' => '30.00', '184' => '165.00', '185' => '20.00', '200' => '540.00'],
            $this->trier(array_column($synthese['par_ligne'], 'montant', 'ligne_srot')),
        );
        $genres = array_column($synthese['alertes'], 'nombre', 'genre');
        self::assertSame(1, $genres['nature_inconnue']);
        self::assertSame(1, $genres['sans_pec']);
        self::assertSame(1, $genres['controle_contentieux']);
        self::assertArrayHasKey('drhp_absent', $genres);
        self::assertFalse($synthese['a_recalculer']);
        self::assertSame([['52', '99']], array_map(
            static fn (array $n): array => [$n['table'], $n['nature']],
            $synthese['natures_a_verifier'],
        ));
    }

    public function testLeParametreExclutLesControlesEtLeTransfertDUnControle(): void
    {
        $this->oracle['01/2022'] += [
            'transfert_controle' => $this->op('20', '1812-201', null, 70, ['N_MATTIR' => 'M2', 'C_MDR' => '299']),
            'pec_controle' => $this->op('21', '4781-12', '81', 70, ['N_MATTIR' => 'M2', 'C_MDR' => '299', 'C_PCA' => '6102']),
        ];
        $this->parametre('exclure_controles_contentieux', 'oui');
        $this->service()->extraire($this->mois(1));

        $etats = $this->etats();
        self::assertSame('ECARTEE_CONTROLE', $etats['10']);
        self::assertSame('ECARTEE_CONTROLE', $etats['21']);
        self::assertSame('ECARTEE_CONTROLE', $etats['20'], 'Sinon il irait aux recettes à répartir.');
    }

    public function testLeTransfertDUneRecettePetroleEstEcarteAvecSaPriseEnCharge(): void
    {
        $this->oracle['01/2022'] += [
            'transfert_petrole' => $this->op('40', '1812-201', null, 800, ['N_MATTIR' => 'M4', 'C_MDR' => '399']),
            'pec_petrole' => $this->op('PEC-PETRO', '4781-11', '4', 800, ['N_MATTIR' => 'M4', 'C_MDR' => '399', 'C_PCA' => '6102']),
            'autre' => $this->op('41', '1812-201', null, 800, ['N_MATTIR' => 'M4', 'C_MDR' => '399', 'D_CPTA' => '09/01/2022']),
        ];
        $this->connexion->executeStatement('DELETE FROM sof_petrole_execution');
        $this->chainePetrole(['PETRO', 'PEC-PETRO']);
        $this->service()->extraire($this->mois(1));

        $etats = $this->etats();
        self::assertSame('ECARTEE_PETROLE', $etats['PEC-PETRO']);
        self::assertSame('ECARTEE_PETROLE', $etats['40'], 'Sinon la recette serait comptée aux impôts et au pétrole.');
        self::assertSame('RETENUE RF137 200 SANS_PEC', $etats['41'], 'Une prise en charge n’écarte qu’un transfert.');
    }

    public function testLArbreDesImpotsAdditionneSesSeulesLignes(): void
    {
        $service = $this->service();
        $service->extraire($this->mois(1));
        $arbre = $service->etatImpots($this->mois(1))['arbre'];
        $parRd = array_column($arbre, null, 'ligne_rd');

        self::assertArrayNotHasKey(15, $parRd, '« Recettes fiscales » contient les douanes.');
        self::assertSame(['185.00', 0, null], [$parRd[19]['montants'][0], $parRd[19]['niveau'], $parRd[19]['code']], 'B. Taxes sur biens et services.');
        self::assertSame(['165.00', 2, '184'], [$parRd[21]['montants'][0], $parRd[21]['niveau'], $parRd[21]['code']]);
        self::assertSame(['500.00', 0], [$parRd[34]['montants'][0], $parRd[34]['niveau']]);
        self::assertSame(41, count(array_filter(array_column($arbre, 'code'))));
    }

    public function testLeRapprochementDgiSeCommenteEtSeValide(): void
    {
        $rapprochement = fn (): RapprochementFiscalService => self::getContainer()->get(RapprochementFiscalService::class);
        $service = $this->service();
        $corps = ['periode_id' => $this->periode()];
        $this->assertRefus('n’est pas faite', fn () => $rapprochement()->valider($corps));
        $service->extraire($this->mois(1));
        $this->assertRefus('fichier DGI', fn () => $rapprochement()->valider($corps));
        $this->importerDgi([[1, 'ETAX', 184, 1000], [1, 'NUMERAIRE', 119, 200]]);
        $this->assertRefus('commentez', fn () => $rapprochement()->valider($corps));

        $etat = $rapprochement()->commenter($corps + ['mode' => 'NUMERAIRE', 'commentaire' => 'Décalage de caisse']);
        self::assertTrue($etat['ecarts_commentes']);
        $modes = array_column($etat['modes'], null, 'mode');
        self::assertSame(['235.00', '200.00', '35.00', 'Décalage de caisse'], [$modes['NUMERAIRE']['gespof'], $modes['NUMERAIRE']['dgi'], $modes['NUMERAIRE']['ecart'], $modes['NUMERAIRE']['commentaire']]);
        self::assertFalse($modes['AUTRE']['comparable'], 'Précomptes du Trésor : pour information.');
        $lignes = array_column($etat['lignes'], null, 'code');
        self::assertSame(['165.00', '1000.00', '-835.00'], [$lignes['184']['gespof'][0], $lignes['184']['dgi'][0], $lignes['184']['ecart'][0]]);

        self::assertTrue($rapprochement()->valider($corps)['valide']);
        $service->decider($this->mois(1), ['action' => 'ecarter', 'ids' => [$this->id('1')], 'motif' => 'Doublon']);
        $etat = $rapprochement()->obtenir($this->mois(1));
        self::assertSame([false, true], [$etat['valide'], $etat['a_revalider']], 'Les montants ont changé depuis la validation.');
    }

    public function testLesDecisionsSontConserveesALaRelance(): void
    {
        $service = $this->service();
        $service->extraire($this->mois(1));
        $plage = $this->mois(1);

        $this->assertRefus('motif', fn () => $service->decider($plage, ['action' => 'ecarter', 'ids' => [$this->id('1')]]));
        $service->decider($plage, ['action' => 'ecarter', 'ids' => [$this->id('1')], 'motif' => 'Doublon signalé']);
        $service->decider($plage, ['action' => 'desapparier', 'ids' => [$this->id('6')]]);
        // La prise en charge libérée revient au transfert suivant de même matricule et même montant.
        self::assertSame('RETENUE RF137 200 SANS_PEC', $this->etats()['6']);
        self::assertSame('RETENUE RF32 119', $this->etats()['7']);

        $service->decider($plage, ['action' => 'desapparier', 'ids' => [$this->id('7')]]);
        $candidats = $this->candidats($service, '6');
        self::assertSame(['8'], array_column($candidats, 'n_regl'));
        $service->decider($plage, ['action' => 'apparier', 'ids' => [$this->id('6')], 'pec_id' => $candidats[0]['id']]);

        $attendu = $this->etats();
        self::assertSame('ECARTEE_MOTIF', $attendu['1']);
        self::assertSame('RETENUE RF32 119', $attendu['6']);
        self::assertSame('RETENUE RF137 200 SANS_PEC', $attendu['7']);
        $service->extraire($plage);
        self::assertSame($attendu, $this->etats(), 'Relancer garde les décisions.');

        $service->decider($plage, ['action' => 'annuler', 'ids' => [$this->id('1'), $this->id('6'), $this->id('7')]]);
        self::assertSame('RETENUE RF2 184', $this->etats()['1']);
        self::assertSame(1, (int) $this->connexion->fetchOne(
            "SELECT count(*) FROM sof_journal_audit WHERE objet_type = 'fiscal_operation' AND action = 'ECARTER' AND objet_id = :id",
            ['id' => (string) $this->id('1')],
        ));
    }

    public function testUnTransfertDeFinDeMoisPrendUnePriseEnChargeDuMoisSuivant(): void
    {
        $this->oracle['02/2022'] = [
            'pec' => $this->op('30', '4781-11', '81', 500, ['N_MATTIR' => 'M1', 'C_MDR' => '299', 'C_PCA' => '6102', 'D_CPTA' => '02/02/2022']),
            'transfert' => $this->op('31', '1812-201', null, 500, ['N_MATTIR' => 'M1', 'C_MDR' => '299', 'D_CPTA' => '01/02/2022']),
        ];
        $service = $this->service();
        $service->extraire($this->mois(1));
        $service->extraire($this->mois(2));
        self::assertSame('RETENUE RF2 184', $this->etats()['31'], 'Appariée d’abord dans son mois.');
        self::assertSame([], $this->candidats($service, '7'), 'Prise : elle n’est plus proposée.');

        $service->decider($this->mois(2), ['action' => 'desapparier', 'ids' => [$this->id('31')]]);
        $candidats = $this->candidats($service, '7');
        self::assertSame([['30', true]], array_map(static fn (array $c): array => [$c['n_regl'], $c['mois_suivant']], $candidats));
        $service->decider($this->mois(1), ['action' => 'apparier', 'ids' => [$this->id('7')], 'pec_id' => $candidats[0]['id']]);
        self::assertSame('RETENUE RF2 184', $this->etats()['7']);

        $service->decider($this->mois(2), ['action' => 'annuler', 'ids' => [$this->id('31')]]);
        self::assertSame('RETENUE RF137 200 SANS_PEC', $this->etats()['31'], 'Déjà prise par janvier.');
        $service->extraire($this->mois(1));
        self::assertSame('RETENUE RF2 184', $this->etats()['7']);
    }

    public function testLaClotureAttendLaChainePetroleEtUnCalculAJour(): void
    {
        $service = $this->service();
        $service->extraire($this->mois(1));

        $this->connexion->executeStatement("UPDATE sof_petrole_operation SET statut = 'A_QUALIFIER'");
        $this->assertRefus('à qualifier', fn () => $service->cloturer($this->mois(1)));
        $this->connexion->executeStatement("UPDATE sof_petrole_operation SET statut = 'ECARTEE_MOTIF'");
        $this->assertRefus('la chaîne pétrole a changé', fn () => $service->cloturer($this->mois(1)));
        self::assertTrue($service->synthese($this->mois(1))['a_recalculer']);

        $resultat = $service->decider($this->mois(1), ['action' => 'recalculer']);
        self::assertSame(1, $resultat['nombre']);
        self::assertSame('RETENUE RF137 200 SANS_PEC', $this->etats()['PETRO'], 'Plus retenue par le pétrole : revient aux impôts.');

        self::getContainer()->get(ReferentielFiscalService::class)->modifier('natures', '52-81', ['code_rf' => 'RF32']);
        $this->assertRefus('le référentiel a changé', fn () => $service->cloturer($this->mois(1)));
        $service->decider($this->mois(1), ['action' => 'recalculer']);

        $this->connexion->executeStatement("UPDATE sof_petrole_execution SET date_fin = '2022-01-20'");
        $this->assertRefus('toute la période', fn () => $service->cloturer($this->mois(1)));
        $this->connexion->executeStatement("UPDATE sof_petrole_execution SET date_fin = '2022-01-31'");

        self::assertSame('CLOTUREE', $service->cloturer($this->mois(1))['execution']['statut']);
        $this->assertRefus('clôturée', fn () => $service->extraire($this->mois(1)));
        $this->assertRefus('clôturée', fn () => $service->decider($this->mois(1), ['action' => 'recalculer']));
        $this->assertRefus('clôturé', fn () => $service->ajuster(['annee' => 2022, 'mois' => 1, 'ligne_srot' => '184', 'montant' => '5', 'motif' => 'X']));
    }

    public function testLeReportSrotSuitLaChaineLesAjustementsEtLeDrhp(): void
    {
        $service = $this->service();
        $service->extraire($this->mois(1));
        $attendu = ['119' => '500.00', '147' => '30.00', '184' => '165.00', '185' => '20.00'];
        self::assertSame($attendu, $this->srot(1), 'Ligne 200 à zéro : le montant DRHP n’est pas saisi.');

        self::getContainer()->get(DgiDrhpService::class)->enregistrer(2022, [['mois' => 1, 'montant_fcfa' => '1000', 'justificatif' => 'Note DRHP']]);
        self::assertSame($attendu + ['200' => '1000.00'], $this->srot(1));
        self::assertSame('1000.00', self::getContainer()->get(DgiDrhpService::class)->obtenir(2022)['mois'][0]['fcfa'], 'La saisie DRHP survit au recalcul.');
        $service->extraire($this->mois(1));
        self::assertSame('1000.00', $this->srot(1)['200']);
        self::getContainer()->get(DgiDrhpService::class)->enregistrer(2022, [['mois' => 1, 'montant_fcfa' => '1000'], ['mois' => 2, 'montant_fcfa' => '7']]);
        self::assertSame('Note DRHP', $this->connexion->fetchOne("SELECT motif FROM sof_fiscal_saisie WHERE genre = 'DRHP' AND mois = 1"), 'Mois inchangé : motif gardé.');

        $this->assertRefus('motif', fn () => $service->ajuster(['annee' => 2022, 'mois' => 1, 'ligne_srot' => '184', 'montant' => '35']));
        $this->assertRefus('ligne des impôts', fn () => $service->ajuster(['annee' => 2022, 'mois' => 1, 'ligne_srot' => '300', 'montant' => '35', 'motif' => 'X']));
        $service->ajuster(['annee' => 2022, 'mois' => 1, 'ligne_srot' => '184', 'montant' => '35', 'motif' => 'Recette oubliée']);
        self::assertSame('200.00', $this->srot(1)['184']);
        $ligne = $this->ligne($service, '184');
        self::assertSame(['165.00', '35.00', '200.00'], [$ligne['calcule'][0], $ligne['ajustement'][0], $ligne['total'][0]]);
        self::assertSame('RF2', $ligne['detail'][0]['code_rf']);
        self::assertSame('81', $ligne['detail'][0]['natures'][0]['nature']);
        $service->ajuster(['annee' => 2022, 'mois' => 1, 'ligne_srot' => '184', 'montant' => '0', 'motif' => 'Erreur']);
        self::assertSame('165.00', $this->srot(1)['184']);

        $this->parametre('source_ligne_a_repartir', 'CHAINE');
        $service->reporterSrot([2022]);
        self::assertSame('540.00', $this->srot(1)['200']);
        $aRepartir = $service->etatImpots($this->mois(1))['a_repartir'];
        self::assertSame(['1000.00', '540.00', '460.00'], [$aRepartir['drhp'][0], $aRepartir['calcule'][0], $aRepartir['ecart'][0]]);
    }

    public function testLaRepriseGardeLeTotalDesMoisDejaSaisis(): void
    {
        foreach (['184' => 700, '200' => 50] as $code => $montant) {
            $this->connexion->insert('sof_montant_mensuel', ['exercice_annee' => 2022, 'sens' => 'RECETTE', 'rubrique_code' => (string) $code, 'mois' => 1, 'origine' => 'MANUEL', 'montant' => $montant]);
        }
        $this->connexion->insert('sof_ligne_flechee', ['source_table' => 'dgi', 'source_id' => '184#1', 'periode_id' => $this->periode(), 'sens' => 'RECETTE', 'rubrique_code' => '184', 'mois' => 1, 'montant' => 300]);
        self::getContainer()->get(RdModelCumulService::class)->recalculerAuto(2022);
        $avant = $this->srot(1);
        self::assertSame(['184' => '1000.00', '200' => '50.00'], $avant, 'Saisie manuelle + fichier DGI.');

        // Migration antérieure à la colonne « sens » : ni la valeur, ni l'unicité par sens.
        $this->connexion->executeStatement('CREATE UNIQUE INDEX uniq_avant_sens ON sof_montant_mensuel (exercice_annee, rubrique_code, mois, origine)');
        foreach (['sof_ligne_flechee', 'sof_montant_mensuel'] as $table) {
            $this->connexion->executeStatement("ALTER TABLE $table ALTER sens SET DEFAULT 'RECETTE'");
        }
        self::assertGreaterThan(0, $this->executer(Version20261218150000::class));
        self::assertSame($avant, $this->srot(1), 'La migration ne change aucun total.');
        self::assertSame(0, $this->executer(Version20261218150000::class), 'Rejouée : rien ne change.');
        self::assertSame(0, (int) $this->connexion->fetchOne("SELECT count(*) FROM sof_montant_mensuel WHERE exercice_annee = 2022 AND origine = 'MANUEL'"));

        $service = $this->service();
        $service->extraire($this->mois(1));
        self::assertSame('1000.00', $this->srot(1)['184'], 'Extraire après coup ne change pas le total repris.');
        self::assertSame('50.00', $this->srot(1)['200'], 'Recettes à répartir : repris comme montant DRHP.');
        $ligne = $this->ligne($service, '184');
        self::assertSame(['165.00', '1000.00', '1000.00'], [$ligne['calcule'][0], $ligne['reprise'][0], $ligne['total'][0]]);

        $service->ajuster(['action' => 'lever_reprise', 'annee' => 2022, 'mois' => 1, 'ligne_srot' => '184', 'motif' => 'Chaîne vérifiée']);
        self::assertSame('165.00', $this->srot(1)['184']);
    }

    public function testLeFichierDgiNAlimentePasLaSrot(): void
    {
        $service = $this->service();
        $service->extraire($this->mois(1));
        $avant = $this->srot(1);
        $this->importerDgi([[1, 'ETAX', 184, 450], [1, 'NUMERAIRE', 184, 165]]);
        self::assertSame($avant, $this->srot(1), 'Pas de double compte.');

        $controles = $service->etatImpots($this->mois(1))['controles'];
        $modes = array_column($controles['modes'], null, 'mode');
        self::assertSame(['1000.00', '450.00', '550.00'], [$modes['ETAX']['gespof'][0], $modes['ETAX']['dgi'][0], $modes['ETAX']['ecart'][0]]);
        self::assertSame('715.00', $controles['impot_rd']['gespof'][0], 'Ligne 106 = total des lignes d’impôts reportées.');
        self::assertSame('615.00', $controles['impot_rd']['dgi'][0]);
    }

    public function testLImportDuFichierDgiRemplaceLesMoisDuFichierEtAlimenteLeRapprochement(): void
    {
        $base = fn (): array => array_map('strval', $this->connexion->fetchAllKeyValue(
            "SELECT p.mois || ' ' || r.rubrique_code || ' ' || r.mode, r.montant FROM sof_recette_fiscale_mode r
             JOIN sof_periode p ON p.id = r.periode_id WHERE p.exercice_annee = 2022 ORDER BY 1",
        ));

        $resultat = $this->importerDgi([[1, 'ETAX', 184, 1234567], [1, 'etax', 184, 3], [1, 'BANCAIRE', 119, 10.5], [2, 'SWIFT', 184, 7]]);
        self::assertSame('Fichier DGI importé : janvier, février 2022.', $resultat['message']);
        self::assertSame(['1 119 BANCAIRE' => '10.50', '1 184 ETAX' => '1234570.00', '2 184 SWIFT' => '7.00'], $base());

        $this->importerDgi([[1, 'ETAX', 184, 100]]);
        self::assertSame(['1 184 ETAX' => '100.00', '2 184 SWIFT' => '7.00'], $base(), 'Janvier remplacé, février intact.');
        $rapprochement = self::getContainer()->get(RapprochementFiscalService::class)->obtenir($this->mois(1));
        self::assertTrue($rapprochement['fichier_dgi']);
        self::assertSame('100.00', array_column($rapprochement['modes'], null, 'mode')['ETAX']['dgi']);

        try {
            $this->importerDgi([[1, 'ETAX', 184, 5], [1, 'CHEQUE', 184, 5], [1, 'ETAX', 300, 5], [1, 'ETAX', 184, 'abc'], [3, 'ETAX', 184, 5]]);
            self::fail('Fichier en erreur accepté.');
        } catch (DonneesInvalidesException $e) {
            self::assertStringContainsString('ligne 3 : mode invalide', $e->getMessage());
            self::assertStringContainsString('ligne 4 : « 300 »', $e->getMessage());
            self::assertStringContainsString('ligne 5 : montant illisible', $e->getMessage());
        }
        self::assertSame('100.00', $base()['1 184 ETAX'], 'Rien n’est écrit si une ligne est en erreur.');
    }

    public function testLesFiltresDesOperations(): void
    {
        $service = $this->service();
        $service->extraire($this->mois(1));
        $numeros = function (array $requete) use ($service): array {
            $liste = array_column($service->operations($this->mois(1), $requete)['lignes'], 'n_regl');
            sort($liste, \SORT_STRING);

            return $liste;
        };

        self::assertSame(['4', '5', '8', 'PETRO'], $numeros(['statut' => 'ECARTEES']));
        self::assertSame(['1', '10', '12'], $numeros(['ligne_srot' => '184']));
        self::assertSame(['7'], $numeros(['anomalie' => 'SANS_PEC']));
        self::assertSame(['6', '7', '8'], $numeros(['recherche' => 'm1']));
        self::assertSame(['3'], $numeros(['groupe' => 'DOMAINES']));
        $page = $service->operations($this->mois(1), ['par_page' => 10, 'page' => 9, 'tri' => 'montant', 'ordre' => 'desc']);
        self::assertSame([12, 2, 2], [$page['total'], $page['page'], $page['pages']]);
        self::assertSame('2673.00', $page['montant']);
    }

    public function testLePrechargementRefaitLeCalculFaitAvantLePetrole(): void
    {
        $this->connexion->executeStatement('DELETE FROM sof_petrole_execution');
        $service = $this->service();
        $service->extraire($this->mois(1));
        self::assertStringStartsWith('RETENUE', $this->etats()['PETRO'], 'Sans pétrole : comptée dans les impôts.');
        self::assertNull($service->recalculerApresPetrole($this->mois(1)), 'Pétrole pas encore extrait.');

        $this->chainePetrole(['PETRO']);
        $prechargeur = self::getContainer()->get(PrechargeurTraitementsMois::class);
        $resultat = $prechargeur->precharger(PrechargeurTraitementsMois::FISCAL, $this->mois(1));

        self::assertSame('Recalculé après l’extraction du pétrole : 1 opération(s) modifiée(s).', $resultat['message']);
        self::assertSame('ECARTEE_PETROLE', $this->etats()['PETRO']);
        self::assertFalse($service->synthese($this->mois(1))['a_recalculer']);
        self::assertStringStartsWith('Déjà en base', $prechargeur->precharger(PrechargeurTraitementsMois::FISCAL, $this->mois(1))['message']);
    }

    // ------------------------------------------------------------------ outils

    private function service(): TraitementFiscalService
    {
        if (!$this->oracleBranche) {
            $oracle = $this->createMock(ScriptPoolSof::class);
            $oracle->method('extraireRecettesFiscalesTraitement')->willReturnCallback(
                fn (string $debut): array => array_values($this->oracle[substr($debut, 3)] ?? []),
            );
            self::getContainer()->set(ScriptPoolSof::class, $oracle);
            $this->oracleBranche = true;
        }

        return self::getContainer()->get(TraitementFiscalService::class);
    }

    /**
     * @param array<string, string> $autres
     *
     * @return array<string, mixed>
     */
    private function op(string $regl, string $compte, ?string $nature, int $montant, array $autres = []): array
    {
        return $autres + [
            'C_PCA' => '1140', 'D_CPTA' => '05/01/2022', 'N_REGL' => $regl, 'N_LIG_R' => '1', 'N_MATTIR' => 'X'.$regl,
            'L_NP' => 'Contribuable '.$regl, 'C_IT' => $compte, 'C_TYPNAT' => '52', 'C_NAT' => $nature,
            'M_REGL' => (string) $montant, 'C_NOP' => 'N', 'C_MDR' => '0',
        ];
    }

    private function mois(int $mois): PlageDates
    {
        $debut = new \DateTimeImmutable(sprintf('2022-%02d-01', $mois));

        return new PlageDates($debut, $debut->modify('last day of this month'));
    }

    private function periode(): int
    {
        return (int) $this->connexion->fetchOne('SELECT id FROM sof_periode WHERE exercice_annee = 2022 AND mois = 1');
    }

    /**
     * @param list<string> $nRegl règlements retenus par la chaîne pétrole de janvier
     */
    private function chainePetrole(array $nRegl): void
    {
        $id = (int) $this->connexion->fetchOne(
            "INSERT INTO sof_petrole_execution (date_debut, date_fin, statut, extrait_le, paiements_beac)
             VALUES ('2022-01-01', '2022-01-31', 'OUVERTE', NOW(), '[]') RETURNING id",
        );
        foreach ($nRegl as $n) {
            $this->connexion->insert('sof_petrole_operation', [
                'execution_id' => $id, 'cle' => 'P|'.$n, 'd_cpta' => '2022-01-05', 'n_regl' => $n, 'compte' => '1812-219', 'montant' => 900, 'statut' => 'RETENUE',
            ]);
        }
    }

    private function parametre(string $cle, string $valeur): void
    {
        $this->connexion->update('sof_fiscal_parametre', ['valeur' => $valeur], ['cle' => $cle]);
    }

    /**
     * @return array<int|string, string> « STATUT RF ligne anomalie » par n° de règlement
     */
    private function etats(): array
    {
        $out = [];
        foreach ($this->connexion->fetchAllAssociative('SELECT n_regl, statut, code_rf, ligne_srot, anomalie FROM sof_fiscal_operation') as $l) {
            $out[(string) $l['n_regl']] = implode(' ', array_filter([$l['statut'], $l['code_rf'], $l['ligne_srot'], $l['anomalie']]));
        }

        return $this->trier($out);
    }

    /**
     * @return array<int|string, string> montants du RD Model (AUTO + MANUEL) par code
     */
    private function srot(int $mois): array
    {
        return $this->trier($this->connexion->fetchAllKeyValue(
            "SELECT rubrique_code, sum(montant) FROM sof_montant_mensuel
             WHERE exercice_annee = 2022 AND mois = :mois AND origine IN ('AUTO', 'MANUEL') GROUP BY 1 HAVING sum(montant) <> 0",
            ['mois' => $mois],
        ));
    }

    /**
     * @return array<string, mixed>
     */
    private function ligne(TraitementFiscalService $service, string $code): array
    {
        return array_column($service->etatImpots($this->mois(1))['lignes'], null, 'code')[$code];
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function candidats(TraitementFiscalService $service, string $nRegl): array
    {
        $lignes = $service->appariements($this->mois(1), ['vue' => 'sans_pec'])['lignes'];

        return array_column($lignes, null, 'n_regl')[$nRegl]['candidats'];
    }

    private function id(string $nRegl): int
    {
        return (int) $this->connexion->fetchOne('SELECT id FROM sof_fiscal_operation WHERE n_regl = :n', ['n' => $nRegl]);
    }

    private function assertRefus(string $message, callable $action): void
    {
        try {
            $action();
        } catch (DonneesInvalidesException $e) {
            self::assertStringContainsString($message, $e->getMessage());

            return;
        }
        self::fail(sprintf('Un refus est attendu (%s).', $message));
    }

    /**
     * @param array<int|string, string> $valeurs
     *
     * @return array<int|string, string>
     */
    private function trier(array $valeurs): array
    {
        ksort($valeurs, \SORT_STRING);

        return $valeurs;
    }

    /**
     * Dépose un fichier DGI comme depuis la page : aperçu, puis validation.
     *
     * @param list<array{int, string, int|string, int|float|string}> $lignes
     *
     * @return array<string, mixed>
     */
    private function importerDgi(array $lignes): array
    {
        $moteur = self::getContainer()->get(ImportExcelMoteur::class);
        $apercu = $moteur->apercu('dgi-rapprochement', new UploadedFile($this->fichierDgi($lignes), 'dgi.xlsx', null, null, true), $this->periode());
        $resultat = $moteur->valider('dgi-rapprochement', (string) $apercu['jeton'], $this->periode());
        // Copie du fichier déposé : hors transaction, à retirer.
        array_map('unlink', glob(self::getContainer()->getParameter('kernel.project_dir').'/var/sof-depot-excel/dgi-rapprochement/'.$resultat['id'].'.*') ?: []);

        return $resultat;
    }

    /**
     * @param list<array{int, string, int|string, int|float|string}> $lignes montants affichés à l'anglaise (1,234,567)
     */
    private function fichierDgi(array $lignes): string
    {
        $classeur = new Spreadsheet();
        $feuille = $classeur->getActiveSheet();
        $feuille->fromArray(['MOIS', 'MODE', 'CODE_SROT', 'MONTANT']);
        $feuille->fromArray($lignes, null, 'A2');
        $feuille->getStyle('D2:D'.(count($lignes) + 1))->getNumberFormat()->setFormatCode('#,##0.##');
        $chemin = sys_get_temp_dir().\DIRECTORY_SEPARATOR.'sof_test_dgi_'.bin2hex(random_bytes(4)).'.xlsx';
        (new Xlsx($classeur))->save($chemin);

        return $chemin;
    }

    /**
     * @param class-string<AbstractMigration> $classe
     */
    private function executer(string $classe): int
    {
        require_once dirname(__DIR__, 3).'/migrations/'.substr((string) strrchr($classe, '\\'), 1).'.php';
        $migration = new $classe($this->connexion, new NullLogger());
        $migration->up(new Schema());
        $lignes = 0;
        foreach ($migration->getSql() as $requete) {
            $lignes += (int) $this->connexion->executeStatement($requete->getStatement(), $requete->getParameters(), $requete->getTypes());
        }

        return $lignes;
    }
}
