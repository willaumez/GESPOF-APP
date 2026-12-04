# Lecture Oracle — snapshots locaux

Sync fond / Messenger retirés. Les pages lisent les lots déjà en `sof_lot_import`.

## Résumé

- Affichage : GET métier + lots locaux
- `POST /extractions/consulter` : statuts lecture seule
- `POST /extractions/sync|assurer|executer` : 410 (désactivé)
- Snapshot unique (table `sof_lot_import`)

## Recette Oracle réel (Williams)

Exercice 2025 — colonne DOMF (1), écart 0 FCFA :

| Groupe | 01→21/11 | 01→30/11 |
|--------|----------|----------|
| Total douane | 25 045 015 811 | 39 226 349 021 |

## Paramètres

- `sof.extraction.fraicheur_minutes` : 30
- `sof.extraction.timeout_secondes` : 600
