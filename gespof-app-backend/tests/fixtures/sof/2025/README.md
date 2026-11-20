# Fixtures brutes SOF 2025

Les fichiers bruts (extractions, règlements, RAP, suivi des comptes) sont volumineux
et **ne sont pas commités**.

## Où les prendre

Copier depuis le projet métier :

- `brute/`
- `SORT RD/Règlements/`
- `RAP/brute/`
- `Articles Recettes/suivi des comptes/`

vers ce dossier, en conservant l’arborescence mois par mois si possible :

```
tests/fixtures/sof/2025/
  01/ … 11/
  README.md   (ce fichier)
```

Ajouter `tests/fixtures/sof/2025/**` (hors README) au `.gitignore` local si besoin.

## Commande

```bash
php bin/console sof:recette:rejouer --exercice=2025 --jusqu-a=11 --base=recette
```

Sans fichiers bruts, la commande tourne en mode `criteres` (comparaison aux CSV 50–76
et aux critères d’acceptation du lot 16) et documente les étapes d’import sautées.
