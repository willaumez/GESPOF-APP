-- A VERIFIER PAR WILLIAMS — Exécution : hors ordonnances (léger, sans ROW_NUMBER)
-- Params : :d_debut, :d_fin (DD/MM/YYYY), :ex, :titre2_mode (classeur|script)
-- Règlements REG dont l'ordonnance n'est PAS dans XLOP de la plage.
-- Filtre RAP antérieurs (Postgres) appliqué en PHP.
-- Dédup Forms (~19/an) omise volontairement pour perf ; écart négligeable.

/*
 * REQUETE DETAIL CONSERVEE (ne pas exécuter)
 * Source : depenses-reglements-ordonnances-xrgv.sql — fichier actif inchangé.
 */

-- === REQUETE DETAIL FILTREE EXECUTABLE ===
SELECT CASE
           WHEN dord.aagest < EXTRACT(YEAR FROM regt.d_regl) THEN 'ANT'
           WHEN dord.aagest = EXTRACT(YEAR FROM regt.d_regl) THEN 'EX'
       END AS type,
       CASE WHEN dord.c_titr = 5 THEN 'INV' ELSE 'FCT' END AS type_1,
       'REG' AS categ,
       TO_CHAR(dord.aagest) AS ex,
       regt.d_regl AS dat_regl,
       TO_CHAR(dord.n_emis) AS ordonnance,
       TO_CHAR(regt.n_regl) AS n_regl,
       ratt.d_emis AS d_emis,
       TO_CHAR(dord.c_mis) AS mission,
       TO_CHAR(dord.c_prog) AS prog,
       TO_CHAR(dord.c_titr) AS titre,
       TO_CHAR(dord.c_nat) AS nat,
       CASE
           WHEN regt.n_benc IS NOT NULL
               THEN (SELECT b.l_nm1tir FROM DMC.BENC b WHERE b.n_benc = regt.n_benc)
           WHEN regt.n_mattir IS NOT NULL
               THEN (SELECT b.l_nm1tir FROM DMC.BENE b WHERE b.n_mattir = regt.n_mattir)
       END AS nom,
       NVL(regt.m_regl, 0) AS m_regl,
       ratt.d_eche AS d_eche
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
AND    NOT EXISTS (
    SELECT 1
    FROM   DMC.RATT r2
    JOIN   DMC.DORD d2 ON d2.c_orig = r2.c_orig AND d2.n_emis = r2.n_emis
    WHERE  d2.n_emis = dord.n_emis
    AND    r2.d_emis >= TO_DATE(:d_debut, 'DD/MM/YYYY')
    AND    r2.d_emis <= TO_DATE(:d_fin,   'DD/MM/YYYY')
    AND    d2.aagest = TO_NUMBER(:ex)
)
ORDER  BY regt.d_regl, dord.n_emis, regt.n_regl
