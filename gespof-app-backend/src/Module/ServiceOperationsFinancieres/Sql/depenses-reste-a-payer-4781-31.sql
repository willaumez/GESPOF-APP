-- A VERIFIER PAR WILLIAMS
-- Connexion: Oracle (lecture seule) — Service des Opérations Financières
--
-- Imports › RAP sur mandats TVA (preset dc-xram-tva · XRAM), format F5 : mandats émis jusqu'à la date de
-- fin et non entièrement réglés. D'après Q3 de remboursements-tva-requetes-flechage-2022-01.sql. La
-- chaîne Recettes › TVA a sa propre requête (tva-traitement-restes-a-payer.sql).
--
-- Deux corrections : le libellé de nature n'est plus lu (GTR.NATU a 21 lignes pour le code 81, chaque
-- mandat sortait 21 fois) ; les mandats des exercices antérieurs sont repris.
-- M_REST est le solde du jour de la lecture, quelle que soit la date de fin.
--
-- Tables: DMC.RATT, DMC.REGT, DMC.MTRE, DMC.BENE, DMC.BENC
--
-- Données d'entrée :
--   :d_fin    — date de fin d'exercice ou de coupure de gestion (chaîne DD/MM/YYYY)
--   Compte    — 4781-31 (figé, comme l'import)
--   Nature    — 81, table 52 (figé, comme l'import)
SELECT mtre.c_pc                                     AS pc,
       ratt.n_emis,
       ratt.d_emis,
       ratt.c_it                                     AS compte,
       ratt.c_nat                                    AS nat,
       ratt.c_mdr                                    AS mdr,
       CASE WHEN ratt.n_benc IS NULL THEN ratt.n_mattir END AS matric,
       CASE WHEN ratt.n_benc IS NULL
            THEN (SELECT b.l_nm1tir FROM DMC.BENE b WHERE b.n_mattir = ratt.n_mattir)
            ELSE (SELECT b.l_nm1tir FROM DMC.BENC b WHERE b.n_benc = ratt.n_benc)
       END                                           AS nom,
       ratt.m_rest                                   AS rap,
       ratt.d_visa,
       ratt.l_ref1 || ' ' || ratt.l_ref2             AS objet,
       ratt.l_ref3                                   AS ref,
       ratt.c_blocag,
       ratt.l_blocag,
       'R'                                           AS orig
FROM   DMC.RATT ratt
JOIN   DMC.MTRE mtre ON mtre.c_orig = ratt.c_orig AND mtre.n_emis = ratt.n_emis
WHERE  ratt.c_orig = 'M'
AND    ratt.c_it   = '4781-31'
AND    ratt.c_nat  = 81
AND    NVL(ratt.c_typnat, 52) = 52
AND    ratt.m_rest > 0
AND    ratt.d_emis < TO_DATE(:d_fin, 'DD/MM/YYYY') + 1
UNION ALL
SELECT mtre.c_pc,
       ratt.n_emis,
       ratt.d_emis,
       ratt.c_it,
       ratt.c_nat,
       regt.c_mdr,
       CASE WHEN ratt.n_benc IS NULL THEN ratt.n_mattir END,
       CASE WHEN ratt.n_benc IS NULL
            THEN (SELECT b.l_nm1tir FROM DMC.BENE b WHERE b.n_mattir = ratt.n_mattir)
            ELSE (SELECT b.l_nm1tir FROM DMC.BENC b WHERE b.n_benc = ratt.n_benc)
       END,
       regt.m_regl,
       ratt.d_visa,
       ratt.l_ref1 || ' ' || ratt.l_ref2,
       ratt.l_ref3,
       ratt.c_blocag,
       ratt.l_blocag,
       'T'
FROM   DMC.RATT ratt
JOIN   DMC.REGT regt ON regt.c_orig = ratt.c_orig AND regt.n_emis = ratt.n_emis
JOIN   DMC.MTRE mtre ON mtre.c_orig = ratt.c_orig AND mtre.n_emis = ratt.n_emis
WHERE  ratt.c_orig = 'M'
AND    ratt.c_it   = '4781-31'
AND    ratt.c_nat  = 81
AND    NVL(ratt.c_typnat, 52) = 52
AND    regt.m_regl > 0
AND    regt.d_regl IS NULL
AND    ratt.d_emis < TO_DATE(:d_fin, 'DD/MM/YYYY') + 1
ORDER  BY 3;
