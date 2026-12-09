<?php

declare(strict_types=1);

namespace App\Module\ServiceOperationsFinancieres\Commun\Page\Support;

use App\Module\ServiceOperationsFinancieres\Enum\StatutPeriode;

/**
 * Règles de la synchronisation automatique Oracle → PostgreSQL d'une page (préchargement).
 * Pur : aucune dépendance, testé par SynchronisationAutomatiqueCalculTest.
 */
final class SynchronisationAutomatiqueCalcul
{
    /** Écarts trouvés : écriture métier et instantané de page, comme au clic sur Valider. */
    public const ENREGISTRER = 'enregistrer';

    /** Aucune donnée enregistrée pour la page : premier enregistrement (forcé, même sans écart). */
    public const CREER = 'creer';

    /** Aucun écart : rien à écrire, la page est seulement marquée « vérifiée ». */
    public const CONFIRMER = 'confirmer';

    /**
     * Seule une période ouverte est écrite automatiquement : en contrôle, validée ou publiée,
     * ses données ne changent que par une action humaine (Actualiser puis Valider).
     *
     * @return string|null motif du refus, ou null si la synchronisation est permise
     */
    public static function motifRefus(?StatutPeriode $statut): ?string
    {
        if ($statut === null) {
            return 'Aucune période SOF pour cette plage : pas d\'écriture automatique.';
        }
        if ($statut !== StatutPeriode::OUVERTE) {
            return sprintf('Période « %s » : pas d\'écriture automatique.', $statut->libelle());
        }

        return null;
    }

    /**
     * @param int|null $nbEcarts            écarts de la comparaison (null : résumé absent)
     * @param bool     $donneesEnregistrees un instantané de page OK existe déjà
     */
    public static function actionApresComparaison(?int $nbEcarts, bool $donneesEnregistrees): string
    {
        if (!$donneesEnregistrees) {
            return self::CREER;
        }

        return $nbEcarts === 0 ? self::CONFIRMER : self::ENREGISTRER;
    }
}
