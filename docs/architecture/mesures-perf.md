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

*À compléter en phase 4 (tableau de bord, SROT, recettes, exécution, imports).*
