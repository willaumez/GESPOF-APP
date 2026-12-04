<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261125150000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'SOF sync activité : sof_sync_activite (garde sync planifiée Oracle).';
    }

    public function up(Schema $schema): void
    {
        $this->abortIf(
            !$this->connection->getDatabasePlatform() instanceof \Doctrine\DBAL\Platforms\PostgreSQLPlatform,
            'Migration PostgreSQL uniquement.',
        );

        $this->addSql(<<<'SQL'
            CREATE TABLE sof_sync_activite (
                preset VARCHAR(64) NOT NULL,
                plage_cle VARCHAR(64) NOT NULL,
                last_activity_at TIMESTAMP(0) WITH TIME ZONE NOT NULL,
                last_user_id INT DEFAULT NULL,
                PRIMARY KEY (preset, plage_cle)
            )
            SQL);
        $this->addSql('CREATE INDEX idx_sof_sync_activite_last ON sof_sync_activite (last_activity_at)');
        $this->addSql(<<<'SQL'
            ALTER TABLE sof_sync_activite
                ADD CONSTRAINT fk_sof_sync_activite_user
                FOREIGN KEY (last_user_id) REFERENCES utilisateur (id)
                ON DELETE SET NULL NOT DEFERRABLE INITIALLY IMMEDIATE
            SQL);
    }

    public function down(Schema $schema): void
    {
        $this->addSql('ALTER TABLE sof_sync_activite DROP CONSTRAINT fk_sof_sync_activite_user');
        $this->addSql('DROP TABLE sof_sync_activite');
    }
}
