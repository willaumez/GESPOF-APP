<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use App\Module\ServiceOperationsFinancieres\Referentiels\Parametrable\Support\RecalageDateEffetFlechage;
use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Données seulement (aucune table ni colonne) : la première version publiée de chaque table de
 * fléchage prend effet au 1er janvier du plus ancien exercice en base au lieu du 2025-01-01 de
 * la reprise, sinon les opérations des exercices antérieurs ne trouvent aucune règle (P4).
 * Idempotent ; down() ramène ces premières versions au 2025-01-01.
 */
final class Version20261209100000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Fléchage : première date d’effet = 1er janvier du plus ancien exercice (données)';
    }

    public function up(Schema $schema): void
    {
        $this->abortIf(
            !$this->connection->getDatabasePlatform() instanceof \Doctrine\DBAL\Platforms\PostgreSQLPlatform,
            'Migration PostgreSQL uniquement.',
        );

        $this->addSql(RecalageDateEffetFlechage::SQL_RECALER);
    }

    public function down(Schema $schema): void
    {
        $this->abortIf(
            !$this->connection->getDatabasePlatform() instanceof \Doctrine\DBAL\Platforms\PostgreSQLPlatform,
            'Migration PostgreSQL uniquement.',
        );

        $this->addSql(RecalageDateEffetFlechage::SQL_RETABLIR);
    }
}
