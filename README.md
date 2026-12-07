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
| PHP | 8.5 (`gespof-app-backend/.php-version`), code compatible 8.3 | extensions `pdo_pgsql`, `gd`, `intl`, `mbstring`, `zip`, OPcache ; `oci8` pour Oracle. Réglages : [docs/architecture/perf-php.md](docs/architecture/perf-php.md) |
| Composer | 2.x | |
| Symfony CLI | 5.10 ou plus récent conseillé | `scoop update symfony-cli` (la 5.8 laisse des processus vivants après `server:stop`, voir plus bas) |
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
powershell -ExecutionPolicy Bypass -File scripts\dev.ps1            # back + worker + front
powershell -ExecutionPolicy Bypass -File scripts\dev.ps1 -SansFront # back + worker seulement
powershell -ExecutionPolicy Bypass -File scripts\dev.ps1 -Arreter   # tout arrêter proprement
```

`scripts\dev.ps1` :
1. arrête un serveur déjà lancé et ses processus survivants (voir « Problèmes connus ») ;
2. vérifie que PostgreSQL répond ;
3. lance `symfony server:start -d` ;
4. vérifie les comptes par défaut ;
5. démarre Vite sur http://localhost:8082.

Le serveur back est décrit par [gespof-app-backend/.symfony.local.yaml](gespof-app-backend/.symfony.local.yaml) :
- port 8000, en **HTTP** (`no_tls: true`) : `--no-tls` n'est plus nécessaire ;
- compression gzip ;
- 2 workers Messenger, démarrés et relancés automatiquement avec le serveur.

**Les workers sont indispensables.** Les traitements SOF longs passent par la file `sof_long` :
- actualisation des pages (bouton « Actualiser ») ;
- productions RAP brut et final, exécution des dépenses, résumé.

Le POST répond immédiatement et le front suit la progression. Sans worker, un traitement reste « en file d'attente » ; pour une actualisation de page, il est déclaré en échec après 90 s. Pour vérifier : `symfony server:status` (rubrique *Workers*) et `php bin/console messenger:stats`. Les messages en échec se consultent avec `php bin/console messenger:failed:show`.

Sans le script : `cd gespof-app-backend ; symfony server:start -d`, puis `cd ..\gespof-app-frontend ; npm run dev`.

Outils de diagnostic en dev :
- **Web Profiler** : http://127.0.0.1:8000/_profiler (requêtes SQL, temps et mémoire de chaque appel API) ;
- journal du serveur : `symfony server:log`.

### HTTPS en local (facultatif)

1. `symfony server:ca:install` (installe une autorité de certification locale de confiance).
2. Dans `gespof-app-backend/.symfony.local.yaml` : `no_tls: false`.
3. Dans `gespof-app-frontend/.env` : `VITE_API_BASE_URL=https://127.0.0.1:8000`, puis relancer `npm run dev`.

`CORS_ALLOW_ORIGIN` accepte déjà `http` et `https`, sur `localhost` et `127.0.0.1`. Le front et l'API doivent utiliser le même protocole que celui déclaré : un front qui appelle `http://` un serveur HTTPS affiche « Serveur inaccessible ».

### Problèmes connus

- **« unable to write pid file: Process is already running »**, port 8000 occupé, poste qui ralentit au fil de la journée. Avec le Symfony CLI 5.8 sous Windows, `symfony server:stop` affiche « Stopped … successfully » mais laisse souvent le serveur, `php-cgi.exe` et le worker en vie, et le serveur relance même le worker. Utiliser `scripts\dev.ps1 -Arreter`, qui termine l'arbre de processus du projet, et mettre à jour le Symfony CLI.
- **« Serveur inaccessible »** dans le front : API arrêtée, protocole différent (http/https) ou `VITE_API_BASE_URL` erroné. Tester `http://127.0.0.1:8000/api/v1/auth/me` dans le navigateur : une réponse 401 JSON signifie que l'API répond.

### Recommandation : WSL2 ou Docker pour le back

Sous Windows, le Symfony CLI sert PHP via `php-cgi.exe`, avec peu de processus. Les requêtes parallèles du front (plusieurs appels par page) et les connexions longues (extractions Oracle, flux de progression) monopolisent vite ces processus : les requêtes suivantes attendent, puis expirent. Sous **WSL2** (Ubuntu + PHP-FPM ou Symfony CLI Linux) ou dans **Docker** (PHP-FPM + Nginx, ou FrankenPHP), on dispose d'un vrai gestionnaire de processus (`pm.max_children`). Les temps de réponse sont plus stables et le comportement est identique à celui du serveur cible (Linux + Nginx + PHP-FPM). Dans ce cas, garder le code dans le système de fichiers Linux (`~/projets/…`) et non dans `/mnt/c/…`, qui est lent.

Architecture, conventions et mesures : [docs/architecture/](docs/architecture/).
