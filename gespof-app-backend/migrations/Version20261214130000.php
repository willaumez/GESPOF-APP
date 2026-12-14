<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Comptes pétrole : ne conserve que les 14 couples de la référence métier + 1812-201.
 * Les autres couples PETROLE sont désactivés (historique).
 *
 * Idempotente.
 */
final class Version20261214130000 extends AbstractMigration
{
    /** Compte, nature ('' = toutes), libellé, fichier, type_recette, ordre. */
    private const CONSERVER = [
        ['1812-201', '', 'Transferts pétroliers', '1812-201', 'TRANSFERT', 1],
        ['1812-219', '1', 'IS Transferts', '1812-219-1', 'IS', 2],
        ['4781-11', '4', 'IS Régularisé', '4781-11-4', 'IS', 3],
        ['4781-12', '4', 'IS Contentieux', '4781-12-4', 'IS', 4],
        ['4783-1', '23', 'Dividendes', '4783-1-23', 'DIV', 5],
        ['4783-2', '23', 'Dividendes Contentieux', '4783-2-23', 'DIV', 6],
        ['4783-1', '1', 'RMP', '4783-1-1', 'RMP', 7],
        ['4751-101', '4', 'RMP Gaz', '4751-101-4', 'RMP', 8],
        ['4783-2', '1', 'RMP Contentieux', '4783-2-1', 'RMP', 9],
        ['4783-1', '6', 'Redevance Superficiaire', '4783-1-6', 'RS', 10],
        ['4783-2', '6', 'Redevance Superficiaire Contentieux', '4783-2-6', 'RS', 11],
        ['4751-101', '2', 'Profit Oil', '4751-101-2', 'PO', 12],
        ['4751-101', '3', 'Discount et Boni', '4751-101-3', 'DISC', 13],
        ['4751-101', '7', 'Discount et Boni', '4751-101-7', 'DISC', 14],
        ['4751-227', '27', 'Autres recettes pétrolières', '4751-227-27', 'PIPES', 15],
    ];

    public function getDescription(): string
    {
        return 'Comptes pétrole : 15 couples (référence + 1812-201), désactivation des autres.';
    }

    public function up(Schema $schema): void
    {
        $this->abortIf(
            !$this->connection->getDatabasePlatform() instanceof \Doctrine\DBAL\Platforms\PostgreSQLPlatform,
            'Migration PostgreSQL uniquement.'
        );

        $cles = [];
        foreach (self::CONSERVER as [$compte, $nature, $libelle, $fichier, $type, $ordre]) {
            $cles[] = sprintf('(%s, %s)', $this->q($compte), $this->q($nature));
            $this->addSql(sprintf(
                "UPDATE sof_compte_extraction
                 SET libelle = %s,
                     fichier = %s,
                     type_recette_code = %s,
                     ordre = %d,
                     actif = true,
                     valide_au = NULL
                 WHERE famille = 'PETROLE'
                   AND compte = %s
                   AND coalesce(nature, '') = %s
                   AND (
                       libelle IS DISTINCT FROM %s
                       OR fichier IS DISTINCT FROM %s
                       OR type_recette_code IS DISTINCT FROM %s
                       OR ordre IS DISTINCT FROM %d
                       OR actif IS DISTINCT FROM true
                       OR valide_au IS NOT NULL
                   )",
                $this->q($libelle),
                $this->q($fichier),
                $this->q($type),
                $ordre,
                $this->q($compte),
                $this->q($nature),
                $this->q($libelle),
                $this->q($fichier),
                $this->q($type),
                $ordre,
            ));
        }

        // Désactive tout couple PETROLE hors liste (conservé pour l'historique).
        $this->addSql(sprintf(
            "UPDATE sof_compte_extraction
             SET actif = false,
                 valide_au = coalesce(valide_au, DATE '2025-12-31')
             WHERE famille = 'PETROLE'
               AND actif = true
               AND (compte, coalesce(nature, '')) NOT IN (%s)",
            implode(', ', $cles),
        ));
    }

    public function down(Schema $schema): void
    {
        // Pas de restauration automatique de la liste élargie.
    }

    private function q(string $valeur): string
    {
        return $this->connection->quote($valeur);
    }
}
