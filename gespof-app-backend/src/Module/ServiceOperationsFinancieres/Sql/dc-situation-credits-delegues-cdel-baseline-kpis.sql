-- KPIs sur le SQL Forms baseline CDEL (même logique que .baseline.sql)
-- Paramètre : :exercice

WITH p AS (
  SELECT NVL(CAST(:exercice AS NUMBER),
             (SELECT MAX(e.aagest) FROM dmc.exce e)) AS aagest,
         '0000' AS c_pc
  FROM dual
)
SELECT COUNT(*) AS nb_lignes,
       NVL(SUM(c.m_del), 0) AS total_m_del,
       NVL(SUM(rec.m_regl), 0) AS total_m_regl,
       NVL(SUM(rec.rap), 0) AS total_rap
FROM   p
JOIN   dmc.p_cdel c ON c.aagest = p.aagest
JOIN   stat.recap_ad_vectis rec ON rec.aagest = c.aagest AND rec.n_ad = c.n_ad
JOIN   dmc.p_mis ps ON ps.aagest = c.aagest AND ps.c_min = c.c_min AND ps.c_mis = c.c_mis
JOIN   dmc.p_uop pu ON pu.aagest = c.aagest AND pu.c_min = c.c_min AND pu.c_mis = c.c_mis
                   AND pu.c_prog = c.c_prog AND pu.c_bop = c.c_bop AND pu.c_uo = c.c_uo
WHERE  EXISTS (
         SELECT 1 FROM dmc.p_min pm
         WHERE pm.aagest = c.aagest AND pm.c_min = c.c_min
       )
AND    (p.c_pc = '0000'
        OR (p.c_pc = '0001' AND c.c_pcb BETWEEN 2000 AND 2999)
        OR (p.c_pc = '0002' AND c.c_pcb BETWEEN 3000 AND 3999)
        OR (p.c_pc NOT IN ('0000','0001','0002') AND c.c_pcb = TO_NUMBER(p.c_pc)))
