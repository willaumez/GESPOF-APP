# Déployer GESPOF (Nginx + PHP-FPM)

Procédure pour **un serveur Linux** (Ubuntu 24.04, ou Debian avec PHP 8.3) qui sert le front et l’API sur **le même nom de domaine**. C’est le montage prévu par le projet : le navigateur appelle `/api/v1/…` sur la même origine que l’interface, sans CORS.

Le développement Windows (Caddy + `php-cgi`, `scripts/dev.ps1`) ne se lance pas sur ce serveur.

Le dimensionnement (RAM, `pm.max_children`, délais de 900 s) est justifié dans [docs/architecture/deploiement-perf.md](docs/architecture/deploiement-perf.md) et [docs/architecture/perf-php.md](docs/architecture/perf-php.md). Les valeurs ci-dessous reprennent ces contraintes.

Remplacer partout :

| Jeton | Exemple | Rôle |
|---|---|---|
| `gespof.exemple` | le nom DNS public | `server_name`, certificat, `DEFAULT_URI` |
| `/var/www/gespof/GESPOF-APP` | le clone du dépôt | racine du code |

---

## 1. Ce que le serveur doit faire

```text
Navigateur ── HTTPS ──► Nginx
                         ├─ /assets, /fonts, logos, index.html  →  gespof-app-frontend/dist
                         └─ /api/…  →  PHP-FPM (pool gespof)  →  public/index.php
Workers systemd (utilisateur gespof)
   messenger:consume async sof_page_active sof_long  ×1
   messenger:consume sof_page_active sof_long        ×1
   messenger:consume sof_page_active                 ×1   (réservé à la page ouverte)
   messenger:consume sof_prechargement_prioritaire sof_prechargement  ×2
        ├─ PostgreSQL 16   (données, files Messenger, verrous)
        └─ Oracle sgp      (lecture seule, extension oci8)
```

Le front est une application monopage (`BrowserRouter` sans `basename`) : toute URL hors `/api` et hors fichier réel renvoie `index.html`.

`VITE_API_BASE_URL` est vide au build. Le client fait `fetch("/api/…")` sur le même hôte. Une URL absolue n’est utile que si l’API est sur un autre nom de domaine (il faut alors un `CORS_ALLOW_ORIGIN` exact, voir § 8).

Les traitements longs (actualisation SOF, productions RAP, imports Oracle) ne tiennent pas dans la requête HTTP. Sans les 4 workers, le bouton « Actualiser » reste en file puis échoue.

---

## 2. Paquets

PHP **8.3** est la version cible ( `composer.json` : `"php": ">=8.3"`, `config.platform.php = 8.3.0` ). Le poste de dev peut être en 8.5 ; le serveur reste en 8.3.

```bash
sudo apt update
sudo apt install -y \
  nginx \
  php8.3-fpm php8.3-cli php8.3-pgsql php8.3-gd php8.3-intl \
  php8.3-mbstring php8.3-zip php8.3-xml php8.3-curl php8.3-opcache php8.3-bcmath \
  postgresql-16 postgresql-client-16 \
  git unzip acl \
  composer
```

Node.js 20 ou plus, uniquement pour construire le front sur le serveur :

```bash
# exemple : Node 22 LTS via NodeSource, ou le paquet déjà validé sur le serveur
node -v   # v20 ou plus
```

Oracle Instant Client et `oci8` : § 6. Sans eux, PostgreSQL répond, mais les lectures Oracle SOF échouent.

Utilisateur système, distinct de `www-data` (Nginx) :

```bash
sudo adduser --system --group --home /var/www/gespof --shell /usr/sbin/nologin gespof
sudo mkdir -p /var/www/gespof /var/log/gespof /etc/gespof
sudo chown gespof:gespof /var/www/gespof /var/log/gespof
```

Nginx ( `www-data` ) lit le build. PHP-FPM et les workers tournent en `gespof` et écrivent `var/`.

---

## 3. Code, secrets, base

### 3.1 Déposer le dépôt

```bash
sudo -u gespof git clone <url-du-depot> /var/www/gespof/GESPOF-APP
```

Ou `rsync` du poste de travail. Ne pas copier `.env`, `.env.local`, `vendor/`, `node_modules/`, `var/cache/` ni `gespof-app-frontend/dist/` d’un poste de dev.

### 3.2 PostgreSQL 16

La base de dev Docker écoute sur le port **5433**. Sur le serveur, PostgreSQL écoute sur **5432**. Le `serverVersion=16` de l’URL doit rester 16.

```bash
sudo -u postgres createuser --pwprompt gespof
sudo -u postgres createdb --owner=gespof --encoding=UTF8 gespof
```

### 3.3 Backend : `.env.local`

Fichier **non versionné** : `/var/www/gespof/GESPOF-APP/gespof-app-backend/.env.local`.

Partir de `gespof-app-backend/.env.local.example` et poser les valeurs de prod :

```dotenv
APP_ENV=prod
APP_DEBUG=0
APP_SECRET=<openssl rand -hex 32>
APP_SHARE_DIR=var/share

DEFAULT_URI=https://gespof.exemple

DATABASE_URL="postgresql://gespof:MOT_DE_PASSE@127.0.0.1:5432/gespof?serverVersion=16&charset=utf8"
ORACLE_DATABASE_URL="oci8://utilisateur:mot_de_passe@hote-oracle:1521?servicename=SERVICE&charset=AL32UTF8"
LOCK_DSN="postgresql://gespof:MOT_DE_PASSE@127.0.0.1:5432/gespof"

JWT_SECRET_KEY=%kernel.project_dir%/config/jwt/private.pem
JWT_PUBLIC_KEY=%kernel.project_dir%/config/jwt/public.pem
JWT_PASSPHRASE=<phrase propre à la prod>

# Même origine : le regex de dev ne sert pas. Origine exacte si le front est ailleurs (§ 8).
CORS_ALLOW_ORIGIN='^https://gespof\.exemple$'

MAILER_DSN=null://null
MESSENGER_TRANSPORT_DSN=doctrine://default?auto_setup=0

# Première installation seulement. Retirer la ligne (ou remettre 0) ensuite.
# GESPOF_COMPTES_DEFAUT_MOT_DE_PASSE=<mot de passe initial>
# GESPOF_COMPTES_DEFAUT_EN_PROD=1

GESPOF_SESSION_CACHE_TTL=30
SOF_SYNC_FRESHNESS=30
SOF_SYNC_INTERVAL=30
SOF_PRECHARGEMENT_ACTIF=1
SOF_PRECHARGEMENT_PLAGES_MAX=2
SOF_PRECHARGEMENT_FENETRE_MINUTES=60
SOF_EXEC_AGREG=0
```

`APP_SECRET` du fichier d’exemple est une valeur de dev : en générer une autre. `public.pem` versionné est la clé de dev : la paire de prod est générée sur le serveur (§ 3.4).

Si un répartiteur est **devant** Nginx, ajouter son adresse (pas `REMOTE_ADDR`, qui est déjà le client quand Nginx est le premier relais) :

```dotenv
SYMFONY_TRUSTED_PROXIES=10.0.0.5
SYMFONY_TRUSTED_HEADERS=x-forwarded-for,x-forwarded-proto
```

Sans cela, l’audit enregistre l’IP du répartiteur.

Droits :

```bash
sudo chown gespof:gespof /var/www/gespof/GESPOF-APP/gespof-app-backend/.env.local
sudo chmod 640 /var/www/gespof/GESPOF-APP/gespof-app-backend/.env.local
```

### 3.4 Dépendances, JWT, schéma, cache

```bash
cd /var/www/gespof/GESPOF-APP/gespof-app-backend

sudo -u gespof composer install --no-dev --optimize-autoloader --classmap-authoritative
sudo -u gespof composer dump-env prod

sudo -u gespof mkdir -p var/cache var/log var/sof-cache var/share config/jwt
sudo -u gespof php bin/console lexik:jwt:generate-keypair --skip-if-exists
sudo -u gespof php bin/console doctrine:migrations:migrate --no-interaction --allow-no-migration
sudo -u gespof php bin/console messenger:setup-transports
sudo -u gespof php bin/console cache:clear
sudo -u gespof php bin/console cache:warmup

# Première installation seulement, avec GESPOF_COMPTES_DEFAUT_EN_PROD=1 dans .env.local :
# sudo -u gespof php bin/console app:comptes-defaut:assurer
```

`cache:warmup` doit précéder le rechargement de PHP-FPM : `config/preload.php` charge `var/cache/prod/App_KernelProdContainer.preload.php`.

`composer dump-env prod` écrit `.env.local.php`. Ensuite PHP ne relit plus les `.env` à chaque requête. Après chaque changement de `.env.local` : relancer `composer dump-env prod`, puis `cache:warmup`, puis recharger FPM (§ 7).

### 3.5 Front

`npm run build` lance `vite build --mode prod`, qui lit `.env`, `.env.local`, `.env.prod`, `.env.prod.local`. Créer `gespof-app-frontend/.env.prod` :

```dotenv
# Vide = même origine que la page (Nginx sert / et /api).
VITE_API_BASE_URL=
```

```bash
cd /var/www/gespof/GESPOF-APP/gespof-app-frontend
sudo -u gespof npm ci
sudo -u gespof npm run build
```

Nginx pointe sur `gespof-app-frontend/dist` (`index.html`, `assets/`, `fonts/`, logos). Ces fichiers sont publics ; aucun secret ne doit être dans une variable `VITE_`.

---

## 4. PHP-FPM

### 4.1 `/etc/php/8.3/fpm/conf.d/99-gespof.ini`

OPcache de prod : `validate_timestamps=0`. Un déploiement sans `systemctl reload php8.3-fpm` continue de servir l’ancien code.

`opcache.preload_user` est **`gespof`**, l’utilisateur du pool (pas `www-data`).

```ini
; /etc/php/8.3/fpm/conf.d/99-gespof.ini
; et la même base dans /etc/php/8.3/cli/conf.d/99-gespof.ini
; (sans opcache.preload : le préchargement est réservé au pool FPM)

date.timezone = Africa/Libreville
expose_php = 0
memory_limit = 512M
max_execution_time = 30
upload_max_filesize = 64M
post_max_size = 64M
realpath_cache_size = 4096K
realpath_cache_ttl = 600

opcache.enable = 1
opcache.enable_cli = 0
opcache.memory_consumption = 256
opcache.interned_strings_buffer = 32
opcache.max_accelerated_files = 50000
opcache.validate_timestamps = 0
opcache.preload = /var/www/gespof/GESPOF-APP/gespof-app-backend/config/preload.php
opcache.preload_user = gespof
```

Ne pas mettre `memory_limit` ni `max_execution_time` en `php_admin_value` dans le pool. `public/index.php` pose 512 Mo, et les lectures Oracle / productions passent à 2 Go par `ini_set`. Une valeur `php_admin_*` bloquerait ces relèvements. Le filet est `request_terminate_timeout` (§ 4.2).

En CLI (workers), pas de préchargement OPcache. Copier timezone, `realpath_cache_*` et `memory_limit = 512M` dans le `conf.d` CLI. Les workers remontent eux-mêmes à 2 Go.

Xdebug n’est pas installé.

### 4.2 `/etc/php/8.3/fpm/pool.d/gespof.conf`

Désactiver le pool par défaut pour ne pas garder un deuxième PHP au hasard :

```bash
sudo mv /etc/php/8.3/fpm/pool.d/www.conf /etc/php/8.3/fpm/pool.d/www.conf.desactive
```

```ini
; /etc/php/8.3/fpm/pool.d/gespof.conf
[gespof]
user = gespof
group = gespof

listen = /run/php/php8.3-fpm-gespof.sock
listen.owner = www-data
listen.group = www-data
listen.mode = 0660

; dynamic : processus selon la charge.
; max_children se calcule avec la RAM réelle (docs/architecture/deploiement-perf.md § 3.1).
; 20 est un point de départ pour un serveur d’au moins 16 Go, PostgreSQL local,
; et 4 workers qui peuvent monter à 2 Go pendant un traitement Oracle.
; Chaque enfant FPM peut tenir une connexion PostgreSQL :
; max_connections >= pm.max_children + 4 workers + marge.
pm = dynamic
pm.max_children = 20
pm.start_servers = 4
pm.min_spare_servers = 2
pm.max_spare_servers = 8
pm.max_requests = 500
pm.process_idle_timeout = 30s

; Lectures courantes : 30 s (PHP). Écritures synchrones encore présentes
; (imports Excel, extractions) : le contrôleur appelle set_time_limit jusqu’à 600 s.
; Le front attend jusqu’à TIMEOUT_ORACLE = 600 s. 900 s couvre Nginx et FPM.
request_terminate_timeout = 900s
request_slowlog_timeout = 30s
slowlog = /var/log/gespof/php-fpm-slow.log

; Prod : Monolog écrit sur php://stderr (config/packages/monolog.yaml).
; Sans catch_workers_output, ces journaux sont perdus.
catch_workers_output = yes
decorate_workers_output = no
php_admin_flag[log_errors] = on
php_admin_value[error_log] = /var/log/gespof/php-fpm-app.log
php_admin_value[upload_max_filesize] = 64M
php_admin_value[post_max_size] = 64M
php_admin_flag[expose_php] = off

clear_env = yes
env[ORACLE_HOME] = /opt/oracle/instantclient
env[LD_LIBRARY_PATH] = /opt/oracle/instantclient
env[NLS_LANG] = AMERICAN_AMERICA.AL32UTF8

pm.status_path = /fpm-status
ping.path = /fpm-ping
```

```bash
sudo systemctl restart php8.3-fpm
sudo systemctl enable php8.3-fpm
```

---

## 5. Nginx

Fichier `/etc/nginx/sites-available/gespof.conf`.

- `root` = build Vite.
- `location ^~ /api/` envoie **toutes** les routes API vers `public/index.php`. Il n’y a pas de fichiers PHP à exposer ailleurs. `SCRIPT_NAME` est forcé à `/index.php` pour que Symfony route sur `REQUEST_URI` (`/api/v1/…`).
- `fastcgi_read_timeout 900s` : même borne que `request_terminate_timeout` et que `read_timeout` du Caddy de dev.
- `/assets/` : noms empreintés par Vite, cache un an. `index.html` : `no-cache`, pour prendre le dernier build.
- Les journaux d’audit veulent l’IP du poste. Avec ce vhost, Nginx est le point d’entrée : `REMOTE_ADDR` est déjà le client. Ne pas inventer `X-Forwarded-For` ici.

```nginx
# /etc/nginx/sites-available/gespof.conf

upstream gespof_php {
    server unix:/run/php/php8.3-fpm-gespof.sock;
}

server {
    listen 80;
    listen [::]:80;
    server_name gespof.exemple;
    return 301 https://$host$request_uri;
}

server {
    listen 443 ssl;
    listen [::]:443 ssl;
    http2 on;
    server_name gespof.exemple;

    ssl_certificate     /etc/letsencrypt/live/gespof.exemple/fullchain.pem;
    ssl_certificate_key /etc/letsencrypt/live/gespof.exemple/privkey.pem;

    root /var/www/gespof/GESPOF-APP/gespof-app-frontend/dist;
    index index.html;

    client_max_body_size 64m;
    server_tokens off;

    access_log /var/log/nginx/gespof.access.log;
    error_log  /var/log/nginx/gespof.error.log warn;

    gzip on;
    gzip_min_length 1024;
    gzip_vary on;
    gzip_proxied any;
    gzip_types
        application/json
        application/javascript
        text/css
        text/plain
        image/svg+xml;

    add_header X-Content-Type-Options nosniff always;
    add_header Referrer-Policy strict-origin-when-cross-origin always;

    location ^~ /api/ {
        include fastcgi_params;
        fastcgi_pass gespof_php;
        fastcgi_param SCRIPT_FILENAME /var/www/gespof/GESPOF-APP/gespof-app-backend/public/index.php;
        fastcgi_param SCRIPT_NAME     /index.php;
        fastcgi_param DOCUMENT_ROOT   /var/www/gespof/GESPOF-APP/gespof-app-backend/public;
        fastcgi_param HTTPS           on;
        fastcgi_read_timeout          900s;
        fastcgi_send_timeout          900s;
        fastcgi_connect_timeout       10s;
        fastcgi_buffers               16 16k;
        fastcgi_buffer_size           32k;
        fastcgi_hide_header           X-Powered-By;
    }

    location = /fpm-status {
        allow 127.0.0.1;
        deny all;
        include fastcgi_params;
        fastcgi_pass gespof_php;
        fastcgi_param SCRIPT_FILENAME $document_root$fastcgi_script_name;
    }

    location = /fpm-ping {
        allow 127.0.0.1;
        deny all;
        include fastcgi_params;
        fastcgi_pass gespof_php;
        fastcgi_param SCRIPT_FILENAME $document_root$fastcgi_script_name;
    }

    location /assets/ {
        add_header Cache-Control "public, max-age=31536000, immutable" always;
        try_files $uri =404;
    }

    location /fonts/ {
        add_header Cache-Control "public, max-age=2592000" always;
        try_files $uri =404;
    }

    location / {
        add_header Cache-Control "no-cache" always;
        try_files $uri $uri/ /index.html;
    }
}
```

Certificat (Let’s Encrypt), une fois le DNS pointé vers le serveur :

```bash
sudo apt install -y certbot python3-certbot-nginx
sudo ln -s /etc/nginx/sites-available/gespof.conf /etc/nginx/sites-enabled/gespof.conf
sudo rm -f /etc/nginx/sites-enabled/default
sudo nginx -t && sudo systemctl reload nginx
sudo certbot --nginx -d gespof.exemple
```

Tant que le certificat n’existe pas, commenter le bloc `listen 443` et le `return 301`, vérifier le site en HTTP, puis lancer Certbot.

---

## 6. Oracle Instant Client et oci8

Les pages SOF lisent Oracle en lecture seule (`ORACLE_DATABASE_URL`, extension `oci8`). Le binaire PHP et la bibliothèque client doivent être la même architecture (x86_64).

1. Installer Instant Client **Basic** (et SDK si `pecl` compile `oci8`) sous `/opt/oracle/instantclient`.
2. Enregistrer le chargeur :

```bash
echo /opt/oracle/instantclient | sudo tee /etc/ld.so.conf.d/oracle-instantclient.conf
sudo ldconfig
```

3. Compiler l’extension pour le PHP 8.3 du serveur (pas celle du poste Windows) :

```bash
sudo apt install -y php8.3-dev build-essential libaio1t64
sudo pecl install oci8
# Quand pecl demande instantclient : instantclient,/opt/oracle/instantclient
echo "extension=oci8.so" | sudo tee /etc/php/8.3/mods-available/oci8.ini
sudo phpenmod -v 8.3 oci8
```

4. Vérifier **les deux** SAPI. Le site passe par FPM ; les workers passent par CLI.

```bash
php -m | grep -i oci8
sudo -u gespof php -r 'echo phpversion("oci8"), PHP_EOL;'
# FPM : SCRIPT_NAME=/fpm-ping depuis le serveur, ou
sudo systemctl restart php8.3-fpm
php-fpm8.3 -m | grep -i oci8
```

`ORACLE_HOME`, `LD_LIBRARY_PATH` et `NLS_LANG` sont dans le pool (§ 4.2) et dans les unités systemd (§ 7). PHP-FPM a `clear_env = yes` : seules les lignes `env[...]` du pool sont visibles des requêtes web.

---

## 7. Workers Messenger

Même utilisateur et même `WorkingDirectory` que le pool, pour partager `var/` (sessions JWT, traitements différés, `var/sof-cache`).

`TimeoutStopSec` est long : `messenger:stop-workers` laisse finir le message en cours (un traitement Oracle peut durer plusieurs dizaines de minutes). Ne pas `kill -9`.

`/etc/systemd/system/gespof-worker@.service` :

```ini
[Unit]
Description=GESPOF worker Messenger (%i)
After=network.target postgresql.service php8.3-fpm.service
Wants=postgresql.service

[Service]
Type=simple
User=gespof
Group=gespof
WorkingDirectory=/var/www/gespof/GESPOF-APP/gespof-app-backend
Environment=ORACLE_HOME=/opt/oracle/instantclient
Environment=LD_LIBRARY_PATH=/opt/oracle/instantclient
Environment=NLS_LANG=AMERICAN_AMERICA.AL32UTF8
ExecStart=/usr/bin/php bin/console messenger:consume --time-limit=3600 --memory-limit=256M --no-interaction
Restart=always
RestartSec=5
KillSignal=SIGTERM
TimeoutStopSec=7200
NoNewPrivileges=true

[Install]
WantedBy=multi-user.target
```

Quatre surcharges, une par processus. Le premier worker prend aussi la file courte `async`, comme `scripts/dev.ps1`.

`/etc/systemd/system/gespof-worker@1.service.d/consume.conf` :

```ini
[Service]
ExecStart=
ExecStart=/usr/bin/php bin/console messenger:consume async sof_page_active sof_long --time-limit=3600 --memory-limit=256M --no-interaction
```

`/etc/systemd/system/gespof-worker@2.service.d/consume.conf` :

```ini
[Service]
ExecStart=
ExecStart=/usr/bin/php bin/console messenger:consume sof_page_active sof_long --time-limit=3600 --memory-limit=256M --no-interaction
```

`/etc/systemd/system/gespof-worker@5.service.d/consume.conf` (réservé à la page ouverte) :

```ini
[Service]
ExecStart=
ExecStart=/usr/bin/php bin/console messenger:consume sof_page_active --time-limit=3600 --memory-limit=256M --no-interaction
```

`/etc/systemd/system/gespof-worker@3.service.d/consume.conf` et `@4` (préchargement, deux processus) :

```ini
[Service]
ExecStart=
ExecStart=/usr/bin/php bin/console messenger:consume sof_prechargement_prioritaire sof_prechargement --time-limit=3600 --memory-limit=256M --no-interaction
```

Le `--memory-limit=256M` de Messenger arrête le processus **entre deux messages**. Pendant un message, le code peut monter à 2 Go. `Restart=always` relance le worker.

```bash
sudo systemctl daemon-reload
sudo systemctl enable --now gespof-worker@1 gespof-worker@2 gespof-worker@3 gespof-worker@4 gespof-worker@5
```

Journaux : `journalctl -u gespof-worker@1 -f`. Le canal `sof_sync` écrit en plus `gespof-app-backend/var/log/sof_sync.log`.

---

## 8. Deux noms de domaine

Si le front est sur `https://gespof.exemple` et l’API sur `https://api.gespof.exemple` :

1. `gespof-app-frontend/.env.prod` : `VITE_API_BASE_URL=https://api.gespof.exemple` (pas de slash final : les chemins commencent par `/api`).
2. Reconstruire le front. La valeur est figée dans le JavaScript.
3. `.env.local` : `CORS_ALLOW_ORIGIN='^https://gespof\.exemple$'` puis `composer dump-env prod`.
4. Le vhost de l’API ne sert que `location /` vers `index.php` (même `fastcgi_param` que le bloc `/api/` ci-dessus). Le vhost du front ne proxifie pas `/api`.

Chaque appel porte `Authorization` et les en-têtes `X-SOF-Periode`, `X-SOF-Date-Debut`, `X-SOF-Date-Fin`, `X-SOF-Sync-Presets` (déjà autorisés dans `config/packages/nelmio_cors.yaml`). Le navigateur envoie un `OPTIONS` avant ces appels.

---

## 9. Mettre à jour une version

Ordre obligatoire. `validate_timestamps=0` : sans reload FPM, l’ancien code reste servi. Sans `messenger:stop-workers`, les workers gardent l’ancien code jusqu’à la fin du message en cours, puis systemd les relance.

```bash
cd /var/www/gespof/GESPOF-APP
sudo -u gespof git pull

cd gespof-app-backend
sudo -u gespof php bin/console messenger:stats
sudo -u gespof composer install --no-dev --optimize-autoloader --classmap-authoritative
sudo -u gespof composer dump-env prod
sudo -u gespof php bin/console doctrine:migrations:migrate --no-interaction --allow-no-migration
sudo -u gespof php bin/console messenger:setup-transports
sudo -u gespof php bin/console cache:clear
sudo -u gespof php bin/console cache:warmup

cd ../gespof-app-frontend
sudo -u gespof npm ci
sudo -u gespof npm run build

sudo systemctl reload php8.3-fpm
sudo -u gespof php /var/www/gespof/GESPOF-APP/gespof-app-backend/bin/console messenger:stop-workers
sudo nginx -t && sudo systemctl reload nginx
```

Conserver d’une version à l’autre si vous passez plus tard à des dossiers `releases/` + lien `current` :

- `gespof-app-backend/var/sof-cache/` (lectures Oracle, état de préchargement)
- `gespof-app-backend/var/log/`
- `gespof-app-backend/var/share/`
- `gespof-app-backend/config/jwt/`
- `.env.local` et `.env.local.php`

`var/cache/` est propre à la version : il est reconstruit par `cache:warmup`.

---

## 10. Vérifier

```bash
curl -sI https://gespof.exemple/ | grep -i cache-control
# no-cache

curl -sI https://gespof.exemple/api/v1/auth/me
# HTTP/2 401 et un corps JSON. L’API répond.

curl -sI https://gespof.exemple/assets/ | head
# un vrai fichier /assets/<empreinte>.js : Cache-Control immutable, un an

cd /var/www/gespof/GESPOF-APP/gespof-app-backend
sudo -u gespof php bin/console messenger:stats
sudo systemctl status 'gespof-worker@*' --no-pager
```

Dans le navigateur :

1. Ouvrir `https://gespof.exemple`, se connecter. La console ne doit pas afficher d’erreur CORS ni « Serveur inaccessible ».
2. Ouvrir une page SOF. Les réponses `/api/` ont `Content-Encoding: gzip`.
3. « Actualiser » : la progression avance (`sof_long` est consommé).
4. Après une connexion SOF : `php bin/console sof:prechargement:etat` montre une chaîne active.
5. L’audit de connexion enregistre l’IP du poste, pas celle du serveur.

`pm.max_children` trop bas se voit sur `curl -s http://127.0.0.1/fpm-status` (`listen queue` qui grossit) et par des 502 Nginx pendant qu’un import occupe les enfants.
