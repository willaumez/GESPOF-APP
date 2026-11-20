# Lot 18 — Lecture directe Oracle (socle + pilote douanes)

Branche : `feature/sof-lecture-oracle`

## Flux

```
Page (topbar plage)
  → headers X-SOF-Periode + X-SOF-Date-Debut + X-SOF-Date-Fin
  → POST /api/v1/sof/extractions/assurer { presets, forcer }
  → ExtractionAssurerService (fraîcheur / excel / figé / verrou)
  → ExtractionOrchestrateurService::creerLancement + avancer
  → lots sof_lot_import (mode oracle, apercu éventuel)
  → GET page (ex. rapprochement) via LotAffichageResolver / montantsDomf
```

## Statuts `assurer`

| Statut | Signification |
|--------|----------------|
| `frais` | Lot Oracle récent (&lt; 30 min), pas de nouvel appel |
| `extrait` | Extraction faite, mode enregistré |
| `apercu` | Extraction / affichage hors SROT |
| `en_cours` | Verrou concurrent / lancement en cours |
| `fige` | Période validée / publiée / en contrôle |
| `excel` | Lot fichier prioritaire |
| `fichier` | Preset sans Oracle |
| `erreur` | Oracle KO — dernier lot + message |

## Pilote

Recettes › Douanières › Rapprochement du mois : `useDonneesOracle(["ig-douanes","ig-rusid"])`, sélecteur local retiré, validation refusée en aperçu.

## Recette Oracle réel (Williams)

Exercice 2025 — colonne DOMF (1), écart 0 FCFA :

| Groupe | 01→21/11 | 01→30/11 |
|--------|----------|----------|
| Total douane | 25 045 015 811 | 39 226 649 021 |

*(à joindre après exécution sur Oracle métier)*

## Commandes

- `sof:extraction:purger-apercus` — purge aperçus &gt; 24 h
- Paramètres : `sof.extraction.fraicheur_minutes` (30), `sof.extraction.timeout_secondes` (120)
