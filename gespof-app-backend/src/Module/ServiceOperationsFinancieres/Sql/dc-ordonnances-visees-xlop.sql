-- A VERIFIER PAR WILLIAMS
-- Connexion : Oracle (lecture seule) — Service des Opérations Financières
--
-- F3 · Ordonnances visées de l'exercice (preset dc-xlop)
-- Écran source : XLOP.fmb (application DC / MENG)
--   Suivi Règlements › Statistiques Règlements › Export EXCEL des Ordonnances Visées
--
-- Traduction de CR_TABLE_TEMP (tables RAP_TMP puis RAP) et de EXPORT_EXCEL
-- (… FROM RAP ORDER BY D_ECHE, D_EMIS, N_ORDO, N_LIG).
-- Réglages reproduits (manuel SOF, 2.1.2) : émission du 01/01 à la date de
-- situation ; Ex = exercice ; Origine « ORDONNANCES VISÉES » (c_orig = DPRR,
-- donc la seule source R, sans les ordonnances en cours de traitement DD) ;
-- Disponibilité « Toutes » ; imputation vide ; Catégorie et Type « Tous ».
--
-- Règles vérifiées sur ORDOS.xlsx 2025 (15 790 lignes, toutes ORIG = R) :
--   M_RAP = M_NET − M_REGL (100 %) ; DEL ⇔ MDR = 900 (6 781 lignes, 100 %).
--
-- Calculs de l'écran :
--   M_BRUT  : montant brut de la ligne DORD (voir écart 2) ;
--   M_NET   : RATT.M_NET (montant net de l'ordonnance, répété sur chaque ligne) ;
--   M_REGL  : somme des règlements PAYÉS de l'ordonnance (REGT, c_orig B,
--             D_REGL renseignée), SANS limite de date (voir point 1) ;
--   M_RAP   : M_NET − M_REGL ;
--   C_CATEG : DORD.C_CATEG s'il est renseigné ; sinon DEL si MDR = 900 ; sinon
--             AGC / TPG / ENT avec les mêmes règles que XRAV ;
--   TYPE    : FCT / INV selon P_TIT.C_I_F. En 2025 toutes les lignes sont FCT,
--             titre 5 compris : pour investissement / fonctionnement, se fier au
--             titre (TIT = 5), pas à cette colonne.
--
-- Points à vérifier :
--   1. M_REGL compte aussi les règlements postérieurs à la date de situation,
--      comme l'écran. Pour un RAP à date, ajouter dans la sous-requête :
--      AND r.d_regl <= TO_DATE(:d_fin, 'DD/MM/YYYY').
--   2. M_BRUT : l'écran relit DORD par ordonnance seule (ORA-01427 si plusieurs
--      lignes) ; ici la ligne est aussi filtrée par N_LIG (identique en 2025 :
--      une ligne par ordonnance).
--   3. Exercice d'imputation passé dans :ex (contrat du fichier existant).
--   4. Schéma DMC supposé pour toutes les tables (voir XRGV).
--
-- Données d'entrée :
--   :d_debut — 1er janvier de l'exercice (chaîne DD/MM/YYYY)
--   :d_fin   — date de situation (chaîne DD/MM/YYYY)
--   :ex      — exercice d'imputation (année, ex. 2026)
-- Montants en FCFA.

WITH lignes AS (
    SELECT dord.aagest, ratt.n_emis AS n_ordo, dord.n_lig, ratt.d_emis,
           dord.c_min, dord.c_mis, dord.c_prog, dord.c_act, dord.c_titr, dord.c_bop, dord.c_uo,
           dord.c_pcb AS c_pcbu, dord.c_nat,
           p_nat.l_nat AS l_natu, SUBSTR(p_pcb.l_pcb, 1, 30) AS l_pc,
           p_min.l_min, p_mis.l_mis, p_pro.l_prog, p_tit.l_tit AS l_titr, p_uop.l_uo,
           ratt.c_mdr,
           CASE WHEN ratt.n_benc IS NULL THEN ratt.n_mattir END AS n_mattir,
           ratt.n_benc,
           dord.m_brut, ratt.m_net,
           ratt.d_visa, dord.l_obj AS objet, ratt.c_blocag, ratt.l_blocag, ratt.d_eche,
           dord.c_categ, p_tit.c_i_f AS type_cif, 'R' AS orig
    FROM   DMC.RATT ratt
    JOIN   DMC.DORD dord   ON dord.c_orig = ratt.c_orig AND dord.n_emis = ratt.n_emis
    JOIN   DMC.P_PCB p_pcb ON p_pcb.c_pcb = dord.c_pcb
    LEFT JOIN DMC.P_NAT p_nat ON p_nat.aagest = dord.aagest AND p_nat.c_nat = dord.c_nat
    LEFT JOIN DMC.P_MIN p_min ON p_min.aagest = dord.aagest AND p_min.c_min = dord.c_min
    LEFT JOIN DMC.P_MIS p_mis ON p_mis.aagest = dord.aagest AND p_mis.c_min = dord.c_min
                             AND p_mis.c_mis = dord.c_mis
    LEFT JOIN DMC.P_PRO p_pro ON p_pro.aagest = dord.aagest AND p_pro.c_min = dord.c_min
                             AND p_pro.c_mis = dord.c_mis AND p_pro.c_prog = dord.c_prog
    LEFT JOIN DMC.P_TIT p_tit ON p_tit.aagest = dord.aagest AND p_tit.c_tit = dord.c_titr
    LEFT JOIN DMC.P_UOP p_uop ON p_uop.aagest = dord.aagest AND p_uop.c_min = dord.c_min
                             AND p_uop.c_mis = dord.c_mis AND p_uop.c_prog = dord.c_prog
                             AND p_uop.c_bop = dord.c_bop AND p_uop.c_uo = dord.c_uo
    WHERE  ratt.d_emis >= TO_DATE(:d_debut, 'DD/MM/YYYY')
    AND    ratt.d_emis <= TO_DATE(:d_fin,   'DD/MM/YYYY')
    AND    dord.aagest = TO_NUMBER(:ex)
),
regroupe AS (
    SELECT aagest, n_ordo, n_lig, d_emis, c_min, c_mis, c_prog, c_act, c_titr, c_bop, c_uo,
           c_pcbu, c_nat, l_natu, l_pc, l_min, l_mis, l_prog, l_titr, l_uo, c_mdr,
           MIN(n_mattir) AS n_mattir, n_benc,
           SUM(m_brut) AS m_brut, SUM(m_net) AS m_net,
           d_visa, objet, c_blocag, l_blocag, d_eche, c_categ, type_cif, MIN(orig) AS orig
    FROM   lignes
    GROUP  BY aagest, n_ordo, n_lig, d_emis, c_min, c_mis, c_prog, c_act, c_titr, c_bop, c_uo,
           c_pcbu, c_nat, l_natu, l_pc, l_min, l_mis, l_prog, l_titr, l_uo, c_mdr,
           n_benc, d_visa, objet, c_blocag, l_blocag, d_eche, c_categ, type_cif
),
avec_regl AS (
    SELECT g.*,
           (SELECT NVL(SUM(r.m_regl), 0)
            FROM   DMC.REGT r
            WHERE  r.c_orig = 'B'
            AND    r.n_emis = g.n_ordo
            AND    r.d_regl IS NOT NULL)                         AS m_regl
    FROM   regroupe g
)
SELECT a.d_eche                                                  AS echeance,
       CASE a.type_cif WHEN 'F' THEN 'FCT' WHEN 'I' THEN 'INV' ELSE a.type_cif END AS type,
       a.aagest                                                  AS ex,
       a.n_ordo                                                  AS ordonnance,
       a.n_lig                                                   AS n_lig,
       a.d_emis                                                  AS d_emis,
       a.c_min                                                   AS min,
       a.l_min                                                   AS ministere,
       a.c_mis                                                   AS mis,
       a.l_mis                                                   AS mission,
       a.c_prog                                                  AS prog,
       a.l_prog                                                  AS programme,
       a.c_act                                                   AS act,
       a.c_titr                                                  AS tit,
       a.l_titr                                                  AS titre,
       a.c_bop                                                   AS bop,
       a.c_uo                                                    AS uo,
       a.l_uo                                                    AS lib_uo,
       a.c_pcbu                                                  AS pc,
       a.l_pc                                                    AS lib_pc,
       a.c_nat                                                   AS nat,
       a.l_natu                                                  AS nature,
       a.c_mdr                                                   AS mdr,
       a.n_mattir                                                AS matric,
       CASE
           WHEN a.n_benc IS NOT NULL
               THEN (SELECT b.l_nm1tir FROM DMC.BENC b WHERE b.n_benc = a.n_benc)
           WHEN a.n_mattir IS NOT NULL
               THEN (SELECT b.l_nm1tir FROM DMC.BENE b WHERE b.n_mattir = a.n_mattir)
       END                                                       AS nom,
       (SELECT NVL(d.m_brut, 0)
        FROM   DMC.DORD d
        WHERE  d.c_orig = 'B' AND d.n_emis = a.n_ordo AND d.n_lig = a.n_lig) AS m_brut,
       a.m_net                                                   AS m_net,
       a.m_regl                                                  AS m_regl,
       a.m_net - a.m_regl                                        AS m_rap,
       a.d_visa                                                  AS d_visa,
       a.objet                                                   AS objet,
       a.c_blocag                                                AS c_blocag,
       a.l_blocag                                                AS l_blocag,
       CASE
           WHEN a.c_categ IS NOT NULL                                             THEN a.c_categ
           WHEN a.c_mdr = 900                                                     THEN 'DEL'
           WHEN a.c_pcbu <> 0 AND a.c_pcbu < :agc_plafond AND a.c_pcbu NOT IN (:hors_agc_1, :hors_agc_2)
            AND a.c_mdr NOT IN (:mdr_hors_1, :mdr_hors_2)                                         THEN 'AGC'
           WHEN (a.c_pcbu >= :agc_plafond OR a.c_pcbu IN (:hors_agc_1, :hors_agc_2))
             OR (a.c_pcbu = 0 AND a.c_mdr < :mdr_tpg_plafond
                 AND (a.n_mattir IS NULL OR a.n_mattir IN (:mat_gen_1, :mat_gen_2, :mat_gen_3)))
             OR (a.c_pcbu = 0 AND a.c_mdr = :mdr_tpg)                                  THEN 'TPG'
           WHEN a.c_pcbu = 0 AND a.c_mdr < :mdr_ent_plafond AND a.n_mattir IS NOT NULL
            AND a.n_mattir NOT IN (:mat_gen_1, :mat_gen_2, :mat_gen_3)
            AND LPAD(TO_CHAR(a.n_mattir), 6, '0') NOT LIKE TO_CHAR(:mat_prefixe_hors_ent) || '%'                 THEN 'ENT'
       END                                                       AS c_categ,
       a.orig                                                    AS orig
FROM   avec_regl a
ORDER  BY a.d_eche, a.d_emis, a.n_ordo, a.n_lig;
