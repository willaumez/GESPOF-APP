<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Référentiel des recettes fiscales : comptes 4781-51 à 55 et 4783-51 à 55.
 *
 * Depuis janvier 2023, les receveurs des impôts y passent leurs recettes ordinaires (les anciens
 * comptes 4781-1x, 4781-4x et 4783-2 à 4 sont clos dans Oracle en septembre 2023). Ils sont aussi
 * suivis par la chaîne pétrole : ses opérations restent écartées des impôts par leur numéro de
 * règlement. Libellés : GTR.VBAL.
 *
 * Idempotente : un compte déjà présent n'est pas modifié.
 */
final class Version20261218170000 extends AbstractMigration
{
    /** Compte, libellé, groupe, exercice, contrôle ou contentieux. */
    private const COMPTES = [
        ['4781-51', 'RECETTES A IMPUTER DECLARATIONS IMPOTS', 'IMPOTS_COURANT', 'COURANT', false],
        ['4781-52', 'AMR SUR DROITS DES CONTROLES FISCAUX EXERCICE COURANT', 'IMPOTS_COURANT', 'COURANT', true],
        ['4781-53', 'AMR SUR DROITS DES CONTROLES FISCAUX EXERCICES ANTERIEURS', 'IMPOTS_ANTERIEUR', 'ANTERIEUR', true],
        ['4781-54', 'AMR SUR PENALITES DES CONTROLES FISCAUX EXERCICE COURANT', 'IMPOTS_COURANT', 'COURANT', true],
        ['4781-55', 'AMR SUR PENALITES DES CONTROLES FISCAUX EXERCICES ANTERIEURS', 'IMPOTS_ANTERIEUR', 'ANTERIEUR', true],
        ['4783-51', 'RECETTES A IMPUTER DECLARATIONS EDT', 'DOMAINES', 'COURANT', false],
        ['4783-52', 'AMR SUR DROITS DES CONTROLES DOMANIAUX EXERCICE COURANT', 'DOMAINES', 'COURANT', true],
        ['4783-53', 'AMR SUR DROITS DES CONTROLES DOMANIAUX EXERCICES ANTERIEURS', 'DOMAINES', 'ANTERIEUR', true],
        ['4783-54', 'AMR SUR PENALITES DES CONTROLES DOMANIAUX EXERCICE COURANT', 'DOMAINES', 'COURANT', true],
        ['4783-55', 'AMR SUR PENALITES DES CONTROLES DOMANIAUX EXERCICES ANTERIEURS', 'DOMAINES', 'ANTERIEUR', true],
    ];

    public function getDescription(): string
    {
        return 'Recettes fiscales : comptes 4781-51 à 55 et 4783-51 à 55, utilisés par les receveurs des impôts depuis 2023.';
    }

    public function up(Schema $schema): void
    {
        $this->abortIf(
            !$this->connection->getDatabasePlatform() instanceof \Doctrine\DBAL\Platforms\PostgreSQLPlatform,
            'Migration PostgreSQL uniquement.'
        );

        foreach (self::COMPTES as [$compte, $libelle, $groupe, $exercice, $controle]) {
            $this->addSql(sprintf(
                'INSERT INTO sof_fiscal_compte (compte, libelle, groupe_code, exercice, controle_contentieux, ordre, actif)
                 SELECT %s, %s, g.code, %s, %s, (SELECT coalesce(max(c.ordre), 0) + 1 FROM sof_fiscal_compte c), true
                 FROM sof_fiscal_groupe g WHERE g.code = %s
                 ON CONFLICT (compte) DO NOTHING',
                $this->connection->quote($compte),
                $this->connection->quote($libelle),
                $this->connection->quote($exercice),
                $controle ? 'true' : 'false',
                $this->connection->quote($groupe),
            ));
        }
    }

    public function down(Schema $schema): void
    {
        $this->addSql(sprintf(
            'DELETE FROM sof_fiscal_compte WHERE compte IN (%s)',
            implode(', ', array_map(fn (array $c): string => $this->connection->quote($c[0]), self::COMPTES)),
        ));
    }
}
