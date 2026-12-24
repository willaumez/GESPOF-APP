<?php

declare(strict_types=1);

namespace App\Tests\Module\ServiceOperationsFinancieres;

use App\Module\ServiceOperationsFinancieres\Commun\Support\PlageDates;
use App\Module\ServiceOperationsFinancieres\Depenses\Avances\Controller\TraitementAvancesController;
use App\Module\ServiceOperationsFinancieres\Depenses\Avances\Service\TraitementAvancesService;
use App\Module\ServiceOperationsFinancieres\Referentiels\Parametrable\Service\FlechageParametrableService;
use App\Module\ServiceOperationsFinancieres\Referentiels\Parametrable\Service\ReferentielLecteur;
use App\Module\ServiceOperationsFinancieres\Referentiels\Service\FlechageDeterministeService;
use App\Shared\Exception\ConflitMetierException;
use App\Shared\Exception\DonneesInvalidesException;
use Doctrine\DBAL\Connection;
use Doctrine\DBAL\Schema\Schema;
use Doctrine\ORM\EntityManagerInterface;
use DoctrineMigrations\Version20261224150000;
use Psr\Log\NullLogger;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Security\Http\Attribute\IsGranted;

/**
 * Chaîne « Avances au budget » sur deux lots construits à la main (exercice 2032, comptes 4701-532 de
 * l'exercice et 4701-531 antérieur, transaction annulée) : natures à 2 et à 6 chiffres, opération
 * d'ordre, solde courante, nature absente reclassée et gardée à la relance, nature à classer qui bloque
 * la clôture, lot vide présent, source manquante, report de la seule source des avances, bloc de
 * l'exécution, contrôles.
 */
final class TraitementAvancesTest extends KernelTestCase
{
    private const ANNEE = 2032;
    private const EX = '4701-532';
    private const ANT = '4701-531';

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
        foreach (['sof_avance_operation', 'sof_avance_decision', 'sof_avance_execution', 'sof_avance_nature', 'sof_titre_grande_nature'] as $table) {
            $this->connexion->executeStatement('DELETE FROM '.$table);
        }
        require_once \dirname(__DIR__, 3).'/migrations/Version20261224150000.php';
        $migration = new Version20261224150000($this->connexion, new NullLogger());
        $migration->up(new Schema());
        foreach ($migration->getSql() as $requete) {
            $this->connexion->executeStatement($requete->getStatement());
        }
        self::getContainer()->get(ReferentielLecteur::class)->viderCache();
        self::getContainer()->get(FlechageParametrableService::class)->reset();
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

    public function testClassementParLeReferentielEtLesReglesDesReglements(): void
    {
        $lot = $this->lots();
        $this->ligne($lot, 'A', self::EX, 'B', 602504, '100');
        $this->ligne($lot, 'B', self::ANT, 'B', 602504, '200');
        $this->ligne($lot, 'C', self::EX, 'N', 51, '300');
        $this->ligne($lot, 'D', self::EX, 'B', 661901, '400');
        $this->ligne($lot, 'E', self::ANT, 'B', 661901, '500');
        $this->ligne($lot, 'F', self::EX, 'R', 602504, '600');
        $this->ligne($lot, 'G', self::ANT, 'N', null, '700');
        $this->ligne($lot, 'H', self::EX, 'B', 98, '800');

        $this->service()->calculer($this->plage(3));

        self::assertSame([
            'A' => ['RETENU', 'EXERCICE', 'Z', null, 3, 3],
            'B' => ['RETENU', 'ANTERIEURE', 'D', null, 3, 3],
            'C' => ['RETENU', 'EXERCICE', 'X', null, 0, 3],
            'D' => ['HORS_SROT', 'EXERCICE', null, 'Solde courante', 2, 0],
            'E' => ['RETENU', 'ANTERIEURE', 'B', null, 2, 2],
            'F' => ['HORS_SROT', 'EXERCICE', null, 'Opération d’ordre', 3, 0],
            'G' => ['HORS_SROT', 'ANTERIEURE', null, 'Nature absente', 0, 0],
            'H' => ['A_CLASSER', 'EXERCICE', null, 'Nature à 2 chiffres absente du référentiel', 0, 0],
        ], $this->statuts(3));

        $synthese = $this->service()->synthese($this->plage(3));
        self::assertTrue($synthese['conservation']['ok']);
        self::assertSame('3600.00', $synthese['conservation']['total_lot']);
        self::assertFalse($synthese['cloture_possible'], 'Une ligne à classer bloque la clôture.');
        self::assertContains('A_CLASSER', array_column($synthese['alertes'], 'code'));
        self::assertContains('NATURE_ABSENTE', array_column($synthese['alertes'], 'code'));
        $this->assertConflit(fn () => $this->service()->cloturer($this->plage(3)));

        self::assertSame(
            ['ex' => '400.00', 'ant' => '700.00', 'par_titre' => ['2' => ['ex' => '0.00', 'ant' => '500.00'], '3' => ['ex' => '400.00', 'ant' => '200.00']]],
            $this->service()->blocExecution(self::ANNEE, 3),
        );
    }

    public function testUneNatureAbsenteReclasseeEstGardeeALaRelance(): void
    {
        $lot = $this->lots();
        $this->ligne($lot, 'G', self::ANT, 'N', null, '700');
        $this->ligne($lot, 'A', self::EX, 'B', 602504, '100');
        $this->service()->calculer($this->plage(3));
        $g = $this->idDe('G');

        $this->assertErreur('commentaire', fn () => $this->service()->decider($this->plage(3), $g, ['code_srot' => 'D']));
        $this->assertErreur('code_srot', fn () => $this->service()->decider($this->plage(3), $g, ['code_srot' => 'G1', 'commentaire' => 'x']));
        $this->assertConflit(fn () => $this->service()->decider($this->plage(3), $this->idDe('A'), ['code_srot' => 'D', 'commentaire' => 'x']));

        $decide = $this->service()->decider($this->plage(3), $g, ['code_srot' => 'D', 'commentaire' => 'Nature connue : fournitures']);
        self::assertSame(['RETENU', 'D', 'DECISION', true], [$decide['statut']['code'], $decide['code_srot'], $decide['source']['code'], $decide['decision']]);
        self::assertSame(['D' => '700.00', 'Z' => '100.00'], $this->fleche(3, TraitementAvancesService::SOURCE_FLECHAGE));

        $this->service()->calculer($this->plage(3));
        self::assertSame(['RETENU', 'ANTERIEURE', 'D', null, 0, 0], $this->statuts(3)['G'], 'Décision gardée à la relance.');
        self::assertSame(1, $this->service()->synthese($this->plage(3))['decisions']);

        $annule = $this->service()->annulerDecision($this->plage(3), $this->idDe('G'));
        self::assertSame(['HORS_SROT', 'Nature absente'], [$annule['statut']['code'], $annule['motif']]);
    }

    public function testUnLotVideEstPresentUnLotAbsentEstUneSourceManquante(): void
    {
        $lot = $this->lot('ig-avances-4701', '2032-03-31');
        $this->ligne($lot, 'A', self::EX, 'B', 602504, '100');
        $this->assertConflit(fn () => $this->service()->calculer($this->plage(3)));
        self::assertTrue($this->service()->synthese($this->plage(3))['source_manquante']);

        $this->lot('ig-avances-4706', '2032-02-29');
        $synthese = $this->service()->synthese($this->plage(3));
        self::assertStringContainsString('s’arrête au 29/02/2032', $synthese['alertes'][0]['message']);
        self::assertTrue($this->service()->synthese($this->plage(2))['source_manquante'] === false, 'Février couvert par les deux lots.');

        $this->lot('ig-avances-4706', '2032-03-31', vide: true);
        $this->service()->calculer($this->plage(3));
        self::assertSame(['A' => ['RETENU', 'EXERCICE', 'Z', null, 3, 3]], $this->statuts(3));
        self::assertSame([0, true], [$this->service()->synthese($this->plage(3))['lots'][1]['lot']['nb_lignes'], $this->service()->synthese($this->plage(3))['lots'][1]['couvre_le_mois']]);
    }

    public function testLeReportNeRemplaceQueLaSourceDesAvances(): void
    {
        $lot = $this->lots();
        $this->ligne($lot, 'A', self::EX, 'B', 602504, '100');
        $this->ligne($lot, 'B', self::ANT, 'B', 602504, '200');
        $this->flecheInserer('dep_manuelles', 'autre:1', $this->periode(3), 'Z', 3, '999');
        $this->flecheInserer(TraitementAvancesService::SOURCE_FLECHAGE, 'avances:Z:2032-03', $this->periode(3), 'Z', 3, '55');

        $bilan = $this->service()->calculer($this->plage(3));

        self::assertSame(['D' => '200.00', 'Z' => '100.00'], $this->fleche(3, TraitementAvancesService::SOURCE_FLECHAGE));
        self::assertSame(['Z' => '999.00'], $this->fleche(3, 'dep_manuelles'));
        self::assertSame([['code' => 'D', 'avant' => '0.00', 'apres' => '200.00', 'ecart' => '200.00'], ['code' => 'Z', 'avant' => '55.00', 'apres' => '100.00', 'ecart' => '45.00']], $bilan['ecarts_report']);
    }

    public function testEtatSrotEtControles(): void
    {
        $lot = $this->lots();
        $this->ligne($lot, 'A', self::EX, 'B', 602504, '100', '2032-01-15');
        $this->ligne($lot, 'B', self::ANT, 'B', 221201, '200');
        $this->ligne($lot, 'D', self::EX, 'B', 661901, '400');
        $this->ligne($lot, 'G', self::ANT, 'N', null, '700');
        $this->service()->calculer($this->plage(1));
        $this->service()->calculer($this->plage(3));

        $etat = $this->service()->etatSrot($this->plage(3));
        self::assertSame(['ANTERIEURE', 'EXERCICE'], array_map(static fn (array $b): string => $b['exercice']['code'], $etat['blocs']));
        self::assertSame([['I', '200.00']], array_map(static fn (array $l): array => [$l['code'], $l['mois'][2]], $etat['blocs'][0]['lignes']));
        self::assertSame([['Z', '100.00', '100.00']], array_map(static fn (array $l): array => [$l['code'], $l['mois'][0], $l['total']], $etat['blocs'][1]['lignes']));
        self::assertSame(['Nature absente' => '700.00', 'Solde courante' => '400.00'], array_column($etat['hors_srot'], 'total', 'motif'));
        self::assertSame('Payée sur avance, comptée par les dépenses manuelles (ligne N).', array_column($etat['hors_srot'], 'explication', 'motif')['Solde courante']);

        $detail = $this->service()->detail($this->plage(3), ['mois' => 3, 'code' => 'I', 'exercice' => 'ANTERIEURE']);
        self::assertSame([1, '200.00'], [$detail['total'], $detail['montant']]);

        $controles = $this->service()->controles($this->plage(3));
        self::assertSame([[self::EX, 'EXERCICE', 2, '500.00'], [self::ANT, 'ANTERIEURE', 2, '900.00']], array_map(static fn (array $c): array => [$c['compte'], $c['exercice'], $c['nb'], $c['montant']], $controles['par_compte']));
        self::assertSame(['Nature absente' => '700.00', 'Solde courante' => '400.00'], array_column($controles['hors_srot'], 'montant', 'motif'));
        self::assertSame([[3, '100.00', '0.00'], [5, '0.00', '200.00']], array_map(static fn (array $t): array => [$t['titre'], $t['ex'], $t['ant']], $controles['par_titre']));
        self::assertSame(0, $controles['fleche_etranger']['nb']);
    }

    public function testLesActionsSontReserveesAuChefSof(): void
    {
        $classe = new \ReflectionClass(TraitementAvancesController::class);
        self::assertSame('ROLE_AGENT_SOF', $classe->getAttributes(IsGranted::class)[0]->newInstance()->attribute);
        foreach (['calculer', 'decider', 'annulerDecision', 'cloturer'] as $methode) {
            self::assertSame('ROLE_CHEF_SOF', $classe->getMethod($methode)->getAttributes(IsGranted::class)[0]->newInstance()->attribute, $methode);
        }
    }

    private function service(): TraitementAvancesService
    {
        return self::getContainer()->get(TraitementAvancesService::class);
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

    /** Lot 4701 au 31/03 et lot 4706 vide au 31/03 ; rend le lot 4701. */
    private function lots(): int
    {
        $lot = $this->lot('ig-avances-4701', '2032-03-31');
        $this->lot('ig-avances-4706', '2032-03-31', vide: true);

        return $lot;
    }

    private function lot(string $source, string $dateFin, bool $vide = false): int
    {
        $parametres = ['source' => $source, 'mode' => 'excel', 'date_debut' => '2032-01-01', 'date_fin' => $dateFin] + ($vide ? ['lot_vide' => 'Aucune opération sur le compte pour la période.'] : []);
        $this->connexion->executeStatement(
            "INSERT INTO sof_lot_import (periode_id, format, parametres, fichier_nom, nb_lignes, montant_total, statut, importe_le)
             VALUES (:p, 'F1', :params, 'COMPTA.xlsx', 0, 0, 'ACTIF', now())",
            ['p' => $this->periode(1), 'params' => json_encode($parametres)],
        );

        return (int) $this->connexion->lastInsertId();
    }

    private function ligne(int $lot, string $nom, string $compte, string $disponibilite, ?int $nature, string $montant, string $date = '2032-03-10'): void
    {
        ++$this->numero;
        $this->connexion->insert('sof_ig_operation', [
            'lot_id' => $lot, 'c_pca' => '1140', 'd_cpta' => $date, 'n_regl' => (string) (68000000 + $this->numero), 'n_lig_r' => 1,
            'l_np' => $nom, 'c_it' => $compte, 'c_nat' => $nature !== null ? (string) $nature : null, 'm_regl' => $montant, 'c_nop' => $disponibilite, 'c_mdr' => '0',
        ]);
    }

    private function idDe(string $beneficiaire): int
    {
        return (int) $this->connexion->fetchOne('SELECT id FROM sof_avance_operation WHERE beneficiaire = :b', ['b' => $beneficiaire]);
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
     * @return array<string, array{0: string, 1: string, 2: ?string, 3: ?string, 4: int, 5: int}> bénéficiaire → statut, exercice, code, motif, titre, titre budgétaire
     */
    private function statuts(int $mois): array
    {
        $out = [];
        foreach ($this->connexion->fetchAllAssociative('SELECT beneficiaire, statut, exercice, code_srot, motif, titre, titre_budgetaire FROM sof_avance_operation WHERE exercice_annee = :a AND mois = :m ORDER BY beneficiaire', ['a' => self::ANNEE, 'm' => $mois]) as $l) {
            $out[(string) $l['beneficiaire']] = [(string) $l['statut'], (string) $l['exercice'], $l['code_srot'], $l['motif'], (int) $l['titre'], (int) $l['titre_budgetaire']];
        }

        return $out;
    }

    private function assertErreur(string $champ, callable $action): void
    {
        try {
            $action();
            self::fail('Refus attendu sur '.$champ);
        } catch (DonneesInvalidesException $e) {
            self::assertArrayHasKey($champ, $e->getErreurs(), $e->getMessage());
        }
    }

    private function assertConflit(callable $action): void
    {
        try {
            $action();
            self::fail('Refus attendu.');
        } catch (ConflitMetierException) {
            self::addToAssertionCount(1);
        }
    }
}
