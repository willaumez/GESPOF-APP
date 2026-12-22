# GESPOF SOF · Paramétrage et référentiels : spécification détaillée

Nov 20, 2026 · @OWANI-SANA Jency-Willaumez

## 1. Par quoi commencer

Commence par rendre le référentiel exact et unique, avant toute nouvelle page : la moitié des écarts chiffrés relevés le 13/11 (E-04, E-06, E-11, E-14, E-19) vient d'un référentiel incomplet ou ambigu, pas d'un calcul faux. Tant que la nomenclature ne porte pas ses agrégats signés et que les comptes pétrole 2025 manquent, aucun état SROT ne peut égaler le classeur.

Ordre recommandé, chaque étape se termine par un test chiffré contre les classeurs 2025 (situation au 30/11/2025) :

1. **Socle exercice et période.** Une seule source pour l'année, la date de situation, la loi en vigueur, le dernier mois validé, le préfixe AD et le délai d'arriéré. Dans Excel, ces valeurs sont saisies dans 8 classeurs différents et divergent déjà (section 3).
2. **Nomenclature SROT recettes et dépenses.** Reprendre les 90 + 85 lignes avec leur numéro de ligne RD, leur type et la composition signée de chaque agrégat ; donner un code aux 9 lignes de dépenses sans code (section 4).
3. **Nomenclatures budgétaires et codes TOFE.** Nomenclature LF des recettes (79 lignes, natures 100 à 420) reliée aux lignes RD ; structure LF des dépenses et du financement (section 5).
4. **Comptes d'extraction, sociétés, postes comptables.** Une seule table de comptes avec dates de validité ; ajouter les 24 comptes pétrole actifs en 2025 absents du dépôt ; fusionner les deux listes de sociétés (section 6).
5. **Tables de règles.** Catégories de correspondants, exclusions RAP, tables fiscales (bloquées : classeur DGI non reçu), nomenclature des ajustements (section 7).
6. **Données de début d'exercice.** Fiche de dépôts au 01/01 (qui calcule la balance initiale), recettes affectées, LF, plans de trésorerie, structure des grilles de dépenses manuelles (section 8).
7. **Recette du lot.** Commande de reprise idempotente rejouée sur base vide, puis les contrôles de la section 9.

**Avant l'étape 2 : le socle paramétrable.** Les référentiels sont de vraies tables à colonnes variables (section 11). Construire d'abord le méta-modèle et le moteur de tables de décision, puis reprendre chaque référentiel des étapes 2 à 6 dans ce modèle, et non dans de nouvelles entités à colonnes fixes.

Les fichiers de reprise tirés des classeurs sont joints (annexe, section 12). Ils remplacent les CSV actuels de `resources/sof/referentiel/`, qui sont incomplets sur trois points.

## 2. État actuel du dépôt

Le dépôt (commit `12bdf66` du 20/11/2026) a déjà presque toutes les tables, mais trois choix de structure empêchent le référentiel d'être exact. Les pages Configuration existent et appellent leur API ; ce qui manque est surtout dans les données et le modèle.

| Sujet | Dans le dépôt | Problème | Effet |
| --- | --- | --- | --- |
| Arbre de la nomenclature | `RubriqueRecette` / `RubriqueDepense` : parent, niveau, ordre. La reprise déduit les parents en lisant les libellés (`estGroupeRecette`, `infererSectionRecette`) | Aucun signe, aucun numéro de ligne RD, aucune ligne « dont ». Les parents sont devinés | T.V.A. = 184 + 185 **− 400 − 401** ne peut pas être calculé par une somme d'enfants : c'est la cause directe de E-06 |
| Deux sources pour la nomenclature | Fixtures `RubriqueRecetteFixtures` / `RubriqueDepenseFixtures` **et** CSV de reprise | Deux vérités ; la reprise vide puis recrée les rubriques (`viderRubriquesRecettes`) | Non idempotent ; les codes synthétiques `REC-Gxx` changent à chaque reprise |
| Trois tables de comptes | `CompteDouane`, `CompteSuivi`, `CompteExtraction` (la plus récente, avec dates de validité) | Services différents lisent des tables différentes | Un compte ajouté dans Configuration n'est pas vu partout |
| Comptes pétrole | 15 lignes : 8 comptes **inactifs** en 2025 (4781-11, 4783-1, 4783-2…) et pas les 24 comptes actifs (4781-51 à 55, 4783-51 à 55, 4751-101 N83 et N48, 4751-227 N2) | Liste reprise de l'ancienne nomenclature | Recettes IS, RMP, RS et dividendes 2025 non captées (cause de E-11) |
| Sociétés pétrolières | 25 sociétés (liste de l'Analyse TVA) | Le suivi pétrole en a 28 ; 3 matricules absents (739565, 796937, 9999) ; NIF mal formés (`730280 E`, `784052_`) | Rattachement par NIF incomplet |
| Lignes de dépenses sans code | Absentes ou code `REC/DEP-Gxx` | 9 lignes réelles n'ont pas de code dans le RD Model | Ajustements sans effet (E-14) |
| Balance initiale | Champ saisi | Doit être calculée depuis la Fiche de dépôts au 01/01 | E-13 |
| Tables fiscales | Entités et API, aucune donnée | Le classeur source n'a pas été reçu | Recettes DGI bloquées (E-04) |
| Migrations | 64 migrations | La première modifie une table qu'aucune ne crée | Reprise impossible sur base neuve (E-16) |

Ce qui est solide et se garde : les comptes douanes (34 comptes, identiques au RD Model), les postes comptables observés (80), la nomenclature des ajustements et sa correspondance, les fonctions de fléchage en code, les entités LF, grilles, fiche de dépôts et taux de change.

## 3. Paramétrage de l'exercice et de la période

GESPOF doit porter une seule valeur pour chaque paramètre, là où Excel en saisit certains jusqu'à trois fois. La chaîne part de **Dépenses Manuelles › Paramètres** (année, date, loi), passe par RD Model › INITILISATION puis RD Synthèse › INITIALISATION, qui alimente Prévisions, Analyse des Règlements et Données Rapports. Analyse TVA, Exécution DGBFiP et Suivi Recettes Pétrole ont leurs propres saisies, non reliées (31 cellules recensées dans `01-parametres-classeurs.csv`).

Divergences déjà présentes dans les classeurs 2025 :

- **Dernier RD mensuel validé** : 31/10/2025 dans RD Model et Données Rapports, 31/08/2025 dans RD Synthèse (écart E3).
- **Date** : 30/11/2025 partout, sauf Suivi Recettes Pétrole (31/10/2025).
- **Balance initiale** : étiquetée « en millions », valeur en FCFA (278 446 964 848).
- **Préfixe des AD** (25) : écrit en dur dans la Power Query des crédits délégués.

### 3.1 Exercice (`sof_exercice`)

| Champ | Type | Règle | Valeur 2025 | Source Excel |
| --- | --- | --- | --- | --- |
| `annee` | SMALLINT, clé | Un seul exercice OUVERT à la fois | 2025 | Dépenses Manuelles › Paramètres B2 |
| `loi_en_vigueur` | LFI \| LFR | LFR acceptée seulement si la LFR est saisie ; un changement relance le calcul des états (colonnes LF) | LFI | Paramètres B4 (« LFI 2025 », lu par LEFT(…, 3)) |
| `prefixe_ad` | SMALLINT | Défaut = année mod 100 ; modifiable | 25 | PQ Crédits délégués (en dur) |
| `delai_arriere_jours` | SMALLINT | Bascule d'un RAP en arriéré si échéance + délai ≤ date de valeur | 90 | `Methods.py`, `timedelta(days=90)` |
| `balance_initiale` | NUMERIC(20,2), **calculée, lecture seule** | Total CUT + total postes + chèques + Citi de la Fiche de dépôts au 01/01 | 278 446 964 848 FCFA | RD Synthèse › INITIALISATION C5 |
| `statut` | OUVERT \| CLOTURE | Clôture refusée tant que décembre n'est pas VALIDEE | — | — |
| `date_ouverture`, `date_cloture` | DATE | Trace | — | — |

### 3.2 Période (`sof_periode`)

| Champ | Règle |
| --- | --- |
| `exercice`, `mois` | Unique. Le mois *m* s'ouvre seulement si *m* − 1 existe |
| `date_situation` | Comprise dans le mois. Modifiable tant que la période est OUVERTE : c'est ce qui permet les situations hebdomadaires (« DATE DE LA SITUATION HEBDOMADAIRE ») |
| `statut` | OUVERTE → EN\_CONTROLE → VALIDEE → PUBLIEE ; réouverture avec motif |
| Dernier mois validé | **Jamais saisi** : c'est le plus grand mois VALIDEE. Les mois validés sont lus dans l'archive, les autres sont calculés |

Cumuls dérivés, jamais stockés comme paramètres : « à date » = mois 1 à MONTH(date\_situation) ; « mois antérieur » = mois 1 à MONTH(date\_situation) − 1 (plages nommées `semaine_courante*` et `semaine_precedente*` du RD Synthèse).

### 3.3 Paramètres techniques (`sof_parametre`, clé → valeur typée, par exercice)

| Clé | Valeur par défaut | Usage |
| --- | --- | --- |
| `compat_excel` | true | Reproduit les bogues des macros pendant la recette (B1 à B14 de la spécification) |
| `jour_fictif_interets` / `_solde` / `_pensions` | 15 / 25 / 28 | Dates des règlements manuels dans l'exécution des dépenses |
| `rmp_assala_usd` | 3 000 000 | Montant USD converti au taux moyen du mois |
| `unite_affichage_srot` | millions, 6 décimales en interne | Toutes les vues SROT |

Aujourd'hui `compat_excel` est une propriété du service de fléchage : le déplacer dans cette table le rend visible et modifiable par le Chef SOF.

### 3.4 Catalogue des sources attendues (`sof_source_attendue`)

Le code Python tient un registre `parametres/donnees.xlsx` (Type, Nom, Ext, Catégorie, Date\_Valeur, Date\_Extraction, Date\_Ajout). Son équivalent GESPOF liste, par exercice, chaque source attendue chaque mois (preset, format, obligatoire ou non, service fournisseur). Il sert au contrôle « tous les lots attendus sont présents » (E-18). Chaque `lot_import` porte deux dates distinctes : **date de valeur** (situation) et **date d'extraction** (explique l'écart E7 des écritures postérieures).

## 4. Nomenclature SROT (recettes et dépenses)

La nomenclature doit décrire chaque ligne du RD Model comme Excel la calcule : son numéro de ligne, son type et, pour un total, la liste **signée** de ses composants. Extraite des formules du RD Model, cette composition reproduit les 16 totaux recettes et les 13 totaux dépenses de janvier 2025 à l'identique (contrôle automatique, 0 écart).

### 4.1 Modèle cible

| Champ | Contenu | Pourquoi |
| --- | --- | --- |
| `sens` | RECETTE \| DEPENSE | Une seule logique pour les deux arbres |
| `ligne_rd` | Numéro de ligne du RD Model (= RD Synthèse) | La situation résumée, l'Équilibre et les contrôles citent des lignes : R13, R23, D85, D107… |
| `code` | Code métier (103, 300, AAB, D1…) ; pour un total ou un titre, code stable dérivé de la ligne (`R013`, `D083`) | Les codes `REC-Gxx` actuels changent à chaque reprise |
| `code_synthese` | Code alternatif du RD Synthèse (B1 face à B2, V face à V) | Colonne « Exclusions » du RD Model |
| `type_ligne` | TITRE, FEUILLE, AGREGAT, DONT, CONTROLE | Un DONT est affiché mais jamais additionné ; un CONTROLE n'entre dans aucun total |
| `section` | Pétrole, fiscales, non fiscales, affectées, emprunts, non budgétaires ; antérieurs, exercice, sans ordonnancement | Donnée explicite, plus devinée depuis le libellé |
| `source` | PETROLE, DOUANES, IMPOTS, TVA\_DC, AAE, CORR\_R, MANUELLES ; CORR\_D + MANUELLES + REGLEMENTS + AVANCES, CDEL | Dit d'où vient le montant d'une feuille |
| `code_tofe` | Code TOFE corrigé (section 5) |  |
| `parent` | Rattachement d'affichage (arbre) | Pour la page Nomenclature seulement |
| Table `sof_rubrique_composition` | (agrégat, composant, signe ±1, ordre) | Seule base du calcul des totaux |

Le calcul d'un total lit **uniquement** la composition, jamais l'arbre d'affichage. Exemple : T.V.A. (L20) = +184 (L21) +185 (L22) −400 (L23) −401 (L24) ; RECETTES HORS PÉTROLE (L13) = +L15 +L52 +200 (L79) ; DÉPENSES SUR EXERCICES ANTÉRIEURS (L4) = +L6 +C +D +L17 +I +M +D1 +L30.

### 4.2 Contenu

| Arbre | Lignes | Feuilles codées | Totaux | Autres |
| --- | --- | --- | --- | --- |
| Recettes | 90 | 70 | 16 | 3 contrôles (L106 Montant Impôt RD, L107 écart DGI, L109 TVA brute), 1 note à ne pas reprendre (L104 « En millions ») |
| Dépenses | 85 | 63 (dont D1 et AI depuis les crédits délégués) | 13 | 3 lignes DONT (J, K, AK), 9 feuilles sans code |

Sources des feuilles recettes : 42 IMPOTS, 9 CORR\_R, 8 PETROLE, 7 AAE, 2 TVA\_DC (400, 401), 2 MANUELLES (410, 420), 1 DOUANES (300). Toutes les feuilles dépenses suivent la formule unique de la section 6.6 de la spécification, sauf D1 et AI (crédits délégués).

### 4.3 Neuf lignes de dépenses à coder

Ces lignes sont de vraies rubriques : elles reçoivent des ajustements et apparaissent dans la SROT, mais le RD Model ne leur donne aucun code. Sans code, l'ajustement est enregistré sans effet (E-14). Codes proposés, **à valider par le SOF** :

| Ligne RD | Libellé | Code ajustement | Code SROT proposé |
| --- | --- | --- | --- |
| 21 | Rappels pensions (antérieurs) | 1D5 | G1 |
| 30 | G. Club de Libreville (antérieurs) | 1G | L1 |
| 48 | Bons d'équipement | 2B5 | U1 |
| 63 | Dépenses Cabinet P.R. | 2D6 | AE1 |
| 64 | Autres dépenses présidentielles | 2D7 | AE2 |
| 65 | Fonds de souveraineté | 2D8 | AE3 |
| 67 | Primes de rendement | 2Db | AF1 |
| 72 | F. Primes d'incitation (exercice) | 2F | AH1 |
| 97 | Virements divers | 3I | AR1 |

### 4.4 Anomalie à trancher

La ligne 28 « F. AGENCES COMPTABLES » (code L, exercices antérieurs) n'entre dans **aucun** total : L4 additionne L6, L11, L13, L15, L17, L24, L30 et L32, mais pas L28. Elle vaut 0 de janvier à décembre 2025, donc sans effet aujourd'hui. Implémenter comme le classeur et demander au SOF si l'oubli est voulu.

Fichiers : `10-nomenclature-srot-recettes.csv`, `11-nomenclature-srot-depenses.csv` (colonnes `ligne_rd`, `code`, `type`, `parent_ligne_rd`, `composition`, `source`, formule Excel d'origine).

## 5. Nomenclatures budgétaires (LF) et codes TOFE

La loi de finances utilise sa propre codification (natures 100 à 420 en recettes, mission × programme × titre × nature en dépenses), distincte des codes SROT : il faut donc un référentiel LF et une table de passage vers les lignes RD. Attention : la référence « LF en vigueur 5 589 086 132 451 FCFA » de la spécification du 13/11 est fausse. La feuille LF contient une ligne « Total » (ligne 590) qu'une somme de la colonne compte deux fois ; la bonne valeur est **2 794 543 066 225 FCFA**.

### 5.1 Nomenclature LF des recettes (`sof_nature_lf_recette`)

Source : RD Synthèse › Recettes Budgétaires, 79 lignes : 53 natures, 17 totaux, 4 titres, 5 lignes spéciales. LFI 2025 des recettes budgétaires : 2 996 508,95 millions.

| Champ | Contenu |
| --- | --- |
| `nature`, `libelle`, `type` | NATURE, AGREGAT (100, 120, 160, 180, 210, 260, 270…), TITRE, SPECIALE |
| `composition` | Pour un total : natures signées (comme la section 4) |
| `lignes_rd_execution` | Lignes RD dont le cumul donne l'exécution. Exemples : 184 → L21 + L22 (TVA brute + précomptée) ; 410 → L75 ; 420 → L74 ; 211 → L5 |
| `code_prevision` | Code de recherche dans Prévisions › Recettes Cumulées (prévision de fin de mois) |
| Montants | Dans `sof_lf_recette` (loi, nature, montant), une ligne par loi (LFI, LFR) |

Points relevés :

- **4 natures sans exécution** dans le classeur : 141, 183 (2 572,5 M en LFI), 185, 212 (31 417,3 M en LFI). Leur exécution est vide, leur taux sera donc 0 %.
- **5 montants LFI saisis avec un calcul en dur** : 156 (476 483,78 − 409 069,25 − 2 572,51), « Taxes diverses », 270, 317, et la ligne « Recettes des correspondants » (somme de 94 montants). GESPOF stocke la valeur finale et la note d'origine.
- **Lignes spéciales** : Contrat de partage SOGARA = F103 − F97 − F91 − F63 − F57 − F43 − F11 ; Cessions d'actifs = F11 + F57 + F63 ; Recettes des correspondants = F43 ; Dons, legs = exécution 0 ; « LF précédente » (2 834 926,37 M) et son écart.

### 5.2 LF des dépenses (`sof_lf_depense`)

Source : Depenses\_Budgetaires\_Ordonnancement › LF, 589 lignes détaillées + 1 ligne Total à **exclure à l'import**.

| Budget | Titres | LF en vigueur |
| --- | --- | --- |
| Budget général | 1 à 6 | 2 562 792,2 M |
| Comptes spéciaux | 3, 4, 5 | 231 750,8 M |
| **Total** |  | **2 794 543,1 M** |

Le classeur garde une colonne par loi passée (LFI 2022, LFR 2022, LFI 2023, LFI 2024, LFR 2024) et une colonne `LF` = loi en vigueur. GESPOF stocke une ligne par (loi, imputation) et ne garde que les lois de l'exercice. Clé d'imputation : MISSION, PROG, BOP, TITRE, NAT (grande nature à 2 chiffres), BUDGET.

### 5.3 LF des dépenses et du financement par titre (`sof_lf_financement`)

Source : RD Synthèse › Depenses & Financement Budget, 184 lignes (titres, catégories, financement, ristournes), colonnes LFI et LFR. Totaux LFI 2025 : titres 1 à 6 = 2 669 229,8 M ; total dépenses = total recettes = 4 204 889,7 M. Elle alimente les colonnes B et C de l'Équilibre. Les titres de cette feuille ne coïncident pas avec la LF détaillée (titre 4 : 457 394,8 M contre 350 957,3 M au budget général) : à rapprocher avec le SOF avant de figer les contrôles.

### 5.4 Codes TOFE (`sof_code_tofe`)

11 codes, libellé pris dans la colonne RUBRIQUES TOFE du RD Model :

| Code | Rubrique TOFE |
| --- | --- |
| 4 | IS (pétrole) |
| 7 | dont TVA brute |
| 9 | Autres taxes sur les biens et services |
| 10 | Douanes |
| 11 | Impôt sur les sociétés |
| 12 | Impôt sur les personnes physiques |
| 13 | Autres recettes fiscales |
| 16 | RMP |
| 17 | Autres (pétrole) |
| 19 | Hors pétrolières |
| 20 | Recettes comptes de correspondants |

Trois cellules CODES TOFE contiennent un montant au lieu du code (L35 : 211 998 000 000 ; L37 : 6 689 000 000 ; L39) : le code est repris du préfixe de la rubrique (11). Sans code TOFE dans le classeur : 187, 265, 266, 314A, 400, 401 et les emprunts (AUU à AY3). Les laisser vides et le signaler sur la page Codes TOFE.

## 6. Comptes d'extraction, sociétés pétrolières, postes comptables

Garde `sof_compte_extraction` comme table unique des comptes et retire `sof_compte_douane` et `sof_compte_suivi` : elle a déjà la famille, la nature, le type, le code SROT, le filtre « bancaire seulement » et les dates de validité, ce qui répond à ton besoin d'ajouter, modifier et supprimer des comptes dans Configuration. Une suppression devient une fin de validité (`valide_au`), pour que les mois passés se recalculent à l'identique.

### 6.1 Contenu par famille

| Famille | Comptes | Règle | Source |
| --- | --- | --- | --- |
| DOUANE | 34 : 12 à crédit (4784-101 à 113), 12 au comptant (4784-201 à 213), 4784-31 manuelle, 4663-218 RUSID, 8 comptes de transfert (1812-101 à 107, 111) | 4784-1\* : opérations bancaires seulement ; RUSID lu dans MCPT ; total = crédit + comptant + manuelle + RUSID + transfert → code 300 | RD Model › Douanes (identique au dépôt) |
| PETROLE | 39 couples compte × nature, dont **31 actifs** | Type par couple, puis type → code SROT (6.2) ; société par `N_MATTIR` | Suivi Recettes Pétrole › COMPTES (colonne ACTIF) |
| TVA | 4781-31, nature 81 | Mandats DC et lignes IG | Analyse TVA |
| AVANCES | 4701-5%, 4706-1% | C\_NOP N ou B | VIDR |
| CREDITS\_DELEGUES | 4742-% | C\_NOP N ou B ; préfixe AD | VIDR |
| RECETTES\_FISCALES | 1812%, 4781%, 4783% ; 1812-211 = précompte TVA | Traitement `RecettesImpots` | VIDR |
| MOUVEMENTS\_FONDS | Regroupements 181, 512, 581, 582, 583, 584 | 3 premiers caractères de C\_IT | Mouvements Fonds et Effets |
| RETENUES | Sortie de cette table : comptes et ligne SROT (410, 420) dans `sof_retenue_compte`, page Référentiels › Retenues pension et CNAMGS | Chaîne Recettes › Retenues (fiche de compte → SROT) | Fiches de comptes importées |

Le dépôt a 15 comptes pétrole, dont 8 que le classeur 2025 marque inactifs (4781-11, 4781-12, 4783-1 et 4783-2 en natures 1, 6, 23). Il lui manque les **24 couples actifs** : 4781-51 à 4781-55 (IS régularisé, contentieux et pénalités, courant et antérieur), 4783-51 à 4783-55 en natures 1, 6, 23 (et 21 pour 4783-51), 4751-101 N83 (vente État gaz), 4751-101 N48 (PIPES), 4751-227 N2 (contrôle RMP). Reprendre les 39 couples avec `actif` ; la date de bascule de l'ancienne nomenclature reste à obtenir.

### 6.2 Types de recettes pétrolières (`sof_type_recette_petroliere`)

Table courte, à ajouter : elle relie un type de compte au code SROT et au bloc du RD Model › Pétrole.

| Type (classeur) | Comptes actifs | Bloc RD Model | Code SROT |
| --- | --- | --- | --- |
| IS | 7 (1812-219 N1, 1812-201, 4781-51 à 55) | 4781-11N04 IS PÉTROLE BRUT | 103 |
| RMP | 5 | 4783-1N01 RMP (+ ligne « Déduction TVA Perenco ») | 261 |
| Redevance Superficiaire | 5 | 4783-1N06 RS | 263 |
| Dividendes | 6 | 4783-1N23 DIV | 211 |
| Profit Oil | 1 (4751-101 N2) | 4751-101N02 CP / PO | 262 |
| RMP Gaz | 1 (4751-101 N4) | 4751-101N04 recettes gazières | 265 |
| Boni | 1 (4751-101 N7) | 4751-101N07 BONUS | 264 |
| Discount | 1 (4751-101 N3) | 4751-101N03 DISCOUNT | 264 |
| PIPES | 2 (4751-101 N48, 4751-227 N27) | 4751-227 N27 autres recettes | 266 |
| Vente Gaz | 1 (4751-101 N83) | 4751-101 N83 vente État gaz | 266 |
| Controle RMP | 1 (4751-227 N2) | aucun | **à confirmer** |

Deux écarts avec le dépôt : il classe RMP Gaz en RMP (code 261 au lieu de 265) et fusionne Discount et Boni. Les blocs du RD Model portent une clé de l'ancienne nomenclature (`4781-11N04`…) : c'est un libellé de type, pas un compte à extraire.

### 6.3 Sociétés pétrolières (`sof_societe_petroliere`)

Deux listes coexistent : Analyse TVA (25 sociétés, avec NIF) et Suivi Recettes Pétrole (28 sociétés, sans NIF). Leur union fait **28 matricules**. Une seule table, avec :

| Champ | Règle |
| --- | --- |
| `matricule` | Clé ; c'est le `N_MATTIR` des opérations et le `MATRIC` des mandats |
| `nif` | Normalisé sans espace ; les NIF de remplacement du RD Model (`739565_`, `784052_`) ne sont pas des NIF |
| `nom`, `alias` | Les noms diffèrent d'une feuille à l'autre (TOTAL GABON / STREAM OIL (TOTAL GABON)) |
| `usage_tva` | Vrai pour les 25 de l'Analyse TVA : c'est cette liste qui fait la colonne OIL (pétrole / hors pétrole) |
| `usage_petrole` | Vrai pour les 28 du suivi pétrole |

Trois matricules sont absents de la liste TVA et du dépôt : 739565 (Addax Petroleum Awoun), 796937 (Perenco, second matricule) et 9999 (Koreg, matricule fictif). Ne pas les ajouter à `usage_tva` sans accord du SOF : la répartition TVA changerait par rapport au classeur.

### 6.4 Postes comptables (`sof_poste_comptable`)

Le dépôt a 80 postes, ceux observés dans les données, avec leur catégorie par défaut (TPG, AGC, ENT). Le classeur pétrole contient le référentiel Oracle complet : **324 postes** avec `C_PC`, `L_PC`, poste parent `C_PCP`, type `C_TYP` (R 63, C 55, A 137, P 53, I 16 ; signification à confirmer), `N_MATTIR` et ancien code `C_PC_ANT`. Charger les 324 et garder la catégorie par défaut sur les 80 connus. 12 codes du dépôt n'existent pas dans ce référentiel (0, 4207, 4221, 4229, 4230, 4369, 4610, 4667, 4669, 4847, 4867, 4872) : les garder, marqués « hors référentiel Oracle ». Les 24 postes de la Fiche de dépôts n'ont qu'un libellé : leur donner le code du poste correspondant.

Fichiers : `20-comptes-petrole-suivis.csv`, `21-blocs-petrole-rd-model.csv`, `22-societes-petrolieres.csv`, `23-comptes-douanes-rd-model.csv`, `31-postes-comptables-oracle.csv`.

## 7. Tables de règles

Ces référentiels décident où va chaque montant. Règle générale : une règle qui vient d'une macro reste en code et s'affiche en lecture seule ; seules les listes que le SOF fait vivre (comptes, catégories, exclusions d'ordonnances) se modifient dans Configuration, avec historique.

### 7.1 Règles de fléchage

**Décision du 20/11 : les règles de fléchage deviennent des tables de décision en données (section 11).** Les fonctions `Reglements`, `ABCD`, `TitreAvances`, `Titre_AB`, crédits délégués, `CorrespondantsR` et `CorrespondantsD` sont transcrites en 8 tables qui donnent les mêmes codes que le classeur. Les classes `Support/Flechage/*` et la table `sof_regle_flechage` (colonnes fixes) sont retirées une fois le moteur branché : il ne reste qu'une source de vérité, modifiable dans Configuration, versionnée et protégée par ses cas de test.

### 7.2 Catégories de correspondants (`sof_categorie_correspondant`)

La catégorie d'un compte vient du fichier F10 de la DSI ; le référentiel donne le code SROT de chaque catégorie, par sens. Comparaison par **égalité exacte du libellé**, comme la macro (E-22).

| Sens | Catégories codées | Catégories vues en 2025 sans code (lignes NONE) |
| --- | --- | --- |
| Recettes | 11 → AZ, AAA, AAB, AAC, AAD, AAE, AAG | Agios BEAC, Chèques et effets impayés, Dépenses à régulariser 4712-601, Fonds divers, Fonds divers : appui action du Gvt, Réguls Swifts, Réguls transferts douanes, Virements divers (11 comptes) |
| Dépenses | 20 → AJ, W, AL, AO, AN, AM, AY, AP, AX, AQ, AR, AS, AV, AT, AU, AW | Agios BEAC, Autres avances, Avances au budget, Bourses et accessoires, CREDITS DELEGUES, Capital dette intérieure, Chèques, Dette publique, Dépenses cartes Trésor, Intérêts BTA, Intérêts OTA, Précomptes TVA, Remboursements TVA, Réguls Swifts, Virements divers (24 comptes) |

Champs : `sens`, `categorie`, `code`, `condition_compte` (seul cas : Fonds communs en dépenses, AS si C\_IT = 4663-278, AT si 4663-270 à 277, sinon AU), `retenue_srot` (faux = listée, non comptée). Les codes recettes AAF et AAH existent dans la nomenclature mais aucune catégorie ne les produit : ajustement seulement. Une catégorie nouvelle dans un F10 doit lever une alerte à l'import, pas passer en silence en NONE.

### 7.3 Exclusions RAP (`sof_exclusion_rap`)

| Règle | Modifiable | Contenu |
| --- | --- | --- |
| Modes de règlement exclus (RAP mode BOP) | Oui | 710, 730, 750, 780, 800, 850, 900 (décision : suivre le Python ; le manuel dit « MDR > 699 ») |
| Ordonnances hors RAP | Oui | Liste `OP hors RAP.csv`, colonne ORDOS, avec motif et date |
| Nature « COTISATIONS INTERNATIONALES » (RAP avant BOP) | Non | Libellé, pas code |
| Exercice 2015 et RAP avant BOP : ENT seulement | Non |  |
| Catégories retenues : TPG, AGC, ENT | Non |  |
| Crédits délégués : RAP > 0 | Non |  |

### 7.4 Tables des recettes fiscales (`sof_table_fiscale_compte`, `sof_table_fiscale_ligne`)

> **Débloqué le 18/12/2026.** Le classeur n'est plus nécessaire : groupes, comptes, matrice RF, natures, modes de règlement et paramètres sont reconstitués dans `resources/sof/referentiel/fiscal/` (24 à 28) et gérés dans Configuration › Référentiels › Recettes fiscales (tables `sof_fiscal_*`). La table de nature d'une opération est celle du groupe de son compte, pas `C_TYPNAT` (22, 32, 62 pour 52 ; 23, 33, 63 pour 53). Les deux anciennes tables, vides, sont supprimées par la migration `Version20261218200000`. Le texte ci-dessous décrit l'état antérieur.

Structure en place, **aucune donnée** : elles viennent des feuilles `Comptes` (compte → table) et `Tables` (table × nature → code RF) du classeur « Suivi des recettes fiscales.xlsm », que le Python lit mais qui n'a pas été transmis. Codes fixes déjà connus : RF5 (précompte TVA 1812-211), RF137 (recettes à répartir, table introuvable), RF36 / RF76 / RF80 (opération pétrolière IS / dividendes / autre). Il manque aussi la table **code RF → code SROT** de la feuille Impôts. Tant que ce classeur manque, les recettes fiscales restent une saisie par code et par mois : c'est le blocage principal de ton prochain module (DGI).

### 7.5 Nomenclature des ajustements

Déjà dans le dépôt (`ajustements-nomenclature-*.csv`, `correspondance-ajustements-*.csv`) et conforme au classeur. À compléter : refuser les 23 codes de regroupement (1, 2, 2B, 2B1, 2I…) ; relier les 9 lignes de la section 4.3 à leur nouveau code SROT ; garder le décalage de lignes du Reporting (ligne *n* + 1 en recettes, *n* en dépenses) dans la table de correspondance, pas dans le code.

Correspondants : catégories, comptes et racines se gèrent dans Configuration › Référentiels › Correspondants (tables `sof_correspondant_*`, amorçage dans `resources/sof/referentiel/correspondants/`). L’ancien fichier `30-correspondants-categories.csv` et les tables de décision CORR_RECETTES et CORR_DEPENSES sont supprimés depuis le 21/12/2026.

## 8. Données de début d'exercice et structures de grilles

Chaque grille de saisie a deux parties à séparer : un **modèle** (lignes, codes, formules), qui est du référentiel et se reprend des classeurs, et des **valeurs** par exercice et par mois. Le dépôt a les types de grilles (`TypeGrille`) mais aucun modèle de lignes pour les dépenses manuelles : c'est pour cela que leurs pages affichent des zéros (E-05).

### 8.1 Fiche de dépôts (base de la balance initiale)

| Bloc | Lignes | Au 01/01/2025 | Au 30/11/2025 |
| --- | --- | --- | --- |
| Disponibilités du CUT | 14 comptes : 9 BEAC, BEAC sous-comptes, CDC, BGFIBANK, 2 ABT (sans montant au 01/01) | 272 449 857 608 | 378 266 555 991 |
| Disponibilités des postes comptables | 24 postes | 5 997 107 240 | 8 229 577 114 |
| Chèques, Citi | 2 lignes | vides | vides |
| Trésorerie oisive | 6 lignes (carte Trésor, virements non régularisés, virements non effectués, transferts non dénoués, mouvements d'effets, mouvements de fonds) | — | saisies |

Balance initiale = 272 449 857 608 + 5 997 107 240 + chèques + Citi = **278 446 964 848 FCFA**, égale au classeur. Les totaux de la fiche sont recalculés ligne à ligne, sans écart. Changement de modèle : `sof_fiche_depot_ligne` porte aujourd'hui `montant0101` **et** `montantSituation` sur la même ligne, ce qui écrase la situation du mois précédent. Séparer le modèle (ligne, bloc, domiciliation, devise, poste comptable) des valeurs (ligne, date, montant), avec une valeur au 01/01 et une par date de situation. La SROT lit « CUT » = total CUT − BGFI.

### 8.2 Recettes affectées (`sof_lf_taux_affectation`)

RD Synthèse › Recettes affectées : 79 lignes de taux sur 19 bénéficiaires (État 43 lignes, collectivités locales 13, CNAMGS 3, CAS valorisation du patrimoine 3, CAS sport 2, CAS pensions 2, puis 13 bénéficiaires à une ligne). Contrôle à ajouter : pour chaque code, la somme des taux vaut 1 (c'est le cas des 16 codes partagés ; l'État prend le complément, par exemple 314A = 42,08 % collectivités + 57,92 % État). Deux cas à traiter : 12 lignes ont un taux sans code de recette (CSS douane, taxes communautaires, prélèvement OHADA…), et 313 et 314 ont un code sans taux.

### 8.3 Dépenses manuelles : modèle de la grille « Imputations Dépenses »

79 lignes : 23 totaux, 30 lignes calculées depuis une feuille auxiliaire (Dette Brute, Récap BTA OTA, Principal facilités, Agios, Riposte, Solidarité), 22 saisies directes (colonne Brute = OUI, effacées à l'initialisation) et 4 saisies jamais effacées (SEEG, Gabon Telecom, Autres, investissement Solidarité). 27 lignes portent un code SROT, y compris des totaux (INTÉRIEURE → Q, EXTÉRIEURE → R).

| Constat | Décision |
| --- | --- |
| Facilités (L20) et Agios (L21) portent tous deux le code T | Le code se cumule : le modèle accepte plusieurs lignes par code |
| DTS (remboursements) : formule `=11407548016+23592451984` | Saisie : stocker les deux montants avec motif |
| La macro `Initialiser` n'efface que les lignes 1 à 72 | Les retenues pension et assurance maladie (L76 à 80) ne sont jamais remises à zéro : reproduire, puis demander au SOF |
| Feuilles Riposte et Solidarité masquées | Modèles de grilles à part entière |

Le fichier `42-depenses-manuelles-imputations.csv` donne pour chaque ligne : libellé, rôle, code SROT, feuilles sources et formule de janvier. Il sert de modèle à `sof_grille_ligne` (champ `rubrique_code` = code SROT, `calculable` = vrai pour les 30 lignes calculées). Le code doit être porté par la ligne, plus retrouvé par son libellé (`DepensesManuelles::code()`).

### 8.4 Plans de trésorerie et prévisions

| Grille | Source | Lignes non vides | Unité | Clé |
| --- | --- | --- | --- | --- |
| Prévisions de recettes consolidées | Prévisions › Recettes | 153 | millions | Code SROT, plus 9 codes de regroupement (TVA, ABS, IS, IRP, ARF, ARNF, RA, DGI, DGH) |
| Plan DGI | Prévisions › DGI | 54 | millions | Ligne |
| Plan DGH | Prévisions › DGH | 19 | millions | Ligne |
| Plan DGDDI | Prévisions › DGDDI | 30 | **FCFA** (divisé par 1e6 à la consolidation) | Ligne |
| Tirages, titres, dette DGD | RD Synthèse › Tirages | 48 | millions | Ligne (48 à 52 titres, 54 à 58 dette, 60 à 62 facilités) |
| Prévisions de dépenses | RD Synthèse › Prévisions Dépenses | 6 titres | FCFA | Titre |
| Autres recettes | RD Synthèse › Autres recettes | 3 | FCFA | Dons, cessions, autres |
| Titrisation | RD Synthèse › Titrisation-charges | 15 | FCFA | Ligne |

Règle d'import : la conversion en FCFA se fait une seule fois, à l'enregistrement de la grille, selon l'unité du modèle.

### 8.5 Exécution N-1 et RAP au 31/12/N-1

Inchangé par rapport à la spécification (section 3.3) : Recettes Ex Ant pour N-1 ; RAP antérieurs, 7 884 lignes, toutes les lignes EX ≤ N-1 (le classeur garde CRN et ANT). Seul changement : stocker N-1 avec une origine dédiée, pas MANUEL (E-24).

Fichiers : `40-fiche-depots-lignes.csv`, `41-recettes-affectees-taux.csv`, `42-depenses-manuelles-imputations.csv`, `43-previsions-recettes-lignes.csv`, `44-grilles-plans-exercice.csv`, `13-nomenclature-lf-recettes.csv`, `14-lf-depenses-financement.csv`.

## 9. Plan de réalisation et critères d'acceptation

Huit étapes, dans cet ordre ; une étape n'est finie que lorsque son test chiffré passe. Toutes les reprises passent par une seule commande, `sof:referentiel:reprendre`, qui met à jour par clé métier (jamais de suppression puis recréation) et accepte `--dry-run`. Les fixtures `RubriqueRecetteFixtures`, `RubriqueDepenseFixtures` et `CompteDouaneFixtures` sont retirées : les CSV deviennent la seule source.

| # | Étape | Travail | Critère d'acceptation |
| --- | --- | --- | --- |
| 1 | Base neuve | Migration initiale unique générée depuis les entités (E-16) | `doctrine:migrations:migrate` sur base vide, puis `doctrine:schema:validate` sans erreur |
| 2 | Exercice, période, paramètres | Champs de la section 3 ; balance calculée ; dernier mois validé dérivé ; `sof_parametre` ; `sof_source_attendue` ; deux dates par lot | Exercice 2025 : préfixe 25, délai 90, balance 278 446 964 848 après saisie de la fiche au 01/01 |
| 3 | Nomenclature SROT | `ligne_rd`, `type_ligne`, `section`, `source`, `code_synthese` ; table de composition ; codes stables des totaux ; 9 nouveaux codes | À partir des seules feuilles de janvier 2025, les 16 totaux recettes et 13 totaux dépenses égalent le classeur (0 écart) ; T.V.A. = 184 + 185 − 400 − 401 |
| 4 | LF et TOFE | LF détaillée sans la ligne Total ; nomenclature LF recettes et passage vers les lignes RD ; LF financement ; 11 codes TOFE corrigés | LF dépenses = 2 794 543 066 225 ; LFI recettes budgétaires = 2 996 508,95 M ; titres 1 à 6 = 2 669 229,8 M |
| 5 | Comptes et tiers | Migration vers `sof_compte_extraction` ; 34 douanes, 39 couples pétrole, autres familles ; types pétroliers ; 28 sociétés ; 324 postes | Douanes, code 300 : 426 155 720 583 FCFA de janvier à novembre 2025 ; pétrole : 622 206,6 M à fin novembre |
| 6 | Tables de règles | Catégories de correspondants ; exclusions RAP ; refus des codes d'ajustement de regroupement ; décision sur `sof_regle_flechage` | Correspondants : 360 lignes recettes (11 NONE), 441 dépenses (24 NONE), codes identiques au classeur |
| 7 | Modèles de grilles | Fiche de dépôts (modèle + valeurs datées), imputations des dépenses manuelles et feuilles auxiliaires, plans, recettes affectées | Janvier à novembre 2025 : solde 676 513 006 676 ; MONP 21 421 678 294 ; pensions 86 158 074 984 ; somme des taux = 1 par code |
| 8 | Recette du lot | Rejouer toute la reprise deux fois ; pages Configuration | Seconde exécution : 0 créé, 0 modifié ; chaque page affiche le nombre de lignes attendu (annexe) |

Étape 1 bis, entre la base neuve et l'exercice : méta-modèle des référentiels et moteur de tables de décision (section 11.6, points 1 à 3). Critère : le moteur PHP rend les 8 résultats de `resultat-test.txt` (100 % sur 2025) et 0 écart sur les 29 324 cas générés. Les étapes 3 à 7 se font ensuite dans ce modèle.

Tests automatiques à ajouter : un test PHPUnit par critère ci-dessus, qui charge les CSV de l'annexe et les valeurs de référence 2025. Ce sont ces tests qui manquent aujourd'hui (E-23).

## 10. Points à confirmer et fichiers à demander

Un seul fichier bloque vraiment : le classeur de suivi des recettes fiscales, sans lequel les tables fiscales restent vides. Le reste se développe dès maintenant, comme décrit, avec un signalement dans l'interface.

### 10.1 Fichiers à demander au SOF

| Fichier | Pourquoi | Bloquant |
| --- | --- | --- |
| Suivi des recettes fiscales.xlsm (feuilles Impots, Pétrole, Tables, Comptes) | Tables fiscales et passage code RF → code SROT | Oui, pour le module DGI |
| OP hors RAP.csv | Liste des ordonnances exclues des RAP | Pour les RAP |
| RAP avant BOP.xlsx | Fichier fixe, entrée de la situation des RAP | Pour les RAP |
| Copie de Détail Dette.xlsm | Lié à Dépenses Manuelles (feuille Dette Brute) | Non, la grille peut être saisie |
| Situation Simplifiée.xlsm | Lié au RD Synthèse ; contenu inconnu | À vérifier |
| parametres/donnees.xlsx | Registre des sources du code Python | Non |
| Analyse des RAP.xlsm, COVID.xlsx, Appuis Mobilisation.xlsx | Liés à Données Rapports | Non, lot Rapports |

### 10.2 Questions à trancher

- [ ] Valider les 9 codes SROT proposés (section 4.3).
- [ ] Ligne 28 « F. Agences comptables » (antérieurs) hors de tout total : voulu ou oubli ?
- [ ] Code SROT du type « Controle RMP » (4751-227 N2).
- [ ] Date de bascule entre l'ancienne nomenclature pétrole (4781-11, 4783-1…) et la nouvelle (4781-5x, 4783-5x).
- [ ] Ajouter ou non 739565, 796937 et 9999 à la liste des sociétés utilisée pour la TVA.
- [ ] Signification des types de postes comptables R, C, A, P, I.
- [ ] Écart de titres entre la LF détaillée et la feuille Depenses & Financement Budget (titre 4 : 350 957,3 M contre 457 394,8 M).
- [ ] Retenues pension et assurance maladie jamais remises à zéro par `Initialiser` : voulu ?
- [ ] 12 taux de recettes affectées sans code de recette ; 313 et 314 sans taux.
- [ ] Valeur de référence du dernier RD validé au 30/11/2025 : 31/08 (RD Synthèse) ou 31/10 (RD Model) ?
- [ ] Règles de fléchage : tranché, tables de décision en données (section 11).

## 11. Référentiel paramétrable (tables à colonnes variables)

Chaque référentiel devient une vraie table en base, dont les colonnes sont déclarées dans Configuration et non dans le code ; les règles des macros deviennent des tables de décision en données. Cette décision remplace la recommandation de la section 7.1 (règles en code). L'exactitude est prouvée : les 8 tables de décision tirées des macros donnent **100 % des codes du classeur 2025** et **0 écart sur 29 324 cas** générés contre un portage ligne à ligne du VBA.

### 11.1 Principe : un noyau fixe, des colonnes variables

Toutes les lignes de tous les référentiels ont le même noyau (clé, libellé, ordre, actif, validité, version). Le reste est décrit par des colonnes déclarées et stocké dans un JSONB validé. Ajouter une colonne « LFR 2026 », un attribut « fichier source » sur les comptes ou une condition « C\_PCA » dans une règle ne demande ni migration ni déploiement.

| Table | Rôle | Champs principaux |
| --- | --- | --- |
| `sof_referentiel` | Définition d'un référentiel | `code`, `libelle`, `nature` (LISTE, TABLE\_DECISION, MODELE\_GRILLE), `colonnes_cle`, `par_exercice`, `role_modification` |
| `sof_referentiel_colonne` | Colonnes déclarées | `code`, `libelle`, `type` (texte, entier, décimal, montant, date, booléen, liste, référence), `role` (CLE, ATTRIBUT, ENTREE, DERIVEE, SORTIE), `obligatoire`, `valeurs_autorisees` ou `referentiel_cible`, `expression`, `unite`, `ordre`, `systeme`, `valide_du`, `valide_au` |
| `sof_referentiel_version` | Jeu de données daté | `referentiel`, `exercice`, `date_effet`, `statut` (BROUILLON, PUBLIEE, ARCHIVEE), `auteur`, `motif`, `empreinte` |
| `sof_referentiel_ligne` | Une ligne | `version`, `cle` (unique par version), `libelle`, `valeurs` JSONB, `priorite`, `variante`, `ordre`, `actif`, `motif` |
| `sof_referentiel_cas_test` | Non-régression | `referentiel`, `entrees` JSONB, `sortie_attendue` JSONB, `origine` (classeur 2025, cas généré, cas saisi) |
| `sof_chaine_flechage` | Enchaînement de tables | `chaine`, `etape`, `table`, `mapping_entrees`, `condition`, `sortie` |
| `sof_import_mapping` | Colonnes d'un fichier source | `referentiel` ou `format`, `entete_source`, `alias`, `colonne_cible`, `transformation` |

Règles de gestion :

- **Colonne système** : une colonne dont un calcul dépend (`ligne_rd`, `composition`, `code_srot`…) est marquée `systeme` ; elle ne peut être ni supprimée ni renommée, seulement son libellé.
- **Jamais de suppression** de colonne ou de ligne utilisée : fin de validité. Un mois validé se recalcule avec la version en vigueur à sa date.
- **Une version se publie**, elle ne se modifie pas : on crée un brouillon, on le teste, on le publie. Chaque montant calculé garde la version et la règle utilisées (`ligne_flechee`).
- **Intégrité** : une colonne de type référence pointe vers un autre référentiel (code SROT, société, compte) ; la publication est refusée si une référence est cassée. Le JSONB est validé par un schéma généré depuis les colonnes, et indexé (GIN).

### 11.2 Tables de décision

Une table de décision a des colonnes d'entrée, des colonnes dérivées et des colonnes de sortie ; chaque ligne est une règle, la première règle vraie par priorité s'applique. Syntaxe d'une cellule de condition :

| Écriture | Sens | Exemple |
| --- | --- | --- |
| vide ou `*` | toute valeur |  |
| `A\|B\|C` | dans la liste | `REG\|TPG` |
| `!A\|B` | hors de la liste | `!N\|B` |
| `>=700`, `<=100`, `<`, `>` | comparaison | MDR `>=700` |
| `20..26` | intervalle | grande nature 20 à 26 → titre 5 |
| `vrai`, `faux` | booléen | avance de l'exercice |

Sortie : une valeur, `(vide)`, ou `=COLONNE` (recopie d'une entrée, cas de `TitreAvances`). Colonnes dérivées : liste fermée de fonctions, jamais d'`eval` : `ent(NAT/1000)`, `droite(C_IT,2)`, `gauche`, `longueur`, `egal`, `superieur`, et les paramètres de l'exercice `@annee2`, `@prefixe_ad`. La colonne `variante` (TOUTES, COMPAT, CORRIGEE) remplace les deux branches de `compat_excel` : le bogue B1 est une règle COMPAT, sa correction une règle CORRIGEE.

| Table | Règles | Remplace | Résultat 2025 |
| --- | --- | --- | --- |
| REGLEMENTS | 32 | `Reglements` | 2 338 / 2 338 |
| ABCD | 19 | `ABCD` | 70 / 70 (chaîne avances) |
| TITRE\_AB | 9 | `Titre_AB` | 70 / 70 et 1 899 / 1 899 |
| TITRE\_AVANCES | 8 | `TitreAvances` | 70 / 70 |
| CORR\_RECETTES | 8 | `CorrespondantsR` | 360 / 360 |
| CORR\_DEPENSES | 19 | `CorrespondantsD` | 441 / 441 |
| CDEL\_EXERCICE | 2 | Power Query (préfixe 25 en dur) | via `@prefixe_ad` |
| CDEL\_CODE | 3 | Formule D1 / AI | 1 899 / 1 899 |

Cas absents des données 2025 : beaucoup de règles ne se déclenchent jamais en 2025 (toute la table ABCD, par exemple : aucune avance n'a de nature IG à 2 chiffres). Elles sont couvertes par les 29 324 cas générés (REGLEMENTS 25 344, ABCD 1 056, TITRE\_AB 1 538, TITRE\_AVANCES 1 386), à charger dans `sof_referentiel_cas_test`. La publication d'une version est refusée si un cas diffère, sauf acceptation motivée du Chef SOF qui met à jour la sortie attendue.

### 11.3 Import de fichiers aux colonnes variables

L'import lit l'entête du fichier et le rapproche des colonnes par `sof_import_mapping` (nom exact, puis alias : `MINISTERE` → `MINISTÈRE`, `LFI 2025` → colonne de la loi). L'aperçu classe chaque colonne : reconnue, inconnue (proposée comme nouvelle colonne), obligatoire manquante (import refusé). Une valeur jamais vue dans une colonne de type liste (une nouvelle catégorie de correspondant dans un F10) lève une alerte au lieu de passer en NONE. À aligner avec `FormatImport` et `ImportFormatController`, qui portent déjà les formats Excel.

### 11.4 Catalogue des référentiels

| Référentiel | Nature | Colonnes variables typiques |
| --- | --- | --- |
| Nomenclature SROT recettes, dépenses | LISTE + composition | Section, source, TOFE, code synthèse ; `ligne_rd` et `composition` système |
| Nature LF recettes, LF dépenses, LF financement | LISTE par exercice | Une colonne montant par loi (LFI, LFR, lois précédentes) |
| Codes TOFE | LISTE |  |
| Comptes d'extraction | LISTE par famille | Nature, type, bancaire seulement, fichier, regroupement |
| Types pétroliers, sociétés, postes comptables | LISTE | NIF, alias, usages ; parent, type C\_TYP |
| Exclusions RAP, tables fiscales, taux d'affectation | LISTE | Motif, bénéficiaire, taux |
| Nomenclature des ajustements | LISTE | Niveaux, C\_TAB, C\_LIG, ligne Reporting |
| 8 tables de fléchage | TABLE\_DECISION | Conditions et sorties |
| Fiche de dépôts, imputations, plans, tirages | MODELE\_GRILLE | Lignes, codes, formules, unité |

### 11.5 Ce qui reste en tables fixes

Ce qui a un cycle de vie ou porte des montants : exercice, période, lots d'import, opérations brutes, lignes fléchées, montants mensuels, ajustements, archive SROT, utilisateurs. Elles référencent une ligne de référentiel par (référentiel, version, clé).

### 11.6 Ordre de réalisation

1. Méta-modèle (7 tables ci-dessus), service `ReferentielLecteur` avec cache par version, validation par schéma.
2. Moteur de tables de décision en PHP ; reprise des 8 tables et des cas de test ; le moteur doit rendre les mêmes résultats que `moteur_test.py` (fourni).
3. Brancher le fléchage sur le moteur, puis retirer `Support/Flechage/*` et `sof_regle_flechage`.
4. Migrer les référentiels un par un, dans l'ordre de la section 9 : comptes, nomenclature, LF, grilles. Chaque migration remplace la lecture de l'ancienne entité par `ReferentielLecteur`, puis supprime l'entité.
5. Pages Configuration génériques : structure (colonnes), données (grille éditable, import et export Excel), versions (brouillon, test, publication), tester une opération.

Fichiers : `resources/sof/parametrable/` (définitions, 8 tables dans `tables/`, chaînes, cas de test) ; schéma d'origine `meta-modele.sql`, `moteur_test.py`, `test_exhaustif.py` et `resultat-test.txt` dans `outils/`. Ces CSV ne servent qu'à l'amorçage : à l'exécution, les règles se lisent en base.

## 12. Annexe : fichiers de reprise

16 fichiers CSV (séparateur `;`, UTF-8), extraits des classeurs du projet par deux scripts Python fournis dans le même paquet (`referentiel-sof.zip`), donc rejouables sur les classeurs 2026. Ils sont à placer dans `gespof-app-backend/resources/sof/referentiel/`.

| Fichier | Lignes | Contenu | Classeur source |
| --- | --- | --- | --- |
| 01-parametres-classeurs.csv | 31 | Chaque cellule de paramétrage, sa formule, sa valeur 2025 et sa cible GESPOF | Tous |
| 10-nomenclature-srot-recettes.csv | 90 | Ligne RD, code, type, parent, composition signée, source, TOFE corrigé | RD Model › Recettes |
| 11-nomenclature-srot-depenses.csv | 85 | Idem, plus code synthèse | RD Model › Dépenses |
| 13-nomenclature-lf-recettes.csv | 79 | Natures LF, LFI 2025, lignes RD d'exécution | RD Synthèse › Recettes Budgétaires |
| 14-lf-depenses-financement.csv | 184 | Titres, catégories, financement, LFI et LFR | RD Synthèse › Depenses & Financement Budget |
| 20-comptes-petrole-suivis.csv | 39 | Couples compte × nature, type, actif | Suivi Recettes Pétrole › COMPTES |
| 21-blocs-petrole-rd-model.csv | 12 | Blocs, code SROT, sociétés de chaque bloc | RD Model › Pétrole |
| 22-societes-petrolieres.csv | 28 | Union des listes, NIF, noms, usages | Analyse TVA, Suivi Pétrole, RD Model |
| 23-comptes-douanes-rd-model.csv | 40 | 34 comptes et 6 lignes de total | RD Model › Douanes |
| 31-postes-comptables-oracle.csv | 324 | Référentiel Oracle des postes | Suivi Pétrole › POSTES COMPTABLES |
| 40-fiche-depots-lignes.csv | 48 | Lignes, blocs, montants au 01/01 et au 30/11 | RD Synthèse › Fiche de dépôts |
| 41-recettes-affectees-taux.csv | 90 | Code, taux, bénéficiaire | RD Synthèse › Recettes affectées |
| 42-depenses-manuelles-imputations.csv | 79 | Modèle de la grille, rôle, code, feuilles sources | Dépenses Manuelles › Imputations Dépenses |
| 43-previsions-recettes-lignes.csv | 153 | Lignes, codes, source DGI / DGH / DGDDI | Prévisions › Recettes |
| 44-grilles-plans-exercice.csv | 72 | Tirages, prévisions de dépenses, autres recettes, titrisation | RD Synthèse |

Les CSV actuels du dépôt restent valables pour les comptes douanes, les postes observés et la nomenclature des ajustements ; ils sont remplacés pour la nomenclature SROT, les comptes pétrole et les sociétés.

Sources : classeurs et code Python du projet SOF ; dépôt `willaumez/GESPOF-APP`, commit `12bdf66` ; `SPEC-SOF-agent.md` et `ECARTS-SOF-implementation.md` du 13/11/2026.
