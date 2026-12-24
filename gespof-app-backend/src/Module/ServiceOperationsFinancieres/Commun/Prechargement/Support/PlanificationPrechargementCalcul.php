<?php

declare(strict_types=1);

namespace App\Module\ServiceOperationsFinancieres\Commun\Prechargement\Support;

/**
 * Règles du préchargement SOF (pur, sans dépendance ; testé par PlanificationPrechargementCalculTest).
 * Toutes les dates sont des timestamps Unix.
 */
final class PlanificationPrechargementCalcul
{
    /**
     * Métiers qui ont accès à SOF (security.yaml, role_hierarchy vers ROLE_AGENT_SOF) : seules
     * leurs sessions entretiennent le préchargement.
     */
    public const ROLES_SOF = ['ADMINISTRATEUR', 'AGENT_SOF', 'CHEF_SOF', 'DIRECTEUR_DOMF'];

    /** Une unité « en file » depuis plus longtemps a perdu son worker : elle peut repartir. */
    public const DELAI_FILE_MAX_SECONDES = 7200;

    /**
     * Marge : un cycle relance une unité synchronisée il y a « presque » un intervalle
     * (sa synchronisation précédente a fini quelques minutes après le début du cycle).
     */
    public const MARGE_SECONDES = 300;

    /** Délai avant de reprendre un chargement sauté ou en erreur (au changement de plage, au cycle suivant). */
    public const DELAI_REPRISE_SECONDES = 60;

    /** Une plage n'est notée qu'une fois par minute et par plage (requêtes de l'API). */
    public const NOTE_PLAGE_SECONDES = 60;

    /**
     * Plages consultées depuis moins de $fenetre secondes, les plus récentes d'abord, $max au plus.
     *
     * @param array<string, array{debut: string, fin: string, vue_le: int, precharge_le?: int|null}> $registre
     *
     * @return list<array{debut: string, fin: string}>
     */
    public static function plagesActives(array $registre, int $maintenant, int $fenetre, int $max): array
    {
        $actives = array_filter(
            $registre,
            static fn (array $p): bool => $maintenant - (int) $p['vue_le'] < $fenetre,
        );
        uasort($actives, static fn (array $a, array $b): int => (int) $b['vue_le'] <=> (int) $a['vue_le']);

        return array_values(array_map(
            static fn (array $p): array => ['debut' => (string) $p['debut'], 'fin' => (string) $p['fin']],
            \array_slice($actives, 0, max(1, $max), true),
        ));
    }

    /**
     * Une page (ou une lecture) est à envoyer si elle n'est pas déjà en file. Le cycle automatique
     * (toutes les 30 min) relance tout, même ce qui vient d'être chargé. Les autres déclencheurs
     * (connexion, plage choisie) ne renvoient que ce qui date d'au moins un intervalle (moins la
     * marge), ou n'a rien chargé (sauté, en erreur).
     *
     * @param array{en_file_depuis?: int|null, derniere?: array{le?: int, statut?: string}|null}|null $unite
     */
    public static function aSynchroniser(?array $unite, int $maintenant, int $intervalle, bool $cycleAutomatique = false): bool
    {
        $enFile = $unite['en_file_depuis'] ?? null;
        if ($enFile !== null && $maintenant - (int) $enFile < self::DELAI_FILE_MAX_SECONDES) {
            return false;
        }
        if ($cycleAutomatique) {
            return true;
        }
        $derniere = $unite['derniere']['le'] ?? null;

        $rienCharge = \in_array($unite['derniere']['statut'] ?? null, ['saute', 'erreur'], true);

        return $derniere === null
            || $maintenant - (int) $derniere >= ($rienCharge ? self::DELAI_REPRISE_SECONDES : max(60, $intervalle - self::MARGE_SECONDES));
    }

    /**
     * Chaîne de cycles en vie : un cycle différé est attendu avant « jusqua ».
     *
     * @param array{statut?: string, jusqua?: int|null} $chaine
     */
    public static function chaineVivante(array $chaine, int $maintenant): bool
    {
        return ($chaine['statut'] ?? null) === 'active'
            && ($chaine['jusqua'] ?? null) !== null
            && (int) $chaine['jusqua'] > $maintenant;
    }

    /**
     * Plage choisie dans la topbar à précharger tout de suite (jamais préchargée, ou pas depuis
     * un intervalle). Quand l'utilisateur vient d'y revenir, un cycle repart aussi : il ne renvoie
     * que ce qui manque ou a échoué, les données récentes sont gardées.
     *
     * @param array{precharge_le?: int|null}|null $entree
     */
    public static function plageAPrecharger(?array $entree, int $maintenant, int $intervalle, bool $changement = false): bool
    {
        $le = $entree['precharge_le'] ?? null;

        return $le === null || $maintenant - (int) $le >= ($changement ? self::DELAI_REPRISE_SECONDES : $intervalle);
    }

    /** Du 1er au dernier jour d'un même mois (AAAA-MM-JJ). */
    public static function estMoisEntier(string $debut, string $fin): bool
    {
        return str_ends_with($debut, '-01') && $fin === (new \DateTimeImmutable($debut))->format('Y-m-t');
    }

    /** Clé d'une plage dans le registre. */
    public static function clePlage(string $debut, string $fin): string
    {
        return $debut.'_'.$fin;
    }
}
