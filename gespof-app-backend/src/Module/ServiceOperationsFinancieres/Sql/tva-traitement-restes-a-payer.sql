-- A VERIFIER PAR WILLIAMS
-- Connexion: Oracle (lecture seule) — Service des Opérations Financières
--
-- Remboursements TVA › Traitement du mois : restes à payer sur mandats de trésorerie (écran XRAM), à la
-- date de situation. D'après Q3 de remboursements-tva-requetes-flechage-2022-01.sql.
--
-- M_REST est le solde du jour de la lecture. Pour une date passée, il faut y ajouter les mandats émis
-- avant cette date et réglés après : ce sont les lignes PAYE_APRES (aucune si la date est celle du jour).
--
-- genre : SOLDE (reste à ordonnancer), ORDONNE (ordonnancé, pas encore réglé), PAYE_APRES.
--
-- Tables: DMC.RATT, DMC.REGT, DMC.MTRE, DMC.BENE, DMC.BENC
--
-- Données d'entrée :
--   :d_fin            — date de situation (chaîne DD/MM/YYYY)
--   {{comptes_list}}  — comptes « Mandats DC et RAP » du référentiel (liste de variables)
--   {{natures_list}}  — leurs natures ; la table de nature est vérifiée ensuite par l'application
SELECT 'SOLDE'                                       AS genre,
       ratt.n_emis                                   AS n_emis,
       NULL                                          AS n_regl,
       TO_CHAR(ratt.d_emis, 'YYYY-MM-DD')            AS d_emis,
       NULL                                          AS d_regl,
       ratt.c_it                                     AS compte,
       ratt.c_typnat                                 AS c_typnat,
       ratt.c_nat                                    AS nat,
       mtre.c_pc                                     AS pc,
       ratt.c_mdr                                    AS mdr,
       CASE WHEN ratt.n_benc IS NULL THEN ratt.n_mattir END AS matric,
       CASE WHEN ratt.n_benc IS NULL
            THEN (SELECT b.l_nm1tir FROM DMC.BENE b WHERE b.n_mattir = ratt.n_mattir)
            ELSE (SELECT b.l_nm1tir FROM DMC.BENC b WHERE b.n_benc = ratt.n_benc)
       END                                           AS nom,
       ratt.m_rest                                   AS rap,
       ratt.l_ref1 || ' ' || ratt.l_ref2             AS objet,
       ratt.l_blocag                                 AS l_blocag
FROM   DMC.RATT ratt
JOIN   DMC.MTRE mtre ON mtre.c_orig = ratt.c_orig AND mtre.n_emis = ratt.n_emis
WHERE  ratt.c_orig = 'M'
AND    ratt.c_it IN ({{comptes_list}})
AND    ratt.c_nat IN ({{natures_list}})
AND    ratt.m_rest > 0
AND    ratt.d_emis < TO_DATE(:d_fin, 'DD/MM/YYYY') + 1
UNION ALL
SELECT CASE WHEN regt.d_regl IS NULL THEN 'ORDONNE' ELSE 'PAYE_APRES' END,
       ratt.n_emis,
       regt.n_regl,
       TO_CHAR(ratt.d_emis, 'YYYY-MM-DD'),
       TO_CHAR(regt.d_regl, 'YYYY-MM-DD'),
       ratt.c_it,
       ratt.c_typnat,
       ratt.c_nat,
       mtre.c_pc,
       regt.c_mdr,
       CASE WHEN ratt.n_benc IS NULL THEN ratt.n_mattir END,
       CASE WHEN ratt.n_benc IS NULL
            THEN (SELECT b.l_nm1tir FROM DMC.BENE b WHERE b.n_mattir = ratt.n_mattir)
            ELSE (SELECT b.l_nm1tir FROM DMC.BENC b WHERE b.n_benc = ratt.n_benc)
       END,
       regt.m_regl,
       ratt.l_ref1 || ' ' || ratt.l_ref2,
       ratt.l_blocag
FROM   DMC.RATT ratt
JOIN   DMC.REGT regt ON regt.c_orig = ratt.c_orig AND regt.n_emis = ratt.n_emis
JOIN   DMC.MTRE mtre ON mtre.c_orig = ratt.c_orig AND mtre.n_emis = ratt.n_emis
WHERE  ratt.c_orig = 'M'
AND    ratt.c_it IN ({{comptes_list}})
AND    ratt.c_nat IN ({{natures_list}})
AND    regt.m_regl > 0
AND    (regt.d_regl IS NULL OR regt.d_regl >= TO_DATE(:d_fin, 'DD/MM/YYYY') + 1)
AND    ratt.d_emis < TO_DATE(:d_fin, 'DD/MM/YYYY') + 1
ORDER  BY 4, 2, 3
