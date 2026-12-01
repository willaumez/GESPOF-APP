# Compte rendu — Paramétrage exécution des dépenses

Date : 01/12/2026. Réf. : `PARAMETRAGE-EXECUTION-DEPENSES.md` + `SPEC-EXECUTION-DEPENSES.md`.

## Fichiers principaux

| Zone | Chemins |
|---|---|
| Doc | `docs/sof/PARAMETRAGE-EXECUTION-DEPENSES.md` |
| Catalogue + CSV | `CatalogueListesSof.php` ; `resources/sof/parametrable/listes/90–96-exec-*.csv` |
| Reprise | `ReprendreListesService` (`lignesCsvCatalogue`, params `exec_*`, `POINTS_ATTENTION`) |
| Contexte | `ExecutionDepensesContexte.php`, `ExecutionDepensesContexteFactory.php` |
| Calcul / service | `ExecutionDepensesCalcul.php`, `ExecutionDepensesParametres.php`, `ExecutionDepensesService.php` |
| FE | `ExecutionDepenses.tsx`, `api/execution.ts` |
| Tests | `CatalogueListesSofTest`, `ExecutionDepensesCalculTest` |

## Reprise CLI

```bash
php bin/console sof:referentiel:parametrable:reprendre --listes
```

Idempotent : empreinte identique → version ignorée (pas d’écrasement d’une publication utilisateur).

## Référentiels / paramètres

- `EXEC_TITRES`, `EXEC_GRANDES_NATURES`, `EXEC_MISSIONS` (vide), `EXEC_IMPUTATIONS_MANUELLES`, `EXEC_BLOCS`, `EXEC_COLONNES`, `EXEC_CONTROLES`
- Params : `exec_categ_reglement`, `exec_titre2_courant`, `exec_titre2_natures_conservees`, `exec_tri_missions`, `exec_missions_sans_activite`, `exec_grouper_par_budget`, `exec_taille_page`, `exec_unite_affichage` (+ `jour_fictif_*` / `compat_excel` consommés)

## Tests §7 (état)

| Test | Statut |
|---|---|
| Libellés titres SOF (sans « Titre N · ») | OK (unit) |
| LF absente → une seule SRC_LF, pas HORS_LF | OK (unit) |
| RESTE_NEGATIF + pas de blocage sur reste seul | OK (unit) |
| Titre 2 `script` / `classeur` | OK (unit existant) |
| Missions totaux 30/11/2025, 195 couples, hors ordos 7063 | À jouer en recette Oracle / fixtures (Williams) |
| Revue « aucun libellé métier en dur » dans Calcul | Constantes `TITRES` / `G_NAT_REF` retirées ; repli `ExecutionDepensesContexte::defaut()` aligné CSV |

## §8 — à confirmer Williams

1. Niveaux contrôles §5.7 (proposé : inchangé).
2. Libellés missions : LF puis `EXEC_MISSIONS` puis code (proposé).
3. Tri missions : `texte` (proposé).
4. Regroupement BG / CS : `false` (proposé).

## SQL

Aucune requête Oracle modifiée dans ce lot.
