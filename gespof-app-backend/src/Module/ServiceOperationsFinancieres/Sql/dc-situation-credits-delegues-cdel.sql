-- A VERIFIER PAR WILLIAMS — Preset dc-cdel · crédits délégués (détail allégé)
-- ---------------------------------------------------------------------
-- Paramètre : :exercice (= AAGEST) — année de la date de fin topbar
-- Postes '0000' (tous) figés comme le form — branches 0001/0002 retirées.
-- EXISTS p_min remplacé par JOIN équivalent.
-- Mêmes 16 colonnes / même logique métier que le baseline Forms.
-- Baseline Forms : dc-situation-credits-delegues-cdel.baseline.sql
--
/*
 * REQUETE DETAIL CONSERVEE (ne pas exécuter) — Forms / baseline
 * Source : dc-situation-credits-delegues-cdel.baseline.sql
 * Différences lean : sans branches c_pc 0001/0002 ; EXISTS p_min → JOIN.
 */

-- === REQUETE DETAIL ALLEGEE EXECUTABLE ===
WITH p AS (
  SELECT NVL(CAST(:exercice AS NUMBER),
             (SELECT MAX(e.aagest) FROM dmc.exce e)) AS aagest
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
JOIN   dmc.p_min pm ON pm.aagest = c.aagest
                   AND pm.c_min  = c.c_min
JOIN   dmc.p_mis ps ON ps.aagest = c.aagest
                   AND ps.c_min  = c.c_min
                   AND ps.c_mis  = c.c_mis
JOIN   dmc.p_uop pu ON pu.aagest = c.aagest
                   AND pu.c_min  = c.c_min
                   AND pu.c_mis  = c.c_mis
                   AND pu.c_prog = c.c_prog
                   AND pu.c_bop  = c.c_bop
                   AND pu.c_uo   = c.c_uo
ORDER  BY c.c_pcb, c.n_ad
