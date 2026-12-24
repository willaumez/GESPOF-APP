-- =====================================================================
-- DÉPENSES · AVANCES AU BUDGET (IG, comptes 4701-5 et 4706-1) · requêtes de test
-- Oracle (lecture seule), Navicat. Aucune variable bind ni esperluette.
-- Bloc p en tête de chaque requête : dates et 2 derniers chiffres de l'année.
-- Pour un autre exercice (2023 par exemple) : changer les deux dates ET an ('23').
-- Les références ci-dessous ne valent que pour 2025.
--
-- Source : mêmes SQL que Sql/depenses-avances-budget-etat.sql (4701-5) et
-- depenses-avances-budget-poste.sql (4706-1), réunis. Les opérations R sont lues
-- pour être comptées à part (l'extraction du classeur ne lit que N et B).
-- Règles du RD Model (feuille Avances au Budget, VBA ABCD, Reglements, Titre_AB, TitreAvances) :
--   exercice = EX si les 2 derniers chiffres du compte = ceux de l'année (4701-525), sinon ANT
--   titre = grande nature, mode avance (nature 100 ou moins = 0, grande nature 0 = 0)
--   nature à 2 chiffres ou vide : table ABCD (natures à 6 chiffres de ABCD jamais atteintes)
--   nature à 6 chiffres : règles des règlements, catégorie REG, mode 0
--   titre budgétaire (exécution) : 0 sans code, sinon titre, sinon table de la nature à 2 chiffres
--
-- Références 2025 (COMPTA.xlsx du 28/11/2025, feuille 1 = 4701-5, feuille 1 (2) = 4706-1 vide) :
--   lignes 137 080 · total 61 007 424 472 · N 3 731 lignes · B 133 349 lignes · R 0
--   4701-525 : 136 371 lignes, 28 016 357 996 · 4701-524 : 708 lignes, 32 989 866 476
--   4701-523 : 1 ligne, 1 200 000 · 4706-1 : aucune ligne · groupes 70
--   retenu 32 855 897 804 = I 25 000 000 000 + D 7 028 305 000 + B 827 592 804
--   hors SROT 28 151 526 668 = solde courante 27 707 819 441 + nature absente 443 707 227
--   aucune nature à 2 chiffres en 2025
-- =====================================================================


-- @@A0 = Volumes par famille de comptes, compte et disponibilité
WITH p AS (
  SELECT TO_DATE('01/01/2025','DD/MM/YYYY') AS d_debut,
         TO_DATE('30/11/2025','DD/MM/YYYY') AS d_fin,
         '25'                               AS an
  FROM   dual
),
av AS (
  SELECT regl.c_pca, regl.d_cpta, regl.n_regl, lreg.n_lig AS n_lig_r,
         regl.l_pv AS l_np, dope.c_it, dope.c_nat, dope.c_ref1, dope.c_ref2,
         lreg.m_lig AS m_regl, regl.c_nop, regl.c_modreg AS c_mdr,
         EXTRACT(MONTH FROM regl.d_cpta) AS mois,
         CASE WHEN dope.c_it LIKE '4706-1%' THEN '4706-1 postes' ELSE '4701-5 Etat' END AS famille,
         CASE WHEN SUBSTR(TRIM(dope.c_it), -2) = p.an THEN 'EX' ELSE 'ANT' END AS exercice,
         CASE WHEN REGEXP_LIKE(TRIM(dope.c_nat), '^[0-9]+$') THEN TO_NUMBER(TRIM(dope.c_nat)) END AS nat
  FROM   GTR.DOPE dope
  JOIN   GTR.LREG lreg ON lreg.c_pca = dope.c_pca AND lreg.n_op = dope.n_op
                       AND lreg.n_lig_op = dope.n_lig_op AND lreg.d_cpta = dope.d_cpta
  JOIN   GTR.REGL regl ON regl.c_pca = lreg.c_pca AND regl.n_regl = lreg.n_regl
                       AND regl.d_cpta = lreg.d_cpta
  JOIN   GTR.OPER oper ON oper.c_pca = regl.c_pca AND oper.n_op = regl.n_op
                       AND oper.d_cpta = regl.d_cpta
  JOIN   GTR.GUIC guic ON guic.c_pca = oper.c_pca AND guic.n_sess = oper.n_sess
                       AND guic.d_cpta = oper.d_cpta
  JOIN   GTR.CAIS cais ON cais.c_pca = regl.c_pca AND cais.n_sess = regl.n_sess
                       AND cais.d_cpta = regl.d_cpta
  JOIN   GTR.CONT cont ON cont.n_mattir = oper.n_mattir
  CROSS  JOIN p
  WHERE  dope.c_typ_det = 'D'
  AND   (dope.c_it LIKE '4701-5%' OR dope.c_it LIKE '4706-1%')
  AND    dope.d_cpta >= p.d_debut
  AND    dope.d_cpta <  p.d_fin + 1
  AND    regl.c_nop IN ('N', 'B', 'R')
),
t AS (
  SELECT a.*,
         CASE
           WHEN a.nat IS NULL OR a.nat <= 100 THEN 0
           WHEN TRUNC(a.nat / 10000) = 67 THEN 1
           WHEN TRUNC(a.nat / 10000) = 66 THEN 2
           WHEN TRUNC(a.nat / 10000) IN (60, 61, 62) THEN 3
           WHEN TRUNC(a.nat / 10000) IN (63, 64) THEN 4
           WHEN TRUNC(a.nat / 10000) BETWEEN 20 AND 26 THEN 5
           WHEN TRUNC(a.nat / 10000) = 65 THEN 6
           ELSE 0
         END AS titre
  FROM   av a
),
fl AS (
  SELECT t.*,
         CASE
           WHEN t.c_nop NOT IN ('N', 'B') THEN NULL
           WHEN t.nat IS NULL OR t.nat < 100 THEN
             CASE
               WHEN t.exercice = 'EX' THEN
                 CASE
                   WHEN t.nat = 12 THEN 'AK1'
                   WHEN t.nat = 51 THEN 'X'
                   WHEN t.nat = 53 THEN 'V'
                   WHEN t.nat = 56 THEN 'Y'
                   WHEN t.nat IN (54, 55, 57, 59) THEN 'Z'
                   WHEN t.nat = 61 THEN 'AA'
                   WHEN t.nat = 63 THEN 'AB'
                   WHEN t.nat IN (52, 58, 67, 69) THEN 'AK2'
                   WHEN t.nat IN (71, 72, 79) THEN 'AH'
                 END
               ELSE
                 CASE
                   WHEN t.nat IN (31, 33) THEN 'A'
                   WHEN t.nat IN (41, 42, 44) THEN 'B'
                   WHEN t.nat = 12 THEN 'M'
                   WHEN t.nat IN (51, 53, 56, 54, 55, 57, 59) THEN 'D'
                   WHEN t.nat = 61 THEN 'E'
                   WHEN t.nat = 63 THEN 'F'
                   WHEN t.nat IN (52, 58, 67, 69) THEN 'M'
                   WHEN t.nat IN (71, 72, 79) THEN 'I'
                 END
             END
           WHEN t.exercice = 'ANT' THEN
             CASE t.titre
               WHEN 1 THEN 'C'
               WHEN 2 THEN CASE
                             WHEN t.nat IN (669101, 664905, 664904, 661905, 661904, 661903, 661902, 661901) THEN 'B'
                             WHEN TRUNC(t.nat / 1000) = 661 THEN 'A'
                             ELSE 'B2' END
               WHEN 3 THEN 'D'
               WHEN 4 THEN CASE
                             WHEN TRUNC(t.nat / 100) = 6451 THEN 'E'
                             WHEN TRUNC(t.nat / 1000) = 631 THEN 'F'
                             WHEN TRUNC(t.nat / 1000) = 646 OR TRUNC(t.nat / 100) = 6454 THEN 'G'
                             ELSE 'H' END
               WHEN 5 THEN 'I'
               WHEN 6 THEN 'M'
             END
           ELSE
             CASE t.titre
               WHEN 1 THEN 'S'
               WHEN 2 THEN CASE
                             WHEN TRUNC(t.nat / 1000) IN (669, 663) OR t.nat IN (661103, 661107) THEN 'O'
                           END
               WHEN 3 THEN CASE
                             WHEN TRUNC(t.nat / 1000) = 611 THEN 'Y'
                             WHEN TRUNC(t.nat / 1000) = 612 THEN 'X'
                             ELSE 'Z' END
               WHEN 4 THEN CASE
                             WHEN TRUNC(t.nat / 100) = 6451 THEN 'AA'
                             WHEN TRUNC(t.nat / 1000) = 631 THEN 'AB'
                             WHEN TRUNC(t.nat / 1000) = 646 THEN 'AC'
                             WHEN TRUNC(t.nat / 1000) = 648 THEN 'AE'
                             ELSE 'AG' END
               WHEN 5 THEN 'AH'
               WHEN 6 THEN 'AK2'
             END
         END AS code
  FROM   t
),
res AS (
  SELECT f.*,
         CASE
           WHEN f.code IS NOT NULL THEN NULL
           WHEN f.c_nop NOT IN ('N', 'B') THEN 'Operation d''ordre'
           WHEN f.nat IS NULL THEN 'Nature absente'
           WHEN f.nat >= 100 AND f.exercice = 'EX' AND f.titre = 2 THEN 'Solde courante (depenses manuelles)'
           WHEN f.nat < 100 AND f.exercice = 'EX' AND f.nat IN (31, 33, 41, 42, 44) THEN 'Solde ou MONP de l''exercice (depenses manuelles)'
           WHEN f.nat >= 100 AND f.titre = 0 THEN 'Titre inconnu'
           ELSE 'A classer'
         END AS motif,
         CASE
           WHEN f.code IS NULL THEN 0
           WHEN f.titre <> 0 THEN f.titre
           WHEN f.nat IN (44, 41) THEN 2
           WHEN f.nat IN (54, 55, 57, 59, 56, 51, 53) THEN 3
           WHEN f.nat IN (63, 61) THEN 4
           WHEN f.nat IN (71, 72, 79) THEN 5
           WHEN f.nat IN (52, 58, 67, 69, 12) THEN 6
           ELSE 0
         END AS titre_bud
  FROM   fl f
)
SELECT famille, c_it, c_nop, COUNT(*) AS nb_lignes, SUM(m_regl) AS montant
FROM   res
GROUP  BY famille, c_it, c_nop
ORDER  BY famille, c_it, c_nop;


-- @@A1 = Montant par ligne SROT et par mois (ce que la chaîne doit reporter)
-- Attendu 2025 : I mars 25 000 000 000 · D janv 1 320 205 000, févr 3 701 600 000,
-- mars 1 006 250 000, avr 1 000 250 000 · B 827 592 804 sur l'année
WITH p AS (
  SELECT TO_DATE('01/01/2025','DD/MM/YYYY') AS d_debut,
         TO_DATE('30/11/2025','DD/MM/YYYY') AS d_fin,
         '25'                               AS an
  FROM   dual
),
av AS (
  SELECT regl.c_pca, regl.d_cpta, regl.n_regl, lreg.n_lig AS n_lig_r,
         regl.l_pv AS l_np, dope.c_it, dope.c_nat, dope.c_ref1, dope.c_ref2,
         lreg.m_lig AS m_regl, regl.c_nop, regl.c_modreg AS c_mdr,
         EXTRACT(MONTH FROM regl.d_cpta) AS mois,
         CASE WHEN dope.c_it LIKE '4706-1%' THEN '4706-1 postes' ELSE '4701-5 Etat' END AS famille,
         CASE WHEN SUBSTR(TRIM(dope.c_it), -2) = p.an THEN 'EX' ELSE 'ANT' END AS exercice,
         CASE WHEN REGEXP_LIKE(TRIM(dope.c_nat), '^[0-9]+$') THEN TO_NUMBER(TRIM(dope.c_nat)) END AS nat
  FROM   GTR.DOPE dope
  JOIN   GTR.LREG lreg ON lreg.c_pca = dope.c_pca AND lreg.n_op = dope.n_op
                       AND lreg.n_lig_op = dope.n_lig_op AND lreg.d_cpta = dope.d_cpta
  JOIN   GTR.REGL regl ON regl.c_pca = lreg.c_pca AND regl.n_regl = lreg.n_regl
                       AND regl.d_cpta = lreg.d_cpta
  JOIN   GTR.OPER oper ON oper.c_pca = regl.c_pca AND oper.n_op = regl.n_op
                       AND oper.d_cpta = regl.d_cpta
  JOIN   GTR.GUIC guic ON guic.c_pca = oper.c_pca AND guic.n_sess = oper.n_sess
                       AND guic.d_cpta = oper.d_cpta
  JOIN   GTR.CAIS cais ON cais.c_pca = regl.c_pca AND cais.n_sess = regl.n_sess
                       AND cais.d_cpta = regl.d_cpta
  JOIN   GTR.CONT cont ON cont.n_mattir = oper.n_mattir
  CROSS  JOIN p
  WHERE  dope.c_typ_det = 'D'
  AND   (dope.c_it LIKE '4701-5%' OR dope.c_it LIKE '4706-1%')
  AND    dope.d_cpta >= p.d_debut
  AND    dope.d_cpta <  p.d_fin + 1
  AND    regl.c_nop IN ('N', 'B', 'R')
),
t AS (
  SELECT a.*,
         CASE
           WHEN a.nat IS NULL OR a.nat <= 100 THEN 0
           WHEN TRUNC(a.nat / 10000) = 67 THEN 1
           WHEN TRUNC(a.nat / 10000) = 66 THEN 2
           WHEN TRUNC(a.nat / 10000) IN (60, 61, 62) THEN 3
           WHEN TRUNC(a.nat / 10000) IN (63, 64) THEN 4
           WHEN TRUNC(a.nat / 10000) BETWEEN 20 AND 26 THEN 5
           WHEN TRUNC(a.nat / 10000) = 65 THEN 6
           ELSE 0
         END AS titre
  FROM   av a
),
fl AS (
  SELECT t.*,
         CASE
           WHEN t.c_nop NOT IN ('N', 'B') THEN NULL
           WHEN t.nat IS NULL OR t.nat < 100 THEN
             CASE
               WHEN t.exercice = 'EX' THEN
                 CASE
                   WHEN t.nat = 12 THEN 'AK1'
                   WHEN t.nat = 51 THEN 'X'
                   WHEN t.nat = 53 THEN 'V'
                   WHEN t.nat = 56 THEN 'Y'
                   WHEN t.nat IN (54, 55, 57, 59) THEN 'Z'
                   WHEN t.nat = 61 THEN 'AA'
                   WHEN t.nat = 63 THEN 'AB'
                   WHEN t.nat IN (52, 58, 67, 69) THEN 'AK2'
                   WHEN t.nat IN (71, 72, 79) THEN 'AH'
                 END
               ELSE
                 CASE
                   WHEN t.nat IN (31, 33) THEN 'A'
                   WHEN t.nat IN (41, 42, 44) THEN 'B'
                   WHEN t.nat = 12 THEN 'M'
                   WHEN t.nat IN (51, 53, 56, 54, 55, 57, 59) THEN 'D'
                   WHEN t.nat = 61 THEN 'E'
                   WHEN t.nat = 63 THEN 'F'
                   WHEN t.nat IN (52, 58, 67, 69) THEN 'M'
                   WHEN t.nat IN (71, 72, 79) THEN 'I'
                 END
             END
           WHEN t.exercice = 'ANT' THEN
             CASE t.titre
               WHEN 1 THEN 'C'
               WHEN 2 THEN CASE
                             WHEN t.nat IN (669101, 664905, 664904, 661905, 661904, 661903, 661902, 661901) THEN 'B'
                             WHEN TRUNC(t.nat / 1000) = 661 THEN 'A'
                             ELSE 'B2' END
               WHEN 3 THEN 'D'
               WHEN 4 THEN CASE
                             WHEN TRUNC(t.nat / 100) = 6451 THEN 'E'
                             WHEN TRUNC(t.nat / 1000) = 631 THEN 'F'
                             WHEN TRUNC(t.nat / 1000) = 646 OR TRUNC(t.nat / 100) = 6454 THEN 'G'
                             ELSE 'H' END
               WHEN 5 THEN 'I'
               WHEN 6 THEN 'M'
             END
           ELSE
             CASE t.titre
               WHEN 1 THEN 'S'
               WHEN 2 THEN CASE
                             WHEN TRUNC(t.nat / 1000) IN (669, 663) OR t.nat IN (661103, 661107) THEN 'O'
                           END
               WHEN 3 THEN CASE
                             WHEN TRUNC(t.nat / 1000) = 611 THEN 'Y'
                             WHEN TRUNC(t.nat / 1000) = 612 THEN 'X'
                             ELSE 'Z' END
               WHEN 4 THEN CASE
                             WHEN TRUNC(t.nat / 100) = 6451 THEN 'AA'
                             WHEN TRUNC(t.nat / 1000) = 631 THEN 'AB'
                             WHEN TRUNC(t.nat / 1000) = 646 THEN 'AC'
                             WHEN TRUNC(t.nat / 1000) = 648 THEN 'AE'
                             ELSE 'AG' END
               WHEN 5 THEN 'AH'
               WHEN 6 THEN 'AK2'
             END
         END AS code
  FROM   t
),
res AS (
  SELECT f.*,
         CASE
           WHEN f.code IS NOT NULL THEN NULL
           WHEN f.c_nop NOT IN ('N', 'B') THEN 'Operation d''ordre'
           WHEN f.nat IS NULL THEN 'Nature absente'
           WHEN f.nat >= 100 AND f.exercice = 'EX' AND f.titre = 2 THEN 'Solde courante (depenses manuelles)'
           WHEN f.nat < 100 AND f.exercice = 'EX' AND f.nat IN (31, 33, 41, 42, 44) THEN 'Solde ou MONP de l''exercice (depenses manuelles)'
           WHEN f.nat >= 100 AND f.titre = 0 THEN 'Titre inconnu'
           ELSE 'A classer'
         END AS motif,
         CASE
           WHEN f.code IS NULL THEN 0
           WHEN f.titre <> 0 THEN f.titre
           WHEN f.nat IN (44, 41) THEN 2
           WHEN f.nat IN (54, 55, 57, 59, 56, 51, 53) THEN 3
           WHEN f.nat IN (63, 61) THEN 4
           WHEN f.nat IN (71, 72, 79) THEN 5
           WHEN f.nat IN (52, 58, 67, 69, 12) THEN 6
           ELSE 0
         END AS titre_bud
  FROM   fl f
)
SELECT code, mois, COUNT(*) AS nb_lignes, SUM(m_regl) AS montant
FROM   res
WHERE  code IS NOT NULL
GROUP  BY code, mois
ORDER  BY code, mois;


-- @@A2 = Hors SROT par motif et par mois
WITH p AS (
  SELECT TO_DATE('01/01/2025','DD/MM/YYYY') AS d_debut,
         TO_DATE('30/11/2025','DD/MM/YYYY') AS d_fin,
         '25'                               AS an
  FROM   dual
),
av AS (
  SELECT regl.c_pca, regl.d_cpta, regl.n_regl, lreg.n_lig AS n_lig_r,
         regl.l_pv AS l_np, dope.c_it, dope.c_nat, dope.c_ref1, dope.c_ref2,
         lreg.m_lig AS m_regl, regl.c_nop, regl.c_modreg AS c_mdr,
         EXTRACT(MONTH FROM regl.d_cpta) AS mois,
         CASE WHEN dope.c_it LIKE '4706-1%' THEN '4706-1 postes' ELSE '4701-5 Etat' END AS famille,
         CASE WHEN SUBSTR(TRIM(dope.c_it), -2) = p.an THEN 'EX' ELSE 'ANT' END AS exercice,
         CASE WHEN REGEXP_LIKE(TRIM(dope.c_nat), '^[0-9]+$') THEN TO_NUMBER(TRIM(dope.c_nat)) END AS nat
  FROM   GTR.DOPE dope
  JOIN   GTR.LREG lreg ON lreg.c_pca = dope.c_pca AND lreg.n_op = dope.n_op
                       AND lreg.n_lig_op = dope.n_lig_op AND lreg.d_cpta = dope.d_cpta
  JOIN   GTR.REGL regl ON regl.c_pca = lreg.c_pca AND regl.n_regl = lreg.n_regl
                       AND regl.d_cpta = lreg.d_cpta
  JOIN   GTR.OPER oper ON oper.c_pca = regl.c_pca AND oper.n_op = regl.n_op
                       AND oper.d_cpta = regl.d_cpta
  JOIN   GTR.GUIC guic ON guic.c_pca = oper.c_pca AND guic.n_sess = oper.n_sess
                       AND guic.d_cpta = oper.d_cpta
  JOIN   GTR.CAIS cais ON cais.c_pca = regl.c_pca AND cais.n_sess = regl.n_sess
                       AND cais.d_cpta = regl.d_cpta
  JOIN   GTR.CONT cont ON cont.n_mattir = oper.n_mattir
  CROSS  JOIN p
  WHERE  dope.c_typ_det = 'D'
  AND   (dope.c_it LIKE '4701-5%' OR dope.c_it LIKE '4706-1%')
  AND    dope.d_cpta >= p.d_debut
  AND    dope.d_cpta <  p.d_fin + 1
  AND    regl.c_nop IN ('N', 'B', 'R')
),
t AS (
  SELECT a.*,
         CASE
           WHEN a.nat IS NULL OR a.nat <= 100 THEN 0
           WHEN TRUNC(a.nat / 10000) = 67 THEN 1
           WHEN TRUNC(a.nat / 10000) = 66 THEN 2
           WHEN TRUNC(a.nat / 10000) IN (60, 61, 62) THEN 3
           WHEN TRUNC(a.nat / 10000) IN (63, 64) THEN 4
           WHEN TRUNC(a.nat / 10000) BETWEEN 20 AND 26 THEN 5
           WHEN TRUNC(a.nat / 10000) = 65 THEN 6
           ELSE 0
         END AS titre
  FROM   av a
),
fl AS (
  SELECT t.*,
         CASE
           WHEN t.c_nop NOT IN ('N', 'B') THEN NULL
           WHEN t.nat IS NULL OR t.nat < 100 THEN
             CASE
               WHEN t.exercice = 'EX' THEN
                 CASE
                   WHEN t.nat = 12 THEN 'AK1'
                   WHEN t.nat = 51 THEN 'X'
                   WHEN t.nat = 53 THEN 'V'
                   WHEN t.nat = 56 THEN 'Y'
                   WHEN t.nat IN (54, 55, 57, 59) THEN 'Z'
                   WHEN t.nat = 61 THEN 'AA'
                   WHEN t.nat = 63 THEN 'AB'
                   WHEN t.nat IN (52, 58, 67, 69) THEN 'AK2'
                   WHEN t.nat IN (71, 72, 79) THEN 'AH'
                 END
               ELSE
                 CASE
                   WHEN t.nat IN (31, 33) THEN 'A'
                   WHEN t.nat IN (41, 42, 44) THEN 'B'
                   WHEN t.nat = 12 THEN 'M'
                   WHEN t.nat IN (51, 53, 56, 54, 55, 57, 59) THEN 'D'
                   WHEN t.nat = 61 THEN 'E'
                   WHEN t.nat = 63 THEN 'F'
                   WHEN t.nat IN (52, 58, 67, 69) THEN 'M'
                   WHEN t.nat IN (71, 72, 79) THEN 'I'
                 END
             END
           WHEN t.exercice = 'ANT' THEN
             CASE t.titre
               WHEN 1 THEN 'C'
               WHEN 2 THEN CASE
                             WHEN t.nat IN (669101, 664905, 664904, 661905, 661904, 661903, 661902, 661901) THEN 'B'
                             WHEN TRUNC(t.nat / 1000) = 661 THEN 'A'
                             ELSE 'B2' END
               WHEN 3 THEN 'D'
               WHEN 4 THEN CASE
                             WHEN TRUNC(t.nat / 100) = 6451 THEN 'E'
                             WHEN TRUNC(t.nat / 1000) = 631 THEN 'F'
                             WHEN TRUNC(t.nat / 1000) = 646 OR TRUNC(t.nat / 100) = 6454 THEN 'G'
                             ELSE 'H' END
               WHEN 5 THEN 'I'
               WHEN 6 THEN 'M'
             END
           ELSE
             CASE t.titre
               WHEN 1 THEN 'S'
               WHEN 2 THEN CASE
                             WHEN TRUNC(t.nat / 1000) IN (669, 663) OR t.nat IN (661103, 661107) THEN 'O'
                           END
               WHEN 3 THEN CASE
                             WHEN TRUNC(t.nat / 1000) = 611 THEN 'Y'
                             WHEN TRUNC(t.nat / 1000) = 612 THEN 'X'
                             ELSE 'Z' END
               WHEN 4 THEN CASE
                             WHEN TRUNC(t.nat / 100) = 6451 THEN 'AA'
                             WHEN TRUNC(t.nat / 1000) = 631 THEN 'AB'
                             WHEN TRUNC(t.nat / 1000) = 646 THEN 'AC'
                             WHEN TRUNC(t.nat / 1000) = 648 THEN 'AE'
                             ELSE 'AG' END
               WHEN 5 THEN 'AH'
               WHEN 6 THEN 'AK2'
             END
         END AS code
  FROM   t
),
res AS (
  SELECT f.*,
         CASE
           WHEN f.code IS NOT NULL THEN NULL
           WHEN f.c_nop NOT IN ('N', 'B') THEN 'Operation d''ordre'
           WHEN f.nat IS NULL THEN 'Nature absente'
           WHEN f.nat >= 100 AND f.exercice = 'EX' AND f.titre = 2 THEN 'Solde courante (depenses manuelles)'
           WHEN f.nat < 100 AND f.exercice = 'EX' AND f.nat IN (31, 33, 41, 42, 44) THEN 'Solde ou MONP de l''exercice (depenses manuelles)'
           WHEN f.nat >= 100 AND f.titre = 0 THEN 'Titre inconnu'
           ELSE 'A classer'
         END AS motif,
         CASE
           WHEN f.code IS NULL THEN 0
           WHEN f.titre <> 0 THEN f.titre
           WHEN f.nat IN (44, 41) THEN 2
           WHEN f.nat IN (54, 55, 57, 59, 56, 51, 53) THEN 3
           WHEN f.nat IN (63, 61) THEN 4
           WHEN f.nat IN (71, 72, 79) THEN 5
           WHEN f.nat IN (52, 58, 67, 69, 12) THEN 6
           ELSE 0
         END AS titre_bud
  FROM   fl f
)
SELECT motif, mois, COUNT(*) AS nb_lignes, SUM(m_regl) AS montant
FROM   res
WHERE  code IS NULL
GROUP  BY motif, mois
ORDER  BY motif, mois;


-- @@A3 = Groupes du RD Model (compte × disponibilité × mois × nature) : 70 en 2025
WITH p AS (
  SELECT TO_DATE('01/01/2025','DD/MM/YYYY') AS d_debut,
         TO_DATE('30/11/2025','DD/MM/YYYY') AS d_fin,
         '25'                               AS an
  FROM   dual
),
av AS (
  SELECT regl.c_pca, regl.d_cpta, regl.n_regl, lreg.n_lig AS n_lig_r,
         regl.l_pv AS l_np, dope.c_it, dope.c_nat, dope.c_ref1, dope.c_ref2,
         lreg.m_lig AS m_regl, regl.c_nop, regl.c_modreg AS c_mdr,
         EXTRACT(MONTH FROM regl.d_cpta) AS mois,
         CASE WHEN dope.c_it LIKE '4706-1%' THEN '4706-1 postes' ELSE '4701-5 Etat' END AS famille,
         CASE WHEN SUBSTR(TRIM(dope.c_it), -2) = p.an THEN 'EX' ELSE 'ANT' END AS exercice,
         CASE WHEN REGEXP_LIKE(TRIM(dope.c_nat), '^[0-9]+$') THEN TO_NUMBER(TRIM(dope.c_nat)) END AS nat
  FROM   GTR.DOPE dope
  JOIN   GTR.LREG lreg ON lreg.c_pca = dope.c_pca AND lreg.n_op = dope.n_op
                       AND lreg.n_lig_op = dope.n_lig_op AND lreg.d_cpta = dope.d_cpta
  JOIN   GTR.REGL regl ON regl.c_pca = lreg.c_pca AND regl.n_regl = lreg.n_regl
                       AND regl.d_cpta = lreg.d_cpta
  JOIN   GTR.OPER oper ON oper.c_pca = regl.c_pca AND oper.n_op = regl.n_op
                       AND oper.d_cpta = regl.d_cpta
  JOIN   GTR.GUIC guic ON guic.c_pca = oper.c_pca AND guic.n_sess = oper.n_sess
                       AND guic.d_cpta = oper.d_cpta
  JOIN   GTR.CAIS cais ON cais.c_pca = regl.c_pca AND cais.n_sess = regl.n_sess
                       AND cais.d_cpta = regl.d_cpta
  JOIN   GTR.CONT cont ON cont.n_mattir = oper.n_mattir
  CROSS  JOIN p
  WHERE  dope.c_typ_det = 'D'
  AND   (dope.c_it LIKE '4701-5%' OR dope.c_it LIKE '4706-1%')
  AND    dope.d_cpta >= p.d_debut
  AND    dope.d_cpta <  p.d_fin + 1
  AND    regl.c_nop IN ('N', 'B', 'R')
),
t AS (
  SELECT a.*,
         CASE
           WHEN a.nat IS NULL OR a.nat <= 100 THEN 0
           WHEN TRUNC(a.nat / 10000) = 67 THEN 1
           WHEN TRUNC(a.nat / 10000) = 66 THEN 2
           WHEN TRUNC(a.nat / 10000) IN (60, 61, 62) THEN 3
           WHEN TRUNC(a.nat / 10000) IN (63, 64) THEN 4
           WHEN TRUNC(a.nat / 10000) BETWEEN 20 AND 26 THEN 5
           WHEN TRUNC(a.nat / 10000) = 65 THEN 6
           ELSE 0
         END AS titre
  FROM   av a
),
fl AS (
  SELECT t.*,
         CASE
           WHEN t.c_nop NOT IN ('N', 'B') THEN NULL
           WHEN t.nat IS NULL OR t.nat < 100 THEN
             CASE
               WHEN t.exercice = 'EX' THEN
                 CASE
                   WHEN t.nat = 12 THEN 'AK1'
                   WHEN t.nat = 51 THEN 'X'
                   WHEN t.nat = 53 THEN 'V'
                   WHEN t.nat = 56 THEN 'Y'
                   WHEN t.nat IN (54, 55, 57, 59) THEN 'Z'
                   WHEN t.nat = 61 THEN 'AA'
                   WHEN t.nat = 63 THEN 'AB'
                   WHEN t.nat IN (52, 58, 67, 69) THEN 'AK2'
                   WHEN t.nat IN (71, 72, 79) THEN 'AH'
                 END
               ELSE
                 CASE
                   WHEN t.nat IN (31, 33) THEN 'A'
                   WHEN t.nat IN (41, 42, 44) THEN 'B'
                   WHEN t.nat = 12 THEN 'M'
                   WHEN t.nat IN (51, 53, 56, 54, 55, 57, 59) THEN 'D'
                   WHEN t.nat = 61 THEN 'E'
                   WHEN t.nat = 63 THEN 'F'
                   WHEN t.nat IN (52, 58, 67, 69) THEN 'M'
                   WHEN t.nat IN (71, 72, 79) THEN 'I'
                 END
             END
           WHEN t.exercice = 'ANT' THEN
             CASE t.titre
               WHEN 1 THEN 'C'
               WHEN 2 THEN CASE
                             WHEN t.nat IN (669101, 664905, 664904, 661905, 661904, 661903, 661902, 661901) THEN 'B'
                             WHEN TRUNC(t.nat / 1000) = 661 THEN 'A'
                             ELSE 'B2' END
               WHEN 3 THEN 'D'
               WHEN 4 THEN CASE
                             WHEN TRUNC(t.nat / 100) = 6451 THEN 'E'
                             WHEN TRUNC(t.nat / 1000) = 631 THEN 'F'
                             WHEN TRUNC(t.nat / 1000) = 646 OR TRUNC(t.nat / 100) = 6454 THEN 'G'
                             ELSE 'H' END
               WHEN 5 THEN 'I'
               WHEN 6 THEN 'M'
             END
           ELSE
             CASE t.titre
               WHEN 1 THEN 'S'
               WHEN 2 THEN CASE
                             WHEN TRUNC(t.nat / 1000) IN (669, 663) OR t.nat IN (661103, 661107) THEN 'O'
                           END
               WHEN 3 THEN CASE
                             WHEN TRUNC(t.nat / 1000) = 611 THEN 'Y'
                             WHEN TRUNC(t.nat / 1000) = 612 THEN 'X'
                             ELSE 'Z' END
               WHEN 4 THEN CASE
                             WHEN TRUNC(t.nat / 100) = 6451 THEN 'AA'
                             WHEN TRUNC(t.nat / 1000) = 631 THEN 'AB'
                             WHEN TRUNC(t.nat / 1000) = 646 THEN 'AC'
                             WHEN TRUNC(t.nat / 1000) = 648 THEN 'AE'
                             ELSE 'AG' END
               WHEN 5 THEN 'AH'
               WHEN 6 THEN 'AK2'
             END
         END AS code
  FROM   t
),
res AS (
  SELECT f.*,
         CASE
           WHEN f.code IS NOT NULL THEN NULL
           WHEN f.c_nop NOT IN ('N', 'B') THEN 'Operation d''ordre'
           WHEN f.nat IS NULL THEN 'Nature absente'
           WHEN f.nat >= 100 AND f.exercice = 'EX' AND f.titre = 2 THEN 'Solde courante (depenses manuelles)'
           WHEN f.nat < 100 AND f.exercice = 'EX' AND f.nat IN (31, 33, 41, 42, 44) THEN 'Solde ou MONP de l''exercice (depenses manuelles)'
           WHEN f.nat >= 100 AND f.titre = 0 THEN 'Titre inconnu'
           ELSE 'A classer'
         END AS motif,
         CASE
           WHEN f.code IS NULL THEN 0
           WHEN f.titre <> 0 THEN f.titre
           WHEN f.nat IN (44, 41) THEN 2
           WHEN f.nat IN (54, 55, 57, 59, 56, 51, 53) THEN 3
           WHEN f.nat IN (63, 61) THEN 4
           WHEN f.nat IN (71, 72, 79) THEN 5
           WHEN f.nat IN (52, 58, 67, 69, 12) THEN 6
           ELSE 0
         END AS titre_bud
  FROM   fl f
)
SELECT c_it, c_nop, mois, nat, exercice, titre, MAX(code) AS code, MAX(titre_bud) AS titre_bud,
       SUM(m_regl) AS montant
FROM   res
GROUP  BY c_it, c_nop, mois, nat, exercice, titre
ORDER  BY c_it, c_nop, mois, nat;


-- @@A4 = Par titre budgétaire (bloc avances de l'exécution budgétaire)
-- Attendu 2025 : titre 2 827 592 804 · titre 3 7 028 305 000 · titre 5 25 000 000 000
WITH p AS (
  SELECT TO_DATE('01/01/2025','DD/MM/YYYY') AS d_debut,
         TO_DATE('30/11/2025','DD/MM/YYYY') AS d_fin,
         '25'                               AS an
  FROM   dual
),
av AS (
  SELECT regl.c_pca, regl.d_cpta, regl.n_regl, lreg.n_lig AS n_lig_r,
         regl.l_pv AS l_np, dope.c_it, dope.c_nat, dope.c_ref1, dope.c_ref2,
         lreg.m_lig AS m_regl, regl.c_nop, regl.c_modreg AS c_mdr,
         EXTRACT(MONTH FROM regl.d_cpta) AS mois,
         CASE WHEN dope.c_it LIKE '4706-1%' THEN '4706-1 postes' ELSE '4701-5 Etat' END AS famille,
         CASE WHEN SUBSTR(TRIM(dope.c_it), -2) = p.an THEN 'EX' ELSE 'ANT' END AS exercice,
         CASE WHEN REGEXP_LIKE(TRIM(dope.c_nat), '^[0-9]+$') THEN TO_NUMBER(TRIM(dope.c_nat)) END AS nat
  FROM   GTR.DOPE dope
  JOIN   GTR.LREG lreg ON lreg.c_pca = dope.c_pca AND lreg.n_op = dope.n_op
                       AND lreg.n_lig_op = dope.n_lig_op AND lreg.d_cpta = dope.d_cpta
  JOIN   GTR.REGL regl ON regl.c_pca = lreg.c_pca AND regl.n_regl = lreg.n_regl
                       AND regl.d_cpta = lreg.d_cpta
  JOIN   GTR.OPER oper ON oper.c_pca = regl.c_pca AND oper.n_op = regl.n_op
                       AND oper.d_cpta = regl.d_cpta
  JOIN   GTR.GUIC guic ON guic.c_pca = oper.c_pca AND guic.n_sess = oper.n_sess
                       AND guic.d_cpta = oper.d_cpta
  JOIN   GTR.CAIS cais ON cais.c_pca = regl.c_pca AND cais.n_sess = regl.n_sess
                       AND cais.d_cpta = regl.d_cpta
  JOIN   GTR.CONT cont ON cont.n_mattir = oper.n_mattir
  CROSS  JOIN p
  WHERE  dope.c_typ_det = 'D'
  AND   (dope.c_it LIKE '4701-5%' OR dope.c_it LIKE '4706-1%')
  AND    dope.d_cpta >= p.d_debut
  AND    dope.d_cpta <  p.d_fin + 1
  AND    regl.c_nop IN ('N', 'B', 'R')
),
t AS (
  SELECT a.*,
         CASE
           WHEN a.nat IS NULL OR a.nat <= 100 THEN 0
           WHEN TRUNC(a.nat / 10000) = 67 THEN 1
           WHEN TRUNC(a.nat / 10000) = 66 THEN 2
           WHEN TRUNC(a.nat / 10000) IN (60, 61, 62) THEN 3
           WHEN TRUNC(a.nat / 10000) IN (63, 64) THEN 4
           WHEN TRUNC(a.nat / 10000) BETWEEN 20 AND 26 THEN 5
           WHEN TRUNC(a.nat / 10000) = 65 THEN 6
           ELSE 0
         END AS titre
  FROM   av a
),
fl AS (
  SELECT t.*,
         CASE
           WHEN t.c_nop NOT IN ('N', 'B') THEN NULL
           WHEN t.nat IS NULL OR t.nat < 100 THEN
             CASE
               WHEN t.exercice = 'EX' THEN
                 CASE
                   WHEN t.nat = 12 THEN 'AK1'
                   WHEN t.nat = 51 THEN 'X'
                   WHEN t.nat = 53 THEN 'V'
                   WHEN t.nat = 56 THEN 'Y'
                   WHEN t.nat IN (54, 55, 57, 59) THEN 'Z'
                   WHEN t.nat = 61 THEN 'AA'
                   WHEN t.nat = 63 THEN 'AB'
                   WHEN t.nat IN (52, 58, 67, 69) THEN 'AK2'
                   WHEN t.nat IN (71, 72, 79) THEN 'AH'
                 END
               ELSE
                 CASE
                   WHEN t.nat IN (31, 33) THEN 'A'
                   WHEN t.nat IN (41, 42, 44) THEN 'B'
                   WHEN t.nat = 12 THEN 'M'
                   WHEN t.nat IN (51, 53, 56, 54, 55, 57, 59) THEN 'D'
                   WHEN t.nat = 61 THEN 'E'
                   WHEN t.nat = 63 THEN 'F'
                   WHEN t.nat IN (52, 58, 67, 69) THEN 'M'
                   WHEN t.nat IN (71, 72, 79) THEN 'I'
                 END
             END
           WHEN t.exercice = 'ANT' THEN
             CASE t.titre
               WHEN 1 THEN 'C'
               WHEN 2 THEN CASE
                             WHEN t.nat IN (669101, 664905, 664904, 661905, 661904, 661903, 661902, 661901) THEN 'B'
                             WHEN TRUNC(t.nat / 1000) = 661 THEN 'A'
                             ELSE 'B2' END
               WHEN 3 THEN 'D'
               WHEN 4 THEN CASE
                             WHEN TRUNC(t.nat / 100) = 6451 THEN 'E'
                             WHEN TRUNC(t.nat / 1000) = 631 THEN 'F'
                             WHEN TRUNC(t.nat / 1000) = 646 OR TRUNC(t.nat / 100) = 6454 THEN 'G'
                             ELSE 'H' END
               WHEN 5 THEN 'I'
               WHEN 6 THEN 'M'
             END
           ELSE
             CASE t.titre
               WHEN 1 THEN 'S'
               WHEN 2 THEN CASE
                             WHEN TRUNC(t.nat / 1000) IN (669, 663) OR t.nat IN (661103, 661107) THEN 'O'
                           END
               WHEN 3 THEN CASE
                             WHEN TRUNC(t.nat / 1000) = 611 THEN 'Y'
                             WHEN TRUNC(t.nat / 1000) = 612 THEN 'X'
                             ELSE 'Z' END
               WHEN 4 THEN CASE
                             WHEN TRUNC(t.nat / 100) = 6451 THEN 'AA'
                             WHEN TRUNC(t.nat / 1000) = 631 THEN 'AB'
                             WHEN TRUNC(t.nat / 1000) = 646 THEN 'AC'
                             WHEN TRUNC(t.nat / 1000) = 648 THEN 'AE'
                             ELSE 'AG' END
               WHEN 5 THEN 'AH'
               WHEN 6 THEN 'AK2'
             END
         END AS code
  FROM   t
),
res AS (
  SELECT f.*,
         CASE
           WHEN f.code IS NOT NULL THEN NULL
           WHEN f.c_nop NOT IN ('N', 'B') THEN 'Operation d''ordre'
           WHEN f.nat IS NULL THEN 'Nature absente'
           WHEN f.nat >= 100 AND f.exercice = 'EX' AND f.titre = 2 THEN 'Solde courante (depenses manuelles)'
           WHEN f.nat < 100 AND f.exercice = 'EX' AND f.nat IN (31, 33, 41, 42, 44) THEN 'Solde ou MONP de l''exercice (depenses manuelles)'
           WHEN f.nat >= 100 AND f.titre = 0 THEN 'Titre inconnu'
           ELSE 'A classer'
         END AS motif,
         CASE
           WHEN f.code IS NULL THEN 0
           WHEN f.titre <> 0 THEN f.titre
           WHEN f.nat IN (44, 41) THEN 2
           WHEN f.nat IN (54, 55, 57, 59, 56, 51, 53) THEN 3
           WHEN f.nat IN (63, 61) THEN 4
           WHEN f.nat IN (71, 72, 79) THEN 5
           WHEN f.nat IN (52, 58, 67, 69, 12) THEN 6
           ELSE 0
         END AS titre_bud
  FROM   fl f
)
SELECT exercice, titre_bud, COUNT(*) AS nb_lignes, SUM(m_regl) AS montant
FROM   res
WHERE  code IS NOT NULL
GROUP  BY exercice, titre_bud
ORDER  BY exercice, titre_bud;


-- @@A5 = Natures rencontrées, avec leur résultat (pour vérifier le référentiel)
WITH p AS (
  SELECT TO_DATE('01/01/2025','DD/MM/YYYY') AS d_debut,
         TO_DATE('30/11/2025','DD/MM/YYYY') AS d_fin,
         '25'                               AS an
  FROM   dual
),
av AS (
  SELECT regl.c_pca, regl.d_cpta, regl.n_regl, lreg.n_lig AS n_lig_r,
         regl.l_pv AS l_np, dope.c_it, dope.c_nat, dope.c_ref1, dope.c_ref2,
         lreg.m_lig AS m_regl, regl.c_nop, regl.c_modreg AS c_mdr,
         EXTRACT(MONTH FROM regl.d_cpta) AS mois,
         CASE WHEN dope.c_it LIKE '4706-1%' THEN '4706-1 postes' ELSE '4701-5 Etat' END AS famille,
         CASE WHEN SUBSTR(TRIM(dope.c_it), -2) = p.an THEN 'EX' ELSE 'ANT' END AS exercice,
         CASE WHEN REGEXP_LIKE(TRIM(dope.c_nat), '^[0-9]+$') THEN TO_NUMBER(TRIM(dope.c_nat)) END AS nat
  FROM   GTR.DOPE dope
  JOIN   GTR.LREG lreg ON lreg.c_pca = dope.c_pca AND lreg.n_op = dope.n_op
                       AND lreg.n_lig_op = dope.n_lig_op AND lreg.d_cpta = dope.d_cpta
  JOIN   GTR.REGL regl ON regl.c_pca = lreg.c_pca AND regl.n_regl = lreg.n_regl
                       AND regl.d_cpta = lreg.d_cpta
  JOIN   GTR.OPER oper ON oper.c_pca = regl.c_pca AND oper.n_op = regl.n_op
                       AND oper.d_cpta = regl.d_cpta
  JOIN   GTR.GUIC guic ON guic.c_pca = oper.c_pca AND guic.n_sess = oper.n_sess
                       AND guic.d_cpta = oper.d_cpta
  JOIN   GTR.CAIS cais ON cais.c_pca = regl.c_pca AND cais.n_sess = regl.n_sess
                       AND cais.d_cpta = regl.d_cpta
  JOIN   GTR.CONT cont ON cont.n_mattir = oper.n_mattir
  CROSS  JOIN p
  WHERE  dope.c_typ_det = 'D'
  AND   (dope.c_it LIKE '4701-5%' OR dope.c_it LIKE '4706-1%')
  AND    dope.d_cpta >= p.d_debut
  AND    dope.d_cpta <  p.d_fin + 1
  AND    regl.c_nop IN ('N', 'B', 'R')
),
t AS (
  SELECT a.*,
         CASE
           WHEN a.nat IS NULL OR a.nat <= 100 THEN 0
           WHEN TRUNC(a.nat / 10000) = 67 THEN 1
           WHEN TRUNC(a.nat / 10000) = 66 THEN 2
           WHEN TRUNC(a.nat / 10000) IN (60, 61, 62) THEN 3
           WHEN TRUNC(a.nat / 10000) IN (63, 64) THEN 4
           WHEN TRUNC(a.nat / 10000) BETWEEN 20 AND 26 THEN 5
           WHEN TRUNC(a.nat / 10000) = 65 THEN 6
           ELSE 0
         END AS titre
  FROM   av a
),
fl AS (
  SELECT t.*,
         CASE
           WHEN t.c_nop NOT IN ('N', 'B') THEN NULL
           WHEN t.nat IS NULL OR t.nat < 100 THEN
             CASE
               WHEN t.exercice = 'EX' THEN
                 CASE
                   WHEN t.nat = 12 THEN 'AK1'
                   WHEN t.nat = 51 THEN 'X'
                   WHEN t.nat = 53 THEN 'V'
                   WHEN t.nat = 56 THEN 'Y'
                   WHEN t.nat IN (54, 55, 57, 59) THEN 'Z'
                   WHEN t.nat = 61 THEN 'AA'
                   WHEN t.nat = 63 THEN 'AB'
                   WHEN t.nat IN (52, 58, 67, 69) THEN 'AK2'
                   WHEN t.nat IN (71, 72, 79) THEN 'AH'
                 END
               ELSE
                 CASE
                   WHEN t.nat IN (31, 33) THEN 'A'
                   WHEN t.nat IN (41, 42, 44) THEN 'B'
                   WHEN t.nat = 12 THEN 'M'
                   WHEN t.nat IN (51, 53, 56, 54, 55, 57, 59) THEN 'D'
                   WHEN t.nat = 61 THEN 'E'
                   WHEN t.nat = 63 THEN 'F'
                   WHEN t.nat IN (52, 58, 67, 69) THEN 'M'
                   WHEN t.nat IN (71, 72, 79) THEN 'I'
                 END
             END
           WHEN t.exercice = 'ANT' THEN
             CASE t.titre
               WHEN 1 THEN 'C'
               WHEN 2 THEN CASE
                             WHEN t.nat IN (669101, 664905, 664904, 661905, 661904, 661903, 661902, 661901) THEN 'B'
                             WHEN TRUNC(t.nat / 1000) = 661 THEN 'A'
                             ELSE 'B2' END
               WHEN 3 THEN 'D'
               WHEN 4 THEN CASE
                             WHEN TRUNC(t.nat / 100) = 6451 THEN 'E'
                             WHEN TRUNC(t.nat / 1000) = 631 THEN 'F'
                             WHEN TRUNC(t.nat / 1000) = 646 OR TRUNC(t.nat / 100) = 6454 THEN 'G'
                             ELSE 'H' END
               WHEN 5 THEN 'I'
               WHEN 6 THEN 'M'
             END
           ELSE
             CASE t.titre
               WHEN 1 THEN 'S'
               WHEN 2 THEN CASE
                             WHEN TRUNC(t.nat / 1000) IN (669, 663) OR t.nat IN (661103, 661107) THEN 'O'
                           END
               WHEN 3 THEN CASE
                             WHEN TRUNC(t.nat / 1000) = 611 THEN 'Y'
                             WHEN TRUNC(t.nat / 1000) = 612 THEN 'X'
                             ELSE 'Z' END
               WHEN 4 THEN CASE
                             WHEN TRUNC(t.nat / 100) = 6451 THEN 'AA'
                             WHEN TRUNC(t.nat / 1000) = 631 THEN 'AB'
                             WHEN TRUNC(t.nat / 1000) = 646 THEN 'AC'
                             WHEN TRUNC(t.nat / 1000) = 648 THEN 'AE'
                             ELSE 'AG' END
               WHEN 5 THEN 'AH'
               WHEN 6 THEN 'AK2'
             END
         END AS code
  FROM   t
),
res AS (
  SELECT f.*,
         CASE
           WHEN f.code IS NOT NULL THEN NULL
           WHEN f.c_nop NOT IN ('N', 'B') THEN 'Operation d''ordre'
           WHEN f.nat IS NULL THEN 'Nature absente'
           WHEN f.nat >= 100 AND f.exercice = 'EX' AND f.titre = 2 THEN 'Solde courante (depenses manuelles)'
           WHEN f.nat < 100 AND f.exercice = 'EX' AND f.nat IN (31, 33, 41, 42, 44) THEN 'Solde ou MONP de l''exercice (depenses manuelles)'
           WHEN f.nat >= 100 AND f.titre = 0 THEN 'Titre inconnu'
           ELSE 'A classer'
         END AS motif,
         CASE
           WHEN f.code IS NULL THEN 0
           WHEN f.titre <> 0 THEN f.titre
           WHEN f.nat IN (44, 41) THEN 2
           WHEN f.nat IN (54, 55, 57, 59, 56, 51, 53) THEN 3
           WHEN f.nat IN (63, 61) THEN 4
           WHEN f.nat IN (71, 72, 79) THEN 5
           WHEN f.nat IN (52, 58, 67, 69, 12) THEN 6
           ELSE 0
         END AS titre_bud
  FROM   fl f
)
SELECT exercice, nat, titre, NVL(code, '-') AS code, NVL(motif, '-') AS motif,
       COUNT(*) AS nb_lignes, SUM(m_regl) AS montant
FROM   res
GROUP  BY exercice, nat, titre, NVL(code, '-'), NVL(motif, '-')
ORDER  BY montant DESC;


-- @@A6 = Détail d'une cellule SROT · D, février (attendu 2025 : 3 701 600 000)
WITH p AS (
  SELECT TO_DATE('01/01/2025','DD/MM/YYYY') AS d_debut,
         TO_DATE('30/11/2025','DD/MM/YYYY') AS d_fin,
         '25'                               AS an
  FROM   dual
),
av AS (
  SELECT regl.c_pca, regl.d_cpta, regl.n_regl, lreg.n_lig AS n_lig_r,
         regl.l_pv AS l_np, dope.c_it, dope.c_nat, dope.c_ref1, dope.c_ref2,
         lreg.m_lig AS m_regl, regl.c_nop, regl.c_modreg AS c_mdr,
         EXTRACT(MONTH FROM regl.d_cpta) AS mois,
         CASE WHEN dope.c_it LIKE '4706-1%' THEN '4706-1 postes' ELSE '4701-5 Etat' END AS famille,
         CASE WHEN SUBSTR(TRIM(dope.c_it), -2) = p.an THEN 'EX' ELSE 'ANT' END AS exercice,
         CASE WHEN REGEXP_LIKE(TRIM(dope.c_nat), '^[0-9]+$') THEN TO_NUMBER(TRIM(dope.c_nat)) END AS nat
  FROM   GTR.DOPE dope
  JOIN   GTR.LREG lreg ON lreg.c_pca = dope.c_pca AND lreg.n_op = dope.n_op
                       AND lreg.n_lig_op = dope.n_lig_op AND lreg.d_cpta = dope.d_cpta
  JOIN   GTR.REGL regl ON regl.c_pca = lreg.c_pca AND regl.n_regl = lreg.n_regl
                       AND regl.d_cpta = lreg.d_cpta
  JOIN   GTR.OPER oper ON oper.c_pca = regl.c_pca AND oper.n_op = regl.n_op
                       AND oper.d_cpta = regl.d_cpta
  JOIN   GTR.GUIC guic ON guic.c_pca = oper.c_pca AND guic.n_sess = oper.n_sess
                       AND guic.d_cpta = oper.d_cpta
  JOIN   GTR.CAIS cais ON cais.c_pca = regl.c_pca AND cais.n_sess = regl.n_sess
                       AND cais.d_cpta = regl.d_cpta
  JOIN   GTR.CONT cont ON cont.n_mattir = oper.n_mattir
  CROSS  JOIN p
  WHERE  dope.c_typ_det = 'D'
  AND   (dope.c_it LIKE '4701-5%' OR dope.c_it LIKE '4706-1%')
  AND    dope.d_cpta >= p.d_debut
  AND    dope.d_cpta <  p.d_fin + 1
  AND    regl.c_nop IN ('N', 'B', 'R')
),
t AS (
  SELECT a.*,
         CASE
           WHEN a.nat IS NULL OR a.nat <= 100 THEN 0
           WHEN TRUNC(a.nat / 10000) = 67 THEN 1
           WHEN TRUNC(a.nat / 10000) = 66 THEN 2
           WHEN TRUNC(a.nat / 10000) IN (60, 61, 62) THEN 3
           WHEN TRUNC(a.nat / 10000) IN (63, 64) THEN 4
           WHEN TRUNC(a.nat / 10000) BETWEEN 20 AND 26 THEN 5
           WHEN TRUNC(a.nat / 10000) = 65 THEN 6
           ELSE 0
         END AS titre
  FROM   av a
),
fl AS (
  SELECT t.*,
         CASE
           WHEN t.c_nop NOT IN ('N', 'B') THEN NULL
           WHEN t.nat IS NULL OR t.nat < 100 THEN
             CASE
               WHEN t.exercice = 'EX' THEN
                 CASE
                   WHEN t.nat = 12 THEN 'AK1'
                   WHEN t.nat = 51 THEN 'X'
                   WHEN t.nat = 53 THEN 'V'
                   WHEN t.nat = 56 THEN 'Y'
                   WHEN t.nat IN (54, 55, 57, 59) THEN 'Z'
                   WHEN t.nat = 61 THEN 'AA'
                   WHEN t.nat = 63 THEN 'AB'
                   WHEN t.nat IN (52, 58, 67, 69) THEN 'AK2'
                   WHEN t.nat IN (71, 72, 79) THEN 'AH'
                 END
               ELSE
                 CASE
                   WHEN t.nat IN (31, 33) THEN 'A'
                   WHEN t.nat IN (41, 42, 44) THEN 'B'
                   WHEN t.nat = 12 THEN 'M'
                   WHEN t.nat IN (51, 53, 56, 54, 55, 57, 59) THEN 'D'
                   WHEN t.nat = 61 THEN 'E'
                   WHEN t.nat = 63 THEN 'F'
                   WHEN t.nat IN (52, 58, 67, 69) THEN 'M'
                   WHEN t.nat IN (71, 72, 79) THEN 'I'
                 END
             END
           WHEN t.exercice = 'ANT' THEN
             CASE t.titre
               WHEN 1 THEN 'C'
               WHEN 2 THEN CASE
                             WHEN t.nat IN (669101, 664905, 664904, 661905, 661904, 661903, 661902, 661901) THEN 'B'
                             WHEN TRUNC(t.nat / 1000) = 661 THEN 'A'
                             ELSE 'B2' END
               WHEN 3 THEN 'D'
               WHEN 4 THEN CASE
                             WHEN TRUNC(t.nat / 100) = 6451 THEN 'E'
                             WHEN TRUNC(t.nat / 1000) = 631 THEN 'F'
                             WHEN TRUNC(t.nat / 1000) = 646 OR TRUNC(t.nat / 100) = 6454 THEN 'G'
                             ELSE 'H' END
               WHEN 5 THEN 'I'
               WHEN 6 THEN 'M'
             END
           ELSE
             CASE t.titre
               WHEN 1 THEN 'S'
               WHEN 2 THEN CASE
                             WHEN TRUNC(t.nat / 1000) IN (669, 663) OR t.nat IN (661103, 661107) THEN 'O'
                           END
               WHEN 3 THEN CASE
                             WHEN TRUNC(t.nat / 1000) = 611 THEN 'Y'
                             WHEN TRUNC(t.nat / 1000) = 612 THEN 'X'
                             ELSE 'Z' END
               WHEN 4 THEN CASE
                             WHEN TRUNC(t.nat / 100) = 6451 THEN 'AA'
                             WHEN TRUNC(t.nat / 1000) = 631 THEN 'AB'
                             WHEN TRUNC(t.nat / 1000) = 646 THEN 'AC'
                             WHEN TRUNC(t.nat / 1000) = 648 THEN 'AE'
                             ELSE 'AG' END
               WHEN 5 THEN 'AH'
               WHEN 6 THEN 'AK2'
             END
         END AS code
  FROM   t
),
res AS (
  SELECT f.*,
         CASE
           WHEN f.code IS NOT NULL THEN NULL
           WHEN f.c_nop NOT IN ('N', 'B') THEN 'Operation d''ordre'
           WHEN f.nat IS NULL THEN 'Nature absente'
           WHEN f.nat >= 100 AND f.exercice = 'EX' AND f.titre = 2 THEN 'Solde courante (depenses manuelles)'
           WHEN f.nat < 100 AND f.exercice = 'EX' AND f.nat IN (31, 33, 41, 42, 44) THEN 'Solde ou MONP de l''exercice (depenses manuelles)'
           WHEN f.nat >= 100 AND f.titre = 0 THEN 'Titre inconnu'
           ELSE 'A classer'
         END AS motif,
         CASE
           WHEN f.code IS NULL THEN 0
           WHEN f.titre <> 0 THEN f.titre
           WHEN f.nat IN (44, 41) THEN 2
           WHEN f.nat IN (54, 55, 57, 59, 56, 51, 53) THEN 3
           WHEN f.nat IN (63, 61) THEN 4
           WHEN f.nat IN (71, 72, 79) THEN 5
           WHEN f.nat IN (52, 58, 67, 69, 12) THEN 6
           ELSE 0
         END AS titre_bud
  FROM   fl f
)
SELECT d_cpta, c_pca, n_regl, n_lig_r, c_it, nat, titre, c_nop, l_np, m_regl
FROM   res
WHERE  code = 'D' AND mois = 2
ORDER  BY m_regl DESC;
