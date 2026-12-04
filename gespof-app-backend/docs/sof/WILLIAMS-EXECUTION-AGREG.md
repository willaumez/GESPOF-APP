# Revue Williams — SQL agrégés Exécution des dépenses

Date : 2026-12-01 · À valider avant de considérer le chemin agrégé comme référence métier.

## Fichiers (nouveaux — détail Forms inchangé)

| Fichier | Rôle |
|---------|------|
| `Sql/execution-xrgv-agreg-titre-gnat.sql` | SUM règlements par titre × G_NAT |
| `Sql/execution-xrgv-agreg-mission-prog.sql` | SUM règlements par mission × prog |
| `Sql/execution-xlop-agreg-titre-gnat.sql` | SUM M_BRUT ordonnances par titre × G_NAT |
| `Sql/execution-xlop-agreg-mission-prog.sql` | SUM M_BRUT par mission × prog |
| `Sql/execution-xrgv-hors-ordonnances.sql` | Détail REG hors XLOP (RAP filtré en PHP) |

Les SQL détail `depenses-reglements-ordonnances-xrgv.sql` et `dc-ordonnances-visees-xlop.sql` restent **actifs** (exports / `dc-xrgv` / `dc-xlop`). Leur texte est recopié en commentaire `/* REQUETE DETAIL CONSERVEE */` dans chaque fichier agrégé.

## Points à valider

1. **Dédup XRGV** : `ROW_NUMBER` sur les 20 colonnes `CleDoublonXrgv` — même effet que le dédoublonnage PHP ?
2. **CATEG = REG** (ou vide) — aligné `filtrerReglements`.
3. **Titre 2 courant** (`:titre2_mode=classeur`) : `TRUNC(NAT/1000) IN (669,663)` ou NAT IN (661103, 661107) ; mode `script` = exclure tout titre 2 EX.
4. **G_NAT** = `TRUNC(NAT/10000)` — aligné `ExecutionDepensesCalcul::gNat`.
5. **XLOP** : `TIT` = code titre ; exercice `:ex` ; M_BRUT relu DORD comme Forms.
6. **Hors-ordos** : anti-join XLOP plage ; RAP antérieurs toujours en PHP.

## Bascule

- `SOF_EXEC_AGREG=1` (défaut) : chemin agrégé
- `SOF_EXEC_AGREG=0` : ancien chemin détail `lireToutes(dc-xrgv/dc-xlop)`

Comparaison unitaire sans Oracle :
- `ExecutionDepensesCalculTest::testDepuisAgregatsOracleAligneTotauxTitreNature`
- `ExecutionAgreagatsComparateurTest` (REG, titre 2, dédup, G_NAT, XLOP)

Comparaison live Oracle (détail Forms vs SQL agrégé) :

```bash
php bin/console sof:execution:comparer-agreg --debut=2025-01-01 --fin=2025-11-30 --mode=classeur -f
```

Réf. métier = agrégation PHP du détail (REG + titre 2 + CleDoublonXrgv).  
Oracle lean = sans ROW_NUMBER ; un écart dédup (~19 l./an) est signalé à part.

## Checklist signature

- [x] Rejeu plage 01/01/2025 → 30/11/2025 : totaux titre×g_nat / mission×prog = détail PHP (env. courante)
- [ ] Export détail XRGV/XLOP inchangé
- [ ] Onglet Hors ordonnances cohérent (échantillon)
- [ ] Accusé de réception Williams / date
- [ ] Rejeu sur Oracle plein volume (~82k XRGV) si l’env. actuelle est un échantillon
