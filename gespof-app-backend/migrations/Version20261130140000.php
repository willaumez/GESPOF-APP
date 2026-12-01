<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/** SOF exécution dépenses : MIS/PROG sur RAP antérieurs (SPEC-EXECUTION-DEPENSES §2). */
final class Version20261130140000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'sof_rap_anterieur_ligne : colonnes mis, prog';
    }

    public function up(Schema $schema): void
    {
        $this->abortIf(
            !$this->connection->getDatabasePlatform() instanceof \Doctrine\DBAL\Platforms\PostgreSQLPlatform,
            'Migration PostgreSQL uniquement.',
        );

        $this->addSql('ALTER TABLE sof_rap_anterieur_ligne ADD mis VARCHAR(32) DEFAULT NULL');
        $this->addSql('ALTER TABLE sof_rap_anterieur_ligne ADD prog VARCHAR(32) DEFAULT NULL');
    }

    public function down(Schema $schema): void
    {
        $this->abortIf(
            !$this->connection->getDatabasePlatform() instanceof \Doctrine\DBAL\Platforms\PostgreSQLPlatform,
            'Migration PostgreSQL uniquement.',
        );

        $this->addSql('ALTER TABLE sof_rap_anterieur_ligne DROP mis');
        $this->addSql('ALTER TABLE sof_rap_anterieur_ligne DROP prog');
    }
}
