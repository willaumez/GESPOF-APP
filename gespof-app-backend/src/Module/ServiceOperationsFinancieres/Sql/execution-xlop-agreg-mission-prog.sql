-- A VERIFIER PAR WILLIAMS — Exécution hybride : agrégat XLOP mission × prog
-- Params : :d_debut, :d_fin (DD/MM/YYYY), :ex

/*
 * REQUETE DETAIL CONSERVEE (ne pas exécuter)
 * Source : dc-ordonnances-visees-xlop.sql — fichier actif inchangé.
 */

-- === REQUETE AGREGEE EXECUTABLE ===
SELECT NVL(TO_CHAR(dord.c_mis), '?') AS mission,
       NVL(TO_CHAR(dord.c_prog), '?') AS prog,
       SUM(dord.m_brut) AS ordonne,
       COUNT(*) AS nb_lignes
FROM   DMC.RATT ratt
JOIN   DMC.DORD dord ON dord.c_orig = ratt.c_orig AND dord.n_emis = ratt.n_emis
JOIN   DMC.P_PCB p_pcb ON p_pcb.c_pcb = dord.c_pcb
WHERE  ratt.d_emis >= TO_DATE(:d_debut, 'DD/MM/YYYY')
AND    ratt.d_emis <= TO_DATE(:d_fin,   'DD/MM/YYYY')
AND    dord.aagest = TO_NUMBER(:ex)
GROUP  BY NVL(TO_CHAR(dord.c_mis), '?'), NVL(TO_CHAR(dord.c_prog), '?')
ORDER  BY 1, 2
