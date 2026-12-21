<?php

declare(strict_types=1);

namespace App\Tests\Module\ServiceOperationsFinancieres;

use App\Module\ServiceOperationsFinancieres\Commun\Oracle\ScriptPoolSof;
use App\Module\ServiceOperationsFinancieres\Commun\Prechargement\Service\PrechargeurTraitementsMois;
use App\Module\ServiceOperationsFinancieres\Commun\Support\PlageDates;
use App\Module\ServiceOperationsFinancieres\Recettes\Correspondants\CorrespondantsService;
use App\Module\ServiceOperationsFinancieres\Recettes\Correspondants\TraitementCorrespondantsCalcul as Calcul;
use App\Module\ServiceOperationsFinancieres\Recettes\Correspondants\TraitementCorrespondantsController;
use App\Module\ServiceOperationsFinancieres\Recettes\Correspondants\TraitementCorrespondantsService;
use App\Module\ServiceOperationsFinancieres\Referentiels\Service\ReferentielCorrespondantsService;
use App\Shared\Exception\DonneesInvalidesException;
use App\Shared\ExternalSource\DatabaseReader;
use Doctrine\DBAL\Connection;
use Doctrine\DBAL\Schema\Schema;
use Doctrine\ORM\EntityManagerInterface;
use DoctrineMigrations\Version20261221150000;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use Psr\Log\NullLogger;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\HttpFoundation\File\UploadedFile;
use Symfony\Component\Security\Http\Attribute\IsGranted;

/**
 * Chaîne des correspondants sur un jeu construit à la main, une ligne par cas (Oracle simulé, transaction
 * annulée) : statuts, lecture mois par mois, décisions conservées, clôture, fichier DSI, report SROT.
 */
final class TraitementCorrespondantsTest extends KernelTestCase
{
    private Connection $connexion;

    /** @var array<int, list<array{0: string, 1: string, 2: int}>> mois → sens, compte, montant */
    private array $oracle = [];

    /** @var list<array<string, mixed>> paramètres des lectures de montants */
    private array $lectures = [];

    protected static function getKernelClass(): string
    {
        return \App\Kernel::class;
    }

    protected function setUp(): void
    {
        self::bootKernel();
        $lecteur = $this->createMock(DatabaseReader::class);
        $lecteur->method('executeQuery')->willReturnCallback(function (string $sql, array $params = []): array {
            if (str_contains($sql, 'GTR.VBAL')) {
                return array_map(static fn (string $c): array => ['COMPTE' => $c, 'LIBELLE' => 'ORACLE '.$c], array_values($params));
            }
            if (isset($params['compte'])) {
                return [['POSTE' => '1140', 'NUMERO_REGLEMENT' => '12', 'MONTANT' => '60'], ['POSTE' => '1140', 'NUMERO_REGLEMENT' => '13', 'MONTANT' => '40.5']];
            }
            $this->lectures[] = $params;
            $mois = (int) substr((string) $params['d_debut'], 3, 2);

            return array_map(static fn (array $l): array => ['COMPTE' => $l[1], 'SENS' => $l[0], 'NB_LIGNES' => 2, 'MONTANT' => (string) $l[2]], $this->oracle[$mois] ?? []);
        });
        self::getContainer()->set(ScriptPoolSof::class, new ScriptPoolSof($lecteur));

        $this->connexion = self::getContainer()->get(EntityManagerInterface::class)->getConnection();
        $this->connexion->beginTransaction();
        foreach (['execution', 'parametre', 'racine', 'compte', 'categorie'] as $table) {
            $this->connexion->executeStatement('DELETE FROM sof_correspondant_'.$table);
        }
        $this->connexion->executeStatement("DELETE FROM sof_compte_extraction WHERE famille IN ('PETROLE', 'DOUANE')");
        foreach ([['PETROLE', '4751-101'], ['DOUANE', '4663-218']] as [$famille, $compte]) {
            $this->connexion->executeStatement(
                "INSERT INTO sof_compte_extraction (famille, compte, libelle, bancaire_seulement, actif, ordre, cree_le) VALUES (:f, :c, 'Essai', false, true, 0, NOW())",
                ['f' => $famille, 'c' => $compte],
            );
        }
        require_once \dirname(__DIR__, 3).'/migrations/Version20261221150000.php';
        $migration = new Version20261221150000($this->connexion, new NullLogger());
        $migration->up(new Schema());
        foreach ($migration->getSql() as $requete) {
            $this->connexion->executeStatement($requete->getStatement());
        }
        $this->connexion->executeStatement("INSERT INTO sof_exercice (annee, balance_initiale, prefixe_ad, delai_arriere_jours, statut) VALUES (2032, 0, 32, 0, 'ouvert')");
        foreach ([1, 2] as $mois) {
            $this->connexion->executeStatement("INSERT INTO sof_periode (exercice_annee, mois, statut) VALUES (2032, :m, 'ouverte')", ['m' => $mois]);
        }
        $this->oracle = [
            1 => [
                ['RECETTE', '4443-001', 1000], ['DEPENSE', '4443-001', 400],          // agences comptables : AZ, AJ
                ['DEPENSE', '4663-278', 30], ['DEPENSE', '4663-271', 20],             // lignes propres : AS, AT
                ['DEPENSE', '4444-310', 5], ['RECETTE', '4444-310', 6],               // fonds communs : AU, AAE
                ['DEPENSE', '4701-524', 900],                                         // avances au budget : hors SROT
                ['DEPENSE', '4742-101', 70],                                          // sous-compte d'une racine : hors SROT
                ['RECETTE', '4751-101', 5000],                                        // compte pétrole
            ],
            2 => [['RECETTE', '4443-001', 200]],
        ];
    }

    protected function tearDown(): void
    {
        if ($this->connexion->isTransactionActive()) {
            $this->connexion->rollBack();
        }
        parent::tearDown();
    }

    public function testChaqueCasRecoitSonStatutEtSaLigne(): void
    {
        $this->oracle[1][] = ['DEPENSE', '4443-999', 11]; // nouveau compte
        $synthese = $this->service()->extraire($this->plage(1));

        self::assertSame([
            'DEPENSE 4443-001 RETENU AJ', 'DEPENSE 4443-999 A_CLASSER', 'DEPENSE 4444-310 RETENU AU', 'DEPENSE 4663-271 RETENU AT', 'DEPENSE 4663-278 RETENU AS',
            'DEPENSE 4701-524 HORS_SROT', 'DEPENSE 4742-101 HORS_SROT', 'RECETTE 4443-001 RETENU AZ', 'RECETTE 4444-310 RETENU AAE', 'RECETTE 4751-101 SUIVI_AILLEURS',
        ], $this->statuts());
        $lignes = array_column($this->service()->montants($this->plage(1), ['par_page' => 50])['lignes'], null, 'compte');
        self::assertSame('Comptées dans Dépenses › Avances au budget', $lignes['4701-524']['explication']);
        self::assertSame('CREDITS DELEGUES', $lignes['4742-101']['categorie']);
        self::assertSame('Recettes pétrolières', $lignes['4751-101']['explication']);

        // Extrait = retenu + hors SROT + suivi ailleurs + à classer + écarté.
        foreach ($synthese['sens'] as $s) {
            self::assertTrue($s['conservation']['equilibre'], $s['sens']);
        }
        self::assertSame('6006.00', $synthese['sens'][0]['extrait']);
        self::assertSame('1436.00', $synthese['sens'][1]['extrait']);

        $aClasser = $this->service()->comptesAClasser($this->plage(1))['lignes'];
        self::assertCount(1, $aClasser);
        self::assertSame(['4443-999', 'ORACLE 4443-999', 'Agences Comptables', '11.00'], [
            $aClasser[0]['compte'], $aClasser[0]['libelle'], $aClasser[0]['categorie_proposee']['libelle'], $aClasser[0]['depenses'],
        ]);
    }

    public function testSeulsLesComptesDuReferentielEtLesRacinesSurveilleesSontLus(): void
    {
        $this->service()->extraire($this->plage(1));

        self::assertCount(1, $this->lectures);
        self::assertSame(['01/01/2032', '31/01/2032'], [$this->lectures[0]['d_debut'], $this->lectures[0]['d_fin']]);
        $prefixes = array_filter($this->lectures[0], static fn (string $c): bool => str_starts_with($c, 'prefixe_'), \ARRAY_FILTER_USE_KEY);
        $comptes = array_filter($this->lectures[0], static fn (string $c): bool => str_starts_with($c, 'compte_'), \ARRAY_FILTER_USE_KEY);
        self::assertContains('4443-%', $prefixes);
        self::assertContains('4742-%', $prefixes);
        self::assertContains('1812-201', $comptes);
        self::assertNotContains('1812-219', $comptes, 'Racine 1812 non surveillée : compte inconnu non extrait.');
        self::assertNotContains('1812-%', $prefixes);
        self::assertNotContains('4443-001', $comptes, 'Déjà lu avec sa racine.');
    }

    public function testSeulsLesMoisAbsentsEtLeMoisAfficheSontLus(): void
    {
        $lus = fn (): array => array_map(static fn (array $l): string => $l['d_debut'].'-'.$l['d_fin'], array_splice($this->lectures, 0));
        $this->service()->extraire($this->plage(2, 15));
        self::assertSame(['01/01/2032-31/01/2032', '01/02/2032-15/02/2032'], $lus());

        $this->service()->extraire($this->plage(2));
        self::assertSame(['01/02/2032-29/02/2032'], $lus(), 'Janvier est déjà lu.');

        // Mois suivant : février, complet, n'est pas relu.
        $this->service()->extraire($this->plage(3));
        self::assertSame(['01/03/2032-31/03/2032'], $lus());

        $fin = new \DateTimeImmutable('2032-03-20');
        self::assertSame([3 => '2032-03-20'], Calcul::moisALire([1 => '2032-01-31', 2 => '2032-02-29'], 0, $fin));
        self::assertSame([2 => '2032-02-29', 3 => '2032-03-20'], Calcul::moisALire([1 => '2032-01-31', 2 => '2032-02-10'], 0, $fin));
        self::assertSame([], Calcul::moisALire([1 => '2032-01-31'], 1, new \DateTimeImmutable('2032-01-31')), 'Mois clôturé.');
    }

    public function testLePrechargementNeRelitPasUnMoisDejaEnBase(): void
    {
        $prechargeur = self::getContainer()->get(PrechargeurTraitementsMois::class);
        $precharger = fn (int $mois): string => $prechargeur->precharger(PrechargeurTraitementsMois::CORRESPONDANTS, $this->plage($mois))['message'];
        self::assertStringContainsString('ligne(s) enregistrée(s)', $precharger(1));
        self::assertStringStartsWith('Déjà en base', $precharger(1));
        self::assertStringContainsString('ligne(s) enregistrée(s)', $precharger(2));
        self::assertCount(2, $this->lectures);
    }

    public function testLeReportNeRemplaceQueLaPartDesCorrespondants(): void
    {
        foreach ([['dep_auto_ordonnances', 'DEPENSE', 'AJ', 7], ['dep_auto_correspondants', 'DEPENSE', 'AJ', 399], ['corr_recettes', 'RECETTE', 'AZ', 1000]] as [$source, $sens, $code, $montant]) {
            $this->connexion->insert('sof_ligne_flechee', [
                'source_table' => $source, 'source_id' => $code, 'periode_id' => $this->periode(), 'sens' => $sens, 'rubrique_code' => $code, 'mois' => 1, 'montant' => $montant,
            ]);
        }
        $ecarts = $this->service()->extraire($this->plage(1))['extraction']['ecarts_srot'];

        self::assertSame(['DEPENSE AJ 407.00', 'DEPENSE AS 30.00', 'DEPENSE AT 20.00', 'DEPENSE AU 5.00', 'RECETTE AAE 6.00', 'RECETTE AZ 1000.00'], $this->srot());
        self::assertContains(['sens' => 'DEPENSE', 'code' => 'AJ', 'mois' => 1, 'avant' => '399.00', 'apres' => '400.00'], $ecarts);
        self::assertNotContains('AZ', array_column($ecarts, 'code'), 'Inchangé : pas listé.');

        // L'ancien calcul n'écrit plus sa part : elle compterait deux fois.
        try {
            self::getContainer()->get(CorrespondantsService::class)->recalculerRecettes($this->periode());
        } catch (DonneesInvalidesException) {
            // Aucun fichier DSI : rien à recalculer.
        }
        self::assertSame(1, (int) $this->connexion->fetchOne("SELECT count(DISTINCT source_table) FROM sof_ligne_flechee WHERE periode_id = :p AND rubrique_code = 'AZ'", ['p' => $this->periode()]));

        $etat = array_column($this->service()->etatSrot($this->plage(1))['etats'], null, 'sens');
        $recettes = array_column($etat['RECETTE']['lignes'], 'total', 'code');
        self::assertSame(['AZ', 'AAA', 'AAB', 'AAC', 'AAD', 'AAH', 'AAE', 'AAF', 'AAG'], array_keys($recettes), 'Toutes les lignes, dans l’ordre de la nomenclature.');
        self::assertSame(['1000.00', '0.00'], [$recettes['AZ'], $recettes['AAF']]);
        self::assertSame('0.00', array_column($etat['DEPENSE']['lignes'], 'total', 'code')['W']);
        self::assertSame(['900.00', '70.00'], array_column($etat['DEPENSE']['hors_srot'], 'total'));
    }

    public function testLesDecisionsSontConserveesALaRelance(): void
    {
        $service = $this->service();
        $service->extraire($this->plage(1));
        $id = $this->id('4663-278');
        $this->assertRefus('motif', fn () => $service->decider($this->plage(1), ['action' => 'ecarter', 'ids' => [$id]]));
        $service->decider($this->plage(1), ['action' => 'ecarter', 'ids' => [$id], 'motif' => 'Saisi deux fois']);
        self::assertNotContains('DEPENSE AS 30.00', $this->srot());

        $this->oracle[1][2][2] = 35;
        $service->extraire($this->plage(1));
        $l = $service->montants($this->plage(1), ['compte' => '4663-278'])['lignes'][0];
        self::assertSame(['35.00', 'ECARTE', 'Saisi deux fois'], [$l['montant'], $l['statut']['code'], $l['motif_ecart']]);
        $service->decider($this->plage(1), ['action' => 'annuler', 'ids' => [$l['id']]]);
        self::assertContains('DEPENSE AS 35.00', $this->srot());
    }

    public function testLaClotureAttendLeClassementEtLaVerificationDuDoubleSuivi(): void
    {
        $service = $this->service();
        $this->oracle[1][] = ['RECETTE', '4443-999', 11];
        $this->oracle[1][] = ['RECETTE', '4663-218', 3]; // RUSID, suivi aussi par les douanes
        $service->extraire($this->plage(1));
        $bloquantes = array_column($service->synthese($this->plage(1))['alertes'], 'bloquante', 'genre');
        self::assertSame(['source_non_confirmee' => false, 'a_classer' => true, 'double_suivi' => false], $bloquantes);
        $this->assertRefus('1 compte(s) restent à classer', fn () => $service->cloturer($this->plage(1), []));

        $categorie = $service->comptesAClasser($this->plage(1))['lignes'][0]['categorie_proposee']['id'];
        $service->decider($this->plage(1), ['action' => 'classer', 'compte' => '4443-999', 'categorie' => $categorie]);
        self::assertContains('RECETTE 4443-999 RETENU AZ', $this->statuts());
        self::assertSame('ORACLE 4443-999', $this->referentiel()->detail('comptes', '4443-999')['libelle']);

        $this->assertRefus('double comptage (4663-218)', fn () => $service->cloturer($this->plage(1), []));
        $this->assertRefus('dernier jour', fn () => $service->cloturer($this->plage(1, 20), ['double_comptage_verifie' => true]));
        self::assertSame(1, $service->cloturer($this->plage(1), ['double_comptage_verifie' => true])['execution']['mois_cloture']);

        // Clôturé : ni relu, ni modifié, même si le référentiel change.
        $this->assertRefus('clôturé', fn () => $service->extraire($this->plage(1)));
        $id = $this->id('4663-278');
        $this->assertRefus('janvier est clôturé', fn () => $service->decider($this->plage(1), ['action' => 'ecarter', 'ids' => [$id], 'motif' => 'X']));
        $this->referentiel()->modifier('comptes', '4663-278', ['ligne_depenses' => 'AV']);
        $this->lectures = [];
        $service->extraire($this->plage(2));
        self::assertCount(1, $this->lectures, 'Janvier n’est pas relu.');
        self::assertContains('DEPENSE 4663-278 RETENU AS', $this->statuts());
    }

    public function testUnChangementDuReferentielDemandeUnRecalcul(): void
    {
        $service = $this->service();
        $service->extraire($this->plage(1));
        self::assertFalse($service->synthese($this->plage(1))['a_recalculer']);
        $this->referentiel()->modifier('comptes', '4663-278', ['ligne_depenses' => 'AV']);
        self::assertTrue($service->synthese($this->plage(1))['a_recalculer']);
        $this->assertRefus('recalculez', fn () => $service->cloturer($this->plage(1), []));
        $service->decider($this->plage(1), ['action' => 'recalculer']);
        self::assertContains('DEPENSE AV 30.00', $this->srot());
        self::assertCount(1, $this->lectures, 'Oracle n’est pas relu.');
    }

    public function testLeFichierDsiEstLuEnMillionsAvecSesDeuxFeuillesEtSertDeControle(): void
    {
        $service = $this->service();
        $service->enregistrerReglages(['source_montants' => 'DSI']);
        $this->assertRefus('Aucun fichier DSI', fn () => $service->extraire($this->plage(1)));
        self::getContainer()->get(CorrespondantsService::class)->importerExcel($this->fichierDsi([
            // Colonnes « 1 » à « 12 » dans une feuille, « M01 » à « M12 » dans l'autre ; ligne de total ignorée.
            'RECETTES' => [['CATÉGORIE', 'C_IT', 'LIBELLÉ', '1', '2'], ['Agences Comptables', '4443-001', 'AC', 0.1, 0.0002], ['Total', null, null, 0.1, 0.0002]],
            'DEPENSES' => [['CATÉGORIE', 'C_IT', 'LIBELLÉ', 'M01', 'M02'], ['Fonds Divers', '4663-278', 'FC', 0.00003, 0], ['CREDITS DELEGUES', '4742-', 'CD', 0.00007, 0]],
        ]), $this->periode());

        $synthese = $service->extraire($this->plage(1));
        self::assertSame('DSI', $synthese['execution']['source']);
        self::assertSame(['DEPENSE 4663-278 RETENU AS', 'DEPENSE 4742- HORS_SROT', 'RECETTE 4443-001 RETENU AZ'], $this->statuts());
        self::assertSame('100000.00', $synthese['sens'][0]['extrait'], '0,1 million = 100 000 FCFA.');
        self::assertStringContainsString('rien à comparer', $service->controleDsi($this->plage(1))['message']);

        // Retour à Oracle : tout est relu, et comparé au fichier.
        $service->enregistrerReglages(['source_montants' => 'ORACLE']);
        $service->extraire($this->plage(1));
        $controle = $service->controleDsi($this->plage(1));
        $comptes = [];
        foreach ($controle['comptes'] as $c) {
            $comptes[$c['sens'].' '.$c['compte']] = [$c['chaine'], $c['dsi'], $c['ecart'], $c['presence']];
        }
        self::assertSame(['1000.00', '100000.00', '-99000.00', 'LES_DEUX'], $comptes['RECETTE 4443-001']);
        self::assertSame(['900.00', null, '900.00', 'CHAINE'], $comptes['DEPENSE 4701-524']);
        self::assertArrayNotHasKey('DEPENSE 4663-278', $comptes, 'Même montant : pas listé.');
        self::assertArrayNotHasKey('DEPENSE 4742-', $comptes, 'Le sous-compte 4742-101 est comparé à sa racine.');
        self::assertSame(2, $controle['comptes_identiques']);

        self::assertSame([['compte' => '4663-278', 'referentiel' => 'Fonds Communs', 'dsi' => 'Fonds Divers']], $controle['categories']);
        self::assertContains('DEPENSE 4663-278 RETENU AS', $this->statuts(), 'La catégorie du fichier ne remplace pas celle du référentiel.');
        $service->decider($this->plage(1), ['action' => 'categorie_dsi', 'compte' => '4663-278', 'categorie' => 'Fonds Divers']);
        self::assertSame([], $service->controleDsi($this->plage(1))['categories']);
    }

    public function testLesOperationsDUnCompteSontLuesALaDemande(): void
    {
        $r = $this->service()->operations($this->plage(1), ['compte' => '4663-121', 'mois' => '1', 'sens' => 'DEPENSE', 'par_page' => '10']);
        self::assertSame([2, '100.50', '13'], [$r['total'], $r['montant'], $r['lignes'][1]['numero_reglement']]);
        $this->assertRefus('racine', fn () => $this->service()->operations($this->plage(1), ['compte' => '4742-', 'mois' => '1', 'sens' => 'DEPENSE']));
    }

    public function testLesAgentsConsultentEtLeChefSeulEcrit(): void
    {
        $classe = new \ReflectionClass(TraitementCorrespondantsController::class);
        self::assertSame('ROLE_AGENT_SOF', $classe->getAttributes(IsGranted::class)[0]->newInstance()->attribute);
        foreach (['extraire', 'cloturer', 'decisions', 'enregistrerReglages'] as $methode) {
            self::assertSame('ROLE_CHEF_SOF', $classe->getMethod($methode)->getAttributes(IsGranted::class)[0]->newInstance()->attribute, $methode);
        }
        foreach (['synthese', 'montants', 'comptesAClasser', 'operations', 'etatSrot', 'controleDsi', 'reglages'] as $methode) {
            self::assertSame([], $classe->getMethod($methode)->getAttributes(IsGranted::class), $methode);
        }
    }

    // ------------------------------------------------------------------ outils

    private function service(): TraitementCorrespondantsService
    {
        return self::getContainer()->get(TraitementCorrespondantsService::class);
    }

    private function referentiel(): ReferentielCorrespondantsService
    {
        return self::getContainer()->get(ReferentielCorrespondantsService::class);
    }

    private function periode(): int
    {
        return (int) $this->connexion->fetchOne('SELECT id FROM sof_periode WHERE exercice_annee = 2032 AND mois = 1');
    }

    private function id(string $compte): int
    {
        return $this->service()->montants($this->plage(1), ['compte' => $compte])['lignes'][0]['id'];
    }

    private function plage(int $mois, ?int $jour = null): PlageDates
    {
        $debut = new \DateTimeImmutable(sprintf('2032-%02d-01', $mois));

        return new PlageDates($debut, $jour !== null ? $debut->setDate(2032, $mois, $jour) : $debut->modify('last day of this month'));
    }

    /**
     * @return list<string> « sens compte statut ligne », janvier
     */
    private function statuts(): array
    {
        return array_map('trim', $this->connexion->fetchFirstColumn(
            "SELECT sens || ' ' || compte || ' ' || statut || ' ' || coalesce(ligne_srot, '') FROM sof_correspondant_montant WHERE mois = 1 ORDER BY sens, compte",
        ));
    }

    /**
     * @return list<string> « sens code montant » du RD Model, janvier
     */
    private function srot(): array
    {
        return $this->connexion->fetchFirstColumn(
            "SELECT sens || ' ' || rubrique_code || ' ' || montant FROM sof_montant_mensuel WHERE exercice_annee = 2032 AND mois = 1 AND origine = 'AUTO' ORDER BY sens, rubrique_code",
        );
    }

    private function assertRefus(string $message, callable $action): void
    {
        try {
            $action();
            self::fail('Refus attendu : '.$message);
        } catch (DonneesInvalidesException $e) {
            self::assertStringContainsString($message, $e->getMessage().' '.implode(' ', $e->getErreurs()));
        }
    }

    /**
     * @param array<string, list<list<mixed>>> $feuilles
     */
    private function fichierDsi(array $feuilles): UploadedFile
    {
        $classeur = new Spreadsheet();
        $classeur->removeSheetByIndex(0);
        foreach ($feuilles as $nom => $lignes) {
            $classeur->createSheet()->setTitle($nom)->fromArray($lignes, null, 'A1', true);
        }
        $chemin = (string) tempnam(sys_get_temp_dir(), 'dsi').'.xlsx';
        (new Xlsx($classeur))->save($chemin);

        return new UploadedFile($chemin, 'Correspondants.xlsx', null, null, true);
    }
}
