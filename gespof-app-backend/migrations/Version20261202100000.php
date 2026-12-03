<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * SOF exécution des dépenses (A10) + résumé de l'exécution (lot B) :
 * tables de production versionnée.
 */
final class Version20261202100000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'sof_exec_depenses_production + sof_resume_execution_production';
    }

    public function up(Schema $schema): void
    {
        $this->abortIf(
            !$this->connection->getDatabasePlatform() instanceof \Doctrine\DBAL\Platforms\PostgreSQLPlatform,
            'Migration PostgreSQL uniquement.',
        );

        $this->addSql(<<<'SQL'
            CREATE TABLE sof_exec_depenses_production (
                id SERIAL NOT NULL,
                exercice INT NOT NULL,
                version INT NOT NULL,
                date_debut DATE NOT NULL,
                date_valeur DATE NOT NULL,
                statut VARCHAR(16) NOT NULL DEFAULT 'ACTIVE',
                etat_job VARCHAR(16) NOT NULL DEFAULT 'EN_COURS',
                progression INT NOT NULL DEFAULT 0,
                message_job TEXT DEFAULT NULL,
                erreur JSON DEFAULT NULL,
                params JSON NOT NULL,
                sources JSON DEFAULT NULL,
                snapshot JSON DEFAULT NULL,
                fichier_excel VARCHAR(512) DEFAULT NULL,
                empreinte_sha256 VARCHAR(64) DEFAULT NULL,
                auteur VARCHAR(128) DEFAULT NULL,
                produit_le TIMESTAMP(0) WITHOUT TIME ZONE NOT NULL,
                PRIMARY KEY (id)
            )
            SQL);
        $this->addSql('CREATE INDEX idx_sof_exec_dep_prod_ex ON sof_exec_depenses_production (exercice)');
        $this->addSql('CREATE INDEX idx_sof_exec_dep_prod_ref ON sof_exec_depenses_production (exercice, date_valeur, statut)');

        $this->addSql(<<<'SQL'
            CREATE TABLE sof_resume_execution_production (
                id SERIAL NOT NULL,
                exercice INT NOT NULL,
                version INT NOT NULL,
                date_valeur DATE NOT NULL,
                statut VARCHAR(16) NOT NULL DEFAULT 'ACTIVE',
                etat_job VARCHAR(16) NOT NULL DEFAULT 'EN_COURS',
                progression INT NOT NULL DEFAULT 0,
                message_job TEXT DEFAULT NULL,
                erreur JSON DEFAULT NULL,
                options JSON NOT NULL,
                exec_production_id INT DEFAULT NULL,
                rap_production_id INT DEFAULT NULL,
                fichier_pdf VARCHAR(512) DEFAULT NULL,
                auteur VARCHAR(128) DEFAULT NULL,
                produit_le TIMESTAMP(0) WITHOUT TIME ZONE NOT NULL,
                PRIMARY KEY (id)
            )
            SQL);
        $this->addSql('CREATE INDEX idx_sof_resume_exec_prod_ex ON sof_resume_execution_production (exercice)');
        $this->addSql('CREATE INDEX idx_sof_resume_exec_prod_ref ON sof_resume_execution_production (exercice, date_valeur, statut)');
    }

    public function down(Schema $schema): void
    {
        $this->abortIf(
            !$this->connection->getDatabasePlatform() instanceof \Doctrine\DBAL\Platforms\PostgreSQLPlatform,
            'Migration PostgreSQL uniquement.',
        );

        $this->addSql('DROP TABLE sof_resume_execution_production');
        $this->addSql('DROP TABLE sof_exec_depenses_production');
    }
}
