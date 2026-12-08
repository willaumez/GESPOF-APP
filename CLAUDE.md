# GESPOF : repères pour travailler dans ce dépôt

Monorepo de l'application GESPOF (DOMF) :
- `gespof-app-backend/` : API Symfony 7.4, PHP 8.5 (code compatible 8.3), Doctrine ORM 3, PostgreSQL 16, et Oracle `sgp` en lecture (oci8) ;
- `gespof-app-frontend/` : React 19, Vite 8, TanStack Query 5.

Installation et démarrage : [README.md](README.md). Architecture et mesures : [docs/architecture/](docs/architecture/).

## Règles impératives

1. **Ne changer aucune URL d'API, aucun nom de route, aucune méthode HTTP, aucun format JSON de réponse.** Le front et les exports en dépendent. Toute route ajoutée doit être validée.
2. **Ne changer aucune table ni colonne.**
   - `php bin/console doctrine:schema:update --dump-sql` ne doit pas changer. L'écart historique est décrit dans `docs/architecture/etat-des-lieux.md` § 1.
   - Un index passe par une migration séparée, après validation.
3. **Ne pas déplacer `Entite/` ni `Message/` du module SOF.** La DiscriminatorMap de `Recette` et les messages Messenger sérialisés en file dépendent de leurs FQCN.
4. **Ne pas supprimer de code « mort » sans preuve** (grep, `debug:container`, `debug:router`) **ni confirmation**.
5. **Commits en français, un par étape logique.** Ne commiter qu'après des vérifications au vert (voir plus bas).
6. Secrets et mots de passe : jamais dans le dépôt. Ils vont dans `.env.local` (back) ou `.env` (front), à partir des fichiers `*.example`.

## Back : où mettre quoi

Modules : `src/Module/ServiceOperationsFinancieres` (SOF), `ServicePrevision` (SP), `ServiceReglement` (SR), et `src/Shared` (utilisateurs, authentification JWT, audit, `Config/AppConfig`).

Le module SOF est rangé **par domaine**, en miroir des pages du front (table complète : [docs/architecture/sof-reorganisation.md](docs/architecture/sof-reorganisation.md)) :

```text
ServiceOperationsFinancieres/
├── Commun/        Periode, Page, Oracle, Http, Audit, Recette, TraitementDiffere, Consolidation, Support
├── Imports/       (+ Format/ ex-Import, Extraction/ ex-Extraction)
├── Recettes/      Douanes, Petrole, Fiscales, Tva, Correspondants, Beac, AppuisEmprunts
├── Depenses/  Execution/  Srot/  Rapports/  Referentiels/ (+ Parametrable/)  Parametrage/
└── Entite/  Enum/  Message/  MessageHandler/  Command/  DataFixtures/  Sql/   (inchangés)
```

- **Placement d'un fichier nouveau** :
  - un contrôleur va dans le domaine de son préfixe d'URL ;
  - un service, un repository ou une classe de support va dans le domaine qui l'utilise, ou qui écrit l'entité ;
  - `Commun/` est réservé au vrai transverse.
- **Sous-dossiers** : un domaine de plus de 6 fichiers a ses sous-dossiers `Controller/ Service/ Repository/ Support/`. Un domaine plus petit reste à plat.
- **Contrôleurs minces** : validation, appel d'un service, réponse. Le calcul va dans des classes `*Calcul` pures et testées, la lecture dans `*Lecteur` ou les repositories, l'écriture et l'export dans `*Writer` ou `*Exporteur`.
- **Variables d'environnement** : seul `Shared/Config/AppConfig` lit les `env()`, via son `bind` dans `config/services.yaml`. Les autres services dépendent d'AppConfig.
- **Traitements longs** (plus de ~20 s, Oracle, production de fichiers) : jamais dans la requête HTTP.
  - Production ou actualisation : un message Messenger routé vers le transport `sof_long` (`config/packages/messenger.yaml`), un handler dans `MessageHandler/`, et un suivi par le front (`portails/Sof/lib/suivi-job.ts`).
  - Lecture ou import qui doit renvoyer le JSON de l'endpoint : ajouter le nom de route à `TraitementDiffereService::ROUTES_AUTORISEES`, puis faire l'appel côté front avec `requeteApiDifferee`. L'URL et le JSON restent inchangés.
  - Pas de `set_time_limit` dans un contrôleur nouveau.
- **Verrous** (anti-doublon) : `sof.lock.factory`, avec des verrous advisory PostgreSQL et aucune table.
- **Cache et préchargement** ([docs/architecture/cache-prechargement.md](docs/architecture/cache-prechargement.md)) :
  - une lecture Oracle passe par `Commun/Oracle/SofOracleLignesCache` (pool `sof.oracle.cache`, jetable) ; ce qui est traité ou validé s'écrit dans PostgreSQL ;
  - une panne Oracle lève `LectureOracleException` (le cache sert alors la dernière lecture réussie) ; une erreur de paramètres lève `DonneesInvalidesException` ;
  - le préchargement (`Commun/Prechargement/`, transport `sof_prechargement`) ne tourne que tant qu'un utilisateur SOF est connecté : pas de cron ni de Scheduler.
- Un déplacement de classe doit mettre à jour le namespace, tous les `use` (tests compris), le `repositoryClass` de l'entité, `config/services.yaml` et les `dirname(__DIR__, N)`. Le fichier doit ensuite passer `php scripts/verifier-references.php`.

## Front : où mettre quoi

- **Portails** : `src/portails/{Admin,Sof,Sp,Sr}` ; le code partagé va dans `src/shared/`.
- **Pages SOF** : `portails/Sof/pages/<domaine>/`. Les appels d'API vont dans `portails/Sof/api/<domaine>/` :
  - `endpoints.ts` contient les URL du domaine (`ENDPOINTS_<DOMAINE>`) ;
  - un module par zone d'API (ex. `imports/dc-reglements-tva.ts`) ;
  - `keys.ts` et `queries.ts` portent les clés et hooks TanStack ;
  - `index.ts` est le point d'entrée public.
- **HTTP** : `shared/lib/api.ts` (`requeteApi`, `envoyerFichier`, `requeteApiBlob`).
  - Passer le `signal` de TanStack (`queryFn: ({ signal }) => …`).
  - Une annulation volontaire lève une `AbortError`, sans toast. Un délai dépassé lève une `ErreurApi(408)`.
  - Les lectures ont un délai de 30 s ; au-delà, passer par un traitement différé.
- **TanStack Query** (`shared/lib/query-client.ts` : `staleTime` 30 s, pas de nouvel essai sur une erreur 4xx) :
  - **Clés** : `['sof', domaine, ressource, contexte, …params]`, où le contexte vient de `useContexteRequetesSof()` (période, début, fin). Un changement de période annule les requêtes de l'ancien contexte.
  - **Envoi** : les en-têtes `X-SOF-*` sont envoyés explicitement avec `enTetesSof(contexte)`.
  - **Préchargement au survol du menu** : `shared/lib/prechargement.ts` et `usePrechargementDonneesSof`.
- **Bibliothèques lourdes** (`xlsx`, `jspdf`) : uniquement en `import()` dynamique, au moment de l'export.

## Conventions

- **Nommage en français** : classes, méthodes, variables, messages et commits.
- **PHP** :
  - `declare(strict_types=1)` partout ;
  - classes nouvelles `final` ;
  - dépendances injectées en `private readonly` ;
  - pas de logique dans les contrôleurs.
- **Tests back** : `tests/Module/ServiceOperationsFinancieres/…`, avec PHPUnit 11. `failOnDeprecation` est activé. Un `KernelTestCase` surcharge `getKernelClass()` (`\App\Kernel::class`).
- **Tests front** : Vitest, `*.test.ts(x)` à côté du code testé.

## Commandes (PowerShell, depuis la racine)

```powershell
powershell -ExecutionPolicy Bypass -File scripts\dev.ps1            # Caddy + 4 php-cgi + workers + Vite
powershell -ExecutionPolicy Bypass -File scripts\dev.ps1 -SansFront # back et workers seulement
powershell -ExecutionPolicy Bypass -File scripts\dev.ps1 -Arreter   # tout arrêter
```

Vérifications avant tout commit qui touche le code. Avant de modifier quoi que ce soit, exporter la référence des routes : `php bin/console debug:router --format=json > var/routes-avant.json`.

```powershell
cd gespof-app-backend
php bin/console cache:clear; php bin/console lint:container; php bin/console lint:yaml config
php bin/console debug:router --format=json > var/routes-apres.json
..\scripts\verifier-routes.ps1 var/routes-avant.json var/routes-apres.json   # aucun écart non validé
php ..\scripts\verifier-references.php                                       # 0 erreur
php bin/console doctrine:schema:validate --skip-sync
php bin/console doctrine:schema:update --dump-sql                            # inchangé
php bin/phpunit
cd ..\gespof-app-frontend
npx tsc -b; npm run lint; npm test -- --run; npm run build
```

Après une modification d'un handler Messenger, lancer `php bin/console messenger:stop-workers`. Les workers repartent avec le nouveau code.
