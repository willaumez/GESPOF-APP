<?php

declare(strict_types=1);

namespace App\Shared\Config;

/**
 * Point d'accès unique aux paramètres/variables d'environnement de l'application.
 * Aucun module ne doit lire %env(...)%, $_ENV ou getenv() directement : il passe
 * par ce service (les valeurs sont résolues et injectées par le container).
 */
final class AppConfig
{
    public function __construct(
        private readonly string $kernelProjectDir,
        private readonly string $appEnv,
        private readonly string $defaultUri,
        private readonly string $corsAllowOriginPattern,
        private readonly string $comptesDefautMotDePasse = '',
        private readonly bool $comptesDefautEnProd = false,
        private readonly int $sessionCacheTtl = 30,
        private readonly int $oracleFraicheurMinutes = 30,
        private readonly int $prechargementIntervalleMinutes = 30,
        private readonly bool $prechargementActif = true,
        private readonly int $prechargementPlagesMax = 2,
        private readonly int $prechargementFenetreMinutes = 60,
        private readonly string $oracleDatabaseUrl = '',
        private readonly bool $compatExcel = true,
    ) {
    }

    /**
     * Âge maximal (secondes) d'une lecture Oracle réutilisable sans relire Oracle
     * (SOF_SYNC_FRESHNESS, en minutes). Au-delà, la lecture est refaite.
     */
    public function oracleFraicheurSecondes(): int
    {
        return max(1, $this->oracleFraicheurMinutes) * 60;
    }

    /** Intervalle (secondes) entre deux cycles de préchargement SOF (SOF_SYNC_INTERVAL, en minutes). */
    public function prechargementIntervalleSecondes(): int
    {
        return max(1, $this->prechargementIntervalleMinutes) * 60;
    }

    /**
     * Durée de conservation (secondes) d'une lecture Oracle dans le cache : deux cycles, pour
     * que l'ancienne valeur reste disponible si la relecture échoue (stale-while-error).
     */
    public function oracleCacheConservationSecondes(): int
    {
        return 2 * max($this->oracleFraicheurSecondes(), $this->prechargementIntervalleSecondes());
    }

    /** Préchargement SOF en arrière-plan activé (SOF_PRECHARGEMENT_ACTIF). */
    public function prechargementActif(): bool
    {
        return $this->prechargementActif;
    }

    /** Nombre maximal de plages de dates rafraîchies par cycle (SOF_PRECHARGEMENT_PLAGES_MAX). */
    public function prechargementPlagesMax(): int
    {
        return max(1, $this->prechargementPlagesMax);
    }

    /** Une plage est « active » si un utilisateur l'a consultée depuis moins de N minutes (SOF_PRECHARGEMENT_FENETRE_MINUTES). */
    public function prechargementFenetreSecondes(): int
    {
        return max(1, $this->prechargementFenetreMinutes) * 60;
    }

    /**
     * Hôte et port Oracle tirés d'ORACLE_DATABASE_URL (sonde TCP avant une extraction),
     * ou null si l'URL est absente ou illisible.
     *
     * @return array{hote: string, port: int}|null
     */
    public function oracleHotePort(): ?array
    {
        if ($this->oracleDatabaseUrl === '' || !preg_match('#@([^:/?]+):(\d+)#', $this->oracleDatabaseUrl, $m)) {
            return null;
        }

        return ['hote' => $m[1], 'port' => (int) $m[2]];
    }

    /**
     * Variante des règles de fléchage quand le paramètre « compat_excel » n'est pas publié en base
     * à la date traitée (SOF_COMPAT_EXCEL, vrai par défaut : reproduire le classeur Excel).
     */
    public function compatExcelParDefaut(): bool
    {
        return $this->compatExcel;
    }

    /** Mot de passe initial des comptes par défaut (GESPOF_COMPTES_DEFAUT_MOT_DE_PASSE) ; vide = non configuré. */
    public function comptesDefautMotDePasse(): string
    {
        return $this->comptesDefautMotDePasse;
    }

    /** Autorise explicitement la création des comptes par défaut en prod (GESPOF_COMPTES_DEFAUT_EN_PROD). */
    public function comptesDefautAutorisesEnProd(): bool
    {
        return $this->comptesDefautEnProd;
    }

    /**
     * Durée (secondes) pendant laquelle « la session JWT est ouverte » est mise en cache
     * (GESPOF_SESSION_CACHE_TTL). 0 = pas de cache.
     */
    public function sessionCacheTtl(): int
    {
        return max(0, $this->sessionCacheTtl);
    }

    public function projectDir(): string
    {
        return $this->kernelProjectDir;
    }

    public function environnement(): string
    {
        return $this->appEnv;
    }

    public function defaultUri(): string
    {
        return $this->defaultUri;
    }

    public function corsAllowOriginPattern(): string
    {
        return $this->corsAllowOriginPattern;
    }

    public function ficheDepensesDir(): string
    {
        return $this->kernelProjectDir.'/public/fiche_depences';
    }

    public function modelFichierDir(): string
    {
        return $this->kernelProjectDir.'/src/Shared/ModelFichier';
    }

    /** Modèles Excel/PDF publics (exports listes, historiques, etc.). */
    public function modelFichiersPublicDir(): string
    {
        return $this->kernelProjectDir.'/public/model_fichiers';
    }

    public function modeleListeFichesDepotXlsxPath(): string
    {
        return $this->modelFichiersPublicDir().\DIRECTORY_SEPARATOR.'Model-Liste-fiches-depot.xlsx';
    }

    public function modeleListeFichesDepotPdfPath(): string
    {
        return $this->modelFichiersPublicDir().\DIRECTORY_SEPARATOR.'Model-Liste-fiches-depot.pdf';
    }

    public function modeleHistoriqueXlsxPath(): string
    {
        return $this->modelFichiersPublicDir().\DIRECTORY_SEPARATOR.'Model-Historique.xlsx';
    }

    public function modeleHistoriquePdfPath(): string
    {
        return $this->modelFichiersPublicDir().\DIRECTORY_SEPARATOR.'Model-Historique.pdf';
    }

    public function modeleFicheDepotPath(): string
    {
        return $this->modelFichierDir().\DIRECTORY_SEPARATOR.'FICHE_DE_DEPOT_MODELE_CORRIGE.xlsx';
    }

    /** Dossier des maquettes Excel du Service de Prévision. */
    public function maquettesSpDir(): string
    {
        return $this->kernelProjectDir.'/src/Module/ServicePrevision/Maquettes';
    }

    public function modeleFicheBleuePath(): string
    {
        return $this->maquettesSpDir().\DIRECTORY_SEPARATOR.'Maquette-Fiche-Bleue.xlsx';
    }

    public function modeleFicheExecutionPath(): string
    {
        return $this->maquettesSpDir().\DIRECTORY_SEPARATOR.'Maquette-Fiche-Execution.xlsx';
    }

    /** Copie SP du modèle fiche de dépôt (alignée sur le modèle SR). */
    public function modeleFicheDepotSpPath(): string
    {
        return $this->maquettesSpDir().\DIRECTORY_SEPARATOR.'Maquette-Fiche-Depot.xlsx';
    }
}
