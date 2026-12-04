<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * SOF PG-first : snapshots Oracle / page + jobs Actualiser.
 */
final class Version20261203110000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'sof_oracle_snapshot + sof_page_snapshot + sof_page_actualisation';
    }

    public function up(Schema $schema): void
    {
        $this->abortIf(
            !$this->connection->getDatabasePlatform() instanceof \Doctrine\DBAL\Platforms\PostgreSQLPlatform,
            'Migration PostgreSQL uniquement.',
        );

        $this->addSql(<<<'SQL'
            CREATE TABLE sof_oracle_snapshot (
                id SERIAL NOT NULL,
                preset VARCHAR(64) NOT NULL,
                date_debut DATE NOT NULL,
                date_fin DATE NOT NULL,
                lignes JSON NOT NULL,
                nb_lignes INT NOT NULL DEFAULT 0,
                extrait_le TIMESTAMP(0) WITHOUT TIME ZONE NOT NULL,
                empreinte VARCHAR(64) DEFAULT NULL,
                PRIMARY KEY (id)
            )
            SQL);
        $this->addSql('CREATE UNIQUE INDEX uniq_sof_ora_snap_preset_plage ON sof_oracle_snapshot (preset, date_debut, date_fin)');
        $this->addSql('CREATE INDEX idx_sof_ora_snap_preset ON sof_oracle_snapshot (preset)');

        $this->addSql(<<<'SQL'
            CREATE TABLE sof_page_snapshot (
                id SERIAL NOT NULL,
                page_code VARCHAR(96) NOT NULL,
                date_debut DATE NOT NULL,
                date_fin DATE NOT NULL,
                periode_id INT DEFAULT NULL,
                payload JSON DEFAULT NULL,
                presets JSON NOT NULL,
                extrait_le TIMESTAMP(0) WITHOUT TIME ZONE DEFAULT NULL,
                statut VARCHAR(16) NOT NULL DEFAULT 'VIDE',
                message TEXT DEFAULT NULL,
                PRIMARY KEY (id)
            )
            SQL);
        $this->addSql('CREATE UNIQUE INDEX uniq_sof_page_snap_plage ON sof_page_snapshot (page_code, date_debut, date_fin)');
        $this->addSql('CREATE INDEX idx_sof_page_snap_code ON sof_page_snapshot (page_code)');

        $this->addSql(<<<'SQL'
            CREATE TABLE sof_page_actualisation (
                id SERIAL NOT NULL,
                page_code VARCHAR(96) NOT NULL,
                date_debut DATE NOT NULL,
                date_fin DATE NOT NULL,
                periode_id INT DEFAULT NULL,
                etat VARCHAR(16) NOT NULL DEFAULT 'EN_COURS',
                progression INT NOT NULL DEFAULT 0,
                etape VARCHAR(32) DEFAULT NULL,
                message TEXT DEFAULT NULL,
                detail_etapes JSON NOT NULL,
                auteur VARCHAR(128) DEFAULT NULL,
                cree_le TIMESTAMP(0) WITHOUT TIME ZONE NOT NULL,
                termine_le TIMESTAMP(0) WITHOUT TIME ZONE DEFAULT NULL,
                PRIMARY KEY (id)
            )
            SQL);
        $this->addSql('CREATE INDEX idx_sof_page_act_code ON sof_page_actualisation (page_code, etat)');
    }

    public function down(Schema $schema): void
    {
        $this->abortIf(
            !$this->connection->getDatabasePlatform() instanceof \Doctrine\DBAL\Platforms\PostgreSQLPlatform,
            'Migration PostgreSQL uniquement.',
        );

        $this->addSql('DROP TABLE IF EXISTS sof_page_actualisation');
        $this->addSql('DROP TABLE IF EXISTS sof_page_snapshot');
        $this->addSql('DROP TABLE IF EXISTS sof_oracle_snapshot');
    }
}
