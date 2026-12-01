-- A VERIFIER PAR WILLIAMS — Exécution hybride : agrégat XRGV titre × G_NAT
-- Params : :d_debut, :d_fin (DD/MM/YYYY), :titre2_mode (classeur|script)
-- Pas de ROW_NUMBER (trop coûteux) : GROUP BY direct. Dédup Forms ~19 lignes/an.

/*
 * REQUETE DETAIL CONSERVEE (ne pas exécuter)
 * Source : depenses-reglements-ordonnances-xrgv.sql — fichier actif inchangé.
 */

-- === REQUETE AGREGEE EXECUTABLE ===
SELECT dord.c_titr AS titre,
       CASE
           WHEN dord.c_nat IS NOT NULL
               THEN TRUNC(dord.c_nat / 10000)
           ELSE 0
       END AS g_nat,
       SUM(CASE
               WHEN dord.aagest < EXTRACT(YEAR FROM regt.d_regl) THEN 0
               ELSE regt.m_regl
           END) AS regl_ex,
       SUM(CASE
               WHEN dord.aagest < EXTRACT(YEAR FROM regt.d_regl) THEN regt.m_regl
               ELSE 0
           END) AS regl_ant,
       COUNT(*) AS nb_lignes
FROM   DMC.REGT regt
JOIN   DMC.RATT ratt ON ratt.c_orig = regt.c_orig AND ratt.n_emis = regt.n_emis
JOIN   DMC.DORD dord ON dord.c_orig = ratt.c_orig AND dord.n_emis = ratt.n_emis
JOIN   DMC.P_PCB p_pcb ON p_pcb.c_pcb = dord.c_pcb
WHERE  regt.m_regl > 0
AND    regt.c_orig = 'B'
AND    regt.d_regl >= TO_DATE(:d_debut, 'DD/MM/YYYY')
AND    regt.d_regl <= TO_DATE(:d_fin,   'DD/MM/YYYY')
AND    (
    CASE
        WHEN dord.c_pcb <> 0 AND dord.c_pcb < 5000
         AND dord.c_pcb NOT IN (450, 600) AND regt.c_mdr NOT IN (900, 650) THEN 'AGC'
        WHEN regt.c_mdr >= 700 THEN 'TPG'
        ELSE 'REG'
    END
) = 'REG'
AND    dord.c_titr BETWEEN 1 AND 6
AND    (
    dord.c_titr <> 2
    OR dord.aagest < EXTRACT(YEAR FROM regt.d_regl)
    OR (
        :titre2_mode = 'classeur'
        AND dord.c_nat IS NOT NULL
        AND (
            TRUNC(dord.c_nat / 1000) IN (669, 663)
            OR dord.c_nat IN (661103, 661107)
        )
    )
)
GROUP  BY dord.c_titr,
          CASE WHEN dord.c_nat IS NOT NULL THEN TRUNC(dord.c_nat / 10000) ELSE 0 END
ORDER  BY 1, 2
