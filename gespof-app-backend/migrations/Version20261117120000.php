<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use App\Module\ServiceOperationsFinancieres\Support\ComptesExtractionSeed;
use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * SOF sources-imports : CompteExtraction + Codes BEAC + scission FACILITES/AGIOS
 * + tables DC ordos / RAP / CDEL / déversements / balance.
 */
final class Version20261117120000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'SOF : comptes extraction, codes BEAC, grilles FACILITES/AGIOS, lots DC/RCDD/balance';
    }

    public function up(Schema $schema): void
    {
        $this->addSql(<<<'SQL'
            CREATE TABLE sof_compte_extraction (
                id SERIAL NOT NULL,
                famille VARCHAR(32) NOT NULL,
                compte VARCHAR(40) NOT NULL,
                nature VARCHAR(16) DEFAULT NULL,
                libelle VARCHAR(255) NOT NULL,
                type VARCHAR(64) DEFAULT NULL,
                code_srot VARCHAR(16) DEFAULT NULL,
                bancaire_seulement BOOLEAN DEFAULT false NOT NULL,
                regroupement VARCHAR(32) DEFAULT NULL,
                actif BOOLEAN DEFAULT true NOT NULL,
                ordre INT DEFAULT 0 NOT NULL,
                valide_du DATE DEFAULT NULL,
                valide_au DATE DEFAULT NULL,
                fichier VARCHAR(128) DEFAULT NULL,
                feuille VARCHAR(128) DEFAULT NULL,
                cree_par_id INT DEFAULT NULL,
                modifie_par_id INT DEFAULT NULL,
                cree_le TIMESTAMP(0) WITHOUT TIME ZONE NOT NULL,
                modifie_le TIMESTAMP(0) WITHOUT TIME ZONE DEFAULT NULL,
                PRIMARY KEY(id)
            )
        SQL);
        $this->addSql('CREATE INDEX idx_sof_compte_extraction_famille ON sof_compte_extraction (famille)');
        $this->addSql('CREATE INDEX idx_sof_compte_extraction_actif ON sof_compte_extraction (actif)');
        $this->addSql('CREATE UNIQUE INDEX uniq_sof_compte_extraction_actif ON sof_compte_extraction (famille, compte, nature)');
        $this->addSql('ALTER TABLE sof_compte_extraction ADD CONSTRAINT fk_sof_ce_cree FOREIGN KEY (cree_par_id) REFERENCES utilisateur (id) NOT DEFERRABLE INITIALLY IMMEDIATE');
        $this->addSql('ALTER TABLE sof_compte_extraction ADD CONSTRAINT fk_sof_ce_mod FOREIGN KEY (modifie_par_id) REFERENCES utilisateur (id) NOT DEFERRABLE INITIALLY IMMEDIATE');

        $this->addSql(<<<'SQL'
            CREATE TABLE sof_code_beac (
                code VARCHAR(32) NOT NULL,
                type VARCHAR(64) NOT NULL,
                libelle VARCHAR(255) DEFAULT NULL,
                PRIMARY KEY(code)
            )
        SQL);

        // Scission FACILITES_AGIOS → FACILITES + AGIOS.
        $this->addSql(<<<'SQL'
            INSERT INTO sof_grille (exercice_annee, periode_id, type, unite_saisie, lot_id)
            SELECT exercice_annee, periode_id, 'FACILITES', unite_saisie, lot_id
            FROM sof_grille WHERE type = 'FACILITES_AGIOS'
            ON CONFLICT (exercice_annee, type) DO NOTHING
        SQL);
        $this->addSql(<<<'SQL'
            INSERT INTO sof_grille (exercice_annee, periode_id, type, unite_saisie, lot_id)
            SELECT exercice_annee, periode_id, 'AGIOS', unite_saisie, lot_id
            FROM sof_grille WHERE type = 'FACILITES_AGIOS'
            ON CONFLICT (exercice_annee, type) DO NOTHING
        SQL);
        $this->addSql(<<<'SQL'
            UPDATE sof_grille_ligne gl
            SET grille_id = gf.id
            FROM sof_grille gold
            JOIN sof_grille gf ON gf.exercice_annee = gold.exercice_annee AND gf.type = 'FACILITES'
            WHERE gl.grille_id = gold.id
              AND gold.type = 'FACILITES_AGIOS'
              AND gl.code IN ('facilites_tirages', 'facilites_remboursements', 'facilites_interets')
        SQL);
        $this->addSql(<<<'SQL'
            UPDATE sof_grille_ligne gl
            SET grille_id = ga.id
            FROM sof_grille gold
            JOIN sof_grille ga ON ga.exercice_annee = gold.exercice_annee AND ga.type = 'AGIOS'
            WHERE gl.grille_id = gold.id
              AND gold.type = 'FACILITES_AGIOS'
              AND (gl.code = 'agios' OR gl.code LIKE '4701-%' OR gl.code LIKE '4754-%' OR gl.code = 'dette_tresor')
        SQL);
        $this->addSql("DELETE FROM sof_grille WHERE type = 'FACILITES_AGIOS'");

        $this->addSql(<<<'SQL'
            CREATE TABLE sof_dc_ordonnance_visee (
                id SERIAL NOT NULL,
                lot_id INT NOT NULL,
                echeance DATE DEFAULT NULL,
                type VARCHAR(32) DEFAULT NULL,
                ex VARCHAR(8) DEFAULT NULL,
                ordonnance VARCHAR(32) DEFAULT NULL,
                n_lig VARCHAR(16) DEFAULT NULL,
                d_emis DATE DEFAULT NULL,
                tit VARCHAR(16) DEFAULT NULL,
                nat VARCHAR(16) DEFAULT NULL,
                m_brut NUMERIC(20, 2) DEFAULT '0.00' NOT NULL,
                m_net NUMERIC(20, 2) DEFAULT '0.00' NOT NULL,
                m_regl NUMERIC(20, 2) DEFAULT '0.00' NOT NULL,
                m_rap NUMERIC(20, 2) DEFAULT '0.00' NOT NULL,
                payload JSONB DEFAULT NULL,
                PRIMARY KEY(id)
            )
        SQL);
        $this->addSql('CREATE INDEX idx_sof_dc_ordo_visee_lot ON sof_dc_ordonnance_visee (lot_id)');
        $this->addSql('ALTER TABLE sof_dc_ordonnance_visee ADD CONSTRAINT fk_sof_dc_ordo_lot FOREIGN KEY (lot_id) REFERENCES sof_lot_import (id) ON DELETE CASCADE NOT DEFERRABLE INITIALLY IMMEDIATE');

        $this->addSql(<<<'SQL'
            CREATE TABLE sof_dc_rap_ligne (
                id SERIAL NOT NULL,
                lot_id INT NOT NULL,
                origine_fichier VARCHAR(16) NOT NULL,
                echeance DATE DEFAULT NULL,
                ex VARCHAR(8) DEFAULT NULL,
                ordonnance VARCHAR(32) DEFAULT NULL,
                d_emis DATE DEFAULT NULL,
                tit VARCHAR(16) DEFAULT NULL,
                nat VARCHAR(16) DEFAULT NULL,
                mdr VARCHAR(16) DEFAULT NULL,
                rap NUMERIC(20, 2) DEFAULT '0.00' NOT NULL,
                c_categ VARCHAR(16) DEFAULT NULL,
                nature_libelle VARCHAR(255) DEFAULT NULL,
                payload JSONB DEFAULT NULL,
                PRIMARY KEY(id)
            )
        SQL);
        $this->addSql('CREATE INDEX idx_sof_dc_rap_lot ON sof_dc_rap_ligne (lot_id)');
        $this->addSql('ALTER TABLE sof_dc_rap_ligne ADD CONSTRAINT fk_sof_dc_rap_lot FOREIGN KEY (lot_id) REFERENCES sof_lot_import (id) ON DELETE CASCADE NOT DEFERRABLE INITIALLY IMMEDIATE');

        $this->addSql(<<<'SQL'
            CREATE TABLE sof_dc_cdel (
                id SERIAL NOT NULL,
                lot_id INT NOT NULL,
                aagest INT DEFAULT NULL,
                n_ad VARCHAR(32) DEFAULT NULL,
                c_titr VARCHAR(16) DEFAULT NULL,
                rap NUMERIC(20, 2) DEFAULT '0.00' NOT NULL,
                m_del NUMERIC(20, 2) DEFAULT '0.00' NOT NULL,
                payload JSONB DEFAULT NULL,
                PRIMARY KEY(id)
            )
        SQL);
        $this->addSql('CREATE INDEX idx_sof_dc_cdel_lot ON sof_dc_cdel (lot_id)');
        $this->addSql('ALTER TABLE sof_dc_cdel ADD CONSTRAINT fk_sof_dc_cdel_lot FOREIGN KEY (lot_id) REFERENCES sof_lot_import (id) ON DELETE CASCADE NOT DEFERRABLE INITIALLY IMMEDIATE');

        $this->addSql(<<<'SQL'
            CREATE TABLE sof_ig_deversement (
                id SERIAL NOT NULL,
                lot_id INT NOT NULL,
                c_dev VARCHAR(32) DEFAULT NULL,
                l_dev VARCHAR(255) DEFAULT NULL,
                d_dev DATE DEFAULT NULL,
                m_brut NUMERIC(20, 2) DEFAULT '0.00' NOT NULL,
                m_net NUMERIC(20, 2) DEFAULT '0.00' NOT NULL,
                payload JSONB DEFAULT NULL,
                PRIMARY KEY(id)
            )
        SQL);
        $this->addSql('CREATE INDEX idx_sof_ig_deversement_lot ON sof_ig_deversement (lot_id)');
        $this->addSql('ALTER TABLE sof_ig_deversement ADD CONSTRAINT fk_sof_ig_dev_lot FOREIGN KEY (lot_id) REFERENCES sof_lot_import (id) ON DELETE CASCADE NOT DEFERRABLE INITIALLY IMMEDIATE');

        $this->addSql(<<<'SQL'
            CREATE TABLE sof_balance_ligne (
                id SERIAL NOT NULL,
                lot_id INT NOT NULL,
                exercice_annee INT NOT NULL,
                mois SMALLINT NOT NULL,
                compte VARCHAR(40) NOT NULL,
                libelle VARCHAR(255) DEFAULT NULL,
                be_solde NUMERIC(20, 2) DEFAULT '0.00' NOT NULL,
                debits_ant NUMERIC(20, 2) DEFAULT '0.00' NOT NULL,
                credits_ant NUMERIC(20, 2) DEFAULT '0.00' NOT NULL,
                debits_mois NUMERIC(20, 2) DEFAULT '0.00' NOT NULL,
                credits_mois NUMERIC(20, 2) DEFAULT '0.00' NOT NULL,
                debits_arretes NUMERIC(20, 2) DEFAULT '0.00' NOT NULL,
                credits_arretes NUMERIC(20, 2) DEFAULT '0.00' NOT NULL,
                nouveau_solde NUMERIC(20, 2) DEFAULT '0.00' NOT NULL,
                PRIMARY KEY(id)
            )
        SQL);
        $this->addSql('CREATE INDEX idx_sof_balance_lot ON sof_balance_ligne (lot_id)');
        $this->addSql('CREATE INDEX idx_sof_balance_ex_mois ON sof_balance_ligne (exercice_annee, mois)');
        $this->addSql('ALTER TABLE sof_balance_ligne ADD CONSTRAINT fk_sof_balance_lot FOREIGN KEY (lot_id) REFERENCES sof_lot_import (id) ON DELETE CASCADE NOT DEFERRABLE INITIALLY IMMEDIATE');

        // Douanes : 34 comptes depuis fixtures métier (code SROT 300 = agrégat SROT, pas par compte).
        $this->addSql(<<<'SQL'
            INSERT INTO sof_compte_extraction (famille, compte, nature, libelle, type, code_srot, bancaire_seulement, regroupement, actif, ordre, cree_le)
            SELECT 'DOUANE', compte, NULL, libelle_compte, type::text, NULL,
                   CASE WHEN compte LIKE '4784-1%' THEN true ELSE false END,
                   NULL, actif, 0, NOW()
            FROM sof_compte_douane
        SQL);

        foreach (ComptesExtractionSeed::toutes() as $l) {
            $bancaire = ($l['bancaire_seulement'] ?? false) ? 'TRUE' : 'FALSE';
            $actif = ($l['actif'] ?? true) ? 'TRUE' : 'FALSE';
            $this->addSql(
                "INSERT INTO sof_compte_extraction (famille, compte, nature, libelle, type, code_srot, bancaire_seulement, regroupement, actif, ordre, cree_le)
                 VALUES (?, ?, ?, ?, ?, ?, {$bancaire}, ?, {$actif}, ?, NOW())",
                [
                    $l['famille']->value,
                    $l['compte'],
                    $l['nature'],
                    $l['libelle'],
                    $l['type'],
                    $l['code_srot'] ?? null,
                    $l['regroupement'] ?? null,
                    (int) ($l['ordre'] ?? 0),
                ],
            );
        }

        foreach (ComptesExtractionSeed::codesBeac() as $cb) {
            $this->addSql(
                'INSERT INTO sof_code_beac (code, type) VALUES (?, ?)',
                [$cb['code'], $cb['type']],
            );
        }
    }

    public function down(Schema $schema): void
    {
        $this->addSql('ALTER TABLE sof_balance_ligne DROP CONSTRAINT fk_sof_balance_lot');
        $this->addSql('DROP TABLE sof_balance_ligne');
        $this->addSql('ALTER TABLE sof_ig_deversement DROP CONSTRAINT fk_sof_ig_dev_lot');
        $this->addSql('DROP TABLE sof_ig_deversement');
        $this->addSql('ALTER TABLE sof_dc_cdel DROP CONSTRAINT fk_sof_dc_cdel_lot');
        $this->addSql('DROP TABLE sof_dc_cdel');
        $this->addSql('ALTER TABLE sof_dc_rap_ligne DROP CONSTRAINT fk_sof_dc_rap_lot');
        $this->addSql('DROP TABLE sof_dc_rap_ligne');
        $this->addSql('ALTER TABLE sof_dc_ordonnance_visee DROP CONSTRAINT fk_sof_dc_ordo_lot');
        $this->addSql('DROP TABLE sof_dc_ordonnance_visee');
        $this->addSql('ALTER TABLE sof_compte_extraction DROP CONSTRAINT fk_sof_ce_cree');
        $this->addSql('ALTER TABLE sof_compte_extraction DROP CONSTRAINT fk_sof_ce_mod');
        $this->addSql('DROP TABLE sof_compte_extraction');
        $this->addSql('DROP TABLE sof_code_beac');
    }
}
