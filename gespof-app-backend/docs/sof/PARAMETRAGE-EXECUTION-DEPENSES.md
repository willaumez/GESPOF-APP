# GESPOF · SOF : paramétrage de l'exécution des dépenses

Version 3 du 01/12/2026 (menu, boutons, usage dans les requêtes) : périmètre limité aux données métier saisies par l'utilisateur (titres, natures, imputations, codes). Les colonnes et les contrôles restent dans le code. Onglets : Missions et programmes, Titres, Hors ordonnances, Contrôles (et Titres et natures, qui partage les mêmes référentiels). Complète `SPEC-EXECUTION-DEPENSES.md`, qui reste la référence pour les calculs.

Base de l'analyse : classeur `Analyse des Règlements.xlsm` au 30/11/2025, scripts Python, code de la branche Dev (commit `7e4d0e3`), captures d'écran. La version affichée à l'écran (onglet Contrôles compris) n'est pas poussée : son code n'a pas été lu.

## 1. Construction des onglets

| Onglet | Dans le classeur | Données | Saisi à la main dans le classeur |
|---|---|---|---|
| Missions et programmes | feuille `Mission_Programme` : une ligne par mission (somme) et par programme (SOMME.SI.ENS sur MIS × PROG) ; blocs et trésorerie en pied, repris de `Titre_Nature` | LF, XLOP, XRGV, lignes manuelles, RAP antérieurs | 45 missions, 214 programmes, leurs libellés, leur ordre, la formule du total |
| Titres | feuille `Titre` : budget de chaque titre (`Titre_Nature`) + avances, crédits délégués, ajustements du titre ; agences à part | mêmes sources + blocs et SROT | libellés, composition de chaque ligne |
| Hors ordonnances | feuille `Autres Règlements` : règlements retenus dont l'ordonnance n'est ni dans les ordonnances visées ni dans les RAP antérieurs | XRGV, XLOP, RAP antérieurs | rien |
| Contrôles | pas de feuille dédiée : seule la ligne « Différence » compare avec la SROT ; les autres contrôles sont propres à GESPOF | tous les états | sans objet |

Vérification Missions et programmes : 1 070 cellules (Dotation, Ordonnancé, Règl. Ex, Instances, Règl. Ant) recalculées depuis les données, aucun écart supérieur à 0,01.

Défauts du classeur que la saisie manuelle explique, à ne pas reproduire :
- les totaux « Restes sur Ex. » et « Restes / Ant. » oublient la mission 20 (effet : 1 316 142 657 sur les restes de l'exercice) ;
- des libellés diffèrent de la loi de finances (12 missions, 57 programmes) ; ceux des programmes 435 et 437 de la mission 10 ne correspondent pas à la LF : à vérifier ;
- la mission 32 n'a pas de nom (« Mission 32 ») et n'est pas dans la LF.

## 2. Ce qui est figé ou manquant aujourd'hui

| Élément | Où | Effet visible |
|---|---|---|
| Libellés des titres | constante `TITRES` (`ExecutionDepensesService`) | « Titre 3 · Biens et services » au lieu du libellé SOF |
| Libellés mission et programme | lus sur la ligne de règlement seulement | « 1 · 101 », « Sous-total mission 1 » |
| Composition des blocs | tableau en dur, 4 blocs, codes `AI`, `AJ`, `AK1`, `AK2`, `I3` | blocs incomplets |
| Filtre `CATEG = REG`, règle du titre 2, détection `ANT` | `estReglementBudgetaire` | règle non modifiable |
| Colonnes et libellés | constantes `COLS_*` (`ExecutionDepenses.tsx`) | colonnes absentes de Missions |
| Limite de 200 lignes hors ordonnances | `array_slice` | liste tronquée |
| Contrôles (codes, niveaux, messages) | pas dans le commit lu | message HORS_LF répété sans nommer le couple |
| Textes techniques en sous-titre | page | « Calcul SPEC-EXECUTION-DEPENSES · Oracle live… » |

Ces textes techniques et répétitions sont des défauts de code : à corriger, pas à paramétrer.

## 3. Règle de conception

- Réutiliser le mécanisme existant : définition dans `CatalogueListesSof`, CSV initial dans `resources/sof/referentiel/`, reprise par `ReprendreListesService`, lecture par `ReferentielLecteur` (`lignes(code, date)`, `parametre(nom, date)`), versions brouillon / publiée, par exercice. Aucun nouveau mécanisme, aucune table dédiée.
- Paramétrable : seulement les données métier (titres, natures, imputations, codes SROT, rattachements, libellés).
- Reste dans le code : colonnes et affichage, contrôles, tri, pagination, formules des colonnes (§3.4 de la spec), union des couples, règle « hors ordonnances », clé de dédoublonnage, mise en correspondance des colonnes Oracle, structure des requêtes SQL (leurs valeurs métier sont paramétrées, §5.8).
- Une donnée qui existe dans une source n'est pas ressaisie dans un référentiel.
- Valeur absente du référentiel : la ligne reste affichée et additionnée, avec « (libellé à paramétrer) » et un contrôle. Jamais de montant perdu.
- Chaque production enregistre les versions de référentiels et les paramètres utilisés.

## 4. Inventaire

| # | Élément | Onglets | Destination |
|---|---|---|---|
| P01 | Libellés et ordre des titres | T&N, Titres | `EXEC_TITRES` |
| P02 | Libellés et ordre des grandes natures | T&N | `EXEC_GRANDES_NATURES` |
| P03 | Libellés mission et programme | Missions | LF (`L_MIS`, `L_PROG`), sinon Oracle, avec surcharge `EXEC_MISSIONS` |
| P04 | Ordre, masquage des missions | Missions | `EXEC_MISSIONS` |
| P05 | Liste des couples | Missions | **non paramétrée** : union des données |
| P06 | Blocs (avances, CDEL, agences, ajustements) et rattachement au titre | Titres, T&N, pied des Missions | `EXEC_BLOCS` |
| P07 | Charges de trésorerie : groupes, lignes, codes SROT, ligne de LF financement | Titres, T&N, pied des Missions | `EXEC_BLOCS` |
| P08 | Imputation des lignes manuelles (intérêts, pensions, solde) | tous | `EXEC_IMPUTATIONS_MANUELLES` |
| P09 | Jours fictifs 15, 25, 28 | tous | paramètres **existants** `jour_fictif_*` |
| P10 | Catégorie retenue, règle du titre 2 | tous | paramètres |
| P11 | Reproduction des particularités du classeur | Titres | paramètre **existant** `compat_excel` |
| P12 | Natures du titre 2 conservées | tous | `EXEC_NATURES_REGLES` |

## 5. Référentiels à créer (par exercice)

`*` = clé.

### 5.1 `EXEC_TITRES` : TITRE*, LIBELLE, ORDRE
1:Charges financières de la dette · 2:Dépenses de personnel · 3:Dépenses de biens et services · 4:Dépenses de transfert · 5:Dépenses d'investissement · 6:Autres dépenses.

### 5.2 `EXEC_GRANDES_NATURES` : TITRE*, G_NAT*, LIBELLE, ORDRE
Contenu initial : tableau du §4.1 de la spec, plus G_NAT = 0 « 00- » pour chaque titre.

### 5.3 `EXEC_MISSIONS` : MISSION*, PROG* (0 = la mission), LIBELLE, ORDRE, AFFICHER
Vide au départ. Libellé affiché : surcharge, sinon LF en vigueur, sinon Oracle, sinon « (libellé à paramétrer) ». Une ligne portant un montant ne peut pas être masquée.

### 5.4 `EXEC_IMPUTATIONS_MANUELLES` : CODE*, ROLE_GRILLE, PARAMETRE_JOUR, MODE, MIN, MISSION, PROG, TITRE, NAT, L_MIN, L_MIS, L_PROG, L_NAT

| CODE | Montant (grille) | Jour | MODE | MIN | MISSION | PROG | TITRE | NAT |
|---|---|---|---|---|---|---|---|---|
| INTERETS | total charges de la dette (l. 3) | `jour_fictif_interets` | FIXE | 53 | 35 | 556 | 1 | 671111 |
| PENSIONS | l. 48 | `jour_fictif_pensions` | FIXE | 51 | 60 | 703 | 4 | 645601 |
| SOLDE | total personnel (l. 42) | `jour_fictif_solde` | PRORATA_LF (titre 2) | | selon LF | selon LF | 2 | 661801 |

`ROLE_GRILLE` désigne la ligne par son rôle dans `IMPUTATIONS_DEPENSES_MANUELLES`, pas par un numéro écrit dans le code. Libellés : §9 de la spec.

### 5.5 `EXEC_BLOCS` (nature MODELE_GRILLE) : LIGNE*, BLOC, PARENT, LIBELLE, ROLE (DETAIL, SOUS_TOTAL, TOTAL), SOURCE (AVANCES, CDEL, SROT, AJUSTEMENT, LF_FINANCEMENT), CODES_EX, CODES_ANT, CODES_EX_COMPAT, TITRE, CODE_LF_FINANCEMENT, ORDRE

| Bloc | SOURCE | Exercice / antérieurs | TITRE | Dans l'état Titres |
|---|---|---|---|---|
| Avances au budget | AVANCES | EX / ANT | celui de la ligne (Titre_Bud) | ajouté au titre |
| Crédits délégués | CDEL | Courant / Arriéré ; C_NOP N, B | celui de la ligne | ajouté au titre |
| Agences comptables | SROT | `AJ` (compat : `AJ`+`L`) / `L` | aucun | ligne séparée |
| Ajustements budgétaires | AJUSTEMENT | voir ci-dessous | par groupe | ajouté au titre |
| Trésorerie et financement | SROT | codes du §4.2 de la spec | aucun | sous le budget |

Ajustements, groupes de `NOMENCLATURE_DEPENSES` (ligne RD parente → titre) : exercice 36→2, 41→1, 50→3, 57→4, 70→5, 79→6 ; antérieurs 6→2, 11→1, 13→3, 17→4, 24→5, 32→6. Sont exclus : crédits délégués (`D1`, `AI`) et agences (`L`, `AJ`).

### 5.6 `EXEC_NATURES_REGLES` : NATURE*, REGLE*, LIBELLE
NATURE sur 3 chiffres = toute la tranche ; sur 6 = nature exacte. Contenu initial, règle `TITRE2_CONSERVEE` : 669, 663, 661103, 661107.

### 5.7 Contenu initial et publication
Chaque référentiel est repris avec son contenu et une version publiée au 01/01/2025 : `EXEC_TITRES` 6 lignes, `EXEC_GRANDES_NATURES` 20 (14 grandes natures + 6 lignes « 00 »), `EXEC_IMPUTATIONS_MANUELLES` 3, `EXEC_NATURES_REGLES` 4, `EXEC_BLOCS` selon §5.5 et §4.2 de la spec. `EXEC_MISSIONS` reste vide.

`EXEC_COLONNES` et `EXEC_CONTROLES`, prévus en version 1, sont retirés.

### 5.8 `EXEC_CATEGORIES_REGLES` : CODE*, LIBELLE, VALEURS, REQUETES
Comptes, modes de règlement (MDR) et matricules écrits en dur dans les requêtes. Valeurs initiales = valeurs actuelles.

| CODE | Libellé | Valeur | Requêtes |
|---|---|---|---|
| AGC_COMPTE_PLAFOND | Agence : compte inférieur à | 5000 | XRGV, XLOP, XRAV |
| COMPTES_HORS_AGC | Comptes exclus des agences | 450, 600 | XRGV, XLOP, XRAV |
| MDR_HORS_AGC | MDR exclus des agences | 900, 650 | XRGV, XLOP, XRAV |
| XRGV_MDR_TPG_MIN | XRGV : TPG à partir du MDR | 700 | XRGV |
| MDR_DELEGUE | MDR des crédits délégués | 900 | XLOP |
| MDR_TPG_PLAFOND | TPG : MDR inférieur à | 850 | XLOP, XRAV |
| MDR_TPG | MDR toujours TPG | 800 | XLOP, XRAV |
| MDR_ENT_PLAFOND | Entreprise : MDR inférieur à | 800 | XLOP, XRAV |
| MATRICULES_GENERIQUES | Matricules génériques | 99999, 99740, 99710 | XLOP, XRAV |
| MATRICULE_PREFIXE_HORS_ENT | Préfixe de matricule hors entreprise | 900 | XLOP, XRAV |

- Avant codage, vérifier chaque valeur dans chaque requête : les règles diffèrent d'une requête à l'autre.
- Transmission à Oracle par variables liées uniquement, jamais par concaténation de texte. Valeurs numériques validées à la saisie.
- `EXEC_TITRES` reçoit une colonne TYPE_DEPENSE (`FCT` ; `INV` pour le titre 5), qui remplace la règle « titre 5 = INV » (calculée par GESPOF à partir du référentiel).
- Non-régression : avec les valeurs initiales, mêmes lignes, montants et catégories qu'avant.

### 5.9 Menu et écrans
Barre latérale, « Configuration » > groupe « Référentiels d'exécution » (rôle CHEF_SOF), une entrée par référentiel :

| Entrée | Référentiel |
|---|---|
| Titres | `EXEC_TITRES` |
| Grandes natures | `EXEC_GRANDES_NATURES` |
| Natures à règle | `EXEC_NATURES_REGLES` |
| Comptes, modes de règlement, matricules | `EXEC_CATEGORIES_REGLES` |
| Imputations manuelles | `EXEC_IMPUTATIONS_MANUELLES` |
| Blocs et trésorerie | `EXEC_BLOCS` |
| Missions et programmes (libellés) | `EXEC_MISSIONS` |

Chaque écran réutilise le détail des référentiels paramétrables et son API (lignes, versions) : boutons Ajouter, Modifier, Supprimer (avec confirmation), puis Publier. La saisie se fait dans un brouillon, créé au premier changement ; seule la version publiée sert aux calculs et aux requêtes. Supprimer retire la ligne du brouillon ; les versions publiées sont conservées. Contrôles à la saisie : clé unique, titre existant, nature et comptes numériques.

## 6. Paramètres et contrôles

À ajouter à `PARAMETRES_EXERCICE` : `exec_categ_reglement` = `REG` ; `exec_titre2_courant` = `classeur` (ou `script`).

Contrôles, définis dans le code (BLOQUANT empêche de produire, pas de consulter) :
- bloquants : source manquante (XRGV, XLOP, LF, RAP antérieurs, dépenses manuelles), écart avec la SROT supérieur à 1, titre absent du référentiel ;
- avertissements : couple hors LF (mission, programme, montant), imputation manuelle hors LF, reste négatif, libellé à paramétrer ;
- informations : règlements hors ordonnances, doublons retirés, lignes sans nature.

Source manquante : une seule ligne, les contrôles qui en dépendent ne sont pas évalués. Contrôles répétés : regroupés avec nombre et total.

## 7. Tests d'acceptation (30/11/2025)

| Test | Attendu |
|---|---|
| Missions : total | Dotation 2 794 543 066 225,5 ; Ordonnancé 2 076 884 044 379,805 ; Règl. Ex 1 293 805 771 763,805 ; Instances 919 862 862 965 ; Règl. Ant 99 468 480 247 |
| Missions : restes sur Ex. | 783 078 272 616 |
| Missions : mission 20 | Dotation 16 190 215 343,2 ; Ordonnancé 3 841 563 550 (arrondi) ; Règl. Ex 2 525 420 893 (arrondi) |
| Missions : couples | 195, dont 3 hors LF : 29/925, 30/993, 14/556 |
| Titres | tableaux « Par titres » et « Blocs » du §6 de la spec |
| Hors ordonnances | 7 063 lignes, toutes ANT ; 41 241 569 152 ; 17,49 % |
| Libellé modifié et publié | écran et Excel changent sans redéploiement ; montants inchangés |
| Titre 2 en `script` | 37 069 règlements retenus |
| Grande nature retirée du référentiel | ligne affichée « à paramétrer », total inchangé, contrôle présent |
| LF absente | une seule ligne SRC_LF |
| Menu | les 7 entrées ouvrent leur écran ; Ajouter, Modifier, Supprimer, Publier fonctionnent |
| Valeurs initiales de `EXEC_CATEGORIES_REGLES` | extractions identiques à avant |
| Compte ajouté à `COMPTES_HORS_AGC`, publié | catégorie des lignes concernées modifiée à la relecture |
| Modification en brouillon | aucun effet avant publication |
| Nature retirée de `EXEC_NATURES_REGLES` | les règlements du titre 2 correspondants sont écartés |
| Aucun libellé, code SROT, nature métier ou imputation en dur | revue du service et de la page |

## 8. À confirmer par Williams

1. Libellés des missions : ceux de la LF (proposé) ou ceux du classeur.
2. Ordre des missions : classeur (proposé) ou numérique.

## 9. Prompt à donner à l'agent

```
Contexte : docs/sof/SPEC-EXECUTION-DEPENSES.md (calculs) et docs/sof/PARAMETRAGE-EXECUTION-DEPENSES.md
version 3 (paramétrage).
Objectif : l'utilisateur gère les données métier depuis le menu, et elles sont réellement utilisées
par les requêtes et les calculs.

Référentiels (avec le mécanisme des référentiels paramétrables existant) :
- EXEC_TITRES : titre, libellé, ordre, type de dépense (FCT/INV)
- EXEC_GRANDES_NATURES : titre, grande nature, libellé, ordre
- EXEC_NATURES_REGLES : natures du titre 2 conservées
- EXEC_CATEGORIES_REGLES : comptes, modes de règlement, matricules (§5.8)
- EXEC_IMPUTATIONS_MANUELLES : ministère, mission, programme, titre, nature (intérêts, pensions, solde)
- EXEC_BLOCS : blocs, trésorerie, codes SROT, titre de rattachement
- EXEC_MISSIONS : correction facultative des libellés (vide au départ)
Pas de référentiel pour les colonnes ni pour les contrôles.

0. Explore le code actuel (certains EXEC_* ont été supprimés : relève ce qui reste, code et base),
   le menu (menu.ts, router.tsx), les écrans et l'API des référentiels paramétrables, les requêtes
   SQL. Liste les valeurs métier en dur et propose un plan avant de coder.
1. Référentiels : définitions, CSV initiaux (§5), reprise idempotente, version publiée au
   01/01/2025, sans écraser une saisie de l'utilisateur.
2. Menu latéral : Configuration > « Référentiels d'exécution », 7 entrées (§5.9).
3. Écrans : boutons Ajouter, Modifier, Supprimer (confirmation) et Publier ; brouillon, contrôles
   de saisie, messages en français. Réutilise le composant et l'API existants.
4. Calculs : lire la version publiée à la date de situation ; supprimer la constante TITRES, les
   blocs, les natures et les imputations en dur.
5. Requêtes (XRGV, XLOP, XRAV) : valeurs de EXEC_CATEGORIES_REGLES passées en variables liées,
   sans concaténation. Chaque requête modifiée : « A VERIFIER PAR WILLIAMS ». Compare avant / après.
6. Chaque production enregistre les versions de référentiels utilisées.
7. Tests §7, un par ligne.
Compte rendu : lignes par référentiel, où chaque référentiel est utilisé, fichiers, migrations,
tests obtenu / attendu, points du §8.
```
