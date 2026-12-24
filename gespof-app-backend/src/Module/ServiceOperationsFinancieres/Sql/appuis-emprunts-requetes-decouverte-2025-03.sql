-- =====================================================================
-- APPUIS, AVANCES ET EMPRUNTS (lignes SROT 83 à 89) · requêtes de découverte
-- Période de test : mars 2025 (le mois le plus chargé). Oracle IG (GTR),
-- lecture seule, Navicat. Aucune variable bind ni esperluette.
--
-- SITUATION : aucune requête n'existe et la SROT n'en a pas besoin pour
-- fonctionner. Les montants viennent d'états envoyés par les services :
--   BTA et OTA (émissions)   : Service Monnaie et Crédit (SMC), état récapitulatif
--                              → grille « Récap BTA OTA » (import G-TITRES)
--   Facilités de trésorerie  : Service Contrôle des Risques (SCR)
--                              → grille « Principal facilités » (import G-FACILITES)
--   Emprunts, DTS, appuis    : Trésorerie de la Dette Publique et Service Prévision
--                              → saisie dans « Imputations Dépenses » (lignes 65 à 75)
-- Ces requêtes cherchent seulement si Oracle porte aussi ces encaissements,
-- pour un CONTRÔLE « état du service ↔ Oracle » (pas pour remplacer l'état).
--
-- Références mars 2025 (classeur Dépenses Manuelles, en FCFA) :
--   BTA émissions (nominal)          77 167 000 000   intérêts précomptés  2 679 496 920
--   OTA émissions                 1 038 216 530 000   intérêts courus         40 280 857
--                                                     prime d'émission     2 405 224 000
--   Facilités tirages               315 000 000 000   = BICIG 70 000 000 000 + BGFIBANK 245 000 000 000
-- Références janvier 2025 :
--   BTA 21 356 000 000 (précomptés 507 091 433)
--   OTA 24 444 320 000 (courus 1 307 297 839, prime 2 427 622 500)
--   Facilités BGFIBANK 40 107 365 872
-- =====================================================================


-- @@D1 = Comptes IG dont le libellé évoque titres, emprunts, facilités, DTS ou appuis
-- But : liste de comptes candidats. Les noter avec leur libellé.
SELECT DISTINCT v.c_it AS compte, v.l_it AS libelle
FROM   GTR.VBAL v
WHERE  UPPER(v.l_it) LIKE '%BTA%'
OR     UPPER(v.l_it) LIKE '% OTA%'
OR     UPPER(v.l_it) LIKE 'OTA%'
OR     UPPER(v.l_it) LIKE '%BON%TRESOR%'
OR     UPPER(v.l_it) LIKE '%OBLIGAT%'
OR     UPPER(v.l_it) LIKE '%FACILIT%'
OR     UPPER(v.l_it) LIKE '%EMPRUNT%'
OR     UPPER(v.l_it) LIKE '%DTS%'
OR     UPPER(v.l_it) LIKE '%BEAC%'
OR     UPPER(v.l_it) LIKE '%APPUI%'
OR     UPPER(v.l_it) LIKE '%TIRAGE%'
OR     UPPER(v.l_it) LIKE '%TITRE%PUBLIC%'
OR     UPPER(v.l_it) LIKE '%DECOUVERT%'
ORDER  BY v.c_it;


-- @@D2 = Recherche par montant exact, sur tout 2025
-- But : trouver le compte qu'Oracle mouvemente pour une émission ou un tirage connu.
-- Les BTA sont précomptés : l'encaissement peut valoir nominal moins intérêts.
-- Les OTA peuvent être encaissés nominal moins prime, ou plus intérêts courus.
-- Une ligne trouvée ici donne le compte (c_it), le type de détail et la disponibilité.
SELECT lreg.m_lig        AS montant,
       dope.c_it         AS compte,
       dope.c_typ_det    AS type_detail,
       regl.c_nop        AS disponibilite,
       dope.d_cpta       AS date_cpta,
       dope.c_pca        AS poste,
       dope.n_op         AS n_op,
       regl.n_regl       AS n_regl,
       regl.l_pv         AS libelle
FROM   GTR.LREG lreg
JOIN   GTR.DOPE dope ON dope.c_pca = lreg.c_pca AND dope.n_op = lreg.n_op
                    AND dope.n_lig_op = lreg.n_lig_op AND dope.d_cpta = lreg.d_cpta
JOIN   GTR.REGL regl ON regl.c_pca = lreg.c_pca AND regl.n_regl = lreg.n_regl
                    AND regl.d_cpta = lreg.d_cpta
WHERE  lreg.d_cpta >= TO_DATE('01/01/2025','DD/MM/YYYY')
AND    lreg.d_cpta <  TO_DATE('31/12/2025','DD/MM/YYYY') + 1
AND    lreg.m_lig IN (
         -- BTA janvier, nominal, nominal moins précomptés
         21356000000, 20848908567,
         -- BTA mars, nominal, nominal moins précomptés
         77167000000, 74487503080,
         -- OTA janvier, nominal, plus courus, moins prime
         24444320000, 25751617839, 22016697500,
         -- OTA mars, nominal, plus courus, moins prime
         1038216530000, 1038256810857, 1035811306000,
         -- Facilités, BGFIBANK janvier, BICIG mars, BGFIBANK mars, total mars
         40107365872, 70000000000, 245000000000, 315000000000,
         -- Emprunts intérieurs octobre
         40000000000)
ORDER  BY lreg.m_lig, dope.d_cpta;


-- @@Q1 = Mouvements mensuels 2025 des comptes candidats de D1 (avec règlements)
-- Par compte, mois, type de détail (X/S recette, D dépense) et disponibilité.
-- Comparer aux références de l'en-tête et aux lignes 83 à 89 du RD Model.
SELECT dope.c_it                        AS compte,
       EXTRACT(MONTH FROM dope.d_cpta)  AS mois,
       dope.c_typ_det                   AS type_detail,
       regl.c_nop                       AS disponibilite,
       COUNT(*)                         AS nb_lignes,
       SUM(lreg.m_lig)                  AS montant
FROM   GTR.DOPE dope
JOIN   GTR.LREG lreg ON lreg.c_pca = dope.c_pca AND lreg.n_op = dope.n_op
                    AND lreg.n_lig_op = dope.n_lig_op AND lreg.d_cpta = dope.d_cpta
JOIN   GTR.REGL regl ON regl.c_pca = lreg.c_pca AND regl.n_regl = lreg.n_regl
                    AND regl.d_cpta = lreg.d_cpta
WHERE  dope.d_cpta >= TO_DATE('01/01/2025','DD/MM/YYYY')
AND    dope.d_cpta <  TO_DATE('30/11/2025','DD/MM/YYYY') + 1
AND    dope.c_it IN (
         SELECT v.c_it FROM GTR.VBAL v
         WHERE  UPPER(v.l_it) LIKE '%BTA%' OR UPPER(v.l_it) LIKE '% OTA%'
         OR     UPPER(v.l_it) LIKE 'OTA%' OR UPPER(v.l_it) LIKE '%BON%TRESOR%'
         OR     UPPER(v.l_it) LIKE '%OBLIGAT%' OR UPPER(v.l_it) LIKE '%FACILIT%'
         OR     UPPER(v.l_it) LIKE '%EMPRUNT%' OR UPPER(v.l_it) LIKE '%DTS%'
         OR     UPPER(v.l_it) LIKE '%BEAC%' OR UPPER(v.l_it) LIKE '%APPUI%'
         OR     UPPER(v.l_it) LIKE '%TIRAGE%')
GROUP  BY dope.c_it, EXTRACT(MONTH FROM dope.d_cpta), dope.c_typ_det, regl.c_nop
ORDER  BY dope.c_it, 2, dope.c_typ_det, regl.c_nop;


-- @@Q2 = Mêmes comptes, mars 2025, SANS jointure aux règlements
-- Si des lignes existent ici et pas dans Q1, ce sont des écritures d'ordre
-- (pas d'encaissement en numéraire ou banque) : le contrôle Oracle devra
-- alors lire une autre table (voir le form de consultation de compte).
SELECT dope.c_it        AS compte,
       dope.c_typ_det   AS type_detail,
       dope.c_ope       AS code_operation,
       COUNT(*)         AS nb_lignes
FROM   GTR.DOPE dope
WHERE  dope.d_cpta >= TO_DATE('01/03/2025','DD/MM/YYYY')
AND    dope.d_cpta <  TO_DATE('31/03/2025','DD/MM/YYYY') + 1
AND    dope.c_it IN (
         SELECT v.c_it FROM GTR.VBAL v
         WHERE  UPPER(v.l_it) LIKE '%BTA%' OR UPPER(v.l_it) LIKE '% OTA%'
         OR     UPPER(v.l_it) LIKE 'OTA%' OR UPPER(v.l_it) LIKE '%BON%TRESOR%'
         OR     UPPER(v.l_it) LIKE '%OBLIGAT%' OR UPPER(v.l_it) LIKE '%FACILIT%'
         OR     UPPER(v.l_it) LIKE '%EMPRUNT%' OR UPPER(v.l_it) LIKE '%DTS%'
         OR     UPPER(v.l_it) LIKE '%BEAC%' OR UPPER(v.l_it) LIKE '%APPUI%'
         OR     UPPER(v.l_it) LIKE '%TIRAGE%')
GROUP  BY dope.c_it, dope.c_typ_det, dope.c_ope
ORDER  BY dope.c_it, dope.c_typ_det, dope.c_ope;


-- @@Q3 = Détail des lignes de mars 2025 dont le montant dépasse 10 milliards
-- sur les comptes candidats (ce que montrerait le clic du contrôle Oracle)
SELECT dope.c_pca, dope.d_cpta, dope.n_op, dope.n_lig_op, dope.c_typ_det, dope.c_ope,
       dope.c_it, dope.c_nat, dope.c_ref1, dope.c_ref2,
       lreg.n_regl, lreg.m_lig AS montant, regl.c_nop, regl.l_pv AS libelle
FROM   GTR.DOPE dope
JOIN   GTR.LREG lreg ON lreg.c_pca = dope.c_pca AND lreg.n_op = dope.n_op
                    AND lreg.n_lig_op = dope.n_lig_op AND lreg.d_cpta = dope.d_cpta
JOIN   GTR.REGL regl ON regl.c_pca = lreg.c_pca AND regl.n_regl = lreg.n_regl
                    AND regl.d_cpta = lreg.d_cpta
WHERE  dope.d_cpta >= TO_DATE('01/03/2025','DD/MM/YYYY')
AND    dope.d_cpta <  TO_DATE('31/03/2025','DD/MM/YYYY') + 1
AND    lreg.m_lig >= 10000000000
AND    dope.c_it IN (
         SELECT v.c_it FROM GTR.VBAL v
         WHERE  UPPER(v.l_it) LIKE '%BTA%' OR UPPER(v.l_it) LIKE '% OTA%'
         OR     UPPER(v.l_it) LIKE 'OTA%' OR UPPER(v.l_it) LIKE '%BON%TRESOR%'
         OR     UPPER(v.l_it) LIKE '%OBLIGAT%' OR UPPER(v.l_it) LIKE '%FACILIT%'
         OR     UPPER(v.l_it) LIKE '%EMPRUNT%' OR UPPER(v.l_it) LIKE '%TIRAGE%')
ORDER  BY lreg.m_lig DESC;


-- @@C1 = Comptes de dette 4701-3*, 4701-6*, 4701-7* et 4701-1* mouvementés en 2025
-- Contexte : remboursements et intérêts (dépenses), pour voir si un compte
-- jumeau porte les émissions (recettes).
SELECT x.c_it                                                    AS compte,
       (SELECT MAX(v.l_it) FROM GTR.VBAL v WHERE v.c_it = x.c_it) AS libelle,
       x.c_typ_det                                                AS type_detail,
       MIN(x.d_cpta) AS premiere, MAX(x.d_cpta) AS derniere, COUNT(*) AS nb_lignes
FROM   GTR.DOPE x
WHERE  x.d_cpta >= TO_DATE('01/01/2025','DD/MM/YYYY')
AND   (x.c_it LIKE '4701-1%' OR x.c_it LIKE '4701-3%'
       OR x.c_it LIKE '4701-6%' OR x.c_it LIKE '4701-7%')
GROUP  BY x.c_it, x.c_typ_det
ORDER  BY x.c_it, x.c_typ_det;
