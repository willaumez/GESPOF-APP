# Lot 19 — Lecture Oracle généralisée

Branche : `feature/sof-lecture-oracle-pages` (depuis lot 18).

## Règle

| Type de page | À l'ouverture | Rafraîchir |
|--------------|---------------|------------|
| Détail par source | `useDonneesOracle(presets)` + `BandeauSourceDonnees` | bouton bandeau |
| Imports (manuel) | topbar seulement, pas d'assurer auto | boutons page |
| Synthèse (SROT, Équilibre…) | `FraicheurSources` (GET statuts, **sans** extraction) | « Mettre à jour les sources » |

## Pages branchées

### Recettes (useDonneesOracle)
| Page | Presets |
|------|---------|
| Rapprochement douanes (lot 18) | ig-douanes, ig-rusid |
| Vue annuelle douanes | ig-douanes, ig-rusid (bandeau aperçu) |
| BEAC | ig-beac |
| Qualification 1812-201 | ig-petrole-1812-201 |
| Consolidation / Sociétés / DRPHP | ig-petrole-comptes, ig-petrole-1812-201 |
| Fiscales appariement | ig-recettes-fiscales |
| TVA rapprochement | ig-tva, dc-xrgm-tva |

### Imports (topbar seulement, extraction manuelle)
AvancesBudgetIg, ComptesDouanes, ComptesPetrole, ReglementsTvaDc, ImportExtractionPage, HistoriqueLots (filtre init topbar).

### Dépenses / exécution / CUT / TVA
| Page | Presets |
|------|---------|
| Règlements ordonnances | dc-xrgv |
| Crédits délégués | ig-cdel-4742, dc-cdel |
| Avances budget | ig-avances-etat, ig-avances-postes |
| Personnel / MONP | ig-rcdd |
| Situation RAP | dc-xrav |
| Par titres | dc-xlop |
| Fiche dépôts CUT | ig-mvm-fe |
| TVA RAP / remboursements | dc-xrgm-tva, dc-xram-tva |

### Synthèse (FraicheurSources, pas d'extraction à l'ouverture)
Résumé SROT, Équilibre, Situation résumée, Soldes de gestion.

## Recette Oracle (Williams, 30/11/2025)

- avances 61 007 424 472 (dont sans code 28 151 526 668)
- CDEL courant 29 428 790 718 / arriéré 3 437 043 454
- XRGV : 19 doublons / 1 187 153 025 ; reste 414 823 503 319
- TVA : 10 appariées / 164 847 149
- pétrole cumul 622 206,6 M
