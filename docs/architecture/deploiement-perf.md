# Déploiement en production : performances et exploitation

Statut : **document de préparation**. Rien n'est déployé, et aucune infrastructure n'est choisie.

Ce document décrit ce que la production doit respecter pour garder les gains mesurés en développement (voir `mesures-perf.md`). Il donne aussi les options à trancher. Les réglages PHP détaillés sont dans `perf-php.md` ; les règles du code (URL, schéma, rangement) sont dans `CLAUDE.md`.

## 0. À trancher au moment du déploiement

| Décision | Options | Ce qui en dépend |
|---|---|---|
| Système du serveur | Linux ou Windows Server | serveur PHP (§ 3), supervision des workers (§ 4) |
| Nombre de serveurs | un seul serveur (web + workers) ou plusieurs | Redis devient **obligatoire** dès que le web et les workers ne partagent plus le même disque (§ 4.3) |
| Redis disponible | oui / non | pools de cache partagés (sessions, traitements différés, cache Oracle) |
| Front et API | même domaine (`/api` derrière le même serveur web) ou deux domaines | CORS et requêtes préalables `OPTIONS` (§ 5.3) |
| Base PostgreSQL | sur le serveur applicatif ou séparée | `max_connections`, PgBouncer (§ 6.3) |

## 1. Vue d'ensemble

```text
Navigateur ── HTTPS, HTTP/2, gzip/brotli ──► Serveur web ─┬─ /assets/*, index.html : fichiers du build Vite
                                                           └─ /api/* ──► PHP (FPM, php-cgi ou FrankenPHP)
                                                                           │  max 30 s par requête de lecture
Workers Messenger (2 ou plus, supervisés) ◄── file PostgreSQL ────────────┘
   │  traitements longs : actualisation des pages, productions RAP / exécution / résumé,
   │  imports et lectures Oracle différés (jusqu'à 30 min)
   ├──► PostgreSQL 16 (données, files Messenger, verrous advisory)
   └──► Oracle sgp (lecture seule, oci8)
```

## 2. Back : version, configuration, mise en ligne

### 2.1 Variables d'environnement de production

À fournir par l'environnement du serveur, jamais par un fichier versionné. La liste complète est dans `gespof-app-backend/.env.local.example`.

| Variable | Valeur en prod |
|---|---|
| `APP_ENV` / `APP_DEBUG` | `prod` / `0` |
| `APP_SECRET` | une valeur propre à la prod (celle de `.env` est une valeur de dev versionnée) |
| `DATABASE_URL`, `ORACLE_DATABASE_URL`, `LOCK_DSN` | accès PostgreSQL et Oracle de prod |
| `MESSENGER_TRANSPORT_DSN` | `doctrine://default?auto_setup=0` (tables créées au déploiement, voir § 2.3) |
| `JWT_PASSPHRASE` | phrase de la paire de clés de prod. `config/jwt/private.pem` n'est pas versionnée, mais `public.pem` l'est et c'est la clé de dev. Générer la paire de prod sur le serveur (`php bin/console lexik:jwt:generate-keypair --overwrite`) et la conserver hors des dossiers de version (§ 2.3). |
| `CORS_ALLOW_ORIGIN` | origine exacte du front si elle diffère de celle de l'API (§ 5.3) |
| `SYMFONY_TRUSTED_PROXIES` (+ `SYMFONY_TRUSTED_HEADERS` si besoin) | adresse du proxy ou répartiteur. Sans elle, l'audit des connexions et des actions enregistre l'IP du proxy au lieu de celle de l'utilisateur. |
| `GESPOF_SESSION_CACHE_TTL` | `30` (délai maximal de prise en compte d'une session évincée) |
| `SOF_EXEC_AGREG` | `0`, sauf décision métier |
| `GESPOF_COMPTES_DEFAUT_*` | **non définies** en prod. La commande `app:comptes-defaut:assurer` y refuse de tourner, sauf `GESPOF_COMPTES_DEFAUT_EN_PROD=1` pour une première installation. |

Avec `composer dump-env prod`, ces variables sont compilées dans `.env.local.php`. Symfony ne relit plus alors les fichiers `.env` à chaque requête.

### 2.2 PHP

- Extensions : `pdo_pgsql`, `intl`, `mbstring`, `zip`, `gd`, `opcache`, `oci8` (avec Oracle Instant Client) ; `apcu` est facultatif.
- OPcache, préchargement et `realpath_cache` : réglages de `perf-php.md` § 3 (`validate_timestamps=0`, `opcache.preload=config/preload.php`).
- `max_execution_time = 30` pour les requêtes web. C'est la limite de référence : une lecture qui la dépasse doit passer en traitement différé, comme les lectures Oracle traitées en phases 4 et 6.
- Mémoire :
  - une lecture SOF mesurée au profiler atteint un pic de 8 à 18 Mo de mémoire PHP, et `memory_limit = 256M` convient aux requêtes web courantes ;
  - les lectures Oracle (`Commun/Oracle/OracleLectureDirecteService`) et les commandes montent elles-mêmes à 2 Go (`ini_set`), **y compris dans une requête web** (lecture Oracle directe) ;
  - un processus PHP web peut donc atteindre ponctuellement 2 Go : en tenir compte dans la marge du § 3.1. Côté workers, compter 2 Go **par worker occupé** (§ 4).
- Xdebug n'est pas installé en prod. Le Web Profiler et Twig ne sont chargés qu'en `dev` et `test`.

### 2.3 Séquence de mise en ligne

Les commandes sont identiques sous Linux et sous Windows Server (`php` dans le `PATH`).

```text
1. php bin/console messenger:stats                         # files vides de préférence (sof_long surtout)
2. composer install --no-dev --optimize-autoloader --classmap-authoritative
3. composer dump-env prod
4. php bin/console doctrine:migrations:migrate --no-interaction --allow-no-migration
5. php bin/console messenger:setup-transports              # tables des files, si auto_setup=0
6. php bin/console cache:clear                             # APP_ENV=prod : vide puis préchauffe var/cache/prod
7. recharger PHP (FPM, pool php-cgi ou FrankenPHP)         # vide OPcache : validate_timestamps=0
8. php bin/console messenger:stop-workers                  # les workers finissent leur message et repartent
9. vérifications après mise en ligne (§ 7)
```

L'ordre compte :
- **`cache:clear` après `composer install`** : le préchargement OPcache (`config/preload.php`) lit un fichier généré par le préchauffage du cache.
- **Recharger PHP** : sans cela, l'ancien code reste servi depuis OPcache.
- **`messenger:stop-workers`** : sans cela, les workers continuent avec l'ancien code. Un traitement en cours se termine sur l'ancien code avant le redémarrage.

**Dossiers à conserver d'une version à l'autre** (déploiement par dossiers de version et lien symbolique) :
- `var/sof-cache/` : pools `sof.oracle.cache` (lectures Oracle) et `sof.prechargement.etat`, qui survivent à `cache:clear` ;
- `var/log/` ;
- `config/jwt/`.

`var/cache/` reste propre à chaque version.

## 3. Choix du serveur PHP

| | Nginx + PHP-FPM (Linux) | FrankenPHP en mode worker (Linux, Docker) | Windows Server : IIS FastCGI, ou Caddy/Nginx + plusieurs `php-cgi` |
|---|---|---|---|
| Principe | un processus par requête en cours, noyau Symfony démarré à chaque requête | noyau Symfony démarré une fois, gardé en mémoire entre les requêtes | comme FPM, avec des processus `php-cgi` (PHP-FPM n'existe pas sous Windows) |
| Coût fixe par requête | moyen (OPcache et préchargement le réduisent fortement) | le plus faible | moyen |
| Maturité, outillage | référence, très documenté | plus récent | IIS : connu des équipes Windows ; le couple Caddy + `php-cgi` est déjà utilisé en dev (`scripts/dev.ps1`, `Caddyfile.dev`) |
| Points d'attention | dimensionner `pm.max_children` (§ 3.1) | **état conservé entre requêtes** (voir ci-dessous) ; `oci8` absent du binaire statique, donc image Docker avec l'extension compilée ; fuites mémoire à borner (`max_requests`) | `PHP_FCGI_MAX_REQUESTS` (500 par défaut, le processus s'arrête puis est relancé) ; nombre de `php-cgi` fixe ; pas de pilotage dynamique comme `pm` |
| Recommandation | **choix par défaut sous Linux** | à envisager après un audit de l'état des services | si le serveur imposé est Windows |

**État conservé en mode worker.** Une quinzaine de classes SOF gardent un cache en mémoire dans leurs propriétés, par exemple :
- `Referentiels/Parametrable/Service/ReferentielLecteur` ;
- `Referentiels/Service/FlechageDeterministeService` ;
- `Imports/Format/FormatImportRegistry` ;
- `Commun/Oracle/ScriptPoolSof` ;
- `Recettes/Douanes/VueAnnuelleDouanesService`.

Avec FPM, ce cache disparaît à la fin de chaque requête. En mode worker, il survivrait d'une requête à l'autre : un référentiel modifié resterait servi dans son ancienne version, et cet état pourrait passer d'un utilisateur à l'autre. Passer en mode worker suppose donc d'auditer ces classes et de les rendre réinitialisables (`ResetInterface`), avec des tests.

### 3.1 Dimensionner PHP-FPM

```ini
pm = dynamic
pm.max_children = ...        ; voir le calcul ci-dessous
pm.start_servers = ...       ; ~25 % de max_children
pm.min_spare_servers = ...   ; ~10 %
pm.max_spare_servers = ...   ; ~35 %
pm.max_requests = 500        ; recycle un processus après 500 requêtes (borne les fuites mémoire)
request_terminate_timeout = 900s
pm.status_path = /fpm-status ; à protéger : file d'attente et processus actifs
```

**Calcul de `pm.max_children`**

```text
pm.max_children = (RAM du serveur − OS − PostgreSQL s'il est local − workers Messenger − marge)
                  / mémoire réelle (RSS) moyenne d'un processus FPM
```

- **Mesurer la RSS en charge** (`ps -ylC php-fpm --sort:rss`), et non le pic PHP du profiler. Elle inclut le binaire, les extensions et la part d'OPcache, et dépasse nettement les 8 à 18 Mo de pic PHP mesurés.
- **Workers** : compter jusqu'à 2 Go par worker qui exécute un traitement long. Prévoir aussi une marge pour les lectures Oracle directes, qui peuvent porter un processus web à 2 Go (§ 2.2).
- **Exemple, à remplacer par la mesure réelle** : avec 8 Go de RAM, 1 Go pour l'OS, 2 Go de PostgreSQL local, 2 workers à 2 Go et 0,5 Go de marge, il reste 0,5 Go. Il faudrait alors plus de RAM ou séparer les workers. Avec 16 Go et une RSS de 60 Mo, on obtient (16 − 1 − 2 − 4 − 0,5) Go / 60 Mo ≈ 145, à plafonner par PostgreSQL (§ 6.3).
- Chaque processus FPM peut tenir une connexion PostgreSQL. `pm.max_children` + workers + commandes doit rester sous `max_connections`.

### 3.2 Délais

Les lectures sont bornées à 30 s. Certaines **écritures synchrones** prolongent leur propre délai (`set_time_limit` de 180 à 600 s) : imports Excel, imports DC/IG, extractions de recettes. Le front attend lui-même jusqu'à 600 s ces opérations (`TIMEOUT_ORACLE`).

Tant qu'elles ne sont pas passées en traitement différé, les délais côté serveur web et PHP doivent les couvrir : `fastcgi_read_timeout 900s` (Nginx), `request_terminate_timeout = 900s` (FPM), `read_timeout 900s` (Caddy, déjà le cas dans `Caddyfile.dev`).

## 4. Workers Messenger

### 4.1 Transports

| Transport | Contenu | Réglages |
|---|---|---|
| `async` | messages courts | 2 nouvelles tentatives (2 s, puis 4 s) |
| `sof_long` | actualisation des pages, productions RAP brut et final, exécution des dépenses, résumé | aucune nouvelle tentative ; relivré seulement après 2 h sans accusé (`redeliver_timeout`) |
| `sof_page_active` | traitements différés : extractions et imports Oracle attendus par la page ouverte. Un worker réservé, et les workers `sof_long` en renfort | comme `sof_long` |
| `sof_prechargement` | préchargement SOF : cycles différés (toutes les `SOF_SYNC_INTERVAL` minutes, tant qu'un utilisateur SOF est connecté), synchronisations Oracle → PostgreSQL par page, lectures Oracle des pages à lecture directe ([cache-prechargement.md](cache-prechargement.md)) | aucune nouvelle tentative (le cycle suivant reprend) ; `redeliver_timeout` 2 h |
| `sof_prechargement_prioritaire` | même travail, pour la plage qu'un utilisateur vient de choisir ; à lire **avant** `sof_prechargement`, par les mêmes workers | comme `sof_prechargement` |
| `failed` | messages en échec | à consulter (`messenger:failed:show`) |

### 4.2 Processus

Au moins **deux processus** sur `sof_long`, pour qu'un traitement de plusieurs minutes ne bloque pas les autres. En dev, un seul suffit (`.symfony.local.yaml`, `scripts/dev.ps1`).

```text
php bin/console messenger:consume async sof_page_active sof_long --time-limit=3600 --memory-limit=256M
php bin/console messenger:consume sof_page_active sof_long       --time-limit=3600 --memory-limit=256M
php bin/console messenger:consume sof_page_active                --time-limit=3600 --memory-limit=256M   # réservé à la page ouverte
php bin/console messenger:consume sof_prechargement_prioritaire sof_prechargement --time-limit=3600 --memory-limit=256M   # ×2
```

Au moins **deux processus** sur `sof_prechargement` : ils synchronisent les pages en parallèle, et leur nombre règle la charge envoyée à Oracle (§ 7 de [cache-prechargement.md](cache-prechargement.md)). Sans eux, les cycles attendent dans la file ; rien n'est perdu.

`--time-limit` et `--memory-limit` arrêtent le worker **entre deux messages**. Le superviseur le relance aussitôt, ce qui renouvelle régulièrement la mémoire et les connexions.

**Paralléliser les extractions** : c'est le nombre de processus lisant la même file qui décide (« competing consumers »). PostgreSQL donne chaque message à un seul worker (`FOR UPDATE SKIP LOCKED`), et un verrou par lecture évite d'interroger Oracle deux fois pour la même chose. Avec systemd : une unité modèle `gespof-prechargement@.service`, démarrée en `@1`, `@2`, `@3` ; avec Supervisor : `numprocs=3`. Augmenter par paliers, avec l'accord de l'administrateur Oracle : chaque worker ouvre une session.

**Mémoire** : les traitements lourds relèvent eux-mêmes `memory_limit` à 2 Go. Prévoir la mémoire du serveur en conséquence.

**Supervision**
- **Linux (systemd)** : un service par worker, avec `Restart=always`, `RestartSec=5`, `User=` l'utilisateur du pool web (droits partagés sur `var/`) et `WorkingDirectory=` le dossier du back.
- **Windows Server (NSSM)** : `nssm install gespof-worker-1 php.exe "bin\console messenger:consume async sof_page_active sof_long --time-limit=3600 --memory-limit=256M"`, avec redémarrage automatique (`AppExit Default Restart`). Le dossier de travail est celui du back.
- **Docker** : un service par worker, `restart: unless-stopped`, même image que l'API.

Sans worker, un traitement reste « en file d'attente » puis échoue avec un message explicite dans le front. Surveiller `php bin/console messenger:stats` et la file `failed`.

### 4.3 État partagé entre le web et les workers

Ces pools de cache sont sur **disque** : le web et les workers doivent donc utiliser le **même dossier `var/`**, avec les droits pour les deux utilisateurs.

| Pool | Rôle |
|---|---|
| `sessions.cache` | session JWT active, invalidée à la connexion et à la déconnexion |
| `sof.traitements_differes.cache` | état et réponse des traitements différés, écrits par le worker et lus par le web |
| `sof.oracle.cache` (`var/sof-cache/`) | lectures Oracle en cache (jetables : la copie persistante est dans PostgreSQL) |
| `sof.prechargement.etat` (`var/sof-cache/`) | état du préchargement SOF |

Avec plusieurs serveurs web, ou des workers sur une autre machine, ces pools doivent passer sur **Redis** (une ligne `adapter` par pool dans `config/packages/cache.yaml`). APCu ne convient pas : il est propre à chaque processus et n'est pas partagé avec les workers (voir `perf-php.md`).

Les verrous anti-doublon (`sof.lock.factory`) sont des verrous advisory PostgreSQL : ils fonctionnent déjà sur plusieurs machines.

## 5. Serveur web et front

### 5.1 Build du front

```text
npm ci
npm run build        # VITE_API_BASE_URL est figée au build : la fixer à l'URL publique de l'API
```

Le résultat est le dossier `dist/` : `index.html` et `assets/*` (noms avec empreinte de contenu).

### 5.2 En-têtes, compression, HTTP/2

| Ressource | `Cache-Control` | Pourquoi |
|---|---|---|
| `/assets/*` | `public, max-age=31536000, immutable` | le nom change à chaque build : aucune revalidation nécessaire |
| `index.html` (et toute route du front) | `no-cache` | doit pointer vers les assets du dernier build |
| `/api/*` | celui de Symfony (`no-cache, private`) | données par utilisateur |

- **Compression** : gzip, et brotli si le module est disponible, pour le JSON de l'API, le JS et le CSS. Mesuré en dev sur les réponses de l'API : 12,7 → 2,6 Ko, 17,0 → 1,6 Ko, 26,4 → 3,1 Ko. Les fichiers `.gz` ou `.br` des assets peuvent être générés au build et servis tels quels.
- **HTTP/2** (avec TLS) : une page SOF lance jusqu'à 6 appels en parallèle au montage, et le multiplexage évite les files d'attente du navigateur.
- **Routage du front** : toute URL inconnue renvoie `index.html` (application monopage).

Exemple Nginx (Linux, même domaine pour le front et l'API) :

```nginx
server {
    listen 443 ssl;
    http2 on;
    server_name gespof.exemple;                # à remplacer
    root /srv/gespof/front/dist;

    gzip on;
    gzip_min_length 1024;
    gzip_types application/json application/javascript text/css image/svg+xml;

    location /assets/ {
        add_header Cache-Control "public, max-age=31536000, immutable";
        try_files $uri =404;
    }

    location /api/ {
        root /srv/gespof/back/public;
        fastcgi_pass unix:/run/php/php-fpm-gespof.sock;
        include fastcgi_params;
        fastcgi_param SCRIPT_FILENAME $document_root/index.php;
        fastcgi_read_timeout 900s;             # § 3.2
    }

    location / {
        add_header Cache-Control "no-cache";
        try_files $uri /index.html;
    }
}
```

Sous Windows, `gespof-app-backend/Caddyfile.dev` sert de base. Il faut y ajouter `file_server` pour `dist/`, les en-têtes ci-dessus et le certificat TLS. Caddy compresse déjà (`encode zstd gzip`) et parle HTTP/2.

### 5.3 Même domaine ou deux domaines

- **Même domaine** (recommandé) : le front et `/api` sont servis par le même serveur web. Il n'y a ni CORS ni requête préalable.
- **Deux domaines** : chaque appel porte un en-tête `Authorization`, et le navigateur envoie donc d'abord une requête `OPTIONS`. Elle est mise en cache 1 h (`max_age: 3600`), mais **par URL** : les lectures avec paramètres (`?periode_id=…`) en déclenchent beaucoup. `CORS_ALLOW_ORIGIN` doit alors viser exactement l'origine du front.

## 6. PostgreSQL

### 6.1 Repérer les requêtes lentes

```ini
# postgresql.conf
shared_preload_libraries = 'pg_stat_statements'
pg_stat_statements.track = top
log_min_duration_statement = 500ms      # journalise toute requête de plus de 500 ms (à ajuster)
log_line_prefix = '%m [%p] %u@%d '
```

Créer l'extension dans un **schéma dédié**, pour ne rien ajouter au schéma de l'application (le diff Doctrine doit rester inchangé) :

```sql
CREATE SCHEMA supervision;
CREATE EXTENSION pg_stat_statements SCHEMA supervision;

-- 20 requêtes les plus coûteuses au total
SELECT round(total_exec_time) AS ms_total, calls, round(mean_exec_time, 1) AS ms_moyen, query
FROM supervision.pg_stat_statements
ORDER BY total_exec_time DESC
LIMIT 20;
```

En dev, aucune requête isolée ne dépassait 2,5 ms sur les pages mesurées (`mesures-perf.md`). Un index éventuel passe par une migration séparée, après validation.

### 6.2 Files Messenger

La table des messages (transport Doctrine) est écrite et vidée en continu : laisser l'autovacuum actif, et surveiller son volume et celui de la file `failed`.

### 6.3 Connexions

- `max_connections` ≥ `pm.max_children` + workers + commandes + marge.
- **PgBouncer**, s'il est utilisé, doit être en mode **session**. Le mode transaction casse les verrous advisory (`sof.lock.factory`), qui sont tenus pour la durée de la session.

## 7. Vérifications après mise en ligne

1. `GET /api/v1/auth/me` sans jeton renvoie un **401 JSON**. Cela prouve que l'API répond.
2. Connexion, puis ouverture d'une page SOF (tableau de bord) : pas d'erreur dans la console du navigateur, et les réponses sont compressées (en-tête `Content-Encoding`).
3. Bouton « Actualiser » d'une page SOF : la progression avance. Cela prouve que les workers consomment `sof_long`.
   Après une connexion SOF, `php bin/console sof:prechargement:etat` montre une chaîne « active » et des synchronisations terminées : les workers consomment `sof_prechargement`.
4. `php bin/console messenger:stats` : les files se vident ; `messenger:failed:show` est vide.
5. Un asset `/assets/…` renvoie `Cache-Control: public, max-age=31536000, immutable`, et `index.html` renvoie `no-cache`.
6. Journal d'audit : une connexion enregistre l'IP du poste, pas celle du proxy (`SYMFONY_TRUSTED_PROXIES`).
7. Dans les jours qui suivent : `pg_stat_statements` (§ 6.1), file d'attente FPM (`pm.status_path`) et journaux des workers.
