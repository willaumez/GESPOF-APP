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
    ) {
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
