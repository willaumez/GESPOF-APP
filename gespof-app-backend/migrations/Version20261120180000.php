<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Lot 5 — E-20 : indicateur doublon XRGV persisté.
 */
final class Version20261120180000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'SOF : sof_dc_reglement.est_doublon (E-20)';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('ALTER TABLE sof_dc_reglement ADD est_doublon BOOLEAN DEFAULT false NOT NULL');
        $this->addSql('CREATE INDEX idx_sof_dc_reglement_doublon ON sof_dc_reglement (lot_id, est_doublon)');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('DROP INDEX idx_sof_dc_reglement_doublon');
        $this->addSql('ALTER TABLE sof_dc_reglement DROP est_doublon');
    }
}
