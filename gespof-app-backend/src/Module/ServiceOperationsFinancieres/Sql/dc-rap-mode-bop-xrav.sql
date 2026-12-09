-- A VERIFIER PAR WILLIAMS — Preset dc-xrav · RAP mode BOP (détail allégé)
-- ---------------------------------------------------------------------
-- Params : :d_debut, :d_fin (DD/MM/YYYY) = plage topbar
-- Mêmes 33 colonnes / même logique métier que le baseline Forms.
-- Allègements : CTE p morte (TOUT/X/TOUT) + filtres toujours vrais retirés ;
-- prédicat d_emis dupliqué retiré ; GROUP BY CTE rap conservé (répartition).
-- Baseline Forms : dc-rap-mode-bop-xrav.baseline.sql
--
/*
 * REQUETE DETAIL CONSERVEE (ne pas exécuter) — Forms / baseline
 * Source : dc-rap-mode-bop-xrav.baseline.sql
 * Différences lean : sans CTE p + CROSS JOIN / filtres TOUT|X|TOUT ;
 * sans AND ra.d_emis < fin+1 dupliqué ; sans colonne intermédiaire pt.c_i_f
 * hors DECODE TYPE.
 */

-- === REQUETE DETAIL ALLEGEE EXECUTABLE ===
WITH
ratt_f AS (
  SELECT ra.c_orig, ra.n_emis, ra.m_brut, ra.m_rest, ra.n_benc, ra.n_mattir,
         ra.c_mdr, ra.d_emis, ra.d_visa, ra.d_eche, ra.c_blocag, ra.l_blocag
  FROM   dmc.ratt ra
  WHERE  ra.d_emis >= TO_DATE(:d_debut, 'DD/MM/YYYY')
  AND    ra.d_emis <  TO_DATE(:d_fin,   'DD/MM/YYYY') + 1
),
montants AS (
  SELECT f.c_orig, f.n_emis, f.m_brut AS m_brut_ordo,
         CAST(DECODE(f.n_benc, NULL, f.n_mattir, NULL) AS NUMBER) AS n_mattir,
         CAST(f.n_benc AS NUMBER)                                 AS n_benc,
         CAST(f.m_rest AS NUMBER)                                 AS montant,
         'R'                                                      AS orig
  FROM   ratt_f f
  WHERE  f.m_rest > 0
  UNION ALL
  SELECT f.c_orig, f.n_emis, f.m_brut,
         CAST(DECODE(r.n_benc, NULL, r.n_mattir, NULL) AS NUMBER),
         CAST(r.n_benc AS NUMBER),
         CAST(r.m_regl AS NUMBER),
         'T'
  FROM   ratt_f f
  JOIN   dmc.regt r ON r.c_orig = f.c_orig AND r.n_emis = f.n_emis
  WHERE  r.c_orig = 'B'
  AND    r.m_regl > 0
  AND   (r.d_regl IS NULL OR r.d_regl >= TO_DATE(:d_fin, 'DD/MM/YYYY') + 1)
),
rap AS (
  SELECT m.c_orig, m.n_emis, d.n_lig, m.n_benc,
         MIN(m.n_mattir)                                   AS n_mattir,
         SUM(ROUND(m.montant * (d.m_brut / m.m_brut_ordo))) AS rap,
         MIN(m.orig)                                       AS orig
  FROM   montants m
  JOIN   dmc.dord d ON d.c_orig = m.c_orig AND d.n_emis = m.n_emis
  GROUP  BY m.c_orig, m.n_emis, d.n_lig, m.n_benc
),
res AS (
  SELECT f.d_eche,
         DECODE(pt.c_i_f, 'F','FCT', 'I','INV', pt.c_i_f) AS type,
         d.aagest, g.n_emis AS n_ordo, g.n_lig, f.d_emis,
         d.c_min,  pm.l_min, d.c_mis, ps.l_mis, d.c_prog, pp.l_prog,
         d.c_act,  d.c_titr, pt.l_tit AS l_titr,
         d.c_bop,  d.c_uo,   pu.l_uo,
         d.c_pcb   AS c_pcbu, SUBSTR(pc.l_pcb,1,30) AS l_pc,
         TO_CHAR(d.c_nat)    AS c_nat, pn.l_nat AS l_natu,
         f.c_mdr,  g.n_mattir,
         RTRIM(CASE WHEN g.n_benc IS NOT NULL THEN bc.l_nm1tir ELSE be.l_nm1tir END) AS nom,
         CASE WHEN g.c_orig = 'B' THEN NVL(d.m_brut,0) END AS m_brut,
         g.rap, f.d_visa, d.l_obj AS objet, f.c_blocag, f.l_blocag,
         CASE
           WHEN d.c_pcb <> 0 AND d.c_pcb < 5000 AND d.c_pcb NOT IN (450,600)
                AND f.c_mdr NOT IN (900,650)                                       THEN 'AGC'
           WHEN (d.c_pcb >= 5000 OR d.c_pcb IN (450,600))
             OR (d.c_pcb = 0 AND f.c_mdr < 850
                 AND (g.n_mattir IS NULL OR g.n_mattir IN (99999,99740,99710)))
             OR (d.c_pcb = 0 AND f.c_mdr = 800)                                    THEN 'TPG'
           WHEN d.c_pcb = 0 AND f.c_mdr < 800 AND g.n_mattir IS NOT NULL
                AND g.n_mattir NOT IN (99999,99740,99710)
                AND LPAD(TO_CHAR(g.n_mattir),6,'0') NOT LIKE '900%'                THEN 'ENT'
         END AS c_categ,
         g.orig
  FROM   rap g
  JOIN   ratt_f    f  ON f.c_orig = g.c_orig AND f.n_emis = g.n_emis
  JOIN   dmc.dord  d  ON d.c_orig = g.c_orig AND d.n_emis = g.n_emis AND d.n_lig = g.n_lig
  JOIN   dmc.p_pcb pc ON pc.c_pcb = d.c_pcb
  LEFT JOIN dmc.p_nat pn ON pn.aagest = d.aagest AND pn.c_nat = d.c_nat
  LEFT JOIN dmc.p_min pm ON pm.aagest = d.aagest AND pm.c_min = d.c_min
  LEFT JOIN dmc.p_mis ps ON ps.aagest = d.aagest AND ps.c_min = d.c_min AND ps.c_mis = d.c_mis
  LEFT JOIN dmc.p_pro pp ON pp.aagest = d.aagest AND pp.c_min = d.c_min AND pp.c_mis = d.c_mis
                        AND pp.c_prog = d.c_prog
  LEFT JOIN dmc.p_tit pt ON pt.aagest = d.aagest AND pt.c_tit = d.c_titr
  LEFT JOIN dmc.p_uop pu ON pu.aagest = d.aagest AND pu.c_min = d.c_min AND pu.c_mis = d.c_mis
                        AND pu.c_prog = d.c_prog AND pu.c_bop = d.c_bop AND pu.c_uo = d.c_uo
  LEFT JOIN dmc.benc  bc ON bc.n_benc   = g.n_benc
  LEFT JOIN dmc.bene  be ON be.n_mattir = g.n_mattir AND g.n_benc IS NULL
)
SELECT res.d_eche    AS "ECHÉANCE",
       res.type      AS "TYPE",
       res.aagest    AS "EX",
       res.n_ordo    AS "ORDONNANCE",
       res.n_lig     AS "N_LIG",
       res.d_emis    AS "D_EMIS",
       res.c_min     AS "MIN",
       res.l_min     AS "MINISTÈRE",
       res.c_mis     AS "MIS",
       res.l_mis     AS "MISSION",
       res.c_prog    AS "PROG",
       res.l_prog    AS "PROGRAMME",
       res.c_act     AS "ACT",
       res.c_titr    AS "TIT",
       res.l_titr    AS "TITRE",
       res.c_bop     AS "BOP",
       res.c_uo      AS "UO",
       res.l_uo      AS "LIB_UO",
       res.c_pcbu    AS "PC",
       res.l_pc      AS "LIB_PC",
       res.c_nat     AS "NAT",
       res.l_natu    AS "NATURE",
       res.c_mdr     AS "MDR",
       res.n_mattir  AS "MATRIC",
       res.nom       AS "NOM",
       res.m_brut    AS "M_BRUT",
       res.rap       AS "RAP",
       res.d_visa    AS "D_VISA",
       res.objet     AS "OBJET",
       res.c_blocag  AS "C_BLOCAG",
       res.l_blocag  AS "L_BLOCAG",
       res.c_categ   AS "C_CATEG",
       res.orig      AS "ORIG"
FROM   res
ORDER  BY res.d_eche, res.d_emis, res.n_ordo, res.n_lig
