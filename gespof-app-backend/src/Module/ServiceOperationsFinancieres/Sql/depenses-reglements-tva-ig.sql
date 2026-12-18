-- A VERIFIER PAR WILLIAMS
-- Connexion: Oracle (lecture seule) — Service des Opérations Financières
--
-- Imports › Règlements TVA IG (preset ig-tva · VIDR), format F1. D'après Q2 de
-- remboursements-tva-requetes-flechage-2022-01.sql. La chaîne Recettes › TVA a sa propre requête
-- (tva-traitement-reglements-ig.sql).
--
-- Guichet et caisse en jointure externe : ils ne servent qu'à l'affichage. GTR.CONT n'est plus joint :
-- en jointure interne, il perdait les règlements sans contribuable.
--
-- Tables: GTR.DOPE, GTR.LREG, GTR.REGL, GTR.OPER, GTR.GUIC, GTR.CAIS
--
-- Données d'entrée :
--   Nature des opérations     — dépenses (c_typ_det = 'D', figé)
--   Disponibilités            — numéraire et bancaire (c_nop IN ('N', 'B'), figé)
--   Compte, nature            — 4781-31, 81 de la table 52 (figés)
--   :d_debut                  — 1er janvier de l'exercice (chaîne DD/MM/YYYY)
--   :d_fin                    — jour de confection des états financiers (chaîne DD/MM/YYYY)
SELECT regl.c_pca,
       regl.d_cpta,
       regl.n_regl,
       lreg.n_lig                                    AS n_lig_r,
       oper.n_op,
       guic.c_ptra                                   AS c_guic,
       oper.n_mattir,
       regl.l_pv                                     AS l_np,
       dope.n_lig_op,
       dope.c_ope,
       dope.c_it,
       dope.c_nat,
       dope.c_ref1,
       dope.c_ref2,
       dope.m_oper,
       lreg.m_lig                                    AS m_regl,
       regl.c_nop,
       regl.c_modreg                                 AS c_mdr,
       regl.n_cheq,
       cais.c_ptra                                   AS c_cais
FROM   GTR.DOPE dope
JOIN   GTR.LREG lreg ON lreg.c_pca = dope.c_pca AND lreg.n_op = dope.n_op
                     AND lreg.n_lig_op = dope.n_lig_op AND lreg.d_cpta = dope.d_cpta
JOIN   GTR.REGL regl ON regl.c_pca = lreg.c_pca AND regl.n_regl = lreg.n_regl
                     AND regl.d_cpta = lreg.d_cpta
JOIN   GTR.OPER oper ON oper.c_pca = regl.c_pca AND oper.n_op = regl.n_op
                     AND oper.d_cpta = regl.d_cpta
LEFT JOIN GTR.GUIC guic ON guic.c_pca = oper.c_pca AND guic.n_sess = oper.n_sess
                     AND guic.d_cpta = oper.d_cpta
LEFT JOIN GTR.CAIS cais ON cais.c_pca = regl.c_pca AND cais.n_sess = regl.n_sess
                     AND cais.d_cpta = regl.d_cpta
WHERE  dope.c_typ_det = 'D'
AND    dope.c_it      = '4781-31'
AND    dope.c_nat     = 81
AND    NVL(dope.c_typnat, 52) = 52
AND    regl.c_nop IN ('N', 'B')
AND    dope.d_cpta >= TO_DATE(:d_debut, 'DD/MM/YYYY')
AND    dope.d_cpta <  TO_DATE(:d_fin, 'DD/MM/YYYY') + 1
ORDER  BY regl.d_cpta, regl.n_regl, lreg.n_lig;
