-- A VERIFIER PAR WILLIAMS
-- Connexion: Oracle (lecture seule) — Service des Opérations Financières
--
-- Remboursements TVA › Traitement du mois : mandats de trésorerie réglés dans DC (écran XRGM).
-- D'après Q1 de remboursements-tva-requetes-flechage-2022-01.sql. Le libellé de nature n'est pas lu :
-- GTR.NATU a 21 lignes pour le code 81 (une par table), chaque mandat serait multiplié.
--
-- Tables: DMC.RATT, DMC.REGT, DMC.MTRE, DMC.MDRG, DMC.BENE, DMC.BENC
--
-- Données d'entrée :
--   :d_debut, :d_fin  — 1er janvier de l'exercice, date de situation (chaînes DD/MM/YYYY)
--   {{comptes_list}}  — comptes « Mandats DC et RAP » du référentiel (liste de variables)
--   {{natures_list}}  — leurs natures ; la table de nature est vérifiée ensuite par l'application
--
-- Une ligne par règlement : clé n_emis + n_regl + dat_regl. Montants en FCFA.
-- mdr_disponibilite : R = mode sans décaissement (compensation).
SELECT TO_CHAR(regt.d_regl, 'YYYY-MM-DD')            AS dat_regl,
       regt.n_emis                                   AS n_emis,
       regt.n_regl                                   AS n_regl,
       TO_CHAR(ratt.d_emis, 'YYYY-MM-DD')            AS d_emis,
       ratt.c_it                                     AS compte,
       ratt.c_typnat                                 AS c_typnat,
       ratt.c_nat                                    AS nat,
       mtre.c_pc                                     AS pc,
       regt.c_mdr                                    AS mdr,
       mdrg.l_mdr                                    AS mdr_libelle,
       mdrg.c_nop                                    AS mdr_disponibilite,
       CASE WHEN regt.n_benc IS NULL THEN regt.n_mattir END AS matric,
       CASE WHEN regt.n_benc IS NULL
            THEN (SELECT b.l_nm1tir FROM DMC.BENE b WHERE b.n_mattir = regt.n_mattir)
            ELSE (SELECT b.l_nm1tir FROM DMC.BENC b WHERE b.n_benc = regt.n_benc)
       END                                           AS nom,
       regt.m_regl                                   AS m_regl,
       regt.m_regl - NVL(regt.m_prec_tva, 0)         AS m_net,
       regt.n_bv                                     AS num_bv,
       TO_CHAR(ratt.d_visa, 'YYYY-MM-DD')            AS d_visa,
       ratt.l_ref1 || ' ' || ratt.l_ref2             AS objet
FROM   DMC.RATT ratt
JOIN   DMC.REGT regt ON regt.c_orig = ratt.c_orig AND regt.n_emis = ratt.n_emis
JOIN   DMC.MTRE mtre ON mtre.c_orig = ratt.c_orig AND mtre.n_emis = ratt.n_emis
LEFT JOIN DMC.MDRG mdrg ON mdrg.c_mdr = regt.c_mdr
WHERE  ratt.c_orig = 'M'
AND    ratt.c_it IN ({{comptes_list}})
AND    ratt.c_nat IN ({{natures_list}})
AND    regt.m_regl > 0
AND    regt.d_regl >= TO_DATE(:d_debut, 'DD/MM/YYYY')
AND    regt.d_regl <  TO_DATE(:d_fin, 'DD/MM/YYYY') + 1
ORDER  BY regt.d_regl, regt.n_emis, regt.n_regl
