-- A VERIFIER PAR WILLIAMS
-- Connexion : Oracle (lecture seule) — Service des Opérations Financières
--
-- F14 · Restes à payer sur ordonnances en mode BOP (preset dc-xrav)
-- Écran source : XRAV.fmb (application DC / MENG)
--   Suivi Règlements › Statistiques Règlements
--   › Export EXCEL des RAP sur Ordos en Mode BOP
--
-- Traduction de CR_TABLE_TEMP (tables de travail RAP_TMP puis RAP) et de
-- EXPORT_EXCEL (… FROM RAP ORDER BY D_ECHE, D_EMIS, N_ORDO, N_LIG).
-- Réglages reproduits (manuel SOF p. 5) : émission du 01/01/2014 à la date de
-- situation ; Disponibilité « Toutes » ; imputation vide ; Catégorie, Type de
-- dépense et Origine « Tous les règlements » (c_orig = TOUT).
--
-- Trois sources, comme l'écran (colonne ORIG) :
--   R — ordonnances visées non soldées : RATT.M_REST > 0, réparti sur les lignes
--       DORD au prorata DORD.M_BRUT / RATT.M_BRUT ;
--   T — règlements B émis mais non payés (REGT.D_REGL vide), même prorata ;
--   O — ordonnances « en cours de traitement DD » (DMC.ORDO_VECTIS_DD).
-- Les lignes R et T d'une même ligne d'ordonnance sont additionnées (regroupement
-- de l'écran ; ORIG = la plus petite lettre, MATRIC = le plus petit matricule).
--
-- Écarts volontaires avec l'écran :
--   1. Source O : l'écran remplit la table DMC.ORDO_VECTIS_DD en appelant la
--      procédure DMC.CR_ORDO_DD juste avant. Une requête ne peut pas l'appeler :
--      elle lit la vue DMC.V_ORDO_VECTIS_DD (citée en commentaire dans l'écran
--      comme source de cette table). À vérifier : même contenu que la table.
--   2. M_BRUT (source R / T) : l'écran fait
--      (SELECT M_BRUT FROM DORD WHERE C_ORIG = 'B' AND N_EMIS = n_ordo), qui échoue
--      (ORA-01427) si l'ordonnance a plusieurs lignes. Ici la ligne est aussi filtrée
--      par N_LIG. Même résultat pour les ordonnances à une seule ligne (cas 2025).
--   3. NULLIF sur RATT.M_BRUT évite une division par zéro (l'écran planterait).
--
-- Catégorie (C_CATEG), dans cet ordre :
--   AGC : PC ≠ 0, PC < 5000, PC ∉ (450, 600), MDR ∉ (900, 650) ;
--   TPG : PC ≥ 5000 ou PC ∈ (450, 600), ou PC = 0 et MDR < 850 et matricule vide
--         ou ∈ (99999, 99740, 99710), ou PC = 0 et MDR = 800 ;
--   ENT : PC = 0, MDR < 800, matricule renseigné, ∉ (99999, 99740, 99710),
--         et ne commençant pas par 900 (sur 6 chiffres) ;
--   sinon vide (l'écran n'a pas de catégorie DEL, contrairement à XLOP).
-- TYPE : FCT / INV selon P_TIT.C_I_F (F / I), et non selon le titre 5.
--
-- Schéma : DMC supposé pour toutes les tables (voir XRGV).
--
-- Données d'entrée :
--   :d_debut — début d'émission, 01/01/2014 (chaîne DD/MM/YYYY)
--   :d_fin   — date de situation (chaîne DD/MM/YYYY)
-- Montants en FCFA.

WITH lignes AS (
    -- R : ordonnances visées non soldées
    SELECT dord.aagest, ratt.n_emis AS n_ordo, dord.n_lig, ratt.d_emis,
           dord.c_min, dord.c_mis, dord.c_prog, dord.c_act, dord.c_titr, dord.c_bop, dord.c_uo,
           dord.c_pcb AS c_pcbu, dord.c_nat,
           p_nat.l_nat AS l_natu, SUBSTR(p_pcb.l_pcb, 1, 30) AS l_pc,
           p_min.l_min, p_mis.l_mis, p_pro.l_prog, p_tit.l_tit AS l_titr, p_uop.l_uo,
           ratt.c_mdr,
           CASE WHEN ratt.n_benc IS NULL THEN ratt.n_mattir END AS n_mattir,
           ratt.n_benc,
           ratt.m_rest * (dord.m_brut / NULLIF(ratt.m_brut, 0)) AS rap,
           ratt.d_visa, dord.l_obj AS objet, ratt.c_blocag, ratt.l_blocag, ratt.d_eche,
           p_tit.c_i_f AS type_cif, 'R' AS orig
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
    WHERE  ratt.m_rest > 0
    AND    ratt.d_emis >= TO_DATE(:d_debut, 'DD/MM/YYYY')
    AND    ratt.d_emis <= TO_DATE(:d_fin,   'DD/MM/YYYY')

    UNION ALL

    -- T : règlements émis, non encore payés
    SELECT dord.aagest, ratt.n_emis, dord.n_lig, ratt.d_emis,
           dord.c_min, dord.c_mis, dord.c_prog, dord.c_act, dord.c_titr, dord.c_bop, dord.c_uo,
           dord.c_pcb, dord.c_nat,
           p_nat.l_nat, SUBSTR(p_pcb.l_pcb, 1, 30),
           p_min.l_min, p_mis.l_mis, p_pro.l_prog, p_tit.l_tit, p_uop.l_uo,
           ratt.c_mdr,
           CASE WHEN regt.n_benc IS NULL THEN regt.n_mattir END,
           regt.n_benc,
           regt.m_regl * (dord.m_brut / NULLIF(ratt.m_brut, 0)),
           ratt.d_visa, dord.l_obj, ratt.c_blocag, ratt.l_blocag, ratt.d_eche,
           p_tit.c_i_f, 'T'
    FROM   DMC.REGT regt
    JOIN   DMC.RATT ratt   ON ratt.c_orig = regt.c_orig AND ratt.n_emis = regt.n_emis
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
    WHERE  regt.c_orig = 'B'
    AND    regt.m_regl > 0
    AND    regt.d_regl IS NULL
    AND    ratt.d_emis >= TO_DATE(:d_debut, 'DD/MM/YYYY')
    AND    ratt.d_emis <= TO_DATE(:d_fin,   'DD/MM/YYYY')

    UNION ALL

    -- O : ordonnances en cours de traitement DD
    SELECT ord.d_ex, ord.n_emis, 1, ord.d_emis,
           ord.c_min, ord.c_mis, ord.c_prog, ord.c_act, ord.c_titre, ord.c_bop, ord.c_uo,
           ord.c_pc, ord.c_nat,
           NVL(p_nat.l_nat, 'Inconnue'), NVL(SUBSTR(p_pcb.l_pcb, 1, 30), 'Inconnu'),
           p_min.l_min, p_mis.l_mis, p_pro.l_prog, p_tit.l_tit, p_uop.l_uo,
           NVL(ord.c_mdr, 101),
           ord.n_mattir,
           NULL,
           ord.m_brut,
           NULL, SUBSTR(ord.l_obj, 1, 128), NULL, NULL, ord.d_eche,
           p_tit.c_i_f, 'O'
    FROM   DMC.V_ORDO_VECTIS_DD ord
    JOIN   DMC.P_PCB p_pcb ON p_pcb.c_pcb = ord.c_pc
    LEFT JOIN DMC.P_NAT p_nat ON p_nat.aagest = ord.d_ex AND p_nat.c_nat = ord.c_nat
    LEFT JOIN DMC.P_MIN p_min ON p_min.aagest = ord.d_ex AND p_min.c_min = ord.c_min
    LEFT JOIN DMC.P_MIS p_mis ON p_mis.aagest = ord.d_ex AND p_mis.c_min = ord.c_min
                             AND p_mis.c_mis = ord.c_mis
    LEFT JOIN DMC.P_PRO p_pro ON p_pro.aagest = ord.d_ex AND p_pro.c_min = ord.c_min
                             AND p_pro.c_mis = ord.c_mis AND p_pro.c_prog = ord.c_prog
    LEFT JOIN DMC.P_TIT p_tit ON p_tit.aagest = ord.d_ex AND p_tit.c_tit = ord.c_titre
    LEFT JOIN DMC.P_UOP p_uop ON p_uop.aagest = ord.d_ex AND p_uop.c_min = ord.c_min
                             AND p_uop.c_mis = ord.c_mis AND p_uop.c_prog = ord.c_prog
                             AND p_uop.c_bop = ord.c_bop AND p_uop.c_uo = ord.c_uo
    WHERE  ord.d_emis >= TO_DATE(:d_debut, 'DD/MM/YYYY')
    AND    ord.d_emis <= TO_DATE(:d_fin,   'DD/MM/YYYY')
),
regroupe AS (
    SELECT aagest, n_ordo, n_lig, d_emis, c_min, c_mis, c_prog, c_act, c_titr, c_bop, c_uo,
           c_pcbu, c_nat, l_natu, l_pc, l_min, l_mis, l_prog, l_titr, l_uo, c_mdr,
           MIN(n_mattir) AS n_mattir, n_benc, SUM(rap) AS rap,
           d_visa, objet, c_blocag, l_blocag, d_eche, type_cif, MIN(orig) AS orig
    FROM   lignes
    GROUP  BY aagest, n_ordo, n_lig, d_emis, c_min, c_mis, c_prog, c_act, c_titr, c_bop, c_uo,
           c_pcbu, c_nat, l_natu, l_pc, l_min, l_mis, l_prog, l_titr, l_uo, c_mdr,
           n_benc, d_visa, objet, c_blocag, l_blocag, d_eche, type_cif
)
SELECT g.d_eche                                                  AS echeance,
       CASE g.type_cif WHEN 'F' THEN 'FCT' WHEN 'I' THEN 'INV' ELSE g.type_cif END AS type,
       g.aagest                                                  AS ex,
       g.n_ordo                                                  AS ordonnance,
       g.n_lig                                                   AS n_lig,
       g.d_emis                                                  AS d_emis,
       g.c_min                                                   AS min,
       g.l_min                                                   AS ministere,
       g.c_mis                                                   AS mis,
       g.l_mis                                                   AS mission,
       g.c_prog                                                  AS prog,
       g.l_prog                                                  AS programme,
       g.c_act                                                   AS act,
       g.c_titr                                                  AS tit,
       g.l_titr                                                  AS titre,
       g.c_bop                                                   AS bop,
       g.c_uo                                                    AS uo,
       g.l_uo                                                    AS lib_uo,
       g.c_pcbu                                                  AS pc,
       g.l_pc                                                    AS lib_pc,
       g.c_nat                                                   AS nat,
       g.l_natu                                                  AS nature,
       g.c_mdr                                                   AS mdr,
       g.n_mattir                                                AS matric,
       CASE
           WHEN g.n_benc IS NOT NULL
               THEN (SELECT b.l_nm1tir FROM DMC.BENC b WHERE b.n_benc = g.n_benc)
           WHEN g.n_mattir IS NOT NULL
               THEN (SELECT b.l_nm1tir FROM DMC.BENE b WHERE b.n_mattir = g.n_mattir)
       END                                                       AS nom,
       CASE
           WHEN g.orig = 'O' THEN g.rap
           ELSE (SELECT NVL(d.m_brut, 0)
                 FROM   DMC.DORD d
                 WHERE  d.c_orig = 'B' AND d.n_emis = g.n_ordo AND d.n_lig = g.n_lig)
       END                                                       AS m_brut,
       g.rap                                                     AS rap,
       g.d_visa                                                  AS d_visa,
       g.objet                                                   AS objet,
       g.c_blocag                                                AS c_blocag,
       g.l_blocag                                                AS l_blocag,
       CASE
           WHEN g.c_pcbu <> 0 AND g.c_pcbu < 5000 AND g.c_pcbu NOT IN (450, 600)
            AND g.c_mdr NOT IN (900, 650)                                         THEN 'AGC'
           WHEN (g.c_pcbu >= 5000 OR g.c_pcbu IN (450, 600))
             OR (g.c_pcbu = 0 AND g.c_mdr < 850
                 AND (g.n_mattir IS NULL OR g.n_mattir IN (99999, 99740, 99710)))
             OR (g.c_pcbu = 0 AND g.c_mdr = 800)                                  THEN 'TPG'
           WHEN g.c_pcbu = 0 AND g.c_mdr < 800 AND g.n_mattir IS NOT NULL
            AND g.n_mattir NOT IN (99999, 99740, 99710)
            AND LPAD(TO_CHAR(g.n_mattir), 6, '0') NOT LIKE '900%'                 THEN 'ENT'
       END                                                       AS c_categ,
       g.orig                                                    AS orig
FROM   regroupe g
ORDER  BY g.d_eche, g.d_emis, g.n_ordo, g.n_lig;
