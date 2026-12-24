-- =====================================================================
-- DÉPENSES · CRÉDITS DÉLÉGUÉS (IG, compte 4742-) · requêtes de test
-- Oracle (lecture seule), Navicat. Aucune variable bind ni esperluette.
-- Bloc p en tête de chaque requête : dates et préfixe des n° d'AD de l'exercice.
-- Pour un autre exercice (2023 par exemple) : changer les deux dates ET le préfixe (23).
-- Les références ci-dessous ne valent que pour 2025.
--
-- Source : même SQL que Sql/depenses-reglements-credits-delegues.sql (menu IG « liste des
-- opérations de recettes et de dépenses », dépenses, numéraire et bancaire, compte 4742-).
-- Ici les opérations R sont aussi lues, pour les compter à part (le classeur les écarte).
-- Règles du RD Model (Power Query « Crédits Délégués ») :
--   nature = 6 derniers caractères de C_REF2
--   exercice = Courant si les 2 premiers chiffres du n° d'AD (C_REF1, 10 chiffres) = préfixe
--   code = AI (courant) ou D1 (arriéré) si disponibilité N ou B, sinon rien
--   titre = grande nature (67 → 1, 66 et 0 → 2, 60-62 → 3, 63-64 → 4, 20-26 → 5, 65 → 6)
--
-- Références 2025 (fichier CDEL IG.xlsx du 28/11/2025 et feuille Crédits Délégués du RD Model) :
--   lignes 17 264 · total 32 865 834 172 · N 8 231 003 280 (6 856) · B 24 634 830 892 (10 408) · R 0
--   AI courant 29 428 790 718 · D1 arriéré 3 437 043 454 · groupes 1 899
--   n° d'AD à 9 chiffres : 27 lignes, 86 283 344 (classées arriéré)
-- Par mois :
--   janv  courant       75 952 589   arriere    526 024 588
--   fevr  courant      719 799 758   arriere    768 170 850
--   mars  courant    3 394 236 401   arriere    945 796 439
--   avr   courant    2 760 358 782   arriere    291 795 042
--   mai   courant    3 095 057 025   arriere    289 407 492
--   juin  courant    2 063 766 707   arriere    361 843 961
--   juil  courant    4 297 805 881   arriere    114 338 758
--   aout  courant    3 158 647 104   arriere    104 212 053
--   sept  courant    2 484 887 129   arriere     31 364 271
--   oct   courant    4 169 320 638   arriere              0
--   nov   courant    3 208 958 704   arriere      4 090 000
-- =====================================================================


-- @@C0 = Volumes par disponibilité et par exercice (à comparer à l'en-tête)
WITH p AS (
  SELECT TO_DATE('01/01/2025','DD/MM/YYYY') AS d_debut,
         TO_DATE('30/11/2025','DD/MM/YYYY') AS d_fin,
         25                                 AS prefixe_ad
  FROM   dual
),
cdel AS (
  SELECT regl.c_pca, regl.d_cpta, regl.n_regl, lreg.n_lig AS n_lig_r,
         oper.n_op, dope.n_lig_op, regl.l_pv AS l_np, dope.c_ope, dope.c_it,
         dope.c_nat, dope.c_ref1, dope.c_ref2, lreg.m_lig AS m_regl,
         regl.c_nop, regl.c_modreg AS c_mdr, guic.c_ptra AS c_guic, cais.c_ptra AS c_cais,
         EXTRACT(MONTH FROM regl.d_cpta) AS mois,
         CASE WHEN REGEXP_LIKE(SUBSTR(TRIM(dope.c_ref2), -6), '^[0-9]{6}$')
              THEN TO_NUMBER(SUBSTR(TRIM(dope.c_ref2), -6)) END AS nature,
         CASE WHEN REGEXP_LIKE(TRIM(dope.c_ref1), '^[0-9]{10}$')
              THEN TO_NUMBER(SUBSTR(TRIM(dope.c_ref1), 1, 2)) END AS prefixe,
         CASE WHEN REGEXP_LIKE(TRIM(dope.c_ref1), '^[0-9]+$')
               AND TRUNC(TO_NUMBER(TRIM(dope.c_ref1)) / 100000000) = p.prefixe_ad
              THEN 'Courant' ELSE 'Arriere' END AS exercice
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
  AND    dope.c_it LIKE '4742-%'
  AND    dope.d_cpta >= p.d_debut
  AND    dope.d_cpta <  p.d_fin + 1
  AND    regl.c_nop IN ('N', 'B', 'R')
),
fl AS (
  SELECT c.*,
         CASE WHEN c.c_nop IN ('N', 'B')
              THEN CASE c.exercice WHEN 'Courant' THEN 'AI' ELSE 'D1' END END AS code,
         CASE
           WHEN TRUNC(c.nature / 10000) = 67 THEN 1
           WHEN TRUNC(c.nature / 10000) IN (66, 0) THEN 2
           WHEN TRUNC(c.nature / 10000) IN (60, 61, 62) THEN 3
           WHEN TRUNC(c.nature / 10000) IN (63, 64) THEN 4
           WHEN TRUNC(c.nature / 10000) BETWEEN 20 AND 26 THEN 5
           WHEN TRUNC(c.nature / 10000) = 65 THEN 6
           ELSE 0
         END AS titre
  FROM   cdel c
)
SELECT c_nop, exercice, code, COUNT(*) AS nb_lignes, SUM(m_regl) AS montant
FROM   fl
GROUP  BY c_nop, exercice, code
ORDER  BY c_nop, exercice;


-- @@C1 = Montant par ligne SROT et par mois (ce que la chaîne doit reporter)
WITH p AS (
  SELECT TO_DATE('01/01/2025','DD/MM/YYYY') AS d_debut,
         TO_DATE('30/11/2025','DD/MM/YYYY') AS d_fin,
         25                                 AS prefixe_ad
  FROM   dual
),
cdel AS (
  SELECT regl.c_pca, regl.d_cpta, regl.n_regl, lreg.n_lig AS n_lig_r,
         oper.n_op, dope.n_lig_op, regl.l_pv AS l_np, dope.c_ope, dope.c_it,
         dope.c_nat, dope.c_ref1, dope.c_ref2, lreg.m_lig AS m_regl,
         regl.c_nop, regl.c_modreg AS c_mdr, guic.c_ptra AS c_guic, cais.c_ptra AS c_cais,
         EXTRACT(MONTH FROM regl.d_cpta) AS mois,
         CASE WHEN REGEXP_LIKE(SUBSTR(TRIM(dope.c_ref2), -6), '^[0-9]{6}$')
              THEN TO_NUMBER(SUBSTR(TRIM(dope.c_ref2), -6)) END AS nature,
         CASE WHEN REGEXP_LIKE(TRIM(dope.c_ref1), '^[0-9]{10}$')
              THEN TO_NUMBER(SUBSTR(TRIM(dope.c_ref1), 1, 2)) END AS prefixe,
         CASE WHEN REGEXP_LIKE(TRIM(dope.c_ref1), '^[0-9]+$')
               AND TRUNC(TO_NUMBER(TRIM(dope.c_ref1)) / 100000000) = p.prefixe_ad
              THEN 'Courant' ELSE 'Arriere' END AS exercice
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
  AND    dope.c_it LIKE '4742-%'
  AND    dope.d_cpta >= p.d_debut
  AND    dope.d_cpta <  p.d_fin + 1
  AND    regl.c_nop IN ('N', 'B', 'R')
),
fl AS (
  SELECT c.*,
         CASE WHEN c.c_nop IN ('N', 'B')
              THEN CASE c.exercice WHEN 'Courant' THEN 'AI' ELSE 'D1' END END AS code,
         CASE
           WHEN TRUNC(c.nature / 10000) = 67 THEN 1
           WHEN TRUNC(c.nature / 10000) IN (66, 0) THEN 2
           WHEN TRUNC(c.nature / 10000) IN (60, 61, 62) THEN 3
           WHEN TRUNC(c.nature / 10000) IN (63, 64) THEN 4
           WHEN TRUNC(c.nature / 10000) BETWEEN 20 AND 26 THEN 5
           WHEN TRUNC(c.nature / 10000) = 65 THEN 6
           ELSE 0
         END AS titre
  FROM   cdel c
)
SELECT code, mois, COUNT(*) AS nb_lignes, SUM(m_regl) AS montant
FROM   fl
WHERE  code IS NOT NULL
GROUP  BY code, mois
ORDER  BY code, mois;


-- @@C2 = Groupes du RD Model (exercice × mois × disponibilité × nature) : 1 899 en 2025
WITH p AS (
  SELECT TO_DATE('01/01/2025','DD/MM/YYYY') AS d_debut,
         TO_DATE('30/11/2025','DD/MM/YYYY') AS d_fin,
         25                                 AS prefixe_ad
  FROM   dual
),
cdel AS (
  SELECT regl.c_pca, regl.d_cpta, regl.n_regl, lreg.n_lig AS n_lig_r,
         oper.n_op, dope.n_lig_op, regl.l_pv AS l_np, dope.c_ope, dope.c_it,
         dope.c_nat, dope.c_ref1, dope.c_ref2, lreg.m_lig AS m_regl,
         regl.c_nop, regl.c_modreg AS c_mdr, guic.c_ptra AS c_guic, cais.c_ptra AS c_cais,
         EXTRACT(MONTH FROM regl.d_cpta) AS mois,
         CASE WHEN REGEXP_LIKE(SUBSTR(TRIM(dope.c_ref2), -6), '^[0-9]{6}$')
              THEN TO_NUMBER(SUBSTR(TRIM(dope.c_ref2), -6)) END AS nature,
         CASE WHEN REGEXP_LIKE(TRIM(dope.c_ref1), '^[0-9]{10}$')
              THEN TO_NUMBER(SUBSTR(TRIM(dope.c_ref1), 1, 2)) END AS prefixe,
         CASE WHEN REGEXP_LIKE(TRIM(dope.c_ref1), '^[0-9]+$')
               AND TRUNC(TO_NUMBER(TRIM(dope.c_ref1)) / 100000000) = p.prefixe_ad
              THEN 'Courant' ELSE 'Arriere' END AS exercice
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
  AND    dope.c_it LIKE '4742-%'
  AND    dope.d_cpta >= p.d_debut
  AND    dope.d_cpta <  p.d_fin + 1
  AND    regl.c_nop IN ('N', 'B', 'R')
),
fl AS (
  SELECT c.*,
         CASE WHEN c.c_nop IN ('N', 'B')
              THEN CASE c.exercice WHEN 'Courant' THEN 'AI' ELSE 'D1' END END AS code,
         CASE
           WHEN TRUNC(c.nature / 10000) = 67 THEN 1
           WHEN TRUNC(c.nature / 10000) IN (66, 0) THEN 2
           WHEN TRUNC(c.nature / 10000) IN (60, 61, 62) THEN 3
           WHEN TRUNC(c.nature / 10000) IN (63, 64) THEN 4
           WHEN TRUNC(c.nature / 10000) BETWEEN 20 AND 26 THEN 5
           WHEN TRUNC(c.nature / 10000) = 65 THEN 6
           ELSE 0
         END AS titre
  FROM   cdel c
)
SELECT exercice, mois, c_nop, nature, SUM(m_regl) AS montant, MAX(code) AS code, MAX(titre) AS titre
FROM   fl
GROUP  BY exercice, mois, c_nop, nature
ORDER  BY exercice, mois, c_nop, nature;


-- @@C3 = Préfixes des n° d'AD rencontrés (utile en début d'exercice)
-- Attendu 2025 : 25 (16 531 lignes), 24 (706), n° non conforme (27).
WITH p AS (
  SELECT TO_DATE('01/01/2025','DD/MM/YYYY') AS d_debut,
         TO_DATE('30/11/2025','DD/MM/YYYY') AS d_fin,
         25                                 AS prefixe_ad
  FROM   dual
),
cdel AS (
  SELECT regl.c_pca, regl.d_cpta, regl.n_regl, lreg.n_lig AS n_lig_r,
         oper.n_op, dope.n_lig_op, regl.l_pv AS l_np, dope.c_ope, dope.c_it,
         dope.c_nat, dope.c_ref1, dope.c_ref2, lreg.m_lig AS m_regl,
         regl.c_nop, regl.c_modreg AS c_mdr, guic.c_ptra AS c_guic, cais.c_ptra AS c_cais,
         EXTRACT(MONTH FROM regl.d_cpta) AS mois,
         CASE WHEN REGEXP_LIKE(SUBSTR(TRIM(dope.c_ref2), -6), '^[0-9]{6}$')
              THEN TO_NUMBER(SUBSTR(TRIM(dope.c_ref2), -6)) END AS nature,
         CASE WHEN REGEXP_LIKE(TRIM(dope.c_ref1), '^[0-9]{10}$')
              THEN TO_NUMBER(SUBSTR(TRIM(dope.c_ref1), 1, 2)) END AS prefixe,
         CASE WHEN REGEXP_LIKE(TRIM(dope.c_ref1), '^[0-9]+$')
               AND TRUNC(TO_NUMBER(TRIM(dope.c_ref1)) / 100000000) = p.prefixe_ad
              THEN 'Courant' ELSE 'Arriere' END AS exercice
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
  AND    dope.c_it LIKE '4742-%'
  AND    dope.d_cpta >= p.d_debut
  AND    dope.d_cpta <  p.d_fin + 1
  AND    regl.c_nop IN ('N', 'B', 'R')
),
fl AS (
  SELECT c.*,
         CASE WHEN c.c_nop IN ('N', 'B')
              THEN CASE c.exercice WHEN 'Courant' THEN 'AI' ELSE 'D1' END END AS code,
         CASE
           WHEN TRUNC(c.nature / 10000) = 67 THEN 1
           WHEN TRUNC(c.nature / 10000) IN (66, 0) THEN 2
           WHEN TRUNC(c.nature / 10000) IN (60, 61, 62) THEN 3
           WHEN TRUNC(c.nature / 10000) IN (63, 64) THEN 4
           WHEN TRUNC(c.nature / 10000) BETWEEN 20 AND 26 THEN 5
           WHEN TRUNC(c.nature / 10000) = 65 THEN 6
           ELSE 0
         END AS titre
  FROM   cdel c
)
SELECT NVL(TO_CHAR(prefixe), 'n° non conforme') AS prefixe_ad, exercice,
       COUNT(*) AS nb_lignes, SUM(m_regl) AS montant
FROM   fl
GROUP  BY NVL(TO_CHAR(prefixe), 'n° non conforme'), exercice
ORDER  BY 1;


-- @@C4 = Par titre budgétaire et exercice (bloc crédits délégués de l'exécution budgétaire)
-- Attendu 2025 courant : T2 5 600 328 551 · T3 19 541 435 106 · T4 4 138 891 187 · T5 148 135 874
-- Attendu 2025 arriéré : T2 179 273 129 · T3 2 755 500 672 · T4 488 500 · T5 501 781 153
WITH p AS (
  SELECT TO_DATE('01/01/2025','DD/MM/YYYY') AS d_debut,
         TO_DATE('30/11/2025','DD/MM/YYYY') AS d_fin,
         25                                 AS prefixe_ad
  FROM   dual
),
cdel AS (
  SELECT regl.c_pca, regl.d_cpta, regl.n_regl, lreg.n_lig AS n_lig_r,
         oper.n_op, dope.n_lig_op, regl.l_pv AS l_np, dope.c_ope, dope.c_it,
         dope.c_nat, dope.c_ref1, dope.c_ref2, lreg.m_lig AS m_regl,
         regl.c_nop, regl.c_modreg AS c_mdr, guic.c_ptra AS c_guic, cais.c_ptra AS c_cais,
         EXTRACT(MONTH FROM regl.d_cpta) AS mois,
         CASE WHEN REGEXP_LIKE(SUBSTR(TRIM(dope.c_ref2), -6), '^[0-9]{6}$')
              THEN TO_NUMBER(SUBSTR(TRIM(dope.c_ref2), -6)) END AS nature,
         CASE WHEN REGEXP_LIKE(TRIM(dope.c_ref1), '^[0-9]{10}$')
              THEN TO_NUMBER(SUBSTR(TRIM(dope.c_ref1), 1, 2)) END AS prefixe,
         CASE WHEN REGEXP_LIKE(TRIM(dope.c_ref1), '^[0-9]+$')
               AND TRUNC(TO_NUMBER(TRIM(dope.c_ref1)) / 100000000) = p.prefixe_ad
              THEN 'Courant' ELSE 'Arriere' END AS exercice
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
  AND    dope.c_it LIKE '4742-%'
  AND    dope.d_cpta >= p.d_debut
  AND    dope.d_cpta <  p.d_fin + 1
  AND    regl.c_nop IN ('N', 'B', 'R')
),
fl AS (
  SELECT c.*,
         CASE WHEN c.c_nop IN ('N', 'B')
              THEN CASE c.exercice WHEN 'Courant' THEN 'AI' ELSE 'D1' END END AS code,
         CASE
           WHEN TRUNC(c.nature / 10000) = 67 THEN 1
           WHEN TRUNC(c.nature / 10000) IN (66, 0) THEN 2
           WHEN TRUNC(c.nature / 10000) IN (60, 61, 62) THEN 3
           WHEN TRUNC(c.nature / 10000) IN (63, 64) THEN 4
           WHEN TRUNC(c.nature / 10000) BETWEEN 20 AND 26 THEN 5
           WHEN TRUNC(c.nature / 10000) = 65 THEN 6
           ELSE 0
         END AS titre
  FROM   cdel c
)
SELECT exercice, titre, COUNT(*) AS nb_lignes, SUM(m_regl) AS montant
FROM   fl
WHERE  code IS NOT NULL
GROUP  BY exercice, titre
ORDER  BY exercice, titre;


-- @@C5 = Anomalies : n° d'AD non conforme ou nature illisible
WITH p AS (
  SELECT TO_DATE('01/01/2025','DD/MM/YYYY') AS d_debut,
         TO_DATE('30/11/2025','DD/MM/YYYY') AS d_fin,
         25                                 AS prefixe_ad
  FROM   dual
),
cdel AS (
  SELECT regl.c_pca, regl.d_cpta, regl.n_regl, lreg.n_lig AS n_lig_r,
         oper.n_op, dope.n_lig_op, regl.l_pv AS l_np, dope.c_ope, dope.c_it,
         dope.c_nat, dope.c_ref1, dope.c_ref2, lreg.m_lig AS m_regl,
         regl.c_nop, regl.c_modreg AS c_mdr, guic.c_ptra AS c_guic, cais.c_ptra AS c_cais,
         EXTRACT(MONTH FROM regl.d_cpta) AS mois,
         CASE WHEN REGEXP_LIKE(SUBSTR(TRIM(dope.c_ref2), -6), '^[0-9]{6}$')
              THEN TO_NUMBER(SUBSTR(TRIM(dope.c_ref2), -6)) END AS nature,
         CASE WHEN REGEXP_LIKE(TRIM(dope.c_ref1), '^[0-9]{10}$')
              THEN TO_NUMBER(SUBSTR(TRIM(dope.c_ref1), 1, 2)) END AS prefixe,
         CASE WHEN REGEXP_LIKE(TRIM(dope.c_ref1), '^[0-9]+$')
               AND TRUNC(TO_NUMBER(TRIM(dope.c_ref1)) / 100000000) = p.prefixe_ad
              THEN 'Courant' ELSE 'Arriere' END AS exercice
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
  AND    dope.c_it LIKE '4742-%'
  AND    dope.d_cpta >= p.d_debut
  AND    dope.d_cpta <  p.d_fin + 1
  AND    regl.c_nop IN ('N', 'B', 'R')
),
fl AS (
  SELECT c.*,
         CASE WHEN c.c_nop IN ('N', 'B')
              THEN CASE c.exercice WHEN 'Courant' THEN 'AI' ELSE 'D1' END END AS code,
         CASE
           WHEN TRUNC(c.nature / 10000) = 67 THEN 1
           WHEN TRUNC(c.nature / 10000) IN (66, 0) THEN 2
           WHEN TRUNC(c.nature / 10000) IN (60, 61, 62) THEN 3
           WHEN TRUNC(c.nature / 10000) IN (63, 64) THEN 4
           WHEN TRUNC(c.nature / 10000) BETWEEN 20 AND 26 THEN 5
           WHEN TRUNC(c.nature / 10000) = 65 THEN 6
           ELSE 0
         END AS titre
  FROM   cdel c
)
SELECT d_cpta, c_pca, n_regl, n_lig_r, c_ref1, c_ref2, l_np, c_nop, m_regl,
       CASE WHEN prefixe IS NULL THEN 'n° d''AD non conforme' END AS anomalie_ad,
       CASE WHEN nature IS NULL THEN 'nature illisible' END AS anomalie_nature
FROM   fl
WHERE  prefixe IS NULL OR nature IS NULL
ORDER  BY d_cpta, c_pca, n_regl;


-- @@C6 = Détail d'une cellule SROT · AI, mars (attendu 2025 : 3 394 236 401)
WITH p AS (
  SELECT TO_DATE('01/01/2025','DD/MM/YYYY') AS d_debut,
         TO_DATE('30/11/2025','DD/MM/YYYY') AS d_fin,
         25                                 AS prefixe_ad
  FROM   dual
),
cdel AS (
  SELECT regl.c_pca, regl.d_cpta, regl.n_regl, lreg.n_lig AS n_lig_r,
         oper.n_op, dope.n_lig_op, regl.l_pv AS l_np, dope.c_ope, dope.c_it,
         dope.c_nat, dope.c_ref1, dope.c_ref2, lreg.m_lig AS m_regl,
         regl.c_nop, regl.c_modreg AS c_mdr, guic.c_ptra AS c_guic, cais.c_ptra AS c_cais,
         EXTRACT(MONTH FROM regl.d_cpta) AS mois,
         CASE WHEN REGEXP_LIKE(SUBSTR(TRIM(dope.c_ref2), -6), '^[0-9]{6}$')
              THEN TO_NUMBER(SUBSTR(TRIM(dope.c_ref2), -6)) END AS nature,
         CASE WHEN REGEXP_LIKE(TRIM(dope.c_ref1), '^[0-9]{10}$')
              THEN TO_NUMBER(SUBSTR(TRIM(dope.c_ref1), 1, 2)) END AS prefixe,
         CASE WHEN REGEXP_LIKE(TRIM(dope.c_ref1), '^[0-9]+$')
               AND TRUNC(TO_NUMBER(TRIM(dope.c_ref1)) / 100000000) = p.prefixe_ad
              THEN 'Courant' ELSE 'Arriere' END AS exercice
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
  AND    dope.c_it LIKE '4742-%'
  AND    dope.d_cpta >= p.d_debut
  AND    dope.d_cpta <  p.d_fin + 1
  AND    regl.c_nop IN ('N', 'B', 'R')
),
fl AS (
  SELECT c.*,
         CASE WHEN c.c_nop IN ('N', 'B')
              THEN CASE c.exercice WHEN 'Courant' THEN 'AI' ELSE 'D1' END END AS code,
         CASE
           WHEN TRUNC(c.nature / 10000) = 67 THEN 1
           WHEN TRUNC(c.nature / 10000) IN (66, 0) THEN 2
           WHEN TRUNC(c.nature / 10000) IN (60, 61, 62) THEN 3
           WHEN TRUNC(c.nature / 10000) IN (63, 64) THEN 4
           WHEN TRUNC(c.nature / 10000) BETWEEN 20 AND 26 THEN 5
           WHEN TRUNC(c.nature / 10000) = 65 THEN 6
           ELSE 0
         END AS titre
  FROM   cdel c
)
SELECT d_cpta, c_pca, n_regl, n_lig_r, c_ref1 AS n_ad, nature, titre, c_nop, l_np, m_regl
FROM   fl
WHERE  code = 'AI' AND mois = 3
ORDER  BY m_regl DESC;
