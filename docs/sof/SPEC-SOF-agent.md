# GESPOF · SOF : spécification complète pour terminer l'application

Version du 13/11/2026, tirée des manuels SOF et SROT, des 13 classeurs de référence (VBA, Power Query, formules) et du code Python « PROCÉDURES SOF ».

---

## 0. Mode d'emploi pour l'agent

### Ton rôle

Tu termines le module SOF de GESPOF pour qu'il produise la SROT, ses analyses, l'exécution budgétaire et les rapports **à l'identique des classeurs Excel**. Williams, le développeur, ne vérifiera que les **requêtes SQL d'extraction Oracle** (section 15). Tout le reste doit donc être juste du premier coup et prouvé par les tests chiffrés de la section 17.

### Ce qui existe déjà

- **Backend :** Symfony, Doctrine, PostgreSQL, Messenger. Les tables utilisent le préfixe `sof_`.
- **Frontend :** React, TypeScript, Tailwind, icônes Lucide.
- **Maquette :** `GESPOF_SOF.html`. Chaque page porte un identifiant (`par-exercice`, `rec-petrole`…) et le menu est fixé (section 1).
- **Pages déjà branchées :** Exercice, Nomenclature SROT, Codes TOFE, Règles de fléchage, Comptes douanes et pétrole, Sociétés pétrolières, Postes comptables, Tables fiscales, Exclusions RAP, Extractions DC / IG (page unique à onglets, avec loader).
- **Requêtes SQL :** dossier `gespof-app-backend/src/Module/ServiceOperationsFinancieres/Sql/`.

### Règles absolues

1. **Montants.** Tout est stocké en FCFA, en `NUMERIC(20,2)`, et calculé avec bcmath. L'affichage SROT se fait en millions, à 6 décimales en interne. Une source en millions est convertie (× 1 000 000) **au moment de l'import**, une seule fois.
2. **Traçabilité.** Chaque montant affiché se justifie par des lignes : `ligne_flechee` pour l'automatique, `operation_ajustement` pour les ajustements, `saisie_manuelle` pour les grilles.
3. **Bogues des macros.** Chaque bogue relevé en section 14 est reproduit **ou** corrigé selon la décision indiquée. Un paramètre `sof.compat_excel` (booléen) permet de basculer pendant la recette.
4. **Aucune règle inventée.** Ce qui est marqué **À CONFIRMER** est implémenté comme décrit, signalé dans l'interface et listé dans ton compte rendu.
5. **Ordre de travail.** Suis l'ordre de la section 16. Chaque lot se termine par ses tests chiffrés.

### Annexes jointes (dossier `donnees/`)

| Fichier | Contenu |
|---|---|
| `nomenclature-recettes.csv` / `nomenclature-depenses.csv` | Lignes SROT du RD Model : ordre, code, libellé, code TOFE, section |
| `alimentation-rubriques-recettes.csv` / `-depenses.csv` | Source de chaque ligne du RD Model (formule résumée, unité) |
| `correspondance-ajustements-recettes.csv` / `-depenses.csv` | Code d'ajustement → ligne SROT (alignement RD Synthèse) |
| `ajustements-nomenclature-*.csv` | Arbre des codes d'ajustement (code, libellé, niveau, C_TAB, C_LIG, ordre) |
| `comptes-douanes-petrole.csv` | 34 comptes douanes, 15 lignes pétrole, avec type |
| `societes-petrolieres.csv` | 25 sociétés : matricule, nom, NIF |
| `postes-comptables.csv` | 80 postes, catégories observées, catégorie par défaut |
| `previsions-recettes-codes.csv` | Lignes de Prévisions.xlsm › Recettes, avec leur code |
| `dgbfip-recettes-correspondance.csv` | Article DGBFiP → ligne RD Recettes |

---

## 1. Menu et pages (identifiants de la maquette)

**CYCLE MENSUEL**

- **Période en cours** (`accueil`)
- **Imports**
  - Extractions DC / IG (page à onglets) ; Données des autres services (Correspondants (DSI), Exécution de la dette (TDP), Émissions BTA / OTA (SMC), Facilités et agios (SCR), Fonds COVID-19, États liquidatifs, Fiches de comptes) ; Comptabilité › Balance générale mensuelle ; Historique des lots
- **Recettes**
  - Pétrolières (`pet-beac`, `pet-transferts`, `pet-consolidation`, `pet-societes`, `pet-rapprochement`)
  - Douanières (`dou-mois`, `dou-annuelle`)
  - Fiscales (DGI) (`fis-mode`, `fis-appariement`, `fis-nature`)
  - TVA (`tva-rapprochement`, `tva-remboursements`, `tva-rap`, `tva-tofe`)
  - Correspondants (`rec-correspondants`)
  - Appuis, avances et emprunts (`rec-aae`)
- **Dépenses**
  - Règlements sur ordonnances (`dep-ordonnances`)
  - Crédits délégués (`dep-cdel`)
  - Avances au budget (`dep-avances`)
  - Correspondants (`dep-correspondants`)
  - Dépenses manuelles (`man-dette`, `man-titres`, `man-facilites`, `man-covid`, `man-personnel`, `man-retenues`, `man-imputations`)
- **Ajustements manuels** (`ajustements`)
- **SROT**
  - `srot-recettes`, `srot-depenses`, `srot-situation`, `srot-equilibre`, `srot-soldes`, `srot-depots`
  - Analyses (8 pages `ana-*`)
  - Validation et clôture (`srot-cloture`, CHEF_SOF)
- **Exécution budgétaire**
  - `exe-rap`
  - Exécution des dépenses (`exe-titres`, `exe-titres-natures`, `exe-missions`, `exe-hors-ordos`)
  - `exe-resume`, `exe-analyse-rap`
- **Rapports** : `rpt-tdb`, `rpt-fiche`, `rpt-dgbfip`, `rpt-publications`

**CONFIGURATION** (CHEF_SOF)

- Paramétrage de l'exercice : Exercice, Loi de finances (LFI / LFR), Plans de trésorerie (DGI, DGH, DGDDI), Service de la dette (DGD), Programme d'émission des titres, Exécution N-1, RAP des exercices antérieurs
- Référentiels : Nomenclature SROT, Codes TOFE, Règles de fléchage, Tables des recettes fiscales, Sociétés pétrolières, Comptes douanes et pétrole, Postes comptables, Exclusions RAP

**ADMINISTRATION** : Utilisateurs, Audit des connexions, Audit d'actions

---

## 2. Conventions de calcul

| Sujet | Règle | Source |
|---|---|---|
| Mois d'une opération IG | `MONTH(D_CPTA)` | Power Query RD Model |
| Mois d'un règlement DC | `MONTH(DAT_REGL)` | PQ « Règlements » |
| Mois d'une ordonnance (exécution) | `MONTH(D_EMIS)` | `Methods.donnees_dep` |
| Cumul « à date » | Somme des mois 1 à `MONTH(date_situation)` | Plages nommées `semaine_couranteRecettes` / `semaine_couranteDepenses` (en-tête mois ≤ mois de situation) |
| Cumul « mois antérieur » | Mois 1 à `MONTH(date_situation) − 1` | `semaine_precedente*` |
| Disponibilités IG retenues | `C_NOP` ∈ {N, B} ; R exclu | PQ Crédits délégués, `Traitement_Donnee_IG` |
| Loi en vigueur | `exercice.loi_en_vigueur` ∈ {LFI, LFR} ; les états prennent la colonne correspondante | RD Synthèse › INITIALISATION C6 / C7 |
| Arrondis | Aucun arrondi intermédiaire ; arrondi à l'affichage seulement | — |

---

## 3. Paramétrage (section Configuration)

### 3.1 Exercice et période

- **`exercice`**
  - Champs : `annee`, `loi_en_vigueur`, `prefixe_ad` (SMALLINT, ex. 25), `delai_arriere_jours` (90), `statut`, `balance_initiale` (FCFA, calculée, voir ci-dessous).
  - **Balance initiale** = Fiche de dépôts au 01/01 : total CUT (D18) + total des postes comptables (D46) + chèques (D48) + Citi (D50).
    - Source : RD Synthèse › INITIALISATION C5 = `'Fiche de dépôts'!D18+D46+D48+D50`.
    - L'étiquette « en millions » est fausse : la valeur est en FCFA. Référence 2025 : 278 446 964 848.
    - La page Exercice affiche la valeur calculée, avec un lien vers SROT › Fiche de dépôts (CUT).
- **`periode`**
  - Champs : (`exercice`, `mois`), `date_situation`, `statut` (OUVERTE, EN_CONTROLE, VALIDEE, PUBLIEE).
  - « Dernier RD mensuel validé » = la plus grande période VALIDEE.
  - Référence : 31/10/2025 dans RD Model, 31/08/2025 dans RD Synthèse (écart E3).
- **Classement d'un crédit délégué** : courant si `floor(C_REF1 / 100 000 000) = prefixe_ad`, sinon arriéré. Le préfixe 25 est écrit en dur dans la Power Query : le paramétrer.
- **Exercice d'une avance au budget** : `RIGHT(C_IT, 2) = RIGHT(annee, 2)` → « EX », sinon « ANT ». Le compte 4701-525 donne 2025. Formule de la colonne EXERCICE dans RD Model › Avances au Budget.

### 3.2 Référentiels

Charger les CSV en annexe avec une commande idempotente `sof:referentiel:reprendre`. Points de structure :

- **Nomenclature.**
  - Recettes : 70 codes ; dépenses : 63 codes ; les regroupements n'ont pas de code dans le classeur.
  - Les codes de dépenses du RD Synthèse diffèrent sur une ligne : B1 au lieu de B2 (« AUTRES », personnel exercices antérieurs). La colonne « Exclusions » du RD Model (B1 face à B2, V face à V) est ce code alternatif : la stocker dans `code_synthese`.
- **Codes TOFE** : 4, 7, 9, 10, 11, 12, 13, 16, 17, 19, 20. Trois cellules du classeur sont erronées : prendre le code dans le préfixe du libellé.
- **Règles de fléchage** : voir section 6. Ce sont des **fonctions déterministes**, pas une table libre. Les implémenter en code (une classe par fonction), puis exposer leurs tables de décision en lecture seule dans Référentiels › Règles de fléchage. La page permet de tester une opération.
- **Comptes** : 34 lignes douanes et 15 lignes pétrole, avec type (CSV).
- **Sociétés pétrolières** : matricule, NIF.
  - Le matricule sert à séparer la TVA pétrole / hors pétrole (Analyse TVA › colonne OIL = `MATRIC` présent dans SOCIETES!B).
  - Le NIF sert à rattacher les montants (RD Model › Pétrole).
- **Postes comptables** : 80 postes. La catégorie d'une ligne vient de `C_CATEG`.
- **Exclusions RAP** (toutes appliquées par `Methods.donnees_rap`) :
  1. MDR 710, 730, 750, 780, 800, 850, 900 (sur RAP mode BOP) ;
  2. Ordonnances listées dans `OP hors RAP.csv`, colonne ORDOS ;
  3. NATURE = « COTISATIONS INTERNATIONALES » sur les **RAP avant BOP** (libellé, pas code) ;
  4. Exercice 2015 : seulement `C_CATEG = ENT` ; RAP avant BOP : seulement ENT ;
  5. Catégories autres que TPG, AGC, ENT ;
  6. Crédits délégués : seulement `RAP > 0`.

  Les règles 3 à 6 sont des règles fixes affichées en lecture seule. Seules 1 et 2 se modifient. (Correction par rapport au prompt précédent : l'onglet « Natures exclues » a bien une source, la règle 3.)

### 3.3 Données de début d'exercice

| Donnée | Table | Source et forme | Utilisée par |
|---|---|---|---|
| Loi de finances, dépenses | `lf_depense` | Depenses_Budgetaires_Ordonnancement › LF : MISSION, L_MIS, PROG, TITRE, L_TITRE, BOP, L_BOP, L_PROG, BUDGET, NAT (= **grande nature**, ex. 67), une colonne par loi ; LF = en vigueur | Exécution (dotation), DGBFiP |
| LF, recettes | `lf_recette` (nature, LFI, LFR) | RD Synthèse › Recettes Budgétaires, colonnes D et E par code nature | Analyses, EQUILIBRE col. B/C |
| LF, financement et dépenses par titre | `lf_financement` | RD Synthèse › Depenses & Financement Budget, colonnes B (LFI) et C (LFR) | EQUILIBRE |
| Taux d'affectation | `taux_affectation` (code recette, bénéficiaire, taux) | RD Synthèse › Recettes affectées, A (code), B (taux décimal), C (bénéficiaire) | Recettes affectées |
| Plans de trésorerie | `prevision_recette` (source, code, mois, FCFA) | Prévisions.xlsm › DGI, DGH (millions), DGDDI (FCFA), consolidés dans Recettes avec un code par ligne (CSV) | Recettes mensualisées, prévision fin de mois, EQUILIBRE col. D |
| Service de la dette | `grille` PLAN_DETTE | RD Synthèse › Tirages l. 54-58 (principal / intérêts × intérieur / extérieur) | EQUILIBRE (prévisions charges financières, amortissements) |
| Programme des titres | `grille` PLAN_TITRES | Tirages l. 48-51 (tirages BTA, OTA ; remboursements BTA, OTA) ; l. 52 = BTA nets | EQUILIBRE (prévisions financement) |
| Prévisions de dépenses par titre | `grille` PREV_DEP | RD Synthèse › Prévisions Dépenses (titres 1 à 6 × mois) | EQUILIBRE col. D (B&S, transferts, investissement, autres) |
| Exécution N-1 | `montant_mensuel` (exercice N-1) | RD Synthèse › Recettes Ex Ant : mensuel P:AA, cumul C:N | Comparaison N-1, EQUILIBRE « Exécution N-1 » |
| RAP au 31/12/N-1 | `rap_situation` (situation N-1) | Depenses_Budgetaires_Ordonnancement › RAP antérieurs, 44 colonnes, toutes lignes EX ≤ N-1 | Instances / antérieurs |

---

## 4. Imports et lots

Cette partie existe déjà (page Extractions DC / IG). À vérifier ou compléter :

- **`lot_import`** : preset, période, nombre de lignes, total, statut ACTIF ou REMPLACE, empreinte du fichier, utilisateur.
- **Doublons de REGL (XRGV).** Le lot garde toutes les lignes. Le traitement aval écarte les doublons sur **ces 20 colonnes** : TYPE, TYPE_1, CATEG, EX, DAT_REGL, ORDONNANCE, N_REGL, D_EMIS, MIN, MISSION, PROG, ACTION, TITRE, BOP, UO, NAT, MATRIC, NOM, M_REGL, D_ECHE.
  - Sources : macro `DoublonsREGLEMENTS` et Power Query `Table.Distinct`.
  - Référence : 19 lignes, 1 187 153 025 FCFA. Restent 81 904 lignes pour 414 823 503 319.
  - Les doublons sont affichés dans Dépenses › Règlements sur ordonnances, onglet « Doublons écartés ».
- **Correspondants (F10).** En-têtes 1 à 12 ; conversion des millions en FCFA ; ligne Total ignorée.
- **Mouvements de fonds et effets.** Fichier « Mouvements Fonds et Effets.xlsx », 3 feuilles au format F1.
  - Regroupement = 3 premiers caractères de `C_IT` ; débit = `M_REGL` si `C_TYP_OP = D`, sinon −`M_REGL` ; somme par regroupement.
  - Libellés : 581 et 582 Fonds, 583 Effets, 584 Cartes, 181 Transferts, 512 Virements. (PQ `MVM_FE`, feuille masquée.)
  - Sert à la trésorerie oisive (SROT H, lignes « Mouvements d'effets » et « Mouvements de fonds »). **À CONFIRMER :** le lien n'est pas en formule, les montants de la Fiche de dépôts E57-E58 sont saisis.

---

## 5. Recettes : comment chaque ligne SROT est alimentée

La table complète est dans `alimentation-rubriques-recettes.csv`. Les règles par source suivent.

### 5.1 Pétrole (codes 103, 211, 261, 262, 263, 264, 265, 266)

1. **Récapitulatif BEAC (REC_BEAC).** Types payés dans le mois. Les codes BEAC (2000 RMP, 4000 redevance superficiaire, 6000 profit oil…) servent à choisir les comptes à extraire.
2. **Transferts 1812-201.**
   - Retirer les lignes sans société (N/A).
   - Qualifier chaque montant : `type` (IS, RMP, Dividendes, Redevance superficiaire, Profit oil, Discount et Boni, PIPES) et `societe` (NIF).
   - Preuve : OP BEAC, puis relevé BGFI (référence saisie).
   - Supprimer les montants non qualifiés, avec un motif.
   - Écran `pet-transferts` avec workflow : à qualifier → qualifié → écarté.
3. **Comptes par couple compte / nature.** Le type vient de `compte_suivi` (CSV). La société vient de `N_MATTIR` rapproché du matricule.
4. **Consolidation.** Montant par type × société × mois. RD Model › Pétrole a un bloc par compte / nature (ex. `4781-11N04` IS PÉTROLE BRUT, code 103), puis une ligne par société. Une ligne « DEDUCTION TVA PERENCO » existe dans le bloc RMP : **À CONFIRMER**, saisie manuelle négative.
5. **Report dans la SROT** : `code` × mois = somme du bloc portant ce code.
   - Correspondance : IS → 103 ; RMP et RMP gaz → 261 ; redevance superficiaire → 263 ; dividendes → 211 ; profit oil → 262 ; gaz → 265 ; bonus et discount → 264 ; pipes, vente État gaz, autres → 266.
6. **Rapprochement DRPHP.** Saisie du montant DRPHP par type × mois ; écart = GESPOF − DRPHP. Commentaire obligatoire si l'écart n'est pas nul, avant validation.

Référence janv.–nov. 2025 (millions) : IS 148 571,672 ; RMP 212 775,990 ; RS 2 469,088 ; DIV 133 118,426 ; PO 97 337,953 ; gaz 795,297 ; bonus 11 936,737 ; discount 10 919,852 ; pipes 4 281,605.

### 5.2 Douanes (code 300)

- **DOMF par compte × mois** = somme `M_REGL` de l'extraction VIDR. Comptes 4784-1* : opérations bancaires seulement.
- **Total douanes (code 300)** = DOUANE A CREDIT (12 comptes) + DOUANE AU COMPTANT (12) + DOUANE MANUELLE (4784-31) + RUSID (4663-218, via MCPT) + COMPTE DE TRANSFERT (1812-101 à 107, 111).
  - RD Model › Douanes ligne 43 = `SUM(l.15, l.28, l.30, l.32, l.41)`.
  - Report : `Recettes!C17 = SUMIF(Douanes!D, 300, mois) / 1e6`.
- **Rapprochement** : colonnes DOMF, DRPHP, ÉCART, comme le tableau du manuel SROT p. 24.
- **Référence** : 426 155 720 583 FCFA de janvier à novembre ; RUSID 738 519 571.

### 5.3 Impôts (codes 1xx, 2xx, 3xx de la feuille Impôts)

- **RD Model › Impôts** : une ligne par recette DGI avec son code SROT, saisie mensuelle en millions.
  - Report : `Recettes!Cx = SUMIF(Impôts!B, code, mois)`.
  - Lignes concernées : codes 184 et 185 (TVA brute et précomptée), 186 à 192, 156, 163, 119, 104, 105, 121, 124, 127, 128, 139, 147, 140, 138, 199, 213, 270, 290, 250, 317, 310 à 319, 314A, 315A, 190, 189, 181, 130, 200 (recettes à répartir).
- **Contrôle** : `Montant Impot RD` = recettes hors pétrole − douanes + remboursements TVA (l. 23 et 24) − retenues assurance maladie (420) − pensions (410). On le compare à `Impôts!C141` (« RECETTES BRUTES HORS PETROLE EN BUDGETAIRE »). L'écart est affiché dans Recettes › Fiscales (DGI) › Par mode de recouvrement.
- **Traitement des opérations fiscales** (`Methods.RecettesImpots`, page `fis-appariement`) :
  1. Garder les opérations dont `int(C_IT[0:4])` ∈ {1812, 4781, 4783}.
  2. Retirer les prises en charge (4781, 4783) sans `C_NAT`.
  3. Garder `C_NOP` ∈ {B, N}, ou `C_IT = 1812-211` (précompte TVA).
  4. `PETROLE` = `N_REGL` présent dans la feuille Pétrole du suivi.
  5. **Appariement transfert ↔ prise en charge** : un transfert (1812) est pris en charge s'il existe une prise en charge (4781, 4783) de même `N_MATTIR` **et** même `M_REGL`. On recopie alors la date, le n° de règlement, le compte et la nature de la **première** prise en charge trouvée. Décision SOF : appariement un à un, cas ambigus (plusieurs candidats) envoyés à l'agent.
  6. **Table** = `Comptes[Compte = compte pris en charge].Table` ; **code RF** = `Tables[TABLE, NATURE].CODE`.
  7. Cas particuliers :
     - `1812-211` → RF5 ;
     - aucune table trouvée → RF137 (recettes à répartir) ;
     - opération pétrolière : IS → RF36, Dividendes → RF76, sinon RF80.
  8. **À CONFIRMER :** la correspondance RF → codes SROT de la feuille Impôts. Elle est dans le classeur de suivi des recettes fiscales, non reçu. En attendant, la feuille Impôts reste une saisie par code.

### 5.4 TVA (codes 400 et 401 ; TVA brute 184, précomptée 185)

Règles d'Analyse TVA.xlsm, colonnes calculées de la feuille TVA DC :

- `EXERCICE` = « Courant » si `YEAR(D_EMIS) = annee`, sinon « Antérieur » (manuel SROT p. 23).
- `REG` = montant de la ligne IG de **même montant** `M_REGL` (recherche exacte), sinon 0.
- `N_OP` = `C_NOP` de cette ligne IG, sinon « X » (non trouvé).
- `MOIS` = mois de `DAT_REGL` ; `OIL` = « Pétrole » si `MATRIC` ∈ SOCIETES.Matricule, sinon « Hors Pétrole ».

Ensuite :

- **SROT** : remboursements = somme de `REG` par EXERCICE × MOIS (PQ « TCD TVA DC » puis RD Model › Analyse TVA). Code 400 si Courant, 401 si Antérieur. **Seuls les mandats DC retrouvés dans IG comptent.** Référence 2025 : 10 lignes, 164 847 149 FCFA.
- **Rapprochement par montant seul** (risque de faux appariement si deux mandats ont le même montant) : GESPOF signale tout montant IG apparié deux fois. Proposer un appariement plus strict (montant + matricule) derrière `compat_excel = false`. **À CONFIRMER.**
- **TVA nette SROT** (ligne T.V.A.) = brute (184) + précomptée (185) − remboursements courants (400) − arriérés (401).
- **Synthèse TOFE** (mois choisi, nature Pétrole ou Hors pétrole) :
  - RAP sur TVA = Σ `RAP` des mandats émis jusqu'au mois, pour la nature ;
  - Règlements courants et arriérés = tableau croisé TVA TOFE ;
  - Liquidations = RAP + règlements courants ;
  - Recettes à répartir (hors pétrole).

  Affichage en FCFA, millions et milliards.
- **RMP Assala** : montant USD fixe (3 000 000) × taux moyen USD/XAF du mois, saisi par mois.

### 5.5 Correspondants, recettes (codes AZ à AAG)

`CorrespondantsR(Catégorie)` :

| Catégorie | Code |
|---|---|
| Agences Comptables, ANGT | AZ |
| Autres Correspondants, Correspondants : CNSS, Correspondants : Fonds de Dev. du Sport, Assurance Maladie CNAMGS | AAA |
| Cautions | AAB |
| Collectivités Locales | AAG |
| Consignations | AAC |
| Excédents | AAD |
| Fonds Communs | AAE |
| sinon | NONE (ligne listée, non comptée) |

Les codes AAF (Fonds divers) et AAH (Virements à effectuer) existent dans la SROT mais ne sont produits par aucune règle (code commenté dans la macro) : ils restent alimentés par ajustement seulement.

### 5.6 Appuis, avances et emprunts (codes AUU, AV, AW, AX, AY, AY2, AY3)

Chaque ligne de la feuille porte un `CodeM` qui récupère, en millions, la ligne des dépenses manuelles de même code :

| Ligne | CodeM | Code SROT |
|---|---|---|
| Avance BEAC | AAE5 | — |
| BTA émission | AAE1 | AV (Recettes › Emprunts › BTA) |
| BTA remboursement | AAB | (dépenses AAB) |
| OTA émission | AAE4 | AUU |
| OTA remboursement | AAE3 | — |
| Facilité émission | AAE2 | AW |
| Facilité remboursement | AAC | (dépenses AAC) |
| Emprunts extérieurs | AAE6 | AY2 |
| Emprunts intérieurs | AAE7 | AY |
| DTS | AAE9 | AX |
| Appuis budgétaires | AAE8 | AY3 |

Les lignes BAD, Banque Mondiale, BADEA, BDEAC, FMI et AFD viennent de `Données Manuelles`, lignes 71 à 76 (alimentent Tirages l. 18-24). Le net « Bons du Trésor » = émission − remboursement, pour l'affichage seulement.

---

## 6. Dépenses : règles de fléchage exactes

Ces cinq fonctions ont été réimplémentées et comparées au classeur : **100 % identiques** (2 338 règlements, 70 avances, 1 899 crédits délégués, 360 et 441 correspondants). Les reprendre telles quelles.

### 6.1 `Reglements(CATEG, TYPE, TITRE, NAT, MDR = 0)`

Notations : `nat3 = floor(NAT / 1000)`, `nat4 = floor(NAT / 100)`.

- Si `CATEG ∉ {REG, TPG}` ou `MDR ≥ 700` → "" (**ligne non comptée** : AGC, modes de règlement 7xx et plus).
- **TYPE = ANT** (exercices antérieurs) :
  - TITRE 1 → C ;
  - TITRE 2 → A si `nat3 = 661`, B si NAT ∈ {669101, 664905, 664904, 661905, 661904, 661903, 661902, 661901}, sinon B2 ;
  - TITRE 3 → D ;
  - TITRE 4 → E si `nat4 = 6451`, F si `nat3 = 631`, G si `nat3 = 646` ou `nat4 = 6454`, sinon H ;
  - TITRE 5 → I ; TITRE 6 → M.
- **Sinon** (exercice courant) :
  - TITRE 1 → S ;
  - TITRE 2 → O si `nat3` ∈ {669, 663} ou NAT ∈ {661103, 661107}, **sinon ""** (la solde courante vient des dépenses manuelles) ;
  - TITRE 3 → Y si `nat3 = 611`, X si `nat3 = 612`, sinon Z. **Bogue :** le test V (`nat3 = 6051…`) n'est jamais vrai, voir section 14 ;
  - TITRE 4 → AA si `nat4 = 6451`, AB si `nat3 = 631`, AC si `nat3 = 646`, AE si `nat3 = 648`, sinon AG ;
  - TITRE 5 → AH ; TITRE 6 → AK2.

Référence : 178 954 289 121 FCFA restent sans code (AGC 178 201 047 343 ; REG 753 241 778). C'est voulu : ils ne vont pas en SROT. Les afficher dans un onglet « Non retenus en SROT », avec le motif.

### 6.2 Avances au budget

- **TITRE** = `Titre_AB(C_NAT, cdel = false)`.
- **CODE** :
  - si `C_NAT < 100` → `ABCD(C_IT, C_NOP, C_NAT, RIGHT(annee, 2))` ;
  - sinon → `Reglements("REG", EXERCICE, TITRE, C_NAT)`.
- **Titre_Bud** = `TitreAvances(C_NAT, LEN(CODE), TITRE)`.
- **`ABCD(compte, OP, nat, an)`** : renvoie "" si OP ∉ {N, B}.
  - Avance de l'exercice (`RIGHT(compte, 2) = an`) :

    | Nature | Code |
    |---|---|
    | 12, 653104 | AK1 |
    | 51 | X |
    | 53 | V |
    | 56, 611102 | Y |
    | 54, 55, 57, 59, 619101, 613201, 613209 | Z |
    | 61 | AA |
    | 63 | AB (619101 n'est jamais atteint, bogue) |
    | 52, 58, 67, 69 | AK2 |
    | 71, 72, 79 | AH |

  - Avance d'un exercice antérieur :

    | Nature | Code |
    |---|---|
    | 31, 33 | A |
    | 41, 42, 44 | B |
    | 12 | M |
    | 51, 53, 56, 54, 55, 57, 59 | D |
    | 61 | E |
    | 63 | F |
    | 52, 58, 67, 69 | M |
    | 71, 72, 79 | I |

- **`TitreAvances(num, longueur_code, titre)`** : 0 si le code est vide. Sinon, si titre = 0 :

  | num | Titre |
  |---|---|
  | 44, 41 | 2 |
  | 54, 55, 57, 59, 56, 51, 53 | 3 |
  | 63, 61 | 4 |
  | 71, 72, 79 | 5 |
  | 52, 58, 67, 69, 12 | 6 |

  Sinon, le titre reçu.
- **`Titre_AB(nat, cdel)`** : `g = floor(nat / 10000)`.

  | g | Titre |
  |---|---|
  | 67 | 1 |
  | 66 | 2 (et 0 si cdel) |
  | 60, 61, 62 | 3 |
  | 63, 64 | 4 |
  | 20 à 26 | 5 |
  | 65 | 6 |

  Si cdel = false et `nat ≤ 100` → 0.
- **Référence** : 61 007 424 472 FCFA, dont 28 151 526 668 sans code (non comptés en SROT).

### 6.3 Crédits délégués

- `NATURE = int(RIGHT(C_REF2, 6))`.
- `Exercice` = Courant si `floor(C_REF1 / 1e8) = prefixe_ad`, sinon Arriéré.
- Lignes `C_NOP = R` exclues.
- Agrégation par Exercice × Mois × C_NOP × NATURE.
- `Code` = D1 (arriéré) ou AI (courant) si `C_NOP` ∈ {N, B}, sinon "".
- `Titre` = `Titre_AB(NATURE)`.
- Référence : courant 29 428 790 718 ; arriéré 3 437 043 454.

### 6.4 Correspondants, dépenses (`CorrespondantsD(Catégorie, C_IT)`)

| Catégorie | Code |
|---|---|
| Agences Comptables, ANGT | AJ |
| Dettes Croisées | W |
| Assurance Maladie CNAMGS | AL |
| Autres Correspondants | AO |
| Correspondants : CNSS | AN |
| Correspondants : Fonds de Dev. du Sport | AM |
| Autres Op. de Trésorerie : Fds de sécurité | AY |
| Cautions | AP |
| Collectivités Locales | AX |
| Consignations | AQ |
| Excédents | AR |
| Bonus Collecteurs, Bonus Gestionnaires, Bonus Sces Centraux | AS |
| Fonds Divers, Fonds Divers : Appui action du Gvt | AV |
| Primes d'incitation | AT |
| Fonds Communs | AS si C_IT = 4663-278 ; AT si C_IT ∈ 4663-270 à 4663-277 ; sinon AU |
| F.E.R. | AW |
| sinon | NONE |

### 6.5 Dépenses manuelles (Depenses Manuelles.xlsm › Imputations Dépenses → codes)

- **Colonne « Brute »** :
  - OUI = saisie directe, effacée à l'initialisation du mois (macro `Initialiser`) ;
  - NON = calculée depuis une feuille auxiliaire.
- **Correspondance des codes** (RD Model › Données Manuelles, colonne CODE) :
  - intérêts dette intérieure (l. 5) → Q ; extérieure (l. 11) → R ;
  - intérêts BTA → U ; facilités et agios → T ;
  - principal intérieur DGD → AAA ; principal OTA → AAE3 ; principal extérieur → AZ ;
  - BTA remboursements → AAB ; BTA tirages → AAE1 ;
  - facilités remboursements → AAC ; facilités tirages → AAE2 ;
  - solde permanente → N ; MONP → P ; rappel → O ; pensions → AF ;
  - fonds de riposte → AO2 ; fonds de solidarité → AO3 ;
  - DTS remboursements → AAD ; émission OTA → AAE4 ; avance BEAC → AAE5 ;
  - emprunts extérieurs → AAE6 ; intérieurs → AAE7 ; DTS tirages → AAE9 ; appuis budgétaires → AAE8 ;
  - retenues pension → 410 ; retenues assurance maladie → 420.
- **Liaisons des feuilles auxiliaires** (à reproduire comme calculs GESPOF) :

  | Ligne d'imputation | Source |
  |---|---|
  | Intérêts moratoire, divers | Dette Brute D19 |
  | DGCP | Dette Brute D20 |
  | Intérêt bancaire intérieur | Dette Brute D21 |
  | Intérêts OTA | −(Récap BTA OTA C11 + C12) |
  | Intérêts extérieurs (5 lignes) | Dette Brute D31 à D35 |
  | Intérêts BTA | −Récap BTA OTA C5 |
  | Intérêts facilités | Principal facilités C36 |
  | Agios | Agios et intérêts sur facilités C10 |
  | Principal intérieur | Dette Brute D13 à D16 |
  | Capital OTA | −(Récap C8 + C9) |
  | Principal extérieur | Dette Brute D26 à D29 |
  | BTA remboursements | −Récap C4 |
  | BTA tirages | Récap C3 + C6 |
  | Facilités remboursements | Principal facilités C35 |
  | Facilités tirages | Principal facilités C34 |
  | Riposte | Riposte C55 (fonctionnement) et C30 (investissement) |
  | Solidarité | Solidarité C28 + C36 |
  | Émission OTA | Récap C7 + C10 |

- **Récap BTA OTA** : en FCFA malgré l'en-tête « millions » (écart E10).
- **Contrôle** : écart solde et pensions avec les déversements IG (RCDD) et les états liquidatifs.

### 6.6 Formule d'une rubrique de dépense (RD Model › Dépenses)

Pour chaque code (sauf crédits délégués), en millions :

```
Correspondants_dépenses[code, mois]
+ Manuelles[code, mois] / 1e6
+ Règlements[CODE = code, MMM = mois] / 1e6
+ Avances[CODE = code, MMM = mois] / 1e6
```

Crédits délégués : D1 (ligne « C2. Crédits délégués », exercices antérieurs) et AI (« G. Crédits délégués », exercice) = `SUMIFS(Montant, Mois, Code) / 1e6`.

Totaux :

- Exercices antérieurs = l. 6 + 11 + 13 + 15 + 17 + 24 + 30 + 32.
- Exercice = l. 36 + 41 + 50 + 57 + 70 + 72 + 74 + 76 + 79.
- TOTAL DES DEPENSES BUDGETAIRES = antérieurs + exercice.
- Sans ordonnancement = Σ l. 87 à 109.
- TOTAL DES REGLEMENTS = budgétaires + sans ordonnancement.

Recettes, en millions :

- TOTAL RECETTES BUDGETAIRES = PETROLE + HORS PETROLE.
- HORS PETROLE = fiscales (A à E) + autres (F, G) + 200.
- TOTAL DES RECETTES = budgétaires + emprunts + non budgétaires.

---

## 7. Ajustements manuels

- **Saisie** : date, nature (Recette ou Dépense), classe, type 1, type 2, type 3, montant (positif augmente, négatif réduit), motif.
- **Code** = `CODE1 & CODE2 & CODE3 & CODE4`, par la cascade du formulaire `EnregistrementOP`. La liste des codes valides et leur libellé est dans `ajustements-nomenclature-*.csv`. GESPOF propose ces listes en cascade et ne laisse pas saisir un code libre.
- **Stockage d'origine** : en millions (`TextBox / 1e6`), recette en colonne J, dépense en I, solde K = K(précédent) + J − I. GESPOF stocke en FCFA.
- **Impact** : `Reporting recettes` (et `dépenses`) [code, mois] = `SUMIFS(montant, Mois, Code)`. La ligne SROT impactée est donnée par `correspondance-ajustements-*.csv`. La ligne *n* du RD Synthèse vaut RD Model ligne *n* + Reporting ligne *n*+1 (recettes) ou *n* (dépenses).
- **Pas de suppression** : contre-passation liée à l'opération d'origine. Refus sur une période validée.
- **Bogues du formulaire** (choix multiples inatteignables) : section 14.

---

## 8. SROT

### 8.1 États consolidés (`srot-recettes`, `srot-depenses`)

Montant(code, mois) = RD Model (part automatique et manuelle) + ajustements. Totaux comme en 6.6.

### 8.2 Situation résumée (`srot-situation`), feuille SROT

Trois colonnes : cumul à fin du mois précédent (C), mois (D = E − C), cumul à date (E).

**Mois validés.** Si `date_situation ≤ dernier mois validé`, les valeurs sont lues dans l'**archive** (`srot_archive` = feuille Cumul SROT, une colonne par mois, écrite à la validation). GESPOF écrit cette archive au moment de la validation et ne recalcule plus un mois validé.

**Calcul d'un mois ouvert** (colonne E, cumul à date ; RB = Recettes Budgétaires, colonne F ; R = Recettes ; D = Dépenses ; cumul des mois ≤ mois de situation) :

| Ligne | Formule |
|---|---|
| A. Balance d'entrée | balance initiale (millions) ; colonne D = G du mois précédent |
| B. Recettes budgétaires brutes | Recettes fiscales + non fiscales + cotisations sociales + autres recettes |
| Recettes fiscales | RB F52 ; détail : IS F10, personnes F16, capitaux mobiliers F24, propriété F26, biens et services F31, douanes F43, autres F45 + F50 |
| Recettes non fiscales | RB F87 ; participations F56, foncier F61, pétrolier F63, minier F71, forestier F73, autres F75 |
| Cotisations sociales | RB F93 ; **bogue :** « Cotisations retraite » lit F93 (total) et « Prélèvements sociaux » lit F94 (retraite), voir section 14 |
| C. Dépenses budgétaires | Exercices antérieurs (D l. 4) + exercice courant (D l. 34) |
| Antérieurs, détail | Bourses D18 ; agences comptables D28 ; dépenses diverses de fonctionnement D6 + D11 + D13 + D17 − D18 ; autres investissements D24 ; autres = reste ; ANGT 0 |
| Courant, détail | Personnel D36 ; pensions D66 ; intérêts D41 ; agences comptables D76 ; bourses D58 ; investissement D70 ; autres fonctionnement = reste |
| D. Dépenses nettes de trésorerie | D85 − R91 − D107 − D108 − D109 + R23 + R24 |
| D, détail | Capital dette extérieure D105 ; intérieure D106 ; remboursements TVA R23 + R24 ; agences comptables hors budget D87 + D88 + D91 + D92 + D102 − R92 ; correspondants D89 + D93 − R93 ; cautions et consignations D94 + D95 − R94 − R95 ; excédents D96 − R96 ; fonds communs D98 + D99 + D100 − R98 ; fonds divers D101 + D104 − R99 ; collectivités D103 − R100 ; virements divers D97 − R97 |
| E. Solde | A + B − C − D |
| F. Financement | Avances BEAC (0) + emprunt obligataire international R88 + sous-régional R87 + facilités R85 − D108 + BTA nets / OTA R83 + R84 − D107 + DTS R86 − D109 + appuis budgétaires R89 |
| G. Solde avec financement | E + F |
| H. Solde détaillé | Disponibilités + trésorerie oisive |
| Disponibilités | CUT = total CUT (Fiche E18) − BGFI ; numéraire = total postes (E46) ; chèques (saisie) ; Citi (E50) ; BGFI (E16), tout ÷ 1e6 |
| Trésorerie oisive | Carte Trésor, virements bancaires non régularisés, virements non effectués, transferts de dépenses non dénoués, mouvements d'effets, mouvements de fonds (Fiche E53 à E58) |
| I. Opérations en attente | H − G |
| J. Équilibre de trésorerie | G − H + I (= 0) |

**Contrôles de cohérence** (RD Synthèse › INITIALISATION) :

- RD : ressources = TOTAL DES RECETTES, charges = TOTAL DES REGLEMENTS.
- Équilibre : ressources EQUILIBRE BS38, charges BS100.
- SROT : recettes E8, dépenses E32 + E51, financement E67.
- « Différence de soldes » = 0 dans les deux cas : affiché sur Période en cours, bloquant pour la validation.

### 8.3 Résumé, soldes de gestion, fiche de dépôts

- **Résumé SROT** : A ; B (fiscales, non fiscales, recettes affectées CAS = cotisations sociales, autres) ; C.1 courant ; solde budgétaire courant B − C.1 ; C.2 antérieurs ; D ; E = A + B − C − D ; financement.
- **Soldes de gestion** :
  - exercices antérieurs = ouverture + recettes exceptionnelles (saisie) − dépenses antérieures ;
  - exercice courant = recettes (E8 − recettes exceptionnelles) − dépenses courantes ;
  - dépenses nettes de trésorerie (détail D) ;
  - solde global = 1 + 2 − 3 ;
  - financement (détail F).
- **Fiche de dépôts (CUT)** :
  - 14 comptes BEAC, CDC et BGFI (domiciliation, libellé, devise), montant au 01/01 et à la date de situation ;
  - 24 postes comptables ;
  - chèques, Citi, trésorerie oisive (6 lignes) ;
  - saisie par le Chef SOF, en FCFA.

### 8.4 Équilibre (`srot-equilibre`)

La version officielle publiée est **EQUILIBRE-Titrisation** : c'est elle que la macro `Affichage_Equilibre` exporte en PDF avec Garde, Sommaire, Recettes et Dépenses (écart E4 résolu). Pour chaque mois : prévision (D), exécution (E), taux. Pour le cumul : prévision cumulée, exécution cumulée, taux, RAR / LFI, RAR / LFR, taux / LFI, taux / LFR, exécution N-1 et variation, objectifs. Colonnes B (LFI) et C (LFR) issues de la loi de finances.

Exécution du mois (colonne E), à partir de R (Recettes) et D (Dépenses) du RD Synthèse :

| Ligne | Formule |
|---|---|
| Recettes DGI | R13 − R17 + R23 + R24 − R74 − R75 |
| Douanes | R17 |
| Pétrole | R3 |
| Cotisations sociales | R74 + R75 |
| Dons, legs | Autres recettes B5 / 1e6 |
| Recettes affectées (correspondants) | R90 |
| Cessions d'actifs | Autres recettes B6 / 1e6 |
| Autres recettes | Autres recettes B7 / 1e6 |
| 2. Recettes affectées | −Recettes affectées E6 |
| Tirages prêts projets | Tirages C6 |
| Tirages prêts programmes | Tirages C19 à C24 (BAD, BM, BADEA, BDEAC, FMI, AFD) |
| Titres, marché international | R88 |
| BTA nets | R84 − D107 (titrisation : Titrisation-charges C32 / C33) |
| OTA | R83 (Titrisation-charges C36 / C37) |
| Emprunt obligataire sous-régional | R87 |
| DTS | R86 |
| Banques commerciales | R85 − D108 |
| Charges financières | D41 + D150 (crédits délégués courants, titre 1) ; dont titrisation : Titrisation-charges B51 / 1e6 |
| Personnel | D36 + D151 |
| Biens et services | D50 + D152 |
| Transferts | D57 |
| Autres (titre 6) | D79 + D155 |
| Investissement, ressources propres | D70 + D154 |
| Investissement, FINEX | Tirages C6 |
| Amortissement intérieur | D106 + D90 (titrisation : B48 / 1e6) |
| Amortissement extérieur | D105 + D109 |
| Dépenses sur exercices antérieurs | D4, avec le détail par titre D140 à D145 = ordonnances par titre + crédits délégués arriérés par titre |
| Remboursements TVA | R23 + R24 |
| Agences comptables | D76 − R92 |
| Correspondants | D93 − R93 |
| Arriérés SOGARA | D91 + D92 |
| Primes | D98 |
| Collectivités locales | D103 − R100 |
| Autres | D87 + D88 + D89 + D102 − R98 |
| Hors budget, autres opérations | D104 |
| Hors budget, fonds divers | D101 − R99 |
| Hors budget, autres | D100 + D99 + D94 + D95 + D96 − R94 − R95 − R96 |

Soldes :

- A. Solde global = recettes brutes − dépenses budgétaires.
- B. Solde primaire = A + charges financières.
- C. Solde de financement = financement − charges de trésorerie.
- D. Solde de financement y compris hors budget = C − charges hors budget.
- E. Écart de financement = A + D.

Prévisions du mois (colonne D) :

| Ligne | Source |
|---|---|
| DGI | Prévisions › Recettes C141 |
| DGDDI | Prévisions › Recettes C145 |
| DGH | Prévisions › Recettes C157 |
| Charges financières | Tirages C57 + C58 |
| Amortissement intérieur | Tirages C55 |
| Amortissement extérieur | Tirages C56 |
| BTA nets | Tirages C52 |
| OTA | Tirages C49 |
| Prêts programmes | Tirages C33 |
| Banques commerciales | Tirages C60 |
| Biens et services, transferts, investissement, autres | Prévisions Dépenses, titres 3, 4, 5 et 6 (÷ 1e6) |
| Personnel | égal à l'exécution |

**Masquage par mois** (macro) : seules les colonnes du mois et du cumul s'affichent. Selon la loi, on masque la colonne LFR ou la colonne LFI.

### 8.5 Analyses

- **Recettes budgétaires** :
  - C = loi en vigueur (D si LFI, sinon E) ; F = exécution cumulée (correspondance nature → ligne RD en section 5) ; G = exécution du mois antérieur ;
  - H et J = F / C ; I et K = max(C − F, 0) ;
  - M = prévision de fin de mois (Prévisions › Recettes Cumulées, recherche par code nature, colonne du mois).
  - Lignes calculées : contrat de partage SOGARA = F103 − F97 − F91 − F63 − F57 − F43 − F11 ; cessions d'actifs = F11 + F57 + F63 ; recettes des correspondants = F43.
- **Recettes budgétaires (2)** : exécution par mois. **(% PLFR)** : comparaison N / N-1 au même mois.
- **HRE** : exécution brute − recettes exceptionnelles (saisie) ; taux brut et hors recettes exceptionnelles.
- **Recettes affectées** : par ligne (code, taux, bénéficiaire), montant(mois) = Recettes[code, mois] × taux. Total = somme des bénéficiaires. Exemples de taux : 121 → 7,4 % collectivités locales ; 310 à 312 → 70 % ; 314A → 42,08 % ou 57,92 %.
- **Dépenses et financement** : grille LF (titres, catégories, LFI / LFR) ; la colonne E prend la loi en vigueur.
- **Tirages** :
  - exécution par catégorie (prêts projets, prêts programmes BAD, BM, BADEA, BDEAC, FMI, AFD ← Appuis, avances et emprunts l. 17-23) ;
  - prévisions (l. 26-38) ;
  - titres (l. 48-52) ; dette DGD (l. 54-58) ;
  - facilités nettes (l. 60-62).
- **Autres recettes** : dons, cessions, autres (saisie mensuelle en FCFA).
- **Titrisation-charges** : flux BTA et OTA (émissions, titrisation, reprofilage, remboursements, rachat, intérêts précomptés ou courus, prime d'émission), encours ; ventilation titrisation / hors titrisation. Saisie en FCFA.
- **Comparaison N-1** : Recettes Ex Ant (section 3.3).

---

## 9. Validation, clôture, publication

- **Valider le mois** (CHEF_SOF) est refusé si l'une de ces conditions n'est pas remplie :
  - tous les lots attendus sont présents ;
  - les écarts pétrole, douanes et TVA sont commentés ;
  - les 9 points d'attention sont cochés (manuel SROT p. 34) ;
  - aucun RAP n'est négatif ;
  - les deux « différences de soldes » valent 0 ;
  - aucune ligne n'est sans code (sinon justification).
- **Effet de la validation** : écriture de l'archive `srot_archive` (une valeur par ligne SROT et par mois, équivalent de Cumul SROT), période en lecture seule.
- **Rouvrir** : motif obligatoire, historique conservé.
- **Publier** : version figée. Composition du PDF officiel :
  - SROT : Garde, Sommaire, EQUILIBRE-Titrisation, Recettes, Dépenses, et Analyse en option ;
  - exécution : Garde, Sommaire, Garde SRFT, Résumé-Titrisation, Titre, Titre_Nature, Mission_Programme, RAP Synthèse ; avec option recettes : Recettes Budgétaires (2), (% PLFR), (HRE).

> **Correction RAP (lot 11)** — les totaux SPEC §17 / ECARTS E-08 (484 542 991 731 / 519 619 201 718 / 1 004 162 193 449) sont faux. Référence RAP Global.xlsx (21/11/2025) : antérieurs **980 432 108 973** · courant **454 344 874 915** · total **1 434 776 983 888**.

---

## 10. Exécution budgétaire

### 10.1 Situation des RAP (`Methods.donnees_rap`)

Entrées :

- XRAV (RAP mode BOP) ;
- RAP avant BOP (fichier fixe, colonnes `MINISTERE` renommée `MINISTÈRE`) ;
- CDEL (DC) ;
- OP hors RAP.csv ;
- date de valeur.

Étapes :

1. RAP avant BOP : exclure `NATURE = 'COTISATIONS INTERNATIONALES'` et garder `C_CATEG = ENT`.
2. BOP : exclure les MDR 710, 730, 750, 780, 800, 850, 900 ; EX 2015 seulement si ENT ; EX > 2015 tous. `Invest` = « Investissement » si `floor(NAT / 100000) = 2`, sinon « Fonctionnement » (information).
3. Concaténer BOP et avant BOP.
4. Exclure les ordonnances de `OP hors RAP.csv`.
5. Garder `C_CATEG` ∈ {TPG, AGC, ENT}.
6. Calculs :
   - `Mois = MONTH(D_EMIS)` ;
   - `Arriérés = RAP` si `ECHÉANCE + delai ≤ date_valeur`, sinon 0 ; `Instances` = complément ;
   - `STATUT` = Arriérés si Instances = 0, sinon Instances ;
   - `time_to_RAP` = jours restants avant de basculer en arriéré ;
   - `EXERCICE` = CRN si `EX = année(date_valeur)`, sinon ANT ;
   - `TYPE` = INV si `TIT = 5`, sinon FCT (décision : titre 5, comme le manuel).
7. CDEL : garder `RAP > 0`.
8. Sorties : RAP (trié par TYPE puis ÉCHÉANCE), CDEL, et six vues ANT ou CRN × TPG, ENT, AGC.

### 10.2 Exécution des dépenses (`Methods.donnees_dep`)

1. Règlements (REGL dédoublonné, section 4) : garder `CATEG = REG` ; retirer le titre 2 de l'exercice courant (`TITRE ≠ 2` ou `TYPE = ANT`).
2. `autre_regl` = règlements dont l'ORDONNANCE n'est ni dans ORDOS ni dans les RAP antérieurs → onglet « Règlements hors RAP et ordonnances ». Afficher leur part dans le total des règlements.
3. Ajouter les règlements **manuels** (Depenses Manuelles › Dépenses Simplifiées) :

   | Ligne | Date | Imputation |
   |---|---|---|
   | Intérêts de la dette (mois i) | 15/i | MIN 53, MISSION 35, PROG 556, TITRE 1, NAT 671111 |
   | Pensions | 28/i | MIN 51, MISSION 60, PROG 703, TITRE 4, NAT 645601 |
   | Solde permanente | 25/i | répartie au prorata des lignes LF du titre 2 (`LF / Σ LF titre 2`), NAT 661801 |

   Tous ces règlements : `EX = année`, `TYPE = EX`, `STATUT_ORDO = false`.
4. Ordonnances : garder `EX = année`. `autre_ordo` est calculé **après** ce filtre, il est donc toujours vide (bogue, section 14). Le calculer avant.
5. Calculs : `G_NAT = floor(NAT / 10000)`, `Mois`, libellés `code:libellé` (programme, mission, ministère), `STATUT_RAP` = ORDONNANCE présente dans les RAP antérieurs.
6. **Tableaux** (Analyse des Règlements › Titre_Nature, par titre × grande nature) :

   | Colonne | Formule |
   |---|---|
   | Dotation | Σ LF[LF] (NAT = G_NAT, TITRE) |
   | Ordonnancé | Σ ORDOS[M_BRUT] (G_NAT, TIT) + Σ Règlements[M_REGL] (G_NAT, TITRE, STATUT_RAP = faux, STATUT_ORDO = faux) |
   | % Ord | Ordonnancé / Dotation |
   | Règl. sur Ex. | Σ Règlements (TYPE = EX) |
   | Restes sur Ex. | Ordonnancé − Règl. sur Ex. |
   | Instances / Ant. | Σ RAP_ANT[RAP] (G_NAT) |
   | Règl. / Ant. | Σ Règlements (TYPE = ANT) |
   | Restes / Ant. | Instances − Règl. / Ant. |
   | Total règlements | Règl. sur Ex. + Règl. / Ant. |

   Blocs ajoutés par titre :
   - avances au budget (Titre_Bud × EXERCICE EX / ANT) ;
   - crédits délégués (Titre × Courant / Arriéré) ;
   - agences comptables (RD Model › Dépenses O76 + O28, ×1e6 ; antérieures O28) ;
   - ajustements (Reporting dépenses O41… ×1e6 ; antérieurs O11…).

   « Titre » = somme des blocs ; « Mission_Programme » = même calcul par MISSION × PROG.
7. **RAP Synthèse** :
   - lignes ENT, AGC, TPG : Σ RAP par C_CATEG × TYPE (FCT / INV) × EXERCICE (ANT / CRN) ;
   - ligne Crédits délégués : Σ CDEL[RAP] (colonne P / 2 dans la formule, car le total est inclus), placée en CRN si l'année de CDEL = l'année de l'exercice, sinon en ANT.
   - Référence : antérieurs 484 542 991 731 ; exercice 519 619 201 718 ; total 1 004 162 193 449.

### 10.3 Résumé de l'exécution

Même structure qu'EQUILIBRE (Résumé, Résumé-Titrisation), même masquage par mois et par loi.

---

## 11. Rapports

- **Fiche SROT (MBCP)** : modèle Word `Fiche [Template].docx`, rendu par docxtpl avec le dictionnaire {Nom: Valeur} de `Données Rapports.xlsm › Table Rapport`. GESPOF reproduit cette table de variables (Nom, Valeur calculée depuis la SROT validée) et rend le modèle avec une bibliothèque PHP équivalente (PhpWord TemplateProcessor). Export Word et PDF. **À CONFIRMER :** la liste des variables (fichier non reçu).
- **Note CGE** (macro `Fiche_MBCP` du RD Synthèse) :
  - deux modèles, « Note CGE.docx » ou « Note CGE Simplifiée.docx » ;
  - signets remplis depuis une feuille : colonne C = nom du signet, D = nombre d'occurrences (signet, signet1, signet2…), G = texte ;
  - **À CONFIRMER :** la feuille source.
- **Tableau de bord des opérations du Trésor** : SROT validée + données hors SROT (Brent et USD/XAF sur au moins 6 mois, fournis par le SCR ; utilisation des OTA ; TMP / PMP ; débits d'office trimestriels ; PIB), saisies dans des grilles dédiées.
- **Exécution au format DGBFiP** (Exécution DGBFiP.xlsm) :
  - paramètres : année, loi, mois (le caractère de colonne de la feuille Recettes = `CHAR(97 + 2 × mois)`, d'où une colonne mois et une colonne cumul) ;
  - DGBFiP_Recettes : article → ligne RD Recettes (CSV) ;
  - DGBFiP_Dépenses : titres et catégories, ordonnancements et règlements à fin de mois ;
  - DGBFiP_Trésorerie_Financement : amortissements depuis Compléments_Dépenses (÷ 1e6) ;
  - DGBFiP_CAS et DGBFiP_ADP ; balances mensuelles F13.
  - Les en-têtes « LFR 2020 » et « LFI 2019 » sont faux (écart E11) : les tirer du paramétrage.
- **Publications** : versions, auteur, date.

---

## 12. Modèle de données à compléter

Tables existantes à garder (voir le brief de Williams). À ajouter ou compléter :

| Table | Champs principaux |
|---|---|
| `operation_brute` | lot, colonnes du format (JSONB `donnees` + colonnes indexées : compte, nature, montant, date, n_regl, ordonnance, matricule, c_nop, mdr) |
| `ligne_flechee` | operation (ou agrégat), source (REGL, AVANCE, CDEL, CORR_R, CORR_D, MANUELLE, PETROLE, DOUANE, IMPOTS, TVA, AAE), regle_appliquee, code, mois, montant, `exclue_motif` |
| `montant_mensuel` | exercice, code, mois, origine (AUTO, MANUEL, AJUSTEMENT), montant |
| `petrole_qualification` | operation, type, societe_nif, preuve (OP BEAC, BGFI), statut, motif |
| `rapprochement` | domaine (PETROLE, DOUANE, TVA), cle (compte ou type), mois, gespof, externe, ecart, commentaire |
| `tva_appariement` | mandat DC, ligne IG, montant, exercice (Courant / Antérieur), oil |
| `saisie_grille` / `grille_valeur` | grille (DETTE_BRUTE, RECAP_BTA_OTA, FACILITES, AGIOS, RIPOSTE, SOLIDARITE, IMPUTATIONS, FICHE_DEPOTS, AUTRES_RECETTES, TITRISATION, HORS_SROT_TDB), ligne, mois, montant FCFA |
| `operation_ajustement` | date, nature, code (cascade), libellés 1 à 3, montant FCFA signé, motif, auteur, `contre_passation_de` |
| `srot_archive` | exercice, mois, ligne SROT, valeur cumulée (millions, 6 décimales) |
| `rap_situation` | situation (date de valeur), ordonnance, n_lig, echeance, statut, exercice, type, invest, c_categ, rap, m_brut… |
| `recette_exceptionnelle` | exercice, mois, code, montant, motif |
| `point_attention` | période, n° (1 à 9), coché, commentaire, auteur |

---

## 13. API (motif à suivre)

- Une ressource par page : `GET /api/v1/sof/{module}/{page}?exercice=&mois=&vue=mois|cumul&unite=FCFA|M`.
- Actions : `POST …/recalculer` (asynchrone, Messenger), `POST …/rapprochement/{cle}/commentaire`, `POST /api/v1/sof/periodes/{id}/valider` (et `rouvrir`, `publier`).
- Exports : `GET …/export?format=xlsx|pdf|docx`.
- Chaque montant renvoyé porte un `drill` (URL des lignes qui le composent).

---

## 14. Bogues et anomalies relevés dans les macros (décision par défaut)

| # | Où | Constat | Par défaut (`compat_excel = true`) | Corrigé (`false`) |
|---|---|---|---|---|
| B1 | VBA `Reglements`, titre 3 courant | `nat3 = 6051…6053` : nat3 a 3 chiffres, test jamais vrai, V (services publics) jamais attribué | Reproduire | `nat4 ∈ {6051, 6052, 6053}` → V |
| B2 | VBA `ABCD` | 619101 présent dans Z et AB : seul Z est atteint ; 653104 en double (sans effet) | Reproduire | **À CONFIRMER** avec le SOF |
| B3 | VBA `Reglements`, titre 2 courant | Code vide sauf O : la solde courante vient des dépenses manuelles | Voulu | — |
| B4 | PQ Crédits délégués | Préfixe 25 en dur | Paramètre `prefixe_ad` | — |
| B5 | Formulaire d'ajustement | « Autres transferts et subv. » dans 5 cas (seul « a » atteint) ; « Autres taxes (RF) » en 4 et 5 | Reproduire la cascade | Listes dédoublonnées |
| B6 | Feuille SROT l. 27-28 | Cotisations retraite = total F93, prélèvements = F94 (retraite) : décalage d'une ligne | Reproduire | Retraite F94, prélèvements F95 |
| B7 | `Methods.donnees_dep` | `autre_ordo` calculé après le filtre, toujours vide | Corriger (calculer avant) | — |
| B8 | Analyse TVA | Appariement DC ↔ IG par montant seul | Reproduire, signaler les doublons | Montant + matricule |
| B9 | RD Model › Recettes, CODES TOFE | 3 cellules contiennent des montants | Code pris dans le libellé | — |
| B10 | Récap BTA OTA | En-tête « millions », valeurs en FCFA | Stocker en FCFA | — |
| B11 | Exécution DGBFiP | En-têtes « LFR 2020 » et « LFI 2019 » | Tirer du paramétrage | — |
| B12 | RD Synthèse › Dépenses l. 121-126 | Contrôle crédits délégués arriérés divisé par 1 000 (au lieu de 1e6) | Ignorer (contrôle seul) | — |
| B13 | INITIALISATION | Balance initiale étiquetée « millions », en FCFA | FCFA | — |
| B14 | RAP antérieurs | Le manuel dit de filtrer ANT, le classeur garde CRN et ANT | Toutes lignes EX ≤ N-1 | — |

---

## 15. Requêtes SQL à vérifier (seul travail laissé à Williams)

L'agent écrit ou complète chaque requête dans `Sql/`, avec des **paramètres liés**, puis la marque `-- A VERIFIER PAR WILLIAMS`. Il ne doit pas inventer de nom de table Oracle : il se base sur les fichiers existants et note `TODO table` s'il en manque un.

| Preset | Écran | Colonnes de sortie (ordre exact) | Filtres |
|---|---|---|---|
| ig-cdel-4742 | VIDR | F1 (20 colonnes) | dépenses ; C_NOP N, B ; compte LIKE '4742-%' ; D_CPTA entre le 01/01 et la date de situation |
| ig-avances-etat / -postes | VIDR | F1 | dépenses ; N, B ; 4701-5% / 4706-1% |
| ig-tva | VIDR | F1 | compte 4781-31, nature 81 |
| ig-douanes | VIDR | F1 | 33 comptes ; 4784-1* bancaires seulement |
| ig-petrole-1812-201 / -comptes | VIDR | F1 | 1812-201 ; 14 couples compte / nature |
| ig-recettes-fiscales | VIDR | F1 | comptes 1812%, 4781%, 4783% (traitement 5.3) |
| ig-mvm-fe | VIDR | F1 | regroupements 181, 512, 581 à 584 (**À CONFIRMER**) |
| ig-beac | REC_BEAC | Code, Type de recette, Montant | mois |
| ig-rusid | MCPT | compte, mois, montant FCFA | 4663-218, recettes |
| ig-rcdd | RCDD | DÉVERSEMENT, DATE, DATE DE VALEUR, NB_REGL, M_BRUT, M_NET, DATE DE VALIDATION | codes SOLDE ETAT et PENSIONS |
| dc-xrgv | XRGV | F2 (37 colonnes) | exercice à date, tous comptes |
| dc-xrgm-tva | XRGM | F4 (23 colonnes) | 4781-31, nature 81 |
| dc-xram-tva | XRAM | F5 (18 colonnes) | 4781-31, nature 81 |
| dc-xrav | XRAV | F14 | émission depuis le 01/01/2014 |
| dc-xlop | XLOP | F3 (35 colonnes) | exercice d'imputation = année, origine ORDONNANCES VISÉES |
| dc-cdel | CDEL | F6 | exercice, tous postes |

Critère d'acceptation de chaque requête : sur la période de référence, mêmes lignes et même total que le fichier Excel correspondant, à l'écriture postérieure près (écart E7).

---

## 16. Ordre de réalisation

1. **Lot 1, référentiels et paramètres** : sections 3.1 et 3.2, CSV.
2. **Lot 2, fléchage** : classes `Reglements`, `Abcd`, `TitreAvances`, `TitreAb`, `CorrespondantsR`, `CorrespondantsD`, crédits délégués, dépenses manuelles. Tests unitaires sur les 2 338 + 70 + 1 899 + 360 + 441 lignes de référence.
3. **Lot 3, cumul** : `montant_mensuel` AUTO ; états Recettes et Dépenses du RD Model (6.6) ; comparaison ligne à ligne.
4. **Lot 4, recettes particulières** : pétrole (workflow), douanes, impôts (5.3), TVA (5.4), appuis et emprunts.
5. **Lot 5, ajustements**, puis consolidation SROT 8.1.
6. **Lot 6, situation résumée**, Fiche de dépôts, soldes, Équilibre, analyses.
7. **Lot 7, validation**, archive, publication, PDF.
8. **Lot 8, exécution budgétaire** (section 10).
9. **Lot 9, rapports** (section 11).

---

## 17. Tests chiffrés (référence : exercice 2025, situation au 30/11/2025)

| Contrôle | Attendu |
|---|---|
| Règlements dédoublonnés | 81 904 lignes ; 414 823 503 319 FCFA |
| Règlements agrégés et codés | 2 338 lignes ; codes identiques au classeur à 100 % |
| Règlements sans code | 178 954 289 121 (AGC 178 201 047 343 ; REG 753 241 778) |
| Avances au budget | 70 agrégats ; 61 007 424 472 ; sans code 28 151 526 668 ; codes et Titre_Bud identiques |
| Crédits délégués | 1 899 agrégats ; courant 29 428 790 718 ; arriéré 3 437 043 454 |
| Correspondants | recettes 360 lignes (11 NONE) ; dépenses 441 lignes (24 NONE) ; codes identiques |
| Douanes | 426 155 720 583 FCFA (janvier à novembre) |
| TVA remboursements retenus | 164 847 149 FCFA (10 lignes) |
| Dépenses manuelles, janvier à novembre | solde 676 513 006 676 ; MONP 21 421 678 294 ; pensions 86 158 074 984 |
| Balance initiale | 278 446 964 848 FCFA |
| RD Synthèse › INITIALISATION | Différence de soldes = 0 (deux contrôles) |
| RAP Synthèse | 484 542 991 731 / 519 619 201 718 / 1 004 162 193 449 |
| LF en vigueur | 5 589 086 132 451 FCFA |

Pour chaque état (Recettes, Dépenses, SROT, Résumé, Équilibre, analyses), comparer cellule par cellule avec RD Synthèse Analyse.xlsm, rubrique × mois, à 1 FCFA près, hors écarts connus E1 à E13 (Plan de tests).

## 18. Compte rendu attendu de l'agent

1. Tables et migrations créées.
2. Services et classes de règles, avec la référence à la section de ce document.
3. Résultats des tests de la section 17 : obtenu face à attendu.
4. Liste des requêtes SQL marquées `A VERIFIER PAR WILLIAMS`.
5. Points **À CONFIRMER** rencontrés et décision appliquée.
