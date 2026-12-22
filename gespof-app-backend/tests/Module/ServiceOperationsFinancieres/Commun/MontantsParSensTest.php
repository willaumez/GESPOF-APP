<?php

declare(strict_types=1);

namespace App\Tests\Module\ServiceOperationsFinancieres\Commun;

use App\Module\ServiceOperationsFinancieres\Srot\Service\RdModelCumulService;
use App\Module\ServiceOperationsFinancieres\Srot\Service\SrotSituationService;
use Doctrine\DBAL\Connection;
use Doctrine\DBAL\Schema\Schema;
use Doctrine\ORM\EntityManagerInterface;
use DoctrineMigrations\Version20261221170000;
use Psr\Log\AbstractLogger;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;

/**
 * Codes SROT présents dans les deux nomenclatures (AZ : agences comptables en recettes, capital de
 * la dette extérieure en dépenses) : un montant ne compte que dans son sens. Exercice 2031 construit
 * ici, transaction annulée, tables comprises.
 */
final class MontantsParSensTest extends KernelTestCase
{
    private Connection $connexion;
    private int $periode;

    protected static function getKernelClass(): string
    {
        return \App\Kernel::class;
    }

    protected function setUp(): void
    {
        self::bootKernel();
        $this->connexion = self::getContainer()->get(EntityManagerInterface::class)->getConnection();
        $this->connexion->beginTransaction();
        $this->connexion->executeStatement(
            "INSERT INTO sof_exercice (annee, balance_initiale, prefixe_ad, delai_arriere_jours, statut) VALUES (2031, 0, 31, 0, 'ouvert')",
        );
        $this->periode = (int) $this->connexion->fetchOne("INSERT INTO sof_periode (exercice_annee, mois, statut) VALUES (2031, 1, 'ouverte') RETURNING id");
    }

    protected function tearDown(): void
    {
        if ($this->connexion->isTransactionActive()) {
            $this->connexion->rollBack();
        }
        parent::tearDown();
    }

    public function testUnCodePartageNeCompteQueDansSonSens(): void
    {
        foreach ([['corr_recettes', 'RECETTE', 'AZ', 100], ['dep_auto_correspondants', 'DEPENSE', 'AZ', 40], ['dep_auto_ordonnances', 'DEPENSE', 'X', 7]] as [$source, $sens, $code, $montant]) {
            $this->flecher($source, $code, $montant, $sens);
        }
        $rd = self::getContainer()->get(RdModelCumulService::class);
        $rd->recalculerAuto(2031);

        self::assertSame('100.00', $this->ligne($rd->etatRecettes($this->periode), 'AZ'));
        self::assertSame('40.00', $this->ligne($rd->etatDepenses($this->periode), 'AZ'));
        self::assertSame('7.00', $this->ligne($rd->etatDepenses($this->periode), 'X'));
        self::assertSame('100.00', $rd->drill('RECETTE', 'AZ', $this->periode)['total']);
        self::assertSame('40.00', $rd->drill('DEPENSE', 'AZ', $this->periode)['total']);

        $equilibre = array_column(self::getContainer()->get(SrotSituationService::class)->equilibre($this->periode)['lignes'], null, 'id');
        self::assertSame('40.00', $equilibre['D_AM_E']['execution'], 'Amortissement extérieur : la dette seule.');
    }

    public function testLaMigrationSepareLesMontantsMelanges(): void
    {
        $this->executer('down');
        $this->flecher('corr_recettes', 'AZ', 100);
        $this->flecher('dep_auto_correspondants', 'AZ', 40);
        foreach ([['AZ', 'AUTO', 140], ['300', 'AUTO', 5], ['X', 'AUTO', 7], ['AAB', 'MANUEL', 9], ['AZ', 'N1', 3]] as [$code, $origine, $montant]) {
            $this->connexion->insert('sof_montant_mensuel', ['exercice_annee' => 2031, 'rubrique_code' => $code, 'mois' => 1, 'origine' => $origine, 'montant' => $montant]);
        }

        $avertissements = $this->executer('up');

        self::assertSame([
            '300 AUTO RECETTE 5.00', 'AAB MANUEL DEPENSE 9.00', 'AZ AUTO DEPENSE 40.00', 'AZ AUTO RECETTE 100.00', 'AZ N1 RECETTE 3.00', 'X AUTO DEPENSE 7.00',
        ], $this->connexion->fetchFirstColumn(
            "SELECT rubrique_code || ' ' || origine || ' ' || sens || ' ' || montant FROM sof_montant_mensuel WHERE exercice_annee = 2031 ORDER BY rubrique_code COLLATE \"C\", origine, sens",
        ));
        self::assertStringContainsString('2031 MANUEL AAB', $avertissements);
        self::assertStringContainsString('2031 N1 AZ', $avertissements);
        self::assertStringNotContainsString('AUTO', $avertissements);
    }

    private function flecher(string $source, string $code, int $montant, ?string $sens = null): void
    {
        $this->connexion->insert('sof_ligne_flechee', [
            'source_table' => $source, 'source_id' => $code.'-1', 'periode_id' => $this->periode, 'rubrique_code' => $code, 'mois' => 1, 'montant' => $montant,
        ] + ($sens !== null ? ['sens' => $sens] : []));
    }

    /**
     * @param array<string, mixed> $etat
     */
    private function ligne(array $etat, string $code): ?string
    {
        foreach ($etat['lignes'] as $l) {
            if ($l['code'] === $code) {
                return $l['cumul'] ?? null;
            }
        }

        return null;
    }

    /** Exécute la migration et renvoie ses avertissements. */
    private function executer(string $sens): string
    {
        require_once \dirname(__DIR__, 4).'/migrations/Version20261221170000.php';
        $journal = new class() extends AbstractLogger {
            public string $texte = '';

            public function log($level, string|\Stringable $message, array $context = []): void
            {
                $this->texte .= $message.implode(' ', array_filter($context, 'is_string'));
            }
        };
        $migration = new Version20261221170000($this->connexion, $journal);
        $migration->{$sens}(new Schema());
        foreach ($migration->getSql() as $requete) {
            $this->connexion->executeStatement($requete->getStatement());
        }

        return $journal->texte;
    }
}
