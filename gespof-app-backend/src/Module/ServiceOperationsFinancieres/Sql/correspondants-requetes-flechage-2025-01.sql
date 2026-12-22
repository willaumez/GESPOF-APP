-- =====================================================================
-- Correspondants (recettes et dépenses) · requêtes de test et fléchage SROT
-- Période de test : janvier 2025 (le fichier DSI « Correspondants.xlsx »
-- et le RD Model Automatisé 2025 servent de référence).
--
-- À lancer dans Navicat, sur Oracle en lecture seule : pas de variable bind,
-- pas de « & ». Pour un autre mois, changer les deux dates.
--
-- HYPOTHÈSES À VÉRIFIER AVEC Q1 (le fichier DSI ne dit pas comment il est fait) :
--   H1. recettes = c_typ_det 'X' ou 'S', dépenses = c_typ_det 'D'
--       (comme les recettes douanières, fiscales et pétrolières de GESPOF),
--   H2. disponibilités numéraire et bancaire seulement (c_nop 'N','B'),
--   H3. mois = mois de la date comptable (d_cpta), montant = lreg.m_lig.
-- Si Q1 montre que le fichier DSI est obtenu autrement (autre c_nop, autre
-- date, montant net), corriger Q2, F1 et F2 avant de brancher la chaîne.
-- Si l'écart reste inexpliqué : retrouver l'écran IG ou l'état utilisé par
-- la DSI et l'envoyer au SOF (Claude) pour aligner la requête.
--
-- Références janvier 2025 (fichier DSI, en FCFA) :
--   Recettes : 123 comptes mouvementés, total 30 647 672 186
--     4712-601  24 204 617 296 · 4443-323  1 161 760 186 · 4663-112  657 105 165
--     4663-121     110 074 499 · 4661-14        6 299 031 · 4443-010      100 000
--   Dépenses : 193 comptes mouvementés, total 73 922 992 757
--     1811-11   26 542 477 279 · 4663-278  7 335 204 470 · 4663-542  7 124 921 352
--     4663-501   6 920 000 000 · 4663-121    127 943 624 · 4661-14     238 895 826
-- =====================================================================


-- @@Q1 = Diagnostic : montants par compte, sens, type de détail et disponibilité
-- Comparer, compte par compte, avec les feuilles RECETTES et DEPENSES du
-- fichier DSI (colonne 1 = janvier, en millions). La combinaison de
-- c_typ_det et c_nop qui redonne les montants DSI est la bonne.
SELECT dope.c_it                              AS compte,
       dope.c_typ_det                         AS type_detail,
       regl.c_nop                             AS disponibilite,
       COUNT(*)                               AS nb_lignes,
       SUM(lreg.m_lig)                        AS montant
FROM   GTR.DOPE dope
JOIN   GTR.LREG lreg ON lreg.c_pca = dope.c_pca AND lreg.n_op = dope.n_op
                    AND lreg.n_lig_op = dope.n_lig_op AND lreg.d_cpta = dope.d_cpta
JOIN   GTR.REGL regl ON regl.c_pca = lreg.c_pca AND regl.n_regl = lreg.n_regl
                    AND regl.d_cpta = lreg.d_cpta
WHERE  dope.d_cpta >= TO_DATE('01/01/2025','DD/MM/YYYY')
AND    dope.d_cpta <  TO_DATE('31/01/2025','DD/MM/YYYY') + 1
AND    dope.c_it IN ('4712-601','4443-323','4663-112','4663-121','4661-14','4443-010',
                     '1811-11','4663-278','4663-542','4663-501')
GROUP  BY dope.c_it, dope.c_typ_det, regl.c_nop
ORDER  BY dope.c_it, dope.c_typ_det, regl.c_nop;


-- @@Q2 = Extraction de la chaîne : compte × mois × sens (hypothèses H1 à H3)
-- C'est ce que la chaîne GESPOF stocke. Le filtre sur les 20 racines est large
-- (1812, 4701, 4781 ramènent aussi des comptes d'autres chaînes) : la chaîne ne
-- garde que les comptes du référentiel. Sur ces comptes seulement, le total
-- attendu est de 30 647 672 186 en recettes et 73 922 992 757 en dépenses
-- (somme des lignes et de HORS_SROT dans F1 et F2), si le fichier DSI suit H1 à H3.
SELECT dope.c_it                              AS compte,
       CASE WHEN dope.c_typ_det = 'D' THEN 'D' ELSE 'R' END AS sens,
       EXTRACT(MONTH FROM dope.d_cpta)        AS mois,
       COUNT(*)                               AS nb_lignes,
       SUM(lreg.m_lig)                        AS montant
FROM   GTR.DOPE dope
JOIN   GTR.LREG lreg ON lreg.c_pca = dope.c_pca AND lreg.n_op = dope.n_op
                    AND lreg.n_lig_op = dope.n_lig_op AND lreg.d_cpta = dope.d_cpta
JOIN   GTR.REGL regl ON regl.c_pca = lreg.c_pca AND regl.n_regl = lreg.n_regl
                    AND regl.d_cpta = lreg.d_cpta
WHERE  dope.c_typ_det IN ('X','S','D')
AND    regl.c_nop IN ('N','B')
AND    dope.d_cpta >= TO_DATE('01/01/2025','DD/MM/YYYY')
AND    dope.d_cpta <  TO_DATE('31/01/2025','DD/MM/YYYY') + 1
AND   (dope.c_it LIKE '1811-%'
            OR dope.c_it LIKE '1812-%'
            OR dope.c_it LIKE '4221-%'
            OR dope.c_it LIKE '4411-%'
            OR dope.c_it LIKE '4412-%'
            OR dope.c_it LIKE '4443-%'
            OR dope.c_it LIKE '4444-%'
            OR dope.c_it LIKE '4445-%'
            OR dope.c_it LIKE '4513-%'
            OR dope.c_it LIKE '4623-%'
            OR dope.c_it LIKE '4661-%'
            OR dope.c_it LIKE '4663-%'
            OR dope.c_it LIKE '4665-%'
            OR dope.c_it LIKE '4701-%'
            OR dope.c_it LIKE '4712-%'
            OR dope.c_it LIKE '4742-%'
            OR dope.c_it LIKE '4751-%'
            OR dope.c_it LIKE '4781-%'
            OR dope.c_it LIKE '5124-%'
            OR dope.c_it LIKE '5841-%')
GROUP  BY dope.c_it, CASE WHEN dope.c_typ_det = 'D' THEN 'D' ELSE 'R' END,
          EXTRACT(MONTH FROM dope.d_cpta)
ORDER  BY 2, 1, 3;


-- @@Q3 = Détail d'un compte pour un mois (ce que montre le clic sur une cellule)
-- Exemple : 4663-121 CONSIGNATIONS TRESOR, janvier 2025.
SELECT regl.c_pca, regl.d_cpta, regl.n_regl, lreg.n_lig AS n_lig_r,
       dope.c_typ_det AS type_detail, oper.n_op, oper.n_mattir, regl.l_pv AS libelle,
       dope.c_it, dope.c_nat, lreg.m_lig AS montant, regl.c_nop, regl.c_modreg AS c_mdr
FROM   GTR.DOPE dope
JOIN   GTR.LREG lreg ON lreg.c_pca = dope.c_pca AND lreg.n_op = dope.n_op
                    AND lreg.n_lig_op = dope.n_lig_op AND lreg.d_cpta = dope.d_cpta
JOIN   GTR.REGL regl ON regl.c_pca = lreg.c_pca AND regl.n_regl = lreg.n_regl
                    AND regl.d_cpta = lreg.d_cpta
JOIN   GTR.OPER oper ON oper.c_pca = regl.c_pca AND oper.n_op = regl.n_op
                    AND oper.d_cpta = regl.d_cpta
WHERE  dope.c_it = '4663-121'
AND    dope.c_typ_det IN ('X','S','D')
AND    regl.c_nop IN ('N','B')
AND    dope.d_cpta >= TO_DATE('01/01/2025','DD/MM/YYYY')
AND    dope.d_cpta <  TO_DATE('31/01/2025','DD/MM/YYYY') + 1
ORDER  BY dope.c_typ_det, regl.d_cpta, regl.n_regl, lreg.n_lig;


-- @@F1 = Fléchage SROT des recettes des correspondants (lignes AZ à AAG)
-- Le CASE reproduit le référentiel joint (02-comptes.csv × 01-categories.csv).
-- HORS_SROT = compte connu, catégorie non retenue, NON_CLASSE = compte d'une
-- racine surveillée absent du référentiel (à classer par l'agent).
-- Attendu janvier 2025 (RD Model, en FCFA) :
--   AZ 4 058 656 251 · AAA 758 314 223 · AAB 220 640 400 · AAC 767 179 664
--   AAD 6 329 610 · AAE 124 211 500 · AAG 440 577 510 · HORS_SROT 24 271 763 028
WITH ops AS (
    SELECT dope.c_it,
           EXTRACT(MONTH FROM dope.d_cpta) AS mois,
           lreg.m_lig                      AS montant
    FROM   GTR.DOPE dope
    JOIN   GTR.LREG lreg ON lreg.c_pca = dope.c_pca AND lreg.n_op = dope.n_op
                        AND lreg.n_lig_op = dope.n_lig_op AND lreg.d_cpta = dope.d_cpta
    JOIN   GTR.REGL regl ON regl.c_pca = lreg.c_pca AND regl.n_regl = lreg.n_regl
                        AND regl.d_cpta = lreg.d_cpta
    WHERE  dope.c_typ_det IN ('X','S')
    AND    regl.c_nop IN ('N','B')
    AND    dope.d_cpta >= TO_DATE('01/01/2025','DD/MM/YYYY')
    AND    dope.d_cpta <  TO_DATE('31/01/2025','DD/MM/YYYY') + 1
    AND   (dope.c_it LIKE '1811-%'
            OR dope.c_it LIKE '1812-%'
            OR dope.c_it LIKE '4221-%'
            OR dope.c_it LIKE '4411-%'
            OR dope.c_it LIKE '4412-%'
            OR dope.c_it LIKE '4443-%'
            OR dope.c_it LIKE '4444-%'
            OR dope.c_it LIKE '4445-%'
            OR dope.c_it LIKE '4513-%'
            OR dope.c_it LIKE '4623-%'
            OR dope.c_it LIKE '4661-%'
            OR dope.c_it LIKE '4663-%'
            OR dope.c_it LIKE '4665-%'
            OR dope.c_it LIKE '4701-%'
            OR dope.c_it LIKE '4712-%'
            OR dope.c_it LIKE '4742-%'
            OR dope.c_it LIKE '4751-%'
            OR dope.c_it LIKE '4781-%'
            OR dope.c_it LIKE '5124-%'
            OR dope.c_it LIKE '5841-%')
), flech AS (
    SELECT x.c_it, x.mois, x.montant,
       CASE
         WHEN x.c_it IN ('4411-120', '4411-121', '4411-122', '4411-123', '4411-124', '4411-130', '4411-140', '4411-220',
                         '4411-221', '4411-222', '4411-223', '4411-224', '4411-225', '4411-226', '4411-227', '4411-228',
                         '4411-229', '4411-231', '4411-270', '4411-320', '4411-321', '4411-420', '4411-421', '4411-422',
                         '4411-423', '4411-424', '4411-425', '4411-426', '4411-427', '4411-428', '4411-520', '4411-521',
                         '4411-522', '4411-523', '4411-524', '4411-525', '4411-620', '4411-621', '4411-622', '4411-623',
                         '4411-720', '4411-721', '4411-722', '4411-723', '4411-820', '4411-821', '4411-822', '4411-920',
                         '4411-921', '4411-922', '4411-923', '4411-924', '4412-100', '4412-101', '4412-102', '4412-103',
                         '4412-200', '4412-201', '4412-202', '4412-203', '4412-204', '4412-205', '4412-206', '4412-207',
                         '4412-208', '4412-209', '4412-210', '4412-300', '4412-301', '4412-400', '4412-401', '4412-402',
                         '4412-403', '4412-404', '4412-405', '4412-406', '4412-407', '4412-408', '4412-500', '4412-501',
                         '4412-502', '4412-503', '4412-504', '4412-505', '4412-600', '4412-601', '4412-602', '4412-603',
                         '4412-700', '4412-701', '4412-702', '4412-703', '4412-800', '4412-801', '4412-802', '4412-900',
                         '4412-901', '4412-902', '4412-903', '4412-904') THEN 'AAG'
         WHEN x.c_it IN ('4443-001', '4443-003', '4443-004', '4443-005', '4443-006', '4443-007', '4443-008', '4443-009',
                         '4443-010', '4443-011', '4443-013', '4443-014', '4443-015', '4443-016', '4443-018', '4443-101',
                         '4443-201', '4443-202', '4443-203', '4443-204', '4443-301', '4443-302', '4443-304', '4443-305',
                         '4443-307', '4443-309', '4443-310', '4443-311', '4443-313', '4443-314', '4443-316', '4443-321',
                         '4443-323', '4443-333', '4443-334', '4443-335', '4443-336', '4443-337', '4443-338', '4443-339',
                         '4443-340', '4443-341', '4443-343', '4443-344', '4443-401', '4443-402', '4443-404', '4443-405',
                         '4443-406', '4443-407', '4443-408', '4443-501', '4443-503', '4443-601', '4443-602', '4443-603',
                         '4443-604', '4443-606', '4443-607', '4443-608', '4443-609', '4443-612', '4443-613', '4443-615',
                         '4443-616', '4443-617', '4443-618', '4443-620', '4443-622', '4443-623', '4443-624', '4443-625',
                         '4443-626', '4443-628', '4443-629', '4443-632', '4443-633', '4443-634', '4443-636', '4443-637',
                         '4443-638', '4443-640', '4443-641', '4443-645', '4443-646', '4443-647', '4443-649', '4443-652',
                         '4443-653', '4443-654', '4443-655', '4443-657', '4443-660', '4443-662', '4443-701', '4443-702',
                         '4443-703', '4443-704', '4443-706', '4443-707', '4443-801', '4443-802', '4443-803', '4443-804',
                         '4443-805', '4443-807', '4443-808', '4443-809', '4443-810', '4443-811', '4443-812', '4443-813',
                         '4443-815', '4443-816', '4443-817', '4443-819', '4443-820', '4443-821', '4443-822', '4443-902',
                         '4443-903', '4443-905', '4444-002', '4444-003', '4444-306', '4444-509', '4444-535', '4444-702') THEN 'AZ'
         WHEN x.c_it IN ('4444-011', '4444-013', '4444-015', '4444-016', '4444-017', '4444-101', '4444-303', '4444-333',
                         '4444-336', '4444-339', '4444-344', '4444-354', '4444-356', '4444-357', '4444-358', '4444-359',
                         '4444-361', '4444-408', '4444-412', '4444-415', '4444-423', '4444-601', '4444-606', '4444-607',
                         '4444-608', '4444-613', '4444-615', '4444-617', '4444-618', '4444-619', '4444-620', '4444-621',
                         '4444-622', '4444-623', '4444-624', '4444-625', '4444-627', '4444-628', '4444-629', '4444-630',
                         '4444-631', '4444-632', '4444-634', '4444-635', '4444-636', '4444-637', '4444-638', '4444-642',
                         '4444-643', '4444-644', '4444-645', '4444-646', '4444-648', '4444-649', '4444-650', '4444-652',
                         '4444-653', '4444-654', '4444-655', '4444-656', '4444-657', '4444-658', '4444-659', '4444-660',
                         '4444-661', '4444-662', '4444-663', '4444-665', '4444-666', '4444-667', '4444-669', '4444-670',
                         '4444-671', '4444-672', '4444-673', '4444-674', '4444-675', '4444-678', '4444-679', '4444-680',
                         '4444-681', '4444-682', '4444-684', '4444-686', '4444-691', '4444-695', '4444-697', '4444-709',
                         '4444-710', '4444-713', '4444-715', '4444-716', '4444-802', '4444-803', '4444-804', '4444-816',
                         '4444-817', '4444-818', '4444-819', '4444-820', '4444-823', '4444-825', '4444-826', '4444-827',
                         '4444-828', '4444-829', '4444-830', '4444-834', '4444-836', '4444-837', '4444-838', '4444-851',
                         '4444-855', '4444-856', '4444-857', '4444-859', '4444-860', '4444-861', '4444-917', '4444-918',
                         '4444-920', '4444-921', '4445-013', '4445-014', '4445-016', '4445-031', '4445-032', '4445-037',
                         '4445-041', '4445-043', '4445-044', '4445-045', '4445-047', '4445-048', '4445-050', '4445-051',
                         '4445-052', '4445-101', '4445-307', '4445-310', '4445-336', '4445-340', '4445-350', '4445-365',
                         '4445-366', '4445-387', '4445-389', '4445-396', '4445-397', '4445-404', '4445-506', '4445-601',
                         '4445-605', '4445-607', '4445-609', '4445-610', '4445-611', '4445-612', '4445-613', '4445-615',
                         '4445-621', '4445-622', '4445-623', '4445-625', '4445-627', '4445-701', '4445-702', '4445-703',
                         '4445-801', '4445-803', '4445-804', '4445-906', '4663-205', '4663-304', '4663-308', '4663-312',
                         '4663-317', '4751-202', '4751-235', '4751-236', '4751-237', '4751-241') THEN 'AAA'
         WHEN x.c_it IN ('4444-310', '4513-11', '4513-14', '4663-218', '4663-221', '4663-270', '4663-271', '4663-272',
                         '4663-273', '4663-274', '4663-275', '4663-276', '4663-277', '4663-278') THEN 'AAE'
         WHEN x.c_it IN ('4661-11', '4661-12', '4661-14') THEN 'AAD'
         WHEN x.c_it IN ('4663-101', '4663-102', '4665-11', '4665-23') THEN 'AAB'
         WHEN x.c_it IN ('4663-112', '4663-113', '4663-121', '4663-131', '4663-132', '4663-133') THEN 'AAC'
         WHEN x.c_it IN ('1811-11', '1812-103', '1812-201', '1812-211', '4444-006', '4444-806', '4444-809', '4445-332',
                         '4445-333', '4663-204', '4663-258', '4663-501', '4663-525', '4663-542', '4701-101', '4701-103',
                         '4701-104', '4701-105', '4701-107', '4701-303', '4701-523', '4701-524', '4701-525', '4701-611',
                         '4701-612', '4712-601', '4781-31', '5124-001') THEN 'HORS_SROT'
         WHEN x.c_it LIKE '4221-%' THEN 'HORS_SROT'
         WHEN x.c_it LIKE '4623-%' THEN 'HORS_SROT'
         WHEN x.c_it LIKE '4742-%' THEN 'HORS_SROT'
         WHEN x.c_it LIKE '5841-%' THEN 'HORS_SROT'
         ELSE 'NON_CLASSE' END AS ligne_srot
    FROM ops x
)
SELECT ligne_srot, mois, COUNT(DISTINCT c_it) AS nb_comptes, SUM(montant) AS montant
FROM   flech
WHERE  ligne_srot <> 'NON_CLASSE' OR SUBSTR(c_it, 1, 4) IN ('4411','4412','4443','4444','4445','4513','4661','4663','4665','4751')
GROUP  BY ligne_srot, mois
ORDER  BY mois, ligne_srot;


-- @@F2 = Fléchage SROT des dépenses des correspondants (lignes W à AY)
-- Fonds communs : 4663-278 → AS, 4663-270 à 277 → AT, autres → AU.
-- Attendu janvier 2025 (RD Model, en FCFA) :
--   AJ 7 753 507 878 · AL 0 · AM 126 057 575 · AO 1 348 748 344 · AP 246 382 000
--   AQ 1 565 050 323 · AR 238 895 826 · AS 7 335 204 470 · AT 2 883 705 096
--   AU 63 460 000 · AV 7 124 921 352 · AX 2 581 745 323 · AY 6 920 000 000
--   HORS_SROT 35 735 314 570
WITH ops AS (
    SELECT dope.c_it,
           EXTRACT(MONTH FROM dope.d_cpta) AS mois,
           lreg.m_lig                      AS montant
    FROM   GTR.DOPE dope
    JOIN   GTR.LREG lreg ON lreg.c_pca = dope.c_pca AND lreg.n_op = dope.n_op
                        AND lreg.n_lig_op = dope.n_lig_op AND lreg.d_cpta = dope.d_cpta
    JOIN   GTR.REGL regl ON regl.c_pca = lreg.c_pca AND regl.n_regl = lreg.n_regl
                        AND regl.d_cpta = lreg.d_cpta
    WHERE  dope.c_typ_det IN ('D')
    AND    regl.c_nop IN ('N','B')
    AND    dope.d_cpta >= TO_DATE('01/01/2025','DD/MM/YYYY')
    AND    dope.d_cpta <  TO_DATE('31/01/2025','DD/MM/YYYY') + 1
    AND   (dope.c_it LIKE '1811-%'
            OR dope.c_it LIKE '1812-%'
            OR dope.c_it LIKE '4221-%'
            OR dope.c_it LIKE '4411-%'
            OR dope.c_it LIKE '4412-%'
            OR dope.c_it LIKE '4443-%'
            OR dope.c_it LIKE '4444-%'
            OR dope.c_it LIKE '4445-%'
            OR dope.c_it LIKE '4513-%'
            OR dope.c_it LIKE '4623-%'
            OR dope.c_it LIKE '4661-%'
            OR dope.c_it LIKE '4663-%'
            OR dope.c_it LIKE '4665-%'
            OR dope.c_it LIKE '4701-%'
            OR dope.c_it LIKE '4712-%'
            OR dope.c_it LIKE '4742-%'
            OR dope.c_it LIKE '4751-%'
            OR dope.c_it LIKE '4781-%'
            OR dope.c_it LIKE '5124-%'
            OR dope.c_it LIKE '5841-%')
), flech AS (
    SELECT x.c_it, x.mois, x.montant,
       CASE
         WHEN x.c_it IN ('4411-120', '4411-121', '4411-122', '4411-123', '4411-124', '4411-130', '4411-140', '4411-220',
                         '4411-221', '4411-222', '4411-223', '4411-224', '4411-225', '4411-226', '4411-227', '4411-228',
                         '4411-229', '4411-231', '4411-270', '4411-320', '4411-321', '4411-420', '4411-421', '4411-422',
                         '4411-423', '4411-424', '4411-425', '4411-426', '4411-427', '4411-428', '4411-520', '4411-521',
                         '4411-522', '4411-523', '4411-524', '4411-525', '4411-620', '4411-621', '4411-622', '4411-623',
                         '4411-720', '4411-721', '4411-722', '4411-723', '4411-820', '4411-821', '4411-822', '4411-920',
                         '4411-921', '4411-922', '4411-923', '4411-924', '4412-100', '4412-101', '4412-102', '4412-103',
                         '4412-200', '4412-201', '4412-202', '4412-203', '4412-204', '4412-205', '4412-206', '4412-207',
                         '4412-208', '4412-209', '4412-210', '4412-300', '4412-301', '4412-400', '4412-401', '4412-402',
                         '4412-403', '4412-404', '4412-405', '4412-406', '4412-407', '4412-408', '4412-500', '4412-501',
                         '4412-502', '4412-503', '4412-504', '4412-505', '4412-600', '4412-601', '4412-602', '4412-603',
                         '4412-700', '4412-701', '4412-702', '4412-703', '4412-800', '4412-801', '4412-802', '4412-900',
                         '4412-901', '4412-902', '4412-903', '4412-904') THEN 'AX'
         WHEN x.c_it IN ('4443-001', '4443-003', '4443-004', '4443-005', '4443-006', '4443-007', '4443-008', '4443-009',
                         '4443-010', '4443-011', '4443-013', '4443-014', '4443-015', '4443-016', '4443-018', '4443-101',
                         '4443-201', '4443-202', '4443-203', '4443-204', '4443-301', '4443-302', '4443-304', '4443-305',
                         '4443-307', '4443-309', '4443-310', '4443-311', '4443-313', '4443-314', '4443-316', '4443-321',
                         '4443-323', '4443-333', '4443-334', '4443-335', '4443-336', '4443-337', '4443-338', '4443-339',
                         '4443-340', '4443-341', '4443-343', '4443-344', '4443-401', '4443-402', '4443-404', '4443-405',
                         '4443-406', '4443-407', '4443-408', '4443-501', '4443-503', '4443-601', '4443-602', '4443-603',
                         '4443-604', '4443-606', '4443-607', '4443-608', '4443-609', '4443-612', '4443-613', '4443-615',
                         '4443-616', '4443-617', '4443-618', '4443-620', '4443-622', '4443-623', '4443-624', '4443-625',
                         '4443-626', '4443-628', '4443-629', '4443-632', '4443-633', '4443-634', '4443-636', '4443-637',
                         '4443-638', '4443-640', '4443-641', '4443-645', '4443-646', '4443-647', '4443-649', '4443-652',
                         '4443-653', '4443-654', '4443-655', '4443-657', '4443-660', '4443-662', '4443-701', '4443-702',
                         '4443-703', '4443-704', '4443-706', '4443-707', '4443-801', '4443-802', '4443-803', '4443-804',
                         '4443-805', '4443-807', '4443-808', '4443-809', '4443-810', '4443-811', '4443-812', '4443-813',
                         '4443-815', '4443-816', '4443-817', '4443-819', '4443-820', '4443-821', '4443-822', '4443-902',
                         '4443-903', '4443-905', '4444-002', '4444-003', '4444-306', '4444-509', '4444-535', '4444-702') THEN 'AJ'
         WHEN x.c_it IN ('4444-006', '4663-525', '4663-542') THEN 'AV'
         WHEN x.c_it IN ('4444-011', '4444-013', '4444-015', '4444-016', '4444-017', '4444-101', '4444-303', '4444-333',
                         '4444-336', '4444-339', '4444-344', '4444-354', '4444-356', '4444-357', '4444-358', '4444-359',
                         '4444-361', '4444-408', '4444-412', '4444-415', '4444-423', '4444-601', '4444-606', '4444-607',
                         '4444-608', '4444-613', '4444-615', '4444-617', '4444-618', '4444-619', '4444-620', '4444-621',
                         '4444-622', '4444-623', '4444-624', '4444-625', '4444-627', '4444-628', '4444-629', '4444-630',
                         '4444-631', '4444-632', '4444-634', '4444-635', '4444-636', '4444-637', '4444-638', '4444-642',
                         '4444-643', '4444-644', '4444-645', '4444-646', '4444-648', '4444-649', '4444-650', '4444-652',
                         '4444-653', '4444-654', '4444-655', '4444-656', '4444-657', '4444-658', '4444-659', '4444-660',
                         '4444-661', '4444-662', '4444-663', '4444-665', '4444-666', '4444-667', '4444-669', '4444-670',
                         '4444-671', '4444-672', '4444-673', '4444-674', '4444-675', '4444-678', '4444-679', '4444-680',
                         '4444-681', '4444-682', '4444-684', '4444-686', '4444-691', '4444-695', '4444-697', '4444-709',
                         '4444-710', '4444-713', '4444-715', '4444-716', '4444-802', '4444-803', '4444-804', '4444-816',
                         '4444-817', '4444-818', '4444-819', '4444-820', '4444-823', '4444-825', '4444-826', '4444-827',
                         '4444-828', '4444-829', '4444-830', '4444-834', '4444-836', '4444-837', '4444-838', '4444-851',
                         '4444-855', '4444-856', '4444-857', '4444-859', '4444-860', '4444-861', '4444-917', '4444-918',
                         '4444-920', '4444-921', '4445-013', '4445-014', '4445-016', '4445-031', '4445-032', '4445-037',
                         '4445-041', '4445-043', '4445-044', '4445-045', '4445-047', '4445-048', '4445-050', '4445-051',
                         '4445-052', '4445-101', '4445-307', '4445-310', '4445-336', '4445-340', '4445-350', '4445-365',
                         '4445-366', '4445-387', '4445-389', '4445-396', '4445-397', '4445-404', '4445-506', '4445-601',
                         '4445-605', '4445-607', '4445-609', '4445-610', '4445-611', '4445-612', '4445-613', '4445-615',
                         '4445-621', '4445-622', '4445-623', '4445-625', '4445-627', '4445-702', '4445-703', '4445-801',
                         '4445-803', '4445-804', '4445-906', '4663-205', '4663-304', '4663-308', '4663-312', '4751-202',
                         '4751-235', '4751-236', '4751-237', '4751-241') THEN 'AO'
         WHEN x.c_it IN ('4444-310', '4513-11', '4513-14', '4663-218', '4663-221') THEN 'AU'
         WHEN x.c_it IN ('4445-701') THEN 'AM'
         WHEN x.c_it IN ('4661-11', '4661-12', '4661-14') THEN 'AR'
         WHEN x.c_it IN ('4663-101', '4663-102', '4665-11', '4665-23') THEN 'AP'
         WHEN x.c_it IN ('4663-112', '4663-113', '4663-121', '4663-131', '4663-132', '4663-133') THEN 'AQ'
         WHEN x.c_it IN ('4663-204', '4663-270', '4663-271', '4663-272', '4663-273', '4663-274', '4663-275', '4663-276',
                         '4663-277') THEN 'AT'
         WHEN x.c_it IN ('4663-258', '4663-278') THEN 'AS'
         WHEN x.c_it IN ('4663-317') THEN 'AL'
         WHEN x.c_it IN ('4663-501') THEN 'AY'
         WHEN x.c_it IN ('1811-11', '1812-103', '1812-201', '1812-211', '4444-806', '4444-809', '4445-332', '4445-333',
                         '4701-101', '4701-103', '4701-104', '4701-105', '4701-107', '4701-303', '4701-523', '4701-524',
                         '4701-525', '4701-611', '4701-612', '4712-601', '4781-31', '5124-001') THEN 'HORS_SROT'
         WHEN x.c_it LIKE '4221-%' THEN 'HORS_SROT'
         WHEN x.c_it LIKE '4623-%' THEN 'HORS_SROT'
         WHEN x.c_it LIKE '4742-%' THEN 'HORS_SROT'
         WHEN x.c_it LIKE '5841-%' THEN 'HORS_SROT'
         ELSE 'NON_CLASSE' END AS ligne_srot
    FROM ops x
)
SELECT ligne_srot, mois, COUNT(DISTINCT c_it) AS nb_comptes, SUM(montant) AS montant
FROM   flech
WHERE  ligne_srot <> 'NON_CLASSE' OR SUBSTR(c_it, 1, 4) IN ('4411','4412','4443','4444','4445','4513','4661','4663','4665','4751')
GROUP  BY ligne_srot, mois
ORDER  BY mois, ligne_srot;


-- @@C1 = Comptes mouvementés des racines surveillées, par sens, avec libellé Oracle
-- À comparer au référentiel (02-comptes.csv) : un compte absent est un
-- nouveau correspondant à classer, pas à ajouter d'office.
WITH ops AS (
    SELECT dope.c_it,
           CASE WHEN dope.c_typ_det = 'D' THEN 'D' ELSE 'R' END AS sens,
           lreg.m_lig AS montant
    FROM   GTR.DOPE dope
    JOIN   GTR.LREG lreg ON lreg.c_pca = dope.c_pca AND lreg.n_op = dope.n_op
                        AND lreg.n_lig_op = dope.n_lig_op AND lreg.d_cpta = dope.d_cpta
    JOIN   GTR.REGL regl ON regl.c_pca = lreg.c_pca AND regl.n_regl = lreg.n_regl
                        AND regl.d_cpta = lreg.d_cpta
    WHERE  dope.c_typ_det IN ('X','S','D')
    AND    regl.c_nop IN ('N','B')
    AND    dope.d_cpta >= TO_DATE('01/01/2025','DD/MM/YYYY')
    AND    dope.d_cpta <  TO_DATE('31/01/2025','DD/MM/YYYY') + 1
    AND    SUBSTR(dope.c_it, 1, 4) IN ('4411','4412','4443','4444','4445','4513','4661','4663','4665','4751')
)
SELECT o.sens, o.c_it AS compte,
       (SELECT MAX(v.l_it) FROM GTR.VBAL v WHERE v.c_it = o.c_it) AS libelle,
       COUNT(*) AS nb_lignes, SUM(o.montant) AS montant
FROM   ops o
GROUP  BY o.sens, o.c_it
ORDER  BY o.sens, montant DESC;
