-- A VERIFIER PAR WILLIAMS
-- Connexion: Oracle (lecture seule) — Service des Opérations Financières
--
-- Correspondants › Traitement du mois : montants par compte et par sens, pour un mois.
-- Requête Q2 de correspondants-requetes-flechage-2025-01.sql. Hypothèses à confirmer par la DSI :
--   H1. recettes = c_typ_det X ou S, dépenses = D ;
--   H2. disponibilités numéraire et bancaire (c_nop N, B) ;
--   H3. mois = mois de d_cpta, montant = lreg.m_lig.
--
-- Tables: GTR.DOPE, GTR.LREG, GTR.REGL
--
-- Données d'entrée :
--   :d_debut, :d_fin — bornes incluses (DD/MM/YYYY), dans un même mois
--   {{comptes}}      — comptes et racines du référentiel « Correspondants » (variables)
--
-- Hint : partir des comptes demandés (IDX_DOPE_CIT_DCPTA). Environ 4 min pour un mois jamais lu.
SELECT /*+ LEADING(dope lreg regl) USE_NL(lreg) USE_NL(regl) */
       dope.c_it                                                    AS compte,
       CASE WHEN dope.c_typ_det = 'D' THEN 'DEPENSE' ELSE 'RECETTE' END AS sens,
       COUNT(*)                                                     AS nb_lignes,
       SUM(lreg.m_lig)                                              AS montant
FROM   GTR.DOPE dope
JOIN   GTR.LREG lreg ON lreg.c_pca = dope.c_pca AND lreg.n_op = dope.n_op
                    AND lreg.n_lig_op = dope.n_lig_op AND lreg.d_cpta = dope.d_cpta
JOIN   GTR.REGL regl ON regl.c_pca = lreg.c_pca AND regl.n_regl = lreg.n_regl
                    AND regl.d_cpta = lreg.d_cpta
WHERE  dope.c_typ_det IN ('X', 'S', 'D')
AND    regl.c_nop IN ('N', 'B')
AND    dope.d_cpta >= TO_DATE(:d_debut, 'DD/MM/YYYY')
AND    dope.d_cpta <  TO_DATE(:d_fin, 'DD/MM/YYYY') + 1
AND    ({{comptes}})
GROUP  BY dope.c_it, CASE WHEN dope.c_typ_det = 'D' THEN 'DEPENSE' ELSE 'RECETTE' END
