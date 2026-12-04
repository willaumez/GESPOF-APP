# Revue Williams — Situation RAP SQL détail allégé + KPIs

Date : 2026-12-01 · Page Situation des RAP (grille détail inchangée).

## Fichiers

| Fichier | Rôle |
|---------|------|
| `Sql/dc-rap-mode-bop-xrav.sql` | Détail lean XRAV (33 colonnes) |
| `Sql/dc-rap-mode-bop-xrav.baseline.sql` | Forms / baseline (conservé) |
| `Sql/dc-rap-mode-bop-xrav-kpis.sql` | COUNT / SUM RAP / SUM M_BRUT |
| `Sql/dc-situation-credits-delegues-cdel.sql` | Détail lean CDEL (16 colonnes) |
| `Sql/dc-situation-credits-delegues-cdel.baseline.sql` | Forms / baseline |
| `Sql/dc-situation-credits-delegues-cdel-kpis.sql` | COUNT / SUM M_DEL / M_REGL / RAP |

## Allègements (détail)

**XRAV**
- CTE `p` (TOUT / X / TOUT) + `CROSS JOIN` / filtres toujours vrais retirés
- Prédicat `d_emis < fin+1` dupliqué retiré
- **Conservé** : CTE `rap` GROUP BY (répartition ROUND), union R+T, CATEG AGC/TPG/ENT, 33 alias

**CDEL**
- Postes figés `0000` (tous) — branches 0001/0002 retirées
- `EXISTS p_min` → `JOIN p_min`
- 16 colonnes inchangées

## Agrégation (seulement si nécessaire)

- CTE `rap` : répartition montant × ligne DORD (métier)
- KPIs bandeau : SQL `SUM`/`COUNT` sans joins libellés (fallback somme PHP si échec)

Hors scope : roll-up titre / mission / production `Methods.donnees_rap`.

## Vérification (plage topbar, pas l’année entière)

```bash
php bin/console sof:rap:comparer-lean --debut=2022-05-01 --fin=2022-05-31 --empreinte
```

Contrôle : totaux KPI baseline vs lean ; option `--empreinte` pour le détail ligne.

## Points à valider

1. Répartition `ROUND(montant * m_brut / m_brut_ordo)` inchangée
2. CATEG AGC / TPG / ENT
3. Plage `d_emis` : `>= debut` et `< fin+1` ; règlements T avec `d_regl >= fin+1` ou NULL
4. CDEL : exercice = année de la date de fin topbar
5. Export XLSX / Production RAP inchangés (mêmes SQL détail actifs)

## Résultat plage topbar 01/05/2022 → 31/05/2022

| | Baseline | Lean | Gain KPI |
|---|---|---|---|
| XRAV nb / RAP / M_BRUT | 8 135 · 112 923 097 568 · 4 676 062 035 723 | identique | ~489 s → ~3 s |
| XRAV empreinte | — | OK | |
| CDEL nb / M_DEL / M_REGL / RAP | 1 776 · 45 082 258 153 · 53 664 688 267 · −8 582 430 114 | identique | ~251 ms → ~21 ms |
| CDEL empreinte | — | OK | |

Verdict commande : `lean = baseline Forms (totaux KPI + empreinte)`.

## Checklist

- [x] Totaux KPI plage topbar 01/05/2022 → 31/05/2022 OK
- [x] Empreinte détail XRAV + CDEL OK
- [ ] Accusé Williams / date
