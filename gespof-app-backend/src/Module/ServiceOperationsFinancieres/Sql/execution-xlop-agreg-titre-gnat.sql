-- A VERIFIER PAR WILLIAMS — Exécution hybride : agrégat XLOP titre × G_NAT
-- Params : :d_debut, :d_fin (DD/MM/YYYY), :ex

/*
 * REQUETE DETAIL CONSERVEE (ne pas exécuter)
 * Source : dc-ordonnances-visees-xlop.sql — fichier actif inchangé.
 */

-- === REQUETE AGREGEE EXECUTABLE ===
SELECT dord.c_titr AS titre,
       CASE
           WHEN dord.c_nat IS NOT NULL THEN TRUNC(dord.c_nat / 10000)
           ELSE 0
       END AS g_nat,
       SUM(dord.m_brut) AS ordonne,
       COUNT(*) AS nb_lignes
FROM   DMC.RATT ratt
JOIN   DMC.DORD dord ON dord.c_orig = ratt.c_orig AND dord.n_emis = ratt.n_emis
JOIN   DMC.P_PCB p_pcb ON p_pcb.c_pcb = dord.c_pcb
WHERE  ratt.d_emis >= TO_DATE(:d_debut, 'DD/MM/YYYY')
AND    ratt.d_emis <= TO_DATE(:d_fin,   'DD/MM/YYYY')
AND    dord.aagest = TO_NUMBER(:ex)
AND    dord.c_titr BETWEEN 1 AND 6
GROUP  BY dord.c_titr,
          CASE WHEN dord.c_nat IS NOT NULL THEN TRUNC(dord.c_nat / 10000) ELSE 0 END
ORDER  BY 1, 2
