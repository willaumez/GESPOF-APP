<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Correspondants : 4663-317 (cotisations CNAMGS) est compté en 420 par la chaîne Retenues pension et
 * CNAMGS, sur la fiche de compte qui contient tous ses crédits. Côté recettes, il sort de la ligne de sa
 * catégorie (« Hors SROT », avec motif) pour ne pas être compté deux fois. Les dépenses (reversements,
 * ligne de la catégorie) ne changent pas. Rejouable : ne modifie le compte que s'il n'est pas déjà ainsi.
 */
final class Version20261222130000 extends AbstractMigration
{
    private const COMPTE = '4663-317';
    private const MOTIF = 'Compté en 420 (Retenues pension et CNAMGS)';

    public function getDescription(): string
    {
        return 'Correspondants : 4663-317 hors SROT côté recettes, compté en 420 par la chaîne Retenues pension et CNAMGS.';
    }

    public function up(Schema $schema): void
    {
        $compte = $this->connection->quote(self::COMPTE);
        $this->warnIf(
            (int) $this->connection->fetchOne('SELECT count(*) FROM sof_correspondant_compte WHERE compte = '.$compte) === 0,
            sprintf('Compte %s absent du référentiel Correspondants : rien à modifier.', self::COMPTE),
        );
        $this->addSql(sprintf(
            "UPDATE sof_correspondant_compte SET ligne_recettes = 'HORS_SROT', motif_hors_srot = %s
             WHERE compte = %s AND (ligne_recettes IS DISTINCT FROM 'HORS_SROT' OR motif_hors_srot IS DISTINCT FROM %1\$s)",
            $this->connection->quote(self::MOTIF),
            $compte,
        ));
    }

    public function down(Schema $schema): void
    {
        $this->addSql(sprintf(
            "UPDATE sof_correspondant_compte SET ligne_recettes = NULL, motif_hors_srot = NULL
             WHERE compte = %s AND ligne_recettes = 'HORS_SROT' AND motif_hors_srot = %s",
            $this->connection->quote(self::COMPTE),
            $this->connection->quote(self::MOTIF),
        ));
    }
}
