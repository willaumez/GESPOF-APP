# Modèles d'import — Configuration › Référentiels

Fichiers Excel prêts à remplir pour l'import depuis le front SOF.

| Fichier | Page |
|---|---|
| `nomenclature-srot.xlsx` | Nomenclature SROT (rubriques) |
| `comptes-extraction.xlsx` | Comptes d'extraction |
| `comptes-suivi.xlsx` | Comptes de suivi |
| `societes-petrolieres.xlsx` | Sociétés pétrolières |
| `postes-comptables.xlsx` | Postes comptables |
| `codes-tofe.xlsx` | Codes TOFE |
| `exclusions-rap-ordos.xlsx` | Exclusions RAP (ORDOS) |

Convention des feuilles :
- **Ligne 1** : en-têtes exacts (ne pas renommer)
- **Ligne 2** : exemple de valeurs
- **Ligne 3** : description — à supprimer avant import (ou à ignorer si l'import ne lit que les données)

Régénération : `python resources/sof/referentiel/generer-modeles-import.py` (depuis `gespof-app-backend`).
