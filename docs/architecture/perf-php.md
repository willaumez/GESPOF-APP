# Configuration PHP pour les performances

Ce document s'adresse à toute personne qui installe GESPOF, en poste de développement ou sur un serveur. Il dit quoi régler dans PHP et comment le vérifier.

## 1. Constat sur le poste de développement (7 décembre 2026)

| Élément | Valeur relevée | Commentaire |
|---|---|---|
| Binaire actif | PHP 8.5.7 ZTS (`C:\php`), version imposée par `gespof-app-backend/.php-version` | Le code doit rester compatible PHP 8.3 (`config.platform.php = 8.3.0`), qui est la version cible UAT. |
| `php.ini` chargé | `C:\php\php.ini` | |
| `PHP_INI_SCAN_DIR` | `…\scoop\apps\php83\current\cli;…\conf.d` | ⚠ PHP 8.5 charge aussi les `.ini` de l'installation **8.3**. Une extension compilée pour 8.3 qui y est déclarée ne se chargera pas, ou produira des avertissements. À vider, ou à faire pointer vers un dossier propre à 8.5. |
| OPcache | activé, 128 Mo, `max_accelerated_files=10000`, `validate_timestamps=1`, `revalidate_freq=2`, JIT désactivé | Le projet compte environ 9 900 fichiers PHP (7 375 dans `vendor/`, 639 dans `src/`, environ 1 900 dans le cache Symfony). La limite est juste ; voir les réglages ci-dessous. |
| `realpath_cache_size` | 4096K (TTL 120 s) | OK. |
| APCu | **absent** | Facultatif en dev (voir § 4). |
| Xdebug | **absent** | Bien : Xdebug multiplie les temps de réponse par 2 à 5. |
| `gd` | **non activé** (`C:\php\ext\php_gd.dll` existe) | `phpoffice/phpspreadsheet` le déclare comme prérequis : `composer require` échoue sans `--ignore-platform-req=ext-gd`. Activer `extension=gd`. |
| `memory_limit` (CLI) | 128M | Les commandes et workers SOF montent eux-mêmes à 2 Go (`ini_set`) ; PHPUnit est réglé à 1 Go dans `phpunit.dist.xml`. |

## 2. Réglages recommandés en développement

À placer dans `C:\php\php.ini`. Le serveur Symfony CLI utilise le `php-cgi` du même dossier.

```ini
; --- OPcache (dev) : recompile un fichier modifié au plus tard après 2 s
opcache.enable=1
opcache.enable_cli=0
opcache.memory_consumption=256
opcache.interned_strings_buffer=16
opcache.max_accelerated_files=20000
opcache.validate_timestamps=1
opcache.revalidate_freq=2

; --- Résolution des chemins (Composer + Symfony font beaucoup de stat())
realpath_cache_size=4096K
realpath_cache_ttl=600

; --- Extensions
extension=gd
; extension=apcu        ; si la DLL php_apcu.dll correspondant à PHP 8.5 ZTS x64 est installée

; --- Débogage : désactivé par défaut
; xdebug.mode=off       ; à passer à "debug" uniquement le temps d'une session de débogage
```

Vérification, en PowerShell :

```powershell
php --ini
php -r "foreach (['opcache.enable','opcache.memory_consumption','opcache.max_accelerated_files','realpath_cache_size','realpath_cache_ttl'] as $k) { echo $k.'='.ini_get($k).PHP_EOL; }"
php -m | Select-String -Pattern 'apcu|gd|opcache|xdebug'
# Côté serveur web (php-cgi), après redémarrage : symfony server:stop ; symfony server:start -d
```

## 3. Réglages recommandés en production (FPM ou FrankenPHP, Linux)

```ini
opcache.enable=1
opcache.memory_consumption=256
opcache.interned_strings_buffer=32
opcache.max_accelerated_files=50000
opcache.validate_timestamps=0          ; ne revérifie jamais les fichiers : vider OPcache à chaque déploiement
opcache.preload=/chemin/gespof-app-backend/config/preload.php
opcache.preload_user=www-data          ; utilisateur du pool FPM
realpath_cache_size=4096K
realpath_cache_ttl=600
xdebug.mode=off                        ; idéalement, Xdebug non installé
```

Points d'attention :

- **`validate_timestamps=0`** : après chaque déploiement, il faut recharger PHP-FPM (`systemctl reload php8.3-fpm`), sinon l'ancien code reste en mémoire.
- **Préchargement** : `config/preload.php` charge `var/cache/prod/App_KernelProdContainer.preload.php`, généré par `cache:warmup`. L'ordre de déploiement est donc : `composer install`, puis `cache:warmup`, puis rechargement de FPM.
- **Autoloader** : `composer install --no-dev --optimize-autoloader --classmap-authoritative`. Avec `--classmap-authoritative`, Composer ne cherche plus les classes absentes de la classmap : toute classe ajoutée sans relancer Composer est introuvable.
- **APCu** : utile en prod comme cache local très rapide (référentiels, sessions). Attention : il est **propre à chaque pool FPM** et n'est pas partagé avec le worker Messenger (CLI). Une invalidation faite par le worker n'atteint donc pas FPM. Pour un cache invalidé depuis plusieurs processus (comme `sessions.cache`), garder le système de fichiers ou passer à Redis.

## 4. Caches applicatifs Symfony

| Pool | Adaptateur | Usage |
|---|---|---|
| `cache.app` | système de fichiers (`var/cache/<env>/pools`) | défaut |
| `sessions.cache` | système de fichiers + tags | état « session JWT ouverte » (30 s, `GESPOF_SESSION_CACHE_TTL`), invalidé par utilisateur |
| `sof.oracle.cache` | système de fichiers + tags (`var/sof-cache`, adaptateur `sof.cache.adapter.persistant`) | lectures Oracle SOF : fraîcheur 30 min (`SOF_SYNC_FRESHNESS`), conservées 2 cycles, verrou par clé ; survit à `cache:clear`, purgé par `cache:pool:prune` |
| `sof.prechargement.etat` | système de fichiers (`var/sof-cache`) | état du préchargement SOF |
| ORM (prod) | `cache.system` / `cache.app` | cache des requêtes et des résultats Doctrine (`doctrine.yaml`, `when@prod`) |

Pour passer un pool sur APCu ou Redis, il suffit de changer son `adapter` dans `config/packages/cache.yaml`. Le code dépend uniquement des interfaces `CacheInterface` et `TagAwareCacheInterface`.

## 5. Coûts fixes par requête API

| Avant | Après (phase 1) |
|---|---|
| **7** `SELECT utilisateur` à chaque requête, même non authentifiée (mesuré au profiler, voir `mesures-perf.md`) | **0** (mesuré) : commande `app:comptes-defaut:assurer`, lancée une seule fois |
| 1 `SELECT session_connexion` (vérification du `sid` JWT) | 0 tant que le cache est valide (1 lecture par session toutes les 30 s) |
| 1 `SELECT utilisateur` (fournisseur JWT) | 1 (conservé : garantit la prise en compte immédiate d'une désactivation) |
| Écriture de chaque requête SQL dans `var/log/dev.log` (dev) | supprimée (canal `doctrine` exclu, requêtes visibles dans le profiler) |

Les mesures détaillées par page sont dans `docs/architecture/mesures-perf.md` (phase 4).
