# Lecture Oracle — sync fond (remplace Lot 18 assurer bloquant)

Voir **[SYNC-FOND-ORACLE.md](./SYNC-FOND-ORACLE.md)** pour le flux actuel.

## Résumé

- Ouverture page : lecture PostgreSQL locale (`POST /extractions/consulter`)
- Sync périodique : `sof:extraction:planifier-sync` + `messenger:consume async`
- Recharger : `POST /extractions/sync` `{ forcer: true, attendre: true }`
- Snapshot unique (table `sof_lot_import`, sans historique REMPLACE)

## Recette Oracle réel (Williams)

Exercice 2025 — colonne DOMF (1), écart 0 FCFA :

| Groupe | 01→21/11 | 01→30/11 |
|--------|----------|----------|
| Total douane | 25 045 015 811 | 39 226 349 021 |

## Paramètres

- `sof.extraction.fraicheur_minutes` / `sof.extraction.sync_interval_minutes` : 30
- `sof.extraction.timeout_secondes` : 600
