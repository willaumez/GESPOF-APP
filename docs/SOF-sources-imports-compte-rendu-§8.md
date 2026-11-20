# Compte rendu §8 — Sources imports + configuration SOF

Point de départ : `dd57fe1`. Plan : sources imports + configuration SOF.

## 1. Fichiers / migrations principaux

- **§1** `LotRemplacementService` (garde-fou lot vide) + appelants DC/IG/Correspondants ; alignement pétrole/douanes/BEAC ; test `LotRemplacementServiceTest`.
- **§2** Package `Import/` (formats F1–F14, G-*, DGI-MODE, FICHE-COMPTE), `ImportExcelMoteur`, `ImportFormatController`, `SofImportDepotPage` branché API.
- **§6** `CompteExtraction` + `CodeBeac` + `ComptesExtractionProvider` + CRUD API + page `ComptesExtraction` ; migration `Version20261117120000`.
- **§4–5** SQL Williams copiés ; `ScriptPoolSof` (+3 méthodes) ; services `DcOrdonnancesVisees`, `DcRap`, `DcCdel`, `IgDeversements`, `IgRecettesFiscales`, `IgMouvementsFonds`, `BalanceImport`, `DgiRapprochement` ; orchestrateur branché ; scission grilles `FACILITES` / `AGIOS`.
- SQL fiscales : `(c_nop IN ('N','B') OR dope.c_it = '1812-211')`.

## 2. Catalogue 29 sources (résumé)

| Code | Oracle | Excel | Format | source_lot | Notes |
|---|---|---|---|---|---|
| ig-douanes | oui | oui | F1 | (multi) | Non-régression ; lit référentiel si seedé |
| ig-rusid | oui | oui | F8 | — | Idem |
| ig-beac | oui | oui | F7 | — | Garde-fou lot vide |
| ig-petrole-* | oui | oui | F1 | ig-petrole | Provider + repli 15 couples |
| dgi-rapprochement | non | oui | DGI-MODE | dgi | Remplace dgi-recettes-codes |
| ig-recettes-fiscales | oui* | oui | F1 | ig-fiscal | *requête à vérifier |
| ig-tva / dc-xrgm / dc-xram | oui | oui | F1/F4/F5 | — | Existant |
| dc-xrgv | oui* | oui | F2 | dc-regl | *SQL Williams |
| ig-cdel-4742 | oui | oui | F1 | ig-cdel | Existant |
| dc-cdel | oui* | oui | F6 | dc-cdel | *à vérifier |
| ig-avances-* | oui | oui | F1 | — | Existant |
| ig-rcdd | oui | oui | F9 | ig-deversements | Oracle+Excel |
| liquidatifs / fiches / G-* | non | oui | G-* / FICHE | srv-* | Modèles GESPOF |
| dc-xrav / dc-rap-avant-bop / dc-xlop | oui*/non/oui* | oui | F14/F3 | dc-rap-bop / avant / dc-ordos | Badge requête à vérifier |
| correspondants | non | oui | F10 | srv-correspondants | Moteur commun |
| ig-mvm-fe | oui | oui | F1×3 | srv-mvm-fe | Orchestrateur |
| balance | non | oui | F13 | cpt-balance | BalanceImportService |

`disponible=true` dès Excel ; `oracle_disponible` pilote le bouton Extraire.

## 3. Tests

| Test | Résultat |
|---|---|
| Lot vide ne remplace pas Excel XRGV | OK (5 tests) |
| EnteteNormaliseur / contrôles / aperçu sans écriture | OK |
| Seed pétrole 15 / provider repli | OK |
| Règles RAP négatif / CDEL RAP>0 / M_RAP | OK (unitaires) |
| Tests chiffrés §7.4 (ORDOS/REGL…) | **skip** — fichiers de référence absents du repo |
| Suite SOF PHPUnit | 81 OK / 2 erreurs préexistantes (`ReferentielBudgetairePersistanceTest`, schéma local) |
| `lint:container` | OK |
| `npm run build` | SOF TS clean ; build global encore bloqué par erreurs préexistantes SP/`xlsx-viewer` |

## 4. Constantes migrées vers le référentiel

- Pétrole : `ComptesPetroleReferentiel::FEUILLES` → seed `ComptesExtractionSeed::petrole()` (+ repli runtime).
- Codes BEAC : `typeDepuisCodeBeac()` → table `sof_code_beac` + seed.
- TVA / avances / CDEL / fiscales / MVM / fiches / déversements : seeds dans `ComptesExtractionSeed`.
- Douanes : migration depuis `sof_compte_douane` (code SROT 300).

## 5. Points ouverts

- Formats fiches de comptes et fichiers bruts services (TDP/SMC/SCR) à confirmer avec exemplaires réels.
- Divergence retenues pension 4311-* (classeur) vs 7251-1/2 (manuel) — 7251-1/2 seedés **inactifs**.
- Consommateurs `ExecutionDepenses` / `ExecutionRap` : priorités lot partiellement branchées ; lecture fine des nouvelles entités à durcir après premiers imports.
- Formulaire CRUD complet Comptes d’extraction (UI ajout/édition) : liste + API prêts ; panneau latéral maquette à finaliser.
- Jouer `doctrine:migrations:migrate` (Version20261117120000) sur chaque environnement.
