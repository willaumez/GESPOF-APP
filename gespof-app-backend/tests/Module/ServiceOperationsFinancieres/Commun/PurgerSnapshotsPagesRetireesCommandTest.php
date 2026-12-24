<?php

declare(strict_types=1);

namespace App\Tests\Module\ServiceOperationsFinancieres\Commun;

use App\Module\ServiceOperationsFinancieres\Command\PurgerSnapshotsPagesRetireesCommand;
use App\Module\ServiceOperationsFinancieres\Commun\Oracle\SofPageOracleCatalogue;
use Doctrine\DBAL\Connection;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Console\Tester\CommandTester;

/**
 * Purge des captures des pages retirées (transaction annulée) : simulation par défaut, suppression
 * avec --force, jamais une page encore au catalogue.
 */
final class PurgerSnapshotsPagesRetireesCommandTest extends KernelTestCase
{
    private Connection $connexion;

    protected static function getKernelClass(): string
    {
        return \App\Kernel::class;
    }

    protected function setUp(): void
    {
        self::bootKernel();
        $this->connexion = self::getContainer()->get(EntityManagerInterface::class)->getConnection();
        $this->connexion->beginTransaction();
        $this->connexion->executeStatement('DELETE FROM sof_page_snapshot');
        foreach (['depenses.credits-delegues' => 2, 'depenses.ordonnances' => 1, 'depenses.avances' => 1, SofPageOracleCatalogue::EXECUTION_RAP => 1] as $page => $nombre) {
            for ($i = 1; $i <= $nombre; ++$i) {
                $this->connexion->executeStatement(
                    "INSERT INTO sof_page_snapshot (page_code, date_debut, date_fin, payload, presets, statut) VALUES (:p, '2032-01-01', :f, '{\"lignes\": []}', '[]', 'OK')",
                    ['p' => $page, 'f' => sprintf('2032-%02d-28', $i)],
                );
            }
        }
    }

    protected function tearDown(): void
    {
        if ($this->connexion->isTransactionActive()) {
            $this->connexion->rollBack();
        }
        parent::tearDown();
    }

    public function testSimulationParDefautPuisSuppressionAvecForce(): void
    {
        $commande = new CommandTester(self::getContainer()->get(PurgerSnapshotsPagesRetireesCommand::class));

        self::assertSame(0, $commande->execute([]));
        self::assertStringContainsString('4 capture(s) seraient supprimées', $commande->getDisplay());
        self::assertSame(5, $this->captures());

        self::assertSame(0, $commande->execute(['--force' => true]));
        self::assertStringContainsString('4 capture(s) supprimée(s)', $commande->getDisplay());
        self::assertSame([SofPageOracleCatalogue::EXECUTION_RAP], $this->connexion->fetchFirstColumn('SELECT page_code FROM sof_page_snapshot'));
    }

    public function testLesPagesRetireesNeSontPlusAuCatalogue(): void
    {
        foreach (PurgerSnapshotsPagesRetireesCommand::PAGES_RETIREES as $page) {
            self::assertFalse(SofPageOracleCatalogue::connu($page), $page);
        }
    }

    private function captures(): int
    {
        return (int) $this->connexion->fetchOne('SELECT count(*) FROM sof_page_snapshot');
    }
}
