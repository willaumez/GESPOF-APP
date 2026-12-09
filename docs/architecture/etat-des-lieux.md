# État des lieux : performance et architecture du module SOF

Relevé du 7 décembre 2026, branche `refacto/perf-architecture-sof` créée depuis `Dev` (commit `cb64700e`).
Ce document sert de référence pour vérifier, phase après phase, qu'aucune régression n'a été introduite.

## 1. Référence technique (avant toute modification)

| Contrôle | Résultat de référence | Fichier |
|---|---|---|
| `debug:router --format=json` | 377 routes, dont 272 sous `/api/v1/sof` | `gespof-app-backend/var/routes-avant.json` |
| `debug:container --types` | OK | `gespof-app-backend/var/services-avant.txt` |
| `lint:container` | OK | `var/reference/lint-container.txt` |
| `doctrine:schema:validate` | Mapping OK, **base désynchronisée** | `var/reference/schema-validate.txt` |
| `doctrine:schema:update --dump-sql` | **192 lignes d'écart préexistantes** (renommages d'index, `sof_categorie_petroliere` absente, `DROP TABLE ligne_fiche_depenses`, valeurs par défaut…) | `var/reference/schema-diff-avant.sql` |
| `doctrine:migrations:status` | 7/7 exécutées, aucune en attente | — |
| `php bin/phpunit` (128 Mo) | **Plantage** : mémoire épuisée dans `FlechageDeterministeTest` (`LecteurCsvParametrable::casTest()`) | — |
| `php -d memory_limit=1G bin/phpunit` | 230 tests, **2 échecs** (`LotRemplacementServiceTest` : statut `ACTIF` au lieu de `REMPLACE`), 1 ignoré | `var/reference/phpunit-avant.txt` |
| `npm run lint` | 0 erreur, 13 avertissements | `var/reference/front-lint-avant.txt` |
| `npx tsc -b` | **4 erreurs** (voir § 9) | `var/reference/front-tsc-avant.txt` |
| `npm test` | 1 fichier, **1 échec** sur 4 (`GrilleReferentiel.test.tsx` : « Found multiple elements with the text: 4 ») | `var/reference/front-test-avant.txt` |
| `npm run build` | Échoue, car il commence par `tsc -b` | — |

Règle adoptée pour la suite : l'écart de schéma (`--dump-sql`) doit rester **identique** à `schema-diff-avant.sql`, en dehors des migrations d'index validées. Les échecs listés ci-dessus ne comptent pas comme des régressions ; leur correction est proposée au § 9.

`scripts/verifier-routes.ps1` compare deux exports de routes sur le contrat HTTP (nom, chemin, méthodes, prérequis, valeurs par défaut), sans tenir compte du FQCN du contrôleur, qui change lors des déplacements.

## 2. Inventaire du module `src/Module/ServiceOperationsFinancieres`

| Dossier | Fichiers | Détail |
|---|---:|---|
| `Controller/` | 61 | tous à plat, 272 routes |
| `Service/` | 101 | 85 à la racine ; `Parametrable/` 8, `Page/` 3, `Exception/` 3, `Analyses/` 1, `Recette/` 1 |
| `Repository/` | 74 | 67 à la racine (dont `ScriptPoolSof`, qui n'est pas un repository Doctrine) ; `Parametrable/` 7 |
| `Support/` | 64 | 37 à la racine ; `Parametrable/` 13, `Analyses/` 4, `Rapports/` 4, `Dgi/` 2, `Flechage/` 2, `Recette/` 2 |
| `Entite/` | 76 | `Referentiel/` 29, `Import/` 13, `Recette/` 11, `Parametrable/` 7… (**non déplacées dans cette mission**) |
| `Import/` | 37 | 11 à la racine ; `Formats/` 23, `Enum/` 3 |
| `Sql/` | 36 | 35 requêtes Oracle + `README.md`. **Utilisé** par `ScriptPoolSof::chargerSql()`, `ExtractionRegistry` (`sqlFile:`) et deux commandes de comparaison |
| `Enum/` | 34 | |
| `Command/` | 16 | |
| `Extraction/` | 7 | |
| `DataFixtures/` | 4 | |
| `Message/`, `MessageHandler/` | 4 + 4 | les 4 productions (RAP brut, RAP final, exécution, résumé) |
| `Attribute/`, `Http/` | 2 + 2 | `#[PeriodeActive]`, `#[PlageActive]` et leurs résolveurs |
| `Data/` | 1 | `compteDouane.json`, **aucune référence trouvée** (§ 8) |
| `EventSubscriber/` | 0 | dossier vide |

### Fichiers de plus de 700 lignes (hors `Entite/` et `Enum/`)

| Lignes | Fichier |
|---:|---|
| 1529 | `Service/ExecutionDepensesService.php` |
| 1386 | `Support/ExecutionDepensesCalcul.php` |
| 1222 | `Service/DepensesAutomatiseesService.php` |
| 1199 | `Service/TvaRecettesService.php` |
| 1106 | `Service/ReprendreReferentielService.php` |
| 1094 | `Service/DcReglementsTvaService.php` |
| 1087 | `Service/DcReglementsOrdonnancesService.php` |
| 1005 | `Service/SrotSituationService.php` |
| 957 | `Service/Page/PageActualisationService.php` |
| 955 | `Service/IgOperationDouanesService.php` |
| 883 | `Service/Parametrable/ReprendreListesService.php` |
| 875 | `Service/IgAvancesBudgetService.php` |
| 857 | `Service/IgOperationPetroleService.php` |
| 852 | `Service/RapProductionService.php` |
| 833 | `Service/CorrespondantsService.php` |
| 823 | `Service/IgReglementsTvaService.php` |
| 795 | `Service/RapprochementService.php` |
| 777 | `Service/IgCreditsDeleguesService.php` |
| 753 | `Service/ExtractionOrchestrateurService.php` |
| 741 | `Service/DepensesManuellesService.php` |
| 725 | `Service/ValidationPeriodeService.php` |
| 717 | `Service/QualificationTransfertService.php` |

Juste en dessous : `Repository/ScriptPoolSof.php` (676), `Service/PeriodeEnCoursService.php` (663), `Extraction/ExtractionRegistry.php` (629).

## 3. Cartographie contrôleurs → front

Le tableau est généré automatiquement à partir de `debug:router` (routes), des constructeurs (services) et du graphe d'imports du front (`portails/Sof/api/*.ts` vers `portails/Sof/pages/**`). « Transverse » signifie que le fichier API est importé par un composant partagé (sélecteur de période, en-tête…) présent sur la plupart des pages.

| Contrôleur | Lignes | Préfixe | Routes | Services injectés | Appelé par (front) | Pages |
|---|---:|---|---:|---|---|---|
| AjustementsController | 101 | `/api/v1/sof/ajustements` | 5 | AjustementsService | api/ajustements.ts | AjustementsManuels.tsx |
| AnalysesController | 51 | `/api/v1/sof/analyses` | 2 | AnalysesService | api/analyses.ts | srot/analyses/useAnalysePage.tsx |
| AppuisAvancesEmpruntsController | 54 | `/api/v1/sof/recettes/appuis-emprunts` | 2 | AppuisAvancesEmpruntsService | api/appuis-emprunts.ts | recettes/AppuisAvancesEmprunts.tsx |
| CodeTofeController | 76 | `/api/v1/sof/referentiel/codes-tofe` | 4 | CodeTofeService | api/referentiel.ts | transverse |
| CompteExtractionController | 191 | `/api/v1/sof/referentiel` | 11 | CodeBeacService, CompteExtractionService | pages/referentiels/ComptesExtraction.tsx | referentiels/ComptesExtraction.tsx |
| CompteSuiviController | 90 | `/api/v1/sof/referentiel/comptes-suivi` | 4 | CompteSuiviService | api/referentiel.ts | transverse |
| DcRapTvaController | 106 | `/api/v1/sof/imports/dc/rap-tva` | 3 | DcReglementsTvaService | api/dc-rap-tva.ts | imports/RapTvaDc.tsx |
| DcReglementsOrdonnancesController | 99 | `/api/v1/sof/imports/dc/reglements` | 3 | DcReglementsOrdonnancesService | api/dc-reglements-ordonnances.ts | imports/ReglementsOrdonnancesDc.tsx |
| DcReglementsTvaController | 100 | `/api/v1/sof/imports/dc/reglements-tva` | 3 | DcReglementsTvaService | api/dc-reglements-tva.ts | imports/ReglementsTvaDc.tsx |
| DepensesAutomatiseesController | 86 | `/api/v1/sof/depenses/automatisees` | 2 | DepensesAutomatiseesService | api/depenses-automatisees.ts | depenses/DepensesAutomatiseesPage.tsx |
| DepensesController | 87 | `/api/v1/sof/depenses` | 5 | DepensesOracleService | api/depenses.ts | srot/EtatsLiquidation.tsx |
| DepensesManuellesController | 102 | `/api/v1/sof/depenses/manuelles` | 5 | DepensesManuellesService | api/depenses-manuelles.ts | depenses/manuelles/* |
| DepotExcelController | 75 | `/api/v1/sof/depot-excel` | 3 | DepotExcelTemporaireService | api/depot-excel.ts | via composants d'import |
| DgiDrhpController | 54 | `/api/v1/sof/recettes/dgi/drhp` | 3 | DgiDrhpService | pages/recettes/DrhpMontant.tsx | recettes/DrhpMontant.tsx |
| ExclusionRapController | 75 | `/api/v1/sof/referentiel/exclusions-rap` | 3 | ExclusionRapService | api/referentiel.ts | transverse |
| ExecutionBudgetaireController | 267 | `/api/v1/sof/execution` | 14 | ExecutionDepensesService, ExecutionRapService, RapExtractionsApercuService | api/execution.ts | execution/AnalyseRap, ExecutionDepenses, ResumeExecution, SituationRap |
| ExecutionDepensesProductionController | 104 | `/api/v1/sof/execution/depenses/productions` | 5 | ExecutionDepensesProductionService | api/execution.ts | execution/* |
| ExecutionN1Controller | 51 | `/api/v1/sof/parametrage/execution-n1` | 2 | ExecutionN1Service | api/parametrage.ts | parametrage/*, execution/ProductionRap.tsx |
| ExerciceController | 122 | `/api/v1/sof/referentiel/exercices` | 8 | ExerciceService | api/referentiel.ts, pages/parametrage/AssistantOuverture.tsx | transverse |
| ExtractionController | 164 | `/api/v1/sof/extractions` | 9 | ExtractionOrchestrateurService, ExtractionSyncService | api/extractions.ts | imports/ExtractionsPage.tsx, srot/Equilibre, ResumeSrot, SituationResumee, SoldesGestion |
| GrilleController | 63 | `/api/v1/sof/parametrage/grilles` | 2 | GrilleService | api/parametrage.ts | parametrage/* |
| IgAvancesBudgetController | 108 | `/api/v1/sof/imports/ig/avances` | 3 | IgAvancesBudgetService | api/ig-avances-budget.ts | imports/AvancesBudgetIg.tsx |
| IgCreditsDeleguesController | 104 | `/api/v1/sof/imports/ig/credits-delegues` | 3 | IgCreditsDeleguesService | api/ig-credits-delegues.ts | imports/CreditsDeleguesIg.tsx |
| IgOperationDouanesController | 83 | `/api/v1/sof/imports/ig/douanes` | 3 | IgOperationDouanesService | api/ig-operations-douanes.ts | imports/ComptesDouanes, ExtractionsPage ; recettes/RapprochementDouanesMois, VueAnnuelleDouanes |
| IgOperationPetroleController | 80 | `/api/v1/sof/imports/ig/petrole/operations` | 3 | IgOperationPetroleService | api/ig-operations-petrole.ts | imports/ComptesPetrole.tsx (+ composants partagés) |
| IgReglementsTvaController | 103 | `/api/v1/sof/imports/ig/reglements-tva` | 3 | IgReglementsTvaService | api/ig-reglements-tva.ts | imports/ReglementsTvaIg.tsx |
| ImportFormatController | 129 | `/api/v1/sof/imports` | 4 | FormatImportRegistry, ImportExcelMoteur, ModeleExcelGenerateur | api/imports-formats.ts | transverse (17 pages d'import) |
| ImpotsSaisieController | 60 | `/api/v1/sof/recettes/impots` | 2 | ImpotsSaisieService | api/recettes-impots.ts | recettes/ImpotsSaisie.tsx |
| JournalAuditController | 38 | `/api/v1/sof/journal-audit` | 1 | JournalAuditService | **aucun** | — |
| LoiFinancesController | 71 | `/api/v1/sof/parametrage/loi-finances` | 3 | LoiFinancesService | api/parametrage.ts | parametrage/* |
| LotImportController | 116 | `/api/v1/sof/imports/lots` | 6 | LotImportService, LotLignesApercuService | api/imports.ts | imports/ExtractionsPage.tsx |
| OracleLectureController | 49 | `/api/v1/sof/oracle-live` | 1 | OracleLectureDirecteService | api/oracle-live.ts | via composants Oracle |
| PageDonneesController | 84 | `/api/v1/sof/pages` | 5 | PageActualisationService | api/page-donnees.ts (via `useDonneesOracle`) | transverse (16 pages Oracle) |
| PeriodeController | 91 | `/api/v1/sof/referentiel/periodes` | 4 | PeriodeService | api/referentiel.ts | transverse |
| PeriodeCouranteController | 40 | `/api/v1/sof/periode-courante` | 1 | PeriodeActiveValueResolver, PeriodeService | **aucun** | — |
| PeriodeEnCoursController | 95 | `/api/v1/sof/periode-en-cours` | 3 | PeriodeEnCoursService | api/periode-en-cours.ts | Dashboard.tsx |
| PosteComptableController | 79 | `/api/v1/sof/referentiel/postes-comptables` | 4 | PosteComptableService | api/referentiel.ts | transverse |
| RapAnterieurController | 53 | `/api/v1/sof/parametrage/rap-anterieurs` | 2 | RapAnterieurService | api/parametrage.ts | parametrage/* |
| RapParametreController | 75 | `/api/v1/sof/parametrage/rap-parametres` | 3 | RapParametreService | api/parametrage.ts | parametrage/* |
| RapProductionController | 184 | `/api/v1/sof/execution/rap/productions` | 9 | RapProductionService | api/rapProduction.ts | execution/ProductionRap.tsx, ResumeExecution.tsx |
| RapportsController | 133 | `/api/v1/sof/rapports` | 7 | RapportsService | api/rapports.ts | rapports/ExecutionDgbfip, FicheSrot, TableauDeBord |
| RdModelCumulController | 118 | `/api/v1/sof/rd-model` | 5 | RdModelCumulService | api/rd-model.ts | srot/DepensesConsolidees, RecettesConsolidees |
| RecapBeacController | 67 | `/api/v1/sof/imports/ig/petrole/recap-beac` | 2 | RecapBeacService | api/recap-beac.ts | imports/ComptesPetrole.tsx, recettes/RecapBeac.tsx (+ composants) |
| RecetteController | 53 | `/api/v1/sof/recette` | 2 | RecetteRejouerService | pages/admin/RecettePage.tsx | admin/RecettePage.tsx |
| RecettesCorrespondantsPagesController | 48 | `/api/v1/sof/recettes/correspondants` | 2 | CorrespondantsService | api/correspondants.ts | imports/CorrespondantsDsi, recettes/Correspondants |
| RecettesDouanieresController | 96 | `/api/v1/sof/recettes-douanieres` | 4 | RecettesDouanieresService | api/recettes-douanieres.ts | imports/ExtractionsPage.tsx, srot/RecettesDouanieres.tsx |
| RecettesDouanieresPagesController | 119 | `/api/v1/sof/recettes/douanieres` | 5 | RapprochementService, VueAnnuelleDouanesService | api/recettes-douanieres-pages.ts | recettes/RapprochementDouanesMois, VueAnnuelleDouanes |
| RecettesFiscalesPagesController | 88 | `/api/v1/sof/recettes/fiscales` | 3 | RecettesFiscalesAppariementService, RecettesFiscalesModeService | api/recettes-fiscales.ts | recettes/FiscalesAppariement, FiscalesMode |
| RecettesPetrolieresController | 106 | `/api/v1/sof/recettes-petrolieres` | 4 | RecettesPetrolieresService | api/recettes-petrolieres.ts | srot/RecettesPetrolieres.tsx |
| RecettesPetrolieresPagesController | 217 | `/api/v1/sof/recettes/petrolieres` | 11 | ConsolidationPetroleService, DetailParSocieteService, QualificationTransfertService, RapprochementService, RecapBeacService | api/recettes-petrolieres-pages.ts | recettes/ConsolidationPetrole, DetailParSociete, QualificationTransferts, RapprochementDrphp, RecapBeac |
| RecettesTvaPagesController | 198 | `/api/v1/sof/recettes/tva` | 9 | TvaRecettesService | api/recettes-tva.ts | recettes/TvaRap, TvaRapprochement, TvaRemboursements, TvaSyntheseTofe |
| ReferentielController | 132 | `/api/v1/sof/referentiel` | 8 | ReferentielBudgetaireService | api/referentiel.ts | transverse |
| ReferentielParametrableController | 398 | `/api/v1/sof/referentiels-parametrables` | 16 | FlechageParametrableService, ReferentielLecteur, ReferentielStructureService, ReferentielVersionService + 4 repositories | api/referentiels-parametrables.ts | referentiels/parametrables/* |
| RegleFlechageController | 66 | `/api/v1/sof/referentiel/regles-flechage` | 3 | RegleFlechageService | api/referentiel.ts | transverse |
| ResumeExecutionController | 101 | `/api/v1/sof/execution/resume/productions` | 5 | ResumeExecutionService | api/execution.ts | execution/* |
| ServiceCorrespondantsController | 68 | `/api/v1/sof/imports/services/correspondants` | 2 | CorrespondantsService | api/correspondants.ts | imports/CorrespondantsDsi, recettes/Correspondants |
| SocietePetroliereController | 89 | `/api/v1/sof/referentiel/societes-petrolieres` | 4 | SocietePetroliereService | api/referentiel.ts | transverse |
| SrotController | 109 | `/api/v1/sof/srot` | 6 | FicheDepotsService, SrotSituationService | api/srot.ts | srot/Equilibre, FicheDepotsCut, ResumeSrot, SituationResumee, SoldesGestion |
| TablesFiscalesController | 63 | `/api/v1/sof/referentiel/tables-fiscales` | 3 | TablesFiscalesService | pages/referentiels/TablesFiscales.tsx | referentiels/TablesFiscales.tsx |
| TvaController | 65 | `/api/v1/sof/tva` | 3 | TvaOracleService | api/tva.ts | srot/RapTva, RemboursementsTvaDc, RemboursementsTvaIg |
| ValidationPeriodeController | 123 | `/api/v1/sof/periodes` | 7 | ValidationPeriodeService | api/validation.ts | rapports/Publications, srot/Publications, srot/ValidationCloture |

## 4. Contrôleurs soupçonnés d'être des doublons

Conclusion : **ce ne sont pas des doublons fonctionnels**. Chaque groupe expose des préfixes d'URL différents et s'appuie sur des services différents. Une fusion ne change rien aux performances : elle obligerait seulement à déplacer le préfixe de classe sur chaque méthode. La recommandation est de les **ranger côte à côte dans le même domaine** (phase 6), sans les fusionner, sauf décision contraire.

| Groupe | Routes | Analyse |
|---|---|---|
| `PeriodeController` | `GET/POST /referentiel/periodes`, `GET/PUT /referentiel/periodes/{id}` | CRUD des périodes (référentiel). |
| `PeriodeCouranteController` | `GET /periode-courante` (`sof_periode_courante`) | **Aucun appel front.** Seule référence : `tests/.../PeriodeActiveValueResolverTest.php`. Candidat à la suppression, ou à la fusion dans `PeriodeEnCoursController` (§ 8). |
| `PeriodeEnCoursController` | `GET /periode-en-cours`, `POST …/periode-suivante`, `PUT …/points-attention` | Synthèse de la période en cours (tableau de bord). |
| `ValidationPeriodeController` | 7 routes sous `/periodes` (contrôles, publier, valider, rouvrir, export) | Validation et publication. |
| `RecettesDouanieresController` / `…PagesController` | `/recettes-douanieres/extraction*` (lectures Oracle) / `/recettes/douanieres/annuelle*`, `/rapprochement*` (pages métier PostgreSQL) | Couches différentes (extraction ou métier). Garder les deux. |
| `RecettesPetrolieresController` / `…PagesController` | `/recettes-petrolieres/extraction/*` (4 GET Oracle) / `/recettes/petrolieres/*` (11 routes métier) | Idem. |
| `ReferentielController` / `ReferentielParametrableController` | `/referentiel/rubriques-{recettes,depenses}*` / `/referentiels-parametrables/*` (16 routes) | Domaines distincts : rubriques ou tables paramétrables versionnées. |
| `ReferentielController` / `CompteExtractionController` | **même préfixe** `/api/v1/sof/referentiel` | Seul vrai partage de préfixe, mais sans conflit (`rubriques-*` ou `comptes-extraction*` et `codes-beac*`). |

## 5. Routes sans appel front identifié

Heuristique : les segments d'URL statiques sont recherchés dans les fichiers front appelants, puis vérifiés par `grep` sur le dépôt (hors `vendor`, `node_modules`, `var` et `dist`). Les URL d'import (`importer-oracle` / `importer-excel`) sont construites par la fabrique `api/import-extraction.ts`, elles sont donc **bien utilisées**.

| Route | Nom | Références trouvées |
|---|---|---|
| `GET /api/v1/sof/journal-audit` | `sof_journal_audit_lister` | aucune hors contrôleur |
| `GET /api/v1/sof/periode-courante` | `sof_periode_courante` | `tests/.../PeriodeActiveValueResolverTest.php`, `docs/sof/LOT18-LECTURE-ORACLE.md` |
| `GET /api/v1/sof/pages/catalogue` | `sof_pages_catalogue` | aucune |
| `POST /api/v1/sof/extractions/{assurer,consulter,sync}` | `sof_extractions_assurer`, `…_consulter`, `…_sync` | aucune côté front |
| `POST /api/v1/sof/referentiel/comptes-extraction/import/apercu` | `sof_comptes_extraction_import_apercu` | aucune côté front |
| `POST /api/v1/sof/depenses/automatisees/{page}/recalculer` | `sof_depenses_automatisees_recalculer` | aucune côté front |
| `POST /api/v1/sof/recettes/dgi/drhp/reference-2025` | `sof_dgi_drhp_ref` | aucune côté front |
| `POST /api/v1/sof/referentiel/exercices/{annee}/rouvrir` | `sof_exercices_rouvrir` | aucune côté front (le front n'appelle que `/periodes/{id}/rouvrir`) |

Ces routes sont **conservées** (règle : aucune URL supprimée). Elles peuvent servir à des scripts, à la recette ou à un usage manuel. Toute suppression demandera ta décision explicite.

## 6. Traitements longs et connexions ouvertes

| Mécanisme | Où | Constat |
|---|---|---|
| Lancement détaché | `Service/Page/PageActualisationService::demarrerEnArrierePlan()` | `cmd /c start /B` sous Windows, `Process::start()` ailleurs. Non portable, et le processus fils peut être tué avec la requête. |
| Messages Messenger en `sync` | `config/packages/messenger.yaml` | Les 4 productions s'exécutent **dans la requête HTTP** et occupent un worker PHP pendant plusieurs minutes. |
| `set_time_limit` | 44 occurrences dans `src/` | **25 dans 13 contrôleurs SOF** (DcRapTva 2, DcReglementsOrdonnances 2, DcReglementsTva 2, Depenses 1, IgAvancesBudget 2, IgCreditsDelegues 2, IgReglementsTva 2, ImportFormat 2, RecettesDouanieres 3, RecettesPetrolieres 4, RecettesPetrolieresPages 1, ServiceCorrespondants 1, Tva 1), 14 dans 12 services SOF, 2 dans des commandes, 3 hors SOF (générateurs Excel SP/SR). |
| Timeouts front | `shared/config/app.ts` | `TIMEOUT` = 120 s, `TIMEOUT_ORACLE` = 600 s (20 usages dans `portails/Sof/api`). |
| Polling | `api/page-donnees.ts::attendreActualisationPage` | Toutes les **800 ms**, jusqu'à 45 min. Également `ActualiserDialog`, `BandeauRechargerDonnees`, `useDonneesOracle`, `ExtractionsPage`. |
| SSE | `ServiceReglement/Controller/FicheDepotController::genererProgress` + `ProgressionService` | Consommé par `portails/Sr/pages/GenererFiche.tsx` (lecture en flux via `fetch`). |
| `useSSE` | `shared/hooks/useSSE.ts` | **Importé nulle part** (0 référence hors du fichier). |
| `symfony/process` | `composer.json` | En `require-dev` seulement, mais utilisé par `PageActualisationService` et `Support/OracleExtractionParallele` : **casse en `composer install --no-dev`**. |

## 7. Coûts fixes par requête API (avant)

| Étape | Requêtes SQL | Source |
|---|---:|---|
| `DefaultAdminBootstrapListener` (`kernel.request`, priorité 2048) | **7** `SELECT utilisateur WHERE matricule = ?` (mesuré au profiler sur 4 requêtes successives) | le drapeau `static $verifie` ne survit pas d'une requête à l'autre sous le php-cgi du Symfony CLI |
| `JwtAuthenticationSuccessListener::onJwtDecoded` → `sessionEstActive()` | 1 `SELECT session_connexion WHERE uuid = ?` (index unique) | |
| `GsrAwareUserProvider::loadUserByIdentifier` | 1 `SELECT utilisateur WHERE (email = ? OR matricule = ?) AND actif` (index uniques) | |
| `PlageActiveValueResolver` (routes SOF avec `#[PlageActive]`) | 1 `SELECT periode …` | |
| `AuditActionListener` (`kernel.terminate`) | écritures sur les requêtes mutantes ; sous php-cgi, le client attend la fin | |

Également : `DATABASE_URL` contient déjà `serverVersion=16` (pas de détection de plateforme). `CORS_ALLOW_ORIGIN` accepte déjà `localhost` et `127.0.0.1` en http et https, sur tous les ports. Les index `utilisateur.email`, `utilisateur.matricule` et `session_connexion.uuid` existent déjà (contraintes uniques).

## 8. Fichiers parasites et candidats à la suppression

Rien n'est supprimé sans ta confirmation.

| Fichier | Suivi git | Preuve | Proposition |
|---|---|---|---|
| `gespof-app-backend/$null` | oui | 146 octets : sortie `psql` (`?column? 1`) en UTF-16, artefact d'une redirection PowerShell `> $null` mal interprétée | supprimer |
| `gespof-app-frontend/components.json.bak` | oui | ne diffère de `components.json` que par 3 alias (`@/shared/components/extend/*` dans le `.bak`) | supprimer |
| `texte.txt` (racine) | oui | note de spécification métier (sections et sous-sections « RECETTES » et « DEPENSES » pour la bibliothèque de sections de la fiche bleue) | **à toi de décider** : supprimer, ou déplacer dans `docs/` |
| `src/Module/ServiceOperationsFinancieres/Data/compteDouane.json` | oui | aucune référence (`grep compteDouane.json` → 0 ; `CompteDouaneFixtures` ne le lit pas) | supprimer, ou garder si c'est une source de vérité manuelle |
| `src/Module/ServiceOperationsFinancieres/EventSubscriber/` | — | dossier vide | supprimer |
| `gespof-app-frontend/src/shared/hooks/useSSE.ts` | oui | 0 importeur | supprimer |
| Variables `.env` `SOF_SYNC_ACTIVITY_WINDOW`, `SOF_SYNC_INTERVAL`, `SOF_ACTIVITY_WRITE_THROTTLE` | `.env` non suivi | 0 référence dans `src/` et `config/` | retirer de `.env` et ne pas les reprendre dans `.env.local.example` |
| `PeriodeCouranteController` | oui | aucun appel front (§ 5) | conserver la route (règle n°3) ; décision reportée |

`Sql/` **n'est pas vide** et est utilisé : il est conservé. `uat.txt` (non suivi) n'est pas touché.

## 9. Défauts préexistants détectés

| Défaut | Impact | Correctif proposé |
|---|---|---|
| `tsc` : `api/execution.ts:429` passe `headers` à `requeteApi`, qui ne connaît pas cette option | En-tête ignoré (sans effet réel, `Content-Type` est déjà envoyé). Bloque `npm run build` | retirer `headers` |
| `tsc` : `pages/srot/ValidationCloture.tsx:124` utilise `Loader2` sans l'importer | **plantage à l'exécution** quand l'indicateur de chargement s'affiche | importer `Loader2` depuis `lucide-react` |
| `tsc` : `DepensesAutomatiseesPage.tsx:213` (conversion de type) et `ExecutionDepenses.tsx:123` (comparaison `=== true` impossible) | build bloqué ; la 2e erreur indique une condition toujours fausse | correctifs de typage minimaux, sans changer le comportement visible |
| Vitest : `GrilleReferentiel.test.tsx` (« multiple elements with the text: 4 ») | test faux, ou composant qui duplique une cellule | analyser, puis corriger le test ou le composant |
| PHPUnit : mémoire épuisée à 128 Mo (`FlechageDeterministeTest`) | la suite ne va pas au bout sans `-d memory_limit` | `<ini name="memory_limit" value="1G"/>` dans `phpunit.dist.xml` |
| PHPUnit : 2 échecs `LotRemplacementServiceTest` | régression métier ou test périmé sur le remplacement de lots | analyser (hors périmètre performance) |
| `Utilisateur::eraseCredentials()` | dépréciation Symfony 7.3+ ; `failOnDeprecation="true"` | `#[\Deprecated]` (phase 1) |
| Schéma désynchronisé (192 lignes) | migrations incomplètes par rapport au mapping (antérieur à cette mission) | hors périmètre : à traiter dans une migration dédiée, sur décision |
