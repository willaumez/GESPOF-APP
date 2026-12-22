-- Connexion: Oracle (lecture seule) — Service des Opérations Financières
--
-- Recettes fiscales › Traitement du mois : opérations des comptes du référentiel « Recettes fiscales ».
-- Même périmètre que recettes-fiscales-1812-4781-4783-vidr.sql, réduit aux colonnes de la chaîne :
-- sans les jointures guichet, caisse et contribuable (GUIC, CAIS, CONT), qui doublaient la durée.
--
-- Tables: GTR.DOPE, GTR.LREG, GTR.REGL, GTR.OPER
--
-- Données d'entrée :
--   :d_debut, :d_fin  — période (chaînes DD/MM/YYYY)
--   {{comptes_list}}  — comptes actifs du référentiel (liste de variables)
--   {{comptes_ordre}} — ceux pris quelle que soit la disponibilité (précomptes TVA du Trésor)
--
-- Types : recettes (X, S). Disponibilités : N, B (toutes pour {{comptes_ordre}}). Montants en FCFA.
SELECT regl.c_pca      AS c_pca,
       regl.d_cpta     AS d_cpta,
       regl.n_regl     AS n_regl,
       lreg.n_lig      AS n_lig_r,
       oper.n_mattir   AS n_mattir,
       regl.l_pv       AS l_np,
       dope.c_it       AS c_it,
       dope.c_typnat   AS c_typnat,
       dope.c_nat      AS c_nat,
       lreg.m_lig      AS m_regl,
       regl.c_nop      AS c_nop,
       regl.c_modreg   AS c_mdr
FROM   GTR.DOPE dope
JOIN   GTR.LREG lreg ON lreg.c_pca = dope.c_pca AND lreg.n_op = dope.n_op
                     AND lreg.n_lig_op = dope.n_lig_op AND lreg.d_cpta = dope.d_cpta
JOIN   GTR.REGL regl ON regl.c_pca = lreg.c_pca AND regl.n_regl = lreg.n_regl
                     AND regl.d_cpta = lreg.d_cpta
JOIN   GTR.OPER oper ON oper.c_pca = regl.c_pca AND oper.n_op = regl.n_op
                     AND oper.d_cpta = regl.d_cpta
WHERE  dope.c_typ_det IN ('X', 'S')
AND    dope.c_it IN ({{comptes_list}})
AND    dope.d_cpta BETWEEN TO_DATE(:d_debut, 'DD/MM/YYYY') AND TO_DATE(:d_fin, 'DD/MM/YYYY')
AND    (regl.c_nop IN ('N', 'B') OR dope.c_it IN ({{comptes_ordre}}));
