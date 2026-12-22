<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Recettes pétrolières : 8 types (I.S. PETROLE, REDEVANCE superficiaire, DIVIDENDES,
 * RMP, PROFIT OIL, PIPES, DISCOUNT ET BONI, TRANSFERTS) et comptes alignés
 * (COMPTE / NATURE / FICHIER / LIBELLÉ / type).
 *
 * Idempotente : rejouée, elle ne crée ni ne modifie rien de plus.
 */
final class Version20261214120000 extends AbstractMigration
{
    /** Ancien code → code conservé (fusion). */
    private const FUSIONS = [
        'GAZ' => 'RMP',
        'BON' => 'DISC',
        'VGAZ' => 'PIPES',
        'AUTRES' => 'PIPES',
        'CTRL_RMP' => 'RMP',
    ];

    /** Codes actifs après consolidation. */
    private const TYPES_ACTIFS = [
        ['IS', 'I.S. PETROLE', '103', 1],
        ['RS', 'REDEVANCE superficiaire', '263', 2],
        ['DIV', 'DIVIDENDES', '211', 3],
        ['RMP', 'RMP', '261', 4],
        ['PO', 'PROFIT OIL', '262', 5],
        ['PIPES', 'PIPES', '266', 6],
        ['DISC', 'DISCOUNT ET BONI', '264', 7],
        ['TRANSFERT', 'TRANSFERTS', null, 8],
    ];

    /** Compte × nature → libellé, fichier, type_recette (référence image + nomenclature 2025). */
    private const COMPTES = [
        ['1812-219', '1', 'IS Transferts', '1812-219-1', 'IS'],
        ['1812-201', '', 'Transferts pétroliers', '1812-201', 'TRANSFERT'],
        ['4781-11', '4', 'IS Régularisé', '4781-11-4', 'IS'],
        ['4781-12', '4', 'IS Contentieux', '4781-12-4', 'IS'],
        ['4783-1', '23', 'Dividendes', '4783-1-23', 'DIV'],
        ['4783-2', '23', 'Dividendes Contentieux', '4783-2-23', 'DIV'],
        ['4783-1', '1', 'RMP', '4783-1-1', 'RMP'],
        ['4751-101', '4', 'RMP Gaz', '4751-101-4', 'RMP'],
        ['4751-101', '83', 'Vente Etat Gaz', '4751-101-83', 'PIPES'],
        ['4751-101', '48', 'Autres recettes pétrolières', '4751-101-48', 'PIPES'],
        ['4783-2', '1', 'RMP Contentieux', '4783-2-1', 'RMP'],
        ['4783-1', '6', 'Redevance Superficiaire', '4783-1-6', 'RS'],
        ['4783-2', '6', 'Redevance Superficiaire Contentieux', '4783-2-6', 'RS'],
        ['4751-101', '2', 'Profit Oil', '4751-101-2', 'PO'],
        ['4751-101', '3', 'Discount et Boni', '4751-101-3', 'DISC'],
        ['4751-101', '7', 'Discount et Boni', '4751-101-7', 'DISC'],
        ['4751-227', '2', 'Controle RMP', '4751-227-2', 'RMP'],
        ['4751-227', '27', 'Autres recettes pétrolières', '4751-227-27', 'PIPES'],
        ['4781-51', '4', 'IS Régularisé', '4781-51-4', 'IS'],
        ['4781-52', '4', 'IS Contentieux Courant', '4781-52-4', 'IS'],
        ['4781-53', '4', 'IS Contentieux Antérieur', '4781-53-4', 'IS'],
        ['4781-54', '4', 'IS Pénalités Courant', '4781-54-4', 'IS'],
        ['4781-55', '4', 'IS Pénalités Antérieur', '4781-55-4', 'IS'],
        ['4783-51', '1', 'RMP', '4783-51-1', 'RMP'],
        ['4783-51', '6', 'Redevance Superficiaire', '4783-51-6', 'RS'],
        ['4783-51', '23', 'Dividendes', '4783-51-23', 'DIV'],
        ['4783-51', '21', 'Dividendes', '4783-51-21', 'DIV'],
        ['4783-52', '1', 'RMP Contentieux Courant', '4783-52-1', 'RMP'],
        ['4783-53', '1', 'RMP Contentieux Antérieur', '4783-53-1', 'RMP'],
        ['4783-54', '1', 'RMP Pénalités Courant', '4783-54-1', 'RMP'],
        ['4783-55', '1', 'RMP Pénalites Antérieur', '4783-55-1', 'RMP'],
        ['4783-52', '6', 'Redevance Superficiaire Contentieux Courant', '4783-52-6', 'RS'],
        ['4783-53', '6', 'Redevance Superficiaire Contentieux Antérieur', '4783-53-6', 'RS'],
        ['4783-54', '6', 'Redevance Superficiaire Pénalités Courant', '4783-54-6', 'RS'],
        ['4783-55', '6', 'Redevance Superficiaire Pénalites Antérieur', '4783-55-6', 'RS'],
        ['4783-52', '23', 'Dividendes Contentieux Courant', '4783-52-23', 'DIV'],
        ['4783-53', '23', 'Dividendes Contentieux Antérieur', '4783-53-23', 'DIV'],
        ['4783-54', '23', 'Dividendes Pénalités Courant', '4783-54-23', 'DIV'],
        ['4783-55', '23', 'Dividendes Pénalites Antérieur', '4783-55-23', 'DIV'],
    ];

    public function getDescription(): string
    {
        return 'Recettes pétrolières : 8 types + comptes (fichier / libellés / rattachements).';
    }

    public function up(Schema $schema): void
    {
        $this->abortIf(
            !$this->connection->getDatabasePlatform() instanceof \Doctrine\DBAL\Platforms\PostgreSQLPlatform,
            'Migration PostgreSQL uniquement.'
        );

        // 1. Fusionner les sociétés-par-type avant de désactiver les anciens codes.
        foreach (self::FUSIONS as $ancien => $nouveau) {
            $this->addSql(sprintf(
                "INSERT INTO sof_societe_type_petrole (type_code, societe_matricule, ordre, valide_du, valide_au)
                 SELECT %s, st.societe_matricule, st.ordre, st.valide_du, st.valide_au
                 FROM sof_societe_type_petrole st
                 WHERE st.type_code = %s
                   AND NOT EXISTS (
                       SELECT 1 FROM sof_societe_type_petrole x
                       WHERE x.type_code = %s
                         AND x.societe_matricule = st.societe_matricule
                         AND coalesce(x.valide_du, DATE '1900-01-01') = coalesce(st.valide_du, DATE '1900-01-01')
                   )",
                $this->q($nouveau),
                $this->q($ancien),
                $this->q($nouveau),
            ));
            $this->addSql(sprintf(
                'DELETE FROM sof_societe_type_petrole WHERE type_code = %s',
                $this->q($ancien),
            ));
        }

        // 2. Codes OP BEAC et comptes → codes fusionnés.
        foreach (self::FUSIONS as $ancien => $nouveau) {
            $this->addSql(sprintf(
                'UPDATE sof_code_beac SET type_recette_code = %s WHERE type_recette_code = %s',
                $this->q($nouveau),
                $this->q($ancien),
            ));
            $this->addSql(sprintf(
                "UPDATE sof_compte_extraction SET type_recette_code = %s
                 WHERE famille = 'PETROLE' AND type_recette_code = %s",
                $this->q($nouveau),
                $this->q($ancien),
            ));
        }

        // 3. Libellés / ordre / SROT des 8 types actifs.
        foreach (self::TYPES_ACTIFS as [$code, $libelle, $srot, $ordre]) {
            if ($srot === null) {
                $this->addSql(sprintf(
                    "UPDATE sof_type_recette_petroliere
                     SET libelle = %s, ordre = %d, actif = true, ligne_srot_code = NULL
                     WHERE code = %s
                       AND (
                           libelle IS DISTINCT FROM %s
                           OR ordre IS DISTINCT FROM %d
                           OR actif IS DISTINCT FROM true
                           OR ligne_srot_code IS NOT NULL
                       )",
                    $this->q($libelle),
                    $ordre,
                    $this->q($code),
                    $this->q($libelle),
                    $ordre,
                ));
            } else {
                $this->addSql(sprintf(
                    "UPDATE sof_type_recette_petroliere t
                     SET libelle = %s,
                         ordre = %d,
                         actif = true,
                         ligne_srot_code = (SELECT r.code FROM sof_rubrique_recette r WHERE r.code = %s)
                     WHERE t.code = %s
                       AND (
                           t.libelle IS DISTINCT FROM %s
                           OR t.ordre IS DISTINCT FROM %d
                           OR t.actif IS DISTINCT FROM true
                           OR t.ligne_srot_code IS DISTINCT FROM (
                               SELECT r.code FROM sof_rubrique_recette r WHERE r.code = %s
                           )
                       )",
                    $this->q($libelle),
                    $ordre,
                    $this->q($srot),
                    $this->q($code),
                    $this->q($libelle),
                    $ordre,
                    $this->q($srot),
                ));
            }
        }

        // 4. Désactiver les types fusionnés (conservés pour historique / FK).
        $this->addSql(sprintf(
            "UPDATE sof_type_recette_petroliere
             SET actif = false
             WHERE code IN (%s) AND actif = true",
            implode(', ', array_map(fn (string $c): string => $this->q($c), array_keys(self::FUSIONS))),
        ));

        // 5. Comptes PETROLE : libellé, fichier, type_recette.
        foreach (self::COMPTES as [$compte, $nature, $libelle, $fichier, $type]) {
            $this->addSql(sprintf(
                "UPDATE sof_compte_extraction
                 SET libelle = %s,
                     fichier = %s,
                     type_recette_code = %s
                 WHERE famille = 'PETROLE'
                   AND compte = %s
                   AND coalesce(nature, '') = %s
                   AND (
                       libelle IS DISTINCT FROM %s
                       OR fichier IS DISTINCT FROM %s
                       OR type_recette_code IS DISTINCT FROM %s
                   )",
                $this->q($libelle),
                $this->q($fichier),
                $this->q($type),
                $this->q($compte),
                $this->q($nature),
                $this->q($libelle),
                $this->q($fichier),
                $this->q($type),
            ));
        }

        // 6. Codes BEAC BON → type DISC (discount et boni unifiés).
        $this->addSql(
            "UPDATE sof_code_beac
             SET type_recette_code = 'DISC'
             WHERE upper(code) LIKE 'BON%'
               AND (type_recette_code IS NULL OR type_recette_code IN ('BON', 'DISC'))
               AND type_recette_code IS DISTINCT FROM 'DISC'"
        );
    }

    public function down(Schema $schema): void
    {
        // Pas de restauration automatique des fusions (données métier).
    }

    private function q(string $valeur): string
    {
        return $this->connection->quote($valeur);
    }
}
