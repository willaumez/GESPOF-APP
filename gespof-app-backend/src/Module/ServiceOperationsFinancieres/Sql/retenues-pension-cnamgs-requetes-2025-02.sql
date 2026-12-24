-- =====================================================================
-- RETENUES PENSION ET CNAMGS (lignes SROT 410 et 420) · requêtes de test
-- Période de test : février 2025. Oracle IG (GTR), lecture seule, Navicat.
-- Aucune variable bind (:param) ni esperluette : exécutables tels quels.
--
-- SITUATION : aucune requête connue. Le classeur « Dépenses Manuelles » reçoit
-- ces montants à la main, à partir des FICHES DE COMPTES que la Direction de la
-- Centralisation et de la Production Comptable (Service Qualité Comptable) envoie.
-- Ces retenues sont prélevées sur la solde : ce sont surtout des écritures
-- d'ORDRE (déversement de la solde), pas des encaissements en numéraire ou banque.
-- Les requêtes ci-dessous servent à trouver où Oracle les range.
-- La requête définitive s'écrira à partir du FORM de la fiche de compte.
--
-- Références février 2025 (classeur Dépenses Manuelles, feuille Imputations
-- Dépenses, en FCFA) :
--   4311-1  Régime général       2 983 402 924
--   4311-2  Régime particulier      41 783 000
--   7251-3  Régime contractuel      50 324 955   → 410 = 3 075 510 879
--   4663-317 Assurance maladie     983 189 384   → 420 =   983 189 384
-- Le manuel SROT cite 7251-1, 7251-2, 7251-3 et 4663-317, le classeur 2025
-- utilise 4311-1, 4311-2, 7251-3 et 4663-317. Les deux séries sont testées.
-- =====================================================================


-- @@D1 = Découverte : tables de GTR qui portent un numéro de compte (C_IT)
-- But : repérer la table des écritures comptables (fiche de compte, grand livre).
SELECT table_name
FROM   all_tab_columns
WHERE  owner = 'GTR'
AND    column_name = 'C_IT'
ORDER  BY table_name;


-- @@D2 = Découverte : colonnes des tables déjà utilisées par GESPOF
-- (montant et sens débit / crédit éventuels de DOPE, type d'opération d'OPER).
SELECT table_name, column_id, column_name, data_type
FROM   all_tab_columns
WHERE  owner = 'GTR'
AND    table_name IN ('DOPE', 'OPER', 'LREG', 'REGL')
ORDER  BY table_name, column_id;


-- @@D3 = Découverte : tables dont le nom évoque écritures, balance ou mouvements
SELECT table_name
FROM   all_tables
WHERE  owner = 'GTR'
AND   (table_name LIKE '%ECR%' OR table_name LIKE '%BAL%' OR table_name LIKE '%MVT%'
       OR table_name LIKE '%MOUV%' OR table_name LIKE '%LIVR%' OR table_name LIKE '%FICH%'
       OR table_name LIKE '%CPT%' OR table_name LIKE '%SOLD%' OR table_name LIKE '%DEVER%')
ORDER  BY table_name;


-- @@Q1 = Lignes d'opération des 6 comptes en février 2025, SANS jointure aux règlements
-- Nombre de lignes par compte, type de détail (X/S recette, D dépense…) et code opération.
-- Si des lignes existent ici mais disparaissent dans Q2, ce sont des opérations
-- d'ordre sans règlement : il faudra lire leur montant ailleurs (D2).
SELECT dope.c_it        AS compte,
       dope.c_typ_det   AS type_detail,
       dope.c_ope       AS code_operation,
       COUNT(*)         AS nb_lignes
FROM   GTR.DOPE dope
WHERE  dope.c_it IN ('4311-1', '4311-2', '7251-1', '7251-2', '7251-3', '4663-317')
AND    dope.d_cpta >= TO_DATE('01/02/2025','DD/MM/YYYY')
AND    dope.d_cpta <  TO_DATE('28/02/2025','DD/MM/YYYY') + 1
GROUP  BY dope.c_it, dope.c_typ_det, dope.c_ope
ORDER  BY dope.c_it, dope.c_typ_det, dope.c_ope;


-- @@Q2 = Montants des 6 comptes en février 2025, AVEC les règlements (toutes disponibilités)
-- Comparer aux références de l'en-tête. La combinaison type de détail × disponibilité
-- qui redonne le montant du classeur est la bonne.
SELECT dope.c_it        AS compte,
       dope.c_typ_det   AS type_detail,
       regl.c_nop       AS disponibilite,
       COUNT(*)         AS nb_lignes,
       SUM(lreg.m_lig)  AS montant
FROM   GTR.DOPE dope
JOIN   GTR.LREG lreg ON lreg.c_pca = dope.c_pca AND lreg.n_op = dope.n_op
                    AND lreg.n_lig_op = dope.n_lig_op AND lreg.d_cpta = dope.d_cpta
JOIN   GTR.REGL regl ON regl.c_pca = lreg.c_pca AND regl.n_regl = lreg.n_regl
                    AND regl.d_cpta = lreg.d_cpta
WHERE  dope.c_it IN ('4311-1', '4311-2', '7251-1', '7251-2', '7251-3', '4663-317')
AND    dope.d_cpta >= TO_DATE('01/02/2025','DD/MM/YYYY')
AND    dope.d_cpta <  TO_DATE('28/02/2025','DD/MM/YYYY') + 1
GROUP  BY dope.c_it, dope.c_typ_det, regl.c_nop
ORDER  BY dope.c_it, dope.c_typ_det, regl.c_nop;


-- @@Q3 = Même chose sur janvier à novembre 2025, par mois (recettes X/S seulement)
-- À comparer mois par mois à la feuille Imputations Dépenses (lignes 77 à 80).
SELECT dope.c_it                        AS compte,
       EXTRACT(MONTH FROM dope.d_cpta)  AS mois,
       regl.c_nop                       AS disponibilite,
       SUM(lreg.m_lig)                  AS montant
FROM   GTR.DOPE dope
JOIN   GTR.LREG lreg ON lreg.c_pca = dope.c_pca AND lreg.n_op = dope.n_op
                    AND lreg.n_lig_op = dope.n_lig_op AND lreg.d_cpta = dope.d_cpta
JOIN   GTR.REGL regl ON regl.c_pca = lreg.c_pca AND regl.n_regl = lreg.n_regl
                    AND regl.d_cpta = lreg.d_cpta
WHERE  dope.c_it IN ('4311-1', '4311-2', '7251-1', '7251-2', '7251-3', '4663-317')
AND    dope.c_typ_det IN ('X', 'S')
AND    dope.d_cpta >= TO_DATE('01/01/2025','DD/MM/YYYY')
AND    dope.d_cpta <  TO_DATE('30/11/2025','DD/MM/YYYY') + 1
GROUP  BY dope.c_it, EXTRACT(MONTH FROM dope.d_cpta), regl.c_nop
ORDER  BY dope.c_it, 2, regl.c_nop;


-- @@Q4 = Détail des opérations de 4311-1 en février 2025 (ce que montrera le clic)
SELECT dope.c_pca, dope.d_cpta, dope.n_op, dope.n_lig_op, dope.c_typ_det, dope.c_ope,
       dope.c_it, dope.c_nat, dope.c_ref1, dope.c_ref2,
       lreg.n_regl, lreg.m_lig AS montant, regl.c_nop, regl.l_pv AS libelle
FROM   GTR.DOPE dope
LEFT JOIN GTR.LREG lreg ON lreg.c_pca = dope.c_pca AND lreg.n_op = dope.n_op
                       AND lreg.n_lig_op = dope.n_lig_op AND lreg.d_cpta = dope.d_cpta
LEFT JOIN GTR.REGL regl ON regl.c_pca = lreg.c_pca AND regl.n_regl = lreg.n_regl
                       AND regl.d_cpta = lreg.d_cpta
WHERE  dope.c_it = '4311-1'
AND    dope.d_cpta >= TO_DATE('01/02/2025','DD/MM/YYYY')
AND    dope.d_cpta <  TO_DATE('28/02/2025','DD/MM/YYYY') + 1
ORDER  BY dope.d_cpta, dope.n_op, dope.n_lig_op;


-- @@C1 = Comptes voisins mouvementés en 2025 (4311-*, 7251-*, 4663-31*), avec libellé Oracle
-- Sert à vérifier la liste des comptes de retenues (nouveau régime, compte renuméroté).
SELECT x.c_it                                                    AS compte,
       (SELECT MAX(v.l_it) FROM GTR.VBAL v WHERE v.c_it = x.c_it) AS libelle,
       MIN(x.d_cpta) AS premiere, MAX(x.d_cpta) AS derniere, COUNT(*) AS nb_lignes
FROM   GTR.DOPE x
WHERE  x.d_cpta >= TO_DATE('01/01/2025','DD/MM/YYYY')
AND   (x.c_it LIKE '4311-%' OR x.c_it LIKE '7251-%' OR x.c_it LIKE '4663-31%')
GROUP  BY x.c_it
ORDER  BY x.c_it;
