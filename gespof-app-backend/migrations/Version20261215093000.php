<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Recettes douanes : retire BITAM / OYEM du référentiel actif (alignement RD Model Excel).
 * Les 4 comptes sont désactivés s’ils existent ; le seed CSV en compte 30.
 */
final class Version20261215093000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Désactive les comptes douane BITAM / OYEM (4784-112/113/212/213) — 30 comptes actifs.';
    }

    public function up(Schema $schema): void
    {
        $this->abortIf(
            !$this->connection->getDatabasePlatform() instanceof \Doctrine\DBAL\Platforms\PostgreSQLPlatform,
            'Migration PostgreSQL uniquement.',
        );

        $this->addSql(
            "UPDATE sof_compte_extraction SET actif = false
             WHERE famille = 'DOUANE'
               AND compte IN ('4784-112', '4784-113', '4784-212', '4784-213')
               AND actif = true",
        );
    }

    public function down(Schema $schema): void
    {
        $this->abortIf(
            !$this->connection->getDatabasePlatform() instanceof \Doctrine\DBAL\Platforms\PostgreSQLPlatform,
            'Migration PostgreSQL uniquement.',
        );

        $this->addSql(
            "UPDATE sof_compte_extraction SET actif = true
             WHERE famille = 'DOUANE'
               AND compte IN ('4784-112', '4784-113', '4784-212', '4784-213')",
        );
    }
}
