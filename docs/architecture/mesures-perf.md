# Mesures de performance avant/après

Toutes les mesures sont faites en local, sur le poste de développement (Windows, Symfony CLI + php-cgi 8.5, PostgreSQL 16, `APP_ENV=dev`, Web Profiler actif). Elles servent à **comparer** un avant et un après dans les mêmes conditions ; les durées absolues de dev (profiler, conteneur non optimisé) sont bien plus élevées qu'en prod.

Méthode : on récupère l'en-tête `X-Debug-Token` de chaque réponse, puis on lit le profil enregistré (nombre de requêtes SQL, temps SQL, durée totale, mémoire). La première requête qui suit un `cache:clear` est exclue, car elle reconstruit le conteneur.

## Phase 1 : coûts fixes par requête API

Requête mesurée : `GET /api/v1/sof/periode-en-cours` **sans jeton** (réponse 401). Ce choix permet de mesurer l'écouteur `kernel.request` sans créer ni fermer de session dans la base de dev.

| | Requêtes SQL | Temps SQL | Durée (dev) | Requêtes mesurées |
|---|---:|---:|---:|---|
| Avant (`DefaultAdminBootstrapListener`, code de `cb64700e`) | **7** (`SELECT … FROM utilisateur WHERE matricule = ?`) | 4,1 à 5,2 ms | 156 à 285 ms | 4 |
| Après (commande `app:comptes-defaut:assurer`) | **0** | 0 ms | 130 à 155 ms | 2 |

Sur une requête authentifiée, s'ajoutent en plus :

| Étape | Avant | Après |
|---|---:|---:|
| Vérification du `sid` JWT (`session_connexion`) | 1 requête à chaque appel | 1 requête par session toutes les 30 s (cache `sessions.cache`, couvert par `AuditConnexionServiceCacheTest`) |
| Chargement de l'utilisateur (fournisseur JWT, index uniques) | 1 | 1 (conservé) |
| **Total des requêtes fixes par appel API authentifié** | **9** | **1** (2 au plus une fois toutes les 30 s) |

Une page SOF qui lance 6 appels au montage passe ainsi d'environ 54 à environ 6 requêtes SQL fixes.

## Phase 4 : pages à fort trafic

### Conditions de mesure

- Compte de dev `999072B` (Chef SOF), période **2022-03** (`periode_id` 4, 336 lots et 217 000 lignes importées, la période la plus volumineuse de la base de dev), plage 2022-01-01 → 2022-03-31.
- Appels `GET` faits par chaque page à son montage, relevés dans le code du front. Deux passages : on retient le second (cache applicatif chaud).
- Seule exception aux lectures pures : l'ouverture de la page « Rapprochement douanes » **initialise** les 34 lignes `sof_rapprochement` d'une période lors du premier accès (`INSERT`, une seule fois, sans doublon). C'est le comportement existant de la page ; il s'est produit une fois pour la période 3 pendant les mesures.

### 1. Lectures : rapides, sauf trois appels avec requêtes répétées (N+1)

| Page | Appel (GET) | Requêtes SQL avant → après | Temps SQL avant → après | Durée serveur (dev, 2e passage) | Réponse (brute / gzip) |
|---|---|---:|---:|---:|---:|
| (toutes) Contexte période | `/referentiel/periodes?exercice=2022` | 2 | 2 ms | 105 → 165 ms | 1.6 / 0.3 Ko |
| Tableau de bord | `/periode-en-cours?periode_id=4` | 10 | 10 ms | 132 → 184 ms | 12.7 / 2.6 Ko |
| SROT · Situation résumée | `/srot/situation?periode_id=4` | 5 | 4 ms | 109 → 189 ms | 6.8 / 1.1 Ko |
| SROT · Validation / clôture | `/periodes/4/controles` | 46 → **26** | 29 → **17 ms** | 169 → 199 ms | 2.2 / 0.7 Ko |
| Recettes · Rapprochement douanes | `/pages/recettes.douanes.rapprochement/donnees` | 5 | 4 ms | 145 → 154 ms | 14.7 / 1.3 Ko |
| Recettes · Rapprochement douanes | `/recettes/douanieres/rapprochement?periode_id=4` | 5 | 6 ms | 127 → 129 ms | 14.5 / 1.2 Ko |
| Recettes · Vue annuelle douanes | `/pages/recettes.douanes.annuelle/donnees` | 305 → **49** | 143 → **28 ms** | 317 → 213 ms | 17.0 / 1.6 Ko |
| Recettes · Vue annuelle douanes | `/recettes/douanieres/annuelle?periode_id=4` | 305 → **49** | 126 → **26 ms** | 309 → 255 ms | 16.8 / 1.5 Ko |
| Exécution · Dépenses | `/pages/execution.depenses/donnees` | 3 | 3 ms | 121 → 179 ms | 0.2 / 0.2 Ko |
| Exécution · Dépenses | `/execution/depenses/titres-natures?periode_id=4` | 13 | 8 ms | 132 → 125 ms | 5.7 / 0.9 Ko |
| Exécution · Dépenses | `/execution/depenses/productions/historique?exercice=2022` | 2 | 2 ms | 113 → 125 ms | 0.0 / 0.0 Ko |
| Exécution · Production RAP | `/execution/rap/productions/etape1` | 21 → **8** | 11 → **5 ms** | 142 → 143 ms | 4.9 / 1.1 Ko |
| Exécution · Production RAP | `/execution/rap/productions/historique?exercice=2022` | 3 | 3 ms | 123 → 155 ms | 12.0 / 1.5 Ko |
| Imports · Extractions | `/extractions/definitions` | 1 | 1 ms | 104 → 169 ms | 26.4 / 3.1 Ko |
| Imports · Extractions | `/extractions/statuts?periode_id=4` | 5 | 8 ms | 145 → 174 ms | 3.8 / 0.5 Ko |

Lecture du tableau :

- Les pages lisent des **instantanés PostgreSQL** déjà calculés : 1 à 13 requêtes SQL et moins de 10 ms de SQL pour la plupart des appels.
- Les **durées serveur** de dev (100 à 250 ms) correspondent surtout au coût fixe du framework en mode debug avec profiler. Elles varient de ±60 ms d'un passage à l'autre, même pour un appel inchangé. Seuls le nombre et le temps des requêtes SQL sont des comparaisons fiables.
- **Aucune requête isolée ne dépasse 2,5 ms** : pas d'index à ajouter, pas de migration.
- Seule la connexion `default` apparaît dans les profils : la connexion Oracle `sgp` n'est jamais ouverte par ces appels (connexion paresseuse vérifiée).

Corrections appliquées (réponses JSON **identiques** avant/après sur 10 appels comparés) :

| Correction | Cause | Gain |
|---|---|---|
| `VueAnnuelleDouanesService` : lots actifs mémorisés par période + format pendant un calcul | `trouverLotCompte()` relançait la même requête pour chacun des 22 comptes × 12 mois (264 requêtes) | 305 → 49 requêtes, 143 → 28 ms de SQL, sur 2 appels de la page |
| `ValidationPeriodeService::controles()` : bloquants extraits des contrôles déjà évalués (`ControlesValidationService::bloquantsParmi()`) | `bloquants()` réévaluait tous les contrôles (synthèse période, SROT, RAP…) une seconde fois | 46 → 26 requêtes |
| `RapParametreService::lister()` : une seule lecture du jeu de paramètres | une requête par clé (14) juste après `assurerJeu()` | 21 → 8 requêtes |

### 2. Le vrai goulot : le serveur de dev traite les requêtes une par une

6 appels d'une page envoyés **en parallèle** (comme le fait le navigateur) ne vont pas plus vite qu'envoyés **à la suite** :

| Essai | À la suite | En parallèle | Gain du parallélisme |
|---|---:|---:|---:|
| 1 | 1 249 ms | 1 119 ms | ×1,12 |
| 2 | 1 323 ms | 1 412 ms | ×0,94 |

Sous Windows, le Symfony CLI sert PHP avec **un seul processus `php-cgi`** : PHP ne sait pas lancer de processus enfants FastCGI sous Windows (`PHP_FCGI_CHILDREN` n'y est pas supporté). Conséquence mesurée :

| Appel | Durée |
|---|---:|
| `GET /referentiel/periodes` seul | 0,3 s |
| `GET /recettes-douanieres/extraction/lot` (extraction Oracle synchrone, lecture seule, 4 Mo de JSON) | **158 s** |
| `GET /referentiel/periodes` lancé 1 s après l'extraction | **157,8 s** (bloqué derrière elle) |

Tant qu'un appel long tourne (extraction Oracle, import, et avant la phase 3 les productions et l'actualisation), **tous les autres appels de tous les onglets attendent**. Le front abandonne ses lectures au bout de 120 s (« La requête a expiré ») : ce sont les requêtes « interrompues » observées.

**Correction (décision validée) : Caddy + 4 `php-cgi`** (`scripts\dev.ps1`, `gespof-app-backend/Caddyfile.dev`). Mêmes mesures, même poste :

| Mesure | Symfony CLI (1 php-cgi) | Caddy + 4 php-cgi |
|---|---:|---:|
| 6 appels d'une page en parallèle, essai 1 | 1 119 ms (×1,12) | **595 ms (×2,30)** |
| 6 appels d'une page en parallèle, essai 2 | 1 412 ms (×0,94) | **466 ms (×2,47)** |
| Appel court lancé pendant une extraction Oracle synchrone | **157,8 s** | **0,18 s** |

Le gain ×2,3–2,5 (et non ×4) vient de ce que les 6 appels se partagent aussi le CPU et la base. L'extraction Oracle a pris 110 à 158 s selon l'essai, durée qui dépend d'Oracle.

**Appels Oracle longs exécutés en différé (décision validée).** Les 12 imports et extractions Oracle synchrones (6 `importer-oracle`, 6 extractions de recettes) restent **inchangés côté API**. Le front ne les appelle plus directement : il les fait rejouer par un worker (`POST /api/v1/sof/traitements-differes`), puis récupère la réponse via `GET /api/v1/sof/traitements-differes/{id}`. La consultation E-TAX déclenchée au survol reste directe. Vérification de bout en bout sur la base de dev :

| Contrôle | Résultat |
|---|---|
| `GET /recettes-douanieres/extraction/lot` (2022-01 → 2022-03) : direct puis différé | direct 104 s, **4,5 Mo** ; réponse différée **identique** octet pour octet une fois décodée |
| `GET /recettes-douanieres/extraction/rusid` : direct puis différé | réponse **identique** |
| Même appel relancé pendant le traitement | même identifiant (pas de second traitement) |
| Route non autorisée / identifiant inconnu | 400 / 404 |
| Requêtes HTTP pendant le traitement | aucune requête longue côté serveur web : le POST répond en moins d'1 s, chaque suivi en environ 0,2 s |

### 3. Pistes mesurées et écartées

| Piste du brief | Mesure | Décision |
|---|---|---|
| Cache applicatif des référentiels | Référentiels lus en 1 ou 2 requêtes, ≤ 2 ms de SQL | Gain négligeable côté serveur. Le cache côté front (TanStack Query, `staleTime`, phase 5) supprime l'appel lui-même : bien plus rentable. |
| ETag / 304 sur les référentiels | Réponses de 0,3 à 3 Ko une fois gzippées ; le serveur doit tout recalculer pour produire l'ETag | Gain négligeable ; écarté au profit du cache front. |
| Index PostgreSQL | Aucune requête > 2,5 ms | Aucun index à ajouter. |
| Pagination serveur | Réponses de lecture ≤ 27 Ko. Les listes longues sont déjà paginées (`/imports/ig/douanes/compte` : `page`, `page_size`) ou bornées (lignes de lot : `limite`, 100 par défaut). Exception : les extractions Oracle synchrones renvoient tout d'un bloc (4 Mo mesurés pour `/recettes-douanieres/extraction/lot`). | Rien à ajouter sur les pages mesurées ; les extractions relèvent de la décision ci-dessous. |
| Endpoint agrégé par page | 2 à 3 appels au montage pour les pages mesurées (seuil du brief : plus de 3) | Non nécessaire. |
| Connexion Oracle paresseuse | Aucune requête `sgp` dans les profils des lectures | Déjà le cas. |

## Phase 5 : front React

### Requêtes

| Avant | Après |
|---|---|
| Aucune requête n'était annulable : quitter une page ou changer de période laissait les appels se terminer, et une réponse ancienne pouvait écraser une réponse récente. | `requeteApi` accepte un `signal`. TanStack Query annule les requêtes d'une page quittée ; `PeriodeContext` annule celles d'une autre période. Une annulation n'affiche aucun message ; un délai dépassé reste une erreur 408. |
| En-têtes `X-SOF-*` lus dans le localStorage, écrit par `PeriodeContext` **après** le rendu : une requête lancée juste après un changement de période pouvait partir avec l'ancienne période. | Chaque clé de requête contient le contexte `{ periodeId, periode, debut, fin }`, et la requête envoie les en-têtes de **sa** clé (`contexteSof`). Le cache ne mélange jamais deux périodes. |
| Délai par défaut de 120 s pour toutes les lectures. | 30 s pour les lectures (`GET`) ; 120 s pour les écritures, envois de fichiers et téléchargements ; délais explicites conservés pour les lectures Oracle encore synchrones. |
| Chaque visite rechargeait la page. | Pages pilotes : données fraîches 30 s (`staleTime`), donc revenir sur la page dans ce délai n'appelle pas l'API. Gardées 10 min (`gcTime`). Pas de nouvelle tentative sur une erreur 4xx, au plus 2 sur une erreur serveur. Cache vidé à la déconnexion. |
| — | Survol d'un lien du menu : le code et les données des pages pilotes sont préchargés. |

Pages migrées (pilotes) : Tableau de bord SOF, SROT · Situation résumée, Exécution des dépenses (données d'onglet et historique des productions ; le hook partagé `useDonneesOracle` garde son API). Les recherches serveur existantes (`DepensesAutomatiseesPage`, `TvaRap`) attendaient déjà 300 ms avant d'interroger l'API ; les autres recherches filtrent localement, sans requête.

### Bundles (build prod, JS chargé à l'ouverture d'une page = son chunk + ses imports statiques)

| Page | Avant | Après |
|---|---:|---:|
| SR · Liste des fiches de dépôt | 1 569 Ko | **666 Ko** |
| SR · Historique | 1 563 Ko | **660 Ko** |
| SOF · Tableau de bord | 610 Ko | 608 Ko |
| SOF · Exécution des dépenses | 646 Ko | 644 Ko |

Cause : `Sr/lib/exporter-tableau.ts` importait statiquement `xlsx` (482 Ko) et `jspdf` + `jspdf-autotable` (425 Ko). Six pages d'audit et SR les chargeaient à l'ouverture, même sans exporter ; ces bibliothèques sont désormais chargées au moment de l'export. Le reste était déjà correctement découpé :
- `xlsx` dans le modèle d'import, `html2canvas` et `canvg` : chargés à la demande ;
- `recharts` : uniquement dans les pages à graphiques ;
- chunk principal de 400 Ko (react-dom, react-router, tailwind-merge, sonner, TanStack Query).
