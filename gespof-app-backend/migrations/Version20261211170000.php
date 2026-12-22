<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Référentiel des recettes pétrolières : types de recettes, sociétés par type,
 * rattachement des comptes PETROLE et des codes OP BEAC aux types.
 *
 * Idempotente : rejouée, elle ne crée ni ne modifie rien.
 * Les colonnes historiques (sof_compte_extraction.type, sof_code_beac.type) ne sont pas modifiées :
 * les calculs existants continuent de les lire.
 */
final class Version20261211170000 extends AbstractMigration
{
    /** Fin de validité des comptes de l'ancienne nomenclature (inactifs). */
    private const FIN_ANCIENNE_NOMENCLATURE = '2024-12-31';

    /** Code, libellé du bloc, ligne SROT (vide = à confirmer), ordre — annexe A. */
    private const TYPES = [
        ['IS', 'IS PÉTROLE (ISP) BRUT', '103', 1],
        ['RMP', 'REDEVANCE MINIÈRE PROPORTIONNELLE (RMP)', '261', 2],
        ['RS', 'REDEVANCE SUPERFICIAIRE (RS)', '263', 3],
        ['DIV', 'DIVIDENDES (DIV)', '211', 4],
        ['PO', 'CONTRAT DE PARTAGE / PROFIT OIL (CP / PO)', '262', 5],
        ['GAZ', 'RECETTES GAZIÈRES (RMP GAZ, PROFIT GAZ)', '265', 6],
        ['BON', 'BONUS (BON)', '264', 7],
        ['DISC', 'DISCOUNT (DISC)', '264', 8],
        ['PIPES', 'AUTRES RECETTES PÉTROLIÈRES (PIPES 12" ET 18")', '266', 9],
        ['VGAZ', 'VENTE ÉTAT GAZ', '266', 10],
        ['AUTRES', 'AUTRES RECETTES PÉTROLIÈRES', '266', 11],
        ['TRANSFERT', 'TRANSFERTS PÉTROLIERS', null, 12],
        ['CTRL_RMP', 'CONTRÔLE RMP', null, 13],
    ];

    /** Ancien libellé (texte de sof_compte_extraction.type, en minuscules) → code du type. */
    private const ANCIENS_LIBELLES = [
        'is' => 'IS',
        'rmp' => 'RMP',
        'redevance superficiaire' => 'RS',
        'dividendes' => 'DIV',
        'profit oil' => 'PO',
        'rmp gaz' => 'GAZ',
        'boni' => 'BON',
        'discount' => 'DISC',
        'pipes' => 'PIPES',
        'vente gaz' => 'VGAZ',
        'controle rmp' => 'CTRL_RMP',
    ];

    /** Compte sans type fixe : chaque transfert est qualifié (type TRANSFERT). */
    private const COMPTE_TRANSFERT = '1812-201';

    /** Codes OP BEAC : code, ancien type de qualification (colonne type), code du type. */
    private const CODES_BEAC = [
        ['ISP', 'IS', 'IS'],
        ['RMP', 'RMP', 'RMP'],
        ['RSU', 'REDEVANCE_SUP', 'RS'],
        ['DIV', 'DIVIDENDES', 'DIV'],
        ['PRO', 'PROFIT_OIL', 'PO'],
        ['BON', 'DISCOUNT_BONI', 'BON'],
        ['PIPES', 'PIPES', 'PIPES'],
    ];

    /** Ancien type de qualification d'un code BEAC existant → code du type (DISCOUNT_BONI : selon le code). */
    private const ANCIENS_TYPES_BEAC = [
        'IS' => 'IS',
        'DIVIDENDES' => 'DIV',
        'RMP' => 'RMP',
        'REDEVANCE_SUP' => 'RS',
        'PROFIT_OIL' => 'PO',
        'PIPES' => 'PIPES',
        'RMP_GAZ' => 'GAZ',
        'GAZ' => 'GAZ',
    ];

    /** Société secondaire → société principale (clés numériques : converties en texte à l'usage). */
    private const SOCIETES_PRINCIPALES = [
        '796937' => '774715',
    ];

    /** Sociétés de la liste TVA (colonne liste_tva de resources/sof/referentiel/22-societes-petrolieres.csv). */
    private const LISTE_TVA = [
        '49011', '49372', '730280', '737161', '739969', '740402', '744566', '745484', '770458', '773345',
        '774715', '780245', '781408', '783618', '784052', '784727', '786131', '787663', '790243', '790299',
        '790335', '795099', '796081', '798380', '799010',
    ];

    /** Sociétés par type, dans l'ordre du bloc — annexe B (FORAFRIC : matricule inconnu, non créée). */
    private const SOCIETES_PAR_TYPE = [
        'IS' => ['790335', '790299', '774715', '796081', '798380', '744566', '790243', '49372', '737161', '799010', '730280'],
        'RMP' => ['790335', '790299', '795099', '796081', '798380', '737161', '783618', '799010', '745484', '784727', '784052', '739565', '787663', '774715', '730280'],
        'RS' => ['737161', '745484', '770458', '740402', '774715', '799010', '787663', '786131', '790299', '783618', '730280', '790335', '780245', '49011', '784052', '773345'],
        'DIV' => ['790335', '790299', '790243', '799010', '774715', '781408'],
        'PO' => ['730280', '790335', '790299', '783618', '774715', '737161', '745484', '787663'],
        'GAZ' => ['774715', '799010'],
        'BON' => ['790335', '790299', '783618', '774715', '730280', '798380', '49372', '745484', '737161', '796081', '770458', '49011', '9999', '784727'],
        'DISC' => ['783618', '737161', '774715', '790335', '790299', '796081', '799010', '730280', '784052', '787663', '745484'],
        'PIPES' => ['798380', '787663', '774715'],
        'VGAZ' => ['774715'],
    ];

    public function getDescription(): string
    {
        return 'Référentiel des recettes pétrolières : types, sociétés par type, rattachement des comptes et codes OP BEAC.';
    }

    public function up(Schema $schema): void
    {
        $this->abortIf(
            !$this->connection->getDatabasePlatform() instanceof \Doctrine\DBAL\Platforms\PostgreSQLPlatform,
            'Migration PostgreSQL uniquement.'
        );

        $this->verifierAnciensTypes();

        // 1. Schéma (identique à doctrine:schema:update).
        $this->addSql('CREATE EXTENSION IF NOT EXISTS unaccent');
        $this->addSql('CREATE TABLE IF NOT EXISTS sof_type_recette_petroliere (code VARCHAR(32) NOT NULL, libelle VARCHAR(255) NOT NULL, ordre INT DEFAULT 0 NOT NULL, actif BOOLEAN DEFAULT true NOT NULL, ligne_srot_code VARCHAR(10) DEFAULT NULL, PRIMARY KEY (code))');
        $this->addSql('CREATE INDEX IF NOT EXISTS IDX_41B89652FE8B69E ON sof_type_recette_petroliere (ligne_srot_code)');
        $this->addSql('CREATE TABLE IF NOT EXISTS sof_societe_type_petrole (id INT GENERATED BY DEFAULT AS IDENTITY NOT NULL, libelle_affiche VARCHAR(255) DEFAULT NULL, ordre INT DEFAULT 0 NOT NULL, valide_du DATE DEFAULT NULL, valide_au DATE DEFAULT NULL, type_code VARCHAR(32) NOT NULL, societe_matricule VARCHAR(32) NOT NULL, PRIMARY KEY (id))');
        $this->addSql('CREATE INDEX IF NOT EXISTS IDX_50CDF68DA01AF590 ON sof_societe_type_petrole (type_code)');
        $this->addSql('CREATE INDEX IF NOT EXISTS IDX_50CDF68D91152D4F ON sof_societe_type_petrole (societe_matricule)');
        $this->addSql('CREATE UNIQUE INDEX IF NOT EXISTS uniq_sof_societe_type_petrole ON sof_societe_type_petrole (type_code, societe_matricule, valide_du)');
        $this->addSql('ALTER TABLE sof_societe_petroliere ADD COLUMN IF NOT EXISTS liste_tva BOOLEAN DEFAULT false NOT NULL');
        $this->addSql('ALTER TABLE sof_societe_petroliere ADD COLUMN IF NOT EXISTS actif BOOLEAN DEFAULT true NOT NULL');
        $this->addSql('ALTER TABLE sof_societe_petroliere ADD COLUMN IF NOT EXISTS societe_principale_matricule VARCHAR(32) DEFAULT NULL');
        $this->addSql('CREATE INDEX IF NOT EXISTS IDX_46A2A85B7896C935 ON sof_societe_petroliere (societe_principale_matricule)');
        $this->addSql('ALTER TABLE sof_code_beac ADD COLUMN IF NOT EXISTS type_recette_code VARCHAR(32) DEFAULT NULL');
        $this->addSql('CREATE INDEX IF NOT EXISTS IDX_243AD93BBD5660C6 ON sof_code_beac (type_recette_code)');
        $this->addSql('ALTER TABLE sof_compte_extraction ADD COLUMN IF NOT EXISTS type_recette_code VARCHAR(32) DEFAULT NULL');
        $this->addSql('CREATE INDEX IF NOT EXISTS IDX_EE6A3F7BBD5660C6 ON sof_compte_extraction (type_recette_code)');

        $this->ajouterCleEtrangere('sof_societe_type_petrole', 'FK_50CDF68DA01AF590', 'type_code', 'sof_type_recette_petroliere', 'code');
        $this->ajouterCleEtrangere('sof_societe_type_petrole', 'FK_50CDF68D91152D4F', 'societe_matricule', 'sof_societe_petroliere', 'matricule');
        $this->ajouterCleEtrangere('sof_type_recette_petroliere', 'FK_41B89652FE8B69E', 'ligne_srot_code', 'sof_rubrique_recette', 'code');
        $this->ajouterCleEtrangere('sof_societe_petroliere', 'FK_46A2A85B7896C935', 'societe_principale_matricule', 'sof_societe_petroliere', 'matricule');
        $this->ajouterCleEtrangere('sof_code_beac', 'FK_243AD93BBD5660C6', 'type_recette_code', 'sof_type_recette_petroliere', 'code');
        $this->ajouterCleEtrangere('sof_compte_extraction', 'FK_EE6A3F7BBD5660C6', 'type_recette_code', 'sof_type_recette_petroliere', 'code');

        // 2. Types de recettes (la ligne SROT n'est reliée que si elle existe dans la nomenclature).
        $valeurs = [];
        foreach (self::TYPES as [$code, $libelle, $srot, $ordre]) {
            $valeurs[] = sprintf(
                '(%s, %s, %s, %d)',
                $this->q($code),
                $this->q($libelle),
                $srot === null ? 'NULL::varchar' : $this->q($srot),
                $ordre,
            );
        }
        $this->addSql(sprintf(
            'INSERT INTO sof_type_recette_petroliere (code, libelle, ligne_srot_code, ordre, actif)
             SELECT v.code, v.libelle, r.code, v.ordre, true
             FROM (VALUES %s) AS v(code, libelle, srot, ordre)
             LEFT JOIN sof_rubrique_recette r ON r.code = v.srot
             ON CONFLICT (code) DO NOTHING',
            implode(', ', $valeurs),
        ));

        // 3. Comptes PETROLE : type de recette depuis l'ancien libellé (colonne type inchangée).
        $correspondances = [];
        foreach (self::ANCIENS_LIBELLES as $ancien => $code) {
            $correspondances[] = sprintf('(%s, %s)', $this->q($ancien), $this->q($code));
        }
        $this->addSql(sprintf(
            "UPDATE sof_compte_extraction c SET type_recette_code = v.code
             FROM (VALUES %s) AS v(ancien, code)
             WHERE c.famille = 'PETROLE' AND c.type_recette_code IS NULL
               AND c.compte <> %s AND lower(trim(c.type)) = v.ancien",
            implode(', ', $correspondances),
            $this->q(self::COMPTE_TRANSFERT),
        ));
        $this->addSql(sprintf(
            "UPDATE sof_compte_extraction SET type_recette_code = 'TRANSFERT'
             WHERE famille = 'PETROLE' AND type_recette_code IS NULL AND compte = %s",
            $this->q(self::COMPTE_TRANSFERT),
        ));

        // 4. Fin de validité des couples inactifs (ancienne nomenclature).
        $this->addSql(sprintf(
            "UPDATE sof_compte_extraction SET valide_au = DATE %s
             WHERE famille = 'PETROLE' AND actif = false AND valide_au IS NULL
               AND (valide_du IS NULL OR valide_du <= DATE %s)",
            $this->q(self::FIN_ANCIENNE_NOMENCLATURE),
            $this->q(self::FIN_ANCIENNE_NOMENCLATURE),
        ));

        // 5. Codes OP BEAC : rattachement des codes existants, puis création des codes manquants.
        $anciensBeac = [];
        foreach (self::ANCIENS_TYPES_BEAC as $ancien => $code) {
            $anciensBeac[] = sprintf('(%s, %s)', $this->q($ancien), $this->q($code));
        }
        $this->addSql(sprintf(
            'UPDATE sof_code_beac b SET type_recette_code = v.code
             FROM (VALUES %s) AS v(ancien, code)
             WHERE b.type_recette_code IS NULL AND upper(trim(b.type)) = v.ancien',
            implode(', ', $anciensBeac),
        ));
        $this->addSql(
            "UPDATE sof_code_beac SET type_recette_code = CASE WHEN upper(code) LIKE 'BON%' THEN 'BON' ELSE 'DISC' END
             WHERE type_recette_code IS NULL AND upper(trim(type)) = 'DISCOUNT_BONI'
               AND (upper(code) LIKE 'BON%' OR upper(code) LIKE 'DISC%')"
        );
        $codesBeac = [];
        foreach (self::CODES_BEAC as [$code, $ancien, $type]) {
            $codesBeac[] = sprintf('(%s, %s, %s)', $this->q($code), $this->q($ancien), $this->q($type));
        }
        $this->addSql(sprintf(
            'INSERT INTO sof_code_beac (code, type, libelle, type_recette_code)
             SELECT v.code, v.ancien, NULL, v.type FROM (VALUES %s) AS v(code, ancien, type)
             ON CONFLICT (code) DO NOTHING',
            implode(', ', $codesBeac),
        ));

        // 6. Liste TVA, puis sociétés principales.
        if (!$this->colonneExiste('sof_societe_petroliere', 'liste_tva')) {
            $this->addSql(sprintf(
                'UPDATE sof_societe_petroliere SET liste_tva = true WHERE liste_tva = false AND matricule IN (%s)',
                implode(', ', array_map(fn (string $m): string => $this->q($m), self::LISTE_TVA)),
            ));
        }
        foreach (self::SOCIETES_PRINCIPALES as $secondaire => $principale) {
            $this->addSql(sprintf(
                'UPDATE sof_societe_petroliere SET societe_principale_matricule = %2$s
                 WHERE matricule = %1$s AND societe_principale_matricule IS NULL
                   AND EXISTS (SELECT 1 FROM sof_societe_petroliere p WHERE p.matricule = %2$s)',
                $this->q((string) $secondaire),
                $this->q($principale),
            ));
        }

        // 7. Sociétés par type (seules les sociétés connues sont reprises).
        $lignes = [];
        foreach (self::SOCIETES_PAR_TYPE as $type => $matricules) {
            foreach ($matricules as $i => $matricule) {
                $lignes[] = sprintf('(%s, %s, %d)', $this->q($type), $this->q($matricule), $i + 1);
            }
        }
        $this->addSql(sprintf(
            'INSERT INTO sof_societe_type_petrole (type_code, societe_matricule, ordre)
             SELECT v.type, v.matricule, v.ordre FROM (VALUES %s) AS v(type, matricule, ordre)
             WHERE EXISTS (SELECT 1 FROM sof_type_recette_petroliere t WHERE t.code = v.type)
               AND EXISTS (SELECT 1 FROM sof_societe_petroliere s WHERE s.matricule = v.matricule)
               AND NOT EXISTS (
                   SELECT 1 FROM sof_societe_type_petrole st
                   WHERE st.type_code = v.type AND st.societe_matricule = v.matricule
               )',
            implode(', ', $lignes),
        ));
    }

    public function down(Schema $schema): void
    {
        $this->addSql('ALTER TABLE sof_compte_extraction DROP CONSTRAINT IF EXISTS FK_EE6A3F7BBD5660C6');
        $this->addSql('DROP INDEX IF EXISTS IDX_EE6A3F7BBD5660C6');
        $this->addSql('ALTER TABLE sof_compte_extraction DROP COLUMN IF EXISTS type_recette_code');
        $this->addSql('ALTER TABLE sof_code_beac DROP CONSTRAINT IF EXISTS FK_243AD93BBD5660C6');
        $this->addSql('DROP INDEX IF EXISTS IDX_243AD93BBD5660C6');
        $this->addSql('ALTER TABLE sof_code_beac DROP COLUMN IF EXISTS type_recette_code');
        $this->addSql('ALTER TABLE sof_societe_petroliere DROP CONSTRAINT IF EXISTS FK_46A2A85B7896C935');
        $this->addSql('DROP INDEX IF EXISTS IDX_46A2A85B7896C935');
        $this->addSql('ALTER TABLE sof_societe_petroliere DROP COLUMN IF EXISTS societe_principale_matricule');
        $this->addSql('ALTER TABLE sof_societe_petroliere DROP COLUMN IF EXISTS actif');
        $this->addSql('ALTER TABLE sof_societe_petroliere DROP COLUMN IF EXISTS liste_tva');
        $this->addSql('DROP TABLE IF EXISTS sof_societe_type_petrole');
        $this->addSql('DROP TABLE IF EXISTS sof_type_recette_petroliere');
    }

    /**
     * Arrête la migration si un ancien libellé de type (comptes PETROLE) ou un ancien type de
     * code BEAC n'a pas de correspondance : rien ne doit être perdu.
     */
    private function verifierAnciensTypes(): void
    {
        $inconnus = [];

        if ($this->tableExiste('sof_compte_extraction')) {
            $dejaRattache = $this->colonneExiste('sof_compte_extraction', 'type_recette_code')
                ? ' AND type_recette_code IS NULL'
                : '';
            $lignes = $this->connection->fetchAllAssociative(
                "SELECT id, compte, nature, type FROM sof_compte_extraction
                 WHERE famille = 'PETROLE' AND type IS NOT NULL AND trim(type) <> '' AND compte <> :compte".$dejaRattache,
                ['compte' => self::COMPTE_TRANSFERT],
            );
            foreach ($lignes as $l) {
                $ancien = mb_strtolower(trim((string) $l['type']));
                if (!isset(self::ANCIENS_LIBELLES[$ancien])) {
                    $inconnus[] = sprintf(
                        'compte %s nature %s : type « %s »',
                        $l['compte'],
                        $l['nature'] ?? 'toutes',
                        $l['type'],
                    );
                }
            }
        }

        if ($this->tableExiste('sof_code_beac')) {
            $dejaRattache = $this->colonneExiste('sof_code_beac', 'type_recette_code')
                ? ' WHERE type_recette_code IS NULL'
                : '';
            foreach ($this->connection->fetchAllAssociative('SELECT code, type FROM sof_code_beac'.$dejaRattache) as $l) {
                $ancien = mb_strtoupper(trim((string) $l['type']));
                $code = mb_strtoupper((string) $l['code']);
                $ambigu = $ancien === 'DISCOUNT_BONI' && !str_starts_with($code, 'BON') && !str_starts_with($code, 'DISC');
                if ($ambigu || ($ancien !== 'DISCOUNT_BONI' && !isset(self::ANCIENS_TYPES_BEAC[$ancien]))) {
                    $inconnus[] = sprintf('code OP BEAC %s : type « %s »', $l['code'], $l['type']);
                }
            }
        }

        $this->abortIf(
            $inconnus !== [],
            "Types sans correspondance, à rattacher avant de relancer :\n - ".implode("\n - ", $inconnus),
        );
    }

    private function ajouterCleEtrangere(string $table, string $nom, string $colonne, string $cible, string $colonneCible): void
    {
        $this->addSql(sprintf(
            "DO $$ BEGIN
                IF NOT EXISTS (SELECT 1 FROM pg_constraint WHERE conname = %s) THEN
                    ALTER TABLE %s ADD CONSTRAINT %s FOREIGN KEY (%s) REFERENCES %s (%s) NOT DEFERRABLE;
                END IF;
             END $$",
            $this->q(strtolower($nom)),
            $table,
            $nom,
            $colonne,
            $cible,
            $colonneCible,
        ));
    }

    private function tableExiste(string $table): bool
    {
        return (bool) $this->connection->fetchOne(
            'SELECT 1 FROM information_schema.tables WHERE table_schema = current_schema() AND table_name = :t',
            ['t' => $table],
        );
    }

    private function colonneExiste(string $table, string $colonne): bool
    {
        return (bool) $this->connection->fetchOne(
            'SELECT 1 FROM information_schema.columns WHERE table_schema = current_schema() AND table_name = :t AND column_name = :c',
            ['t' => $table, 'c' => $colonne],
        );
    }

    private function q(string $valeur): string
    {
        return $this->connection->quote($valeur);
    }
}
