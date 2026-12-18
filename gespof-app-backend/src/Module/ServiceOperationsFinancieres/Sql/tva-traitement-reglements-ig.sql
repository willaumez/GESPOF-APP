-- A VERIFIER PAR WILLIAMS
-- Connexion: Oracle (lecture seule) — Service des Opérations Financières
--
-- Remboursements TVA › Traitement du mois : règlements IG (écran VIDR), dépenses, numéraire et bancaire.
-- D'après Q2 de remboursements-tva-requetes-flechage-2022-01.sql, sans les jointures guichet, caisse
-- et contribuable (GUIC, CAIS, CONT) : CONT en jointure interne perdait les lignes sans contribuable.
--
-- Les règlements sans nature sont lus aussi : l'application les retient si le référentiel le demande,
-- sinon elle les signale.
--
-- Tables: GTR.DOPE, GTR.LREG, GTR.REGL, GTR.OPER
--
-- Données d'entrée :
--   :d_debut, :d_fin  — 1er janvier de l'exercice, date de situation (chaînes DD/MM/YYYY)
--   {{comptes_list}}  — comptes « Règlements IG » du référentiel (liste de variables)
--   {{natures_list}}  — leurs natures ; la table de nature est vérifiée ensuite par l'application
--
-- Clé : c_pca + d_cpta + n_regl + n_lig_r. Montants en FCFA.
SELECT regl.c_pca                                    AS c_pca,
       TO_CHAR(regl.d_cpta, 'YYYY-MM-DD')            AS d_cpta,
       regl.n_regl                                   AS n_regl,
       lreg.n_lig                                    AS n_lig_r,
       oper.n_op                                     AS n_op,
       oper.n_mattir                                 AS n_mattir,
       regl.l_pv                                     AS l_np,
       dope.c_it                                     AS c_it,
       dope.c_typnat                                 AS c_typnat,
       dope.c_nat                                    AS c_nat,
       lreg.m_lig                                    AS m_regl,
       regl.c_nop                                    AS c_nop,
       regl.c_modreg                                 AS c_mdr
FROM   GTR.DOPE dope
JOIN   GTR.LREG lreg ON lreg.c_pca = dope.c_pca AND lreg.n_op = dope.n_op
                     AND lreg.n_lig_op = dope.n_lig_op AND lreg.d_cpta = dope.d_cpta
JOIN   GTR.REGL regl ON regl.c_pca = lreg.c_pca AND regl.n_regl = lreg.n_regl
                     AND regl.d_cpta = lreg.d_cpta
JOIN   GTR.OPER oper ON oper.c_pca = regl.c_pca AND oper.n_op = regl.n_op
                     AND oper.d_cpta = regl.d_cpta
WHERE  dope.c_typ_det = 'D'
AND    dope.c_it IN ({{comptes_list}})
AND    (dope.c_nat IN ({{natures_list}}) OR dope.c_nat IS NULL)
AND    regl.c_nop IN ('N', 'B')
AND    dope.d_cpta >= TO_DATE(:d_debut, 'DD/MM/YYYY')
AND    dope.d_cpta <  TO_DATE(:d_fin, 'DD/MM/YYYY') + 1
ORDER  BY regl.d_cpta, regl.n_regl, lreg.n_lig
