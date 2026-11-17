-- A VERIFIER PAR WILLIAMS
-- Connexion: Oracle (lecture seule) — Service des Opérations Financières
--
-- F14 · RAP sur ordonnances en mode BOP (équivalent export XRAV).
-- Source métier : DC › Suivi Règlements › Statistiques Règlements
--                 › Export EXCEL des RAP sur Ordos en Mode BOP
-- Fichier de référence : Procédures SOF\brute\RAP\RAP mode BOP.xlsx
-- Manuel : SOF p. 5-6 (écran p. 6 = RAP, pas règlements)
--
-- ⚠ STUB VOLONTAIRE — schéma Oracle des écrans DC (XRAV) non documenté.
-- Ne pas inventer de tables GTR.* : laisser WHERE 1 = 0 jusqu'à la
-- requête officielle. Voie actuelle : dépôt Excel (source lot dc-rap-bop)
-- ou RAP antérieurs (proxy) côté ExecutionRapService.
--
-- Colonnes attendues (alias exacts, 10) :
--   ORDONNANCE, D_EMIS, ECHEANCE, EX, C_CATEG, TIT, NAT, MDR, M_BRUT, RAP
--
-- Données d'entrée :
--   :d_debut  — émission début (souvent 01/01/2014, chaîne DD/MM/YYYY)
--   :d_fin    — date de situation (chaîne DD/MM/YYYY)
--
-- Contrôle import : catégorie hors TPG, AGC, ENT signalée.
-- Montants en FCFA. Les RAP négatifs doivent être conservés (E-08).

SELECT
    CAST(NULL AS VARCHAR2(32))  AS ORDONNANCE,
    CAST(NULL AS DATE)          AS D_EMIS,
    CAST(NULL AS DATE)          AS ECHEANCE,
    CAST(NULL AS VARCHAR2(8))   AS EX,
    CAST(NULL AS VARCHAR2(16))  AS C_CATEG,
    CAST(NULL AS VARCHAR2(16))  AS TIT,
    CAST(NULL AS VARCHAR2(16))  AS NAT,
    CAST(NULL AS VARCHAR2(16))  AS MDR,
    CAST(NULL AS NUMBER(20,2))  AS M_BRUT,
    CAST(NULL AS NUMBER(20,2))  AS RAP
FROM DUAL
WHERE 1 = 0
  AND TO_DATE(:d_debut, 'DD/MM/YYYY') IS NOT NULL
  AND TO_DATE(:d_fin, 'DD/MM/YYYY') IS NOT NULL
;
