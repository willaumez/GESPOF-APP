-- A VERIFIER PAR WILLIAMS
-- Connexion: Oracle (lecture seule) — Service des Opérations Financières
--
-- Imports › Règlements des mandats TVA (preset dc-xrgm-tva · XRGM), colonnes dans l'ordre du format F4.
-- D'après Q1 de remboursements-tva-requetes-flechage-2022-01.sql. La chaîne Recettes › TVA a sa propre
-- requête (tva-traitement-mandats-dc.sql).
--
-- Le libellé de nature n'est pas lu : GTR.NATU a 21 lignes pour le code 81 (une par table de nature),
-- la version précédente renvoyait donc chaque mandat 21 fois.
--
-- Tables: DMC.RATT, DMC.REGT, DMC.MTRE, DMC.BENE, DMC.BENC
--
-- Données d'entrée :
--   :d_debut  — date de début de l'exercice (chaîne DD/MM/YYYY)
--   :d_fin    — date de fin d'exercice ou de coupure de gestion (chaîne DD/MM/YYYY)
--   Compte    — 4781-31 (figé, comme l'import)
--   Nature    — 81, table 52 (figé, comme l'import)
SELECT regt.d_regl                                   AS dat_regl,
       regt.n_emis,
       regt.n_regl,
       ratt.d_emis,
       ratt.c_it                                     AS compte,
       ratt.c_nat                                    AS nat,
       mtre.c_pc                                     AS pc,
       regt.c_mdr                                    AS mdr,
       CASE WHEN regt.n_benc IS NULL THEN regt.n_mattir END AS matric,
       CASE WHEN regt.n_benc IS NULL
            THEN (SELECT b.l_nm1tir FROM DMC.BENE b WHERE b.n_mattir = regt.n_mattir)
            ELSE (SELECT b.l_nm1tir FROM DMC.BENC b WHERE b.n_benc = regt.n_benc)
       END                                           AS nom,
       regt.m_regl,
       regt.m_regl - NVL(regt.m_prec_tva, 0)         AS m_net,
       regt.n_bv                                     AS num_bv,
       ratt.d_visa,
       ratt.l_ref1 || ' ' || ratt.l_ref2             AS objet
FROM   DMC.RATT ratt
JOIN   DMC.REGT regt ON regt.c_orig = ratt.c_orig AND regt.n_emis = ratt.n_emis
JOIN   DMC.MTRE mtre ON mtre.c_orig = ratt.c_orig AND mtre.n_emis = ratt.n_emis
WHERE  ratt.c_orig = 'M'
AND    ratt.c_it   = '4781-31'
AND    ratt.c_nat  = 81
AND    NVL(ratt.c_typnat, 52) = 52
AND    regt.m_regl > 0
AND    regt.d_regl >= TO_DATE(:d_debut, 'DD/MM/YYYY')
AND    regt.d_regl <  TO_DATE(:d_fin, 'DD/MM/YYYY') + 1
ORDER  BY regt.d_regl, regt.n_emis, regt.n_regl;
