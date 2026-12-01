# Compte rendu — Référentiels d’exécution (PARAMETRAGE v3)

Date : 01/12/2026 · Branche Dev · Doc : `PARAMETRAGE-EXECUTION-DEPENSES.md` v3.

## Périmètre livré

| Référentiel | Lignes seed | Consommation |
|---|---|---|
| `EXEC_TITRES` (+ `TYPE_DEPENSE`) | 6 | Calcul (libellés / squelette) · `typeDepense()` |
| `EXEC_GRANDES_NATURES` | 20 | Calcul (squelette T&N) |
| `EXEC_NATURES_REGLES` | 4 (`TITRE2_CONSERVEE`) | Filtre titre 2 PHP + binds SQL |
| `EXEC_CATEGORIES_REGLES` | 10 | Binds SQL XRGV / XLOP / XRAV |
| `EXEC_IMPUTATIONS_MANUELLES` | 3 | Manuels (+ `jour_fictif_*`) |
| `EXEC_BLOCS` | ~27 | Blocs / trésorerie Service |
| `EXEC_MISSIONS` | 0 (vide) | Libellés surcharge |

Retirés : `EXEC_COLONNES`, `EXEC_CONTROLES` (restent **en code**).

Pas de nouvelle table DB : mécanisme `sof_referentiel*` / versions publiées existant.

## Fichiers principaux

- Catalogue / CSV / reprise : `CatalogueListesSof.php`, `ReprendreListesService.php`, `resources/sof/parametrable/listes/90–96-exec-*.csv`
- Runtime : `ExecutionDepensesContexte(.php)`, `ExecutionDepensesContexteFactory.php`, `ExecutionDepensesParametres.php`, `ExecutionDepensesCalcul.php`, `ExecutionDepensesService.php`
- SQL + binds : `ScriptPoolSof.php`, `execution-xrgv-*.sql`, `depenses-reglements-ordonnances-xrgv.sql`, `dc-ordonnances-visees-xlop.sql`, `dc-rap-mode-bop-xrav*.sql` (marqueur **A VERIFIER PAR WILLIAMS**)
- FE : `menu.ts` (groupe « Référentiels d’exécution », 7 leaves), `DetailReferentielParametrable.tsx` + `GrilleReferentiel.tsx` (Supprimer + validations)
- Doc : `docs/sof/PARAMETRAGE-EXECUTION-DEPENSES.md` (v3)

## Tests automatisés

- `CatalogueListesSofTest` : 7 codes EXEC v3, sans COLONNES/CONTROLES, `TYPE_DEPENSE` présent
- `ExecutionDepensesCalculTest` : libellés SOF, nature retirée → filtre titre 2, `SRC_LF` unique si LF absente, binds seed = valeurs historiques (5000, 450/600, …)

## Recette §7 (30/11/2025) — grille obtenu / attendu

| Test | Attendu | Statut |
|---|---|---|
| Missions totaux (dotation / ord. / règl. / instances / ant.) | montants §7 | À rejouer Oracle + LF (Williams) |
| Restes Ex. / mission 20 / 195 couples / 3 hors LF | §7 | Idem |
| Titres / blocs / hors ordos 7 063 | §7 | Idem |
| Libellé modifié + publié | UI / Excel sans redéploiement | OK code (Factory à date situation) |
| Titre 2 `script` | 37 069 retenus | OK filtre code ; volume Oracle à confirmer |
| GN retirée | ligne « à paramétrer », total inchangé | OK squelette + données |
| LF absente | une seule `SRC_LF` | OK test unitaire |
| Menu 7 entrées + Ajouter / Modifier / Supprimer / Publier | | OK FE |
| Seed `EXEC_CATEGORIES_REGLES` | extractions identiques | OK binds = littéraux historiques |
| Compte ajouté à `COMPTES_HORS_AGC` publié | catégorie changée | OK via binds après publication |
| Brouillon sans effet | | OK lecteur = version publiée |
| Nature retirée `EXEC_NATURES_REGLES` | règlements T2 écartés | OK test unitaire |

## §8 Williams (figé / à confirmer)

1. Libellés missions = LF puis `EXEC_MISSIONS` — **proposé, figé côté code**.
2. Tri missions = texte (classeur) — **proposé, figé**.
3. Marqueurs SQL « A VERIFIER PAR WILLIAMS » sur chaque fichier touché — **fait**.
4. Recette Oracle réelle lots 18–19 + totaux §7 — **à valider sur environnement Williams**.

## Params §6

Conservés / assurés : `exec_categ_reglement`, `exec_titre2_courant`.  
Source de vérité natures titre 2 : `EXEC_NATURES_REGLES` (plus `exec_titre2_natures_conservees` comme source primaire).
