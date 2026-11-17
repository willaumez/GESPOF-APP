# SQL obsolètes (doublons VIDR)

Ces fichiers sont des **variantes figées** de la requête générique
`../ig-operations-vidr.sql`, encore référencées par `ScriptPoolSof` pour
les imports historiques (crédits délégués, avances, TVA IG).

| Fichier | Remplacé conceptuellement par |
|---|---|
| `depenses-reglements-credits-delegues.sql` | `ig-operations-vidr.sql` + compte `4742-%` |
| `depenses-avances-budget-etat.sql` | `ig-operations-vidr.sql` + compte `4701-5%` |
| `depenses-avances-budget-poste.sql` | `ig-operations-vidr.sql` + compte `4706-1%` |
| `depenses-reglements-tva-ig.sql` | `ig-operations-vidr.sql` + compte `4781-31` / nature 81 |

Ne pas supprimer tant que `ScriptPoolSof` pointe encore vers les copies
actives à la racine de `Sql/` (mêmes noms, hors `_obsolete`).
