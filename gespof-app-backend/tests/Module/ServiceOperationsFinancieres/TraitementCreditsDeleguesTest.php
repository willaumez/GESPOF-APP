<?php

declare(strict_types=1);

namespace App\Tests\Module\ServiceOperationsFinancieres;

use App\Module\ServiceOperationsFinancieres\Commun\Support\PlageDates;
use App\Module\ServiceOperationsFinancieres\Depenses\CreditsDelegues\Controller\TraitementCreditsDeleguesController;
use App\Module\ServiceOperationsFinancieres\Depenses\CreditsDelegues\Service\TraitementCreditsDeleguesService;
use App\Module\ServiceOperationsFinancieres\Imports\Extraction\Support\ExtractionRegistry;
use App\Module\ServiceOperationsFinancieres\Imports\Format\FormatImportRegistry;
use App\Module\ServiceOperationsFinancieres\Imports\Format\LecteurFichierExcelImport;
use App\Module\ServiceOperationsFinancieres\Imports\Service\DepotExcelTemporaireService;
use App\Module\ServiceOperationsFinancieres\Referentiels\Parametrable\Service\ReferentielLecteur;
use App\Module\ServiceOperationsFinancieres\Referentiels\Service\FlechageDeterministeService;
use App\Shared\Exception\ConflitMetierException;
use App\Shared\Exception\DonneesInvalidesException;
use Doctrine\DBAL\Connection;
use Doctrine\DBAL\Schema\Schema;
use Doctrine\ORM\EntityManagerInterface;
use DoctrineMigrations\Version20261224120000;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use Psr\Log\NullLogger;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\HttpFoundation\File\UploadedFile;
use Symfony\Component\Security\Http\Attribute\IsGranted;

/**
 * Chaîne « Crédits délégués » sur un lot ig-cdel construit à la main (exercice 2032, préfixe AD 32,
 * périodes de janvier à mars, transaction annulée) : exercice et ligne SROT, titre, à confirmer et
 * décision, exception, source manquante, report de la seule source de la chaîne, conservation, bloc
 * de l'exécution budgétaire, contrôles.
 */
final class TraitementCreditsDeleguesTest extends KernelTestCase
{
    private const ANNEE = 2032;

    private Connection $connexion;
    private int $numero = 0;
    private string $dossier = '';

    protected static function getKernelClass(): string
    {
        return \App\Kernel::class;
    }

    protected function setUp(): void
    {
        self::bootKernel();
        $c = self::getContainer();
        // Dépôts Excel dans un dossier à part : les fichiers réellement déposés ne sont pas lus.
        $this->dossier = sys_get_temp_dir().\DIRECTORY_SEPARATOR.'sof_test_cdel_'.bin2hex(random_bytes(4));
        $c->set(DepotExcelTemporaireService::class, new DepotExcelTemporaireService(
            $c->get(ExtractionRegistry::class),
            $c->get(LecteurFichierExcelImport::class),
            $c->get(FormatImportRegistry::class),
            $this->dossier,
        ));
        $this->connexion = $c->get(EntityManagerInterface::class)->getConnection();
        $this->connexion->beginTransaction();
        foreach (['sof_cdel_operation', 'sof_cdel_decision', 'sof_cdel_execution', 'sof_cdel_exception', 'sof_cdel_regle_ligne'] as $table) {
            $this->connexion->executeStatement('DELETE FROM '.$table);
        }
        require_once \dirname(__DIR__, 3).'/migrations/Version20261224120000.php';
        $migration = new Version20261224120000($this->connexion, new NullLogger());
        $migration->up(new Schema());
        foreach ($migration->getSql() as $requete) {
            $this->connexion->executeStatement($requete->getStatement());
        }
        self::getContainer()->get(ReferentielLecteur::class)->viderCache();
        self::getContainer()->get(FlechageDeterministeService::class)->reset();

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
        if (is_dir($this->dossier)) {
            foreach (new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($this->dossier, \FilesystemIterator::SKIP_DOTS), \RecursiveIteratorIterator::CHILD_FIRST) as $f) {
                $f->isDir() ? rmdir($f->getPathname()) : unlink($f->getPathname());
            }
            rmdir($this->dossier);
        }
        parent::tearDown();
    }

    public function testExerciceLigneSrotEtTitre(): void
    {
        $lot = $this->lot('2032-03-31');
        $this->ligne($lot, ['l_np' => 'COURANT', 'c_ref1' => '3229000019', 'c_ref2' => '0049  Nat:661909', 'c_nop' => 'N', 'm_regl' => '100']);
        $this->ligne($lot, ['l_np' => 'ARRIERE', 'c_ref1' => '3121001041', 'c_ref2' => '0050  Nat:612101', 'c_nop' => 'B', 'm_regl' => '200']);
        $this->ligne($lot, ['l_np' => 'ORDRE', 'c_ref1' => '3229000019', 'c_ref2' => '0051  Nat:631301', 'c_nop' => 'R', 'm_regl' => '300']);
        $this->ligne($lot, ['l_np' => 'NAT0', 'c_ref1' => '3229000020', 'c_ref2' => '0052  Nat:000000', 'c_nop' => 'B', 'm_regl' => '400']);
        $this->ligne($lot, ['l_np' => 'ILLISIBLE', 'c_ref1' => '3229000021', 'c_ref2' => '0053  Nat:', 'c_nop' => 'N', 'm_regl' => '500']);
        $this->ligne($lot, ['l_np' => 'FEVRIER', 'd_cpta' => '2032-02-10', 'c_ref1' => '3229000019', 'c_nop' => 'N', 'm_regl' => '9999']);

        $bilan = $this->service()->calculer($this->plage(3));
        self::assertSame(5, $bilan['lignes']);
        self::assertSame([
            'ARRIERE' => ['RETENU', 'ARRIERE', 'PREFIXE', 'D1', null, 3],
            'COURANT' => ['RETENU', 'COURANT', 'PREFIXE', 'AI', null, 2],
            'ILLISIBLE' => ['RETENU', 'COURANT', 'PREFIXE', 'AI', null, 0],
            'NAT0' => ['RETENU', 'COURANT', 'PREFIXE', 'AI', null, 2],
            'ORDRE' => ['HORS_SROT', 'COURANT', 'PREFIXE', null, 'Opération d’ordre', 4],
        ], $this->statuts(3));

        $synthese = $this->service()->synthese($this->plage(3));
        self::assertTrue($synthese['conservation']['ok']);
        self::assertSame(['1500.00', '1200.00', '300.00', '0.00'], [$synthese['conservation']['total_lot'], $synthese['conservation']['retenu'], $synthese['conservation']['hors_srot'], $synthese['conservation']['a_confirmer']]);
        self::assertContains('NATURE_ILLISIBLE', array_column($synthese['alertes'], 'code'));
        self::assertSame(['AI' => '1000.00', 'D1' => '200.00'], $this->fleche(3, TraitementCreditsDeleguesService::SOURCE_FLECHAGE));

        // Exécution : l'opération d'ordre (R) n'y est pas ; la nature illisible (titre 0) compte dans le
        // total de l'exercice, pas dans le détail par titre.
        self::assertSame(
            ['ex' => '1000.00', 'ant' => '200.00', 'par_titre' => ['2' => ['ex' => '500.00', 'ant' => '0.00'], '3' => ['ex' => '0.00', 'ant' => '200.00']]],
            $this->service()->blocExecution(self::ANNEE, 3),
        );
    }

    public function testUnAdNonConformeEstAConfirmerLaDecisionPermetLaClotureEtResteALaRelance(): void
    {
        $lot = $this->lot('2032-03-31');
        $this->ligne($lot, ['l_np' => 'OK', 'c_ref1' => '3229000019', 'c_nop' => 'N', 'm_regl' => '50']);
        $this->ligne($lot, ['l_np' => 'NEUF', 'c_ref1' => '330400092', 'c_nop' => 'B', 'm_regl' => '70']);
        foreach ([1, 2, 3] as $m) {
            $this->service()->calculer($this->plage($m));
        }
        self::assertSame(['A_CONFIRMER', 'ARRIERE', 'NON_CONFORME', 'D1', null, 2], $this->statuts(3)['NEUF']);
        $synthese = $this->service()->synthese($this->plage(3));
        self::assertFalse($synthese['cloture_possible']);
        self::assertStringContainsString('1 ligne à confirmer', implode(' ', $synthese['refus_cloture']));
        self::assertSame(['AI' => '50.00'], $this->fleche(3, TraitementCreditsDeleguesService::SOURCE_FLECHAGE), 'Une ligne à confirmer n’est pas reportée.');
        // Le bloc de l'exécution la compte à sa proposition (arriéré).
        self::assertSame(['ex' => '50.00', 'ant' => '70.00', 'par_titre' => ['2' => ['ex' => '50.00', 'ant' => '70.00']]], $this->service()->blocExecution(self::ANNEE, 3));

        $id = $this->service()->lignes($this->plage(3), ['statut' => 'A_CONFIRMER'])['items'][0]['id'];
        $this->assertErreur('exercice', fn () => $this->service()->decider($this->plage(3), ['ids' => [$id], 'exercice' => 'AUTRE']));
        $res = $this->service()->decider($this->plage(3), ['ids' => [$id], 'exercice' => 'ARRIERE']);
        self::assertSame(1, $res['nombre']);
        self::assertSame(['RETENU', 'ARRIERE', 'DECISION', 'D1', null, 2], $this->statuts(3)['NEUF']);
        self::assertSame(['AI' => '50.00', 'D1' => '70.00'], $this->fleche(3, TraitementCreditsDeleguesService::SOURCE_FLECHAGE));

        // Relance : la décision est retrouvée par la clé du règlement.
        $this->service()->calculer($this->plage(3));
        self::assertSame(['RETENU', 'ARRIERE', 'DECISION', 'D1', null, 2], $this->statuts(3)['NEUF']);
        self::assertTrue($this->service()->synthese($this->plage(3))['cloture_possible']);

        // Retirer la décision : la ligne redevient à confirmer ; une ligne conforme n'en attend pas.
        // (La relance a recréé les lignes du mois : nouvel identifiant.)
        $id = $this->service()->lignes($this->plage(3), ['q' => 'NEUF'])['items'][0]['id'];
        $retiree = $this->service()->annulerDecision($this->plage(3), $id);
        self::assertSame('A_CONFIRMER', $retiree['statut']['code']);
        $ok = $this->service()->lignes($this->plage(3), ['statut' => 'RETENU'])['items'][0]['id'];
        try {
            $this->service()->decider($this->plage(3), ['ids' => [$ok], 'exercice' => 'ARRIERE']);
            self::fail('Décision acceptée sur un n° d’AD conforme.');
        } catch (ConflitMetierException $e) {
            self::assertStringContainsString('conforme', $e->getMessage());
        }
        $this->service()->decider($this->plage(3), ['ids' => [$id], 'exercice' => 'COURANT', 'commentaire' => 'Zéro de tête perdu']);
        self::assertSame(['RETENU', 'COURANT', 'DECISION', 'AI', null, 2], $this->statuts(3)['NEUF']);

        self::assertTrue($this->service()->cloturer($this->plage(3))['mois_clos']);
        $this->expectException(ConflitMetierException::class);
        $this->service()->calculer($this->plage(3));
    }

    public function testUneExceptionDAdEstAppliquee(): void
    {
        $this->connexion->executeStatement("INSERT INTO sof_cdel_exception (numero_ad, exercice, motif, cree_le) VALUES ('3121001041', 'COURANT', 'AD reconduit', now())");
        $lot = $this->lot('2032-03-31');
        $this->ligne($lot, ['l_np' => 'EXC', 'c_ref1' => '3121001041', 'c_nop' => 'N', 'm_regl' => '10']);
        $this->service()->calculer($this->plage(3));
        self::assertSame(['RETENU', 'COURANT', 'EXCEPTION', 'AI', null, 2], $this->statuts(3)['EXC']);
    }

    public function testUnLotQuiSArreteAuQuinzeDuMoisEstUneSourceManquante(): void
    {
        $lot = $this->lot('2032-03-15');
        $this->ligne($lot, ['m_regl' => '10']);
        $synthese = $this->service()->synthese($this->plage(3));
        self::assertTrue($synthese['source_manquante']);
        self::assertStringContainsString('15/03/2032', $synthese['alertes'][0]['message']);
        self::assertFalse($this->service()->synthese($this->plage(2))['source_manquante']);
        try {
            $this->service()->calculer($this->plage(3));
            self::fail('Calcul accepté sans source.');
        } catch (ConflitMetierException $e) {
            self::assertStringContainsString('Source manquante', $e->getMessage());
        }
    }

    public function testLeReportNeRemplaceQueLaSourceDeLaChaine(): void
    {
        $p3 = $this->periode(3);
        $this->flecheInserer('dep_auto_avances', 'av-1', $p3, 'D1', 3, '777.00');
        $this->flecheInserer(TraitementCreditsDeleguesService::SOURCE_FLECHAGE, 'live-1', $this->periode(1), 'AI', 3, '5.00');
        $lot = $this->lot('2032-03-31');
        $this->ligne($lot, ['c_ref1' => '3229000019', 'c_nop' => 'N', 'm_regl' => '1000']);

        self::assertSame(1, $this->service()->controles($this->plage(3))['fleche_etranger']['nb']);
        $bilan = $this->service()->calculer($this->plage(3));
        self::assertSame([['code' => 'AI', 'avant' => '5.00', 'apres' => '1000.00', 'ecart' => '995.00']], $bilan['ecarts_report']);
        self::assertSame(['AI' => '1000.00'], $this->fleche(3, TraitementCreditsDeleguesService::SOURCE_FLECHAGE));
        self::assertSame(['D1' => '777.00'], $this->fleche(3, 'dep_auto_avances'), 'Les avances ne bougent pas.');
        self::assertSame(0, $this->service()->controles($this->plage(3))['fleche_etranger']['nb']);
    }

    public function testEtatSrotEtControles(): void
    {
        $lot = $this->lot('2032-03-31');
        $this->ligne($lot, ['l_np' => 'A', 'd_cpta' => '2032-01-20', 'c_ref1' => '3229000019', 'c_ref2' => 'Nat:661909', 'c_nop' => 'N', 'm_regl' => '10']);
        $this->ligne($lot, ['l_np' => 'B', 'c_ref1' => '3229000019', 'c_ref2' => 'Nat:612101', 'c_nop' => 'B', 'm_regl' => '20']);
        $this->ligne($lot, ['l_np' => 'C', 'c_ref1' => '3121001041', 'c_ref2' => 'Nat:233101', 'c_nop' => 'N', 'm_regl' => '30']);
        $this->ligne($lot, ['l_np' => 'D', 'c_ref1' => '330400092', 'c_ref2' => 'Nat:612101', 'c_nop' => 'B', 'm_regl' => '40']);
        $this->ligne($lot, ['l_np' => 'E', 'c_ref1' => '3229000077', 'c_ref2' => 'Nat:631301', 'c_nop' => 'B', 'm_regl' => '60']);
        // Situation DC déposée : AD 3229000019 réglé 45 (IG 30), AD 3229000077 réglé 60 (IG 60) ; un AD
        // absent de l'IG et une ligne d'un autre exercice sont ignorés.
        $this->deposerSituationDc([['2032', '3229000019', '45'], ['2032', '3229000077', '60'], ['2032', '3299999999', '999'], ['2031', '3229000019', '1000']]);
        $this->service()->calculer($this->plage(1));
        $this->service()->calculer($this->plage(3));

        $etat = $this->service()->etatSrot($this->plage(3));
        self::assertSame(['AI', 'D1'], array_column($etat['lignes'], 'code'));
        $ai = $etat['lignes'][0];
        self::assertSame(['10.00', '80.00', '90.00'], [$ai['mois'][0], $ai['mois'][2], $ai['total']]);
        self::assertSame(['N' => '10.00', 'B' => '80.00'], array_column($ai['disponibilites'], 'total', 'disponibilite'));
        self::assertSame('40.00', $etat['a_confirmer']['total']);

        $detail = $this->service()->detail($this->plage(3), ['mois' => 3, 'code' => 'AI', 'disponibilite' => 'B']);
        self::assertSame([2, '80.00'], [$detail['total'], $detail['montant']]);

        $controles = $this->service()->controles($this->plage(3));
        self::assertSame([['32', 'COURANT', 3, '90.00'], ['31', 'ARRIERE', 1, '30.00'], [null, 'ARRIERE', 1, '40.00']], array_map(static fn (array $p): array => [$p['prefixe'], $p['exercice'], $p['nb'], $p['montant']], $controles['prefixes']));
        $rapp = $controles['rapprochement_dc'];
        self::assertNull($rapp['message']);
        self::assertSame([2, 2, '90.00', '105.00', '15.00'], [$rapp['nb_ad_ig'], $rapp['nb_ad_communs'], $rapp['total_ig_communs'], $rapp['total_dc_communs'], $rapp['ecart']]);
        self::assertSame([['numero_ad' => '3229000019', 'ig' => '30.00', 'dc' => '45.00', 'ecart' => '15.00']], $rapp['ecarts']);
        $titres = array_map(static fn (array $t): string => $t['exercice']['code'].'·'.$t['titre'].'·'.$t['montant'], $controles['par_titre']);
        self::assertSame(['ARRIERE·3·40.00', 'ARRIERE·5·30.00', 'COURANT·2·10.00', 'COURANT·3·20.00', 'COURANT·4·60.00'], $titres);
        // Synthèse : le mois seul (le règlement de janvier, titre 2, n'y est pas).
        $duMois = array_map(static fn (array $t): string => $t['exercice']['code'].'·'.$t['titre'].'·'.$t['montant'], $this->service()->synthese($this->plage(3))['par_titre']);
        self::assertSame(['ARRIERE·3·40.00', 'ARRIERE·5·30.00', 'COURANT·3·20.00', 'COURANT·4·60.00'], $duMois);

        // Exécution : par titre, AD non conforme compté à sa proposition (arriéré).
        self::assertSame(
            ['ex' => '90.00', 'ant' => '70.00', 'par_titre' => ['2' => ['ex' => '10.00', 'ant' => '0.00'], '3' => ['ex' => '20.00', 'ant' => '40.00'], '4' => ['ex' => '60.00', 'ant' => '0.00'], '5' => ['ex' => '0.00', 'ant' => '30.00']]],
            $this->service()->blocExecution(self::ANNEE, 3),
        );
    }

    public function testLesActionsSontReserveesAuChefSof(): void
    {
        $classe = new \ReflectionClass(TraitementCreditsDeleguesController::class);
        self::assertSame('ROLE_AGENT_SOF', $classe->getAttributes(IsGranted::class)[0]->newInstance()->attribute);
        foreach (['calculer', 'decider', 'annulerDecision', 'cloturer'] as $methode) {
            self::assertSame('ROLE_CHEF_SOF', $classe->getMethod($methode)->getAttributes(IsGranted::class)[0]->newInstance()->attribute, $methode);
        }
    }

    private function service(): TraitementCreditsDeleguesService
    {
        return self::getContainer()->get(TraitementCreditsDeleguesService::class);
    }

    private function plage(int $mois): PlageDates
    {
        $debut = new \DateTimeImmutable(sprintf('%d-%02d-01', self::ANNEE, $mois));

        return new PlageDates($debut, $debut->modify('last day of this month'));
    }

    private function periode(int $mois): int
    {
        return (int) $this->connexion->fetchOne('SELECT id FROM sof_periode WHERE exercice_annee = :a AND mois = :m', ['a' => self::ANNEE, 'm' => $mois]);
    }

    private function lot(string $dateFin): int
    {
        $this->connexion->executeStatement(
            "INSERT INTO sof_lot_import (periode_id, format, parametres, fichier_nom, nb_lignes, montant_total, statut, importe_le)
             VALUES (:p, 'F1', :params, 'CDEL IG.xlsx', 0, 0, 'ACTIF', now())",
            ['p' => $this->periode(1), 'params' => json_encode(['source' => 'ig-cdel', 'mode' => 'excel', 'date_debut' => '2032-01-01', 'date_fin' => $dateFin])],
        );

        return (int) $this->connexion->lastInsertId();
    }

    /**
     * @param array<string, mixed> $valeurs
     */
    private function ligne(int $lot, array $valeurs): void
    {
        ++$this->numero;
        $this->connexion->insert('sof_ig_operation', ['lot_id' => $lot] + $valeurs + [
            'c_pca' => '2900', 'd_cpta' => '2032-03-10', 'n_regl' => (string) (50000000 + $this->numero), 'n_lig_r' => 1,
            'l_np' => 'BENEFICIAIRE '.$this->numero, 'c_it' => '4742-', 'c_ref1' => '3229000019', 'c_ref2' => '0049  Nat:661909',
            'm_regl' => '1', 'c_nop' => 'N', 'c_mdr' => '0',
        ]);
    }

    /**
     * @param list<array{0: string, 1: string, 2: string}> $lignes exercice, n° d'AD, montant réglé
     */
    private function deposerSituationDc(array $lignes): void
    {
        $entetes = ['AAGEST', 'C_PCB', 'L_PCB', 'N_AD', 'C_MIN', 'C_MIS', 'L_MIS', 'C_PROG', 'C_ACT', 'C_TITR', 'C_BOP', 'C_UO', 'L_UO', 'M_DEL', 'M_REGL', 'RAP'];
        $rows = [$entetes];
        foreach ($lignes as [$exercice, $ad, $regle]) {
            $rows[] = [$exercice, '2900', 'TP', $ad, '51', 'K1', 'Mission', '101', '1', '3', '1', '1', 'UO', '1000', $regle, '0'];
        }
        $classeur = new Spreadsheet();
        $classeur->getActiveSheet()->fromArray($rows);
        $chemin = tempnam(sys_get_temp_dir(), 'cdel_').'.xlsx';
        (new Xlsx($classeur))->save($chemin);
        self::getContainer()->get(DepotExcelTemporaireService::class)->deposer('dc-cdel', new UploadedFile($chemin, 'CDEL.xlsx', null, null, true), null, '2032-01-01', '2032-03-31');
    }

    private function flecheInserer(string $source, string $id, int $periode, string $code, int $mois, string $montant): void
    {
        $this->connexion->insert('sof_ligne_flechee', ['source_table' => $source, 'source_id' => $id, 'periode_id' => $periode, 'sens' => 'DEPENSE', 'rubrique_code' => $code, 'mois' => $mois, 'montant' => $montant]);
    }

    /**
     * @return array<string, string>
     */
    private function fleche(int $mois, string $source): array
    {
        return array_map(static fn (mixed $m): string => bcadd((string) $m, '0', 2), $this->connexion->fetchAllKeyValue(
            'SELECT rubrique_code, sum(montant) FROM sof_ligne_flechee lf JOIN sof_periode p ON p.id = lf.periode_id
             WHERE p.exercice_annee = :a AND lf.mois = :m AND lf.source_table = :s GROUP BY rubrique_code ORDER BY rubrique_code',
            ['a' => self::ANNEE, 'm' => $mois, 's' => $source],
        ));
    }

    /**
     * @return array<string, array{0: string, 1: string, 2: string, 3: ?string, 4: ?string, 5: int}> bénéficiaire → statut, exercice, source, code, motif, titre
     */
    private function statuts(int $mois): array
    {
        $out = [];
        foreach ($this->connexion->fetchAllAssociative('SELECT beneficiaire, statut, exercice, source_exercice, code_srot, motif, titre FROM sof_cdel_operation WHERE exercice_annee = :a AND mois = :m ORDER BY beneficiaire', ['a' => self::ANNEE, 'm' => $mois]) as $l) {
            $out[(string) $l['beneficiaire']] = [(string) $l['statut'], (string) $l['exercice'], (string) $l['source_exercice'], $l['code_srot'], $l['motif'], (int) $l['titre']];
        }

        return $out;
    }

    private function assertErreur(string $champ, callable $action): void
    {
        try {
            $action();
            self::fail('Refus attendu sur '.$champ.'.');
        } catch (DonneesInvalidesException $e) {
            self::assertArrayHasKey($champ, $e->getErreurs(), $e->getMessage());
        }
    }
}
