-- =====================================================================
-- DÉPENSES · RÈGLEMENTS SUR ORDONNANCES (XRGV, application DC) · requêtes de test
-- Oracle (lecture seule), Navicat. Aucune variable bind ni esperluette.
-- Période : bloc p en tête de chaque requête (par défaut 01/01/2025 au 30/11/2025).
-- Pour tester sur un autre exercice (2023 par exemple), changer les deux dates du bloc p.
-- Les références ci-dessous ne valent que pour 2025.
--
-- Source : même SQL que Sql/depenses-reglements-ordonnances-xrgv.sql (écran XRGV.fmb,
-- export Excel des règlements sur ordonnances en mode BOP), sans les libellés P_*.
-- Doublons : lignes identiques sur les 20 colonnes du Power Query Règlements, une seule gardée.
-- Fléchage : fonction VBA Reglements du RD Model (variante COMPAT, la ligne V n'est jamais produite).
--
-- Références 2025 (fichier REGL.xlsx du 30/11/2025 et feuille Règlements (Ordonnances)
-- du RD Model, identiques au franc près) :
--   lignes brutes 81 923 · doublons 19 pour 1 187 153 025 · lignes gardées 81 904
--   total gardé 414 823 503 319 = REG 236 622 455 976 + AGC 178 201 047 343
--   groupes catégorie × type × mois × titre × nature × mode = 2 338
--   hors SROT 178 954 289 121 = AGC 178 201 047 343 + solde courante 753 241 778 (200 lignes)
--   retenu en SROT 235 869 214 198
-- Par code, cumul janvier à novembre et mois de mars (FCFA) :
--   A          1 363 584 337   mars         36 549 918
--   B2         2 262 050 190   mars          8 982 000
--   D         35 583 732 281   mars      6 959 542 880
--   E          7 212 043 013   mars      2 480 056 069
--   F          3 635 700 664   mars        903 687 982
--   G          2 933 742 526   mars                  0
--   H          1 134 416 616   mars        195 990 581
--   I         36 632 185 104   mars      4 729 541 591
--   M          8 711 025 516   mars        942 076 375
--   O          8 781 048 651   mars                  0
--   X          3 083 415 454   mars          3 000 000
--   Y          6 325 630 820   mars      1 118 667 601
--   Z         69 769 818 533   mars      4 114 604 858
--   AA         3 208 811 072   mars         51 720 000
--   AB        12 099 254 243   mars        802 000 000
--   AC         2 486 329 105   mars                  0
--   AE         1 490 404 544   mars        115 285 000
--   AG           230 575 952   mars         41 101 660
--   AH        17 629 106 691   mars                  0
--   AK2       11 296 338 886   mars        760 290 324
-- =====================================================================


-- @@R0 = Volumes et doublons (à comparer à l'en-tête)
WITH p AS (
  SELECT TO_DATE('01/01/2025','DD/MM/YYYY') AS d_debut,
         TO_DATE('30/11/2025','DD/MM/YYYY') AS d_fin
  FROM   dual
),
xrgv AS (
  SELECT CASE
             WHEN dord.aagest < EXTRACT(YEAR FROM regt.d_regl) THEN 'ANT'
             WHEN dord.aagest = EXTRACT(YEAR FROM regt.d_regl) THEN 'EX'
         END                                                   AS type,
         CASE WHEN dord.c_titr = 5 THEN 'INV' ELSE 'FCT' END   AS type_1,
         CASE
             WHEN dord.c_pcb <> 0 AND dord.c_pcb < 5000
              AND dord.c_pcb NOT IN (450, 600)
              AND regt.c_mdr NOT IN (900, 650)                 THEN 'AGC'
             WHEN regt.c_mdr >= 700                            THEN 'TPG'
             ELSE 'REG'
         END                                                   AS categ,
         dord.aagest AS ex, regt.d_regl AS dat_regl, dord.n_emis AS ordonnance,
         regt.n_regl AS n_regl, ratt.d_emis AS d_emis, dord.c_min AS min_,
         dord.c_mis AS mission, dord.c_prog AS prog, dord.c_act AS action_,
         dord.c_titr AS titre, dord.c_bop AS bop, dord.c_uo AS uo, dord.c_pcb AS pc,
         TO_NUMBER(dord.c_nat) AS nat, regt.c_mdr AS mdr,
         CASE WHEN regt.n_benc IS NULL THEN regt.n_mattir END  AS matric,
         CASE
             WHEN regt.n_benc IS NOT NULL
                 THEN (SELECT b.l_nm1tir FROM DMC.BENC b WHERE b.n_benc = regt.n_benc)
             WHEN regt.n_mattir IS NOT NULL
                 THEN (SELECT b.l_nm1tir FROM DMC.BENE b WHERE b.n_mattir = regt.n_mattir)
         END                                                   AS nom,
         regt.m_regl AS m_regl, ratt.d_eche AS d_eche, ratt.l_ref1 AS objet
  FROM   DMC.REGT regt
  JOIN   DMC.RATT ratt   ON ratt.c_orig = regt.c_orig AND ratt.n_emis = regt.n_emis
  JOIN   DMC.DORD dord   ON dord.c_orig = ratt.c_orig AND dord.n_emis = ratt.n_emis
  JOIN   DMC.P_PCB p_pcb ON p_pcb.c_pcb = dord.c_pcb
  CROSS  JOIN p
  WHERE  regt.m_regl > 0
  AND    regt.c_orig = 'B'
  AND    regt.d_regl >= p.d_debut
  AND    regt.d_regl <  p.d_fin + 1
),
numerote AS (
  SELECT x.*,
         ROW_NUMBER() OVER (
           PARTITION BY x.type, x.type_1, x.categ, x.ex, x.dat_regl, x.ordonnance, x.n_regl,
                        x.d_emis, x.min_, x.mission, x.prog, x.action_, x.titre, x.bop,
                        x.uo, x.nat, x.matric, x.nom, x.m_regl, x.d_eche
           ORDER BY x.mdr, x.pc) AS rang
  FROM   xrgv x
),
fl AS (
  SELECT n.*,
         TRUNC(n.nat / 1000) AS nat3, TRUNC(n.nat / 100) AS nat4,
         EXTRACT(MONTH FROM n.dat_regl) AS mois,
         CASE
           WHEN n.categ NOT IN ('REG', 'TPG') OR n.mdr >= 700 THEN NULL
           WHEN n.type = 'ANT' THEN
             CASE n.titre
               WHEN 1 THEN 'C'
               WHEN 2 THEN CASE
                             WHEN n.nat IN (669101, 664905, 664904, 661905, 661904, 661903, 661902, 661901) THEN 'B'
                             WHEN TRUNC(n.nat / 1000) = 661 THEN 'A'
                             ELSE 'B2' END
               WHEN 3 THEN 'D'
               WHEN 4 THEN CASE
                             WHEN TRUNC(n.nat / 100) = 6451 THEN 'E'
                             WHEN TRUNC(n.nat / 1000) = 631 THEN 'F'
                             WHEN TRUNC(n.nat / 1000) = 646 OR TRUNC(n.nat / 100) = 6454 THEN 'G'
                             ELSE 'H' END
               WHEN 5 THEN 'I'
               WHEN 6 THEN 'M'
             END
           ELSE
             CASE n.titre
               WHEN 1 THEN 'S'
               WHEN 2 THEN CASE
                             WHEN TRUNC(n.nat / 1000) IN (669, 663) OR n.nat IN (661103, 661107) THEN 'O'
                           END
               WHEN 3 THEN CASE
                             WHEN TRUNC(n.nat / 1000) = 611 THEN 'Y'
                             WHEN TRUNC(n.nat / 1000) = 612 THEN 'X'
                             ELSE 'Z' END
               WHEN 4 THEN CASE
                             WHEN TRUNC(n.nat / 100) = 6451 THEN 'AA'
                             WHEN TRUNC(n.nat / 1000) = 631 THEN 'AB'
                             WHEN TRUNC(n.nat / 1000) = 646 THEN 'AC'
                             WHEN TRUNC(n.nat / 1000) = 648 THEN 'AE'
                             ELSE 'AG' END
               WHEN 5 THEN 'AH'
               WHEN 6 THEN 'AK2'
             END
         END AS code,
         CASE
           WHEN n.categ NOT IN ('REG', 'TPG') THEN 'Agence comptable (AGC)'
           WHEN n.mdr >= 700 THEN 'Mode de reglement 700 et plus'
           WHEN NVL(n.type, 'EX') <> 'ANT' AND n.titre = 2
            AND NOT (TRUNC(n.nat / 1000) IN (669, 663) OR n.nat IN (661103, 661107))
                THEN 'Solde courante (depenses manuelles)'
           WHEN n.titre NOT BETWEEN 1 AND 6 THEN 'Titre hors 1 a 6'
         END AS motif_hors_srot
  FROM   numerote n
  WHERE  n.rang = 1
)
SELECT COUNT(*) AS lignes_gardees,
       (SELECT COUNT(*) FROM numerote WHERE rang > 1) AS doublons,
       (SELECT SUM(m_regl) FROM numerote WHERE rang > 1) AS montant_doublons,
       SUM(m_regl) AS total_garde,
       SUM(CASE WHEN categ = 'REG' THEN m_regl ELSE 0 END) AS total_reg,
       SUM(CASE WHEN categ = 'TPG' THEN m_regl ELSE 0 END) AS total_tpg,
       SUM(CASE WHEN categ = 'AGC' THEN m_regl ELSE 0 END) AS total_agc,
       SUM(CASE WHEN code IS NOT NULL THEN m_regl ELSE 0 END) AS retenu_srot
FROM   fl;


-- @@R1 = Montant par ligne SROT et par mois (ce que la chaîne doit reporter)
WITH p AS (
  SELECT TO_DATE('01/01/2025','DD/MM/YYYY') AS d_debut,
         TO_DATE('30/11/2025','DD/MM/YYYY') AS d_fin
  FROM   dual
),
xrgv AS (
  SELECT CASE
             WHEN dord.aagest < EXTRACT(YEAR FROM regt.d_regl) THEN 'ANT'
             WHEN dord.aagest = EXTRACT(YEAR FROM regt.d_regl) THEN 'EX'
         END                                                   AS type,
         CASE WHEN dord.c_titr = 5 THEN 'INV' ELSE 'FCT' END   AS type_1,
         CASE
             WHEN dord.c_pcb <> 0 AND dord.c_pcb < 5000
              AND dord.c_pcb NOT IN (450, 600)
              AND regt.c_mdr NOT IN (900, 650)                 THEN 'AGC'
             WHEN regt.c_mdr >= 700                            THEN 'TPG'
             ELSE 'REG'
         END                                                   AS categ,
         dord.aagest AS ex, regt.d_regl AS dat_regl, dord.n_emis AS ordonnance,
         regt.n_regl AS n_regl, ratt.d_emis AS d_emis, dord.c_min AS min_,
         dord.c_mis AS mission, dord.c_prog AS prog, dord.c_act AS action_,
         dord.c_titr AS titre, dord.c_bop AS bop, dord.c_uo AS uo, dord.c_pcb AS pc,
         TO_NUMBER(dord.c_nat) AS nat, regt.c_mdr AS mdr,
         CASE WHEN regt.n_benc IS NULL THEN regt.n_mattir END  AS matric,
         CASE
             WHEN regt.n_benc IS NOT NULL
                 THEN (SELECT b.l_nm1tir FROM DMC.BENC b WHERE b.n_benc = regt.n_benc)
             WHEN regt.n_mattir IS NOT NULL
                 THEN (SELECT b.l_nm1tir FROM DMC.BENE b WHERE b.n_mattir = regt.n_mattir)
         END                                                   AS nom,
         regt.m_regl AS m_regl, ratt.d_eche AS d_eche, ratt.l_ref1 AS objet
  FROM   DMC.REGT regt
  JOIN   DMC.RATT ratt   ON ratt.c_orig = regt.c_orig AND ratt.n_emis = regt.n_emis
  JOIN   DMC.DORD dord   ON dord.c_orig = ratt.c_orig AND dord.n_emis = ratt.n_emis
  JOIN   DMC.P_PCB p_pcb ON p_pcb.c_pcb = dord.c_pcb
  CROSS  JOIN p
  WHERE  regt.m_regl > 0
  AND    regt.c_orig = 'B'
  AND    regt.d_regl >= p.d_debut
  AND    regt.d_regl <  p.d_fin + 1
),
numerote AS (
  SELECT x.*,
         ROW_NUMBER() OVER (
           PARTITION BY x.type, x.type_1, x.categ, x.ex, x.dat_regl, x.ordonnance, x.n_regl,
                        x.d_emis, x.min_, x.mission, x.prog, x.action_, x.titre, x.bop,
                        x.uo, x.nat, x.matric, x.nom, x.m_regl, x.d_eche
           ORDER BY x.mdr, x.pc) AS rang
  FROM   xrgv x
),
fl AS (
  SELECT n.*,
         TRUNC(n.nat / 1000) AS nat3, TRUNC(n.nat / 100) AS nat4,
         EXTRACT(MONTH FROM n.dat_regl) AS mois,
         CASE
           WHEN n.categ NOT IN ('REG', 'TPG') OR n.mdr >= 700 THEN NULL
           WHEN n.type = 'ANT' THEN
             CASE n.titre
               WHEN 1 THEN 'C'
               WHEN 2 THEN CASE
                             WHEN n.nat IN (669101, 664905, 664904, 661905, 661904, 661903, 661902, 661901) THEN 'B'
                             WHEN TRUNC(n.nat / 1000) = 661 THEN 'A'
                             ELSE 'B2' END
               WHEN 3 THEN 'D'
               WHEN 4 THEN CASE
                             WHEN TRUNC(n.nat / 100) = 6451 THEN 'E'
                             WHEN TRUNC(n.nat / 1000) = 631 THEN 'F'
                             WHEN TRUNC(n.nat / 1000) = 646 OR TRUNC(n.nat / 100) = 6454 THEN 'G'
                             ELSE 'H' END
               WHEN 5 THEN 'I'
               WHEN 6 THEN 'M'
             END
           ELSE
             CASE n.titre
               WHEN 1 THEN 'S'
               WHEN 2 THEN CASE
                             WHEN TRUNC(n.nat / 1000) IN (669, 663) OR n.nat IN (661103, 661107) THEN 'O'
                           END
               WHEN 3 THEN CASE
                             WHEN TRUNC(n.nat / 1000) = 611 THEN 'Y'
                             WHEN TRUNC(n.nat / 1000) = 612 THEN 'X'
                             ELSE 'Z' END
               WHEN 4 THEN CASE
                             WHEN TRUNC(n.nat / 100) = 6451 THEN 'AA'
                             WHEN TRUNC(n.nat / 1000) = 631 THEN 'AB'
                             WHEN TRUNC(n.nat / 1000) = 646 THEN 'AC'
                             WHEN TRUNC(n.nat / 1000) = 648 THEN 'AE'
                             ELSE 'AG' END
               WHEN 5 THEN 'AH'
               WHEN 6 THEN 'AK2'
             END
         END AS code,
         CASE
           WHEN n.categ NOT IN ('REG', 'TPG') THEN 'Agence comptable (AGC)'
           WHEN n.mdr >= 700 THEN 'Mode de reglement 700 et plus'
           WHEN NVL(n.type, 'EX') <> 'ANT' AND n.titre = 2
            AND NOT (TRUNC(n.nat / 1000) IN (669, 663) OR n.nat IN (661103, 661107))
                THEN 'Solde courante (depenses manuelles)'
           WHEN n.titre NOT BETWEEN 1 AND 6 THEN 'Titre hors 1 a 6'
         END AS motif_hors_srot
  FROM   numerote n
  WHERE  n.rang = 1
)
SELECT code, mois, COUNT(*) AS nb_lignes, SUM(m_regl) AS montant
FROM   fl
WHERE  code IS NOT NULL
GROUP  BY code, mois
ORDER  BY code, mois;


-- @@R2 = Hors SROT, par motif et par mois
WITH p AS (
  SELECT TO_DATE('01/01/2025','DD/MM/YYYY') AS d_debut,
         TO_DATE('30/11/2025','DD/MM/YYYY') AS d_fin
  FROM   dual
),
xrgv AS (
  SELECT CASE
             WHEN dord.aagest < EXTRACT(YEAR FROM regt.d_regl) THEN 'ANT'
             WHEN dord.aagest = EXTRACT(YEAR FROM regt.d_regl) THEN 'EX'
         END                                                   AS type,
         CASE WHEN dord.c_titr = 5 THEN 'INV' ELSE 'FCT' END   AS type_1,
         CASE
             WHEN dord.c_pcb <> 0 AND dord.c_pcb < 5000
              AND dord.c_pcb NOT IN (450, 600)
              AND regt.c_mdr NOT IN (900, 650)                 THEN 'AGC'
             WHEN regt.c_mdr >= 700                            THEN 'TPG'
             ELSE 'REG'
         END                                                   AS categ,
         dord.aagest AS ex, regt.d_regl AS dat_regl, dord.n_emis AS ordonnance,
         regt.n_regl AS n_regl, ratt.d_emis AS d_emis, dord.c_min AS min_,
         dord.c_mis AS mission, dord.c_prog AS prog, dord.c_act AS action_,
         dord.c_titr AS titre, dord.c_bop AS bop, dord.c_uo AS uo, dord.c_pcb AS pc,
         TO_NUMBER(dord.c_nat) AS nat, regt.c_mdr AS mdr,
         CASE WHEN regt.n_benc IS NULL THEN regt.n_mattir END  AS matric,
         CASE
             WHEN regt.n_benc IS NOT NULL
                 THEN (SELECT b.l_nm1tir FROM DMC.BENC b WHERE b.n_benc = regt.n_benc)
             WHEN regt.n_mattir IS NOT NULL
                 THEN (SELECT b.l_nm1tir FROM DMC.BENE b WHERE b.n_mattir = regt.n_mattir)
         END                                                   AS nom,
         regt.m_regl AS m_regl, ratt.d_eche AS d_eche, ratt.l_ref1 AS objet
  FROM   DMC.REGT regt
  JOIN   DMC.RATT ratt   ON ratt.c_orig = regt.c_orig AND ratt.n_emis = regt.n_emis
  JOIN   DMC.DORD dord   ON dord.c_orig = ratt.c_orig AND dord.n_emis = ratt.n_emis
  JOIN   DMC.P_PCB p_pcb ON p_pcb.c_pcb = dord.c_pcb
  CROSS  JOIN p
  WHERE  regt.m_regl > 0
  AND    regt.c_orig = 'B'
  AND    regt.d_regl >= p.d_debut
  AND    regt.d_regl <  p.d_fin + 1
),
numerote AS (
  SELECT x.*,
         ROW_NUMBER() OVER (
           PARTITION BY x.type, x.type_1, x.categ, x.ex, x.dat_regl, x.ordonnance, x.n_regl,
                        x.d_emis, x.min_, x.mission, x.prog, x.action_, x.titre, x.bop,
                        x.uo, x.nat, x.matric, x.nom, x.m_regl, x.d_eche
           ORDER BY x.mdr, x.pc) AS rang
  FROM   xrgv x
),
fl AS (
  SELECT n.*,
         TRUNC(n.nat / 1000) AS nat3, TRUNC(n.nat / 100) AS nat4,
         EXTRACT(MONTH FROM n.dat_regl) AS mois,
         CASE
           WHEN n.categ NOT IN ('REG', 'TPG') OR n.mdr >= 700 THEN NULL
           WHEN n.type = 'ANT' THEN
             CASE n.titre
               WHEN 1 THEN 'C'
               WHEN 2 THEN CASE
                             WHEN n.nat IN (669101, 664905, 664904, 661905, 661904, 661903, 661902, 661901) THEN 'B'
                             WHEN TRUNC(n.nat / 1000) = 661 THEN 'A'
                             ELSE 'B2' END
               WHEN 3 THEN 'D'
               WHEN 4 THEN CASE
                             WHEN TRUNC(n.nat / 100) = 6451 THEN 'E'
                             WHEN TRUNC(n.nat / 1000) = 631 THEN 'F'
                             WHEN TRUNC(n.nat / 1000) = 646 OR TRUNC(n.nat / 100) = 6454 THEN 'G'
                             ELSE 'H' END
               WHEN 5 THEN 'I'
               WHEN 6 THEN 'M'
             END
           ELSE
             CASE n.titre
               WHEN 1 THEN 'S'
               WHEN 2 THEN CASE
                             WHEN TRUNC(n.nat / 1000) IN (669, 663) OR n.nat IN (661103, 661107) THEN 'O'
                           END
               WHEN 3 THEN CASE
                             WHEN TRUNC(n.nat / 1000) = 611 THEN 'Y'
                             WHEN TRUNC(n.nat / 1000) = 612 THEN 'X'
                             ELSE 'Z' END
               WHEN 4 THEN CASE
                             WHEN TRUNC(n.nat / 100) = 6451 THEN 'AA'
                             WHEN TRUNC(n.nat / 1000) = 631 THEN 'AB'
                             WHEN TRUNC(n.nat / 1000) = 646 THEN 'AC'
                             WHEN TRUNC(n.nat / 1000) = 648 THEN 'AE'
                             ELSE 'AG' END
               WHEN 5 THEN 'AH'
               WHEN 6 THEN 'AK2'
             END
         END AS code,
         CASE
           WHEN n.categ NOT IN ('REG', 'TPG') THEN 'Agence comptable (AGC)'
           WHEN n.mdr >= 700 THEN 'Mode de reglement 700 et plus'
           WHEN NVL(n.type, 'EX') <> 'ANT' AND n.titre = 2
            AND NOT (TRUNC(n.nat / 1000) IN (669, 663) OR n.nat IN (661103, 661107))
                THEN 'Solde courante (depenses manuelles)'
           WHEN n.titre NOT BETWEEN 1 AND 6 THEN 'Titre hors 1 a 6'
         END AS motif_hors_srot
  FROM   numerote n
  WHERE  n.rang = 1
)
SELECT motif_hors_srot, mois, COUNT(*) AS nb_lignes, SUM(m_regl) AS montant
FROM   fl
WHERE  code IS NULL
GROUP  BY motif_hors_srot, mois
ORDER  BY motif_hors_srot, mois;


-- @@R3 = Groupes du RD Model (catégorie × type × mois × titre × nature × mode), avec leur code
-- Doit donner 2 338 groupes en 2025, comme la feuille Règlements (Ordonnances).
WITH p AS (
  SELECT TO_DATE('01/01/2025','DD/MM/YYYY') AS d_debut,
         TO_DATE('30/11/2025','DD/MM/YYYY') AS d_fin
  FROM   dual
),
xrgv AS (
  SELECT CASE
             WHEN dord.aagest < EXTRACT(YEAR FROM regt.d_regl) THEN 'ANT'
             WHEN dord.aagest = EXTRACT(YEAR FROM regt.d_regl) THEN 'EX'
         END                                                   AS type,
         CASE WHEN dord.c_titr = 5 THEN 'INV' ELSE 'FCT' END   AS type_1,
         CASE
             WHEN dord.c_pcb <> 0 AND dord.c_pcb < 5000
              AND dord.c_pcb NOT IN (450, 600)
              AND regt.c_mdr NOT IN (900, 650)                 THEN 'AGC'
             WHEN regt.c_mdr >= 700                            THEN 'TPG'
             ELSE 'REG'
         END                                                   AS categ,
         dord.aagest AS ex, regt.d_regl AS dat_regl, dord.n_emis AS ordonnance,
         regt.n_regl AS n_regl, ratt.d_emis AS d_emis, dord.c_min AS min_,
         dord.c_mis AS mission, dord.c_prog AS prog, dord.c_act AS action_,
         dord.c_titr AS titre, dord.c_bop AS bop, dord.c_uo AS uo, dord.c_pcb AS pc,
         TO_NUMBER(dord.c_nat) AS nat, regt.c_mdr AS mdr,
         CASE WHEN regt.n_benc IS NULL THEN regt.n_mattir END  AS matric,
         CASE
             WHEN regt.n_benc IS NOT NULL
                 THEN (SELECT b.l_nm1tir FROM DMC.BENC b WHERE b.n_benc = regt.n_benc)
             WHEN regt.n_mattir IS NOT NULL
                 THEN (SELECT b.l_nm1tir FROM DMC.BENE b WHERE b.n_mattir = regt.n_mattir)
         END                                                   AS nom,
         regt.m_regl AS m_regl, ratt.d_eche AS d_eche, ratt.l_ref1 AS objet
  FROM   DMC.REGT regt
  JOIN   DMC.RATT ratt   ON ratt.c_orig = regt.c_orig AND ratt.n_emis = regt.n_emis
  JOIN   DMC.DORD dord   ON dord.c_orig = ratt.c_orig AND dord.n_emis = ratt.n_emis
  JOIN   DMC.P_PCB p_pcb ON p_pcb.c_pcb = dord.c_pcb
  CROSS  JOIN p
  WHERE  regt.m_regl > 0
  AND    regt.c_orig = 'B'
  AND    regt.d_regl >= p.d_debut
  AND    regt.d_regl <  p.d_fin + 1
),
numerote AS (
  SELECT x.*,
         ROW_NUMBER() OVER (
           PARTITION BY x.type, x.type_1, x.categ, x.ex, x.dat_regl, x.ordonnance, x.n_regl,
                        x.d_emis, x.min_, x.mission, x.prog, x.action_, x.titre, x.bop,
                        x.uo, x.nat, x.matric, x.nom, x.m_regl, x.d_eche
           ORDER BY x.mdr, x.pc) AS rang
  FROM   xrgv x
),
fl AS (
  SELECT n.*,
         TRUNC(n.nat / 1000) AS nat3, TRUNC(n.nat / 100) AS nat4,
         EXTRACT(MONTH FROM n.dat_regl) AS mois,
         CASE
           WHEN n.categ NOT IN ('REG', 'TPG') OR n.mdr >= 700 THEN NULL
           WHEN n.type = 'ANT' THEN
             CASE n.titre
               WHEN 1 THEN 'C'
               WHEN 2 THEN CASE
                             WHEN n.nat IN (669101, 664905, 664904, 661905, 661904, 661903, 661902, 661901) THEN 'B'
                             WHEN TRUNC(n.nat / 1000) = 661 THEN 'A'
                             ELSE 'B2' END
               WHEN 3 THEN 'D'
               WHEN 4 THEN CASE
                             WHEN TRUNC(n.nat / 100) = 6451 THEN 'E'
                             WHEN TRUNC(n.nat / 1000) = 631 THEN 'F'
                             WHEN TRUNC(n.nat / 1000) = 646 OR TRUNC(n.nat / 100) = 6454 THEN 'G'
                             ELSE 'H' END
               WHEN 5 THEN 'I'
               WHEN 6 THEN 'M'
             END
           ELSE
             CASE n.titre
               WHEN 1 THEN 'S'
               WHEN 2 THEN CASE
                             WHEN TRUNC(n.nat / 1000) IN (669, 663) OR n.nat IN (661103, 661107) THEN 'O'
                           END
               WHEN 3 THEN CASE
                             WHEN TRUNC(n.nat / 1000) = 611 THEN 'Y'
                             WHEN TRUNC(n.nat / 1000) = 612 THEN 'X'
                             ELSE 'Z' END
               WHEN 4 THEN CASE
                             WHEN TRUNC(n.nat / 100) = 6451 THEN 'AA'
                             WHEN TRUNC(n.nat / 1000) = 631 THEN 'AB'
                             WHEN TRUNC(n.nat / 1000) = 646 THEN 'AC'
                             WHEN TRUNC(n.nat / 1000) = 648 THEN 'AE'
                             ELSE 'AG' END
               WHEN 5 THEN 'AH'
               WHEN 6 THEN 'AK2'
             END
         END AS code,
         CASE
           WHEN n.categ NOT IN ('REG', 'TPG') THEN 'Agence comptable (AGC)'
           WHEN n.mdr >= 700 THEN 'Mode de reglement 700 et plus'
           WHEN NVL(n.type, 'EX') <> 'ANT' AND n.titre = 2
            AND NOT (TRUNC(n.nat / 1000) IN (669, 663) OR n.nat IN (661103, 661107))
                THEN 'Solde courante (depenses manuelles)'
           WHEN n.titre NOT BETWEEN 1 AND 6 THEN 'Titre hors 1 a 6'
         END AS motif_hors_srot
  FROM   numerote n
  WHERE  n.rang = 1
)
SELECT categ, type, mois, titre, nat, mdr, SUM(m_regl) AS montant, MAX(code) AS code
FROM   fl
GROUP  BY categ, type, mois, titre, nat, mdr
ORDER  BY categ, type, mois, titre, nat, mdr;


-- @@R4 = Détail d'une cellule SROT · ligne Z (autres biens et services), mars
-- Ce que montre le clic sur la cellule. Attendu 2025 : 4 114 604 858.
WITH p AS (
  SELECT TO_DATE('01/01/2025','DD/MM/YYYY') AS d_debut,
         TO_DATE('30/11/2025','DD/MM/YYYY') AS d_fin
  FROM   dual
),
xrgv AS (
  SELECT CASE
             WHEN dord.aagest < EXTRACT(YEAR FROM regt.d_regl) THEN 'ANT'
             WHEN dord.aagest = EXTRACT(YEAR FROM regt.d_regl) THEN 'EX'
         END                                                   AS type,
         CASE WHEN dord.c_titr = 5 THEN 'INV' ELSE 'FCT' END   AS type_1,
         CASE
             WHEN dord.c_pcb <> 0 AND dord.c_pcb < 5000
              AND dord.c_pcb NOT IN (450, 600)
              AND regt.c_mdr NOT IN (900, 650)                 THEN 'AGC'
             WHEN regt.c_mdr >= 700                            THEN 'TPG'
             ELSE 'REG'
         END                                                   AS categ,
         dord.aagest AS ex, regt.d_regl AS dat_regl, dord.n_emis AS ordonnance,
         regt.n_regl AS n_regl, ratt.d_emis AS d_emis, dord.c_min AS min_,
         dord.c_mis AS mission, dord.c_prog AS prog, dord.c_act AS action_,
         dord.c_titr AS titre, dord.c_bop AS bop, dord.c_uo AS uo, dord.c_pcb AS pc,
         TO_NUMBER(dord.c_nat) AS nat, regt.c_mdr AS mdr,
         CASE WHEN regt.n_benc IS NULL THEN regt.n_mattir END  AS matric,
         CASE
             WHEN regt.n_benc IS NOT NULL
                 THEN (SELECT b.l_nm1tir FROM DMC.BENC b WHERE b.n_benc = regt.n_benc)
             WHEN regt.n_mattir IS NOT NULL
                 THEN (SELECT b.l_nm1tir FROM DMC.BENE b WHERE b.n_mattir = regt.n_mattir)
         END                                                   AS nom,
         regt.m_regl AS m_regl, ratt.d_eche AS d_eche, ratt.l_ref1 AS objet
  FROM   DMC.REGT regt
  JOIN   DMC.RATT ratt   ON ratt.c_orig = regt.c_orig AND ratt.n_emis = regt.n_emis
  JOIN   DMC.DORD dord   ON dord.c_orig = ratt.c_orig AND dord.n_emis = ratt.n_emis
  JOIN   DMC.P_PCB p_pcb ON p_pcb.c_pcb = dord.c_pcb
  CROSS  JOIN p
  WHERE  regt.m_regl > 0
  AND    regt.c_orig = 'B'
  AND    regt.d_regl >= p.d_debut
  AND    regt.d_regl <  p.d_fin + 1
),
numerote AS (
  SELECT x.*,
         ROW_NUMBER() OVER (
           PARTITION BY x.type, x.type_1, x.categ, x.ex, x.dat_regl, x.ordonnance, x.n_regl,
                        x.d_emis, x.min_, x.mission, x.prog, x.action_, x.titre, x.bop,
                        x.uo, x.nat, x.matric, x.nom, x.m_regl, x.d_eche
           ORDER BY x.mdr, x.pc) AS rang
  FROM   xrgv x
),
fl AS (
  SELECT n.*,
         TRUNC(n.nat / 1000) AS nat3, TRUNC(n.nat / 100) AS nat4,
         EXTRACT(MONTH FROM n.dat_regl) AS mois,
         CASE
           WHEN n.categ NOT IN ('REG', 'TPG') OR n.mdr >= 700 THEN NULL
           WHEN n.type = 'ANT' THEN
             CASE n.titre
               WHEN 1 THEN 'C'
               WHEN 2 THEN CASE
                             WHEN n.nat IN (669101, 664905, 664904, 661905, 661904, 661903, 661902, 661901) THEN 'B'
                             WHEN TRUNC(n.nat / 1000) = 661 THEN 'A'
                             ELSE 'B2' END
               WHEN 3 THEN 'D'
               WHEN 4 THEN CASE
                             WHEN TRUNC(n.nat / 100) = 6451 THEN 'E'
                             WHEN TRUNC(n.nat / 1000) = 631 THEN 'F'
                             WHEN TRUNC(n.nat / 1000) = 646 OR TRUNC(n.nat / 100) = 6454 THEN 'G'
                             ELSE 'H' END
               WHEN 5 THEN 'I'
               WHEN 6 THEN 'M'
             END
           ELSE
             CASE n.titre
               WHEN 1 THEN 'S'
               WHEN 2 THEN CASE
                             WHEN TRUNC(n.nat / 1000) IN (669, 663) OR n.nat IN (661103, 661107) THEN 'O'
                           END
               WHEN 3 THEN CASE
                             WHEN TRUNC(n.nat / 1000) = 611 THEN 'Y'
                             WHEN TRUNC(n.nat / 1000) = 612 THEN 'X'
                             ELSE 'Z' END
               WHEN 4 THEN CASE
                             WHEN TRUNC(n.nat / 100) = 6451 THEN 'AA'
                             WHEN TRUNC(n.nat / 1000) = 631 THEN 'AB'
                             WHEN TRUNC(n.nat / 1000) = 646 THEN 'AC'
                             WHEN TRUNC(n.nat / 1000) = 648 THEN 'AE'
                             ELSE 'AG' END
               WHEN 5 THEN 'AH'
               WHEN 6 THEN 'AK2'
             END
         END AS code,
         CASE
           WHEN n.categ NOT IN ('REG', 'TPG') THEN 'Agence comptable (AGC)'
           WHEN n.mdr >= 700 THEN 'Mode de reglement 700 et plus'
           WHEN NVL(n.type, 'EX') <> 'ANT' AND n.titre = 2
            AND NOT (TRUNC(n.nat / 1000) IN (669, 663) OR n.nat IN (661103, 661107))
                THEN 'Solde courante (depenses manuelles)'
           WHEN n.titre NOT BETWEEN 1 AND 6 THEN 'Titre hors 1 a 6'
         END AS motif_hors_srot
  FROM   numerote n
  WHERE  n.rang = 1
)
SELECT dat_regl, ordonnance, n_regl, type, titre, nat, mdr, pc, nom, objet, m_regl
FROM   fl
WHERE  code = 'Z' AND mois = 3
ORDER  BY m_regl DESC;


-- @@R5 = Les doublons écartés (19 lignes en 2025)
WITH p AS (
  SELECT TO_DATE('01/01/2025','DD/MM/YYYY') AS d_debut,
         TO_DATE('30/11/2025','DD/MM/YYYY') AS d_fin
  FROM   dual
),
xrgv AS (
  SELECT CASE
             WHEN dord.aagest < EXTRACT(YEAR FROM regt.d_regl) THEN 'ANT'
             WHEN dord.aagest = EXTRACT(YEAR FROM regt.d_regl) THEN 'EX'
         END                                                   AS type,
         CASE WHEN dord.c_titr = 5 THEN 'INV' ELSE 'FCT' END   AS type_1,
         CASE
             WHEN dord.c_pcb <> 0 AND dord.c_pcb < 5000
              AND dord.c_pcb NOT IN (450, 600)
              AND regt.c_mdr NOT IN (900, 650)                 THEN 'AGC'
             WHEN regt.c_mdr >= 700                            THEN 'TPG'
             ELSE 'REG'
         END                                                   AS categ,
         dord.aagest AS ex, regt.d_regl AS dat_regl, dord.n_emis AS ordonnance,
         regt.n_regl AS n_regl, ratt.d_emis AS d_emis, dord.c_min AS min_,
         dord.c_mis AS mission, dord.c_prog AS prog, dord.c_act AS action_,
         dord.c_titr AS titre, dord.c_bop AS bop, dord.c_uo AS uo, dord.c_pcb AS pc,
         TO_NUMBER(dord.c_nat) AS nat, regt.c_mdr AS mdr,
         CASE WHEN regt.n_benc IS NULL THEN regt.n_mattir END  AS matric,
         CASE
             WHEN regt.n_benc IS NOT NULL
                 THEN (SELECT b.l_nm1tir FROM DMC.BENC b WHERE b.n_benc = regt.n_benc)
             WHEN regt.n_mattir IS NOT NULL
                 THEN (SELECT b.l_nm1tir FROM DMC.BENE b WHERE b.n_mattir = regt.n_mattir)
         END                                                   AS nom,
         regt.m_regl AS m_regl, ratt.d_eche AS d_eche, ratt.l_ref1 AS objet
  FROM   DMC.REGT regt
  JOIN   DMC.RATT ratt   ON ratt.c_orig = regt.c_orig AND ratt.n_emis = regt.n_emis
  JOIN   DMC.DORD dord   ON dord.c_orig = ratt.c_orig AND dord.n_emis = ratt.n_emis
  JOIN   DMC.P_PCB p_pcb ON p_pcb.c_pcb = dord.c_pcb
  CROSS  JOIN p
  WHERE  regt.m_regl > 0
  AND    regt.c_orig = 'B'
  AND    regt.d_regl >= p.d_debut
  AND    regt.d_regl <  p.d_fin + 1
),
numerote AS (
  SELECT x.*,
         ROW_NUMBER() OVER (
           PARTITION BY x.type, x.type_1, x.categ, x.ex, x.dat_regl, x.ordonnance, x.n_regl,
                        x.d_emis, x.min_, x.mission, x.prog, x.action_, x.titre, x.bop,
                        x.uo, x.nat, x.matric, x.nom, x.m_regl, x.d_eche
           ORDER BY x.mdr, x.pc) AS rang
  FROM   xrgv x
),
fl AS (
  SELECT n.*,
         TRUNC(n.nat / 1000) AS nat3, TRUNC(n.nat / 100) AS nat4,
         EXTRACT(MONTH FROM n.dat_regl) AS mois,
         CASE
           WHEN n.categ NOT IN ('REG', 'TPG') OR n.mdr >= 700 THEN NULL
           WHEN n.type = 'ANT' THEN
             CASE n.titre
               WHEN 1 THEN 'C'
               WHEN 2 THEN CASE
                             WHEN n.nat IN (669101, 664905, 664904, 661905, 661904, 661903, 661902, 661901) THEN 'B'
                             WHEN TRUNC(n.nat / 1000) = 661 THEN 'A'
                             ELSE 'B2' END
               WHEN 3 THEN 'D'
               WHEN 4 THEN CASE
                             WHEN TRUNC(n.nat / 100) = 6451 THEN 'E'
                             WHEN TRUNC(n.nat / 1000) = 631 THEN 'F'
                             WHEN TRUNC(n.nat / 1000) = 646 OR TRUNC(n.nat / 100) = 6454 THEN 'G'
                             ELSE 'H' END
               WHEN 5 THEN 'I'
               WHEN 6 THEN 'M'
             END
           ELSE
             CASE n.titre
               WHEN 1 THEN 'S'
               WHEN 2 THEN CASE
                             WHEN TRUNC(n.nat / 1000) IN (669, 663) OR n.nat IN (661103, 661107) THEN 'O'
                           END
               WHEN 3 THEN CASE
                             WHEN TRUNC(n.nat / 1000) = 611 THEN 'Y'
                             WHEN TRUNC(n.nat / 1000) = 612 THEN 'X'
                             ELSE 'Z' END
               WHEN 4 THEN CASE
                             WHEN TRUNC(n.nat / 100) = 6451 THEN 'AA'
                             WHEN TRUNC(n.nat / 1000) = 631 THEN 'AB'
                             WHEN TRUNC(n.nat / 1000) = 646 THEN 'AC'
                             WHEN TRUNC(n.nat / 1000) = 648 THEN 'AE'
                             ELSE 'AG' END
               WHEN 5 THEN 'AH'
               WHEN 6 THEN 'AK2'
             END
         END AS code,
         CASE
           WHEN n.categ NOT IN ('REG', 'TPG') THEN 'Agence comptable (AGC)'
           WHEN n.mdr >= 700 THEN 'Mode de reglement 700 et plus'
           WHEN NVL(n.type, 'EX') <> 'ANT' AND n.titre = 2
            AND NOT (TRUNC(n.nat / 1000) IN (669, 663) OR n.nat IN (661103, 661107))
                THEN 'Solde courante (depenses manuelles)'
           WHEN n.titre NOT BETWEEN 1 AND 6 THEN 'Titre hors 1 a 6'
         END AS motif_hors_srot
  FROM   numerote n
  WHERE  n.rang > 1
)
SELECT dat_regl, ordonnance, n_regl, titre, nat, mdr, nom, m_regl
FROM   fl
ORDER  BY dat_regl, ordonnance, n_regl;


-- @@R6 = Effet de la correction de la ligne V (services publics), pour information
-- Natures du titre 3 courant commençant par 6051, 6052 ou 6053 : aujourd'hui en Z.
-- Attendu 2025 : 6 814 667 (août 1 814 667, novembre 5 000 000).
WITH p AS (
  SELECT TO_DATE('01/01/2025','DD/MM/YYYY') AS d_debut,
         TO_DATE('30/11/2025','DD/MM/YYYY') AS d_fin
  FROM   dual
),
xrgv AS (
  SELECT CASE
             WHEN dord.aagest < EXTRACT(YEAR FROM regt.d_regl) THEN 'ANT'
             WHEN dord.aagest = EXTRACT(YEAR FROM regt.d_regl) THEN 'EX'
         END                                                   AS type,
         CASE WHEN dord.c_titr = 5 THEN 'INV' ELSE 'FCT' END   AS type_1,
         CASE
             WHEN dord.c_pcb <> 0 AND dord.c_pcb < 5000
              AND dord.c_pcb NOT IN (450, 600)
              AND regt.c_mdr NOT IN (900, 650)                 THEN 'AGC'
             WHEN regt.c_mdr >= 700                            THEN 'TPG'
             ELSE 'REG'
         END                                                   AS categ,
         dord.aagest AS ex, regt.d_regl AS dat_regl, dord.n_emis AS ordonnance,
         regt.n_regl AS n_regl, ratt.d_emis AS d_emis, dord.c_min AS min_,
         dord.c_mis AS mission, dord.c_prog AS prog, dord.c_act AS action_,
         dord.c_titr AS titre, dord.c_bop AS bop, dord.c_uo AS uo, dord.c_pcb AS pc,
         TO_NUMBER(dord.c_nat) AS nat, regt.c_mdr AS mdr,
         CASE WHEN regt.n_benc IS NULL THEN regt.n_mattir END  AS matric,
         CASE
             WHEN regt.n_benc IS NOT NULL
                 THEN (SELECT b.l_nm1tir FROM DMC.BENC b WHERE b.n_benc = regt.n_benc)
             WHEN regt.n_mattir IS NOT NULL
                 THEN (SELECT b.l_nm1tir FROM DMC.BENE b WHERE b.n_mattir = regt.n_mattir)
         END                                                   AS nom,
         regt.m_regl AS m_regl, ratt.d_eche AS d_eche, ratt.l_ref1 AS objet
  FROM   DMC.REGT regt
  JOIN   DMC.RATT ratt   ON ratt.c_orig = regt.c_orig AND ratt.n_emis = regt.n_emis
  JOIN   DMC.DORD dord   ON dord.c_orig = ratt.c_orig AND dord.n_emis = ratt.n_emis
  JOIN   DMC.P_PCB p_pcb ON p_pcb.c_pcb = dord.c_pcb
  CROSS  JOIN p
  WHERE  regt.m_regl > 0
  AND    regt.c_orig = 'B'
  AND    regt.d_regl >= p.d_debut
  AND    regt.d_regl <  p.d_fin + 1
),
numerote AS (
  SELECT x.*,
         ROW_NUMBER() OVER (
           PARTITION BY x.type, x.type_1, x.categ, x.ex, x.dat_regl, x.ordonnance, x.n_regl,
                        x.d_emis, x.min_, x.mission, x.prog, x.action_, x.titre, x.bop,
                        x.uo, x.nat, x.matric, x.nom, x.m_regl, x.d_eche
           ORDER BY x.mdr, x.pc) AS rang
  FROM   xrgv x
),
fl AS (
  SELECT n.*,
         TRUNC(n.nat / 1000) AS nat3, TRUNC(n.nat / 100) AS nat4,
         EXTRACT(MONTH FROM n.dat_regl) AS mois,
         CASE
           WHEN n.categ NOT IN ('REG', 'TPG') OR n.mdr >= 700 THEN NULL
           WHEN n.type = 'ANT' THEN
             CASE n.titre
               WHEN 1 THEN 'C'
               WHEN 2 THEN CASE
                             WHEN n.nat IN (669101, 664905, 664904, 661905, 661904, 661903, 661902, 661901) THEN 'B'
                             WHEN TRUNC(n.nat / 1000) = 661 THEN 'A'
                             ELSE 'B2' END
               WHEN 3 THEN 'D'
               WHEN 4 THEN CASE
                             WHEN TRUNC(n.nat / 100) = 6451 THEN 'E'
                             WHEN TRUNC(n.nat / 1000) = 631 THEN 'F'
                             WHEN TRUNC(n.nat / 1000) = 646 OR TRUNC(n.nat / 100) = 6454 THEN 'G'
                             ELSE 'H' END
               WHEN 5 THEN 'I'
               WHEN 6 THEN 'M'
             END
           ELSE
             CASE n.titre
               WHEN 1 THEN 'S'
               WHEN 2 THEN CASE
                             WHEN TRUNC(n.nat / 1000) IN (669, 663) OR n.nat IN (661103, 661107) THEN 'O'
                           END
               WHEN 3 THEN CASE
                             WHEN TRUNC(n.nat / 1000) = 611 THEN 'Y'
                             WHEN TRUNC(n.nat / 1000) = 612 THEN 'X'
                             ELSE 'Z' END
               WHEN 4 THEN CASE
                             WHEN TRUNC(n.nat / 100) = 6451 THEN 'AA'
                             WHEN TRUNC(n.nat / 1000) = 631 THEN 'AB'
                             WHEN TRUNC(n.nat / 1000) = 646 THEN 'AC'
                             WHEN TRUNC(n.nat / 1000) = 648 THEN 'AE'
                             ELSE 'AG' END
               WHEN 5 THEN 'AH'
               WHEN 6 THEN 'AK2'
             END
         END AS code,
         CASE
           WHEN n.categ NOT IN ('REG', 'TPG') THEN 'Agence comptable (AGC)'
           WHEN n.mdr >= 700 THEN 'Mode de reglement 700 et plus'
           WHEN NVL(n.type, 'EX') <> 'ANT' AND n.titre = 2
            AND NOT (TRUNC(n.nat / 1000) IN (669, 663) OR n.nat IN (661103, 661107))
                THEN 'Solde courante (depenses manuelles)'
           WHEN n.titre NOT BETWEEN 1 AND 6 THEN 'Titre hors 1 a 6'
         END AS motif_hors_srot
  FROM   numerote n
  WHERE  n.rang = 1
)
SELECT mois, COUNT(*) AS nb_lignes, SUM(m_regl) AS montant
FROM   fl
WHERE  code = 'Z' AND nat4 IN (6051, 6052, 6053)
GROUP  BY mois
ORDER  BY mois;
