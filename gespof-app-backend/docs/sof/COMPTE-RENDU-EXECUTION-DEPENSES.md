# Compte rendu — Exécution des dépenses + Résumé (prompt 02/12/2026)

Référence situation **30/11/2025** / LFI. Pas de référentiels `EXEC_*`.

## Livré (Lot A)

| Item | Contenu |
|---|---|
| A1 | `SOF_EXEC_AGREG=0` (détail) ; cache empreinte IMPUTATIONS+RAP+LF ; BOM retiré sur `dc-xrgv` / `dc-xlop` détail ; bandeau sources FR |
| A2 | RAP : production brut 31/12/N-1 prioritaire, sinon import ; AVERTISSEMENT date |
| A3 | Manuels = grille `IMPUTATIONS` lignes `l3` / `l42` / `l48`, 1 ligne/mois |
| A4 | Hors ordo hors manuels ; part / Oracle ; Autres Ordonnances (EX≠année) |
| A5–A8 | `ExecutionDepensesCatalogue` ; états T&N (Total→titre→00→G_NAT) ; blocs avances/CDEL/AGC/ajust/trésorerie ; `DIFF_SROT` |
| A9 | Contrôles regroupés (SRC_*, HORS_LF, NAT_VIDE, HORS_ORDO, RESTE_NEGATIF, DIFF_SROT) |
| A10 | Export 10 feuilles ; `snapshotProduction` ; production Messenger (entité `ExecutionDepensesProduction`) |

## Livré (Lot B)

| Item | Contenu |
|---|---|
| B1 | `equilibre()` : prévision = plan sinon exécution (plus LFR÷12) ; solde C = financement − II.2 |
| B2 | Analyses `tirages` / `autres-recettes` via `montant_mensuel` (plus grille zéro) |
| B3–B6 | Page Résumé + production PDF Dompdf (voir service Resume) |

## Tests

- Unitaires `ExecutionDepensesCalculTest` : OK (jeux synthétiques).
- §5.1 / §5.2 chiffrés : **skip** tant que `tests/fixtures/sof/2025-11-30/` absentes.

## SQL touchés

- BOM uniquement sur requêtes détail XLOP/XRGV (`dc-ordonnances-visees-xlop.sql`, `depenses-reglements-ordonnances-xrgv.sql`).
- Chemin agrégé conservé derrière `SOF_EXEC_AGREG=1` jusqu’à `sof:execution:comparer-agreg` = 0 écart.

## Points Williams (§7)

- Règle titre 2 courant : classeur (défaut).
- RAP antérieurs : toutes lignes CRN+ANT.
- Variante résumé : défaut macro ; prévision sans plan = exécution.
