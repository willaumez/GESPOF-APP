<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Platforms\PostgreSQLPlatform;
use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Sens (RECETTE ou DEPENSE) des lignes fléchées et des montants mensuels : neuf codes SROT existent
 * dans les deux nomenclatures avec un sens différent, et leurs montants se mélangeaient.
 *
 * Reprise des données :
 *  - lignes fléchées : dépenses pour les pages « Dépenses automatisées », recettes pour les autres ;
 *  - montants d'un code propre à une nomenclature : le sens de celle-ci ;
 *  - montants AUTO et AJUSTEMENT d'un code partagé : refaits depuis leurs lignes d'origine ;
 *  - autres montants d'un code partagé : dépenses manuelles en dépenses, N-1 en recettes (page
 *    « Exécution N-1 » des recettes), avec un avertissement qui les liste.
 */
final class Version20261221170000 extends AbstractMigration
{
    private const LISTES = '/resources/sof/parametrable/listes/';

    public function getDescription(): string
    {
        return 'Sens (recette ou dépense) des lignes fléchées et des montants mensuels.';
    }

    public function up(Schema $schema): void
    {
        $this->abortIf(!$this->connection->getDatabasePlatform() instanceof PostgreSQLPlatform, 'Migration PostgreSQL uniquement.');
        $recettes = $this->codes('10-nomenclature-srot-recettes.csv');
        $depenses = $this->codes('11-nomenclature-srot-depenses.csv');
        $partages = $this->liste(array_intersect($recettes, $depenses));
        $recettesSeules = $this->liste(array_diff($recettes, $depenses));

        $ambigus = $this->connection->fetchAllAssociative(
            "SELECT exercice_annee, origine, rubrique_code, count(*) AS n, sum(montant) AS montant FROM sof_montant_mensuel
             WHERE rubrique_code IN ($partages) AND origine NOT IN ('AUTO', 'AJUSTEMENT') GROUP BY 1, 2, 3 ORDER BY 1, 2, 3",
        );
        $this->warnIf($ambigus !== [], 'Codes présents en recettes et en dépenses, à vérifier (MANUEL → dépenses, N1 → recettes) : '.implode(' ; ', array_map(
            static fn (array $l): string => sprintf('%s %s %s (%d mois, %s)', $l['exercice_annee'], $l['origine'], $l['rubrique_code'], $l['n'], $l['montant']),
            $ambigus,
        )).'.');

        $this->addSql('ALTER TABLE sof_ligne_flechee ADD sens VARCHAR(8) DEFAULT NULL');
        $this->addSql("UPDATE sof_ligne_flechee SET sens = CASE WHEN source_table LIKE 'dep\\_auto\\_%' THEN 'DEPENSE' ELSE 'RECETTE' END");
        $this->addSql('ALTER TABLE sof_ligne_flechee ALTER sens DROP DEFAULT');
        $this->addSql('ALTER TABLE sof_ligne_flechee ALTER sens SET NOT NULL');

        $this->addSql('ALTER TABLE sof_montant_mensuel ADD sens VARCHAR(8) DEFAULT NULL');
        $this->addSql("UPDATE sof_montant_mensuel SET sens = CASE
            WHEN rubrique_code IN ($recettesSeules) OR (rubrique_code IN ($partages) AND origine = 'N1') THEN 'RECETTE' ELSE 'DEPENSE' END");
        $this->addSql('ALTER TABLE sof_montant_mensuel ALTER sens DROP DEFAULT');
        $this->addSql('ALTER TABLE sof_montant_mensuel ALTER sens SET NOT NULL');
        $this->retirerUnicite();
        $this->addSql('CREATE UNIQUE INDEX uniq_sof_montant_mensuel ON sof_montant_mensuel (exercice_annee, sens, rubrique_code, mois, origine)');

        // Codes partagés : les montants mélangés sont refaits, un par sens.
        $this->addSql("DELETE FROM sof_montant_mensuel WHERE rubrique_code IN ($partages) AND origine IN ('AUTO', 'AJUSTEMENT')");
        $this->addSql("INSERT INTO sof_montant_mensuel (exercice_annee, sens, rubrique_code, mois, origine, montant)
            SELECT p.exercice_annee, l.sens, l.rubrique_code, l.mois, 'AUTO', sum(l.montant)
            FROM sof_ligne_flechee l JOIN sof_periode p ON p.id = l.periode_id
            WHERE l.rubrique_code IN ($partages) AND l.mois BETWEEN 1 AND 12 GROUP BY 1, 2, 3, 4");
        $this->addSql("INSERT INTO sof_montant_mensuel (exercice_annee, sens, rubrique_code, mois, origine, montant)
            SELECT p.exercice_annee, o.nature, o.code_srot, p.mois, 'AJUSTEMENT', sum(o.montant)
            FROM sof_operation_ajustement o JOIN sof_periode p ON p.id = o.periode_id
            WHERE o.code_srot IN ($partages) GROUP BY 1, 2, 3, 4 HAVING sum(o.montant) <> 0");
    }

    public function down(Schema $schema): void
    {
        $this->abortIf((bool) $this->connection->fetchOne(
            'SELECT 1 FROM sof_montant_mensuel GROUP BY exercice_annee, rubrique_code, mois, origine HAVING count(*) > 1 LIMIT 1',
        ), 'Des codes ont des montants en recettes et en dépenses : ils se mélangeraient sans la colonne « sens ».');
        $this->retirerUnicite();
        $this->addSql('ALTER TABLE sof_montant_mensuel DROP sens');
        $this->addSql('CREATE UNIQUE INDEX uniq_sof_montant_mensuel ON sof_montant_mensuel (exercice_annee, rubrique_code, mois, origine)');
        $this->addSql('ALTER TABLE sof_ligne_flechee DROP sens');
    }

    /** Contrainte ou simple index, selon la façon dont la base a été créée. */
    private function retirerUnicite(): void
    {
        $this->addSql('ALTER TABLE sof_montant_mensuel DROP CONSTRAINT IF EXISTS uniq_sof_montant_mensuel');
        $this->addSql('DROP INDEX IF EXISTS uniq_sof_montant_mensuel');
    }

    /**
     * Codes d'une nomenclature SROT.
     *
     * @return list<string>
     */
    private function codes(string $fichier): array
    {
        $flux = fopen(dirname(__DIR__).self::LISTES.$fichier, 'rb');
        $this->abortIf($flux === false, sprintf('Fichier %s introuvable.', $fichier));
        $entetes = array_map(static fn (?string $e): string => trim((string) $e, "\u{FEFF} "), (array) fgetcsv($flux, 0, ';', '"', '\\'));
        $colonne = array_search('code', $entetes, true);
        $this->abortIf($colonne === false, sprintf('Colonne « code » absente de %s.', $fichier));
        $codes = [];
        while (($valeurs = fgetcsv($flux, 0, ';', '"', '\\')) !== false) {
            $code = trim((string) ($valeurs[$colonne] ?? ''));
            if ($code !== '') {
                $codes[] = $code;
            }
        }
        fclose($flux);

        return array_values(array_unique($codes));
    }

    /**
     * @param array<int, string> $codes
     */
    private function liste(array $codes): string
    {
        return implode(', ', array_map($this->connection->quote(...), array_values($codes)));
    }
}
