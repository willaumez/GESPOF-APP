<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Référentiel des recettes fiscales : groupes de comptes, comptes, matrice RF, natures, modes de
 * règlement et paramètres de la chaîne. Contenu : resources/sof/referentiel/fiscal/24 à 28.
 *
 * Idempotente : rejouée, elle ne crée ni ne modifie rien (les lignes existantes ne sont pas
 * touchées). Reprend ensuite les anciennes tables sof_table_fiscale_compte et
 * sof_table_fiscale_ligne : les CSV priment, les conflits sont listés en avertissement.
 *
 * Les quatre motifs figés (1812%, 4781%, 4783%, 1812-211) de sof_compte_extraction, famille
 * RECETTES_FISCALES, sont retirés : sof_fiscal_compte est la seule source des comptes fiscaux.
 */
final class Version20261218110000 extends AbstractMigration
{
    private const DOSSIER = '/resources/sof/referentiel/fiscal/';

    /** Motifs d'extraction remplacés par les comptes du référentiel. */
    private const MOTIFS_RETIRES = [
        ['1812%', 'Recettes fiscales 1812', null, 0],
        ['4781%', 'Recettes fiscales 4781', null, 1],
        ['4783%', 'Recettes fiscales 4783', null, 2],
        ['1812-211', 'Précompte TVA (toute disponibilité)', 'PRECOMPTE_TVA', 3],
    ];

    /** Paramètres de la chaîne (ParametreFiscal) et valeurs de départ. */
    private const PARAMETRES = [
        'prefixe_poste_receveur' => '6',
        'exclure_controles_contentieux' => 'non',
        'source_ligne_a_repartir' => 'DRHP',
        'ligne_srot_a_repartir' => '200',
        'code_rf_a_repartir' => 'RF137',
        'code_rf_disponibilite_ordre' => 'RF5',
    ];

    public function getDescription(): string
    {
        return 'Référentiel des recettes fiscales : groupes, comptes, matrice RF, natures, modes de règlement, paramètres.';
    }

    public function up(Schema $schema): void
    {
        $this->abortIf(
            !$this->connection->getDatabasePlatform() instanceof \Doctrine\DBAL\Platforms\PostgreSQLPlatform,
            'Migration PostgreSQL uniquement.'
        );

        $this->creerTables();

        // 1. Groupes et comptes.
        $this->inserer('sof_fiscal_groupe', ['code', 'libelle', 'role', 'table_nature', 'ordre', 'actif'], ['code'], array_map(
            fn (array $l): array => [
                $this->q($l['code']), $this->q($l['libelle']), $this->q($l['role']), $this->nul($l['table_nature']),
                (string) (int) $l['ordre'], $this->booleen($l['actif']),
            ],
            $this->csv('24-fiscal-groupes-comptes.csv'),
        ));
        $comptes = $this->csv('25-fiscal-comptes.csv');
        $this->inserer(
            'sof_fiscal_compte',
            ['compte', 'libelle', 'groupe_code', 'exercice', 'controle_contentieux', 'disponibilite_ordre', 'petroliere_probable', 'ordre', 'actif'],
            ['compte'],
            array_map(
                fn (array $l): array => [
                    $this->q($l['compte']), $this->q($l['libelle']), $this->q($l['groupe']), $this->q($l['exercice']),
                    $this->booleen($l['controle_contentieux']), $this->booleen($l['disponibilite_ordre']),
                    $this->booleen($l['petroliere_probable']), (string) (int) $l['ordre'], $this->booleen($l['actif']),
                ],
                $comptes,
            ),
        );

        // 2. Matrice RF : un détail de même ligne SROT que sa sous-rubrique en hérite (valeur vide).
        $matrice = $this->csv('26-fiscal-matrice-rf.csv');
        $lignes = array_column($matrice, 'ligne_srot', 'code_rf');
        $this->inserer(
            'sof_fiscal_matrice',
            ['code_rf', 'libelle', 'niveau', 'parent_code', 'ligne_srot_code', 'petroliere', 'validee', 'ordre', 'actif'],
            ['code_rf'],
            array_map(
                fn (array $l): array => [
                    $this->q($l['code_rf']), $this->q($l['libelle']), $this->q($l['niveau']), $this->nul($l['parent']),
                    $l['niveau'] === 'DETAIL' && $l['ligne_srot'] === ($lignes[$l['parent']] ?? null) ? 'NULL' : $this->nul($l['ligne_srot']),
                    $this->booleen($l['petroliere']), $this->booleen($l['validee']), (string) (int) $l['ordre'], 'true',
                ],
                $matrice,
            ),
        );

        // 3. Natures, modes de règlement, paramètres.
        $natures = $this->csv('27-fiscal-natures.csv');
        $this->inserer(
            'sof_fiscal_nature',
            ['table_nature', 'nature', 'libelle', 'code_rf', 'ligne_srot_directe_code', 'petroliere', 'validee', 'actif'],
            ['table_nature', 'nature'],
            array_map(
                fn (array $l): array => [
                    $this->q($l['table_nature']), $this->q($l['nature']), $this->q($l['libelle']), $this->nul($l['code_rf']),
                    $this->nul($l['ligne_srot_directe']), $this->booleen($l['petroliere']), $this->booleen($l['validee']),
                    $this->booleen($l['actif']),
                ],
                $natures,
            ),
        );
        $this->inserer('sof_fiscal_mode_reglement', ['code', 'libelle', 'mode_recouvrement', 'prise_en_charge_transfert', 'actif'], ['code'], array_map(
            fn (array $l): array => [
                $this->q($l['code']), $this->q($l['libelle']), $this->q($l['mode_recouvrement']),
                $this->booleen($l['prise_en_charge_transfert']), $this->booleen($l['actif']),
            ],
            $this->csv('28-fiscal-modes-reglement.csv'),
        ));
        $parametres = [];
        foreach (self::PARAMETRES as $cle => $valeur) {
            $parametres[] = [$this->q($cle), $this->q($valeur)];
        }
        $this->inserer('sof_fiscal_parametre', ['cle', 'valeur'], ['cle'], $parametres);

        // 4. Anciennes tables fiscales.
        $this->reprendreComptes($comptes);
        $this->reprendreNatures($natures);

        // 5. Motifs figés de sof_compte_extraction.
        $this->addSql(sprintf(
            "DELETE FROM sof_compte_extraction WHERE famille = 'RECETTES_FISCALES' AND compte IN (%s)",
            implode(', ', array_map(fn (array $m): string => $this->q($m[0]), self::MOTIFS_RETIRES)),
        ));
        $autres = $this->connection->fetchFirstColumn(
            "SELECT compte FROM sof_compte_extraction WHERE famille = 'RECETTES_FISCALES' AND compte NOT IN ('1812%', '4781%', '4783%', '1812-211') ORDER BY compte",
        );
        $this->warnIf($autres !== [], sprintf(
            'Comptes RECETTES_FISCALES de sof_compte_extraction qui ne sont plus extraits (à saisir dans Référentiels › Recettes fiscales) : %s.',
            implode(', ', $autres),
        ));
    }

    public function down(Schema $schema): void
    {
        foreach (['nature', 'matrice', 'compte', 'groupe', 'mode_reglement', 'parametre'] as $table) {
            $this->addSql('DROP TABLE IF EXISTS sof_fiscal_'.$table);
        }
        foreach (self::MOTIFS_RETIRES as [$compte, $libelle, $type, $ordre]) {
            $this->addSql(sprintf(
                "INSERT INTO sof_compte_extraction (famille, compte, nature, libelle, type, code_srot, bancaire_seulement, actif, ordre, cree_le)
                 SELECT 'RECETTES_FISCALES', %1\$s, NULL, %2\$s, %3\$s, NULL, false, true, %4\$d, NOW()
                 WHERE NOT EXISTS (SELECT 1 FROM sof_compte_extraction c WHERE c.famille = 'RECETTES_FISCALES' AND c.compte = %1\$s)",
                $this->q($compte),
                $this->q($libelle),
                $type !== null ? $this->q($type) : 'NULL',
                $ordre,
            ));
        }
    }

    /** Schéma (identique à doctrine:schema:update). */
    private function creerTables(): void
    {
        $this->addSql('CREATE TABLE IF NOT EXISTS sof_fiscal_groupe (code VARCHAR(32) NOT NULL, libelle VARCHAR(255) NOT NULL, role VARCHAR(16) NOT NULL, table_nature VARCHAR(2) DEFAULT NULL, ordre INT DEFAULT 0 NOT NULL, actif BOOLEAN DEFAULT true NOT NULL, PRIMARY KEY (code))');
        $this->addSql('CREATE TABLE IF NOT EXISTS sof_fiscal_compte (compte VARCHAR(10) NOT NULL, libelle VARCHAR(255) NOT NULL, exercice VARCHAR(12) NOT NULL, controle_contentieux BOOLEAN DEFAULT false NOT NULL, disponibilite_ordre BOOLEAN DEFAULT false NOT NULL, petroliere_probable BOOLEAN DEFAULT false NOT NULL, ordre INT DEFAULT 0 NOT NULL, actif BOOLEAN DEFAULT true NOT NULL, groupe_code VARCHAR(32) NOT NULL, PRIMARY KEY (compte))');
        $this->addSql('CREATE INDEX IF NOT EXISTS IDX_7939F298DFFD4F2F ON sof_fiscal_compte (groupe_code)');
        $this->addSql('CREATE TABLE IF NOT EXISTS sof_fiscal_matrice (code_rf VARCHAR(8) NOT NULL, libelle VARCHAR(255) NOT NULL, niveau VARCHAR(16) NOT NULL, ligne_srot_code VARCHAR(10) DEFAULT NULL, petroliere BOOLEAN DEFAULT false NOT NULL, validee BOOLEAN DEFAULT false NOT NULL, ordre INT DEFAULT 0 NOT NULL, actif BOOLEAN DEFAULT true NOT NULL, parent_code VARCHAR(8) DEFAULT NULL, PRIMARY KEY (code_rf))');
        $this->addSql('CREATE INDEX IF NOT EXISTS IDX_FE1FE82E4AF6062C ON sof_fiscal_matrice (parent_code)');
        $this->addSql('CREATE TABLE IF NOT EXISTS sof_fiscal_nature (id INT GENERATED BY DEFAULT AS IDENTITY NOT NULL, table_nature VARCHAR(2) NOT NULL, nature VARCHAR(4) NOT NULL, libelle VARCHAR(255) NOT NULL, ligne_srot_directe_code VARCHAR(10) DEFAULT NULL, petroliere BOOLEAN DEFAULT false NOT NULL, validee BOOLEAN DEFAULT false NOT NULL, actif BOOLEAN DEFAULT true NOT NULL, code_rf VARCHAR(8) DEFAULT NULL, PRIMARY KEY (id))');
        $this->addSql('CREATE INDEX IF NOT EXISTS IDX_717225F60E254A1 ON sof_fiscal_nature (code_rf)');
        $this->addSql('CREATE UNIQUE INDEX IF NOT EXISTS uniq_sof_fiscal_nature ON sof_fiscal_nature (table_nature, nature)');
        $this->addSql('CREATE TABLE IF NOT EXISTS sof_fiscal_mode_reglement (code VARCHAR(8) NOT NULL, libelle VARCHAR(255) NOT NULL, mode_recouvrement VARCHAR(16) NOT NULL, prise_en_charge_transfert BOOLEAN DEFAULT false NOT NULL, actif BOOLEAN DEFAULT true NOT NULL, PRIMARY KEY (code))');
        $this->addSql('CREATE TABLE IF NOT EXISTS sof_fiscal_parametre (cle VARCHAR(48) NOT NULL, valeur VARCHAR(64) NOT NULL, PRIMARY KEY (cle))');
        foreach ([
            ['FK_7939F298DFFD4F2F', 'sof_fiscal_compte', 'groupe_code', 'sof_fiscal_groupe (code)'],
            ['FK_FE1FE82E4AF6062C', 'sof_fiscal_matrice', 'parent_code', 'sof_fiscal_matrice (code_rf)'],
            ['FK_717225F60E254A1', 'sof_fiscal_nature', 'code_rf', 'sof_fiscal_matrice (code_rf)'],
        ] as [$cle, $table, $colonne, $cible]) {
            $this->addSql(sprintf(
                "DO $$ BEGIN
                    IF NOT EXISTS (SELECT 1 FROM pg_constraint WHERE conname = '%s') THEN
                        ALTER TABLE %s ADD CONSTRAINT %s FOREIGN KEY (%s) REFERENCES %s NOT DEFERRABLE;
                    END IF;
                 END $$",
                strtolower($cle),
                $table,
                $cle,
                $colonne,
                $cible,
            ));
        }
    }

    /**
     * Comptes de l'ancienne table absents du CSV : repris dans le premier groupe de leur table de
     * nature. Table différente de celle du groupe : conflit, le CSV prime.
     *
     * @param list<array<string, string>> $comptes
     */
    private function reprendreComptes(array $comptes): void
    {
        if (!$this->tableExiste('sof_table_fiscale_compte')) {
            return;
        }
        $tables = array_column($this->csv('24-fiscal-groupes-comptes.csv'), 'table_nature', 'code');
        $connus = array_column($comptes, 'groupe', 'compte');
        $conflits = [];
        foreach ($this->connection->fetchAllAssociative('SELECT compte, table_code FROM sof_table_fiscale_compte ORDER BY compte') as $l) {
            $compte = trim((string) $l['compte']);
            $table = trim((string) $l['table_code']);
            if (isset($connus[$compte])) {
                $attendue = $tables[$connus[$compte]] ?? '';
                if ($attendue !== $table) {
                    $conflits[] = sprintf('%s : table %s → %s', $compte, $table, $attendue !== '' ? $attendue : 'aucune');
                }
                continue;
            }
            // Format invalide ou compte pétrole (4781-5x, 4783-5x) : non repris.
            if (preg_match('/^\d{4}-\d{1,3}$/', $compte) !== 1 || preg_match('/^478[13]-5/', $compte) === 1 || !in_array($table, $tables, true)) {
                $conflits[] = sprintf('%s (table %s) non repris', $compte, $table);
                continue;
            }
            $this->addSql(sprintf(
                "INSERT INTO sof_fiscal_compte (compte, libelle, groupe_code, exercice, ordre, actif)
                 SELECT %1\$s, 'Compte ' || %1\$s, g.code, 'INDEFINI', (SELECT coalesce(max(c.ordre), 0) + 1 FROM sof_fiscal_compte c), true
                 FROM sof_fiscal_groupe g
                 WHERE g.table_nature = %2\$s AND NOT EXISTS (SELECT 1 FROM sof_fiscal_compte c WHERE c.compte = %1\$s)
                 ORDER BY g.ordre LIMIT 1",
                $this->q($compte),
                $this->q($table),
            ));
        }
        $this->warnIf($conflits !== [], 'Comptes de sof_table_fiscale_compte, le CSV prime : '.implode(' ; ', $conflits).'.');
    }

    /**
     * Natures de l'ancienne table absentes du CSV : reprises « à confirmer ». Code RF différent :
     * conflit, le CSV prime.
     *
     * @param list<array<string, string>> $natures
     */
    private function reprendreNatures(array $natures): void
    {
        if (!$this->tableExiste('sof_table_fiscale_ligne')) {
            return;
        }
        $connues = [];
        foreach ($natures as $n) {
            $connues[$n['table_nature'].'|'.$n['nature']] = $n['code_rf'];
        }
        $conflits = [];
        foreach ($this->connection->fetchAllAssociative('SELECT table_code, nature, code_rf FROM sof_table_fiscale_ligne ORDER BY id') as $l) {
            $table = trim((string) $l['table_code']);
            $nature = ltrim(trim((string) $l['nature']), '0');
            $rf = mb_strtoupper(trim((string) $l['code_rf']));
            $cle = $table.'|'.$nature;
            if (isset($connues[$cle])) {
                if ($connues[$cle] !== $rf) {
                    $conflits[] = sprintf('%s/%s : %s → %s', $table, $nature, $rf, $connues[$cle] !== '' ? $connues[$cle] : 'ligne directe');
                }
                continue;
            }
            if (!in_array($table, ['52', '53'], true) || preg_match('/^\d{1,4}$/', $nature) !== 1) {
                $conflits[] = sprintf('%s/%s (%s) non reprise', $table, $nature, $rf);
                continue;
            }
            $this->addSql(sprintf(
                "INSERT INTO sof_fiscal_nature (table_nature, nature, libelle, code_rf, petroliere, validee, actif)
                 SELECT %1\$s, %2\$s, 'Nature ' || %1\$s || '/' || %2\$s, (SELECT m.code_rf FROM sof_fiscal_matrice m WHERE m.code_rf = %3\$s), false, false, true
                 WHERE NOT EXISTS (SELECT 1 FROM sof_fiscal_nature n WHERE n.table_nature = %1\$s AND n.nature = %2\$s)",
                $this->q($table),
                $this->q($nature),
                $this->q($rf),
            ));
        }
        $this->warnIf($conflits !== [], 'Natures de sof_table_fiscale_ligne, le CSV prime : '.implode(' ; ', $conflits).'.');
    }

    /**
     * Insère les lignes absentes (une requête) ; les lignes existantes ne sont pas modifiées.
     *
     * @param list<string>       $colonnes
     * @param list<string>       $cle
     * @param list<list<string>> $lignes   valeurs SQL déjà échappées
     */
    private function inserer(string $table, array $colonnes, array $cle, array $lignes): void
    {
        $this->addSql(sprintf(
            'INSERT INTO %s (%s) VALUES %s ON CONFLICT (%s) DO NOTHING',
            $table,
            implode(', ', $colonnes),
            implode(', ', array_map(static fn (array $l): string => '('.implode(', ', $l).')', $lignes)),
            implode(', ', $cle),
        ));
    }

    /**
     * @return list<array<string, string>>
     */
    private function csv(string $fichier): array
    {
        $flux = fopen(dirname(__DIR__).self::DOSSIER.$fichier, 'rb');
        $this->abortIf($flux === false, sprintf('Fichier %s introuvable.', $fichier));
        $entetes = array_map(static fn (?string $e): string => trim((string) $e, "\u{FEFF} "), (array) fgetcsv($flux, 0, ';', '"', '\\'));
        $lignes = [];
        while (($valeurs = fgetcsv($flux, 0, ';', '"', '\\')) !== false) {
            if ($valeurs === [null]) {
                continue;
            }
            $lignes[] = array_combine($entetes, array_map(static fn (?string $v): string => trim((string) $v), $valeurs));
        }
        fclose($flux);

        return $lignes;
    }

    private function booleen(string $valeur): string
    {
        return $valeur === 'oui' ? 'true' : 'false';
    }

    private function nul(string $valeur): string
    {
        return $valeur !== '' ? $this->q($valeur) : 'NULL';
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
