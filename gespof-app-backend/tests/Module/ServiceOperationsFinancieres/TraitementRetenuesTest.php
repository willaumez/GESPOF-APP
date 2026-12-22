<?php

declare(strict_types=1);

namespace App\Tests\Module\ServiceOperationsFinancieres;

use App\Module\ServiceOperationsFinancieres\Commun\Support\PlageDates;
use App\Module\ServiceOperationsFinancieres\Depenses\Service\DepensesManuellesService;
use App\Module\ServiceOperationsFinancieres\Depenses\Support\DepensesManuellesDefinition;
use App\Module\ServiceOperationsFinancieres\Imports\Extraction\Support\ExtractionRegistry;
use App\Module\ServiceOperationsFinancieres\Imports\Format\FormatImportRegistry;
use App\Module\ServiceOperationsFinancieres\Imports\Format\LecteurFichierExcelImport;
use App\Module\ServiceOperationsFinancieres\Imports\Service\DepotExcelTemporaireService;
use App\Module\ServiceOperationsFinancieres\Parametrage\Service\GrilleService;
use App\Module\ServiceOperationsFinancieres\Recettes\Retenues\Controller\TraitementRetenuesController;
use App\Module\ServiceOperationsFinancieres\Recettes\Retenues\Service\TraitementRetenuesService;
use App\Module\ServiceOperationsFinancieres\Recettes\Retenues\Support\TraitementRetenuesCalcul as Calcul;
use App\Module\ServiceOperationsFinancieres\Referentiels\Service\ReferentielRetenuesService;
use App\Shared\Exception\DonneesInvalidesException;
use Doctrine\DBAL\Connection;
use Doctrine\DBAL\Schema\Schema;
use Doctrine\ORM\EntityManagerInterface;
use DoctrineMigrations\Version20261222100000;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use Psr\Log\NullLogger;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\HttpFoundation\File\UploadedFile;
use Symfony\Component\Security\Http\Attribute\IsGranted;

/**
 * Chaîne des retenues pension et CNAMGS sur un jeu construit à la main (fiches de comptes déposées dans
 * un dossier temporaire, transaction annulée) : statuts, ajustements, reprise de la saisie, report SROT,
 * décisions conservées, clôture.
 */
final class TraitementRetenuesTest extends KernelTestCase
{
    private Connection $connexion;
    private string $dossier;
    private int $depots = 0;

    protected static function getKernelClass(): string
    {
        return \App\Kernel::class;
    }

    protected function setUp(): void
    {
        self::bootKernel();
        $c = self::getContainer();
        // Dépôts Excel dans un dossier à part : les fiches réellement déposées ne sont pas lues.
        $this->dossier = sys_get_temp_dir().\DIRECTORY_SEPARATOR.'sof_test_retenues_'.bin2hex(random_bytes(4));
        $c->set(DepotExcelTemporaireService::class, new DepotExcelTemporaireService(
            $c->get(ExtractionRegistry::class),
            $c->get(LecteurFichierExcelImport::class),
            $c->get(FormatImportRegistry::class),
            $this->dossier,
        ));

        $this->connexion = $c->get(EntityManagerInterface::class)->getConnection();
        $this->connexion->beginTransaction();
        foreach (['sof_retenue_execution', 'sof_retenue_ajustement', 'sof_retenue_compte', 'sof_retenue_parametre'] as $table) {
            $this->connexion->executeStatement('DELETE FROM '.$table);
        }
        require_once \dirname(__DIR__, 3).'/migrations/Version20261222100000.php';
        $migration = new Version20261222100000($this->connexion, new NullLogger());
        $migration->up(new Schema());
        foreach ($migration->getSql() as $requete) {
            $this->connexion->executeStatement($requete->getStatement());
        }
        $this->connexion->executeStatement("INSERT INTO sof_exercice (annee, balance_initiale, prefixe_ad, delai_arriere_jours, statut) VALUES (2032, 0, 32, 0, 'ouvert')");
        foreach ([1, 2, 3] as $mois) {
            $this->connexion->executeStatement("INSERT INTO sof_periode (exercice_annee, mois, statut) VALUES (2032, :m, 'ouverte')", ['m' => $mois]);
        }
    }

    protected function tearDown(): void
    {
        if ($this->connexion->isTransactionActive()) {
            $this->connexion->rollBack();
        }
        $this->supprimerDossier($this->dossier);
        parent::tearDown();
    }

    public function testLesCreditsVontEn410Et420EtLesDebitsNeComptentPas(): void
    {
        $this->deposer([
            ['4311-1', '05/02/2032', 'P1', 'Retenues solde', 0, 100],
            ['4311-2', '05/02/2032', 'P2', 'Retenues solde', '', '20'],
            ['7251-3', '06/02/2032', 'P3', 'Contractuels', null, 3],
            ['4663-317', '05/02/2032', 'P4', 'CNAMGS', 0, 50],
            ['4663-317', '20/02/2032', 'P5', 'Reversement CNAMGS', 45, 0],     // débit : reversement
            ['4311-9', '05/02/2032', 'P6', 'Compte inconnu', 0, 7],            // absent du référentiel
            ['7251-1', '05/02/2032', 'P7', 'Ancien régime', 0, 9],             // inactif
            ['4311-1', 'pas une date', 'P8', 'Illisible', 0, 1],
        ]);

        $r = $this->service()->extraire($this->plage(2));
        self::assertSame(['mouvements' => 7, 'ignorees' => 1, 'hors_referentiel' => 2], array_intersect_key($r['extraction'], ['mouvements' => 0, 'ignorees' => 0, 'hors_referentiel' => 0]));
        self::assertSame(['410 2 123.00', '420 2 50.00'], $this->srot());
        self::assertSame(['HORS_REFERENTIEL' => 2, 'NON_COMPTE' => 1, 'RETENU' => 4], $this->statuts());
        self::assertTrue($r['conservation']['equilibre']);
        self::assertSame('234.00', $r['conservation']['lu']);
        self::assertContains('hors_referentiel', array_column($r['alertes'], 'genre'));
        $maladie = array_values(array_filter($r['comptes'], static fn (array $c): bool => $c['compte'] === '4663-317'))[0];
        self::assertSame(['50.00', '45.00', '50.00', '50.00'], [$maladie['mois']['credits'], $maladie['mois']['debits'], $maladie['mois']['retenu'], $maladie['mois']['montant']]);

        // « Crédits − débits » : le reversement est déduit.
        self::getContainer()->get(ReferentielRetenuesService::class)->enregistrerParametres(['montant_retenu' => 'CREDITS_MOINS_DEBITS']);
        self::assertTrue($this->service()->synthese($this->plage(2))['a_recalculer']);
        $this->service()->decider($this->plage(2), ['action' => 'recalculer']);
        self::assertSame(['410 2 123.00', '420 2 5.00'], $this->srot());
    }

    public function testLeDepotLePlusRecentRemplaceUnCompteEtUnMois(): void
    {
        $this->deposer([['4311-1', '05/01/2032', 'A', 'Janvier', 0, 10], ['4311-1', '05/02/2032', 'B', 'Février', 0, 20]]);
        $this->deposer([['4311-1', '07/02/2032', 'C', 'Février corrigé', 0, 25]]);

        $this->service()->extraire($this->plage(2));
        self::assertSame(['410 1 10.00', '410 2 25.00'], $this->srot(), 'Février pris dans le second dépôt ; janvier garde le premier.');
    }

    public function testUnAjustementSAjouteAuMoisAvecUnMotif(): void
    {
        $this->deposer([['4311-1', '05/01/2032', 'A', 'Janvier', 0, 10]]);
        $service = $this->service();
        $service->extraire($this->plage(2));
        $this->assertRefus('motif', fn () => $service->ajouterAjustement($this->plage(2), ['compte' => '4311-1', 'mois' => 2, 'montant' => '10']));
        $this->assertRefus('compte', fn () => $service->ajouterAjustement($this->plage(2), ['compte' => '7251-1', 'mois' => 2, 'montant' => '10', 'motif' => 'Inactif']));
        $id = $service->ajouterAjustement($this->plage(2), ['compte' => '4311-1', 'mois' => 2, 'montant' => '10', 'motif' => 'Fiche de février non reçue'])['id'];
        self::assertSame(['410 1 10.00', '410 2 10.00'], $this->srot(), 'Mois sans mouvement : l’ajustement seul.');
        $this->assertRefus('déjà un ajustement', fn () => $service->ajouterAjustement($this->plage(2), ['compte' => '4311-1', 'mois' => 2, 'montant' => '5', 'motif' => 'X']));

        $service->modifierAjustement($this->plage(2), $id, ['montant' => '-4', 'motif' => 'Correction']);
        self::assertSame(['410 1 10.00', '410 2 -4.00'], $this->srot());
        $service->supprimerAjustement($this->plage(2), $id);
        self::assertSame(['410 1 10.00'], $this->srot());
    }

    public function testLaSaisieDesDepensesManuellesEstRepriseEnAjustementsPuisLevee(): void
    {
        // Saisies d'avant la chaîne : grille Imputations (l77) et ancienne grille Retenues (l80).
        $this->ancienneSaisie('IMPUTATIONS', 'l77', ['1000', '2000']);
        $this->ancienneSaisie('RETENUES', 'l80', ['500.49']);
        // État d'avant la chaîne : 410 et 420 saisis à la main dans la SROT.
        $this->connexion->executeStatement("INSERT INTO sof_montant_mensuel (exercice_annee, sens, rubrique_code, mois, origine, montant) VALUES (2032, 'RECETTE', '410', 1, 'MANUEL', 1000)");
        self::assertNotContains('410', DepensesManuellesDefinition::codesSrot(), 'La saisie n’alimente plus 410.');

        $this->deposer([['4311-1', '05/02/2032', 'B', 'Février', 0, 2100]]);
        $r = $this->service()->extraire($this->plage(2));
        self::assertSame(['ajustements' => 3, 'montant' => '3500.49'], $r['extraction']['reprise']);
        self::assertSame(['410 1 1000.00', '410 2 4100.00', '420 1 500.49'], $this->srot(), 'Mouvement de février et reprise, sans double comptage.');
        self::assertSame(0, (int) $this->connexion->fetchOne("SELECT count(*) FROM sof_montant_mensuel WHERE exercice_annee = 2032 AND origine = 'MANUEL' AND rubrique_code IN ('410', '420')"));
        self::assertContains(['code' => '410', 'mois' => 2, 'avant' => '0.00', 'apres' => '4100.00'], $r['extraction']['ecarts_srot']);

        // La fiche de février est importée : le chef SOF lève la reprise du mois.
        $reprise = array_values(array_filter($this->service()->ajustements($this->plage(2))['lignes'], static fn (array $a): bool => $a['mois'] === 2))[0];
        self::assertSame(['REPRISE', TraitementRetenuesService::MOTIF_REPRISE], [$reprise['origine']['code'], $reprise['motif']]);
        self::assertStringContainsString('Reprise levée', $this->service()->supprimerAjustement($this->plage(2), $reprise['id'])['message']);
        self::assertSame(['410 1 1000.00', '410 2 2100.00', '420 1 500.49'], $this->srot());

        $this->service()->extraire($this->plage(2));
        self::assertCount(2, $this->service()->ajustements($this->plage(2))['lignes'], 'Relire ne refait pas la reprise.');
    }

    public function testLes410Et420NeViennentQueDeLaChaineEtImputationsEnMontreUneCopie(): void
    {
        $manuelles = self::getContainer()->get(DepensesManuellesService::class);
        $this->ancienneSaisie('IMPUTATIONS', 'l77', ['1000']);
        $this->ancienneSaisie('RETENUES', 'l80', ['500']);
        $this->deposer([['4311-1', '05/02/2032', 'B', 'Février', 0, 2100]]);
        $this->service()->extraire($this->plage(2));

        // Ni la page Imputations ni l'ancienne grille ne se saisissent plus.
        $manuelles->enregistrer(2032, 'IMPUTATIONS', ['lignes' => [
            ['code' => 'l77', 'mois' => array_fill(0, 12, '999')],
            ['code' => 'l80', 'mois' => array_fill(0, 12, '999')],
        ]]);
        try {
            $manuelles->enregistrer(2032, 'RETENUES', ['lignes' => [['code' => 'l77', 'mois' => array_fill(0, 12, '999')]]]);
            self::fail('La grille Retenues ne se saisit plus.');
        } catch (DonneesInvalidesException) {
        }

        $attendu = ['410 1 1000.00', '410 2 2100.00', '420 1 500.00'];
        self::assertSame($attendu, $this->srot(), 'Reprise de janvier et mouvement de février, rien d’autre.');
        self::assertSame(['retenues_traitement'], $this->connexion->fetchFirstColumn(
            "SELECT DISTINCT lf.source_table FROM sof_ligne_flechee lf JOIN sof_periode p ON p.id = lf.periode_id
             WHERE p.exercice_annee = 2032 AND lf.rubrique_code IN ('410', '420')",
        ), '410 et 420 ne sont fléchés que par la chaîne.');
        self::assertSame(0, (int) $this->connexion->fetchOne(
            "SELECT count(*) FROM sof_montant_mensuel WHERE exercice_annee = 2032 AND rubrique_code IN ('410', '420') AND origine = 'MANUEL'",
        ), 'Aucun montant saisi à la main.');
        $manuelles->synchroniserMontantsManuels(2032);
        self::assertSame($attendu, $this->srot(), 'La synchronisation des dépenses manuelles ne touche pas 410 ni 420.');

        // Imputations : copie de la chaîne, en lecture seule ; la saisie d'avant reste en base.
        $lignes = array_column($manuelles->obtenir(2032, 'IMPUTATIONS')['lignes'], null, 'code');
        foreach (['l77', 'l78', 'l79', 'l80'] as $code) {
            self::assertSame(['CHAINE', false, true], [$lignes[$code]['role'], $lignes[$code]['editable'], $lignes[$code]['calculable']], $code);
        }
        self::assertSame(['1000.00', '2100.00', '0.00'], \array_slice($lignes['l77']['mois'], 0, 3));
        self::assertSame(['1000.00', '2100.00', '0.00'], \array_slice($lignes['l76']['mois'], 0, 3), 'Agrégat 76 = 77 + 78 + 79.');
        self::assertSame(['500.00', '0.00'], \array_slice($lignes['l80']['mois'], 0, 2));
        self::assertSame(['1000.00', '0.00'], \array_slice($manuelles->saisiesEnregistrees(2032, [77])[77], 0, 2), 'Saisie d’avant conservée, pas les 999.');
    }

    public function testLesDecisionsSontConserveesALaRelanceEtLaClotureFigeLeMois(): void
    {
        $this->deposer([['4311-1', '05/01/2032', 'A', 'Janvier', 0, 10], ['4311-1', '05/02/2032', 'B', 'Février', 0, 20]]);
        $service = $this->service();
        $service->extraire($this->plage(2));
        $id = (int) $this->connexion->fetchOne("SELECT id FROM sof_retenue_mouvement WHERE piece = 'B'");
        $this->assertRefus('motif', fn () => $service->decider($this->plage(2), ['action' => 'ecarter', 'ids' => [$id]]));
        $service->decider($this->plage(2), ['action' => 'ecarter', 'ids' => [$id], 'motif' => 'Doublon']);
        self::assertSame(['410 1 10.00'], $this->srot());

        $service->extraire($this->plage(2));
        self::assertSame('ECARTE', $this->connexion->fetchOne("SELECT statut FROM sof_retenue_mouvement WHERE piece = 'B'"), 'Décision gardée à la relance.');

        $this->assertRefus('dernier jour', fn () => $service->cloturer(new PlageDates(new \DateTimeImmutable('2032-01-01'), new \DateTimeImmutable('2032-01-15'))));
        $service->cloturer($this->plage(1));
        $this->assertRefus('clôturé', fn () => $service->ajouterAjustement($this->plage(2), ['compte' => '4311-1', 'mois' => 1, 'montant' => '1', 'motif' => 'X']));
        $this->assertRefus('clôturé', fn () => $service->extraire($this->plage(1)));

        $this->deposer([['4311-1', '06/01/2032', 'A2', 'Janvier corrigé', 0, 99]]);
        $service->extraire($this->plage(2));
        self::assertSame(['410 1 10.00'], $this->srot(), 'Janvier clôturé : la nouvelle fiche ne le change pas.');
    }

    public function testLaSourceOracleNEstPasDisponible(): void
    {
        $this->connexion->executeStatement("UPDATE sof_retenue_parametre SET valeur = 'ORACLE' WHERE cle = 'source_montants'");
        $this->assertRefus('Source Oracle pas encore disponible', fn () => $this->service()->extraire($this->plage(1)));
        self::assertFalse($this->service()->synthese($this->plage(1))['source']['disponible']);
    }

    public function testLEtatSrotEtLeSuiviDesReversements(): void
    {
        $this->deposer([
            ['4311-1', '05/01/2032', 'A', 'J', 0, 10], ['4311-2', '05/01/2032', 'B', 'J', 0, 5],
            ['4663-317', '05/01/2032', 'C', 'J', 0, 50], ['4663-317', '25/01/2032', 'D', 'J', 30, 0],
            ['4663-317', '05/02/2032', 'E', 'F', 0, 40],
        ]);
        $service = $this->service();
        $service->extraire($this->plage(2));

        $etat = $service->etatSrot($this->plage(2));
        self::assertSame(['410', '420'], array_column($etat['lignes'], 'code'), 'Ordre du classeur : pensions, puis assurance maladie.');
        self::assertSame(['4311-1', '4311-2', '7251-3'], array_column($etat['lignes'][0]['comptes'], 'compte'), 'Les comptes actifs, même sans montant.');
        self::assertSame(['15.00', '0.00'], \array_slice($etat['lignes'][0]['mois'], 0, 2));
        self::assertSame('105.00', $etat['total']['total']);

        $controles = $service->controles($this->plage(2));
        $suivi = array_column($controles['reversements'], null, 'compte')['4663-317'];
        self::assertSame([['mois' => 1, 'retenues' => '50.00', 'reversements' => '30.00', 'reste' => '20.00'], ['mois' => 2, 'retenues' => '40.00', 'reversements' => '0.00', 'reste' => '60.00']], $suivi['mois']);
        self::assertContains(['compte' => '4311-1', 'mois' => 2], $controles['sans_mouvement']);
        self::assertFalse($controles['fiche_oracle']['disponible']);
    }

    public function testLesRegles(): void
    {
        $lus = Calcul::mouvements([
            ['compte' => '4311-1', 'd_cpta' => '2032-01-05', 'piece' => 'A', 'libelle' => null, 'debit' => '0.00', 'credit' => '10.00', 'origine' => null],
            ['compte' => '4311-1', 'd_cpta' => '2032-01-05', 'piece' => 'A', 'libelle' => null, 'debit' => '0.00', 'credit' => '10.00', 'origine' => null],
            ['compte' => '4311-1', 'd_cpta' => '2032-01-05', 'piece' => 'B', 'libelle' => null, 'debit' => '3.00', 'credit' => '-4.00', 'origine' => null],
        ]);
        self::assertSame(['4311-1|2032-01-05|A|C|10.00|1', '4311-1|2032-01-05|A|C|10.00|2', '4311-1|2032-01-05|B|D|4.00|1', '4311-1|2032-01-05|B|D|3.00|1'], array_column($lus, 'cle'), 'Rang des lignes identiques ; crédit négatif lu comme un débit.');
        self::assertSame('4311-1', Calcul::compteDuLibelle('Régime Général (4311-1)'));
        self::assertNull(Calcul::compteDuLibelle('RETENUES PENSION'));
    }

    public function testLesAgentsConsultentEtLeChefSeulEcrit(): void
    {
        $classe = new \ReflectionClass(TraitementRetenuesController::class);
        self::assertSame('ROLE_AGENT_SOF', $classe->getAttributes(IsGranted::class)[0]->newInstance()->attribute);
        foreach (['extraire', 'cloturer', 'decisions', 'ajouterAjustement', 'modifierAjustement', 'supprimerAjustement'] as $methode) {
            self::assertSame('ROLE_CHEF_SOF', $classe->getMethod($methode)->getAttributes(IsGranted::class)[0]->newInstance()->attribute, $methode);
        }
        foreach (['synthese', 'mouvements', 'etatSrot', 'controles', 'ajustements'] as $methode) {
            self::assertSame([], $classe->getMethod($methode)->getAttributes(IsGranted::class), $methode);
        }
    }

    // ------------------------------------------------------------------ outils

    private function service(): TraitementRetenuesService
    {
        return self::getContainer()->get(TraitementRetenuesService::class);
    }

    /**
     * Dépose une fiche de compte (COMPTE, D_CPTA, PIECE, LIBELLE, DEBIT, CREDIT), un peu plus récente
     * que la précédente.
     *
     * @param list<array{0: string, 1: string, 2: string, 3: string, 4: mixed, 5: mixed}> $lignes
     */
    private function deposer(array $lignes): void
    {
        $classeur = new Spreadsheet();
        $classeur->getActiveSheet()->fromArray([['COMPTE', 'D_CPTA', 'PIECE', 'LIBELLE', 'DEBIT', 'CREDIT'], ...$lignes], null, 'A1', true);
        $chemin = tempnam(sys_get_temp_dir(), 'fiche_').'.xlsx';
        (new Xlsx($classeur))->save($chemin);
        $depot = self::getContainer()->get(DepotExcelTemporaireService::class)->deposer('fiches-comptes', new UploadedFile($chemin, 'fiche.xlsx', null, null, true));
        // Ordre des dépôts : le plus récent l'emporte.
        $meta = $this->dossier.'/var/sof-depot-excel/fiches-comptes/'.$depot['id'].'.meta.json';
        $contenu = json_decode((string) file_get_contents($meta), true);
        $contenu['depose_le'] = sprintf('2032-03-01T10:00:%02d+01:00', ++$this->depots);
        file_put_contents($meta, json_encode($contenu));
    }

    /**
     * Saisie d'avant la chaîne, enregistrée telle quelle dans une grille (ces lignes ne se saisissent plus).
     *
     * @param list<string> $mois montants de janvier, février…
     */
    private function ancienneSaisie(string $type, string $code, array $mois): void
    {
        $grilles = self::getContainer()->get(GrilleService::class);
        $lignes = array_values(array_filter($grilles->obtenir(2032, $type)['lignes'] ?? [], static fn (array $l): bool => $l['code'] !== $code));
        $lignes[] = ['code' => $code, 'libelle' => 'Saisie '.$code, 'mois' => array_pad($mois, 12, '0')];
        $grilles->enregistrer(2032, $type, ['unite_saisie' => 'FCFA', 'lignes' => $lignes]);
    }

    private function supprimerDossier(string $dossier): void
    {
        foreach (glob($dossier.'/*') ?: [] as $chemin) {
            is_dir($chemin) ? $this->supprimerDossier($chemin) : unlink($chemin);
        }
        if (is_dir($dossier)) {
            rmdir($dossier);
        }
    }

    private function plage(int $mois): PlageDates
    {
        $debut = new \DateTimeImmutable(sprintf('2032-%02d-01', $mois));

        return new PlageDates($debut, $debut->modify('last day of this month'));
    }

    /**
     * @return list<string> « code mois montant » des lignes 410 et 420 dans le RD Model
     */
    private function srot(): array
    {
        return $this->connexion->fetchFirstColumn(
            "SELECT rubrique_code || ' ' || mois || ' ' || montant FROM sof_montant_mensuel
             WHERE exercice_annee = 2032 AND rubrique_code IN ('410', '420') AND montant <> 0 ORDER BY rubrique_code, mois",
        );
    }

    /**
     * @return array<string, int> statut → nombre de mouvements
     */
    private function statuts(): array
    {
        return array_map('intval', $this->connexion->fetchAllKeyValue('SELECT statut, count(*) FROM sof_retenue_mouvement GROUP BY statut ORDER BY statut'));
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
}
