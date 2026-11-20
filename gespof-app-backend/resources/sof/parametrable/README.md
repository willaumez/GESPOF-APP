# Référentiels paramétrables SOF : tables de décision

Règles de fléchage des macros du RD Model transcrites en données (spécification « Paramétrage et
référentiels », section 11). Chargement idempotent :

    php bin/console sof:referentiel:parametrable:reprendre            # tables de décision : crée, teste et publie
    php bin/console sof:referentiel:parametrable:reprendre --sans-publication
    php bin/console sof:referentiel:parametrable:reprendre --listes   # LISTE / MODELE_GRILLE (lot 3)

| Fichier | Contenu |
| --- | --- |
| `definitions.csv` | Une ligne par colonne : table, rôle (ENTREE, DERIVEE, SORTIE), type, expression |
| `tables/<TABLE>.csv` | Règles : priorité, variante (TOUTES, COMPAT, CORRIGEE), une cellule par colonne |
| `chaines.csv` | Enchaînements de tables (avances au budget, crédits délégués…) |
| `cas-test/<TABLE>.csv` | Cas de non-régression : origine, variante, entrées, `attendu_<SORTIE>` |
| `chaines-2025/*.csv` | Lignes 2025 du RD Model et de CDEL IG pour les tests de chaîne et les totaux |

Syntaxe d'une cellule de condition : vide ou `*` (tout), `A|B` (liste), `!A|B` (hors liste),
`>=700` `<=100` `<` `>` (comparaison), `20..26` (intervalle), `vrai` / `faux`.
Sortie : valeur, `(vide)` ou `=COLONNE`. Expressions dérivées : `ent(X/n)`, `droite(X,n)`,
`gauche(X,n)`, `longueur(X)`, `egal(A,B)`, `superieur(A,B)`, paramètres `@annee2`, `@prefixe_ad`.

Origine des cas de test : `CLASSEUR_2025` (colonnes calculées par Excel dans RD Model Automatisé.xlsm
et CDEL IG.xlsx, dédoublonnées par entrées) ; `GENERE` (combinaisons des valeurs citées dans les
macros, sortie calculée par un portage ligne à ligne du VBA). Paramètres de référence : exercice 2025,
`annee2 = 25`, `prefixe_ad = 25`.

Une version ne se publie que si tous les cas donnent la sortie attendue ; sinon la publication est
refusée, sauf acceptation motivée du Chef SOF (les sorties attendues sont alors mises à jour et tracées).
