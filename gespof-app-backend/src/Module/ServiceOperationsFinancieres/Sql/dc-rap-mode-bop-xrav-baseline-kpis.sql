-- KPIs sur le SQL Forms baseline XRAV (même logique que .baseline.sql, sans libellés)
-- Params : :d_debut, :d_fin

WITH
p AS (
  SELECT 'TOUT' AS c_typ, 'X' AS c_nop, 'TOUT' AS c_categ FROM dual
),
ratt_f AS (
  SELECT ra.c_orig, ra.n_emis, ra.m_brut, ra.m_rest, ra.n_benc, ra.n_mattir,
         ra.c_mdr, ra.d_emis
  FROM   dmc.ratt ra
  WHERE  ra.d_emis >= TO_DATE(:d_debut, 'DD/MM/YYYY')
  AND    ra.d_emis <  TO_DATE(:d_fin,   'DD/MM/YYYY') + 1
),
montants AS (
  SELECT f.c_orig, f.n_emis, f.m_brut AS m_brut_ordo,
         CAST(DECODE(f.n_benc, NULL, f.n_mattir, NULL) AS NUMBER) AS n_mattir,
         CAST(f.n_benc AS NUMBER) AS n_benc,
         CAST(f.m_rest AS NUMBER) AS montant,
         'R' AS orig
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
         MIN(m.n_mattir) AS n_mattir,
         SUM(ROUND(m.montant * (d.m_brut / m.m_brut_ordo))) AS rap,
         MIN(m.orig) AS orig
  FROM   montants m
  JOIN   dmc.dord d ON d.c_orig = m.c_orig AND d.n_emis = m.n_emis
  GROUP  BY m.c_orig, m.n_emis, d.n_lig, m.n_benc
),
res AS (
  SELECT g.rap,
         CASE WHEN g.c_orig = 'B' THEN NVL(d.m_brut, 0) END AS m_brut,
         f.c_mdr,
         CASE
           WHEN d.c_pcb <> 0 AND d.c_pcb < 5000 AND d.c_pcb NOT IN (450,600)
                AND f.c_mdr NOT IN (900,650) THEN 'AGC'
           WHEN (d.c_pcb >= 5000 OR d.c_pcb IN (450,600))
             OR (d.c_pcb = 0 AND f.c_mdr < 850
                 AND (g.n_mattir IS NULL OR g.n_mattir IN (99999,99740,99710)))
             OR (d.c_pcb = 0 AND f.c_mdr = 800) THEN 'TPG'
           WHEN d.c_pcb = 0 AND f.c_mdr < 800 AND g.n_mattir IS NOT NULL
                AND g.n_mattir NOT IN (99999,99740,99710)
                AND LPAD(TO_CHAR(g.n_mattir),6,'0') NOT LIKE '900%' THEN 'ENT'
         END AS c_categ,
         pt.c_i_f
  FROM   rap g
  JOIN   ratt_f f ON f.c_orig = g.c_orig AND f.n_emis = g.n_emis
  JOIN   dmc.dord d ON d.c_orig = g.c_orig AND d.n_emis = g.n_emis AND d.n_lig = g.n_lig
  JOIN   dmc.p_pcb pc ON pc.c_pcb = d.c_pcb
  LEFT JOIN dmc.p_tit pt ON pt.aagest = d.aagest AND pt.c_tit = d.c_titr
)
SELECT COUNT(*) AS nb_lignes,
       NVL(SUM(res.rap), 0) AS total_rap,
       NVL(SUM(res.m_brut), 0) AS total_m_brut
FROM   res CROSS JOIN p
WHERE  (p.c_typ = 'TOUT'
        OR (p.c_typ = 'INV' AND res.c_i_f = 'I')
        OR (p.c_typ = 'FCT' AND res.c_i_f = 'F'))
AND    (p.c_nop = 'X'
        OR (p.c_nop = 'N' AND (res.c_mdr IS NULL OR res.c_mdr <= 199 OR res.c_mdr BETWEEN 500 AND 599))
        OR (p.c_nop = 'B' AND (res.c_mdr IS NULL OR res.c_mdr BETWEEN 200 AND 499))
        OR (p.c_nop NOT IN ('X','N','B') AND (res.c_mdr IS NULL OR res.c_mdr >= 600)))
AND    (p.c_categ NOT IN ('ENT','TPG','AGC') OR res.c_categ = p.c_categ OR res.c_categ IS NULL)
