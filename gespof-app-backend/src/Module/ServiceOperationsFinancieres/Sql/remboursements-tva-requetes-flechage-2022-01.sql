-- =====================================================================
-- REMBOURSEMENTS DE TVA · requêtes de test · période 01/01/2022 → 31/01/2022
-- Oracle DC (DMC) et IG (GTR), lecture seule · Navicat ou SQL Developer
-- Aucune variable bind (:param) ni esperluette : exécutables tels quels.
-- En production, la période est l'exercice : du 01/01 à la date de situation.
--
-- Sources : manuel SROT (« Les remboursements TVA de l'exercice » : DC, règlements
-- sur mandats de trésorerie, compte 4781-31, nature 81 ; « Les restes-à-payer TVA » :
-- DC, RAP sur mandats de trésorerie) ; SPEC-SOF-agent §5.4 (Analyse TVA.xlsm) ;
-- requêtes du dépôt depenses-remboursements-tva-exercice.sql, depenses-reste-a-payer-4781-31.sql,
-- depenses-reglements-tva-ig.sql (toutes marquées « A VERIFIER »).
--
-- Corrections par rapport aux requêtes du dépôt :
--   * libellé de nature : GTR.NATU filtrée sur c_nat = 81 SANS table de nature renvoie
--     2 lignes (52/81 TVA et 53/81 pénalités domaines) -> le CROSS JOIN doublait chaque ligne.
--     Ici : libellé lu avec c_typnat = 52, ou pas de libellé.
--   * colonnes dans l'ordre du format F4 (XRGM) utilisé par GESPOF, D_VISA ajouté.
--   * IG : jointures GUIC, CAIS et CONT retirées (inutiles au rapprochement ; CONT en
--     jointure interne fait perdre les lignes sans contribuable).
-- =====================================================================


-- @@Q1 = Remboursements DC : règlements sur mandats de trésorerie (form DC XRGM), format F4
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
WHERE  ratt.c_orig  = 'M'
AND    ratt.c_it    = '4781-31'
AND    ratt.c_nat   = 81
AND    regt.m_regl  > 0
AND    regt.d_regl >= TO_DATE('01/01/2022','DD/MM/YYYY')
AND    regt.d_regl <  TO_DATE('31/01/2022','DD/MM/YYYY') + 1
ORDER  BY regt.d_regl, regt.n_emis, regt.n_regl;


-- @@Q2 = Règlements IG : dépenses 4781-31 nature 81, disponibilités N et B (form IG VIDR)
SELECT regl.c_pca, regl.d_cpta, regl.n_regl, lreg.n_lig AS n_lig_r,
       oper.n_op, oper.n_mattir, regl.l_pv AS l_np,
       dope.c_it, dope.c_typnat, dope.c_nat, dope.c_ref1, dope.c_ref2,
       lreg.m_lig AS m_regl, regl.c_nop, regl.c_modreg AS c_mdr, regl.n_cheq
FROM   GTR.DOPE dope
JOIN   GTR.LREG lreg ON lreg.c_pca = dope.c_pca AND lreg.n_op = dope.n_op
                    AND lreg.n_lig_op = dope.n_lig_op AND lreg.d_cpta = dope.d_cpta
JOIN   GTR.REGL regl ON regl.c_pca = lreg.c_pca AND regl.n_regl = lreg.n_regl
                    AND regl.d_cpta = lreg.d_cpta
JOIN   GTR.OPER oper ON oper.c_pca = regl.c_pca AND oper.n_op = regl.n_op
                    AND oper.d_cpta = regl.d_cpta
WHERE  dope.c_typ_det = 'D'
AND    dope.c_it      = '4781-31'
AND    dope.c_nat     = 81
AND    regl.c_nop IN ('N','B')
AND    dope.d_cpta >= TO_DATE('01/01/2022','DD/MM/YYYY')
AND    dope.d_cpta <  TO_DATE('31/01/2022','DD/MM/YYYY') + 1
ORDER  BY regl.d_cpta, regl.n_regl, lreg.n_lig;


-- @@Q3 = Restes à payer TVA (form DC XRAM), format F5 : mandats émis non entièrement réglés
SELECT mtre.c_pc AS pc, ratt.n_emis, ratt.d_emis, ratt.c_it AS compte, ratt.c_nat AS nat,
       ratt.c_mdr AS mdr,
       CASE WHEN ratt.n_benc IS NULL THEN ratt.n_mattir END AS matric,
       CASE WHEN ratt.n_benc IS NULL
            THEN (SELECT b.l_nm1tir FROM DMC.BENE b WHERE b.n_mattir = ratt.n_mattir)
            ELSE (SELECT b.l_nm1tir FROM DMC.BENC b WHERE b.n_benc = ratt.n_benc)
       END AS nom,
       ratt.m_rest AS rap, ratt.d_visa, ratt.l_ref1 || ' ' || ratt.l_ref2 AS objet,
       ratt.l_ref3 AS ref, ratt.c_blocag, ratt.l_blocag, 'R' AS orig
FROM   DMC.RATT ratt
JOIN   DMC.MTRE mtre ON mtre.c_orig = ratt.c_orig AND mtre.n_emis = ratt.n_emis
WHERE  ratt.c_orig = 'M'
AND    ratt.c_it   = '4781-31'
AND    ratt.c_nat  = 81
AND    ratt.m_rest > 0
AND    ratt.d_emis <  TO_DATE('31/01/2022','DD/MM/YYYY') + 1
UNION ALL
SELECT mtre.c_pc, ratt.n_emis, ratt.d_emis, ratt.c_it, ratt.c_nat, regt.c_mdr,
       CASE WHEN ratt.n_benc IS NULL THEN ratt.n_mattir END,
       CASE WHEN ratt.n_benc IS NULL
            THEN (SELECT b.l_nm1tir FROM DMC.BENE b WHERE b.n_mattir = ratt.n_mattir)
            ELSE (SELECT b.l_nm1tir FROM DMC.BENC b WHERE b.n_benc = ratt.n_benc)
       END,
       regt.m_regl, ratt.d_visa, ratt.l_ref1 || ' ' || ratt.l_ref2, ratt.l_ref3,
       ratt.c_blocag, ratt.l_blocag, 'T'
FROM   DMC.RATT ratt
JOIN   DMC.REGT regt ON regt.c_orig = ratt.c_orig AND regt.n_emis = ratt.n_emis
JOIN   DMC.MTRE mtre ON mtre.c_orig = ratt.c_orig AND mtre.n_emis = ratt.n_emis
WHERE  ratt.c_orig = 'M'
AND    ratt.c_it   = '4781-31'
AND    ratt.c_nat  = 81
AND    regt.m_regl > 0
AND    regt.d_regl IS NULL
AND    ratt.d_emis <  TO_DATE('31/01/2022','DD/MM/YYYY') + 1
ORDER  BY 3;


-- @@Q4 = Contrôle : la nature 81 existe dans deux tables (doublons de libellé)
SELECT c_typnat, c_nat, l_nat FROM GTR.NATU WHERE c_nat = 81 ORDER BY c_typnat;


-- =====================================================================
-- FLÉCHAGE SROT
--   * appariement DC <-> IG un pour un, par montant (règle du classeur Analyse TVA :
--     la n-ième occurrence d'un montant côté DC va avec la n-ième côté IG, par date).
--     Variante stricte (montant + matricule) : ajouter le matricule aux deux PARTITION BY.
--   * seuls les mandats retrouvés dans IG comptent ; montant retenu = montant IG (REG).
--   * COURANT si l'année d'émission du mandat = exercice (2022) -> ligne 400,
--     sinon ANTERIEUR -> ligne 401 ; mois = mois du règlement DC.
--   * PETROLE / HORS PETROLE : matricule dans la liste TVA des sociétés pétrolières (25).
-- =====================================================================

-- @@F1 = Détail : chaque mandat DC, son règlement IG, l'exercice, la ligne SROT
WITH dc AS (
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
    WHERE  ratt.c_orig  = 'M'
    AND    ratt.c_it    = '4781-31'
    AND    ratt.c_nat   = 81
    AND    regt.m_regl  > 0
    AND    regt.d_regl >= TO_DATE('01/01/2022','DD/MM/YYYY')
    AND    regt.d_regl <  TO_DATE('31/01/2022','DD/MM/YYYY') + 1
),
ig AS (
    SELECT regl.c_pca, regl.d_cpta, regl.n_regl, lreg.n_lig AS n_lig_r,
           oper.n_op, oper.n_mattir, regl.l_pv AS l_np,
           dope.c_it, dope.c_typnat, dope.c_nat, dope.c_ref1, dope.c_ref2,
           lreg.m_lig AS m_regl, regl.c_nop, regl.c_modreg AS c_mdr, regl.n_cheq
    FROM   GTR.DOPE dope
    JOIN   GTR.LREG lreg ON lreg.c_pca = dope.c_pca AND lreg.n_op = dope.n_op
                        AND lreg.n_lig_op = dope.n_lig_op AND lreg.d_cpta = dope.d_cpta
    JOIN   GTR.REGL regl ON regl.c_pca = lreg.c_pca AND regl.n_regl = lreg.n_regl
                        AND regl.d_cpta = lreg.d_cpta
    JOIN   GTR.OPER oper ON oper.c_pca = regl.c_pca AND oper.n_op = regl.n_op
                        AND oper.d_cpta = regl.d_cpta
    WHERE  dope.c_typ_det = 'D'
    AND    dope.c_it      = '4781-31'
    AND    dope.c_nat     = 81
    AND    regl.c_nop IN ('N','B')
    AND    dope.d_cpta >= TO_DATE('01/01/2022','DD/MM/YYYY')
    AND    dope.d_cpta <  TO_DATE('31/01/2022','DD/MM/YYYY') + 1
),
dc_r AS (
    SELECT dc.*, ROW_NUMBER() OVER (PARTITION BY dc.m_regl ORDER BY dc.dat_regl, dc.n_emis, dc.n_regl) AS rang
    FROM   dc
),
ig_r AS (
    SELECT ig.*, ROW_NUMBER() OVER (PARTITION BY ig.m_regl ORDER BY ig.d_cpta, ig.n_regl, ig.n_lig_r) AS rang
    FROM   ig
),
app AS (
    SELECT d.*, i.n_regl AS ig_n_regl, i.d_cpta AS ig_d_cpta, i.c_nop AS ig_c_nop,
           i.n_mattir AS ig_matricule, i.m_regl AS reg,
           CASE WHEN i.n_regl IS NULL THEN 'NON RETROUVE DANS IG' ELSE 'RETROUVE' END AS statut_ig,
           CASE WHEN EXTRACT(YEAR FROM d.d_emis) = 2022 THEN 'COURANT' ELSE 'ANTERIEUR' END AS exercice,
           CASE WHEN EXTRACT(YEAR FROM d.d_emis) = 2022 THEN '400' ELSE '401' END AS ligne_srot,
           CASE WHEN NVL(LTRIM(TO_CHAR(d.matric), '0'), '0') IN ('49011','49372','730280','737161','739969','740402','744566','745484','770458','773345','774715','780245','781408','783618','784052','784727','786131','787663','790243','790299','790335','795099','796081','798380','799010')
                THEN 'PETROLE' ELSE 'HORS PETROLE' END AS oil,
           CASE WHEN i.n_regl IS NOT NULL
                 AND NVL(LTRIM(TO_CHAR(i.n_mattir), '0'), '0') <> NVL(LTRIM(TO_CHAR(d.matric), '0'), '0')
                THEN 'MATRICULE DIFFERENT' END AS alerte
    FROM   dc_r d
    LEFT JOIN ig_r i ON i.m_regl = d.m_regl AND i.rang = d.rang
)
SELECT dat_regl, n_emis, n_regl, d_emis, matric, nom, m_regl, m_net,
       ig_n_regl, ig_d_cpta, ig_c_nop, reg, statut_ig, exercice, ligne_srot, oil, alerte
FROM   app
ORDER  BY dat_regl, n_emis, n_regl;


-- @@F2 = Synthèse SROT : lignes 400 / 401 par mois, en FCFA (mandats retrouvés dans IG)
WITH dc AS (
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
    WHERE  ratt.c_orig  = 'M'
    AND    ratt.c_it    = '4781-31'
    AND    ratt.c_nat   = 81
    AND    regt.m_regl  > 0
    AND    regt.d_regl >= TO_DATE('01/01/2022','DD/MM/YYYY')
    AND    regt.d_regl <  TO_DATE('31/01/2022','DD/MM/YYYY') + 1
),
ig AS (
    SELECT regl.c_pca, regl.d_cpta, regl.n_regl, lreg.n_lig AS n_lig_r,
           oper.n_op, oper.n_mattir, regl.l_pv AS l_np,
           dope.c_it, dope.c_typnat, dope.c_nat, dope.c_ref1, dope.c_ref2,
           lreg.m_lig AS m_regl, regl.c_nop, regl.c_modreg AS c_mdr, regl.n_cheq
    FROM   GTR.DOPE dope
    JOIN   GTR.LREG lreg ON lreg.c_pca = dope.c_pca AND lreg.n_op = dope.n_op
                        AND lreg.n_lig_op = dope.n_lig_op AND lreg.d_cpta = dope.d_cpta
    JOIN   GTR.REGL regl ON regl.c_pca = lreg.c_pca AND regl.n_regl = lreg.n_regl
                        AND regl.d_cpta = lreg.d_cpta
    JOIN   GTR.OPER oper ON oper.c_pca = regl.c_pca AND oper.n_op = regl.n_op
                        AND oper.d_cpta = regl.d_cpta
    WHERE  dope.c_typ_det = 'D'
    AND    dope.c_it      = '4781-31'
    AND    dope.c_nat     = 81
    AND    regl.c_nop IN ('N','B')
    AND    dope.d_cpta >= TO_DATE('01/01/2022','DD/MM/YYYY')
    AND    dope.d_cpta <  TO_DATE('31/01/2022','DD/MM/YYYY') + 1
),
dc_r AS (
    SELECT dc.*, ROW_NUMBER() OVER (PARTITION BY dc.m_regl ORDER BY dc.dat_regl, dc.n_emis, dc.n_regl) AS rang
    FROM   dc
),
ig_r AS (
    SELECT ig.*, ROW_NUMBER() OVER (PARTITION BY ig.m_regl ORDER BY ig.d_cpta, ig.n_regl, ig.n_lig_r) AS rang
    FROM   ig
),
app AS (
    SELECT d.*, i.n_regl AS ig_n_regl, i.d_cpta AS ig_d_cpta, i.c_nop AS ig_c_nop,
           i.n_mattir AS ig_matricule, i.m_regl AS reg,
           CASE WHEN i.n_regl IS NULL THEN 'NON RETROUVE DANS IG' ELSE 'RETROUVE' END AS statut_ig,
           CASE WHEN EXTRACT(YEAR FROM d.d_emis) = 2022 THEN 'COURANT' ELSE 'ANTERIEUR' END AS exercice,
           CASE WHEN EXTRACT(YEAR FROM d.d_emis) = 2022 THEN '400' ELSE '401' END AS ligne_srot,
           CASE WHEN NVL(LTRIM(TO_CHAR(d.matric), '0'), '0') IN ('49011','49372','730280','737161','739969','740402','744566','745484','770458','773345','774715','780245','781408','783618','784052','784727','786131','787663','790243','790299','790335','795099','796081','798380','799010')
                THEN 'PETROLE' ELSE 'HORS PETROLE' END AS oil,
           CASE WHEN i.n_regl IS NOT NULL
                 AND NVL(LTRIM(TO_CHAR(i.n_mattir), '0'), '0') <> NVL(LTRIM(TO_CHAR(d.matric), '0'), '0')
                THEN 'MATRICULE DIFFERENT' END AS alerte
    FROM   dc_r d
    LEFT JOIN ig_r i ON i.m_regl = d.m_regl AND i.rang = d.rang
)
SELECT ligne_srot, TO_CHAR(dat_regl, 'MM') AS mois, oil,
       COUNT(*) AS nb_mandats, SUM(reg) AS montant_fcfa
FROM   app
WHERE  statut_ig = 'RETROUVE'
GROUP  BY ROLLUP (ligne_srot, TO_CHAR(dat_regl, 'MM'), oil)
ORDER  BY ligne_srot, mois, oil;


-- @@F3 = Contrôle : lignes IG 4781-31 / 81 qu'aucun mandat DC n'explique
WITH dc AS (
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
    WHERE  ratt.c_orig  = 'M'
    AND    ratt.c_it    = '4781-31'
    AND    ratt.c_nat   = 81
    AND    regt.m_regl  > 0
    AND    regt.d_regl >= TO_DATE('01/01/2022','DD/MM/YYYY')
    AND    regt.d_regl <  TO_DATE('31/01/2022','DD/MM/YYYY') + 1
),
ig AS (
    SELECT regl.c_pca, regl.d_cpta, regl.n_regl, lreg.n_lig AS n_lig_r,
           oper.n_op, oper.n_mattir, regl.l_pv AS l_np,
           dope.c_it, dope.c_typnat, dope.c_nat, dope.c_ref1, dope.c_ref2,
           lreg.m_lig AS m_regl, regl.c_nop, regl.c_modreg AS c_mdr, regl.n_cheq
    FROM   GTR.DOPE dope
    JOIN   GTR.LREG lreg ON lreg.c_pca = dope.c_pca AND lreg.n_op = dope.n_op
                        AND lreg.n_lig_op = dope.n_lig_op AND lreg.d_cpta = dope.d_cpta
    JOIN   GTR.REGL regl ON regl.c_pca = lreg.c_pca AND regl.n_regl = lreg.n_regl
                        AND regl.d_cpta = lreg.d_cpta
    JOIN   GTR.OPER oper ON oper.c_pca = regl.c_pca AND oper.n_op = regl.n_op
                        AND oper.d_cpta = regl.d_cpta
    WHERE  dope.c_typ_det = 'D'
    AND    dope.c_it      = '4781-31'
    AND    dope.c_nat     = 81
    AND    regl.c_nop IN ('N','B')
    AND    dope.d_cpta >= TO_DATE('01/01/2022','DD/MM/YYYY')
    AND    dope.d_cpta <  TO_DATE('31/01/2022','DD/MM/YYYY') + 1
),
dc_r AS (
    SELECT dc.*, ROW_NUMBER() OVER (PARTITION BY dc.m_regl ORDER BY dc.dat_regl, dc.n_emis, dc.n_regl) AS rang
    FROM   dc
),
ig_r AS (
    SELECT ig.*, ROW_NUMBER() OVER (PARTITION BY ig.m_regl ORDER BY ig.d_cpta, ig.n_regl, ig.n_lig_r) AS rang
    FROM   ig
)
SELECT i.d_cpta, i.n_regl, i.n_mattir, i.l_np, i.m_regl, i.c_nop
FROM   ig_r i
WHERE  NOT EXISTS (SELECT 1 FROM dc_r d WHERE d.m_regl = i.m_regl AND d.rang = i.rang)
ORDER  BY i.d_cpta, i.n_regl;
