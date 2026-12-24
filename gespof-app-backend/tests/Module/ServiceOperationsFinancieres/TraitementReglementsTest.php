<?php

declare(strict_types=1);

namespace App\Tests\Module\ServiceOperationsFinancieres;

use App\Module\ServiceOperationsFinancieres\Commun\Support\PlageDates;
use App\Module\ServiceOperationsFinancieres\Depenses\Reglements\Controller\TraitementReglementsController;
use App\Module\ServiceOperationsFinancieres\Depenses\Reglements\Service\TraitementReglementsService;
use App\Module\ServiceOperationsFinancieres\Referentiels\Parametrable\Service\ReferentielLecteur;
use App\Module\ServiceOperationsFinancieres\Referentiels\Service\FlechageDeterministeService;
use App\Shared\Exception\ConflitMetierException;
use App\Shared\Exception\DonneesInvalidesException;
use Doctrine\DBAL\Connection;
use Doctrine\DBAL\Schema\Schema;
use Doctrine\ORM\EntityManagerInterface;
use DoctrineMigrations\Version20261224100000;
use Psr\Log\NullLogger;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Security\Http\Attribute\IsGranted;

/**
 * Chaîne « Règlements sur ordonnances » sur un lot dc-regl construit à la main (exercice 2032,
 * périodes de janvier à mars, transaction annulée) : classement, doublons, à classer et décision,
 * source manquante, report SROT de la seule source de la chaîne, conservation, clôture, contrôles.
 */
final class TraitementReglementsTest extends KernelTestCase
{
    private const ANNEE = 2032;

    private Connection $connexion;
    private int $numero = 0;

    protected static function getKernelClass(): string
    {
        return \App\Kernel::class;
    }

    protected function setUp(): void
    {
        self::bootKernel();
        $this->connexion = self::getContainer()->get(EntityManagerInterface::class)->getConnection();
        $this->connexion->beginTransaction();
        foreach (['sof_reglement_ligne', 'sof_reglement_decision', 'sof_reglement_execution', 'sof_reglement_regle'] as $table) {
            $this->connexion->executeStatement('DELETE FROM '.$table);
        }
        require_once \dirname(__DIR__, 3).'/migrations/Version20261224100000.php';
        $migration = new Version20261224100000($this->connexion, new NullLogger());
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
        parent::tearDown();
    }

    public function testChaqueReglementEstClasseParLesRegles(): void
    {
        $lot = $this->lot('2032-03-31');
        $this->ligne($lot, ['ordonnance' => 'B', 'type' => 'ANT', 'titre' => '2', 'nat' => '661901', 'm_regl' => '100']);
        $this->ligne($lot, ['ordonnance' => 'A', 'type' => 'ANT', 'titre' => '2', 'nat' => '661201', 'm_regl' => '200']);
        $this->ligne($lot, ['ordonnance' => 'SOLDE', 'type' => 'EX', 'titre' => '2', 'nat' => '661201', 'm_regl' => '300']);
        $this->ligne($lot, ['ordonnance' => 'O', 'type' => 'EX', 'titre' => '2', 'nat' => '663101', 'm_regl' => '400']);
        $this->ligne($lot, ['ordonnance' => 'AGC', 'categ' => 'AGC', 'type' => 'EX', 'titre' => '3', 'nat' => '606301', 'm_regl' => '500']);
        $this->ligne($lot, ['ordonnance' => 'MODE', 'type' => 'EX', 'titre' => '3', 'nat' => '606301', 'mdr' => '710', 'm_regl' => '600']);
        $this->ligne($lot, ['ordonnance' => 'FEV', 'dat_regl' => '2032-02-10', 'nat' => '606301', 'm_regl' => '9999']);

        $bilan = $this->service()->calculer($this->plage(3));
        self::assertSame(6, $bilan['lignes'], 'Seuls les règlements de mars.');

        self::assertSame([
            'A' => ['RETENU', 'A', null, 120],
            'AGC' => ['HORS_SROT', null, 'Agence comptable', 10],
            'B' => ['RETENU', 'B', null, 110],
            'MODE' => ['HORS_SROT', null, 'Mode de règlement 700 et plus', 20],
            'O' => ['RETENU', 'O', null, 310],
            'SOLDE' => ['HORS_SROT', null, 'Solde courante', 330],
        ], $this->statuts(3));

        $synthese = $this->service()->synthese($this->plage(3));
        self::assertTrue($synthese['conservation']['ok']);
        self::assertSame(['2100.00', '700.00', '1400.00', '0.00'], [$synthese['conservation']['total_lot'], $synthese['conservation']['retenu'], $synthese['conservation']['hors_srot'], $synthese['conservation']['a_classer']]);
        self::assertSame(['Janvier', 'Février'], array_map(static fn (string $r): string => explode(' : ', $r)[0], $synthese['refus_cloture']), 'Mars est prêt ; janvier et février ne sont pas calculés.');
        self::assertSame(['A' => '200.00', 'B' => '100.00', 'O' => '400.00'], $this->fleche(3, TraitementReglementsService::SOURCE_FLECHAGE));
    }

    public function testDeuxLignesIdentiquesDonnentUneRetenueEtUnDoublon(): void
    {
        $lot = $this->lot('2032-03-31');
        $commun = ['ordonnance' => 'D1', 'n_regl' => '1', 'type' => 'ANT', 'titre' => '3', 'nat' => '606301', 'm_regl' => '1000'];
        $this->ligne($lot, $commun);
        $this->ligne($lot, $commun + ['est_doublon' => true]);

        $this->service()->calculer($this->plage(3));
        $synthese = $this->service()->synthese($this->plage(3));
        $cartes = array_column($synthese['cartes'], null, 'statut');
        self::assertSame([1, '1000.00'], [$cartes['RETENU']['nb'], $cartes['RETENU']['montant']]);
        self::assertSame([1, '1000.00'], [$cartes['DOUBLON']['nb'], $cartes['DOUBLON']['montant']]);
        self::assertTrue($synthese['conservation']['ok']);
        self::assertSame(['D' => '1000.00'], $this->fleche(3, TraitementReglementsService::SOURCE_FLECHAGE));
        self::assertCount(1, $this->service()->controles($this->plage(3))['doublons']['mois']);
    }

    public function testUneNatureVideEstAClasserLaDecisionPermetLaClotureEtResteALaRelance(): void
    {
        $lot = $this->lot('2032-03-31');
        $this->ligne($lot, ['ordonnance' => 'OK', 'type' => 'EX', 'titre' => '3', 'nat' => '611101', 'm_regl' => '50']);
        $this->ligne($lot, ['ordonnance' => 'VIDE', 'type' => 'EX', 'titre' => '3', 'nat' => null, 'm_regl' => '70']);

        $this->service()->calculer($this->plage(3));
        $synthese = $this->service()->synthese($this->plage(3));
        self::assertFalse($synthese['cloture_possible']);
        self::assertStringContainsString('Janvier : Le mois n’est pas calculé', implode(' ', $synthese['refus_cloture']), 'Les mois précédents encore ouverts comptent.');
        $this->service()->calculer($this->plage(1));
        $this->service()->calculer($this->plage(2));
        $synthese = $this->service()->synthese($this->plage(3));
        self::assertSame(['Mars : 1 règlement à classer : décidez d’une ligne SROT ou d’un motif hors SROT.'], $synthese['refus_cloture']);
        self::assertContains('A_CLASSER', array_column($synthese['alertes'], 'code'));
        try {
            $this->service()->cloturer($this->plage(3));
            self::fail('Clôture acceptée avec un règlement à classer.');
        } catch (ConflitMetierException $e) {
            self::assertStringContainsString('Mars : 1 règlement à classer', $e->getMessage());
        }

        $vide = $this->service()->lignes($this->plage(3), ['statut' => 'A_CLASSER'])['items'][0];
        self::assertStringContainsString('Nature absente', (string) $vide['raison']);
        $this->assertErreur('commentaire', fn () => $this->service()->decider($this->plage(3), $vide['id'], ['code_srot' => 'Z']));
        $this->assertErreur('code_srot', fn () => $this->service()->decider($this->plage(3), $vide['id'], ['code_srot' => 'ZZ9', 'commentaire' => 'x']));
        $decide = $this->service()->decider($this->plage(3), $vide['id'], ['code_srot' => 'Z', 'commentaire' => 'Fournitures, nature absente du lot']);
        self::assertSame(['RETENU', 'Z', true], [$decide['statut']['code'], $decide['code_srot'], $decide['decision']]);
        self::assertSame(['Y' => '50.00', 'Z' => '70.00'], $this->fleche(3, TraitementReglementsService::SOURCE_FLECHAGE), 'Le report suit la décision.');

        // Relance : la décision est retrouvée par la clé du règlement.
        $this->service()->calculer($this->plage(3));
        self::assertSame(['RETENU', 'Z', null, null], $this->statuts(3)['VIDE']);
        self::assertTrue($this->service()->synthese($this->plage(3))['cloture_possible']);

        $apres = $this->service()->cloturer($this->plage(3));
        self::assertTrue($apres['mois_clos']);
        $this->expectException(ConflitMetierException::class);
        $this->service()->calculer($this->plage(3));
    }

    public function testUneDecisionNeSePrendQueSurUnReglementAClasser(): void
    {
        $lot = $this->lot('2032-03-31');
        $this->ligne($lot, ['ordonnance' => 'OK', 'type' => 'EX', 'titre' => '3', 'nat' => '611101', 'm_regl' => '50']);
        $this->service()->calculer($this->plage(3));
        $id = $this->service()->lignes($this->plage(3), [])['items'][0]['id'];
        $this->expectException(ConflitMetierException::class);
        $this->expectExceptionMessage('classé par la règle 350');
        $this->service()->decider($this->plage(3), $id, ['code_srot' => 'Z', 'commentaire' => 'x']);
    }

    public function testUnLotQuiSArreteAuQuinzeDuMoisEstUneSourceManquante(): void
    {
        $lot = $this->lot('2032-03-15');
        $this->ligne($lot, ['nat' => '606301', 'm_regl' => '10']);
        $synthese = $this->service()->synthese($this->plage(3));
        self::assertTrue($synthese['source_manquante']);
        self::assertStringContainsString('15/03/2032', $synthese['alertes'][0]['message']);
        self::assertFalse($this->service()->synthese($this->plage(2))['source_manquante'], 'Le même lot couvre février.');
        try {
            $this->service()->calculer($this->plage(3));
            self::fail('Calcul accepté sans source.');
        } catch (ConflitMetierException $e) {
            self::assertStringContainsString('Source manquante', $e->getMessage());
        }
        self::assertSame(0, (int) $this->connexion->fetchOne('SELECT count(*) FROM sof_reglement_ligne'));
    }

    public function testLeReportNeRemplaceQueLaSourceDeLaChaine(): void
    {
        $p3 = $this->periode(3);
        $p1 = $this->periode(1);
        // Une avance sur la même ligne D, et une ligne de l'ancienne page rattachée à janvier pour mars.
        $this->fleche_inserer('dep_auto_avances', 'av-1', $p3, 'D', 3, '777.00');
        $this->fleche_inserer(TraitementReglementsService::SOURCE_FLECHAGE, 'live-1', $p1, 'D', 3, '5.00');
        $lot = $this->lot('2032-03-31');
        $this->ligne($lot, ['type' => 'ANT', 'titre' => '3', 'nat' => '606301', 'm_regl' => '1000']);

        $avant = $this->service()->controles($this->plage(3))['fleche_etranger'];
        self::assertSame(1, $avant['nb']);
        $bilan = $this->service()->calculer($this->plage(3));
        self::assertSame([['code' => 'D', 'avant' => '5.00', 'apres' => '1000.00', 'ecart' => '995.00']], $bilan['ecarts_report']);
        self::assertSame(['D' => '1000.00'], $this->fleche(3, TraitementReglementsService::SOURCE_FLECHAGE));
        self::assertSame(['D' => '777.00'], $this->fleche(3, 'dep_auto_avances'), 'Les avances ne bougent pas.');
        self::assertSame(0, $this->service()->controles($this->plage(3))['fleche_etranger']['nb']);
        self::assertSame($p3, (int) $this->connexion->fetchOne("SELECT periode_id FROM sof_ligne_flechee WHERE source_table = 'dep_auto_ordonnances'"));
    }

    public function testEtatSrotEtControles(): void
    {
        $lot = $this->lot('2032-03-31');
        $this->ligne($lot, ['ordonnance' => 'J', 'dat_regl' => '2032-01-20', 'type' => 'ANT', 'titre' => '3', 'nat' => '606301', 'm_regl' => '10']);
        $this->ligne($lot, ['ordonnance' => 'M', 'type' => 'EX', 'titre' => '3', 'nat' => '613209', 'm_regl' => '20']);
        $this->ligne($lot, ['ordonnance' => 'S', 'type' => 'EX', 'titre' => '2', 'nat' => '661201', 'm_regl' => '30']);
        $this->ligne($lot, ['ordonnance' => 'T', 'type' => 'EX', 'categ' => 'TPG', 'titre' => '4', 'nat' => '631104', 'mdr' => '101', 'm_regl' => '40']);
        $this->service()->calculer($this->plage(1));
        $this->service()->calculer($this->plage(3));

        $etat = $this->service()->etatSrot($this->plage(3));
        self::assertSame([1, 3], $etat['mois_calcules']);
        self::assertSame(['ANT', 'COURANT'], array_column($etat['blocs'], 'bloc'));
        $ant = array_column($etat['blocs'][0]['lignes'], null, 'code');
        self::assertSame('10.00', $ant['D']['mois'][0]);
        self::assertSame(['A', 'B', 'B2', 'C', 'D'], array_slice(array_keys($ant), 0, 5), 'Ordre de la nomenclature.');
        $cour = array_column($etat['blocs'][1]['lignes'], null, 'code');
        self::assertSame(['20.00', '40.00'], [$cour['Z']['mois'][2], $cour['AB']['mois'][2]]);
        self::assertSame('70.00', $etat['total']['total']);
        self::assertSame(['Solde courante', '30.00'], [$etat['hors_srot'][0]['motif'], $etat['hors_srot'][0]['total']]);
        self::assertStringContainsString('dépenses manuelles', (string) $etat['hors_srot'][0]['explication']);

        $detail = $this->service()->detail($this->plage(3), ['mois' => 3, 'code' => 'Z']);
        self::assertSame([1, 'M'], [$detail['total'], $detail['items'][0]['ordonnance']]);

        $controles = $this->service()->controles($this->plage(3));
        self::assertSame(['nb' => 1, 'montant' => '30.00'], $controles['hors_srot'][0]['mois']);
        // Exécution : catégorie REG seulement ; TPG retenu par la chaîne (AB) en sort.
        $titres = array_column($controles['rapprochement']['titres'], null, 'titre');
        self::assertSame(['30.00', '30.00', '0.00'], [$titres['3']['chaine'], $titres['3']['execution'], $titres['3']['ecart']]);
        self::assertSame(['40.00', '0.00', '40.00'], [$titres['4']['chaine'], $titres['4']['execution'], $titres['4']['ecart']]);
        self::assertSame([['libelle' => 'Retenu', 'nb' => 1, 'montant' => '40.00']], $controles['rapprochement']['chaine_seulement']);
    }

    public function testLesActionsSontReserveesAuChefSof(): void
    {
        $classe = new \ReflectionClass(TraitementReglementsController::class);
        self::assertSame('ROLE_AGENT_SOF', $classe->getAttributes(IsGranted::class)[0]->newInstance()->attribute);
        foreach (['calculer', 'decider', 'annulerDecision', 'cloturer'] as $methode) {
            self::assertSame('ROLE_CHEF_SOF', $classe->getMethod($methode)->getAttributes(IsGranted::class)[0]->newInstance()->attribute, $methode);
        }
    }

    private function service(): TraitementReglementsService
    {
        return self::getContainer()->get(TraitementReglementsService::class);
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
             VALUES (:p, 'F2', :params, 'REGL.xlsx', 0, 0, 'ACTIF', now())",
            ['p' => $this->periode(1), 'params' => json_encode(['source' => 'dc-regl', 'mode' => 'excel', 'date_debut' => '2032-01-01', 'date_fin' => $dateFin])],
        );

        return (int) $this->connexion->lastInsertId();
    }

    /**
     * @param array<string, mixed> $valeurs
     */
    private function ligne(int $lot, array $valeurs): void
    {
        ++$this->numero;
        $l = $valeurs + [
            'type' => 'EX', 'type_1' => 'FCT', 'categ' => 'REG', 'ex' => '2032', 'dat_regl' => '2032-03-10',
            'ordonnance' => 'ORD'.$this->numero, 'n_regl' => '1', 'titre' => '3', 'nat' => '606301', 'nature' => 'Libellé',
            'mdr' => '101', 'nom' => 'Bénéficiaire '.$this->numero, 'm_regl' => '1', 'est_doublon' => false,
        ];
        $this->connexion->insert('sof_dc_reglement', ['lot_id' => $lot] + $l, ['est_doublon' => \Doctrine\DBAL\ParameterType::BOOLEAN]);
    }

    private function fleche_inserer(string $source, string $id, int $periode, string $code, int $mois, string $montant): void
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
     * @return array<string, array{0: string, 1: ?string, 2: ?string, 3: ?int}> ordonnance → statut, code, motif, règle
     */
    private function statuts(int $mois): array
    {
        $out = [];
        foreach ($this->connexion->fetchAllAssociative('SELECT ordonnance, statut, code_srot, motif, regle_ordre FROM sof_reglement_ligne WHERE exercice_annee = :a AND mois = :m ORDER BY ordonnance', ['a' => self::ANNEE, 'm' => $mois]) as $l) {
            $out[(string) $l['ordonnance']] = [(string) $l['statut'], $l['code_srot'], $l['motif'], $l['regle_ordre'] !== null ? (int) $l['regle_ordre'] : null];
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
