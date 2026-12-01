-- =====================================================================
-- Preset dc-cdel · Situation des crédits délégués de l'exercice
-- ---------------------------------------------------------------------
-- Aligné formulaire Oracle Forms cdel.fmb / requête Navicat « 1.2 ».
-- Paramètres :
--   :exercice   année (= AAGEST) — année de la date de fin topbar
--   postes      '0000' = tous (comme le form)
-- =====================================================================
WITH p AS (
  SELECT NVL(CAST(:exercice AS NUMBER),
             (SELECT MAX(e.aagest) FROM dmc.exce e)) AS aagest,
         '0000' AS c_pc
  FROM dual
)
SELECT c.aagest,
       c.c_pcb,
       pc.l_pcb,
       c.n_ad,
       c.c_min,
       c.c_mis,
       ps.l_mis,
       c.c_prog,
       c.c_act,
       c.c_titr,
       c.c_bop,
       c.c_uo,
       pu.l_uo,
       c.m_del,
       rec.m_regl,
       rec.rap
FROM   p
JOIN   dmc.p_cdel c ON c.aagest = p.aagest
JOIN   stat.recap_ad_vectis rec ON rec.aagest = c.aagest
                               AND rec.n_ad   = c.n_ad
JOIN   dmc.p_pcb pc ON pc.c_pcb  = c.c_pcb
JOIN   dmc.p_mis ps ON ps.aagest = c.aagest
                   AND ps.c_min  = c.c_min
                   AND ps.c_mis  = c.c_mis
JOIN   dmc.p_uop pu ON pu.aagest = c.aagest
                   AND pu.c_min  = c.c_min
                   AND pu.c_mis  = c.c_mis
                   AND pu.c_prog = c.c_prog
                   AND pu.c_bop  = c.c_bop
                   AND pu.c_uo   = c.c_uo
WHERE  EXISTS (SELECT 1
               FROM   dmc.p_min pm
               WHERE  pm.aagest = c.aagest
               AND    pm.c_min  = c.c_min)
AND    (   p.c_pc = '0000'
        OR (p.c_pc = '0001' AND c.c_pcb BETWEEN 2000 AND 2999)
        OR (p.c_pc = '0002' AND c.c_pcb BETWEEN 3000 AND 3999)
        OR (p.c_pc NOT IN ('0000','0001','0002') AND c.c_pcb = TO_NUMBER(p.c_pc)))
ORDER  BY c.c_pcb, c.n_ad
