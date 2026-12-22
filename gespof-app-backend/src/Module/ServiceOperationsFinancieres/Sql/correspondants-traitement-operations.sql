-- A VERIFIER PAR WILLIAMS
-- Connexion: Oracle (lecture seule) — Service des Opérations Financières
--
-- Correspondants › détail d'un compte pour un mois et un sens (clic sur un montant). Requête Q3 de
-- correspondants-requetes-flechage-2025-01.sql, mêmes hypothèses que correspondants-traitement-montants.sql.
--
-- Tables: GTR.DOPE, GTR.LREG, GTR.REGL, GTR.OPER
--
-- Données d'entrée :
--   :compte          — compte exact (c_it)
--   :d_debut, :d_fin — bornes incluses (DD/MM/YYYY)
--   :depense         — 1 pour les dépenses, 0 pour les recettes
SELECT /*+ LEADING(dope lreg regl oper) USE_NL(lreg) USE_NL(regl) USE_NL(oper) */
       regl.c_pca                          AS poste,
       TO_CHAR(regl.d_cpta, 'YYYY-MM-DD')  AS date_comptable,
       regl.n_regl                         AS numero_reglement,
       lreg.n_lig                          AS ligne,
       oper.n_mattir                       AS matricule,
       regl.l_pv                           AS libelle,
       dope.c_nat                          AS nature,
       lreg.m_lig                          AS montant,
       regl.c_nop                          AS disponibilite,
       regl.c_modreg                       AS mode_reglement
FROM   GTR.DOPE dope
JOIN   GTR.LREG lreg ON lreg.c_pca = dope.c_pca AND lreg.n_op = dope.n_op
                    AND lreg.n_lig_op = dope.n_lig_op AND lreg.d_cpta = dope.d_cpta
JOIN   GTR.REGL regl ON regl.c_pca = lreg.c_pca AND regl.n_regl = lreg.n_regl
                    AND regl.d_cpta = lreg.d_cpta
JOIN   GTR.OPER oper ON oper.c_pca = regl.c_pca AND oper.n_op = regl.n_op
                    AND oper.d_cpta = regl.d_cpta
WHERE  dope.c_it = :compte
AND    dope.c_typ_det IN ('X', 'S', 'D')
AND    CASE WHEN dope.c_typ_det = 'D' THEN 1 ELSE 0 END = :depense
AND    regl.c_nop IN ('N', 'B')
AND    dope.d_cpta >= TO_DATE(:d_debut, 'DD/MM/YYYY')
AND    dope.d_cpta <  TO_DATE(:d_fin, 'DD/MM/YYYY') + 1
ORDER  BY regl.d_cpta, regl.c_pca, regl.n_regl, lreg.n_lig
