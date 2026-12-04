<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261127120000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'SOF RAP production : sof_rap_parametre, sof_rap_production, sof_rap_production_ligne';
    }

    public function up(Schema $schema): void
    {
        $this->abortIf(
            !$this->connection->getDatabasePlatform() instanceof \Doctrine\DBAL\Platforms\PostgreSQLPlatform,
            'Migration PostgreSQL uniquement.',
        );

        $this->addSql(<<<'SQL'
            CREATE TABLE sof_rap_parametre (
                id SERIAL NOT NULL,
                exercice INT NOT NULL,
                cle VARCHAR(8) NOT NULL,
                valeur JSON NOT NULL,
                valeur_script JSON NOT NULL,
                modifie_par VARCHAR(128) DEFAULT NULL,
                modifie_le TIMESTAMP(0) WITHOUT TIME ZONE DEFAULT NULL,
                PRIMARY KEY (id)
            )
            SQL);
        $this->addSql('CREATE UNIQUE INDEX uniq_sof_rap_parametre_ex_cle ON sof_rap_parametre (exercice, cle)');
        $this->addSql('CREATE INDEX idx_sof_rap_parametre_exercice ON sof_rap_parametre (exercice)');

        $this->addSql(<<<'SQL'
            CREATE TABLE sof_rap_production (
                id SERIAL NOT NULL,
                exercice INT NOT NULL,
                type VARCHAR(16) NOT NULL,
                version INT NOT NULL,
                date_debut DATE NOT NULL,
                date_fin DATE NOT NULL,
                production_brut_id INT DEFAULT NULL,
                statut VARCHAR(16) NOT NULL,
                etat_job VARCHAR(16) NOT NULL DEFAULT 'EN_COURS',
                progression INT NOT NULL DEFAULT 0,
                message_job TEXT DEFAULT NULL,
                erreurs JSON DEFAULT NULL,
                parametres JSON NOT NULL,
                extraction_xrav_at TIMESTAMP(0) WITHOUT TIME ZONE DEFAULT NULL,
                extraction_cdel_at TIMESTAMP(0) WITHOUT TIME ZONE DEFAULT NULL,
                lot_avant_bop VARCHAR(255) DEFAULT NULL,
                totaux JSON DEFAULT NULL,
                chemin_fichier VARCHAR(512) DEFAULT NULL,
                empreinte_sha256 VARCHAR(64) DEFAULT NULL,
                auteur VARCHAR(128) DEFAULT NULL,
                cree_le TIMESTAMP(0) WITHOUT TIME ZONE NOT NULL,
                PRIMARY KEY (id)
            )
            SQL);
        $this->addSql('CREATE INDEX idx_sof_rap_production_ex ON sof_rap_production (exercice)');
        $this->addSql('CREATE INDEX idx_sof_rap_production_ref ON sof_rap_production (exercice, type, date_fin, statut)');
        $this->addSql(<<<'SQL'
            ALTER TABLE sof_rap_production
                ADD CONSTRAINT fk_sof_rap_production_brut
                FOREIGN KEY (production_brut_id) REFERENCES sof_rap_production (id)
                ON DELETE SET NULL NOT DEFERRABLE INITIALLY IMMEDIATE
            SQL);

        $this->addSql(<<<'SQL'
            CREATE TABLE sof_rap_production_ligne (
                id BIGSERIAL NOT NULL,
                production_id INT NOT NULL,
                source VARCHAR(16) NOT NULL,
                colonnes JSON NOT NULL,
                etape_exclusion VARCHAR(64) DEFAULT NULL,
                PRIMARY KEY (id)
            )
            SQL);
        $this->addSql('CREATE INDEX idx_sof_rap_prod_ligne_prod ON sof_rap_production_ligne (production_id)');
        $this->addSql(<<<'SQL'
            ALTER TABLE sof_rap_production_ligne
                ADD CONSTRAINT fk_sof_rap_prod_ligne_prod
                FOREIGN KEY (production_id) REFERENCES sof_rap_production (id)
                ON DELETE CASCADE NOT DEFERRABLE INITIALLY IMMEDIATE
            SQL);
    }

    public function down(Schema $schema): void
    {
        $this->addSql('ALTER TABLE sof_rap_production_ligne DROP CONSTRAINT fk_sof_rap_prod_ligne_prod');
        $this->addSql('ALTER TABLE sof_rap_production DROP CONSTRAINT fk_sof_rap_production_brut');
        $this->addSql('DROP TABLE sof_rap_production_ligne');
        $this->addSql('DROP TABLE sof_rap_production');
        $this->addSql('DROP TABLE sof_rap_parametre');
    }
}
