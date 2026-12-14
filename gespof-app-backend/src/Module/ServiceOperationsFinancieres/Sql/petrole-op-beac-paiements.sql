-- A VERIFIER PAR WILLIAMS
-- Connexion: Oracle (lecture seule) — Service des Opérations Financières
--
-- Recettes pétrolières — paiements OP BEAC, ligne par ligne (preuves de la chaîne pétrole).
-- STAT.VM_REC_BEAC n'a que D_OPER, C_REC, L_REC, MONTANT : c'est
--   SELECT d_oper, c_rec, l_rec, SUM(m_oper) FROM op_beac, vrec
--   WHERE op_beac.c_rec IS NOT NULL AND op_beac.c_rec = vrec.c_rec GROUP BY d_oper, c_rec, l_rec.
-- Même filtre ici, sans agrégation, pour disposer du n° de règlement, du matricule et des
-- dates : le total par code motif est égal à celui de la vue.
--
-- Tables: GTR.OP_BEAC, GTR.VREC
--
-- Données d'entrée :
--   :date_debut     — date de début (borne inclusive sur d_oper, format DD/MM/YYYY)
--   :date_fin       — date de fin (borne inclusive sur d_oper, format DD/MM/YYYY)
--   {{codes_list}}  — codes motif retenus (référentiel Codes OP BEAC), ex. :code_0, :code_1
--                     (C_REC est stocké avec un espace en tête : comparaison sur TRIM)

SELECT o.orig                     AS orig,
       o.n_doc                    AS n_doc,
       o.d_oper                   AS d_oper,
       o.d_cpta                   AS d_cpta,
       TRIM(o.c_rec)              AS code_motif,
       TRIM(v.l_rec)              AS libelle_motif,
       o.m_oper                   AS montant,
       o.n_regl                   AS n_regl,
       o.n_mattir                 AS n_mattir,
       o.l_tiers                  AS l_tiers,
       o.c_ref                    AS c_ref
FROM   gtr.op_beac o
JOIN   gtr.vrec v ON v.c_rec = o.c_rec
WHERE  o.c_rec IS NOT NULL
AND    o.d_oper >= TO_DATE(:date_debut, 'DD/MM/YYYY')
AND    o.d_oper <  TO_DATE(:date_fin, 'DD/MM/YYYY') + 1
AND    TRIM(o.c_rec) IN ({{codes_list}})
ORDER  BY o.d_oper, o.orig, o.n_doc
