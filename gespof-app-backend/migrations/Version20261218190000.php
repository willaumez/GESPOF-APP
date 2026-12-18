<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Référentiel des recettes fiscales : nature 53/55 « Contribution foncière unique », utilisée sur
 * les comptes 4783-5x depuis 2023 et absente de la table 53 d'Oracle. Même code RF que 52/55
 * (RF123), à confirmer. Idempotente.
 */
final class Version20261218190000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Recettes fiscales : nature 53/55, contribution foncière unique (RF123, à confirmer).';
    }

    public function up(Schema $schema): void
    {
        $this->addSql(
            "INSERT INTO sof_fiscal_nature (table_nature, nature, libelle, code_rf, petroliere, validee, actif)
             SELECT '53', '55', 'CONTRIBUTION FONCIERE UNIQUE (CFU)', m.code_rf, false, false, true
             FROM sof_fiscal_matrice m WHERE m.code_rf = 'RF123'
             ON CONFLICT (table_nature, nature) DO NOTHING"
        );
    }

    public function down(Schema $schema): void
    {
        $this->addSql("DELETE FROM sof_fiscal_nature WHERE table_nature = '53' AND nature = '55' AND code_rf = 'RF123'");
    }
}
