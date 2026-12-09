<?php

declare(strict_types=1);

namespace App\Module\ServiceOperationsFinancieres\Referentiels\Parametrable\Support;

/**
 * Première date d'effet des tables de fléchage : 1er janvier du plus ancien exercice en base
 * (et non plus 2025-01-01), pour que les règles s'appliquent à tous les exercices présents.
 * Utilisé par la reprise des CSV et par la migration Version20261209100000 (données seulement).
 */
final class RecalageDateEffetFlechage
{
    /** Date d'effet de la reprise historique, rétablie par la migration inverse. */
    public const DATE_REPRISE_HISTORIQUE = '2025-01-01';

    /**
     * Première version publiée de chaque table de décision, ramenée au 1er janvier du plus ancien
     * exercice si elle prend effet après. Idempotent : sans effet au second passage.
     */
    public const SQL_RECALER = <<<'SQL'
        WITH cible AS (
            SELECT make_date(MIN(annee), 1, 1) AS d FROM sof_exercice
        ), premieres AS (
            SELECT DISTINCT ON (v.referentiel_id) v.id, v.date_effet
            FROM sof_referentiel_version v
            JOIN sof_referentiel r ON r.id = v.referentiel_id
            WHERE r.nature = 'TABLE_DECISION' AND v.statut = 'PUBLIEE'
            ORDER BY v.referentiel_id, v.date_effet, v.numero
        )
        UPDATE sof_referentiel_version v
        SET date_effet = cible.d
        FROM premieres, cible
        WHERE v.id = premieres.id
          AND cible.d IS NOT NULL
          AND premieres.date_effet > cible.d
        SQL;

    /**
     * Inverse : une première version antérieure à la reprise historique y revient.
     */
    public const SQL_RETABLIR = <<<'SQL'
        WITH premieres AS (
            SELECT DISTINCT ON (v.referentiel_id) v.id, v.date_effet
            FROM sof_referentiel_version v
            JOIN sof_referentiel r ON r.id = v.referentiel_id
            WHERE r.nature = 'TABLE_DECISION' AND v.statut = 'PUBLIEE'
            ORDER BY v.referentiel_id, v.date_effet, v.numero
        )
        UPDATE sof_referentiel_version v
        SET date_effet = DATE '2025-01-01'
        FROM premieres
        WHERE v.id = premieres.id
          AND premieres.date_effet < DATE '2025-01-01'
        SQL;

    /** Date d'effet d'une première version reprise : 1er janvier du plus ancien exercice. */
    public static function dateEffetInitiale(?int $plusAncienExercice): \DateTimeImmutable
    {
        return $plusAncienExercice !== null
            ? new \DateTimeImmutable(sprintf('%04d-01-01', $plusAncienExercice))
            : new \DateTimeImmutable(self::DATE_REPRISE_HISTORIQUE);
    }
}
