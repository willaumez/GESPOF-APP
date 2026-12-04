-- A VERIFIER PAR WILLIAMS — KPIs agrégés XRAV (Situation RAP bandeau)
-- Params : :d_debut, :d_fin (DD/MM/YYYY)
-- Même pipeline ratt_f / montants / rap que le détail lean, sans joins libellés.
-- Agrégation nécessaire : COUNT + SUM(RAP) + SUM(M_BRUT).

WITH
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
         SUM(ROUND(m.montant * (d.m_brut / m.m_brut_ordo))) AS rap
  FROM   montants m
  JOIN   dmc.dord d ON d.c_orig = m.c_orig AND d.n_emis = m.n_emis
  GROUP  BY m.c_orig, m.n_emis, d.n_lig, m.n_benc
),
res AS (
  SELECT g.rap,
         CASE WHEN g.c_orig = 'B' THEN NVL(d.m_brut, 0) END AS m_brut
  FROM   rap g
  JOIN   dmc.dord d ON d.c_orig = g.c_orig AND d.n_emis = g.n_emis AND d.n_lig = g.n_lig
  JOIN   dmc.p_pcb pc ON pc.c_pcb = d.c_pcb
)
SELECT COUNT(*)              AS nb_lignes,
       NVL(SUM(res.rap), 0)  AS total_rap,
       NVL(SUM(res.m_brut), 0) AS total_m_brut
FROM   res
