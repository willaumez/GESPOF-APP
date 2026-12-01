# Compte rendu — Exécution des dépenses (SPEC 30/11/2026)

## Fichiers principaux

- `docs/sof/SPEC-EXECUTION-DEPENSES.md`, `ECARTS-EXECUTION-DEPENSES.md`
- `Support/ExecutionDepensesCalcul.php`, `ExecutionDepensesParametres.php`
- `Service/ExecutionDepensesService.php` (Oracle live XRGV/XLOP via `lireToutes`)
- `Service/OracleLectureDirecteService::lireToutes`
- Migration `Version20261130140000` : `mis` / `prog` sur `sof_rap_anterieur_ligne`
- API : `/depenses/sources`, `/controles`, `/export`, pagination hors-ordos, `force`
- FE : `ExecutionDepenses.tsx` (onglets SPEC), `ResumeExecution.tsx` (« à venir »)
- Tests : `CleDoublonXrgvTest`, `ExecutionDepensesCalculTest` (14 OK)

## Décisions §8

- `titre2_courant = classeur` (défaut) ; mode `script` testé unitairement
- RAP antérieurs : toutes les lignes (pas de filtre ANT)
- Restes négatifs : signalés, `blocage_publication = false`

## Restant / suite

- Production versionnée Messenger (calque RAP) : non livrée — calcul live + export Excel
- Ventilation complète avances/CDEL par titre + charges de trésorerie §4.2 (socle blocs SROT en place)
- Reprise RAP antérieurs depuis production brut 31/12/N-1 + import Excel feuille dédiée
- Tests bout-en-bout §6 sur fixtures 30/11/2025 (chiffres de référence)
- SQL XLOP : pas de changement ; à vérifier Williams si filtre `ratt.c_orig`
