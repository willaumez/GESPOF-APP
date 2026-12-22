<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Recettes pétrolières, étape 0 : rétablit les 39 couples compte × nature du fichier Suivi,
 * tous actifs. Les comptes 4781-5x et 4783-5x portent les recettes depuis 2022 : sans eux,
 * ces opérations sortiraient du pétrole. « Actif » vaut pour toutes les périodes (pas de
 * dates de validité).
 *
 * Ajoute aussi les codes motif OP BEAC réels (GTR.OP_BEAC.C_REC, libellés GTR.VREC) qui
 * donnent le type proposé d'un transfert, s'ils sont absents.
 *
 * Idempotente : crée les couples et codes manquants, réactive un des 39 couples s'il a été
 * désactivé, et ne touche à rien d'autre. Rejouée, elle ne crée rien.
 */
final class Version20261214150000 extends AbstractMigration
{
    /** Ordre, compte, nature ('' = toutes), libellé (fichier Suivi), code du type. */
    private const COUPLES = [
        [1, '1812-201', '', 'Transferts pétroliers', 'TRANSFERT'],
        [2, '1812-219', '1', 'IS Transferts', 'IS'],
        [3, '4781-11', '4', 'IS Régularisé', 'IS'],
        [4, '4781-12', '4', 'IS Contentieux', 'IS'],
        [5, '4783-1', '23', 'Dividendes', 'DIV'],
        [6, '4783-2', '23', 'Dividendes Contentieux', 'DIV'],
        [7, '4783-1', '1', 'RMP', 'RMP'],
        [8, '4751-101', '4', 'RMP Gaz', 'RMP'],
        [9, '4783-2', '1', 'RMP Contentieux', 'RMP'],
        [10, '4783-1', '6', 'Redevance Superficiaire', 'RS'],
        [11, '4783-2', '6', 'Redevance Superficiaire Contentieux', 'RS'],
        [12, '4751-101', '2', 'Profit Oil', 'PO'],
        [13, '4751-101', '3', 'Discount et Boni', 'DISC'],
        [14, '4751-101', '7', 'Discount et Boni', 'DISC'],
        [15, '4751-227', '27', 'Autres recettes pétrolières', 'PIPES'],
        [16, '4781-51', '4', 'IS Régularisé', 'IS'],
        [17, '4781-52', '4', 'IS Contentieux Courant', 'IS'],
        [18, '4781-53', '4', 'IS Contentieux Antérieur', 'IS'],
        [19, '4781-54', '4', 'IS Pénalités Courant', 'IS'],
        [20, '4781-55', '4', 'IS Pénalités Antérieur', 'IS'],
        [21, '4783-51', '1', 'RMP', 'RMP'],
        [22, '4783-51', '6', 'Redevance Superficiaire', 'RS'],
        [23, '4783-51', '23', 'Dividendes', 'DIV'],
        [24, '4783-51', '21', 'Dividendes', 'DIV'],
        [25, '4783-52', '1', 'RMP Contentieux Courant', 'RMP'],
        [26, '4783-53', '1', 'RMP Contentieux Antérieur', 'RMP'],
        [27, '4783-54', '1', 'RMP Pénalités Courant', 'RMP'],
        [28, '4783-55', '1', 'RMP Pénalites Antérieur', 'RMP'],
        [29, '4783-52', '6', 'Redevance Superficiaire Contentieux Courant', 'RS'],
        [30, '4783-53', '6', 'Redevance Superficiaire Contentieux Antérieur', 'RS'],
        [31, '4783-54', '6', 'Redevance Superficiaire Pénalités Courant', 'RS'],
        [32, '4783-55', '6', 'Redevance Superficiaire Pénalites Antérieur', 'RS'],
        [33, '4783-52', '23', 'Dividendes Contentieux Courant', 'DIV'],
        [34, '4783-53', '23', 'Dividendes Contentieux Antérieur', 'DIV'],
        [35, '4783-54', '23', 'Dividendes Pénalités Courant', 'DIV'],
        [36, '4783-55', '23', 'Dividendes Pénalites Antérieur', 'DIV'],
        [37, '4751-227', '2', 'Controle RMP', 'RMP'],
        [38, '4751-101', '48', 'Autres recettes pétrolières', 'PIPES'],
        [39, '4751-101', '83', 'Vente Etat Gaz', 'PIPES'],
    ];

    /**
     * Codes motif OP BEAC pétroliers : code, libellé GTR.VREC, code du type, ancien type
     * de qualification (colonne historique sof_code_beac.type, non nulle).
     */
    private const CODES_BEAC = [
        ['1000', '.1 Recettes pétrolières : IS Pétrole', 'IS', 'IS'],
        ['2000', '.2 Recettes pétrolières : R.M.P.', 'RMP', 'RMP'],
        ['3000', '.3 Recettes pétrolières : Dividendes', 'DIV', 'DIVIDENDES'],
        ['4000', '.4 Recettes pétrolières : Redevance Superficiaire', 'RS', 'REDEVANCE_SUP'],
        ['5000', '.5 Recettes pétrolières : Bonis', 'DISC', 'DISCOUNT_BONI'],
        ['6000', '.6 Recettes pétrolières : Profit Oil', 'PO', 'PROFIT_OIL'],
        ['7000', '.7 Recettes pétrolières : Discount', 'DISC', 'DISCOUNT_BONI'],
    ];

    public function getDescription(): string
    {
        return 'Recettes pétrolières : rétablit les 39 couples compte × nature (tous actifs) et les codes motif OP BEAC.';
    }

    public function up(Schema $schema): void
    {
        $this->abortIf(
            !$this->connection->getDatabasePlatform() instanceof \Doctrine\DBAL\Platforms\PostgreSQLPlatform,
            'Migration PostgreSQL uniquement.'
        );

        $types = array_values(array_unique(array_merge(
            array_column(self::COUPLES, 4),
            array_column(self::CODES_BEAC, 2),
        )));
        $presents = $this->connection->fetchFirstColumn(
            'SELECT code FROM sof_type_recette_petroliere WHERE code IN (?)',
            [$types],
            [\Doctrine\DBAL\ArrayParameterType::STRING],
        );
        $manquants = array_diff($types, $presents);
        $this->abortIf(
            $manquants !== [],
            sprintf('Types de recette absents de sof_type_recette_petroliere : %s.', implode(', ', $manquants)),
        );

        foreach (self::COUPLES as [$ordre, $compte, $nature, $libelle, $type]) {
            $fichier = $nature === '' ? $compte : $compte.'-'.$nature;
            $this->addSql(
                "INSERT INTO sof_compte_extraction
                    (famille, compte, nature, libelle, type, type_recette_code, bancaire_seulement, actif, ordre, fichier, cree_le)
                 SELECT 'PETROLE', :compte, NULLIF(:nature, ''), :libelle, :type, :type, false, true, CAST(:ordre AS INTEGER), :fichier, LOCALTIMESTAMP(0)
                 WHERE NOT EXISTS (
                     SELECT 1 FROM sof_compte_extraction c
                     WHERE c.famille = 'PETROLE' AND c.compte = :compte AND coalesce(c.nature, '') = :nature
                 )",
                [
                    'compte' => $compte,
                    'nature' => $nature,
                    'libelle' => $libelle,
                    'type' => $type,
                    'ordre' => $ordre,
                    'fichier' => $fichier,
                ],
            );
            $this->addSql(
                "UPDATE sof_compte_extraction SET actif = true, valide_au = NULL
                 WHERE famille = 'PETROLE' AND compte = :compte AND coalesce(nature, '') = :nature
                   AND (actif IS DISTINCT FROM true OR valide_au IS NOT NULL)",
                ['compte' => $compte, 'nature' => $nature],
            );
        }

        foreach (self::CODES_BEAC as [$code, $libelle, $type, $ancienType]) {
            $this->addSql(
                'INSERT INTO sof_code_beac (code, type, libelle, type_recette_code)
                 SELECT :code, :ancien, :libelle, :type
                 WHERE NOT EXISTS (SELECT 1 FROM sof_code_beac b WHERE b.code = :code)',
                ['code' => $code, 'ancien' => $ancienType, 'libelle' => $libelle, 'type' => $type],
            );
        }
    }

    public function down(Schema $schema): void
    {
        // Données de référence : pas de suppression automatique (des opérations y sont rattachées).
    }
}
