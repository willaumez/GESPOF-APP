<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Référentiel des recettes douanes : types de comptes (table sof_type_compte_douane, à la place
 * de l'enum TypeCompteDouane) et comptes de la famille DOUANE de sof_compte_extraction, seule
 * source des comptes douane (colonne `type` = code du type).
 *
 * Idempotente : rejouée, elle ne crée ni ne modifie rien. Les comptes existants ne sont pas
 * modifiés ; les comptes manquants sont créés (RD Model › Douanes, 34 comptes), puis ceux de
 * l'ancienne table sof_compte_douane absents de sof_compte_extraction y sont copiés.
 */
final class Version20261214170000 extends AbstractMigration
{
    /** Ligne de la Nomenclature SROT recettes des recettes douanières (A. DOUANES). */
    private const LIGNE_SROT = '300';

    /** Code, libellé, libellé du total, nature, bancaire seulement par défaut, préfixe de contrôle, ordre. */
    private const TYPES = [
        ['DOUANE_A_CREDIT', 'DOUANE A CRÉDIT', 'Total Douane à Crédit', 'HORS_RUSID', true, '4784-1', 1],
        ['DOUANE_AU_COMPTANT', 'DOUANE AU COMPTANT', 'Total Douane au Comptant', 'HORS_RUSID', false, '4784-2', 2],
        ['DOUANE_MANUELLE', 'DOUANE MANUELLE', 'Total Douane Manuelle', 'HORS_RUSID', false, '4784-3', 3],
        ['RUSID', 'RUSID', 'Total RUSID', 'RUSID', false, null, 4],
        ['COMPTE_DE_TRANSFERT', 'COMPTE DE TRANSFERT', 'Total Compte de Transfert', 'HORS_RUSID', false, '1812-1', 5],
    ];

    /** Comptes du RD Model › Douanes (resources/sof/referentiel/23-comptes-douanes-rd-model.csv). */
    private const COMPTES = [
        ['4784-101', 'REC DOUANE A CRD OWENDO', 'DOUANE_A_CREDIT'],
        ['4784-102', 'REC DOUANE A CRD LBV-AEROPORT', 'DOUANE_A_CREDIT'],
        ['4784-103', 'REC DOUANE A CRD PORT-GENTIL', 'DOUANE_A_CREDIT'],
        ['4784-104', 'REC DOUANE A CRD AEROPORT POG', 'DOUANE_A_CREDIT'],
        ['4784-105', 'RECDOUANE A CRD LBV PORT-MOLE', 'DOUANE_A_CREDIT'],
        ['4784-106', 'REC DOUANE A CRD MOANDA', 'DOUANE_A_CREDIT'],
        ['4784-107', 'DOUANE A CREDIT TRI POSTAL', 'DOUANE_A_CREDIT'],
        ['4784-108', 'REC DOUANE A CRD MAYUMBA', 'DOUANE_A_CREDIT'],
        ['4784-109', 'REC DOUANE A CRD NKOK', 'DOUANE_A_CREDIT'],
        ['4784-111', 'DOUANE A CRD NEW INT PORT', 'DOUANE_A_CREDIT'],
        ['4784-112', 'DOUANE A CRD BITAM', 'DOUANE_A_CREDIT'],
        ['4784-113', 'DOUANE A CRD OYEM', 'DOUANE_A_CREDIT'],
        ['4784-201', 'DOUANE AU COMPTANT OWENDO', 'DOUANE_AU_COMPTANT'],
        ['4784-202', 'DOUANE AU COMPTANT LBV-AEROPORT', 'DOUANE_AU_COMPTANT'],
        ['4784-203', 'DOUANE AU COMPTANT PORT POG', 'DOUANE_AU_COMPTANT'],
        ['4784-204', 'DOUANE AU COMPTANT AEROPORT POG', 'DOUANE_AU_COMPTANT'],
        ['4784-205', 'DOUANE AU COMPTANT PORT MOLE', 'DOUANE_AU_COMPTANT'],
        ['4784-206', 'DOUANE AU COMPTANT MOANDA', 'DOUANE_AU_COMPTANT'],
        ['4784-207', 'DOUANE AU COMPTANT TRI POSTAL', 'DOUANE_AU_COMPTANT'],
        ['4784-208', 'DOUANE AU COMPTANT MAYUMBA', 'DOUANE_AU_COMPTANT'],
        ['4784-209', 'DOUANE AU COMPTANT NKOK', 'DOUANE_AU_COMPTANT'],
        ['4784-211', 'DOUANE AU COMPTANT NEW INT PORT', 'DOUANE_AU_COMPTANT'],
        ['4784-212', 'DOUANE AU COMPTANT BITAM', 'DOUANE_AU_COMPTANT'],
        ['4784-213', 'DOUANE AU COMPTANT OYEM', 'DOUANE_AU_COMPTANT'],
        ['4784-31', 'DOUANE MANUELLE', 'DOUANE_MANUELLE'],
        ['4663-218', 'RUSID', 'RUSID'],
        ['1812-101', 'Transfert de Recettes douanes OWENDO', 'COMPTE_DE_TRANSFERT'],
        ['1812-102', 'Transfert de Recettes douanes AEROPORT LBV', 'COMPTE_DE_TRANSFERT'],
        ['1812-103', 'Transfert de Recettes douanes POG', 'COMPTE_DE_TRANSFERT'],
        ['1812-104', 'Transfert de Recettes douanes PORT-MOLE', 'COMPTE_DE_TRANSFERT'],
        ['1812-105', 'Transfert de Recettes douanes CENTRE DE TRI', 'COMPTE_DE_TRANSFERT'],
        ['1812-106', 'Transfert de Recettes douanes Moanda', 'COMPTE_DE_TRANSFERT'],
        ['1812-107', 'Transfert de Recettes douane New Owendo Port', 'COMPTE_DE_TRANSFERT'],
        ['1812-111', 'Transfert de Recettes douanes Nouveau Port Owendo', 'COMPTE_DE_TRANSFERT'],
    ];

    public function getDescription(): string
    {
        return 'Référentiel des recettes douanes : types de comptes et comptes DOUANE de sof_compte_extraction.';
    }

    public function up(Schema $schema): void
    {
        $this->abortIf(
            !$this->connection->getDatabasePlatform() instanceof \Doctrine\DBAL\Platforms\PostgreSQLPlatform,
            'Migration PostgreSQL uniquement.'
        );

        // 1. Schéma (identique à doctrine:schema:update).
        $this->addSql('CREATE TABLE IF NOT EXISTS sof_type_compte_douane (code VARCHAR(32) NOT NULL, libelle VARCHAR(255) NOT NULL, libelle_total VARCHAR(255) NOT NULL, nature VARCHAR(16) NOT NULL, bancaire_seulement BOOLEAN DEFAULT false NOT NULL, prefixe_controle VARCHAR(20) DEFAULT NULL, ordre INT DEFAULT 0 NOT NULL, actif BOOLEAN DEFAULT true NOT NULL, ligne_srot_code VARCHAR(10) DEFAULT NULL, PRIMARY KEY (code))');
        $this->addSql('CREATE INDEX IF NOT EXISTS IDX_C44123BDFE8B69E ON sof_type_compte_douane (ligne_srot_code)');
        $this->addSql(
            "DO $$ BEGIN
                IF NOT EXISTS (SELECT 1 FROM pg_constraint WHERE conname = 'fk_c44123bdfe8b69e') THEN
                    ALTER TABLE sof_type_compte_douane ADD CONSTRAINT FK_C44123BDFE8B69E FOREIGN KEY (ligne_srot_code) REFERENCES sof_rubrique_recette (code) NOT DEFERRABLE;
                END IF;
             END $$"
        );

        // 2. Les cinq types de l'ancien enum, ligne SROT 300 si elle existe.
        $lignes = [];
        foreach (self::TYPES as [$code, $libelle, $total, $nature, $bancaire, $prefixe, $ordre]) {
            $lignes[] = sprintf(
                '(%s, %s, %s, %s, %s, %s, %d)',
                $this->q($code),
                $this->q($libelle),
                $this->q($total),
                $this->q($nature),
                $bancaire ? 'true' : 'false',
                $prefixe !== null ? $this->q($prefixe) : 'NULL',
                $ordre,
            );
        }
        $this->addSql(sprintf(
            'INSERT INTO sof_type_compte_douane (code, libelle, libelle_total, nature, bancaire_seulement, prefixe_controle, ordre, actif, ligne_srot_code)
             SELECT v.code, v.libelle, v.total, v.nature, v.bancaire, v.prefixe, v.ordre, true,
                    (SELECT r.code FROM sof_rubrique_recette r WHERE r.code = %s)
             FROM (VALUES %s) AS v(code, libelle, total, nature, bancaire, prefixe, ordre)
             WHERE NOT EXISTS (SELECT 1 FROM sof_type_compte_douane t WHERE t.code = v.code)',
            $this->q(self::LIGNE_SROT),
            implode(', ', $lignes),
        ));

        // 3. Comptes manquants du RD Model (les existants ne sont pas modifiés).
        $lignes = [];
        foreach (self::COMPTES as $i => [$compte, $libelle, $type]) {
            $lignes[] = sprintf('(%s, %s, %s, %d)', $this->q($compte), $this->q($libelle), $this->q($type), $i + 1);
        }
        $this->addSql(sprintf(
            "INSERT INTO sof_compte_extraction (famille, compte, nature, libelle, type, code_srot, bancaire_seulement, actif, ordre, cree_le)
             SELECT 'DOUANE', v.compte, NULL, v.libelle, v.type, t.ligne_srot_code, t.bancaire_seulement, true, v.ordre, NOW()
             FROM (VALUES %s) AS v(compte, libelle, type, ordre)
             JOIN sof_type_compte_douane t ON t.code = v.type
             WHERE NOT EXISTS (
                 SELECT 1 FROM sof_compte_extraction c WHERE c.famille = 'DOUANE' AND c.compte = v.compte
             )",
            implode(', ', $lignes),
        ));

        // 4. Ancienne table sof_compte_douane : comptes absents de sof_compte_extraction.
        if ($this->tableExiste('sof_compte_douane')) {
            $this->addSql(
                "INSERT INTO sof_compte_extraction (famille, compte, nature, libelle, type, code_srot, bancaire_seulement, actif, ordre, cree_le)
                 SELECT 'DOUANE', d.compte, NULL, d.libelle_compte, d.type, t.ligne_srot_code,
                        coalesce(t.bancaire_seulement, false), d.actif,
                        (SELECT coalesce(max(c.ordre), 0) FROM sof_compte_extraction c WHERE c.famille = 'DOUANE')
                            + row_number() OVER (ORDER BY d.compte),
                        NOW()
                 FROM sof_compte_douane d
                 LEFT JOIN sof_type_compte_douane t ON t.code = d.type
                 WHERE NOT EXISTS (
                     SELECT 1 FROM sof_compte_extraction c WHERE c.famille = 'DOUANE' AND c.compte = d.compte
                 )"
            );
        }

        // 5. Type d'un compte existant inconnu : créé (Hors RUSID, inactif) pour ne rien perdre.
        $this->addSql(
            "INSERT INTO sof_type_compte_douane (code, libelle, libelle_total, nature, bancaire_seulement, prefixe_controle, ordre, actif, ligne_srot_code)
             SELECT x.type, x.type, 'Total ' || x.type, 'HORS_RUSID', false, NULL,
                    (SELECT coalesce(max(t.ordre), 0) FROM sof_type_compte_douane t) + row_number() OVER (ORDER BY x.type),
                    false, NULL
             FROM (SELECT DISTINCT c.type FROM sof_compte_extraction c
                   WHERE c.famille = 'DOUANE' AND c.type IS NOT NULL AND c.type <> '') x
             WHERE NOT EXISTS (SELECT 1 FROM sof_type_compte_douane t WHERE t.code = x.type)"
        );
    }

    public function down(Schema $schema): void
    {
        // Les comptes créés dans sof_compte_extraction restent (ils étaient déjà lus par les extractions).
        $this->addSql('ALTER TABLE sof_type_compte_douane DROP CONSTRAINT IF EXISTS FK_C44123BDFE8B69E');
        $this->addSql('DROP TABLE IF EXISTS sof_type_compte_douane');
    }

    private function tableExiste(string $table): bool
    {
        return (bool) $this->connection->fetchOne(
            'SELECT 1 FROM information_schema.tables WHERE table_schema = current_schema() AND table_name = :t',
            ['t' => $table],
        );
    }

    private function q(string $valeur): string
    {
        return $this->connection->quote($valeur);
    }
}
