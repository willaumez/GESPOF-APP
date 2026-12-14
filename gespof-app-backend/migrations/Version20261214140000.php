<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Supprime les couples PETROLE hors référence (14 de l'image + 1812-201).
 * Idempotente.
 */
final class Version20261214140000 extends AbstractMigration
{
    private const CONSERVER = [
        ['1812-201', ''],
        ['1812-219', '1'],
        ['4781-11', '4'],
        ['4781-12', '4'],
        ['4783-1', '23'],
        ['4783-2', '23'],
        ['4783-1', '1'],
        ['4751-101', '4'],
        ['4783-2', '1'],
        ['4783-1', '6'],
        ['4783-2', '6'],
        ['4751-101', '2'],
        ['4751-101', '3'],
        ['4751-101', '7'],
        ['4751-227', '27'],
    ];

    public function getDescription(): string
    {
        return 'Supprime les comptes pétrole hors référence (15 couples conservés).';
    }

    public function up(Schema $schema): void
    {
        $this->abortIf(
            !$this->connection->getDatabasePlatform() instanceof \Doctrine\DBAL\Platforms\PostgreSQLPlatform,
            'Migration PostgreSQL uniquement.'
        );

        $cles = [];
        foreach (self::CONSERVER as [$compte, $nature]) {
            $cles[] = sprintf('(%s, %s)', $this->connection->quote($compte), $this->connection->quote($nature));
        }

        $this->addSql(sprintf(
            "DELETE FROM sof_compte_extraction
             WHERE famille = 'PETROLE'
               AND (compte, coalesce(nature, '')) NOT IN (%s)",
            implode(', ', $cles),
        ));
    }

    public function down(Schema $schema): void
    {
        // Suppression définitive : pas de restauration.
    }
}
