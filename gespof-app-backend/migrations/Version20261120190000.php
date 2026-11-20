<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Lot 10 — archive SROT versionnée (réouverture conserve l'historique).
 */
final class Version20261120190000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'sof_srot_archive.version + contrainte unique (exercice, mois, version, ligne)';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('ALTER TABLE sof_srot_archive ADD version INT DEFAULT 1 NOT NULL');
        $this->addSql('ALTER TABLE sof_srot_archive DROP INDEX uniq_sof_srot_archive');
        $this->addSql('CREATE UNIQUE INDEX uniq_sof_srot_archive ON sof_srot_archive (exercice_annee, mois, version, ligne_srot)');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('ALTER TABLE sof_srot_archive DROP INDEX uniq_sof_srot_archive');
        $this->addSql('ALTER TABLE sof_srot_archive DROP version');
        $this->addSql('CREATE UNIQUE INDEX uniq_sof_srot_archive ON sof_srot_archive (exercice_annee, mois, ligne_srot)');
    }
}
