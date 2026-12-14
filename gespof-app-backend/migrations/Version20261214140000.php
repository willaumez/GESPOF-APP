<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Neutralisée : supprimait les couples PETROLE hors référence (14 de l'image + 1812-201).
 * Les 39 couples du Suivi sont rétablis par Version20261214150000.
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
        return 'Neutralisée : ne supprime plus les comptes pétrole hors référence.';
    }

    public function up(Schema $schema): void
    {
        // Neutralisée (2026-12-14) : elle supprimait les couples 4781-5x / 4783-5x qui portent
        // les recettes depuis 2022. Jouée seulement sur un poste de développement ; les 39
        // couples sont rétablis par Version20261214150000. Rien à exécuter.
        $this->write('Migration neutralisée : les couples pétrole ne sont plus supprimés.');
    }

    public function down(Schema $schema): void
    {
        // Suppression définitive : pas de restauration.
    }
}
