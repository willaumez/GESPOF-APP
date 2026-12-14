-- Connexion: Oracle (lecture seule) — Service des Opérations Financières
--
-- Recettes douanières (modèle automatisé). Trois requêtes, dans cet ordre :
--   (1) comptes Hors RUSID  (2) comptes RUSID  (3) contrôle des comptes non référencés.
-- Aucun compte, préfixe ni valeur métier ici : les listes viennent du référentiel
-- « Recettes douanes » (types de comptes et comptes) et sont générées par le PHP
-- (une variable par compte : oci8 ne bind pas un tableau IN).
--CREATE INDEX GTR.IDX_DOPE_CIT_DCPTA
--ON GTR.DOPE (c_it, d_cpta);
-- =====================================================================
-- 1. Comptes Hors RUSID (nature « Hors RUSID » du type)
--    Tables: GTR.DOPE, GTR.LREG, GTR.REGL, GTR.OPER, GTR.GUIC, GTR.CAIS, GTR.CONT
--
--    CTE dope_f : filtre DOPE (compte + période) avant les jointures coûteuses.
--
--    Données d'entrée :
--      :date_deb              — date de début (borne inclusive)
--      :date_fin              — date de fin (borne inclusive)
--      {{comptes_list}}       — comptes actifs des types Hors RUSID
--      {{comptes_numeraire}}  — ceux sans le drapeau « opérations bancaires seulement »
--                               (NULL si aucun : seules les disponibilités B passent)
--
--    Disponibilité : B (bancaire) pour tous ; N (numéraire) seulement pour les comptes
--    sans le drapeau « opérations bancaires seulement ».
-- =====================================================================
WITH param AS (
    SELECT TO_DATE(:date_deb, 'DD/MM/YYYY') AS date_deb,
           TO_DATE(:date_fin, 'DD/MM/YYYY') AS date_fin
    FROM dual
),
dope_f AS (
    SELECT dope.c_pca,
           dope.n_op,
           dope.n_lig_op,
           dope.d_cpta,
           dope.c_ope,
           dope.c_it,
           dope.c_nat,
           dope.c_ref1,
           dope.c_ref2,
           dope.m_oper
    FROM   GTR.DOPE dope
    CROSS JOIN param p
    WHERE  dope.c_typ_det IN ('X', 'S')
    AND    dope.c_it IN ({{comptes_list}})
    AND    dope.d_cpta >= p.date_deb
    AND    dope.d_cpta <  p.date_fin + 1
)
SELECT regl.c_pca,
       oper.n_op,
       guic.c_ptra                            AS c_guic,
       oper.n_mattir,
       cont.l_nom                             AS l_tiers,
       regl.l_pv                              AS l_np,
       dope.n_lig_op,
       dope.c_ope,
       dope.c_it,
       dope.c_nat,
       dope.c_ref1,
       dope.c_ref2,
       dope.m_oper,
       regl.n_regl,
       lreg.n_lig                             AS n_lig_r,
       lreg.m_lig                             AS m_regl,
       regl.c_nop,
       regl.c_modreg                          AS c_mdr,
       regl.n_cheq,
       regl.d_cpta,
       cais.c_ptra                            AS c_cais
FROM   dope_f dope
JOIN   GTR.LREG lreg ON lreg.c_pca     = dope.c_pca
                    AND lreg.n_op      = dope.n_op
                    AND lreg.n_lig_op  = dope.n_lig_op
                    AND lreg.d_cpta    = dope.d_cpta
JOIN   GTR.REGL regl ON regl.c_pca     = lreg.c_pca
                    AND regl.n_regl    = lreg.n_regl
                    AND regl.d_cpta    = lreg.d_cpta
JOIN   GTR.OPER oper ON oper.c_pca     = regl.c_pca
                    AND oper.n_op      = regl.n_op
                    AND oper.d_cpta    = regl.d_cpta
JOIN   GTR.GUIC guic ON guic.c_pca     = oper.c_pca
                    AND guic.n_sess    = oper.n_sess
                    AND guic.d_cpta    = oper.d_cpta
JOIN   GTR.CAIS cais ON cais.c_pca     = regl.c_pca
                    AND cais.n_sess    = regl.n_sess
                    AND cais.d_cpta    = regl.d_cpta
LEFT JOIN GTR.CONT cont ON cont.n_mattir = oper.n_mattir
WHERE  regl.c_nop IN ('N', 'B')
AND    (regl.c_nop = 'B' OR dope.c_it IN ({{comptes_numeraire}}))
ORDER  BY dope.c_it, regl.c_pca, dope.d_cpta, regl.n_regl, lreg.n_lig;


-- =====================================================================
-- 2. Comptes RUSID (nature « RUSID » du type)
--    Tables: GTR.V_FMI, GTR.PCAG, GTR.VBAL
--
--    Données d'entrée :
--      :date_deb        — date de début (borne inclusive, comme la requête 1)
--      :date_fin        — date de fin (borne inclusive, comme la requête 1)
--      {{comptes_list}} — comptes actifs des types RUSID
--
--    Montants en FCFA (la conversion en millions se fait à l'affichage).
--    C_TYP_REGL vaut 'R' (recettes) ou 'D' (dépenses) : seules les recettes sont lues.
-- =====================================================================

SELECT to_number(to_char(v.d_cpta, 'MM'))                             AS mm,
       to_number(to_char(v.d_cpta, 'YYYY'))                           AS aaaa,
       decode(to_char(v.d_cpta, 'MM'),
              '01', 'Janvier', '02', 'Février', '03', 'Mars', '04', 'Avril',
              '05', 'Mai', '06', 'Juin', '07', 'Juillet', '08', 'Août',
              '09', 'Septembre', '10', 'Octobre', '11', 'Novembre', '12', 'Décembre',
              to_char(v.d_cpta, 'MM'))                                 AS mois,
       lpad(v.c_pc, 3, '0')                                           AS c_pca,
       v.c_pc                                                         AS c_pc,
       decode(substr(p.l_pca, 1, 4),
              'TP. ', replace(p.l_pca, 'TP. ', ''),
              'T.P.', replace(p.l_pca, 'T.P.', ''),
              'R.P.', replace(p.l_pca, 'R.P.', ''),
              'RP. ', replace(p.l_pca, 'RP. ', ''),
              p.l_pca)                                                AS libelle,
       v.c_it,
       c.l_it || c.l_it_l                                             AS l_compte,
       sum(v.m_regl)                                                  AS m_oper,
       count(*)                                                       AS nb_lignes,
       decode(v.c_typ_regl, 'D', 'DEPENSES', 'RECETTES')              AS operation
FROM   GTR.V_FMI v,
       GTR.PCAG  p,
       GTR.VBAL  c
WHERE  v.c_pc = p.c_pca
AND    v.c_it = c.c_it
AND    v.c_typ_regl = 'R'
AND    v.d_cpta >= TO_DATE(:date_deb, 'DD/MM/YYYY')
AND    v.d_cpta <  TO_DATE(:date_fin, 'DD/MM/YYYY') + 1
AND    v.c_it IN ({{comptes_list}})
GROUP BY to_char(v.d_cpta, 'YYYY'), to_char(v.d_cpta, 'MM'), v.c_pc, p.l_pca, c.l_it || c.l_it_l, v.c_typ_regl, v.c_it
ORDER BY to_number(to_char(v.d_cpta, 'YYYY')), to_number(to_char(v.d_cpta, 'MM')), v.c_it, v.c_pc, p.l_pca;


-- =====================================================================
-- 3. Contrôle : comptes douaniers non référencés
--    Table: GTR.DOPE
--
--    Comptes qui commencent par le préfixe de contrôle d'un type, ont des opérations sur la
--    période et ne sont pas dans le référentiel : signalés, jamais comptés.
--
--    Données d'entrée :
--      :date_deb, :date_fin — comme la requête 1
--      {{prefixes}}         — une condition « dope.c_it LIKE préfixe% » par type, reliées par OR
--      {{comptes_list}}     — tous les comptes du référentiel (actifs ou non)
-- =====================================================================
SELECT dope.c_it,
       count(*)          AS nb_lignes,
       sum(dope.m_oper)  AS m_oper
FROM   GTR.DOPE dope
WHERE  dope.c_typ_det IN ('X', 'S')
AND    ({{prefixes}})
AND    dope.c_it NOT IN ({{comptes_list}})
AND    dope.d_cpta >= TO_DATE(:date_deb, 'DD/MM/YYYY')
AND    dope.d_cpta <  TO_DATE(:date_fin, 'DD/MM/YYYY') + 1
GROUP BY dope.c_it
ORDER BY dope.c_it;
