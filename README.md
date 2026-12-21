# GESPOF

**Gestion des Prévisions et des Opérations Financières**

Application métier de la **Direction des Opérations Monétaires et Financières (DOMF)** pour piloter, depuis un portail unique et sécurisé, les prévisions de trésorerie, les opérations financières et les règlements.

---

## Présentation

GESPOF regroupe en une seule plateforme web les outils auparavant dispersés entre les services de la DOMF. Chaque agent accède, selon son rôle, à un **portail métier** dédié, avec une interface adaptée à son activité quotidienne.

L’application est organisée en deux parties :

| Dossier | Rôle | Stack |
|---------|------|--------|
| `gespof-app-frontend` | Interface utilisateur (portails, tableaux, fiches) | React, TypeScript, Vite |
| `gespof-app-backend` | API métier, persistance, exports Excel, sécurité JWT | PHP 8.3+, Symfony 7, Doctrine |

Quatre portails composent l’expérience :

- **SOF** — Service des Opérations Financières : saisies, règlements, compensation, extractions SROT.
- **SP** — Service de Prévision : journées de trésorerie, fiches (bleue, d’exécution, de dépôt), rapprochements, tableaux de bord.
- **SR** — Service Règlement (Pool SR) : génération et transmission des fiches de dépôt (Systac, Sigma, Numéraire) vers le SP.
- **Admin** — Administration système : utilisateurs, rôles et paramètres transverses.

---

## But du projet

GESPOF vise à :

1. **Centraliser** le suivi des opérations monétaires et financières de la DOMF.
2. **Sécuriser** les flux (authentification, droits d’accès par rôle, audit des actions et connexions).
3. **Fluidifier** la collaboration entre services — notamment le cycle fiche de dépôt (SR → SP), le rapprochement recettes/dépenses et la clôture des journées de trésorerie.
4. **Fiabiliser** la production des documents et indicateurs (exports Excel, historiques, audit journalier).

En résumé : offrir à la DOMF un outil unique pour **prévoir, exécuter, régler et contrôler** les opérations de trésorerie.

---

## Pour qui ?

| Public | Usage |
|--------|--------|
| **Agents SOF** | Opérations financières, extractions et suivis métier |
| **Agents SP** | Prévision, journées de trésorerie, fiches et rapprochements |
| **Agents SR** | Génération et envoi des fiches de dépôt |
| **Administrateurs** | Gestion des comptes, des rôles et du paramétrage |
| **Encadrement DOMF** | Vision consolidée via les tableaux de bord et l’audit |

L’accès se fait par compte nominatif ; chaque utilisateur ne voit que les portails et fonctions autorisés pour son profil.

---

## Structure du dépôt

```
GESPOF-APP/
├── gespof-app-frontend/   # Application React (UI)
├── gespof-app-backend/    # API Symfony
└── README.md
```

Les fichiers d’environnement (`.env`) et la clé JWT privée ne sont pas versionnés : configurer localement à partir des exemples fournis dans chaque projet le cas échéant.

---

## Développement (Windows / PowerShell)

### Prérequis

| Outil | Version | Remarque |
|---|---|---|
| PHP | 8.5 (`gespof-app-backend/.php-version`), code compatible 8.3 | extensions `pdo_pgsql`, `gd`, `intl`, `mbstring`, `zip`, OPcache ; `oci8` pour Oracle. `php` et `php-cgi.exe` dans le même dossier, dans le `PATH`. Réglages : [docs/architecture/perf-php.md](docs/architecture/perf-php.md) |
| Caddy | 2.x | `scoop install caddy` : sert l'API avec plusieurs `php-cgi` (voir plus bas) |
| Composer | 2.x | |
| Symfony CLI | 5.10 ou plus récent conseillé | facultatif (`-SymfonyCli`) ; `scoop update symfony-cli` (la 5.8 laisse des processus vivants après `server:stop`) |
| Node.js | 20 ou plus | |
| PostgreSQL | 16 | `docker compose up -d database` (port 5433) ou installation locale |

### Première installation

```powershell
cd gespof-app-backend
composer install
Copy-Item .env.local.example .env          # puis adapter DATABASE_URL, ORACLE_DATABASE_URL, JWT_PASSPHRASE…
# Mots de passe et réglages propres au poste : dans .env.local (prioritaire sur .env)
php bin/console lexik:jwt:generate-keypair --skip-if-exists
php bin/console doctrine:migrations:migrate --no-interaction
# Comptes par défaut (administrateur, agents et chefs SR/SP/SOF) : définir d'abord
# GESPOF_COMPTES_DEFAUT_MOT_DE_PASSE dans .env.local
php bin/console app:comptes-defaut:assurer

cd ..\gespof-app-frontend
npm ci
Copy-Item .env.example .env                 # VITE_API_BASE_URL=http://127.0.0.1:8000
```

### Démarrage quotidien

```powershell
powershell -ExecutionPolicy Bypass -File scripts\dev.ps1                  # back + workers + front
powershell -ExecutionPolicy Bypass -File scripts\dev.ps1 -SansFront       # back + workers seulement
powershell -ExecutionPolicy Bypass -File scripts\dev.ps1 -Arreter         # tout arrêter proprement
powershell -ExecutionPolicy Bypass -File scripts\dev.ps1 -ProcessusPhp 6  # plus de requêtes en parallèle
powershell -ExecutionPolicy Bypass -File scripts\dev.ps1 -SymfonyCli      # ancien mode : symfony server:start
```

`scripts\dev.ps1` :
1. arrête ce qui tourne déjà pour le projet (Caddy, php-cgi, workers, ou serveur Symfony CLI et ses processus survivants) ;
2. vérifie le port 8000 et PostgreSQL ;
3. démarre l'API sur http://127.0.0.1:8000 : [Caddy](gespof-app-backend/Caddyfile.dev) répartit les requêtes sur 4 `php-cgi` (127.0.0.1:9101 à 9104) et compresse les réponses (gzip) ;
4. démarre 1 worker Messenger `sof_long`, 1 worker réservé à la page ouverte (`sof_page_active`) et 3 workers `sof_prechargement`, relancés automatiquement s'ils s'arrêtent (`scripts\dev-worker.ps1`, journaux `gespof-app-backend\var\log\worker-N.log` et `worker-prechargement-N.log`) ;
5. vérifie les comptes par défaut ;
6. démarre Vite sur http://localhost:8082.

**Pourquoi Caddy plutôt que `symfony server:start` ?** Sous Windows, le Symfony CLI n'utilise qu'**un seul** `php-cgi`, qui traite les requêtes une par une. Mesuré : un appel de 0,3 s attendait **158 s** derrière une extraction Oracle, et le front abandonnait au bout de 120 s (requêtes « interrompues »). Avec Caddy et 4 `php-cgi`, le même appel répond en **0,18 s** pendant l'extraction, et une page qui lance 6 appels se charge 2,3 à 2,5 fois plus vite. Détails : [docs/architecture/mesures-perf.md](docs/architecture/mesures-perf.md).

**Les workers sont indispensables.** Les traitements SOF longs passent par la file `sof_long` :
- actualisation des pages (bouton « Actualiser ») ;
- productions RAP brut et final, exécution des dépenses, résumé ;
- imports Oracle, extractions Oracle de recettes et lectures de page qui relisent Oracle (grille IG douanes, opérations IG pétrole, qualification des transferts) : requêtes différées.

**Préchargement en arrière-plan** (file `sof_prechargement`) : à la connexion d'un utilisateur SOF, puis toutes les 30 min tant qu'il en reste un de connecté, les pages SOF sont synchronisées d'Oracle vers PostgreSQL et les lectures Oracle des pages à lecture directe sont mises en cache. État : `php bin/console sof:prechargement:etat`. Fonctionnement et réglages : [docs/architecture/cache-prechargement.md](docs/architecture/cache-prechargement.md).

Le front suit leur progression. Sans worker, un traitement reste « en file d'attente » et finit en échec avec un message explicite. Pour vérifier : `php bin/console messenger:stats`. Les messages en échec se consultent avec `php bin/console messenger:failed:show`. Après une modification d'un handler Messenger : `php bin/console messenger:stop-workers` (les workers repartent avec le nouveau code). Le code servi par `php-cgi` est relu tout seul.

Outils de diagnostic en dev :
- **Web Profiler** : http://127.0.0.1:8000/_profiler (requêtes SQL, temps et mémoire de chaque appel API) ;
- journaux : `gespof-app-backend\var\log\dev.log`, `caddy-dev.log`, `worker-N.log`.

En mode `-SymfonyCli`, la configuration du serveur vient de [gespof-app-backend/.symfony.local.yaml](gespof-app-backend/.symfony.local.yaml) (port 8000, HTTP, gzip, 1 worker `sof_long`, 1 worker réservé à la page ouverte et 3 workers `sof_prechargement`). Symfony CLI ne relance un worker que s'il finit en erreur : les workers y passent par `bin/worker-dev.php`, qui assure leur relance.

### HTTPS en local (facultatif, mode `-SymfonyCli`)

1. `symfony server:ca:install` (installe une autorité de certification locale de confiance).
2. Dans `gespof-app-backend/.symfony.local.yaml` : `no_tls: false`.
3. Dans `gespof-app-frontend/.env` : `VITE_API_BASE_URL=https://127.0.0.1:8000`, puis relancer `npm run dev`.

`CORS_ALLOW_ORIGIN` accepte déjà `http` et `https`, sur `localhost` et `127.0.0.1`. Le front et l'API doivent utiliser le même protocole : un front qui appelle `http://` un serveur HTTPS affiche « Serveur inaccessible ».

### Problèmes connus

- **« unable to write pid file: Process is already running »**, port 8000 occupé, poste qui ralentit au fil de la journée (mode Symfony CLI). Avec le Symfony CLI 5.8 sous Windows, `symfony server:stop` affiche « Stopped … successfully » mais laisse souvent le serveur, `php-cgi.exe` et les workers en vie, et le serveur relance même les workers. Utiliser `scripts\dev.ps1 -Arreter`, qui termine l'arbre de processus du projet.
- **« Serveur inaccessible »** dans le front : API arrêtée, protocole différent (http/https) ou `VITE_API_BASE_URL` erroné. Tester `http://127.0.0.1:8000/api/v1/auth/me` dans le navigateur : une réponse 401 JSON signifie que l'API répond.

### Autres options : WSL2 ou Docker

Pour un environnement identique au serveur cible (Linux + Nginx + PHP-FPM), le back peut aussi tourner sous **WSL2** ou dans **Docker**. Il faut alors installer `oci8` et l'Oracle Instant Client côté Linux, et garder le code dans le système de fichiers Linux (`~/projets/…`) et non dans `/mnt/c/…`, qui est lent. Le mode Caddy ci-dessus règle le problème de parallélisme sans quitter Windows.

Architecture, conventions et mesures : [docs/architecture/](docs/architecture/). Règles et emplacements à respecter (URL, routes, schéma, rangement par domaine) : [CLAUDE.md](CLAUDE.md).
