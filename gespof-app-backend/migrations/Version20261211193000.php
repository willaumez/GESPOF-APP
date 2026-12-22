<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Retire sof_societe_type_petrole.libelle_affiche : le nom de la société suffit.
 */
final class Version20261211193000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Supprime libelle_affiche de sof_societe_type_petrole';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('ALTER TABLE sof_societe_type_petrole DROP COLUMN IF EXISTS libelle_affiche');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('ALTER TABLE sof_societe_type_petrole ADD COLUMN IF NOT EXISTS libelle_affiche VARCHAR(255) DEFAULT NULL');
    }
}
