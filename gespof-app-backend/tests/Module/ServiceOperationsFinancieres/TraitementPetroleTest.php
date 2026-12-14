<?php

declare(strict_types=1);

namespace App\Tests\Module\ServiceOperationsFinancieres;

use Doctrine\DBAL\Connection;
use Doctrine\DBAL\Schema\Schema;
use Doctrine\ORM\EntityManagerInterface;
use DoctrineMigrations\Version20261214150000;
use Psr\Log\NullLogger;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;

/**
 * Chaîne des recettes pétrolières : référentiel (étape 0), codage, qualification, doublons,
 * consolidation et conservation, sur un jeu d'opérations construit à la main
 * (données écrites dans une transaction annulée).
 */
final class TraitementPetroleTest extends KernelTestCase
{
    private Connection $connexion;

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
    }

    protected function tearDown(): void
    {
        if ($this->connexion->isTransactionActive()) {
            $this->connexion->rollBack();
        }
        parent::tearDown();
    }

    public function testMigrationEtape0RejoueeDeuxFoisDonne39CouplesSansRecreer(): void
    {
        foreach (['TRANSFERT', 'IS', 'DIV', 'RMP', 'RS', 'PO', 'DISC', 'PIPES'] as $i => $code) {
            $this->connexion->executeStatement(
                'INSERT INTO sof_type_recette_petroliere (code, libelle, ordre, actif) VALUES (:code, :code, :ordre, true)
                 ON CONFLICT (code) DO NOTHING',
                ['code' => $code, 'ordre' => $i + 1],
            );
        }
        $this->connexion->executeStatement("DELETE FROM sof_compte_extraction WHERE famille = 'PETROLE'");
        // Un couple déjà là mais désactivé, comme après l'ancienne migration de réduction.
        $this->connexion->executeStatement(
            "INSERT INTO sof_compte_extraction (famille, compte, nature, libelle, type, type_recette_code,
                 bancaire_seulement, actif, ordre, valide_au, cree_le)
             VALUES ('PETROLE', '4783-52', '1', 'RMP Contentieux Courant', 'RMP', 'RMP', false, false, 25,
                 DATE '2025-12-31', LOCALTIMESTAMP(0))",
        );

        $premiere = $this->jouerMigrationEtape0();
        self::assertSame(39, $this->compterCouples(), '39 couples après la première exécution');
        self::assertSame(39, $this->compterCouples(actifs: true), 'tous actifs, le couple désactivé compris');
        self::assertGreaterThan(0, $premiere);

        $seconde = $this->jouerMigrationEtape0();
        self::assertSame(0, $seconde, 'rejouée, la migration ne crée ni ne modifie rien');
        self::assertSame(39, $this->compterCouples());

        $nonDates = (int) $this->connexion->fetchOne(
            "SELECT count(*) FROM sof_compte_extraction WHERE famille = 'PETROLE' AND valide_au IS NULL",
        );
        self::assertSame(39, $nonDates, 'pas de date de validité : actif vaut pour toutes les périodes');
        self::assertSame(
            'RMP',
            $this->connexion->fetchOne("SELECT type_recette_code FROM sof_code_beac WHERE code = '2000'"),
        );
    }

    private function jouerMigrationEtape0(): int
    {
        require_once dirname(__DIR__, 3).'/migrations/Version20261214150000.php';
        $migration = new Version20261214150000($this->connexion, new NullLogger());
        $migration->up(new Schema());

        $lignes = 0;
        foreach ($migration->getSql() as $requete) {
            $lignes += (int) $this->connexion->executeStatement(
                $requete->getStatement(),
                $requete->getParameters(),
                $requete->getTypes(),
            );
        }

        return $lignes;
    }

    private function compterCouples(bool $actifs = false): int
    {
        return (int) $this->connexion->fetchOne(
            "SELECT count(*) FROM sof_compte_extraction WHERE famille = 'PETROLE'".($actifs ? ' AND actif' : ''),
        );
    }
}
