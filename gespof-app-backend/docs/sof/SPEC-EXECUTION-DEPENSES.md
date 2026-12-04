# GESPOF · SOF : exécution budgétaire en dépenses

Version 2 du 30/11/2026 (extraction XLOP et onglet « Hors ordonnances »). Dépôt `willaumez/GESPOF-APP`, branche `Dev`, commit `7e4d0e3`.
Sources : manuel §2.1 à 2.3, forme `xlop.fmb`, `Methods.donnees_dep`, `Analyse des Règlements.xlsm` (situation au 30/11/2025), `Depenses_Budgetaires_Ordonnancement.xlsx`.
**Ce document prévaut sur `SPEC-SOF-agent.md` §10.2.**

## 1. Constat sur le code actuel (`ExecutionDepensesService`)

| # | Constat | Effet sur la référence |
|---|---|---|
| X1 | Aucun règlement manuel (intérêts, pensions, solde) | 1 157 405 037 812 absents de l'ordonnancé et des règlements |
| X2 | Tout le titre 2 de l'exercice est retiré (comme le script Python) | 8 781 048 651 manquants (règle 3.2) |
| X3 | `DcReglement::estDoublon` n'est pas testé | doublons comptés (14 lignes retenues, 64 747 249) |
| X4 | Lecture des lots importés (`dc-regl`, `dc-ordos`) au lieu d'Oracle sur la plage topbar | contraire à la décision de lecture directe |
| X5 | Dès qu'XLOP existe, les « RAP antérieurs » sont remplacés par les ordonnances visées dans `$ordosRap` | STATUT_RAP et « hors ordonnances » faux |
| X6 | Blocs avances, CDEL, agences, ajustements : codes SROT cumulés, avances à 0, aucune ventilation par titre, antérieurs à 0, « AJUST » = AK1/AK2 | état par titres faux |
| X7 | Mission / programme : ordonnances sous la clé `?`, pas de RAP antérieurs, dotation non affichée | état inutilisable |
| X8 | `blocage_publication` si un reste est négatif | la référence contient des restes négatifs : signaler sans bloquer |
| X9 | Charges de trésorerie et de financement absentes | 4 764 763 512 941,891 absents |
| X10 | Hors ordonnances limité à 200 lignes ; export « à venir » | état incomplet |
| X11 | Résumé = 6 indicateurs | ce n'est pas le résumé du manuel §2.3 |
| X12 | `DcOrdonnancesViseesService::normaliserOracle` lit `N_ORDO` et `D_ECHE`, alors que la requête renvoie `ORDONNANCE` et `ECHEANCE` | ordonnance et échéance **vides** sur toute extraction XLOP Oracle : aucun rapprochement possible |

**Écran « Hors ordonnances » signalé le 30/11** (« 62 144 lignes · 0.00 % des règlements · 0 », colonnes vides, « RAP antérieurs absents pour l'exercice »). Ces textes ne sont pas dans le commit `7e4d0e3` : la version affichée n'est pas poussée et n'a pas pu être lue. Cause probable : les lignes Oracle sont lues avec de mauvais noms de colonnes (§2.2), d'où ordonnance, date, nom, titre vides et montant nul. Exigences au §5.1.

## 2. Données

Plage : topbar. Début effectif = 1er janvier de l'année de `date_fin` ; fin = `date_fin`.

| Donnée | Source GESPOF | Remarques |
|---|---|---|
| Règlements de l'exercice | Oracle direct `dc-xrgv` (toutes les lignes, sans pagination) | dédoublonner sur les 20 colonnes (`CleDoublonXrgv`) |
| Ordonnances visées | Oracle direct `dc-xlop` : requête de la forme XLOP (§2.1) | colonnes au §2.2 |
| Dépenses manuelles | grilles GESPOF (Imputations) | 3.3 |
| RAP antérieurs (31/12/N-1) | voir ci-dessous | EX, ORDONNANCE, MIS, PROG, TIT, NAT, RAP |
| Loi de finances en vigueur | `sof_lf_depense` | MISSION, PROG, TITRE, BOP, montant |
| Avances, crédits délégués | lignes fléchées IG existantes | titre + exercice / antérieur |
| Agences, ajustements, trésorerie | rubriques SROT cumulées à la date | 4.2 |

### 2.1 Extraction des ordonnances visées (manuel §2.1.2, forme XLOP)

La source est la forme `xlop.fmb`, programme `CR_TABLE_TEMP` (tables `RAP_TMP` puis `RAP`), exporté par `EXPORT_EXCEL` en `ORDOS.xlsx`.

Réglages : émission du 01/01 à la date de fin ; imputation : exercice seul ; origine « Ordonnances visées » ; disponibilité, catégorie et type : tous ; échéance et mode de règlement vides.

Cœur de la requête (ordonnances à la DPRR) :

```sql
FROM   RATT, DORD, P_NAT, P_PCB, P_MIN, P_MIS, P_PRO, P_TIT, P_UOP
WHERE  DORD.c_orig = RATT.c_orig AND DORD.n_emis = RATT.n_emis
AND    P_PCB.c_pcb = DORD.c_pcb                       -- jointure stricte
-- P_NAT, P_MIN, P_MIS, P_PRO, P_TIT, P_UOP : jointures externes sur AAGEST + codes
AND    RATT.d_emis BETWEEN :d_debut AND :d_fin
AND    DORD.aagest = :ex
```

Puis la forme : regroupe par ligne (`SUM(M_BRUT)`, `SUM(M_NET)`) ; complète le nom (`BENE` ou `BENC`) ; calcule `C_CATEG` quand elle est vide (DEL si MDR = 900, puis AGC, TPG, ENT) ; calcule `M_REGL` (REGT `c_orig = 'B'`, `d_regl` renseignée) et `M_RAP = M_NET − M_REGL` ; relit `M_BRUT` dans DORD avec `c_orig = 'B'`.

**`Sql/dc-ordonnances-visees-xlop.sql` comparé à la forme : conforme** (jointures, filtres, calculs, 35 colonnes, tri). Seul ajout : `n_lig` dans la relecture de `M_BRUT`. Le préfixe `DMC.` n'est pas dans la forme : à vérifier à l'exécution. Ne pas réécrire la requête. La forme ne filtre pas `RATT.c_orig` : ne pas ajouter ce filtre.

La forme sait aussi lire les ordonnances « en cours de traitement DD » (`DMC.ORDO_VECTIS_DD`, ORIG = O) après une procédure qui écrit en base (`DMC.CR_ORDO_DD`). Elles ne sont pas reprises : le manuel demande les ordonnances visées, et la référence ne contient que ORIG = R.

### 2.2 Noms des colonnes Oracle

Les clés renvoyées sont en **majuscules** (aucune conversion de casse configurée). Les lire sans tenir compte de la casse, par un seul mappeur par extraction, qui **échoue avec un message** si une colonne obligatoire manque (jamais de valeur vide ou 0 par défaut).

| Donnée | XRGV (règlements) | XLOP (ordonnances) |
|---|---|---|
| Ordonnance | `ORDONNANCE` | `ORDONNANCE` |
| Exercice | `EX` | `EX` |
| Date | `DAT_REGL` | `D_EMIS` (échéance : `ECHEANCE`) |
| Bénéficiaire | `NOM` | `NOM` |
| Mission ; programme | `MISSION` ; `PROG` | `MIS` ; `PROG` |
| **Code** titre | `TITRE` | `TIT` (`TITRE` est le **libellé**) |
| Nature | `NAT` | `NAT` |
| Montant | `M_REGL` | `M_BRUT` |
| Libellés mission ; programme | `L_MIS` ; `L_PROG` | `MISSION` ; `PROGRAMME` |
| Autres | `TYPE`, `CATEG`, `N_REGL` | `N_LIG`, `ORIG` |

Attention : `MISSION` est un code dans XRGV et un libellé dans XLOP. Comparer les ordonnances sous forme de texte sans espaces.

**RAP antérieurs.** L'entité `RapAnterieurLigne` n'a ni mission ni programme et l'import n'accepte que du JSON. Ajouter `mis`, `prog`, `tit`, `nat` (code), puis deux alimentations : (a) dernière production RAP « état brut » à la date de valeur 31/12/N-1 ; (b) import Excel de la feuille « RAP antérieurs » (reprise). **Garder toutes les lignes** (CRN et ANT du fichier N-1) : 7 884 lignes, 919 862 862 965. Le manuel dit de filtrer ANT, ce qui donnerait 656 427 425 609 et ne reproduit pas l'état.

**Loi de finances.** Ignorer la ligne « Total » du classeur. Total 2025 = **2 794 543 066 225,5** (la valeur 5 589 086 132 451 de l'ancienne spec compte la ligne Total une seconde fois : à corriger dans les tests). 588 lignes, 192 couples mission × programme. La colonne NAT vaut 0 partout : la dotation n'existe qu'au niveau du titre (ligne « 00 ») et du couple mission × programme.

Si une source obligatoire manque (XRGV, XLOP, RAP antérieurs, LF), le dire sur la page ; ne jamais la remplacer par une autre.

## 3. Calcul

Un service unique `ExecutionDepensesCalcul`, qui produit un jeu de lignes normalisées ; les trois états et leurs exports ne font que l'agréger. bcmath, `NUMERIC(20,2)`, aucun arrondi intermédiaire.

### 3.1 Règlements sur ordonnances
1. Retirer les doublons.
2. Garder `CATEG = REG`.
3. Appliquer 3.2.
4. `STATUT_RAP` = ORDONNANCE présente dans les RAP antérieurs. `STATUT_ORDO` = vrai.
5. « Hors RAP et ordonnances » = ordonnance absente **à la fois** des ordonnances visées et des RAP antérieurs. Ces lignes **restent comptées**.

### 3.2 Titre 2 de l'exercice (incohérence script / classeur)
Pour `TITRE = 2` et `TYPE ≠ ANT`, le classeur garde les natures qui reçoivent le code SROT « O » : `floor(NAT/1000)` ∈ {669, 663} ou NAT ∈ {661103, 661107} (10 228 lignes, 8 781 048 651). Il écarte le reste (200 lignes de nature 661909, MONP, 753 241 778), déjà présent dans les dépenses manuelles. Le script Python écarte tout.
**Appliquer la règle du classeur**, avec un paramètre `titre2_courant` : `classeur` (défaut) ou `script`.

### 3.3 Règlements manuels (`STATUT_ORDO` = faux, `STATUT_RAP` = faux, `TYPE` = EX, EX = année)
Mois 1 à mois de `date_fin`.

| Ligne | Montant (grille Imputations) | Date | Imputation |
|---|---|---|---|
| Intérêts | total « Charges financières de la dette » (l. 3 : intérêts DGD + DGCPT, BTA, facilités, agios) | 15 | MIN 53, MIS 35, PROG 556, TITRE 1, NAT 671111 |
| Pensions | l. 48 seule | 28 | MIN 51, MIS 60, PROG 703, TITRE 4, NAT 645601 |
| Solde | total « Dépenses de personnel » (l. 42 : permanente **+ MONP** + rappel + autres) | 25 | NAT 661801, TITRE 2, réparti sur les lignes LF du titre 2 au prorata `ligne / Σ titre 2` (MIS, PROG de la ligne LF) |

Le reste d'arrondi de la répartition va sur la dernière ligne. Imputations ci-dessus : paramètres, avec ces valeurs par défaut.

### 3.4 Colonnes
`G_NAT = floor(NAT/10000)` (0 si NAT vide).

| Colonne | Formule sur la maille de la ligne |
|---|---|
| Dotation | Σ LF |
| Ordonnancé | Σ ordonnances (EX = année) M_BRUT + Σ règlements manuels |
| Règl. sur Ex. | Σ règlements TYPE = EX (Oracle + manuels) |
| Restes sur Ex. | Ordonnancé − Règl. sur Ex. |
| Instances / Ant. | Σ RAP antérieurs |
| Règl. / Ant. | Σ règlements TYPE = ANT |
| Restes / Ant. | Instances − Règl. / Ant. |
| Total règlements | Règl. sur Ex. + Règl. / Ant. |
| % Ord ; % Règ. Ex ; % Règ. Ant | Ordonnancé / Dotation ; Règl. Ex / Ordonnancé ; Règl. Ant / Instances (vide si diviseur nul) |

## 4. Les trois états

### 4.1 Titres et grandes natures
Titres 1 à 6. Sous chaque titre : ligne « 00 » (porte la dotation) puis les grandes natures présentes dans les données ou connues du référentiel (1 : 67 ; 2 : 66 ; 3 : 60, 61, 66 ; 4 : 63, 64 ; 5 : 20 à 24, 26 ; 6 : 65). Construire la liste à partir des données : aucune grande nature ne doit être perdue. Total général.

### 4.2 Blocs sous le budget (règlements seuls : pas de dotation ni d'ordonnancé)

| Bloc | Exercice | Antérieurs | Ventilation |
|---|---|---|---|
| Avances au budget | EX | ANT | Titre_Bud ; titre vide ou 0 exclu |
| Crédits délégués | Courant | Arriéré | titre (`TitreAb` mode cdel) ; C_NOP N, B |
| Agences comptables | rubriques AJ + L | rubrique L | ligne unique |
| Ajustements budgétaires (libellé du classeur : « Opérations de trésorerie ») | ajustements des dépenses de l'exercice, hors CDEL et agences | idem antérieurs | par groupe SROT : personnel→2, dette→1, biens et services→3, transferts→4, investissement→5, autres→6 |

Agences : le classeur compte la rubrique antérieure L dans les deux colonnes (double compte, nul en 2025). Reproduire si `sof.compat_excel`, sinon exercice = AJ seul.

**Charges de trésorerie et de financement** (colonne règlements exercice = rubriques cumulées ; dotation et ordonnancé = loi de financement, égaux entre eux) :

| Groupe | Détail (code SROT) |
|---|---|
| Amortissement dette extérieure | Capital extérieur AZ ; DTS AAD |
| Amortissement prêts bancaires | Capital intérieur AAA |
| Autres amortissements dette intérieure | prévision seule |
| Fonds | Sport AM ; Riposte AO2 ; Solidarité AO3 ; Fonds divers AV ; FER AW |
| Correspondants | Assurance maladie AL ; CNSS AN ; Autres AO ; Collectivités AX ; Autres op. de trésorerie AY |
| Prêts et avances | prévision seule |
| Autres charges de trésorerie | Club de Libreville AO1 ; Cautions AP ; Consignations AQ ; Excédents AR ; Virements divers (ligne « VIREMENTS DIVERS », I3) ; Bonus AS ; Primes AT ; Fonds d'équipement AU ; BTA AAB ; Facilités AAC |
| Ristournes | prévision seule |

Prévisions : lignes de la loi de financement correspondant à RD Synthèse « Depenses & Financement Budget » E108+E146, E118, E129, E136, E143−E146, E192.

**Contrôle bloquant** (ligne « Différence » du classeur) : total dépenses = budget + blocs + trésorerie doit égaler le « TOTAL DES REGLEMENTS » de la SROT, en exercice, en antérieurs et au total. En cas d'écart, afficher les rubriques non reprises (les lignes antérieures « G. Club de Libreville » et courante « Primes d'incitation » ne figurent dans aucun bloc du classeur).

### 4.3 Par titres
Pour chaque titre : Dotation et Instances = état 4.1 ; Ordonnancé = budget 4.1 + **règlements exercice** des blocs avances, CDEL et ajustements ; Règl. Ex = budget + les mêmes blocs ; Règl. Ant = budget + blocs antérieurs. Puis « Agences comptables » sur sa propre ligne, et « TOTAL DES DEPENSES BUDGETAIRES ».

### 4.4 Missions et programmes
Maille MIS × PROG, avec sous-total par mission. Mêmes formules que 3.4. La liste = union LF ∪ ordonnances ∪ règlements ∪ RAP (195 couples en 2025, dont 3 hors LF : 29/925, 30/993, 14/556, à signaler). Mêmes blocs que 4.2 en pied d'état.
Classeur : les totaux « Restes sur Ex. » et « Restes / Ant. » oublient la mission de la ligne 79. GESPOF additionne toutes les missions (Restes sur Ex. = 783 078 272 616, et non 781 762 129 959).

## 5. Page, production et export

- Page `ExecutionDepenses.tsx` : bandeau des sources (nombre de lignes, total, heure de lecture, « Recharger » pour toutes), onglets Titres et natures, Missions et programmes, Titres, Hors ordonnances (paginé, KPI de part), Contrôles. Colonnes complètes sur les trois états.
- Bouton « Produire la situation » : même principe que la production des RAP (tâche Messenger, version sauvegardée par exercice et date de valeur, paramètres et heures d'extraction conservés, historique). Réutiliser ce mécanisme.
- Excel : feuilles `Titre`, `Titre_Nature`, `Mission_Programme`, `Ordonnances`, `Règlements`, `Autres Règlements`, `Autres Ordonnances`, `RAP antérieurs`, `LF`, `Contrôles`.
- Contrôles listés : source manquante, couple hors LF, nature vide, reste négatif, règlement hors RAP et ordonnances, différence avec la SROT.

### 5.1 Onglet « Hors ordonnances »

| Colonne | Champ XRGV |
|---|---|
| Ordonnance | `ORDONNANCE` |
| Date | `DAT_REGL` (jj/mm/aaaa) |
| Bénéficiaire | `NOM` |
| Titre | `TITRE` |
| Montant | `M_REGL` |

- Base : règlements retenus (§3.1 et 3.2), jamais les lignes brutes. Condition : ordonnance absente des ordonnances visées **et** des RAP antérieurs.
- Si XRGV, XLOP ou les RAP antérieurs manquent : **ne pas calculer la liste** ; afficher la source manquante et le lien pour l'alimenter. Aucun compteur ni 0.
- Nombre, total et part calculés sur toutes les lignes retenues, pas sur la page affichée. Pagination côté serveur.
- Sous-titre : « 7 063 lignes · 17,49 % des règlements · 41 241 569 152 FCFA ».
- Le chargement de la page lit XRGV et XLOP (aujourd'hui `PRESETS_XLOP` ne déclare que `dc-xlop`).

## 6. Tests (30/11/2025)

| Contrôle | Attendu |
|---|---|
| Règlements dédoublonnés | 81 904 l. ; 414 823 503 319 |
| REG dédoublonnés | 47 497 l. ; 236 622 455 976 |
| Retenus après règle titre 2 | 47 297 l. ; 235 869 214 198 |
| Hors RAP et ordonnances | 7 063 l. (toutes ANT) ; 41 241 569 152 ; 17,49 % des retenus |
| Ordonnances visées | 15 790 l. ; 919 479 006 567 |
| Manuels : intérêts / pensions / solde | 373 312 277 858,805 / 86 158 074 984 / 697 934 684 970 |
| RAP antérieurs ; LF | 919 862 862 965 ; 2 794 543 066 225,5 |

Ordonnances par titre (`ORDOS.xlsx`, 15 790 numéros distincts, tous ORIG = R, aucun MIS, PROG, TIT ou NAT vide) :

| TIT | Lignes | M_BRUT |
|---|---|---|
| 1 | 14 | 102 974 680 521 |
| 2 | 624 | 55 127 210 413 |
| 3 | 12 772 | 251 250 951 245 |
| 4 | 1 605 | 234 641 963 178 |
| 5 | 717 | 198 016 789 973 |
| 6 | 58 | 77 467 411 237 |

Contrôle : ces montants plus les lignes manuelles (intérêts au titre 1, solde au titre 2, pensions au titre 4) donnent la colonne Ordonnancé ci-dessous.

Mappeurs (§2.2) : une ligne XLOP et une ligne XRGV à clés majuscules donnent ordonnance, date, titre et montant non vides ; une colonne obligatoire absente provoque une erreur.

État « Titres et grandes natures », budget :

| Titre | Dotation | Ordonnancé | Règl. Ex | Instances | Règl. Ant |
|---|---|---|---|---|---|
| 1 | 349 463 194 202,3 | 476 286 958 379,805 | 373 312 277 858,805 | 19 181 277 | 0 |
| 2 | 825 301 000 000,7 | 753 061 895 383 | 706 715 733 621 | 21 084 749 104 | 3 625 634 527 |
| 3 | 397 059 281 004,3 | 251 250 951 245 | 79 178 864 807 | 294 423 280 024 | 35 583 732 281 |
| 4 | 479 140 704 634,8 | 320 800 038 162 | 105 673 449 900 | 236 072 974 085 | 14 915 902 819 |
| 5 | 677 728 886 383,9 | 198 016 789 973 | 17 629 106 691 | 329 192 107 255 | 36 632 185 104 |
| 6 | 65 849 999 999,5 | 77 467 411 237 | 11 296 338 886 | 39 070 571 220 | 8 711 025 516 |
| Total | 2 794 543 066 225,5 | 2 076 884 044 379,805 | 1 293 805 771 763,805 | 919 862 862 965 | 99 468 480 247 |

Blocs :

| Bloc | Exercice | Antérieurs |
|---|---|---|
| Avances au budget | 0 | 32 855 897 804 |
| Crédits délégués | 29 344 393 264 | 3 437 043 454 |
| Agences comptables | 247 886 036 999 | 0 |
| Ajustements | 238 916 646 627 | 45 649 114 976 |

État « Par titres » :

| Titre | Ordonnancé | Règl. Ex | Règl. Ant |
|---|---|---|---|
| 1 | 520 209 165 805,805 | 417 234 485 284,805 | 0 |
| 2 | 758 653 973 934 | 712 307 812 172 | 9 099 768 512 |
| 3 | 299 251 645 949 | 127 179 559 511 | 45 367 537 953 |
| 4 | 392 059 532 399 | 176 932 944 137 | 56 098 238 243 |
| 5 | 244 859 840 101 | 64 472 156 819 | 62 133 966 257 |
| 6 | 130 110 926 082 | 63 939 853 731 | 8 711 025 516 |
| Total titres | 2 345 145 084 270,805 | 1 562 066 811 654,805 | 181 410 536 481 |
| Total budgétaire (avec agences) | 2 593 031 121 269,805 | 1 809 952 848 653,805 | 181 410 536 481 |

Charges de trésorerie : 4 764 763 512 941,891. **Total dépenses réglées : 6 756 126 898 076,695.**

Les blocs et la trésorerie dépendent des avances, CDEL, ajustements et rubriques SROT : les tester d'abord avec ces valeurs en jeu de données, puis de bout en bout.

## 7. Résumé de l'exécution (manuel §2.3, lot suivant)

Document : Garde, Sommaire, Garde SRFT, Résumé (équilibre, variante Titrisation), recettes budgétaires (3 vues), Titre, Titre_Nature, Mission_Programme, RAP Synthèse, avec les pages de garde, export PDF après contrôle. Il dépend de l'Équilibre SROT (`SPEC-SOF-agent.md` §8.4) et des analyses de recettes : à faire après les trois états. En attendant, la page Résumé l'indique clairement.

## 8. À confirmer par Williams

1. Règle du titre 2 courant : classeur (proposé) ou script.
2. RAP antérieurs : toutes les lignes (proposé) ou filtre ANT du manuel.
3. Deux versions de `Depenses Manuelles.xlsm` circulent ; les chiffres ci-dessus viennent de celle dont les intérêts de novembre valent environ 32 129 840 000.

## 9. Correspondance avec les scripts Python

`main.py` appelle seulement `Methods.donnees_dep(date_valeur, date_extraction)` et affiche un message de succès ou d'erreur générique ; la valeur retournée est ignorée. `date_extraction` ne sert à aucun calcul. `Execution.py` est un lanceur d'essai (l'appel à `donnees_dep` y est en commentaire). `TexteRapport.py` ne concerne pas les dépenses.

| Étape de `donnees_dep` | GESPOF |
|---|---|
| `STATUT_ORDO = True`, puis `CATEG = REG` | identique (§3.1) |
| Retrait de tout le titre 2 hors ANT | **écart** : règle du classeur par défaut, `script` en paramètre (§3.2) |
| Autres règlements : ni ORDOS ni RAP antérieurs, avant ajout des manuels | identique |
| Retour : part des autres règlements dans les règlements retenus | KPI à afficher |
| `Traitement_Donnee_Manuelle` : intérêts le 15, pensions le 28, solde le 25 au prorata de la LF titre 2 | identique, mais **mois limités** au mois de `date_fin` (le script crée toujours 12 mois) |
| Ordonnances `EX = année` | identique |
| `autre_ordo` calculé après ce filtre | **bogue** : toujours vide. Le calculer avant le filtre et produire la feuille « Autres Ordonnances » (à ajouter à l'export du §5) |
| `G_NAT`, `Mois`, `Prog_L`, `Mis_L`, `Min_L`, `STATUT_RAP` | à produire dans les feuilles Ordonnances et Règlements |
| `Traitement_Donnee_IG` | non appelée (en commentaire) : non reprise ; avances et CDEL viennent des lignes fléchées |
| Aucun dédoublonnage | fait avant, selon le manuel (§3.1) |

Libellés des lignes manuelles (valeurs par défaut des paramètres) :
- intérêts : « Économie et de la Relance », « Engagement de l'État », « Charges de la dette », « 671111:Interêts et frais financiers » ;
- pensions : « Budget, Comptes publics », « Pensions », « Pensions civiles, militaires et contractuels de l'Etat », « 645601:Pensions Fonctionnaires » ;
- solde : mission et programme de la ligne LF, « 661801:Solde Permanente », sans ministère.

Test du mode `titre2_courant = script` : 37 069 règlements retenus, 227 088 165 547 ; autres règlements = 18,16 % ; total règlements avec les manuels = 1 384 493 203 359,805.

## 10. Prompt à donner à l'agent

```
Contexte : docs/sof/SPEC-EXECUTION-DEPENSES.md (prévaut sur SPEC-SOF-agent.md §10.2). Branche Dev.
Objectif : exécution budgétaire en dépenses égale au classeur au 30/11/2025, à 1 FCFA près.

0. Corriger d'abord X12 et les mappeurs Oracle (§2.2), puis l'onglet Hors ordonnances (§5.1).
   Contrôler sur Oracle au 30/11/2025 : XLOP = 15 790 lignes, M_BRUT = 919 479 006 567.
   Ensuite, exploration : résume ExecutionDepensesService, ExecutionDotations, ExecutionBudgetaireController,
   OracleLectureDirecteService, DepensesManuellesService et ses grilles, RapAnterieur*,
   LoiFinancesService, les lignes fléchées avances / CDEL, les ajustements et la production RAP.
   Signale tout écart avec la spec avant de coder.
1. Données (§2) : requête XLOP conservée (§2.1), lecture directe dc-xrgv et dc-xlop sans pagination ni lot ; colonnes mis, prog,
   tit, nat sur les RAP antérieurs avec import Excel et reprise depuis une production RAP ;
   import LF sans la ligne Total. Aucune source de remplacement.
2. Calcul (§3) : service unique ExecutionDepensesCalcul, doublons, règle titre 2 paramétrable,
   règlements manuels paramétrables, STATUT_RAP et hors RAP/ordonnances séparés.
3. États (§4) : titres et natures, blocs, trésorerie, contrôle contre la SROT, par titres,
   missions et programmes.
4. Page, production versionnée, export Excel (§5).
5. Tests (§6) : un test par ligne des tableaux, avec les fichiers de référence en fixtures.
   Respecter la correspondance avec les scripts (§9).
6. Ne pas faire le §7 (Résumé) ; afficher « à venir ».
Requêtes SQL modifiées : les marquer « A VERIFIER PAR WILLIAMS ».
Compte rendu : fichiers, migrations, tests obtenu / attendu, points à confirmer (§8).
```
