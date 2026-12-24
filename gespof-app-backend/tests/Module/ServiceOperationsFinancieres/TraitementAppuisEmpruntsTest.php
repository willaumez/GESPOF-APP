<?php

declare(strict_types=1);

namespace App\Tests\Module\ServiceOperationsFinancieres;

use App\Module\ServiceOperationsFinancieres\Commun\Support\PlageDates;
use App\Module\ServiceOperationsFinancieres\Depenses\Service\DepensesManuellesService;
use App\Module\ServiceOperationsFinancieres\Imports\Extraction\Support\ExtractionRegistry;
use App\Module\ServiceOperationsFinancieres\Imports\Format\FormatImportRegistry;
use App\Module\ServiceOperationsFinancieres\Imports\Format\LecteurFichierExcelImport;
use App\Module\ServiceOperationsFinancieres\Imports\Service\DepotExcelTemporaireService;
use App\Module\ServiceOperationsFinancieres\Parametrage\Service\GrilleService;
use App\Module\ServiceOperationsFinancieres\Recettes\AppuisEmprunts\Controller\TraitementAppuisEmpruntsController;
use App\Module\ServiceOperationsFinancieres\Recettes\AppuisEmprunts\Service\TraitementAppuisEmpruntsService;
use App\Shared\Exception\DonneesInvalidesException;
use Doctrine\DBAL\Connection;
use Doctrine\DBAL\Schema\Schema;
use Doctrine\ORM\EntityManagerInterface;
use DoctrineMigrations\Version20261223100000;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use Psr\Log\NullLogger;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\HttpFoundation\File\UploadedFile;
use Symfony\Component\Security\Http\Attribute\IsGranted;

/**
 * Chaîne Appuis, avances et emprunts sur un jeu construit à la main (exercice 2032, périodes de janvier
 * à mars, dépôts dans un dossier temporaire, transaction annulée) : sources du mois, opérations,
 * reprise, report SROT, conservation, clôture.
 */
final class TraitementAppuisEmpruntsTest extends KernelTestCase
{
    private const ANNEE = 2032;

    private Connection $connexion;
    private string $dossier;

    protected static function getKernelClass(): string
    {
        return \App\Kernel::class;
    }

    protected function setUp(): void
    {
        self::bootKernel();
        $c = self::getContainer();
        // Dépôts Excel dans un dossier à part : les états réellement déposés ne sont pas lus.
        $this->dossier = sys_get_temp_dir().\DIRECTORY_SEPARATOR.'sof_test_appuis_'.bin2hex(random_bytes(4));
        $c->set(DepotExcelTemporaireService::class, new DepotExcelTemporaireService(
            $c->get(ExtractionRegistry::class),
            $c->get(LecteurFichierExcelImport::class),
            $c->get(FormatImportRegistry::class),
            $this->dossier,
        ));

        $this->connexion = $c->get(EntityManagerInterface::class)->getConnection();
        $this->connexion->beginTransaction();
        foreach (['sof_appui_confirmation', 'sof_appui_operation', 'sof_appui_execution', 'sof_appui_ligne', 'sof_appui_bailleur'] as $table) {
            $this->connexion->executeStatement('DELETE FROM '.$table);
        }
        require_once \dirname(__DIR__, 3).'/migrations/Version20261223100000.php';
        $migration = new Version20261223100000($this->connexion, new NullLogger());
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

    public function testUneLigneCalculeeVientDuCodeMEtEstRecueAvecLEtatDepose(): void
    {
        self::assertSame('MANQUANT', $this->source(3, 'AUU')['statut'], 'Ni état ni grille.');

        // AAE4 = Récap BTA OTA C7 + C10 (formule du CSV 42).
        $this->grille('RECAP_BTA_OTA', ['c7' => [3 => '10'], 'c10' => [3 => '0.50']]);
        $source = $this->source(3, 'AUU');
        self::assertSame(['RECU', 'GRILLE', '10.50'], [$source['statut'], $source['origine']['genre'], $source['montant']]);
        self::assertSame(['/sof/imports/services/titres', '/sof/depenses/manuelles/titres'], [$source['ligne']['import']['page'], $source['ligne']['import']['grille']['page']]);

        $this->deposer('titres-smc', '2032-02-01', '2032-02-29');
        $source = $this->source(2, 'AUU');
        self::assertSame(['RECU', 'IMPORT', '0.00'], [$source['statut'], $source['origine']['genre'], $source['montant']], 'État déposé pour février, même sans montant.');
        self::assertSame('MANQUANT', $this->source(1, 'AUU')['statut']);

        $detail = $this->service()->detail($this->plage(3), ['ligne' => $this->idLigne('AUU'), 'mois' => 3]);
        self::assertSame([['OTA émission (C7)', '10.00'], ['Intérêts courus OTA (C10)', '0.50']], array_map(static fn (array $c): array => [$c['libelle'], $c['montant']], $detail['composantes']));
    }

    public function testSansSourceLaLigneEstManquanteEtLaClotureRefusee(): void
    {
        $synthese = $this->service()->calculer($this->plage(1));
        self::assertSame(8, $synthese['compteurs']['MANQUANT']);
        self::assertFalse($synthese['cloture']['possible']);
        try {
            $this->service()->cloturer($this->plage(1));
            self::fail('Clôture acceptée avec des sources manquantes.');
        } catch (DonneesInvalidesException $e) {
            self::assertStringContainsString('janvier : OTA · émissions', $e->getMessage());
        }
    }

    public function testNeantConfirmeLaClotureFigeLeMois(): void
    {
        foreach ($this->idsLignes() as $id) {
            $this->service()->confirmer($this->plage(1), ['ligne' => $id]);
        }
        $synthese = $this->service()->cloturer($this->plage(1));
        self::assertSame([1, 8], [$synthese['execution']['mois_cloture'], $synthese['compteurs']['NEANT']]);
        self::assertSame('0.00', $this->source(1, 'AX')['montant']);

        $this->assertErreur('date', 'clôturé', fn () => $this->service()->ajouterOperation($this->plage(2), ['ligne' => $this->idLigne('AX'), 'date' => '15/01/2032', 'montant' => '5']));
        $confirmation = (int) $this->connexion->fetchOne('SELECT id FROM sof_appui_confirmation LIMIT 1');
        $this->expectExceptionMessage('clôturé');
        $this->service()->annulerConfirmation($this->plage(2), $confirmation);
    }

    public function testLesAppuisSeDetaillentParBailleur(): void
    {
        $this->service()->calculer($this->plage(3));
        $ay3 = $this->idLigne('AY3');
        $this->service()->ajouterOperation($this->plage(3), ['ligne' => $ay3, 'date' => '10/03/2032', 'bailleur' => 'BAD', 'montant' => '5', 'reference' => 'Convention 1']);
        $this->service()->ajouterOperation($this->plage(3), ['ligne' => $ay3, 'date' => '2032-03-20', 'bailleur' => 'fmi', 'montant' => '3']);
        self::assertSame(['RECU', '8.00'], [$this->source(3, 'AY3')['statut'], $this->source(3, 'AY3')['montant']]);

        $this->assertErreur('bailleur', 'obligatoire', fn () => $this->service()->ajouterOperation($this->plage(3), ['ligne' => $ay3, 'date' => '2032-03-21', 'montant' => '1']));
        $this->assertErreur('bailleur', 'ne se détaille pas', fn () => $this->service()->ajouterOperation($this->plage(3), ['ligne' => $this->idLigne('AY'), 'date' => '2032-03-21', 'bailleur' => 'BAD', 'montant' => '1']));
        $this->assertErreur('montant', 'positif', fn () => $this->service()->ajouterOperation($this->plage(3), ['ligne' => $this->idLigne('AY'), 'date' => '2032-03-21', 'montant' => '-4']));
        $this->assertErreur('ligne', 'Saisie', fn () => $this->service()->ajouterOperation($this->plage(3), ['ligne' => $this->idLigne('AUU'), 'date' => '2032-03-21', 'montant' => '4']));
        $this->assertErreur('date', 'exercice 2032', fn () => $this->service()->ajouterOperation($this->plage(3), ['ligne' => $this->idLigne('AY'), 'date' => '2031-12-31', 'montant' => '4']));

        $etat = $this->service()->etatSrot($this->plage(3));
        $appuis = array_values(array_filter($etat['lignes'], static fn (array $l): bool => ($l['ligne_srot']['code'] ?? null) === 'AY3'))[0];
        $bailleurs = array_column($appuis['bailleurs'], 'total', 'code');
        self::assertSame(['5.00', '3.00', '8.00'], [$bailleurs['BAD'], $bailleurs['FMI'], $appuis['total']]);
        self::assertSame(['AY3|3' => '8.00'], $this->srot(), 'Report : opérations déjà reportées (exercice calculé).');
        $lignes = array_column(self::getContainer()->get(DepensesManuellesService::class)->obtenir(self::ANNEE, 'IMPUTATIONS')['lignes'], null, 'code');
        self::assertSame(['5.00', '3.00', '8.00'], [$lignes['l70']['mois'][2], $lignes['l74']['mois'][2], $lignes['l69']['mois'][2]], 'Imputations : copie par bailleur, ligne 69 = somme.');
    }

    public function testLAvanceBeacNEstPasReporteeEtLaConservationTient(): void
    {
        $this->grille('RECAP_BTA_OTA', ['c3' => [2 => '20'], 'c6' => [2 => '1']]);
        $this->service()->calculer($this->plage(2));
        $this->service()->ajouterOperation($this->plage(2), ['ligne' => $this->idBeac(), 'date' => '2032-02-05', 'montant' => '100']);
        $this->service()->ajouterOperation($this->plage(2), ['ligne' => $this->idLigne('AY'), 'date' => '2032-02-06', 'montant' => '7']);

        $synthese = $this->service()->synthese($this->plage(2));
        self::assertSame(['AV|2' => '21.00', 'AY|2' => '7.00'], $this->srot(), 'Avance BEAC non reportée.');
        self::assertSame(['28.00', true], [$synthese['total'], $synthese['conservation']['ok']]);
        self::assertSame(['appuis_emprunts'], $this->connexion->fetchFirstColumn(
            "SELECT DISTINCT lf.source_table FROM sof_ligne_flechee lf JOIN sof_periode p ON p.id = lf.periode_id
             WHERE p.exercice_annee = 2032 AND lf.rubrique_code IN ('AUU', 'AV', 'AW', 'AX', 'AY', 'AY2', 'AY3')",
        ));
        self::assertSame(['RECETTE'], $this->connexion->fetchFirstColumn("SELECT DISTINCT sens FROM sof_montant_mensuel WHERE exercice_annee = 2032 AND rubrique_code IN ('AV', 'AY')"));
        $lignes = array_column(self::getContainer()->get(DepensesManuellesService::class)->obtenir(self::ANNEE, 'IMPUTATIONS')['lignes'], null, 'code');
        self::assertSame(['100.00', 'CHAINE', false], [$lignes['l65']['mois'][1], $lignes['l65']['role'], $lignes['l65']['editable']]);

        // Le report ne lit plus l'ancienne correspondance en dur.
        $source = (string) file_get_contents((new \ReflectionClass(TraitementAppuisEmpruntsService::class))->getFileName());
        self::assertStringNotContainsString('AppuisEmpruntsCorrespondance', $source);
    }

    public function testLaSaisieDesDepensesManuellesEstRepriseUneSeuleFois(): void
    {
        // Saisies d'avant la chaîne : Emprunts intérieurs (l67) en mars, BAD (l70) en février.
        $this->grille('IMPUTATIONS', ['l67' => [3 => '40'], 'l70' => [2 => '7']]);
        $r = $this->service()->calculer($this->plage(3));
        self::assertSame(['operations' => 2, 'montant' => '47.00', 'ignorees' => 0], $r['calcul']['reprise']);
        $this->service()->calculer($this->plage(3));
        $operations = $this->service()->operations($this->plage(3), ['mois' => 'tous']);
        self::assertSame(2, $operations['total'], 'Relancé : pas de doublon.');
        self::assertSame(
            [['2032-02-29', 'Appuis budgétaires', 'BAD', '7.00', 'REPRISE'], ['2032-03-31', 'Emprunts intérieurs', null, '40.00', 'REPRISE']],
            array_map(static fn (array $o): array => [$o['date'], $o['ligne']['libelle_agent'], $o['bailleur']['code'] ?? null, $o['montant'], $o['origine']['code']], $operations['items']),
        );
        self::assertSame(TraitementAppuisEmpruntsService::REFERENCE_REPRISE, $operations['items'][0]['reference']);
        self::assertSame(['AY3|2' => '7.00', 'AY|3' => '40.00'], $this->srot());

        // La page Imputations montre la copie et ne se saisit plus sur ces lignes.
        $manuelles = self::getContainer()->get(DepensesManuellesService::class);
        $manuelles->enregistrer(self::ANNEE, 'IMPUTATIONS', ['lignes' => [['code' => 'l67', 'mois' => array_fill(0, 12, '999')]]]);
        self::assertSame('40.00', array_column($manuelles->obtenir(self::ANNEE, 'IMPUTATIONS')['lignes'], null, 'code')['l67']['mois'][2]);
    }

    public function testLaRelanceGardeConfirmationsEtOperations(): void
    {
        $this->service()->confirmer($this->plage(3), ['ligne' => $this->idLigne('AX')]);
        $this->service()->ajouterOperation($this->plage(3), ['ligne' => $this->idLigne('AY2'), 'date' => '2032-03-02', 'montant' => '1 500,25']);
        $this->service()->calculer($this->plage(3));
        $this->service()->calculer($this->plage(3));
        self::assertSame(['NEANT', 'RECU', '1500.25'], [$this->source(3, 'AX')['statut'], $this->source(3, 'AY2')['statut'], $this->source(3, 'AY2')['montant']]);

        $id = (int) $this->service()->operations($this->plage(3), [])['items'][0]['id'];
        $this->service()->modifierOperation($this->plage(3), $id, ['montant' => '2000']);
        self::assertSame(['AY2|3' => '2000.00'], $this->srot(), 'Modification reportée.');
        self::assertSame('1500.25', (string) $this->connexion->fetchOne(
            "SELECT avant->>'montant' FROM sof_journal_audit WHERE objet_type = 'appuis_operation' AND objet_id = :id AND action = 'MODIFIER'",
            ['id' => (string) $id],
        ), 'L’audit garde l’ancienne valeur.');
        $this->service()->supprimerOperation($this->plage(3), $id);
        self::assertSame([], $this->srot());
    }

    public function testLesAgentsLisentEtLeChefSeulAgit(): void
    {
        $classe = new \ReflectionClass(TraitementAppuisEmpruntsController::class);
        self::assertSame('ROLE_AGENT_SOF', $classe->getAttributes(IsGranted::class)[0]->newInstance()->attribute);
        foreach (['calculer', 'cloturer', 'ajouterOperation', 'modifierOperation', 'supprimerOperation', 'confirmer', 'annulerConfirmation'] as $methode) {
            self::assertSame('ROLE_CHEF_SOF', $classe->getMethod($methode)->getAttributes(IsGranted::class)[0]->newInstance()->attribute, $methode);
        }
    }

    // ------------------------------------------------------------------ outils

    private function service(): TraitementAppuisEmpruntsService
    {
        return self::getContainer()->get(TraitementAppuisEmpruntsService::class);
    }

    private function plage(int $mois): PlageDates
    {
        $debut = new \DateTimeImmutable(sprintf('%04d-%02d-01', self::ANNEE, $mois));

        return new PlageDates($debut, $debut->modify('last day of this month'));
    }

    /**
     * @return array<string, mixed>
     */
    private function source(int $mois, string $codeSrot): array
    {
        foreach ($this->service()->synthese($this->plage($mois))['sources'] as $s) {
            if (($s['ligne']['ligne_srot']['code'] ?? null) === $codeSrot) {
                return $s;
            }
        }
        self::fail('Ligne '.$codeSrot.' absente.');
    }

    private function idLigne(string $codeSrot): int
    {
        return (int) $this->connexion->fetchOne('SELECT id FROM sof_appui_ligne WHERE code_srot = :c', ['c' => $codeSrot]);
    }

    private function idBeac(): int
    {
        return (int) $this->connexion->fetchOne("SELECT id FROM sof_appui_ligne WHERE code_m = 'AAE5'");
    }

    /**
     * @return list<int>
     */
    private function idsLignes(): array
    {
        return array_map('intval', $this->connexion->fetchFirstColumn('SELECT id FROM sof_appui_ligne WHERE actif ORDER BY id'));
    }

    /**
     * Valeurs d'une grille, enregistrées telles quelles (code de ligne → mois → montant).
     *
     * @param array<string, array<int, string>> $valeurs
     */
    private function grille(string $type, array $valeurs): void
    {
        $lignes = [];
        foreach ($valeurs as $code => $mois) {
            $montants = array_fill(0, 12, '0');
            foreach ($mois as $m => $v) {
                $montants[$m - 1] = $v;
            }
            $lignes[] = ['code' => $code, 'libelle' => 'Saisie '.$code, 'mois' => $montants];
        }
        self::getContainer()->get(GrilleService::class)->enregistrer(self::ANNEE, $type, ['unite_saisie' => 'FCFA', 'lignes' => $lignes]);
    }

    private function deposer(string $preset, string $debut, string $fin): void
    {
        $classeur = new Spreadsheet();
        $classeur->getActiveSheet()->fromArray([['CODE', 'LIBELLE', 'MOIS'], ['OTA_EMI', 'Émissions OTA', 0]]);
        $chemin = tempnam(sys_get_temp_dir(), 'etat_').'.xlsx';
        (new Xlsx($classeur))->save($chemin);
        self::getContainer()->get(DepotExcelTemporaireService::class)->deposer($preset, new UploadedFile($chemin, 'etat-smc.xlsx', null, null, true), null, $debut, $fin);
    }

    /**
     * @return array<string, string> « code|mois » → montant SROT (recettes 83 à 89)
     */
    private function srot(): array
    {
        $srot = array_map(static fn (mixed $m): string => (string) $m, $this->connexion->fetchAllKeyValue(
            "SELECT rubrique_code || '|' || mois, sum(montant) FROM sof_montant_mensuel
             WHERE exercice_annee = 2032 AND sens = 'RECETTE' AND rubrique_code IN ('AUU', 'AV', 'AW', 'AX', 'AY', 'AY2', 'AY3') AND montant <> 0
             GROUP BY 1",
        ));
        ksort($srot, \SORT_STRING);

        return $srot;
    }

    private function assertErreur(string $champ, string $extrait, callable $action): void
    {
        try {
            $action();
            self::fail('Saisie acceptée à tort.');
        } catch (DonneesInvalidesException $e) {
            self::assertStringContainsString($extrait, $e->getErreurs()[$champ] ?? '(aucune erreur sur '.$champ.' : '.json_encode($e->getErreurs(), JSON_UNESCAPED_UNICODE).' '.$e->getMessage().')');
        }
    }

    private function supprimerDossier(string $dossier): void
    {
        if (!is_dir($dossier)) {
            return;
        }
        foreach (scandir($dossier) ?: [] as $entree) {
            if ($entree !== '.' && $entree !== '..') {
                $chemin = $dossier.\DIRECTORY_SEPARATOR.$entree;
                is_dir($chemin) ? $this->supprimerDossier($chemin) : unlink($chemin);
            }
        }
        rmdir($dossier);
    }
}
