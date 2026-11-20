# GESPOF SOF : écarts d'implémentation et corrections

13/11/2026 · Dépôt `willaumez/GESPOF-APP`, commit `8d285f1` du 13/11/2026 à 14 h 15 (« Publie la refonte Prototype v2… et le cycle SOF Lots 1-9 »). Référence : `SPEC-SOF-agent.md`, exercice 2025, situation au 30/11/2025.

## 1. Synthèse

Les neuf lots existent, mais la SROT produite par GESPOF ne peut pas encore égaler le classeur RD Synthèse.

- **Ce qui est solide.** Référentiels, imports Oracle et Excel, lots et historique, fléchage des règlements et des correspondants, classement des crédits délégués, filtres RAP, ajustements, workflow de validation et de publication.
- **Ce qui fausse les chiffres :**
  - **Trois sources ne sont jamais versées dans la SROT :** les recettes fiscales DGI, les dépenses manuelles et une partie du pétrole. Leurs codes restent à zéro.
  - **Les états de synthèse sont approximés :** la situation résumée et l'Équilibre ne suivent pas les formules du classeur.
  - **Deux règles de fléchage sont fausses.** L'erreur vient de ma spécification, elle est corrigée (voir 2.2).
  - **Les lots cumulés depuis le 1er janvier peuvent être comptés plusieurs fois.**
  - **Les RAP sont calculés à partir des RAP antérieurs**, en attendant l'extraction XRAV, qui n'existe pas encore.
- **Ce qui manque :**
  - 8 requêtes SQL renvoient zéro ligne (`WHERE 1 = 0`) ;
  - 28 pages de l'interface sont encore des maquettes sans API ;
  - les migrations ne s'appliquent pas sur une base vide.

| Gravité | Nombre | Effet |
|---|---|---|
| Bloquant | 9 | Les montants de la SROT, de l'Équilibre ou des RAP sont faux ou nuls |
| Important | 9 | Écart de méthode, état incomplet ou contrôle inopérant |
| Mineur | 7 | Qualité, robustesse, tests |

## 2. Méthode et contrôles chiffrés

### 2.1 Ce qui a été fait

- Lecture du module `src/Module/ServiceOperationsFinancieres` (286 fichiers, environ 40 000 lignes PHP) et des pages React du portail SOF.
- **Tests du dépôt.** 48 tests du module, dont 45 réussis et 3 en échec, tous dus au même problème : ils instancient la classe abstraite `Recette` (E-23). Les tests ont tourné après installation de bcmath et d'une base PostgreSQL locale.
- **Schéma.** Le schéma créé à partir des entités est valide (`doctrine:schema:validate`, `schema:create`). La chaîne de migrations, elle, échoue sur une base vide (E-16).
- **Règles de fléchage.** Les classes `Support/Flechage/*` ont été exécutées sur les lignes du classeur RD Model et comparées aux colonnes calculées par Excel.

### 2.2 Résultats du fléchage contre RD Model

| Contrôle | Résultat | Attendu |
|---|---|---|
| Règlements sur ordonnances, code | 2 338 / 2 338 identiques | 100 % |
| Avances au budget, code + titre + Titre_Bud | **65 / 70** | 100 % |
| Crédits délégués, code (AI / D1) | 1 899 / 1 899 | 100 % |
| Crédits délégués, titre | **1 701 / 1 899** | 100 % |
| Crédits délégués, courant / arriéré (CDEL_IG.xlsx) | 29 428 790 718 / 3 437 043 454 | Identique |
| Correspondants recettes | 360 / 360 | 100 % |
| Correspondants dépenses | 441 / 441 | 100 % |
| Doublons XRGV écartés | 19 lignes, 1 187 153 025 ; restent 414 823 503 319 | Identique |

**Les deux écarts viennent de la spécification que je vous ai fournie, pas du développeur.** Le code suit le texte à la lettre, mais le texte ne reprenait pas exactement la macro VBA :

1. `Titre_AB` en mode crédits délégués donne 2 pour les grandes natures 66 **et 0**. J'avais écrit « 0 si cdel ».
2. `Reglements`, titre 2 antérieur : la liste des natures B (669101, 661901…) est testée **avant** `nat3 = 661`. J'avais inversé l'ordre.

La spécification est corrigée : `SPEC-SOF-agent.md`, sections 6.1 et 6.2, dans le projet et dans le schéma publié.

## 3. État par lot

| Lot | État | Constat principal |
|---|---|---|
| 1 · Référentiels et paramètres | Partiel | Tout est en place, sauf la balance initiale, saisie à la main au lieu d'être calculée (E-13) |
| 2 · Fléchage | Partiel | Deux règles fausses (E-01, E-02) ; le reste est identique au classeur |
| 3 · Cumul `montant_mensuel` | Partiel | Mécanique correcte ; double comptage possible des lots cumulés (E-03) ; codes parasites stockés (E-19) |
| 4 · Recettes particulières | Partiel | DGI jamais versée (E-04) ; pétrole limité au 1812-201 (E-11) ; appariement TVA différent (E-12) ; appuis et emprunts vides (E-05) |
| 5 · Ajustements | Fait | 32 codes acceptés sans effet sur la SROT (E-14) |
| 6 · Situation, soldes, Équilibre, analyses | Partiel | Formules approximées (E-06) ; Équilibre provisoire (E-09) ; 6 analyses sur 8 vides ; Résumé SROT absent |
| 7 · Validation, archive, publication | Partiel | Contrôle d'équilibre toujours vrai (E-07) ; contrôles assouplis (E-18) ; export « PDF » en HTML |
| 8 · Exécution budgétaire | Partiel | RAP calculés sur un substitut (E-08) ; dotations doublées et blocs manquants (E-10) |
| 9 · Rapports | Partiel | Fiche SROT et DGBFiP provisoires (E-17) |

## 4. Écarts détaillés

### 4.1 Bloquants : les chiffres sont faux ou nuls

#### E-01 · Titre des crédits délégués

- **Où :** `Support/Flechage/TitreAb.php`.
- **Constat :** en mode crédits délégués, les grandes natures 66 et 0 donnent 0. 198 lignes sur 1 899 sont touchées, toutes des natures de personnel (661909, 663206…).
- **Attendu :** macro `Titre_AB`, `cdel = True` : `Case 66, 0 → 2`, sans test `nat ≤ 100`.
- **Correction :** en mode cdel, renvoyer 2 si `g ∈ {66, 0}`. Ajouter un test sur 661909 → 2.
- **Effet :** exécution par titre et contrôle des crédits délégués de l'exercice (RD Synthèse, Dépenses l. 150 à 155).

#### E-02 · Règlements, titre 2 des exercices antérieurs

- **Où :** `Support/Flechage/Reglements.php`, `titre2Ant()`.
- **Constat :** `nat3 = 661` est testé avant la liste des natures B. 5 avances au budget de nature 661901 reçoivent A au lieu de B, soit 50 009 845 FCFA mal classés.
- **Correction :** tester la liste (669101, 664905, 664904, 661905, 661904, 661903, 661902, 661901) avant `nat3 = 661`.

#### E-03 · Lots cumulés comptés plusieurs fois

- **Où :** `Service/DepensesAutomatiseesService.php` : `chargerOrdonnances()`, `chargerCreditsDelegues()`, `chargerAvances()`.
- **Constat :** le service additionne les lots actifs de **toutes** les périodes de l'exercice. Or les extractions XRGV, crédits délégués et avances sont réglées sur « exercice à date » (du 01/01 à la date de situation). Avec un import par mois, janvier est compté onze fois en novembre. Le remplacement de lot ne joue qu'à l'intérieur d'une même période.
- **Correction :** ne garder que le lot actif de la période la plus récente (≤ période choisie), ou ne retenir de chaque lot que les lignes du mois de sa période. Ajouter un test avec deux lots cumulés.

#### E-04 · Recettes fiscales DGI jamais versées dans la SROT

- **Où :** `Service/RecettesFiscalesModeService.php`.
- **Constat :** la saisie par code et par mode de recouvrement est enregistrée dans `recette_fiscale_mode`, mais rien ne l'écrit dans `ligne_flechee` ni dans `montant_mensuel`. Les codes 184, 185, 186 à 199, 104, 105, 119, 121 à 147, 156, 163, les recettes affectées 310 à 319 et le code 200 restent à zéro.
- **Ordre de grandeur :** le code 200 (recettes à répartir) vaut à lui seul 890 221 millions dans la référence.
- **Correction :** à l'enregistrement, écrire une ligne fléchée (source `dgi`) par code et par mois, égale à la somme des modes, puis appeler `recalculerAuto`.

#### E-05 · Dépenses manuelles absentes

- **Où :** pages `depenses/manuelles/*` et `SofGrilleMensuellePage`, sans API.
- **Constat :** les 7 pages affichent une grille de zéros codée en dur. Aucune grille Dette brute, Récap BTA / OTA, Facilités, Agios, Riposte, Solidarité ou Imputations n'existe côté serveur : `TypeGrille` ne contient que les plans. Ces codes ne sont donc jamais alimentés : N, P, AF, Q, R, T, U, AAA, AZ, AAB, AAC, AAD, AO2, AO3, AAE1 à AAE9, 410 et 420.
- **Conséquence :** la page Appuis, avances et emprunts est vide, alors que sa logique est juste. Elle lit les codes AAE.
- **Ordre de grandeur (référence 2025) :**
  - solde permanente 676 513 006 676 ; pensions 86 158 074 984 ;
  - capital de la dette intérieure 1 759 670 millions ;
  - emprunts 3 924 785 millions.
- **Correction :**
  - créer les grilles (section 6.5 de la spécification) et les écrans associés ;
  - calculer chaque ligne d'imputation, puis l'écrire en `montant_mensuel`, origine MANUEL, avec le code de la section 6.5 ;
  - remplacer la recherche par libellé de `DepensesManuelles::code()` par un code fixe sur chaque ligne de grille.

#### E-06 · Situation résumée : formules approximées

- **Où :** `Service/SrotSituationService.php`, `situation()` ; `Support/SrotAgregats.php`.
- **B, recettes :**
  - 400 et 401 (remboursements de TVA, stockés en positif) sont **additionnés** au lieu d'être retranchés ;
  - le code 200 et les recettes affectées 310 à 319 sont absents.
- **C, dépenses :** les lignes « dont » J, K (sous E. Investissement, antérieurs) et AK (sous H. Agences comptables) sont additionnées. Elles sont comptées deux fois.
- **D, dépenses nettes de trésorerie :**
  - AAB, AAC et AAD sont inclus alors qu'ils sont déjà retranchés dans F : ils sont comptés deux fois ;
  - les recettes non budgétaires (AZ à AAG, R91) ne sont pas retranchées ;
  - attendu : `D85 − R91 − D107 − D108 − D109 + R23 + R24`.
- **A, colonne du mois :** elle vaut 0 après janvier. Attendu : G du mois précédent.
- **H, colonne du mois :** forcée à 0.
- **Correction :**
  - remplacer les listes de codes par la table de correspondance « ligne RD → code » de la spécification (8.2) ;
  - construire chaque ligne de la feuille SROT avec sa formule exacte ;
  - test : la situation au 30/11/2025 doit égaler la feuille SROT du classeur.

#### E-07 · Le contrôle « différence de soldes » est toujours vrai

- **Où :** `Service/ValidationPeriodeService.php`, `evaluerControles()`, contrôle 5.
- **Constat :** le contrôle vérifie que J vaut 0. Or J = G − H + I, avec I = H − G : J vaut 0 par construction, quel que soit le calcul.
- **Attendu :** les deux contrôles de RD Synthèse › INITIALISATION.
  1. RD : TOTAL DES RECETTES − TOTAL DES RÈGLEMENTS, comparé à Équilibre : ressources − charges.
  2. RD, comparé à SROT : recettes E8 − dépenses (E32 + E51) + financement E67.
  Les deux différences doivent valoir 0.
- **Correction :** implémenter ces deux différences ; le contrôle est bloquant si l'une des deux n'est pas nulle.

#### E-08 · Les RAP sont calculés sur un substitut

- **Où :** `Service/ExecutionRapService.php`, `situation()`.
- **Statut lot 11 (partiel) :** pipeline branché sur `dc-rap-bop` (XRAV), `dc-rap-avant-bop`, `dc-cdel` (RAP>0, CRN/ANT via `AAGEST`) ; proxy `rap_anterieur` / `ig-cdel` seulement si lots DC absents. RAP négatifs XRAV/avant BOP **conservés** + KPI + contrôle validation. Synthèse via `RapSyntheseBuilder` (matrice CSV 60 + constantes de référence corrigées).
- **Reste :** E2E vs RAP Global.xlsx dès lots importés ; requêtes XRAV/XLOP/CDEL encore `requeteAVerifier` (Williams).
- **Cible de référence (corrigée, RAP Global.xlsx 21/11/2025) :** antérieurs **980 432 108 973** · courant **454 344 874 915** · total **1 434 776 983 888**. (Les montants 484 542 991 731 / 519 619 201 718 / 1 004 162 193 449 de SPEC §17 sont faux.)

#### E-09 · Équilibre provisoire

- **Où :** `SrotSituationService::equilibre()`.
- **Constat :**
  - les colonnes LFI et LFR affichent, sur chaque ligne, le total de toute la loi (recettes + dépenses) ;
  - la prévision du mois vaut LFR / 12 ;
  - une trentaine de lignes manquent : financement, tirages, titrisation, hors budget, soldes A à E ;
  - la ligne DGI reprend les erreurs de E-06.
- **Correction :**
  - suivre la table de la section 8.4 ligne par ligne ;
  - LFI et LFR par ligne ;
  - prévisions depuis Plans de trésorerie, Service de la dette, Programme des titres et Prévisions de dépenses.
- **À faire aussi :** le Résumé SROT (8.3) n'a pas d'endpoint.

### 4.2 Importants

#### E-10 · Exécution des dépenses

- **Où :** `Service/ExecutionDepensesService.php`.
- **Statut lot 11 (partiel) :** colonnes Titre / Titre_Nature enrichies (`pct_ord`, `pct_regl_*`, restes, instances) ; XLOP (`dc-ordos`) utilisé pour l'ordonnancé dès lot présent ; blocs complémentaires titre branchés.
- **Reste :**
  - Dotation : ne prendre que la loi en vigueur (éviter LFI+LFR et double `titre|0`).
  - Règlements manuels (intérêts / pensions / solde titre 2).
  - Mission / programme : dotation.
  - « Hors ordonnances » : tester aussi ORDOS.

#### E-11 · Pétrole

- **Où :** `Service/ConsolidationPetroleService.php`, `Enum/TypeRecetteTransfert.php`.
- **Constat :**
  - seuls les transferts 1812-201 qualifiés sont consolidés ; les comptes par couple compte / nature (4781-11N04, 4783-1N01, 4783-1N06…) n'entrent pas dans la SROT ;
  - aucun type « gaz » (code 265) n'existe ;
  - le mois retenu est celui de la période, pas la date de l'opération.
- **Correction :**
  - consolider les comptes suivis (type venant de `compte_suivi`, société venant de `N_MATTIR`) ;
  - ajouter les types gaz et RMP gaz ;
  - test : 622 206,6 millions à fin novembre 2025.

#### E-12 · Appariement TVA

- **Où :** `Service/TvaRecettesService.php`, `trouverIg()`.
- **Constat :** le service apparie d'abord par N_REGL et retient le premier candidat **même si le montant diffère**. Il tente ensuite matricule + montant. Le classeur, lui, apparie par montant seul.
- **Correction :**
  - mode `compat_excel = true` : montant seul, comme le classeur ;
  - mode `false` : montant + matricule ;
  - ne jamais accepter un montant différent ;
  - test : 10 lignes, 164 847 149 FCFA.

#### E-13 · Balance initiale saisie

- **Où :** `Service/ExerciceService.php`.
- **Attendu :** la valeur est calculée depuis la Fiche de dépôts au 01/01 (CUT + postes + chèques + Citi). Référence : 278 446 964 848.
- **Correction :** champ calculé, en lecture seule, avec un lien vers la Fiche de dépôts.

#### E-14 · Ajustements sans effet

- **Où :** `Service/AjustementsService.php`, `creer()`.
- **Constat :** 32 codes de la nomenclature n'ont pas de code SROT. L'ajustement est enregistré, mais il n'a aucun effet.
  - 23 de ces codes sont des regroupements (1, 2, 2B, 2B1, 2I…).
  - 9 sont de vraies lignes : 1D5 Rappels pensions, 1G Club de Libreville, 2B5 Bons d'équipement, 2D6 Cabinet P.R., 2D7 Autres dépenses présidentielles, 2D8 Fonds de souveraineté, 2Db Primes de rendement, 2F Primes d'incitation, 3I Virements divers.
- **Correction :**
  - refuser les codes de regroupement ;
  - donner un code de rubrique (synthétique) aux 9 lignes réelles pour qu'elles apparaissent dans la SROT.

#### E-15 · Requêtes SQL vides

Voir la section 6. **Lot 11 :** XRAV / XLOP / CDEL sont écrites (`-- A VERIFIER PAR WILLIAMS`) et branchées dans `ExtractionRegistry` (`requeteAVerifier: true`). Restent vides (`WHERE 1 = 0`) : RAP avant BOP (normal, fichier fixe), balance générale, et éventuellement d'autres VIDR spécialisés.

#### E-16 · Migrations inapplicables sur une base vide

- **Constat :** la première migration (`Version20260703140244`) modifie `fiche_depenses`, une table qu'aucune migration ne crée. Les 62 migrations ne peuvent pas s'appliquer sur une base neuve. Le schéma créé depuis les entités, lui, est valide.
- **Correction (lot 15) :** `Version20260703000000` crée le schéma SP initial (utilisateur / fiche_depenses / historique / lignes) avant les ALTER. Critère : `doctrine:migrations:migrate` puis `schema:validate` sur base neuve.

#### E-17 · Rapports

- **Statut lot 12 (partiel) :**
  - Fiche : Table Rapport CSV 65 (~115 vars) via `TableRapportFiche` + INDEX `Resume0Grille` (CSV 76) ; KPIs situation conservés ; export HTML/PDF (Word PhpWord + template encore à brancher).
  - TDB : KPIs SROT + tableaux réf. CSV 66–69 + hors SROT SCR.
  - DGBFiP : recettes `lf_recette` (plus LF÷29) ; onglets CAS/ADP (CSV 73–74 réf.) ; mapping RD CSV 75 ; xlsx 5 feuilles ; F13 SQL encore vide.
- **Reste :** modèle Word `Fiche [Template].docx` ; Résumé_0 live depuis archive SROT ; articles DGBFiP complets (138) ; Note CGE ; rattachement aux publications.

#### E-18 · Contrôles de validation assouplis

- **Où :** `ValidationPeriodeService::evaluerControles()`.
- **Constat :**
  - « Imports reçus » est accepté avec jusqu'à 3 sources manquantes ;
  - « Lignes sans code » n'est jamais bloquant, et compte les codes vides alors que le service écrit « NONE ».
- **Correction :**
  - exiger tous les lots attendus ;
  - compter les lignes NONE ;
  - bloquer la validation tant qu'une justification manque.

### 4.3 Mineurs

| ID | Où | Constat | Correction |
|---|---|---|---|
| E-19 | `RdModelCumulService::recalculerAuto` | Les codes NONE et les comptes douaniers (4784-…) sont écrits dans `montant_mensuel` ; le total renvoyé les inclut | Ne garder que les codes de la nomenclature |
| E-20 | `DcReglementsOrdonnancesService` | Doublons repérés sur ORDONNANCE + N_REGL et non sur les 20 colonnes : même résultat sur la référence, mais plus fragile ; doublons retirés du lot au lieu d'être gardés et affichés | Appliquer la clé des 20 colonnes ; garder les lignes avec un indicateur |
| E-21 | `RecettesFiscalesAppariementService::resoudreCodeRf` | ~~recherche partielle~~ → **corrigé lot 15** : nature exacte ou RF137 | Test `EcartsE16E25Test::testRf137NatureInconnue` |
| E-22 | `CorrespondantsR`, `CorrespondantsD` | ~~fuzzy « fer »~~ → **corrigé** : égalité exacte libellé | Test `testCorrespondantsEgaliteExacte` (« transferts » ≠ FER) |
| E-23 | `tests/…/RecetteTest` | ~~classe abstraite~~ → **corrigé** : `RecettePetroliere` + chiffres §17 | `RecetteTest` + `testChiffresReferenceSection17` |
| E-24 | `ExecutionN1Service` | Origine N1 dédiée | **corrigé lot 13** (`OrigineMontantMensuel::N1`) |
| E-25 | `TitreAb::titre()` | ~~défaut cdel=false~~ → **corrigé lot 15** : `bool $cdel` obligatoire | `Support/Flechage/TitreAb.php` + test |

## 5. Plan de correction priorisé

**Priorité 1 · justesse des montants (avant toute recette)**

1. E-01 et E-02 : deux corrections de quelques lignes, avec leurs tests.
2. E-03 : lots cumulés.
3. E-05 : dépenses manuelles (grilles et API).
4. E-04 : versement de la DGI dans la SROT.
5. E-06 et E-07 : situation résumée ligne à ligne ; vrais contrôles d'équilibre.

**Critère de sortie :** RD Model, Recettes et Dépenses, ainsi que la situation au 30/11/2025 égales au classeur à 1 FCFA près, hors écarts connus E1 à E13 du plan de tests.

**Priorité 2 · états complets**

6. E-15 puis E-08 : requêtes XRAV, CDEL et XLOP, puis RAP réels.
7. E-09 et E-10 : Équilibre et exécution complets ; Résumé SROT.
8. E-11, E-12, E-13 et E-14 : pétrole, TVA, balance initiale, ajustements.

**Priorité 3 · finitions**

9. E-16 à E-25, et les pages de maquette restantes (section 7).

## 6. Requêtes SQL

| Fichier | État | Remarque |
|---|---|---|
| `ig-operations-vidr.sql` | Écrite | Requête générique VIDR (GTR.DOPE, LREG, REGL, OPER…), paramètres liés ; à vérifier |
| `depenses-avances-budget-etat.sql`, `-poste.sql`, `depenses-reglements-credits-delegues.sql`, `depenses-reglements-tva-ig.sql`, `requettes.sql` | Écrites | Variantes VIDR ; doublons partiels de `ig-operations-vidr.sql` |
| `model-automatise-recettes-douanieres.sql` | Écrite | Sert aussi au preset RUSID : vérifier que RUSID (4663-218) en sort bien |
| `model-automatise-recettes-petroliere-*.sql` (4 fichiers) | Écrites | OP_BEAC, VBAL, SGP_LIIR, VM_REC_BEAC |
| `depenses-etats-liquidation.sql` | Écrite | GTR.LIQD_RECAP (RCDD) |
| `depenses-remboursements-tva-exercice.sql`, `depenses-reste-a-payer-4781-31.sql`, `depenses-reglement-exercice.sql` | Écrites | Schéma DMC (mandats TVA, RAP TVA) |
| `depenses-reglements-ordonnances-xrgv.sql` | Écrite | XRGV — à vérifier Williams ; import Excel toujours possible |
| `dc-rap-mode-bop-xrav.sql` | Écrite (à vérifier) | Lot 11 · en-tête Williams · sourceLot `dc-rap-bop` |
| `dc-ordonnances-visees-xlop.sql` | Écrite (à vérifier) | Lot 11 · en-tête Williams · sourceLot `dc-ordos` |
| `dc-situation-credits-delegues-cdel.sql` | Écrite (à vérifier) | Lot 11 · V_CDEL / AAGEST · sourceLot `dc-cdel` |
| `dc-rap-avant-bop.sql` | Vide (normal) | Fichier fixe à importer |
| `comptabilite-balance-generale.sql` | **Vide** | Balance F13 (DGBFiP) |
| `mouvements-fonds-effets-vidr.sql` | **Vide** | Pourrait réutiliser la requête VIDR générique (181, 512, 581 à 584) |
| `recettes-fiscales-1812-4781-4783-vidr.sql` | **Vide** | Pourrait réutiliser la requête VIDR générique (1812%, 4781%, 4783%) |

À faire par l'agent : ajouter `-- A VERIFIER PAR WILLIAMS` en tête de chaque requête écrite, ne laisser vide que le RAP avant BOP, et supprimer le dossier `_obsolete` ou le documenter.

## 7. Interface : pages encore en maquette

Ces pages n'appellent aucune API et affichent des données fixes ou vides.

- **Dépenses manuelles (7) :** Dette publique, BTA / OTA, Facilités et agios, Fonds COVID, Personnel, Retenues, Imputations (E-05).
- **Imports par dépôt (14) :**
  - Balance générale, Dette TDP, Déversements IG, Émissions SMC, États liquidatifs, Facilités SCR, Fiches de comptes, Fonds COVID ;
  - Mouvements de fonds et effets, Ordonnances visées DC, RAP avant BOP, RAP mode BOP, Recettes fiscales IG, Situation des crédits délégués DC.

  `SofImportDepotPage` n'envoie pas le fichier.
- **Analyses SROT (6) :** Tirages, Recettes affectées, Recettes mensualisées, Hors exceptionnelles, Autres recettes, Comparaison N-1. `SofEtatTablePage` avec `lignes: []`.
- **Recettes fiscales par nature (1).**

Les autres pages du portail SOF appellent bien leur API.
