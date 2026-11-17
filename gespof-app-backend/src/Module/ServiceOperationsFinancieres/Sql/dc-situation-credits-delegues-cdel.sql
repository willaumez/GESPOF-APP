-- A VERIFIER PAR WILLIAMS
-- Connexion: Oracle (lecture seule) — Service des Opérations Financières
--
-- F6 · Situation des crédits délégués (équivalent export CDEL).
-- Source métier : DC › Suivi Règlements › Situation des crédits délégués
-- Fichier de référence : Procédures SOF\brute\RAP\CDEL.xlsx
-- Manuel : SOF p. 7
--
-- ⚠ STUB VOLONTAIRE — schéma Oracle CDEL non documenté.
-- Ne pas inventer de tables. Voie actuelle : dépôt Excel (source lot dc-cdel)
-- ou proxy IG 4742- (ig-cdel, M_REGL ≠ RESTE_A_PAYER) côté ExecutionRapService.
--
-- Colonnes attendues (alias exacts, 11) :
--   PC, N_AD, MINISTERE, MISSION, PROGRAMME, ACTION, TITRE, BOP, UO,
--   MONTANT, RESTE_A_PAYER
--
-- Données d'entrée :
--   :exercice — année d'exercice (ex. 2026)
--   :pc       — poste comptable ; NULL ou '*' = tous les postes
--
-- Contrôle import : reste à payer ≤ 0 exclu (SPEC §10.1 — RAP > 0).
-- Montants en FCFA.

SELECT
    CAST(NULL AS VARCHAR2(16))  AS PC,
    CAST(NULL AS VARCHAR2(64))  AS N_AD,
    CAST(NULL AS VARCHAR2(255)) AS MINISTERE,
    CAST(NULL AS VARCHAR2(255)) AS MISSION,
    CAST(NULL AS VARCHAR2(255)) AS PROGRAMME,
    CAST(NULL AS VARCHAR2(255)) AS ACTION,
    CAST(NULL AS VARCHAR2(16))  AS TITRE,
    CAST(NULL AS VARCHAR2(32))  AS BOP,
    CAST(NULL AS VARCHAR2(32))  AS UO,
    CAST(NULL AS NUMBER(20,2))  AS MONTANT,
    CAST(NULL AS NUMBER(20,2))  AS RESTE_A_PAYER
FROM DUAL
WHERE 1 = 0
  AND :exercice IS NOT NULL
;
