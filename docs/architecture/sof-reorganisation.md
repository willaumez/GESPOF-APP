# Réorganisation du module SOF par domaine : tableau de correspondance

Statut : **validé et réalisé le 2026-12-07**. Les 12 choix du § 3 ont été retenus tels que proposés. Les déplacements tiennent en 10 commits, de `63a557e0` à `049e87d0`. Le découpage des gros services (§ 5) et le miroir front restent à faire.

Vérifications après chaque commit de déplacement :
- `lint:container` et `lint:yaml` ;
- contrôle statique de chaque référence `App\…` (php-parser, casse exacte) ;
- recherche de FQCN obsolètes, docblocks compris ;
- chemins `dirname(__DIR__)` existants ;
- routes identiques (`verifier-routes.ps1`) ;
- diff de schéma identique à la référence ;
- PHPUnit : 253 tests, 1 ignoré.

**Contrôle fonctionnel** : 96 lectures GET de tous les domaines (compte de dev, période 2022-03) ont été capturées sur la même base, avant (`03201864`) et après (`049e87d0`) les déplacements.
- 92 réponses sont identiques. Parmi elles, `recettes/petrolieres/transferts` a été rejouée sur l'ancien code, cache Oracle chaud, après une première expiration à 30 s.
- 2 lectures échouent de la même façon avant et après : `codes-beac` et `exclusions-rap`. Seuls les chemins de la trace de débogage changent (défauts préexistants, voir § 5).
- 2 lectures Oracle (`imports/ig/douanes`, `imports/ig/petrole/operations`) dépassent la limite de 30 s dans les deux cas : leur réponse n'a pas pu être comparée.

Ce document couvre l'étape 1 de la phase 6 : il indique où chaque fichier PHP de `Controller/`, `Service/`, `Repository/`, `Support/`, `Import/`, `Extraction/`, `Http/` et `Attribute/` sera rangé. Les chemins sont relatifs à `gespof-app-backend/src/Module/ServiceOperationsFinancieres/`.

Il est généré à partir du code (graphe des `use` et des références par nom), puis corrigé à la main là où le brief ou le propriétaire métier d'une donnée tranche. Le script et ses règles sont résumés en § 2.

## 1. Arborescence cible

351 fichiers déplacés. `Entite/`, `Enum/`, `Message/`, `MessageHandler/`, `Command/`, `DataFixtures/` et `Sql/` ne bougent pas : la DiscriminatorMap de `Recette` et les messages Messenger sérialisés dépendent de leurs FQCN.

Un domaine de plus de 6 fichiers reçoit les sous-dossiers `Controller/`, `Service/`, `Repository/`, `Support/` ; un domaine plus petit reste à plat (règle du brief). `Commun/Support`, `Commun/Oracle` et `Commun/Http` restent à plat.

```text
src/Module/ServiceOperationsFinancieres/
├── Entite/  Enum/  Message/  MessageHandler/  Command/  DataFixtures/  Sql/   # inchangés
├── Commun/  (52 fichiers)
│   ├── Audit                3  ← (à plat) 3
│   ├── Consolidation        3  ← (à plat) 3
│   ├── Http                 4  ← (à plat) 2, Attribute 2
│   ├── Oracle               6  ← (à plat) 6
│   ├── Page                 7  ← Controller 1, Repository 3, Service 3
│   ├── Periode             18  ← Controller 5, Exception 2, Repository 3, Service 7, Support 1
│   ├── Recette              4  ← (à plat) 4
│   ├── Support              4  ← (à plat) 4
│   ├── TraitementDiffere    3  ← (à plat) 2, Exception 1
├── Imports/  (96 fichiers)
│   ├── (racine)            36  ← Controller 11, Repository 11, Service 13, Support 1
│   ├── Extraction          23  ← Controller 1, Repository 3, Service 10, Support 9
│   ├── Format              37  ← (à plat) 11, Enum 3, Formats 23
├── Recettes/  (45 fichiers)
│   ├── (racine)             3  ← (à plat) 3
│   ├── AppuisEmprunts       3  ← (à plat) 3
│   ├── Beac                 3  ← (à plat) 3
│   ├── Correspondants       4  ← (à plat) 4
│   ├── Douanes              5  ← (à plat) 5
│   ├── Fiscales            14  ← Controller 3, Repository 1, Service 5, Support 5
│   ├── Petrole              7  ← Controller 2, Repository 1, Service 4
│   ├── Tva                  6  ← (à plat) 6
├── Depenses/  (12 fichiers)
│   ├── (racine)            12  ← Controller 3, Repository 1, Service 3, Support 5
├── Execution/  (28 fichiers)
│   ├── (racine)            28  ← Controller 4, Repository 4, Service 10, Support 10
├── Srot/  (22 fichiers)
│   ├── (racine)            22  ← Controller 4, Repository 5, Service 5, Support 8
├── Rapports/  (8 fichiers)
│   ├── (racine)             8  ← Controller 1, Repository 1, Service 1, Support 5
├── Referentiels/  (66 fichiers)
│   ├── (racine)            38  ← Controller 9, Exception 1, Repository 11, Service 13, Support 4
│   ├── Parametrable        28  ← Controller 1, Repository 7, Service 8, Support 12
├── Parametrage/  (22 fichiers)
│   ├── (racine)            22  ← Controller 5, Repository 11, Service 5, Support 1
```

## 2. Règles d'affectation

Appliquées dans cet ordre :

1. **Placements imposés** : arborescence du brief (`Commun/Periode`, `Commun/Page`, `Commun/Oracle`, `Commun/Support`, `Imports/Format`, `Imports/Extraction`, SROT, calcul RAP, fléchage…).
2. **Contrôleurs** : domaine métier de leur préfixe d'URL. Il correspond aux pages front, sauf pour les vues SROT consolidées, qui lisent des données d'autres domaines (exemple : `TvaController`, `/tva`, alimente `srot/RapTva`).
3. **Repositories** : domaine propriétaire de l'entité, c'est-à-dire celui du service qui l'écrit (`new Entite(...)`), et non celui des lecteurs.
4. **Autres classes** : traitées par distance croissante aux contrôleurs, selon le domaine de leurs utilisateurs directs déjà placés. Les commandes, les handlers et les fixtures ne comptent pas. Les utilisateurs `Commun/*` ne comptent que s'il n'y en a pas d'autres.
   - un seul domaine → ce domaine ;
   - plusieurs domaines :
     - préfixe commun (`Recettes/Douanes` + `Recettes/Petrole` → `Recettes`),
     - sinon domaine du contrôleur homonyme (`LotImportService` → `LotImportController`),
     - sinon domaine majoritaire strict,
     - sinon `Commun/Support`.
5. **`Commun/`** ne garde que le transverse réel : période et exercice, pages et snapshots, Oracle, audit, résolveurs HTTP, traitements différés, recette fonctionnelle, magasins consolidés et quatre utilitaires (`Montant`, `PlageDates`, `PlageCle`, `LigneImportUtilitaire`).

Dans la colonne « Page front », les pages d'une classe non contrôleur sont celles des contrôleurs qui l'atteignent. La passerelle `PageDonneesController` → `PageMetierBridge`, qui atteint presque tout, n'est pas prise en compte.

## 3. Choix à valider

Ce sont les écarts avec le brief, ou les cas où deux rangements se défendent. Les autres placements découlent directement des règles du § 2.

| # | Sujet | Proposition | Alternative |
|---|---|---|---|
| 1 | Contrôleurs DC et IG (`/imports/dc/*`, `/imports/ig/*`, pages `imports/*`) | `Imports/`, qui reflète les pages et les URL. | `Depenses/`, comme dans le commentaire du brief (« Depenses : DC, IG »). Les pages Dépenses (`srot/ReglementsOrdonnances`…) lisent ces données via les services d'import. |
| 2 | `ExecutionN1Controller`, `RapAnterieurController` (`/parametrage/*`, pages `parametrage/*`) | `Parametrage/` | `Execution/`, comme dans le brief (« RAP antérieur, N-1 »). |
| 3 | `ValidationPeriodeController` et son service (`/periodes`, pages `srot/ValidationCloture`, `srot/Publications`, `rapports/Publications`) | `Commun/Periode/`, comme dans le brief (« ValidationPeriode* »), car deux domaines front l'utilisent. | `Srot/` (« validation/clôture »). |
| 4 | `ExerciceController` et `ExerciceService` | `Commun/Periode/`, comme dans le brief (« Exercice* »). | `Parametrage/` (pages `parametrage/Exercice`, `AssistantOuverture`). |
| 5 | `RecapBeacController` (`/imports/ig/petrole/recap-beac`) | `Recettes/Beac/` (3 fichiers à plat), comme dans le brief. | `Recettes/Petrole/`, qui utilise aussi `RecapBeacService`. |
| 6 | `ServiceCorrespondantsController` (`/imports/services/correspondants`) | `Recettes/Correspondants/`, avec `RecettesCorrespondantsPagesController`, car les deux utilisent `CorrespondantsService`. | `Imports/` (préfixe d'URL). |
| 7 | `TvaController` (`/tva`, pages `srot/RapTva`, `RemboursementsTva*`) | `Recettes/Tva/`, domaine de la donnée. | `Srot/`, domaine des pages. |
| 8 | `AjustementsController` (page `AjustementsManuels`, entrée de menu propre entre « Dépenses » et « SROT ») | `Srot/` : les ajustements corrigent les agrégats SROT, et `ControlesValidationService` les lit. | `Depenses/`. |
| 9 | Nouveau dossier `Commun/Consolidation/` : `MontantMensuelRepository`, `LigneFlecheeRepository`, `HorsSrotValeurRepository` | Ces magasins sont écrits par 2 à 7 services de domaines différents et consolidés par le SROT. Aucun domaine n'en est propriétaire. | `Srot/` : tous les domaines dépendraient alors du SROT. |
| 10 | `CalculRapService` et `CalculRapFiltres` (exclusions et règles fixes RAP) | `Execution/`, comme dans le brief (« RAP : calcul »). | `Referentiels/` : leur seul utilisateur direct est `ExclusionRapService`. |
| 11 | `Commun/Recette/` (rejeu de la « Recette 2025 », page `admin/RecettePage`) | Nom conservé, car il reprend les sous-dossiers actuels `Service/Recette` et `Support/Recette`. | Renommer en `Commun/RecetteFonctionnelle` pour éviter la confusion avec `Recettes/` (les recettes budgétaires). |
| 12 | Tests | Seuls les `use` sont mis à jour : les tests restent où ils sont. | Déplacer aussi `tests/` en miroir des domaines, dans les mêmes commits. |

## 4. Impact technique des déplacements (étape 2)

Les commits de déplacement ne changent aucune logique. Seuls changent les lignes `namespace` et `use`, ainsi que les chemins listés ci-dessous.

- **Namespaces** : un fichier `Execution/Service/X.php` aura le namespace `App\Module\ServiceOperationsFinancieres\Execution\Service`. Des classes autrefois dans le même namespace, qui se référençaient sans `use`, en recevront un : le script de déplacement l'ajoute.
- **Fichiers hors périmètre à mettre à jour** (`use` seulement) :
  - 73 entités (`repositoryClass:`, seul changement autorisé dans `Entite/`) ;
  - 12 commandes ;
  - 6 handlers ;
  - 48 tests.

  Aucun autre module (`Shared`, `ServiceReglement`, `ServicePrevision`) n'importe ces classes.
- **`config/services.yaml`** : les 4 chemins `exclude` (`PlageDates.php`, `PlageCle.php`, `ExtractionVerrou.php`, `Attribute/`) et les FQCN de `LecteurCsvParametrable` (factory) et de `SofOracleLignesCache`.
- **`config/packages/messenger.yaml`** : inchangé. `Message/` ne bouge pas, et les files sont vides de toute façon.
- **Routes** : chargées par attribut (`routing.controllers`). Les noms, les chemins, les méthodes et les prérequis restent identiques. Seul `_controller` change, et `scripts/verifier-routes.ps1` l'ignore.
- **Doctrine** : mapping `Entite/` inchangé, donc le diff de schéma reste identique à la référence.
- **Chemins relatifs à `__DIR__`** : 13 appels changent de profondeur. Je corrige le niveau `N` pour que le fichier lu reste le même.
  - Une partie de ces lectures est couverte par des tests : `ImpotsNomenclatureTest`, `DepensesManuellesDefinitionTest`, `CatalogueListesSofTest`, `RdSyntheseVsModelTest` et `RecetteLot16Test`.
  - Les autres (`AnalysesService`, `RapportsService`, `AjustementsNomenclature`, `ScriptPoolSof`, `ReprendreReferentielService`) n'ont pas de test. Pour elles, un script vérifiera après chaque déplacement que le chemin calculé désigne toujours un dossier ou un fichier existant.

| Fichier (ancien) | Ligne | `dirname(__DIR__, N)` avant | après | Nouveau chemin |
|---|---:|---:|---:|---|
| Repository/ScriptPoolSof.php | 639 | 1 | 2 | Commun/Oracle/ScriptPoolSof.php |
| Service/Analyses/AnalysesService.php | 99 | 5 | 5 | Srot/Service/AnalysesService.php |
| Service/Analyses/AnalysesService.php | 250 | 5 | 5 | Srot/Service/AnalysesService.php |
| Service/RapportsService.php | 616 | 4 | 5 | Rapports/Service/RapportsService.php |
| Service/Recette/RecetteRejouerService.php | 29 | 5 | 5 | Commun/Recette/RecetteRejouerService.php |
| Service/ReprendreReferentielService.php | 857 | 4 | 5 | Referentiels/Service/ReprendreReferentielService.php |
| Service/ReprendreReferentielService.php | 910 | 4 | 5 | Referentiels/Service/ReprendreReferentielService.php |
| Support/AjustementsNomenclature.php | 139 | 4 | 5 | Srot/Support/AjustementsNomenclature.php |
| Support/ImpotsNomenclature.php | 26 | 4 | 6 | Recettes/Fiscales/Support/ImpotsNomenclature.php |
| Support/ImputationsModele.php | 84 | 4 | 5 | Depenses/Support/ImputationsModele.php |
| Support/Parametrable/LecteurCsvParametrable.php | 28 | 5 | 6 | Referentiels/Parametrable/Support/LecteurCsvParametrable.php |
| Support/Parametrable/NomenclatureSrotLoader.php | 46 | 5 | 5 | Srot/Support/NomenclatureSrotLoader.php |
| Support/Recette/CriteresRecetteLecteur.php | 19 | 5 | 5 | Commun/Recette/CriteresRecetteLecteur.php |

### Ordre des commits proposé

Un commit par domaine, chacun suivi des vérifications complètes :
- `cache:clear`, `lint:container`, `lint:yaml` ;
- `verifier-routes.ps1` ;
- `schema:validate` et diff de schéma identique à la référence ;
- `phpunit` ;
- contrôle d'autoload : `composer dump-autoload --strict-psr`, puis chargement de chaque classe déplacée.

Ordre :
1. `Commun/Support`, `Commun/Http`, `Commun/Oracle` (avec `services.yaml`) ;
2. `Commun/Page`, `Commun/Periode`, `Commun/Audit`, `Commun/Recette`, `Commun/TraitementDiffere`, `Commun/Consolidation` ;
3. `Referentiels` et `Referentiels/Parametrable` ;
4. `Parametrage` ;
5. `Imports`, `Imports/Format` et `Imports/Extraction` ;
6. `Recettes/*` ;
7. `Depenses` ;
8. `Execution` ;
9. `Srot` ;
10. `Rapports`, puis suppression des dossiers vides (`Controller/`, `Service/`, `Repository/`, `Support/`, `Import/`, `Extraction/`, `Http/`, `Attribute/`).

## 5. Points ouverts, hors déplacement

**Code sans référence** : déplacé tel quel, et **non supprimé** sans ta confirmation (règle du brief). Aucune classe de `src/` ni aucun fichier de `config/` ne les utilise ; elles sont seulement enregistrées comme services par l'autoconfiguration :

- `Service/BalanceImportService.php` → `Imports/Service/BalanceImportService.php`
- `Service/DgiRapprochementService.php` → `Recettes/Fiscales/Service/DgiRapprochementService.php`
- `Service/LotAffichageResolver.php` → `Imports/Service/LotAffichageResolver.php`
- `Support/Dgi/RapprochementDgiMoteur.php` → `Recettes/Fiscales/Support/RapprochementDgiMoteur.php` (utilisé par le test `DgiLot14Test`)
- `Support/Flechage/TitreAb.php` → `Referentiels/Support/Flechage/TitreAb.php` (utilisé par le test `EcartsE16E25Test`)

Les routes sans appel front (`journal-audit`, `periode-courante`, `pages/catalogue`, `extractions/assurer|consulter|sync`…) sont listées au § 5 de `etat-des-lieux.md`. Elles sont conservées.

**Défauts préexistants relevés par le contrôle fonctionnel** (présents avant les déplacements, non corrigés dans ces commits mécaniques) :

| Lecture | Erreur | Cause |
|---|---|---|
| `GET /referentiel/codes-beac` (page `referentiels/ComptesExtraction`) | 500 `Undefined method "listerTous"` | `CodeBeacService::lister()` appelle `listerTous()`, mais `CodeBeacRepository` expose `tous()`. |
| `GET /referentiel/exclusions-rap` | 500 `Could not convert PHP value of type DateTimeImmutable to type DateType` | `ExclusionRapService` écrit un `DateTimeImmutable` dans `date_exclusion`, mappée en `DATE_MUTABLE`. L'erreur survient au premier passage, quand la nature exclue fixe est créée, et aussi dans `creer()`. |
| `GET /imports/ig/douanes`, `/imports/ig/petrole/operations` ; parfois `/recettes/petrolieres/transferts` | 500 « Maximum execution time of 30 seconds exceeded » | Lectures Oracle de 1 à 4 min, sans traitement différé. |

**Services de plus de 800 lignes** (étape 4 : découpage en `*Lecteur`, `*Calcul` et `*Writer`/`*Exporteur`, avec des tests sur les classes `*Calcul`). Ce découpage viendra **après** les déplacements, dans des commits séparés, et sera soumis à ta validation service par service.

**Décision du 2026-12-07** : le découpage proposé pour `ExecutionDepensesService` a été refusé. Il aurait créé `ExecutionDepensesLecteur`, `ExecutionDepensesAgregatsCalcul` et `ExecutionDepensesExporteur`, derrière la même façade. Aucun des services ci-dessous n'est découpé sans nouvelle demande.

| Fichier | Lignes | Domaine cible |
|---|---:|---|
| Execution/Service/ExecutionDepensesService.php | 1529 | Execution |
| Depenses/Service/DepensesAutomatiseesService.php | 1222 | Depenses |
| Recettes/Tva/TvaRecettesService.php | 1199 | Recettes/Tva |
| Referentiels/Service/ReprendreReferentielService.php | 1106 | Referentiels |
| Imports/Service/DcReglementsTvaService.php | 1094 | Imports |
| Imports/Service/DcReglementsOrdonnancesService.php | 1087 | Imports |
| Srot/Service/SrotSituationService.php | 1005 | Srot |
| Imports/Service/IgOperationDouanesService.php | 955 | Imports |
| Commun/Page/Service/PageActualisationService.php | 922 | Commun/Page |
| Referentiels/Parametrable/Service/ReprendreListesService.php | 883 | Referentiels/Parametrable |
| Imports/Service/IgAvancesBudgetService.php | 875 | Imports |
| Imports/Service/IgOperationPetroleService.php | 857 | Imports |
| Execution/Service/RapProductionService.php | 854 | Execution |
| Recettes/Correspondants/CorrespondantsService.php | 833 | Recettes/Correspondants |
| Imports/Service/IgReglementsTvaService.php | 823 | Imports |

`Execution/Support/ExecutionDepensesCalcul.php` (1386 l.) est déjà une classe de calcul pure : le découpage ne la concerne pas.


**Front en miroir** (étape 6, après le back). Proposition de regroupement des fichiers de `portails/Sof/api/` :

| Dossier cible | Fichiers actuels |
|---|---|
| `api/commun/` | `endpoints.ts` (scindé par domaine), `page-donnees.ts`, `oracle-live.ts`, `periode-en-cours.ts` et `periode-en-cours/`, `validation.ts`, `contexte-requetes.ts` |
| `api/imports/` | `imports.ts`, `imports-formats.ts`, `import-extraction.ts`, `extractions.ts`, `extractions-sync.ts`, `depot-excel.ts`, `dc-*.ts` (3), `ig-*.ts` (5) |
| `api/recettes/` | `recettes-douanieres*.ts` (2), `recettes-petrolieres*.ts` (2), `recettes-fiscales.ts`, `recettes-impots.ts`, `recettes-tva.ts`, `tva.ts`, `recap-beac.ts`, `correspondants.ts`, `appuis-emprunts.ts` |
| `api/depenses/` | `depenses.ts`, `depenses-automatisees.ts`, `depenses-manuelles.ts` |
| `api/execution/` | `execution.ts` et `execution/`, `rapProduction.ts` |
| `api/srot/` | `srot.ts` et `srot/`, `analyses.ts`, `ajustements.ts`, `rd-model.ts` |
| `api/rapports/` | `rapports.ts` |
| `api/referentiels/` | `referentiel.ts`, `referentiels-parametrables.ts` |
| `api/parametrage/` | `parametrage.ts` |

Les pages restent dans `pages/<domaine>/`.

**Réalisé (`5f4d5cc3`)**, avec un écart par rapport au modèle `endpoints/keys/queries/types/index` :
- **Un module par zone d'API.** Les modules ont été déplacés tels quels dans leur dossier de domaine. Les fusionner en un seul fichier par domaine aurait produit des fichiers de plus de 1 000 lignes (imports : environ 1 100, recettes : environ 1 300), et les types restent déclarés à côté des fonctions qui les utilisent.
- **`endpoints.ts` par domaine.** Le `endpoints.ts` global est scindé en un fichier par domaine (`ENDPOINTS_<DOMAINE>`), et chaque URL est rangée avec les modules qui l'utilisent. Les valeurs sont inchangées.
- **Clés et requêtes.** Il y a un `keys.ts` et un `queries.ts` là où des pages utilisent TanStack Query : `commun` (période en cours), `execution` et `srot`.
- **`index.ts` par domaine.** Il réexporte tous les modules et sert de point d'entrée public. Les imports existants visent le module précis, ce qui garde des `vi.mock` ciblés.

## 6. Tableau de correspondance complet

### Commun (transverse SOF)

| Ancien chemin | Nouveau chemin | Domaine | Page front | Motif |
|---|---|---|---|---|
| Controller/JournalAuditController.php | Commun/Audit/JournalAuditController.php | Commun/Audit | — | préfixe d'URL / pages |
| Repository/JournalAuditRepository.php | Commun/Audit/JournalAuditRepository.php | Commun/Audit | — (pas de page dédiée : JournalAuditController) | entité |
| Service/JournalAuditService.php | Commun/Audit/JournalAuditService.php | Commun/Audit | — (pas de page dédiée : JournalAuditController) | brief |
| Repository/HorsSrotValeurRepository.php | Commun/Consolidation/HorsSrotValeurRepository.php | Commun/Consolidation | 7 pages (recettes, rapports) | écrit par Rapports et Recettes/Tva |
| Repository/LigneFlecheeRepository.php | Commun/Consolidation/LigneFlecheeRepository.php | Commun/Consolidation | 22 pages (recettes, srot, depenses, imports, rapports) | écrit par 7 services de 4 domaines |
| Repository/MontantMensuelRepository.php | Commun/Consolidation/MontantMensuelRepository.php | Commun/Consolidation | 28 pages (recettes, srot, execution, rapports, depenses, parametrage) + transverse | écrit par 7 services de 5 domaines |
| Attribute/PeriodeActive.php | Commun/Http/Attribute/PeriodeActive.php | Commun/Http | 4 pages (imports, depenses, recettes) + transverse | brief |
| Attribute/PlageActive.php | Commun/Http/Attribute/PlageActive.php | Commun/Http | 19 pages (execution, recettes, srot, imports) + transverse | brief |
| Http/PeriodeActiveValueResolver.php | Commun/Http/PeriodeActiveValueResolver.php | Commun/Http | transverse (résolveur d'argument) | brief |
| Http/PlageActiveValueResolver.php | Commun/Http/PlageActiveValueResolver.php | Commun/Http | transverse (résolveur d'argument) | brief |
| Support/OracleExtractionParallele.php | Commun/Oracle/OracleExtractionParallele.php | Commun/Oracle | 5 pages (execution) + transverse | brief |
| Controller/OracleLectureController.php | Commun/Oracle/OracleLectureController.php | Commun/Oracle | via composants Oracle | préfixe d'URL / pages |
| Service/OracleLectureDirecteService.php | Commun/Oracle/OracleLectureDirecteService.php | Commun/Oracle | via composants Oracle | brief |
| Repository/ScriptPoolSof.php | Commun/Oracle/ScriptPoolSof.php | Commun/Oracle | 26 pages (imports, recettes, srot, execution) + transverse | brief |
| Support/SofOracleLignesCache.php | Commun/Oracle/SofOracleLignesCache.php | Commun/Oracle | 11 pages (srot, execution, imports) + transverse | brief |
| Support/SofPageOracleCatalogue.php | Commun/Oracle/SofPageOracleCatalogue.php | Commun/Oracle | 5 pages (execution, depenses) | catalogue des lectures Oracle des pages |
| Controller/PageDonneesController.php | Commun/Page/Controller/PageDonneesController.php | Commun/Page | transverse (16 pages Oracle) | préfixe d'URL / pages |
| Repository/OracleSnapshotRepository.php | Commun/Page/Repository/OracleSnapshotRepository.php | Commun/Page | 7 pages (recettes, srot, imports) + transverse | entité |
| Repository/PageActualisationRepository.php | Commun/Page/Repository/PageActualisationRepository.php | Commun/Page | transverse | entité |
| Repository/PageSnapshotRepository.php | Commun/Page/Repository/PageSnapshotRepository.php | Commun/Page | 5 pages (execution, depenses) | entité |
| Service/Page/PageActualisationService.php | Commun/Page/Service/PageActualisationService.php | Commun/Page | transverse | brief |
| Service/Page/PageMetierBridge.php | Commun/Page/Service/PageMetierBridge.php | Commun/Page | transverse | brief |
| Service/Page/PageSnapshotLecteur.php | Commun/Page/Service/PageSnapshotLecteur.php | Commun/Page | 5 pages (execution, depenses) | brief |
| Controller/ExerciceController.php | Commun/Periode/Controller/ExerciceController.php | Commun/Periode | transverse | préfixe d'URL / pages |
| Controller/PeriodeController.php | Commun/Periode/Controller/PeriodeController.php | Commun/Periode | transverse | préfixe d'URL / pages |
| Controller/PeriodeCouranteController.php | Commun/Periode/Controller/PeriodeCouranteController.php | Commun/Periode | — | préfixe d'URL / pages |
| Controller/PeriodeEnCoursController.php | Commun/Periode/Controller/PeriodeEnCoursController.php | Commun/Periode | Dashboard | préfixe d'URL / pages |
| Controller/ValidationPeriodeController.php | Commun/Periode/Controller/ValidationPeriodeController.php | Commun/Periode | rapports/Publications, srot/Publications, srot/ValidationCloture | préfixe d'URL / pages |
| Service/Exception/ExerciceIntrouvableException.php | Commun/Periode/Exception/ExerciceIntrouvableException.php | Commun/Periode | transverse, — | brief |
| Service/Exception/PeriodeIntrouvableException.php | Commun/Periode/Exception/PeriodeIntrouvableException.php | Commun/Periode | transverse, — | brief |
| Repository/ExerciceRepository.php | Commun/Periode/Repository/ExerciceRepository.php | Commun/Periode | 6 pages (srot, referentiels) + transverse | entité |
| Repository/PeriodeRepository.php | Commun/Periode/Repository/PeriodeRepository.php | Commun/Periode | 44 pages (recettes, srot, imports, execution, rapports, depenses) + transverse | entité |
| Repository/PointAttentionRepository.php | Commun/Periode/Repository/PointAttentionRepository.php | Commun/Periode | Dashboard | entité |
| Service/ControlesValidationService.php | Commun/Periode/Service/ControlesValidationService.php | Commun/Periode | rapports/Publications, srot/Publications, srot/ValidationCloture | utilisé par ValidationPeriodeService |
| Service/ExerciceClotureOuvertureService.php | Commun/Periode/Service/ExerciceClotureOuvertureService.php | Commun/Periode | transverse | brief |
| Service/ExerciceService.php | Commun/Periode/Service/ExerciceService.php | Commun/Periode | transverse | brief |
| Service/PeriodeEnCoursService.php | Commun/Periode/Service/PeriodeEnCoursService.php | Commun/Periode | Dashboard | brief |
| Service/PeriodeService.php | Commun/Periode/Service/PeriodeService.php | Commun/Periode | transverse, — | brief |
| Service/PublicationDocumentService.php | Commun/Periode/Service/PublicationDocumentService.php | Commun/Periode | rapports/Publications, srot/Publications, srot/ValidationCloture | utilisé par ValidationPeriodeService |
| Service/ValidationPeriodeService.php | Commun/Periode/Service/ValidationPeriodeService.php | Commun/Periode | rapports/Publications, srot/Publications, srot/ValidationCloture | brief |
| Support/ControlesEquilibre.php | Commun/Periode/Support/ControlesEquilibre.php | Commun/Periode | rapports/Publications, srot/Publications, srot/ValidationCloture | utilisé par ControlesValidationService, ValidationPeriodeService |
| Support/Recette/ComparateurRecette.php | Commun/Recette/ComparateurRecette.php | Commun/Recette | admin/RecettePage | recette fonctionnelle (rejeu) |
| Support/Recette/CriteresRecetteLecteur.php | Commun/Recette/CriteresRecetteLecteur.php | Commun/Recette | admin/RecettePage | recette fonctionnelle (rejeu) |
| Controller/RecetteController.php | Commun/Recette/RecetteController.php | Commun/Recette | admin/RecettePage | préfixe d'URL / pages |
| Service/Recette/RecetteRejouerService.php | Commun/Recette/RecetteRejouerService.php | Commun/Recette | admin/RecettePage | recette fonctionnelle (rejeu) |
| Support/LigneImportUtilitaire.php | Commun/Support/LigneImportUtilitaire.php | Commun/Support | 4 pages (execution) | brief |
| Support/Montant.php | Commun/Support/Montant.php | Commun/Support | 29 pages (recettes, srot, execution, depenses, parametrage, imports) + transverse | brief |
| Support/PlageCle.php | Commun/Support/PlageCle.php | Commun/Support | — (aucune référence) | brief |
| Support/PlageDates.php | Commun/Support/PlageDates.php | Commun/Support | 19 pages (execution, recettes, srot, imports) + transverse | brief |
| Service/Exception/TraitementDiffereIntrouvableException.php | Commun/TraitementDiffere/Exception/TraitementDiffereIntrouvableException.php | Commun/TraitementDiffere | transverse | phase 4 |
| Controller/TraitementDiffereController.php | Commun/TraitementDiffere/TraitementDiffereController.php | Commun/TraitementDiffere | transverse (12 lectures Oracle différées) | préfixe d'URL / pages |
| Service/TraitementDiffere/TraitementDiffereService.php | Commun/TraitementDiffere/TraitementDiffereService.php | Commun/TraitementDiffere | transverse | phase 4 |

### Imports

| Ancien chemin | Nouveau chemin | Domaine | Page front | Motif |
|---|---|---|---|---|
| Controller/DcRapTvaController.php | Imports/Controller/DcRapTvaController.php | Imports | imports/RapTvaDc | préfixe d'URL / pages |
| Controller/DcReglementsOrdonnancesController.php | Imports/Controller/DcReglementsOrdonnancesController.php | Imports | imports/ReglementsOrdonnancesDc | préfixe d'URL / pages |
| Controller/DcReglementsTvaController.php | Imports/Controller/DcReglementsTvaController.php | Imports | imports/ReglementsTvaDc | préfixe d'URL / pages |
| Controller/DepotExcelController.php | Imports/Controller/DepotExcelController.php | Imports | via composants d'import | préfixe d'URL / pages |
| Controller/IgAvancesBudgetController.php | Imports/Controller/IgAvancesBudgetController.php | Imports | imports/AvancesBudgetIg | préfixe d'URL / pages |
| Controller/IgCreditsDeleguesController.php | Imports/Controller/IgCreditsDeleguesController.php | Imports | imports/CreditsDeleguesIg | préfixe d'URL / pages |
| Controller/IgOperationDouanesController.php | Imports/Controller/IgOperationDouanesController.php | Imports | imports/ComptesDouanes, ExtractionsPage ; recettes/RapprochementDouanesMois, VueAnnuelleDouanes | préfixe d'URL / pages |
| Controller/IgOperationPetroleController.php | Imports/Controller/IgOperationPetroleController.php | Imports | imports/ComptesPetrole (+ composants partagés) | préfixe d'URL / pages |
| Controller/IgReglementsTvaController.php | Imports/Controller/IgReglementsTvaController.php | Imports | imports/ReglementsTvaIg | préfixe d'URL / pages |
| Controller/ImportFormatController.php | Imports/Controller/ImportFormatController.php | Imports | transverse (17 pages d'import) | préfixe d'URL / pages |
| Controller/LotImportController.php | Imports/Controller/LotImportController.php | Imports | imports/ExtractionsPage | préfixe d'URL / pages |
| Repository/AnomalieImportRepository.php | Imports/Repository/AnomalieImportRepository.php | Imports | imports/ExtractionsPage | entité |
| Repository/BalanceLigneRepository.php | Imports/Repository/BalanceLigneRepository.php | Imports | — (chargé via repositoryClass) | entité |
| Repository/DcCdelRepository.php | Imports/Repository/DcCdelRepository.php | Imports | — (chargé via repositoryClass) | entité |
| Repository/DcMandatRepository.php | Imports/Repository/DcMandatRepository.php | Imports | 7 pages (recettes, imports) | entité |
| Repository/DcOrdonnanceViseeRepository.php | Imports/Repository/DcOrdonnanceViseeRepository.php | Imports | — (chargé via repositoryClass) | entité |
| Repository/DcRapLigneRepository.php | Imports/Repository/DcRapLigneRepository.php | Imports | — (chargé via repositoryClass) | entité |
| Repository/DcReglementRepository.php | Imports/Repository/DcReglementRepository.php | Imports | imports/ReglementsOrdonnancesDc, depenses/DepensesAutomatiseesPage, imports/ExtractionsPage | entité |
| Repository/IgDeversementRepository.php | Imports/Repository/IgDeversementRepository.php | Imports | — (chargé via repositoryClass) | entité |
| Repository/IgOperationRepository.php | Imports/Repository/IgOperationRepository.php | Imports | 20 pages (recettes, imports, depenses) | entité |
| Repository/LotImportRepository.php | Imports/Repository/LotImportRepository.php | Imports | 32 pages (recettes, imports, srot, depenses, rapports) + transverse | entité |
| Repository/MontantSaisiCompteRepository.php | Imports/Repository/MontantSaisiCompteRepository.php | Imports | 9 pages (recettes, imports) | entité |
| Service/BalanceImportService.php | Imports/Service/BalanceImportService.php | Imports | — (aucune référence) | aucune référence |
| Service/DcReglementsOrdonnancesService.php | Imports/Service/DcReglementsOrdonnancesService.php | Imports | imports/ReglementsOrdonnancesDc | partagé : Imports, Imports/Extraction |
| Service/DcReglementsTvaService.php | Imports/Service/DcReglementsTvaService.php | Imports | imports/RapTvaDc, imports/ReglementsTvaDc | partagé : Imports, Imports/Extraction |
| Service/DepotExcelTemporaireService.php | Imports/Service/DepotExcelTemporaireService.php | Imports | via composants d'import | partagé : Imports, Imports/Format |
| Service/IgAvancesBudgetService.php | Imports/Service/IgAvancesBudgetService.php | Imports | imports/AvancesBudgetIg | partagé : Imports, Imports/Extraction |
| Service/IgCreditsDeleguesService.php | Imports/Service/IgCreditsDeleguesService.php | Imports | imports/CreditsDeleguesIg | partagé : Imports, Imports/Extraction |
| Service/IgOperationDouanesService.php | Imports/Service/IgOperationDouanesService.php | Imports | 4 pages (imports, recettes) | partagé : Imports, Imports/Extraction |
| Service/IgOperationPetroleService.php | Imports/Service/IgOperationPetroleService.php | Imports | imports/ComptesPetrole | partagé : Imports, Imports/Extraction |
| Service/IgReglementsTvaService.php | Imports/Service/IgReglementsTvaService.php | Imports | imports/ReglementsTvaIg | partagé : Imports, Imports/Extraction |
| Service/LotAffichageResolver.php | Imports/Service/LotAffichageResolver.php | Imports | — (aucune référence) | aucune référence |
| Service/LotImportService.php | Imports/Service/LotImportService.php | Imports | imports/ExtractionsPage | contrôleur homonyme ; partagé : Imports, Recettes/Beac, Recettes/Correspondants |
| Service/LotLignesApercuService.php | Imports/Service/LotLignesApercuService.php | Imports | imports/ExtractionsPage | utilisé par LotImportController |
| Service/LotRemplacementService.php | Imports/Service/LotRemplacementService.php | Imports | 14 pages (imports, recettes) | majoritaire (Imports 5, Imports/Format 1, Recettes/Correspondants 1, Recettes/Beac 1) |
| Support/CleDoublonXrgv.php | Imports/Support/CleDoublonXrgv.php | Imports | imports/ReglementsOrdonnancesDc | utilisé par DcReglementsOrdonnancesService |
| Controller/ExtractionController.php | Imports/Extraction/Controller/ExtractionController.php | Imports/Extraction | imports/ExtractionsPage, srot/Equilibre, ResumeSrot, SituationResumee, SoldesGestion | préfixe d'URL / pages |
| Repository/ExtractionElementRepository.php | Imports/Extraction/Repository/ExtractionElementRepository.php | Imports/Extraction | — (chargé via repositoryClass) | entité |
| Repository/ExtractionLancementRepository.php | Imports/Extraction/Repository/ExtractionLancementRepository.php | Imports/Extraction | 5 pages (srot, imports) | entité |
| Repository/SofSyncActiviteRepository.php | Imports/Extraction/Repository/SofSyncActiviteRepository.php | Imports/Extraction | — (chargé via repositoryClass) | entité |
| Service/DcCdelService.php | Imports/Extraction/Service/DcCdelService.php | Imports/Extraction | 5 pages (srot, imports) | utilisé par ExtractionOrchestrateurService |
| Service/DcOrdonnancesViseesService.php | Imports/Extraction/Service/DcOrdonnancesViseesService.php | Imports/Extraction | 5 pages (srot, imports) | utilisé par ExtractionOrchestrateurService |
| Service/DcRapService.php | Imports/Extraction/Service/DcRapService.php | Imports/Extraction | 5 pages (srot, imports) | utilisé par ExtractionOrchestrateurService |
| Service/ExtractionAssurerService.php | Imports/Extraction/Service/ExtractionAssurerService.php | Imports/Extraction | 5 pages (srot, imports) | brief |
| Service/ExtractionOrchestrateurService.php | Imports/Extraction/Service/ExtractionOrchestrateurService.php | Imports/Extraction | 5 pages (srot, imports) | brief |
| Service/ExtractionSyncService.php | Imports/Extraction/Service/ExtractionSyncService.php | Imports/Extraction | 5 pages (srot, imports) | brief |
| Service/IgDeversementsService.php | Imports/Extraction/Service/IgDeversementsService.php | Imports/Extraction | 5 pages (srot, imports) | utilisé par ExtractionOrchestrateurService |
| Service/IgMouvementsFondsService.php | Imports/Extraction/Service/IgMouvementsFondsService.php | Imports/Extraction | 5 pages (srot, imports) + transverse | utilisé par ExtractionOrchestrateurService |
| Service/IgRecettesFiscalesService.php | Imports/Extraction/Service/IgRecettesFiscalesService.php | Imports/Extraction | 5 pages (srot, imports) | utilisé par ExtractionOrchestrateurService |
| Service/ImportLotWriter.php | Imports/Extraction/Service/ImportLotWriter.php | Imports/Extraction | 5 pages (srot, imports) + transverse | majoritaire (Imports/Extraction 6, Imports 1, Recettes/Fiscales 1) |
| Extraction/CategorieExtraction.php | Imports/Extraction/Support/CategorieExtraction.php | Imports/Extraction | 5 pages (srot, imports) | brief |
| Extraction/DomaineExtraction.php | Imports/Extraction/Support/DomaineExtraction.php | Imports/Extraction | 5 pages (srot, imports) | brief |
| Extraction/ExtractionDefinition.php | Imports/Extraction/Support/ExtractionDefinition.php | Imports/Extraction | 5 pages (srot, imports) | brief |
| Extraction/ExtractionRegistry.php | Imports/Extraction/Support/ExtractionRegistry.php | Imports/Extraction | 5 pages (srot, imports) + transverse | brief |
| Support/ExtractionVerrou.php | Imports/Extraction/Support/ExtractionVerrou.php | Imports/Extraction | — (aucune référence) | brief |
| Support/PeriodeImportResolver.php | Imports/Extraction/Support/PeriodeImportResolver.php | Imports/Extraction | 5 pages (srot, imports) + transverse | majoritaire (Imports/Extraction 6, Imports 1, Recettes/Fiscales 1) |
| Extraction/PeriodeParDefaut.php | Imports/Extraction/Support/PeriodeParDefaut.php | Imports/Extraction | 24 pages (recettes, execution, srot, imports) + transverse | brief |
| Extraction/PorteeExtraction.php | Imports/Extraction/Support/PorteeExtraction.php | Imports/Extraction | 5 pages (srot, imports) | brief |
| Extraction/SourceExtraction.php | Imports/Extraction/Support/SourceExtraction.php | Imports/Extraction | 5 pages (srot, imports) | brief |
| Import/ColonneDefinition.php | Imports/Format/ColonneDefinition.php | Imports/Format | via composants d'import, transverse | brief |
| Import/ControleEnTetesImport.php | Imports/Format/ControleEnTetesImport.php | Imports/Format | via composants d'import, transverse | brief |
| Import/EnteteNormaliseur.php | Imports/Format/EnteteNormaliseur.php | Imports/Format | via composants d'import, transverse | brief |
| Import/Enum/ModeFeuilleImport.php | Imports/Format/Enum/ModeFeuilleImport.php | Imports/Format | via composants d'import, transverse | brief |
| Import/Enum/TypeColonneImport.php | Imports/Format/Enum/TypeColonneImport.php | Imports/Format | via composants d'import, transverse | brief |
| Import/Enum/UniteMontantImport.php | Imports/Format/Enum/UniteMontantImport.php | Imports/Format | transverse | brief |
| Import/FormatImportDefinition.php | Imports/Format/FormatImportDefinition.php | Imports/Format | transverse | brief |
| Import/FormatImportRegistry.php | Imports/Format/FormatImportRegistry.php | Imports/Format | transverse | brief |
| Import/Formats/AbstractFormatDefinition.php | Imports/Format/Formats/AbstractFormatDefinition.php | Imports/Format | transverse | brief |
| Import/Formats/FormatDgiMode.php | Imports/Format/Formats/FormatDgiMode.php | Imports/Format | transverse | brief |
| Import/Formats/FormatF1.php | Imports/Format/Formats/FormatF1.php | Imports/Format | transverse | brief |
| Import/Formats/FormatF10.php | Imports/Format/Formats/FormatF10.php | Imports/Format | transverse | brief |
| Import/Formats/FormatF13.php | Imports/Format/Formats/FormatF13.php | Imports/Format | transverse | brief |
| Import/Formats/FormatF14Avant.php | Imports/Format/Formats/FormatF14Avant.php | Imports/Format | transverse | brief |
| Import/Formats/FormatF14Bop.php | Imports/Format/Formats/FormatF14Bop.php | Imports/Format | transverse | brief |
| Import/Formats/FormatF2.php | Imports/Format/Formats/FormatF2.php | Imports/Format | transverse | brief |
| Import/Formats/FormatF3.php | Imports/Format/Formats/FormatF3.php | Imports/Format | transverse | brief |
| Import/Formats/FormatF4.php | Imports/Format/Formats/FormatF4.php | Imports/Format | transverse | brief |
| Import/Formats/FormatF5.php | Imports/Format/Formats/FormatF5.php | Imports/Format | transverse | brief |
| Import/Formats/FormatF6.php | Imports/Format/Formats/FormatF6.php | Imports/Format | transverse | brief |
| Import/Formats/FormatF7.php | Imports/Format/Formats/FormatF7.php | Imports/Format | transverse | brief |
| Import/Formats/FormatF8.php | Imports/Format/Formats/FormatF8.php | Imports/Format | transverse | brief |
| Import/Formats/FormatF9Rcdd.php | Imports/Format/Formats/FormatF9Rcdd.php | Imports/Format | transverse | brief |
| Import/Formats/FormatFicheCompte.php | Imports/Format/Formats/FormatFicheCompte.php | Imports/Format | transverse | brief |
| Import/Formats/FormatGAgios.php | Imports/Format/Formats/FormatGAgios.php | Imports/Format | transverse | brief |
| Import/Formats/FormatGCovid.php | Imports/Format/Formats/FormatGCovid.php | Imports/Format | transverse | brief |
| Import/Formats/FormatGDette.php | Imports/Format/Formats/FormatGDette.php | Imports/Format | transverse | brief |
| Import/Formats/FormatGFacilites.php | Imports/Format/Formats/FormatGFacilites.php | Imports/Format | transverse | brief |
| Import/Formats/FormatGPersonnel.php | Imports/Format/Formats/FormatGPersonnel.php | Imports/Format | transverse | brief |
| Import/Formats/FormatGTitres.php | Imports/Format/Formats/FormatGTitres.php | Imports/Format | transverse | brief |
| Import/Formats/FormatGrilleCommune.php | Imports/Format/Formats/FormatGrilleCommune.php | Imports/Format | transverse | brief |
| Import/ImportApercuCache.php | Imports/Format/ImportApercuCache.php | Imports/Format | transverse | brief |
| Import/ImportExcelDispatch.php | Imports/Format/ImportExcelDispatch.php | Imports/Format | transverse | brief |
| Import/ImportExcelMoteur.php | Imports/Format/ImportExcelMoteur.php | Imports/Format | transverse | brief |
| Import/ImportLotStubService.php | Imports/Format/ImportLotStubService.php | Imports/Format | transverse | brief |
| Import/LecteurFichierExcelImport.php | Imports/Format/LecteurFichierExcelImport.php | Imports/Format | via composants d'import, transverse | brief |
| Import/ModeleExcelGenerateur.php | Imports/Format/ModeleExcelGenerateur.php | Imports/Format | transverse | brief |

### Recettes

| Ancien chemin | Nouveau chemin | Domaine | Page front | Motif |
|---|---|---|---|---|
| Repository/RapprochementRepository.php | Recettes/RapprochementRepository.php | Recettes | 9 pages (recettes, imports) + transverse | écrit par RapprochementService |
| Service/RapprochementService.php | Recettes/RapprochementService.php | Recettes | 7 pages (recettes) | partagé : Recettes/Douanes, Recettes/Petrole |
| Repository/RecetteRepository.php | Recettes/RecetteRepository.php | Recettes | — (chargé via repositoryClass) | entité Recette (racine de la DiscriminatorMap) |
| Controller/AppuisAvancesEmpruntsController.php | Recettes/AppuisEmprunts/AppuisAvancesEmpruntsController.php | Recettes/AppuisEmprunts | recettes/AppuisAvancesEmprunts | préfixe d'URL / pages |
| Service/AppuisAvancesEmpruntsService.php | Recettes/AppuisEmprunts/AppuisAvancesEmpruntsService.php | Recettes/AppuisEmprunts | recettes/AppuisAvancesEmprunts | utilisé par AppuisAvancesEmpruntsController |
| Support/AppuisEmpruntsCorrespondance.php | Recettes/AppuisEmprunts/AppuisEmpruntsCorrespondance.php | Recettes/AppuisEmprunts | recettes/AppuisAvancesEmprunts | utilisé par AppuisAvancesEmpruntsService |
| Controller/RecapBeacController.php | Recettes/Beac/RecapBeacController.php | Recettes/Beac | imports/ComptesPetrole, recettes/RecapBeac (+ composants) | préfixe d'URL / pages |
| Repository/RecapBeacRepository.php | Recettes/Beac/RecapBeacRepository.php | Recettes/Beac | 7 pages (recettes, imports) | écrit par RecapBeacService |
| Service/RecapBeacService.php | Recettes/Beac/RecapBeacService.php | Recettes/Beac | 6 pages (recettes, imports) | service du contrôleur homonyme |
| Repository/CorrespondantMouvementRepository.php | Recettes/Correspondants/CorrespondantMouvementRepository.php | Recettes/Correspondants | 4 pages (imports, depenses, recettes) + transverse | écrit par CorrespondantsService |
| Service/CorrespondantsService.php | Recettes/Correspondants/CorrespondantsService.php | Recettes/Correspondants | imports/CorrespondantsDsi, recettes/Correspondants | utilisé par RecettesCorrespondantsPagesController, ServiceCorrespondantsController |
| Controller/RecettesCorrespondantsPagesController.php | Recettes/Correspondants/RecettesCorrespondantsPagesController.php | Recettes/Correspondants | imports/CorrespondantsDsi, recettes/Correspondants | préfixe d'URL / pages |
| Controller/ServiceCorrespondantsController.php | Recettes/Correspondants/ServiceCorrespondantsController.php | Recettes/Correspondants | imports/CorrespondantsDsi, recettes/Correspondants | préfixe d'URL / pages |
| Repository/CompteDouaneRepository.php | Recettes/Douanes/CompteDouaneRepository.php | Recettes/Douanes | 10 pages (recettes, imports, srot) | entité |
| Controller/RecettesDouanieresController.php | Recettes/Douanes/RecettesDouanieresController.php | Recettes/Douanes | imports/ExtractionsPage, srot/RecettesDouanieres | préfixe d'URL / pages |
| Controller/RecettesDouanieresPagesController.php | Recettes/Douanes/RecettesDouanieresPagesController.php | Recettes/Douanes | recettes/RapprochementDouanesMois, VueAnnuelleDouanes | préfixe d'URL / pages |
| Service/RecettesDouanieresService.php | Recettes/Douanes/RecettesDouanieresService.php | Recettes/Douanes | imports/ExtractionsPage, srot/RecettesDouanieres | contrôleur homonyme ; partagé : Imports, Recettes, Recettes/Douanes |
| Service/VueAnnuelleDouanesService.php | Recettes/Douanes/VueAnnuelleDouanesService.php | Recettes/Douanes | recettes/RapprochementDouanesMois, recettes/VueAnnuelleDouanes | utilisé par RecettesDouanieresPagesController |
| Controller/DgiDrhpController.php | Recettes/Fiscales/Controller/DgiDrhpController.php | Recettes/Fiscales | recettes/DrhpMontant | préfixe d'URL / pages |
| Controller/ImpotsSaisieController.php | Recettes/Fiscales/Controller/ImpotsSaisieController.php | Recettes/Fiscales | recettes/ImpotsSaisie | préfixe d'URL / pages |
| Controller/RecettesFiscalesPagesController.php | Recettes/Fiscales/Controller/RecettesFiscalesPagesController.php | Recettes/Fiscales | recettes/FiscalesAppariement, FiscalesMode | préfixe d'URL / pages |
| Repository/RecetteFiscaleModeRepository.php | Recettes/Fiscales/Repository/RecetteFiscaleModeRepository.php | Recettes/Fiscales | recettes/FiscalesAppariement, recettes/FiscalesMode | entité |
| Service/DgiDrhpService.php | Recettes/Fiscales/Service/DgiDrhpService.php | Recettes/Fiscales | recettes/DrhpMontant | utilisé par DgiDrhpController |
| Service/DgiRapprochementService.php | Recettes/Fiscales/Service/DgiRapprochementService.php | Recettes/Fiscales | — (aucune référence) | aucune référence |
| Service/ImpotsSaisieService.php | Recettes/Fiscales/Service/ImpotsSaisieService.php | Recettes/Fiscales | recettes/ImpotsSaisie | utilisé par ImpotsSaisieController |
| Service/RecettesFiscalesAppariementService.php | Recettes/Fiscales/Service/RecettesFiscalesAppariementService.php | Recettes/Fiscales | recettes/FiscalesAppariement, recettes/FiscalesMode | utilisé par RecettesFiscalesPagesController |
| Service/RecettesFiscalesModeService.php | Recettes/Fiscales/Service/RecettesFiscalesModeService.php | Recettes/Fiscales | recettes/FiscalesAppariement, recettes/FiscalesMode | utilisé par DgiRapprochementService, RecettesFiscalesPagesController |
| Support/Dgi/DrhpMontantsReference.php | Recettes/Fiscales/Support/DrhpMontantsReference.php | Recettes/Fiscales | recettes/DrhpMontant, admin/RecettePage | utilisé par DgiDrhpService |
| Support/ImpotsNomenclature.php | Recettes/Fiscales/Support/ImpotsNomenclature.php | Recettes/Fiscales | recettes/ImpotsSaisie | utilisé par ImpotsSaisieService |
| Support/Dgi/RapprochementDgiMoteur.php | Recettes/Fiscales/Support/RapprochementDgiMoteur.php | Recettes/Fiscales | — (aucune référence) | aucune référence |
| Support/RecettesFiscalesDgiVersement.php | Recettes/Fiscales/Support/RecettesFiscalesDgiVersement.php | Recettes/Fiscales | recettes/FiscalesAppariement, recettes/FiscalesMode | utilisé par DgiRapprochementService, RecettesFiscalesModeService |
| Support/RecettesImpotsFiltres.php | Recettes/Fiscales/Support/RecettesImpotsFiltres.php | Recettes/Fiscales | recettes/FiscalesAppariement, recettes/FiscalesMode | utilisé par RecettesFiscalesAppariementService |
| Controller/RecettesPetrolieresController.php | Recettes/Petrole/Controller/RecettesPetrolieresController.php | Recettes/Petrole | srot/RecettesPetrolieres | préfixe d'URL / pages |
| Controller/RecettesPetrolieresPagesController.php | Recettes/Petrole/Controller/RecettesPetrolieresPagesController.php | Recettes/Petrole | recettes/ConsolidationPetrole, DetailParSociete, QualificationTransferts, RapprochementDrphp, RecapBeac | préfixe d'URL / pages |
| Repository/QualificationTransfertRepository.php | Recettes/Petrole/Repository/QualificationTransfertRepository.php | Recettes/Petrole | 7 pages (recettes) | écrit par QualificationTransfertService |
| Service/ConsolidationPetroleService.php | Recettes/Petrole/Service/ConsolidationPetroleService.php | Recettes/Petrole | 5 pages (recettes) | utilisé par RecettesPetrolieresPagesController |
| Service/DetailParSocieteService.php | Recettes/Petrole/Service/DetailParSocieteService.php | Recettes/Petrole | 5 pages (recettes) | utilisé par RecettesPetrolieresPagesController |
| Service/QualificationTransfertService.php | Recettes/Petrole/Service/QualificationTransfertService.php | Recettes/Petrole | 5 pages (recettes) | utilisé par RecettesPetrolieresPagesController |
| Service/RecettesPetrolieresService.php | Recettes/Petrole/Service/RecettesPetrolieresService.php | Recettes/Petrole | srot/RecettesPetrolieres | utilisé par QualificationTransfertService, RecettesPetrolieresController |
| Controller/RecettesTvaPagesController.php | Recettes/Tva/RecettesTvaPagesController.php | Recettes/Tva | recettes/TvaRap, TvaRapprochement, TvaRemboursements, TvaSyntheseTofe | préfixe d'URL / pages |
| Repository/TauxChangeRepository.php | Recettes/Tva/TauxChangeRepository.php | Recettes/Tva | 4 pages (recettes) | écrit et lu par TvaRecettesService |
| Controller/TvaController.php | Recettes/Tva/TvaController.php | Recettes/Tva | srot/RapTva, RemboursementsTvaDc, RemboursementsTvaIg | préfixe d'URL / pages |
| Service/TvaOracleService.php | Recettes/Tva/TvaOracleService.php | Recettes/Tva | srot/RapTva, srot/RemboursementsTvaDc, srot/RemboursementsTvaIg | utilisé par TvaController |
| Repository/TvaRapprochementRepository.php | Recettes/Tva/TvaRapprochementRepository.php | Recettes/Tva | 4 pages (recettes) | entité |
| Service/TvaRecettesService.php | Recettes/Tva/TvaRecettesService.php | Recettes/Tva | 4 pages (recettes) | utilisé par RecettesTvaPagesController |

### Dépenses

| Ancien chemin | Nouveau chemin | Domaine | Page front | Motif |
|---|---|---|---|---|
| Controller/DepensesAutomatiseesController.php | Depenses/Controller/DepensesAutomatiseesController.php | Depenses | depenses/DepensesAutomatiseesPage | préfixe d'URL / pages |
| Controller/DepensesController.php | Depenses/Controller/DepensesController.php | Depenses | srot/EtatsLiquidation | préfixe d'URL / pages |
| Controller/DepensesManuellesController.php | Depenses/Controller/DepensesManuellesController.php | Depenses | depenses/manuelles/* | préfixe d'URL / pages |
| Repository/DepenseRepository.php | Depenses/Repository/DepenseRepository.php | Depenses | — (chargé via repositoryClass) | entité |
| Service/DepensesAutomatiseesService.php | Depenses/Service/DepensesAutomatiseesService.php | Depenses | depenses/DepensesAutomatiseesPage | utilisé par DepensesAutomatiseesController |
| Service/DepensesManuellesService.php | Depenses/Service/DepensesManuellesService.php | Depenses | depenses/manuelles/* | utilisé par DepensesManuellesController |
| Service/DepensesOracleService.php | Depenses/Service/DepensesOracleService.php | Depenses | srot/EtatsLiquidation | utilisé par DepensesAutomatiseesService, DepensesController |
| Support/ClassementCreditDelegue.php | Depenses/Support/ClassementCreditDelegue.php | Depenses | depenses/DepensesAutomatiseesPage | brief (crédits délégués) |
| Support/DepensesManuellesDefinition.php | Depenses/Support/DepensesManuellesDefinition.php | Depenses | depenses/manuelles/* | utilisé par DepensesManuellesService |
| Support/ImputationsCalculEngine.php | Depenses/Support/ImputationsCalculEngine.php | Depenses | depenses/manuelles/* | utilisé par DepensesManuellesService |
| Support/ImputationsModele.php | Depenses/Support/ImputationsModele.php | Depenses | depenses/manuelles/* | utilisé par DepensesManuellesDefinition, DepensesManuellesService |
| Support/LotsCumules.php | Depenses/Support/LotsCumules.php | Depenses | depenses/DepensesAutomatiseesPage | utilisé par DepensesAutomatiseesService |

### Exécution

| Ancien chemin | Nouveau chemin | Domaine | Page front | Motif |
|---|---|---|---|---|
| Controller/ExecutionBudgetaireController.php | Execution/Controller/ExecutionBudgetaireController.php | Execution | execution/AnalyseRap, ExecutionDepenses, ResumeExecution, SituationRap | préfixe d'URL / pages |
| Controller/ExecutionDepensesProductionController.php | Execution/Controller/ExecutionDepensesProductionController.php | Execution | execution/* | préfixe d'URL / pages |
| Controller/RapProductionController.php | Execution/Controller/RapProductionController.php | Execution | execution/ProductionRap, ResumeExecution | préfixe d'URL / pages |
| Controller/ResumeExecutionController.php | Execution/Controller/ResumeExecutionController.php | Execution | execution/* | préfixe d'URL / pages |
| Repository/ExecutionDepensesProductionRepository.php | Execution/Repository/ExecutionDepensesProductionRepository.php | Execution | execution/* | entité |
| Repository/RapProductionLigneRepository.php | Execution/Repository/RapProductionLigneRepository.php | Execution | execution/ProductionRap, execution/ResumeExecution | entité |
| Repository/RapProductionRepository.php | Execution/Repository/RapProductionRepository.php | Execution | execution/ProductionRap, execution/ResumeExecution, execution/* | entité |
| Repository/ResumeExecutionProductionRepository.php | Execution/Repository/ResumeExecutionProductionRepository.php | Execution | execution/* | entité |
| Service/CalculRapService.php | Execution/Service/CalculRapService.php | Execution | transverse | brief (calcul RAP) ; utilisé par ExclusionRapService |
| Service/ExecutionDepensesProductionService.php | Execution/Service/ExecutionDepensesProductionService.php | Execution | execution/* | utilisé par ExecutionDepensesProductionController |
| Service/ExecutionDepensesService.php | Execution/Service/ExecutionDepensesService.php | Execution | 4 pages (execution) | utilisé par ExecutionBudgetaireController, ExecutionDepensesProductionService |
| Service/ExecutionRapService.php | Execution/Service/ExecutionRapService.php | Execution | 4 pages (execution) | utilisé par ExecutionBudgetaireController |
| Service/RapClasseurBrutWriter.php | Execution/Service/RapClasseurBrutWriter.php | Execution | execution/ProductionRap, execution/ResumeExecution | utilisé par RapProductionService |
| Service/RapClasseurFinalWriter.php | Execution/Service/RapClasseurFinalWriter.php | Execution | execution/ProductionRap, execution/ResumeExecution | utilisé par RapProductionService |
| Service/RapExtractionsApercuService.php | Execution/Service/RapExtractionsApercuService.php | Execution | 4 pages (execution) | utilisé par ExecutionBudgetaireController |
| Service/RapProductionService.php | Execution/Service/RapProductionService.php | Execution | execution/ProductionRap, execution/ResumeExecution | utilisé par ExecutionDepensesService, ExecutionRapService, RapProductionController |
| Service/RapSituationService.php | Execution/Service/RapSituationService.php | Execution | execution/ProductionRap, execution/ResumeExecution | utilisé par RapClasseurBrutWriter, RapClasseurFinalWriter, RapProductionService |
| Service/ResumeExecutionService.php | Execution/Service/ResumeExecutionService.php | Execution | execution/* | utilisé par ResumeExecutionController |
| Support/CalculRapFiltres.php | Execution/Support/CalculRapFiltres.php | Execution | transverse, parametrage/* | brief (calcul RAP) ; règles fixes RAP |
| Support/ExecutionAgreagatsComparateur.php | Execution/Support/ExecutionAgreagatsComparateur.php | Execution | — (ComparerExecutionAgreagatCommand) | commande de comparaison |
| Support/ExecutionDepensesCalcul.php | Execution/Support/ExecutionDepensesCalcul.php | Execution | 4 pages (execution) | utilisé par ExecutionAgreagatsComparateur, ExecutionDepensesService |
| Support/ExecutionDepensesCatalogue.php | Execution/Support/ExecutionDepensesCatalogue.php | Execution | 4 pages (execution) | utilisé par ExecutionDepensesCalcul, ExecutionDepensesService |
| Support/ExecutionDepensesOracleMapper.php | Execution/Support/ExecutionDepensesOracleMapper.php | Execution | 4 pages (execution) | utilisé par ExecutionDepensesService |
| Support/ExecutionDepensesParametres.php | Execution/Support/ExecutionDepensesParametres.php | Execution | 4 pages (execution) | utilisé par ExecutionAgreagatsComparateur, ExecutionDepensesCalcul, ExecutionDepensesSe… |
| Support/ExecutionDotations.php | Execution/Support/ExecutionDotations.php | Execution | 10 pages (srot, execution, depenses) | majoritaire (Execution 4, Depenses 1, Srot 1) |
| Support/ExecutionRapCalcul.php | Execution/Support/ExecutionRapCalcul.php | Execution | 4 pages (execution) | utilisé par ExecutionDotations, ExecutionRapService, RapSituationService |
| Support/RapSyntheseBuilder.php | Execution/Support/RapSyntheseBuilder.php | Execution | 4 pages (execution) | utilisé par ExecutionRapService, RapSituationService |
| Support/ResumeExecutionCatalogue.php | Execution/Support/ResumeExecutionCatalogue.php | Execution | execution/* | utilisé par ResumeExecutionService |

### SROT

| Ancien chemin | Nouveau chemin | Domaine | Page front | Motif |
|---|---|---|---|---|
| Controller/AjustementsController.php | Srot/Controller/AjustementsController.php | Srot | AjustementsManuels | préfixe d'URL / pages |
| Controller/AnalysesController.php | Srot/Controller/AnalysesController.php | Srot | srot/analyses/useAnalysePage | préfixe d'URL / pages |
| Controller/RdModelCumulController.php | Srot/Controller/RdModelCumulController.php | Srot | srot/DepensesConsolidees, RecettesConsolidees | préfixe d'URL / pages |
| Controller/SrotController.php | Srot/Controller/SrotController.php | Srot | srot/Equilibre, FicheDepotsCut, ResumeSrot, SituationResumee, SoldesGestion | préfixe d'URL / pages |
| Repository/FicheDepotLigneRepository.php | Srot/Repository/FicheDepotLigneRepository.php | Srot | 5 pages (srot) | écrit par FicheDepotsService |
| Repository/FicheDepotValeurRepository.php | Srot/Repository/FicheDepotValeurRepository.php | Srot | — (chargé via repositoryClass) | fiche de dépôts |
| Repository/OperationAjustementRepository.php | Srot/Repository/OperationAjustementRepository.php | Srot | 4 pages (execution) + transverse | écrit par AjustementsService |
| Repository/SrotArchiveRepository.php | Srot/Repository/SrotArchiveRepository.php | Srot | 8 pages (srot, rapports) | brief |
| Repository/SrotPublicationRepository.php | Srot/Repository/SrotPublicationRepository.php | Srot | rapports/Publications, srot/Publications, srot/ValidationCloture | brief |
| Service/AjustementsService.php | Srot/Service/AjustementsService.php | Srot | AjustementsManuels | utilisé par AjustementsController |
| Service/Analyses/AnalysesService.php | Srot/Service/AnalysesService.php | Srot | srot/analyses/useAnalysePage | utilisé par AnalysesController |
| Service/FicheDepotsService.php | Srot/Service/FicheDepotsService.php | Srot | 5 pages (srot) | utilisé par SrotController, SrotSituationService |
| Service/RdModelCumulService.php | Srot/Service/RdModelCumulService.php | Srot | srot/DepensesConsolidees, srot/RecettesConsolidees | contrôleur homonyme ; partagé : Depenses, Recettes/AppuisEmprunts, Recettes/Corresponda… |
| Service/SrotSituationService.php | Srot/Service/SrotSituationService.php | Srot | 5 pages (srot) | brief |
| Support/AjustementsNomenclature.php | Srot/Support/AjustementsNomenclature.php | Srot | AjustementsManuels | utilisé par AjustementsService |
| Support/Analyses/AnalyseLignesSeed.php | Srot/Support/AnalyseLignesSeed.php | Srot | srot/analyses/useAnalysePage | utilisé par AnalysesService |
| Support/Analyses/AnalyseMontantIndex.php | Srot/Support/AnalyseMontantIndex.php | Srot | srot/analyses/useAnalysePage | utilisé par AnalysesService |
| Support/EquilibreDefinition.php | Srot/Support/EquilibreDefinition.php | Srot | 5 pages (srot) | brief |
| Support/Parametrable/NomenclatureSrotLoader.php | Srot/Support/NomenclatureSrotLoader.php | Srot | srot/DepensesConsolidees, srot/RecettesConsolidees | utilisé seulement par RdModelCumulService |
| Support/Analyses/RecettesAffecteesCalcul.php | Srot/Support/RecettesAffecteesCalcul.php | Srot | srot/analyses/useAnalysePage | utilisé par AnalysesService |
| Support/Analyses/RecettesBudgetairesCalcul.php | Srot/Support/RecettesBudgetairesCalcul.php | Srot | srot/analyses/useAnalysePage | utilisé par AnalysesService |
| Support/SrotAgregats.php | Srot/Support/SrotAgregats.php | Srot | 15 pages (srot, execution, rapports) | brief |

### Rapports

| Ancien chemin | Nouveau chemin | Domaine | Page front | Motif |
|---|---|---|---|---|
| Controller/RapportsController.php | Rapports/Controller/RapportsController.php | Rapports | rapports/ExecutionDgbfip, FicheSrot, TableauDeBord | préfixe d'URL / pages |
| Repository/RapportCommentaireRepository.php | Rapports/Repository/RapportCommentaireRepository.php | Rapports | rapports/ExecutionDgbfip, rapports/FicheSrot, rapports/TableauDeBord | entité |
| Service/RapportsService.php | Rapports/Service/RapportsService.php | Rapports | rapports/ExecutionDgbfip, rapports/FicheSrot, rapports/TableauDeBord | utilisé par RapportsController |
| Support/Rapports/DgbfipCsvLoader.php | Rapports/Support/DgbfipCsvLoader.php | Rapports | rapports/ExecutionDgbfip, rapports/FicheSrot, rapports/TableauDeBord | utilisé par RapportsService |
| Support/DgbfipRecettesMapping.php | Rapports/Support/DgbfipRecettesMapping.php | Rapports | rapports/ExecutionDgbfip, rapports/FicheSrot, rapports/TableauDeBord | utilisé par RapportsService |
| Support/Rapports/Resume0Grille.php | Rapports/Support/Resume0Grille.php | Rapports | rapports/ExecutionDgbfip, rapports/FicheSrot, rapports/TableauDeBord | utilisé par RapportsService |
| Support/Rapports/TableRapportFiche.php | Rapports/Support/TableRapportFiche.php | Rapports | rapports/ExecutionDgbfip, rapports/FicheSrot, rapports/TableauDeBord | utilisé par RapportsService |
| Support/Rapports/TdbReferenceLoader.php | Rapports/Support/TdbReferenceLoader.php | Rapports | rapports/ExecutionDgbfip, rapports/FicheSrot, rapports/TableauDeBord | utilisé par RapportsService |

### Référentiels

| Ancien chemin | Nouveau chemin | Domaine | Page front | Motif |
|---|---|---|---|---|
| Controller/CodeTofeController.php | Referentiels/Controller/CodeTofeController.php | Referentiels | transverse | préfixe d'URL / pages |
| Controller/CompteExtractionController.php | Referentiels/Controller/CompteExtractionController.php | Referentiels | referentiels/ComptesExtraction | préfixe d'URL / pages |
| Controller/CompteSuiviController.php | Referentiels/Controller/CompteSuiviController.php | Referentiels | transverse | préfixe d'URL / pages |
| Controller/ExclusionRapController.php | Referentiels/Controller/ExclusionRapController.php | Referentiels | transverse | préfixe d'URL / pages |
| Controller/PosteComptableController.php | Referentiels/Controller/PosteComptableController.php | Referentiels | transverse | préfixe d'URL / pages |
| Controller/ReferentielController.php | Referentiels/Controller/ReferentielController.php | Referentiels | transverse | préfixe d'URL / pages |
| Controller/RegleFlechageController.php | Referentiels/Controller/RegleFlechageController.php | Referentiels | transverse | préfixe d'URL / pages |
| Controller/SocietePetroliereController.php | Referentiels/Controller/SocietePetroliereController.php | Referentiels | transverse | préfixe d'URL / pages |
| Controller/TablesFiscalesController.php | Referentiels/Controller/TablesFiscalesController.php | Referentiels | referentiels/TablesFiscales | préfixe d'URL / pages |
| Service/Exception/RubriqueIntrouvableException.php | Referentiels/Exception/RubriqueIntrouvableException.php | Referentiels | transverse, referentiels/ComptesExtraction, imports/ExtractionsPage | rubriques budgétaires |
| Repository/CodeBeacRepository.php | Referentiels/Repository/CodeBeacRepository.php | Referentiels | referentiels/ComptesExtraction | entité |
| Repository/CodeTofeRepository.php | Referentiels/Repository/CodeTofeRepository.php | Referentiels | 4 pages (recettes) + transverse | entité |
| Repository/CompteExtractionRepository.php | Referentiels/Repository/CompteExtractionRepository.php | Referentiels | referentiels/ComptesExtraction | entité |
| Repository/CompteSuiviRepository.php | Referentiels/Repository/CompteSuiviRepository.php | Referentiels | 5 pages (recettes) + transverse | entité |
| Repository/ExclusionRapRepository.php | Referentiels/Repository/ExclusionRapRepository.php | Referentiels | transverse, parametrage/* | entité |
| Repository/PosteComptableRepository.php | Referentiels/Repository/PosteComptableRepository.php | Referentiels | transverse | entité |
| Repository/RubriqueDepenseRepository.php | Referentiels/Repository/RubriqueDepenseRepository.php | Referentiels | srot/DepensesConsolidees, srot/RecettesConsolidees, transverse | entité |
| Repository/RubriqueRecetteRepository.php | Referentiels/Repository/RubriqueRecetteRepository.php | Referentiels | 8 pages (recettes, srot) + transverse | écrit par ReferentielBudgetaireService |
| Repository/SocietePetroliereRepository.php | Referentiels/Repository/SocietePetroliereRepository.php | Referentiels | 12 pages (recettes, imports) + transverse | écrit par SocietePetroliereService |
| Repository/TableFiscaleCompteRepository.php | Referentiels/Repository/TableFiscaleCompteRepository.php | Referentiels | recettes/FiscalesAppariement, recettes/FiscalesMode, referentiels/TablesFiscales | entité |
| Repository/TableFiscaleLigneRepository.php | Referentiels/Repository/TableFiscaleLigneRepository.php | Referentiels | recettes/FiscalesAppariement, recettes/FiscalesMode, referentiels/TablesFiscales | entité |
| Service/CodeBeacService.php | Referentiels/Service/CodeBeacService.php | Referentiels | referentiels/ComptesExtraction | utilisé par CompteExtractionController |
| Service/CodeTofeService.php | Referentiels/Service/CodeTofeService.php | Referentiels | transverse | utilisé par CodeTofeController |
| Service/CompteExtractionService.php | Referentiels/Service/CompteExtractionService.php | Referentiels | referentiels/ComptesExtraction | utilisé par CompteExtractionController |
| Service/CompteSuiviService.php | Referentiels/Service/CompteSuiviService.php | Referentiels | transverse | utilisé par CompteSuiviController |
| Service/ComptesExtractionProvider.php | Referentiels/Service/ComptesExtractionProvider.php | Referentiels | 10 pages (recettes, imports) | référentiel des comptes d'extraction |
| Service/ExclusionRapService.php | Referentiels/Service/ExclusionRapService.php | Referentiels | transverse | utilisé par ExclusionRapController |
| Service/FlechageDeterministeService.php | Referentiels/Service/FlechageDeterministeService.php | Referentiels | 11 pages (recettes, execution, depenses, imports) + transverse | brief (fléchage) |
| Service/PosteComptableService.php | Referentiels/Service/PosteComptableService.php | Referentiels | transverse | utilisé par PosteComptableController |
| Service/ReferentielBudgetaireService.php | Referentiels/Service/ReferentielBudgetaireService.php | Referentiels | transverse | utilisé par ReferentielController |
| Service/RegleFlechageService.php | Referentiels/Service/RegleFlechageService.php | Referentiels | transverse | utilisé par RegleFlechageController |
| Service/ReprendreReferentielService.php | Referentiels/Service/ReprendreReferentielService.php | Referentiels | — (ReprendreReferentielCommand) | commande de reprise |
| Service/SocietePetroliereService.php | Referentiels/Service/SocietePetroliereService.php | Referentiels | transverse | utilisé par SocietePetroliereController |
| Service/TablesFiscalesService.php | Referentiels/Service/TablesFiscalesService.php | Referentiels | referentiels/TablesFiscales | utilisé par TablesFiscalesController |
| Support/ComptesExtractionSeed.php | Referentiels/Support/ComptesExtractionSeed.php | Referentiels | 14 pages (recettes, srot, imports) + transverse | référentiel des comptes d'extraction |
| Support/ComptesPetroleReferentiel.php | Referentiels/Support/ComptesPetroleReferentiel.php | Referentiels | 6 pages (recettes, imports) | référentiel des comptes pétrole |
| Support/Flechage/DepensesManuelles.php | Referentiels/Support/Flechage/DepensesManuelles.php | Referentiels | 11 pages (recettes, execution, depenses, imports) + transverse | brief (fléchage) |
| Support/Flechage/TitreAb.php | Referentiels/Support/Flechage/TitreAb.php | Referentiels | — (aucune référence) | brief (fléchage) ; aucune référence |
| Controller/ReferentielParametrableController.php | Referentiels/Parametrable/Controller/ReferentielParametrableController.php | Referentiels/Parametrable | referentiels/parametrables/* | préfixe d'URL / pages |
| Repository/Parametrable/ChaineFlechageRepository.php | Referentiels/Parametrable/Repository/ChaineFlechageRepository.php | Referentiels/Parametrable | referentiels/parametrables/* | moteur des référentiels paramétrables |
| Repository/Parametrable/ImportMappingRepository.php | Referentiels/Parametrable/Repository/ImportMappingRepository.php | Referentiels/Parametrable | — (chargé via repositoryClass) | entité |
| Repository/Parametrable/ReferentielCasTestRepository.php | Referentiels/Parametrable/Repository/ReferentielCasTestRepository.php | Referentiels/Parametrable | — (chargé via repositoryClass) | entité |
| Repository/Parametrable/ReferentielColonneRepository.php | Referentiels/Parametrable/Repository/ReferentielColonneRepository.php | Referentiels/Parametrable | referentiels/parametrables/* | moteur des référentiels paramétrables |
| Repository/Parametrable/ReferentielLigneRepository.php | Referentiels/Parametrable/Repository/ReferentielLigneRepository.php | Referentiels/Parametrable | referentiels/parametrables/* | moteur des référentiels paramétrables |
| Repository/Parametrable/ReferentielRepository.php | Referentiels/Parametrable/Repository/ReferentielRepository.php | Referentiels/Parametrable | referentiels/parametrables/* | moteur des référentiels paramétrables |
| Repository/Parametrable/ReferentielVersionRepository.php | Referentiels/Parametrable/Repository/ReferentielVersionRepository.php | Referentiels/Parametrable | referentiels/parametrables/* | moteur des référentiels paramétrables |
| Service/Parametrable/FlechageParametrableService.php | Referentiels/Parametrable/Service/FlechageParametrableService.php | Referentiels/Parametrable | referentiels/parametrables/* | moteur des référentiels paramétrables |
| Service/Parametrable/NonRegressionService.php | Referentiels/Parametrable/Service/NonRegressionService.php | Referentiels/Parametrable | referentiels/parametrables/* | moteur des référentiels paramétrables |
| Service/Parametrable/ReferentielLecteur.php | Referentiels/Parametrable/Service/ReferentielLecteur.php | Referentiels/Parametrable | referentiels/parametrables/* | moteur des référentiels paramétrables |
| Service/Parametrable/ReferentielStructureService.php | Referentiels/Parametrable/Service/ReferentielStructureService.php | Referentiels/Parametrable | referentiels/parametrables/* | moteur des référentiels paramétrables |
| Service/Parametrable/ReferentielVersionService.php | Referentiels/Parametrable/Service/ReferentielVersionService.php | Referentiels/Parametrable | referentiels/parametrables/* | moteur des référentiels paramétrables |
| Service/Parametrable/ReprendreListesService.php | Referentiels/Parametrable/Service/ReprendreListesService.php | Referentiels/Parametrable | — (ReprendreReferentielParametrableCommand) | commande sof:referentiel-parametrable:reprendre |
| Service/Parametrable/ReprendreReferentielParametrableService.php | Referentiels/Parametrable/Service/ReprendreReferentielParametrableService.php | Referentiels/Parametrable | — (ReprendreReferentielParametrableCommand) | commande de reprise |
| Service/Parametrable/ValidationLigneReferentiel.php | Referentiels/Parametrable/Service/ValidationLigneReferentiel.php | Referentiels/Parametrable | referentiels/parametrables/* | moteur des référentiels paramétrables |
| Support/Parametrable/CatalogueListesSof.php | Referentiels/Parametrable/Support/CatalogueListesSof.php | Referentiels/Parametrable | — (via config) | commande de reprise |
| Support/Parametrable/CelluleCondition.php | Referentiels/Parametrable/Support/CelluleCondition.php | Referentiels/Parametrable | referentiels/parametrables/* | moteur des référentiels paramétrables |
| Support/Parametrable/ChaineFlechageMoteur.php | Referentiels/Parametrable/Support/ChaineFlechageMoteur.php | Referentiels/Parametrable | referentiels/parametrables/* | moteur des référentiels paramétrables |
| Support/Parametrable/CompositionNomenclature.php | Referentiels/Parametrable/Support/CompositionNomenclature.php | Referentiels/Parametrable | srot/DepensesConsolidees, srot/RecettesConsolidees | moteur des référentiels paramétrables |
| Support/Parametrable/DefinitionColonne.php | Referentiels/Parametrable/Support/DefinitionColonne.php | Referentiels/Parametrable | referentiels/parametrables/* | moteur des référentiels paramétrables |
| Support/Parametrable/EtapeChaine.php | Referentiels/Parametrable/Support/EtapeChaine.php | Referentiels/Parametrable | referentiels/parametrables/* | moteur des référentiels paramétrables |
| Support/Parametrable/ExpressionDerivee.php | Referentiels/Parametrable/Support/ExpressionDerivee.php | Referentiels/Parametrable | referentiels/parametrables/* | moteur des référentiels paramétrables |
| Support/Parametrable/LecteurCsvParametrable.php | Referentiels/Parametrable/Support/LecteurCsvParametrable.php | Referentiels/Parametrable | — (via config) | commande de reprise |
| Support/Parametrable/RegleDecision.php | Referentiels/Parametrable/Support/RegleDecision.php | Referentiels/Parametrable | referentiels/parametrables/* | moteur des référentiels paramétrables |
| Support/Parametrable/ResultatApplication.php | Referentiels/Parametrable/Support/ResultatApplication.php | Referentiels/Parametrable | referentiels/parametrables/* | moteur des référentiels paramétrables |
| Support/Parametrable/TableDecision.php | Referentiels/Parametrable/Support/TableDecision.php | Referentiels/Parametrable | referentiels/parametrables/* | moteur des référentiels paramétrables |
| Support/Parametrable/Valeur.php | Referentiels/Parametrable/Support/Valeur.php | Referentiels/Parametrable | rapports/ExecutionDgbfip, rapports/FicheSrot, rapports/TableauDeBord | moteur des référentiels paramétrables |

### Paramétrage

| Ancien chemin | Nouveau chemin | Domaine | Page front | Motif |
|---|---|---|---|---|
| Controller/ExecutionN1Controller.php | Parametrage/Controller/ExecutionN1Controller.php | Parametrage | parametrage/*, execution/ProductionRap | préfixe d'URL / pages |
| Controller/GrilleController.php | Parametrage/Controller/GrilleController.php | Parametrage | parametrage/* | préfixe d'URL / pages |
| Controller/LoiFinancesController.php | Parametrage/Controller/LoiFinancesController.php | Parametrage | parametrage/* | préfixe d'URL / pages |
| Controller/RapAnterieurController.php | Parametrage/Controller/RapAnterieurController.php | Parametrage | parametrage/* | préfixe d'URL / pages |
| Controller/RapParametreController.php | Parametrage/Controller/RapParametreController.php | Parametrage | parametrage/* | préfixe d'URL / pages |
| Repository/GrilleLigneRepository.php | Parametrage/Repository/GrilleLigneRepository.php | Parametrage | — (chargé via repositoryClass) | grille |
| Repository/GrilleRepository.php | Parametrage/Repository/GrilleRepository.php | Parametrage | 6 pages (srot, parametrage) | écrit par GrilleService |
| Repository/GrilleValeurRepository.php | Parametrage/Repository/GrilleValeurRepository.php | Parametrage | — (chargé via repositoryClass) | grille |
| Repository/LfDepenseRepository.php | Parametrage/Repository/LfDepenseRepository.php | Parametrage | — (chargé via repositoryClass) | loi de finances |
| Repository/LfFinancementRepository.php | Parametrage/Repository/LfFinancementRepository.php | Parametrage | — (chargé via repositoryClass) | loi de finances |
| Repository/LfRecetteRepository.php | Parametrage/Repository/LfRecetteRepository.php | Parametrage | — (chargé via repositoryClass) | loi de finances |
| Repository/LfTauxAffectationRepository.php | Parametrage/Repository/LfTauxAffectationRepository.php | Parametrage | — (chargé via repositoryClass) | loi de finances |
| Repository/LoiFinancesRepository.php | Parametrage/Repository/LoiFinancesRepository.php | Parametrage | 14 pages (srot, execution, rapports, parametrage) | écrit par LoiFinancesService |
| Repository/RapAnterieurLigneRepository.php | Parametrage/Repository/RapAnterieurLigneRepository.php | Parametrage | transverse | écrit par RapAnterieurService |
| Repository/RapAnterieurLotRepository.php | Parametrage/Repository/RapAnterieurLotRepository.php | Parametrage | 5 pages (execution, parametrage) + transverse | écrit par RapAnterieurService |
| Repository/RapParametreRepository.php | Parametrage/Repository/RapParametreRepository.php | Parametrage | parametrage/* | écrit par RapParametreService |
| Service/ExecutionN1Service.php | Parametrage/Service/ExecutionN1Service.php | Parametrage | parametrage/*, execution/ProductionRap | utilisé par ExecutionN1Controller |
| Service/GrilleService.php | Parametrage/Service/GrilleService.php | Parametrage | parametrage/* | contrôleur homonyme ; partagé : Depenses, Parametrage |
| Service/LoiFinancesService.php | Parametrage/Service/LoiFinancesService.php | Parametrage | parametrage/* | utilisé par LoiFinancesController |
| Service/RapAnterieurService.php | Parametrage/Service/RapAnterieurService.php | Parametrage | parametrage/* | utilisé par RapAnterieurController |
| Service/RapParametreService.php | Parametrage/Service/RapParametreService.php | Parametrage | parametrage/* | utilisé par RapParametreController |
| Support/RapParametresDefaut.php | Parametrage/Support/RapParametresDefaut.php | Parametrage | parametrage/* | brief (paramètres RAP) |
