-- A VERIFIER PAR WILLIAMS
-- Connexion : Oracle (lecture seule) — Service des Opérations Financières
--
-- F2 · Règlements sur ordonnances en mode BOP (preset dc-xrgv)
-- Écran source : XRGV.fmb (application DC / MENG)
--   Suivi Règlements › Statistiques Règlements
--   › Export EXCEL des Règlements sur Ordos en mode BOP
--
-- Traduction de la procédure CR_TABLE_TEMP (table de travail REGL_WK) puis
-- EXPORT_EXCEL (SELECT … FROM REGL_WK ORDER BY D_REGL, N_ORDO, N_REGL),
-- en une seule requête sans table de travail.
-- Réglages de l'écran reproduits (ceux du manuel SOF) :
--   Disponibilité « Toutes », Code banque vide, Mode de règlement vide,
--   imputation vide, Catégorie / Type de dépense / Origine « Tous »,
--   Matricule et n° BV vides, Compte bancaire « TOUS ».
--
-- Règles de l'écran, vérifiées sur REGL.xlsx 2025 (81 923 lignes, 100 %) :
--   TYPE    (TYP_EX) : ANT si AAGEST < année(D_REGL), EX si égal ;
--   TYPE_1  (TYPE)   : INV si titre 5, FCT sinon ;
--   CATEG            : AGC si PC ≠ 0, PC < 5000, PC ∉ (450, 600) et MDR ∉ (900, 650),
--                      sinon TPG si MDR ≥ 700, sinon REG ;
--   M_NET            : M_REGL − M_PREC_TVA.
--
-- Points à vérifier :
--   1. Schéma : l'écran n'en préfixe aucun. DMC est repris des requêtes XRGM / XRAM
--      déjà validées (REGT, RATT, MDRG, BENE, BENC). DORD et les tables P_* (P_MIN,
--      P_MIS, P_PRO, P_NAT, P_PCB, P_BOP, P_UOP) sont supposées dans DMC aussi.
--   2. Une ordonnance à plusieurs lignes DORD répète le règlement (montant entier)
--      sur chaque ligne, comme l'écran. Les lignes strictement identiques sont les
--      « doublons » retirés à l'import (19 lignes en 2025).
--
-- Données d'entrée :
--   :d_debut — 1er janvier de l'exercice (chaîne DD/MM/YYYY)
--   :d_fin   — date de situation (chaîne DD/MM/YYYY)
-- Montants en FCFA.

SELECT CASE
           WHEN dord.aagest < EXTRACT(YEAR FROM regt.d_regl) THEN 'ANT'
           WHEN dord.aagest = EXTRACT(YEAR FROM regt.d_regl) THEN 'EX'
       END                                                       AS type,
       CASE
           WHEN dord.c_titr = 5  THEN 'INV'
           WHEN dord.c_titr <> 5 THEN 'FCT'
       END                                                       AS type_1,
       CASE
           WHEN dord.c_pcb <> 0
            AND dord.c_pcb < :agc_plafond
            AND dord.c_pcb NOT IN (:hors_agc_1, :hors_agc_2)
            AND regt.c_mdr NOT IN (:mdr_hors_1, :mdr_hors_2)                     THEN 'AGC'
           WHEN regt.c_mdr >= :xrgv_mdr_tpg_min                                THEN 'TPG'
           ELSE 'REG'
       END                                                       AS categ,
       dord.aagest                                               AS ex,
       regt.d_regl                                               AS dat_regl,
       dord.n_emis                                               AS ordonnance,
       regt.n_regl                                               AS n_regl,
       ratt.d_emis                                               AS d_emis,
       dord.c_min                                                AS min,
       p_min.l_min                                               AS l_min,
       dord.c_mis                                                AS mission,
       p_mis.l_mis                                               AS l_mis,
       dord.c_prog                                               AS prog,
       dord.c_act                                                AS action,
       dord.c_titr                                               AS titre,
       dord.c_bop                                                AS bop,
       p_bop.l_bop                                               AS l_bop,
       dord.c_uo                                                 AS uo,
       p_uop.l_uo                                                AS l_uo,
       dord.c_pcb                                                AS pc,
       p_pcb.l_pcb                                               AS lib_pc,
       p_pro.l_prog                                              AS l_prog,
       dord.c_nat                                                AS nat,
       p_nat.l_nat                                               AS nature,
       mdrg.c_banque                                             AS banque,
       regt.c_mdr                                                AS mdr,
       regt.n_cptb                                               AS compte_banc,
       CASE WHEN regt.n_benc IS NULL THEN regt.n_mattir END      AS matric,
       CASE
           WHEN regt.n_benc IS NOT NULL
               THEN (SELECT b.l_nm1tir FROM DMC.BENC b WHERE b.n_benc = regt.n_benc)
           WHEN regt.n_mattir IS NOT NULL
               THEN (SELECT b.l_nm1tir FROM DMC.BENE b WHERE b.n_mattir = regt.n_mattir)
       END                                                       AS nom,
       regt.m_regl                                               AS m_regl,
       regt.m_regl - NVL(regt.m_prec_tva, 0)                     AS m_net,
       NVL(regt.m_prec_tva, 0)                                   AS m_prec_tva,
       regt.n_mandat_tva                                         AS n_mandat_tva,
       ratt.l_ref1                                               AS objet,
       regt.n_bv                                                 AS num_bv,
       regt.n_cbanq                                              AS n_cbanq,
       ratt.d_eche                                               AS d_eche
FROM   DMC.REGT regt
JOIN   DMC.RATT ratt  ON  ratt.c_orig = regt.c_orig
                      AND ratt.n_emis = regt.n_emis
JOIN   DMC.DORD dord  ON  dord.c_orig = ratt.c_orig
                      AND dord.n_emis = ratt.n_emis
JOIN   DMC.P_PCB p_pcb ON p_pcb.c_pcb = dord.c_pcb
LEFT JOIN DMC.MDRG mdrg  ON mdrg.c_mdr = regt.c_mdr
LEFT JOIN DMC.P_MIN p_min ON p_min.aagest = dord.aagest
                         AND p_min.c_min  = dord.c_min
LEFT JOIN DMC.P_MIS p_mis ON p_mis.aagest = dord.aagest
                         AND p_mis.c_min  = dord.c_min
                         AND p_mis.c_mis  = dord.c_mis
LEFT JOIN DMC.P_NAT p_nat ON p_nat.aagest = dord.aagest
                         AND p_nat.c_nat  = dord.c_nat
LEFT JOIN DMC.P_PRO p_pro ON p_pro.aagest = dord.aagest
                         AND p_pro.c_min  = dord.c_min
                         AND p_pro.c_mis  = dord.c_mis
                         AND p_pro.c_prog = dord.c_prog
LEFT JOIN DMC.P_BOP p_bop ON p_bop.aagest = dord.aagest
                         AND p_bop.c_min  = dord.c_min
                         AND p_bop.c_mis  = dord.c_mis
                         AND p_bop.c_prog = dord.c_prog
                         AND p_bop.c_bop  = dord.c_bop
LEFT JOIN DMC.P_UOP p_uop ON p_uop.aagest = dord.aagest
                         AND p_uop.c_min  = dord.c_min
                         AND p_uop.c_mis  = dord.c_mis
                         AND p_uop.c_prog = dord.c_prog
                         AND p_uop.c_bop  = dord.c_bop
                         AND p_uop.c_uo   = dord.c_uo
WHERE  regt.m_regl > 0
AND    regt.c_orig = 'B'
AND    regt.d_regl >= TO_DATE(:d_debut, 'DD/MM/YYYY')
AND    regt.d_regl <= TO_DATE(:d_fin,   'DD/MM/YYYY')
ORDER  BY regt.d_regl, dord.n_emis, regt.n_regl;
