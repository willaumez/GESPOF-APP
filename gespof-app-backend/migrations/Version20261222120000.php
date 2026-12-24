<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Retenues pension et CNAMGS : statut des comptes du classeur 2025 (ceux qui ont produit les montants
 * 2025), au lieu de celui de l'ancien écran « Comptes d'extraction » repris par Version20261222100000.
 * Rejouable : ne modifie que les comptes dont le statut diffère ; les autres comptes ne changent pas.
 */
final class Version20261222120000 extends AbstractMigration
{
    /** Compte → actif (classeur Dépenses Manuelles 2025 ; 7251-1 et 7251-2 : manuel SROT, inactifs). */
    private const ACTIFS = [
        '4311-1' => true,
        '4311-2' => true,
        '7251-3' => true,
        '4663-317' => true,
        '7251-1' => false,
        '7251-2' => false,
    ];

    public function getDescription(): string
    {
        return 'Retenues pension et CNAMGS : comptes actifs du classeur 2025 (4311-1, 4311-2, 7251-3, 4663-317), 7251-1 et 7251-2 inactifs.';
    }

    public function up(Schema $schema): void
    {
        foreach (self::ACTIFS as $compte => $actif) {
            $this->addSql(sprintf(
                'UPDATE sof_retenue_compte SET actif = %s WHERE compte = %s AND actif <> %1$s',
                $actif ? 'true' : 'false',
                $this->connection->quote($compte),
            ));
        }
    }

    public function down(Schema $schema): void
    {
        // Le statut d'avant (celui de l'ancien écran) n'est pas conservé : rien à rétablir.
    }
}
