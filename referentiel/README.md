# Modèles d'import — Configuration › Référentiels

Fichiers Excel **préremplis** pour l'import depuis le front SOF.

Sources CSV : `gespof-app-backend/resources/sof/referentiel/`

| Fichier | Page | Source |
|---|---|---|
| `nomenclature-srot.xlsx` | Nomenclature SROT (rubriques) | `10-…-recettes.csv` + `11-…-depenses.csv` |
| `comptes-extraction.xlsx` | Comptes d'extraction | `comptes-douanes-petrole.csv` + `20-comptes-petrole-suivis.csv` + seed autres familles |
| `comptes-suivi.xlsx` | Comptes de suivi | Douanes + pétrole (CSV 20) |
| `societes-petrolieres.xlsx` | Sociétés pétrolières | `22-societes-petrolieres.csv` |
| `recettes-petrolieres.xlsx` | Recettes pétrolières (4 feuilles) | Types · Comptes · Sociétés · Sociétés par type |
| `postes-comptables.xlsx` | Postes comptables | `31-postes-comptables-oracle.csv` |
| `codes-tofe.xlsx` | Codes TOFE | référentiel embarqué |
| `exclusions-rap-ordos.xlsx` | Exclusions RAP (ORDOS) | vide (saisie manuelle) |

Convention des feuilles :
- **Feuille données** : ligne 1 = en-têtes exacts ; lignes 2+ = données (importables telles quelles)
- **Feuille Legende** : description des colonnes + source

Régénération (depuis `gespof-app-backend`) :
```text
python resources/sof/referentiel/generer-modeles-import.py          # préremplis depuis CSV
python resources/sof/referentiel/generer-modeles-import.py --vide   # modèles vides
```
