# Écarts X1–X12 — Exécution des dépenses (SPEC v2 30/11/2026)

Référence : `SPEC-EXECUTION-DEPENSES.md` (v2). Service : `ExecutionDepensesService` + `ExecutionDepensesCalcul`.

| # | Constat | Effet | Statut |
|---|---|---|---|
| X1 | Aucun règlement manuel (intérêts, pensions, solde) | Manque ~1 157 Md dans ordonnancé / règlements | Partiel (grilles) |
| X2 | Tout le titre 2 de l'exercice retiré | Manque ~8,8 Md (règle classeur §3.2) | Corrigé (param) |
| X3 | `CleDoublonXrgv` / `estDoublon` non appliqué ni testé | Doublons comptés | Corrigé |
| X4 | Lots `dc-regl` / `dc-ordos` au lieu d'Oracle plage topbar | Contraire à la lecture directe | Corrigé |
| X5 | Dès qu'XLOP existe, RAP antérieurs remplacés par ordos visées | STATUT_RAP et hors-ordos faux | Corrigé |
| X6 | Blocs avances/CDEL/agences/ajustements incomplets | État par titres faux | En cours |
| X7 | Mission/programme : clé `?` si XLOP, pas de RAP ant. | État missions inutilisable | Partiel |
| X8 | `blocage_publication` si reste négatif | La référence a des restes négatifs : signaler sans bloquer | Corrigé |
| X9 | Charges de trésorerie / financement absentes | Manque ~4 765 Md | En cours |
| X10 | Hors ordonnances limité à 200 ; export à venir | État incomplet | Corrigé (pagination) |
| X11 | Résumé = 6 indicateurs | Pas le document §2.3 (hors lot : page « à venir ») | Hors lot |
| X12 | `DcOrdonnancesViseesService::normaliserOracle` lit `N_ORDO`/`D_ECHE` alors que SQL renvoie `ORDONNANCE`/`ECHEANCE` ; exécution lisait les clés Oracle minuscules | Ordonnance/échéance vides ; hors-ordos = tout le fichier, montants 0 | **Corrigé** (`ExecutionDepensesOracleMapper` §2.2 + X12 import) |

Décisions retenues (§8) : `titre2_courant=classeur` ; RAP antérieurs = toutes les lignes CRN+ANT.
Gate §5.1 : onglet Hors ordonnances sans liste ni KPI si XRGV, XLOP ou RAP antérieurs manquent.
