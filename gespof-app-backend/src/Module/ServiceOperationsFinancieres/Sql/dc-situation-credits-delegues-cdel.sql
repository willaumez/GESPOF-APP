-- A VERIFIER PAR WILLIAMS
-- Connexion : Oracle (lecture seule) — Service des Opérations Financières
--
-- F6 · Situation des crédits délégués (preset dc-cdel)
-- Écran source : CDEL.fmb (application DC / MENG)
--   Suivi Règlements › Situation des crédits délégués
-- Fichier de référence : Procédures SOF\brute\RAP\CDEL.xlsx (manuel SOF p. 7)
--
-- L'écran ne contient pas de requête : son bloc V_CDEL lit la vue de base de
-- données V_CDEL avec la clause construite dans le bouton Exécuter, et le bouton
-- « Export EXCEL » exporte
--   SELECT * FROM V_CDEL WHERE <même clause> ORDER BY C_PCB, N_AD.
-- Clause de l'écran :
--   AAGEST = exercice
--   + selon la liste « Poste comptable » :
--       '0000' Tous les postes        → aucun filtre
--       '0001' PC intérieur du pays   → C_PCB BETWEEN 2000 AND 2999
--       '0002' Paieries étranger      → C_PCB BETWEEN 3000 AND 3999
--       sinon                         → C_PCB = poste choisi
-- Le manuel SOF demande l'exercice courant et « Tous les postes ».
--
-- Colonnes du bloc V_CDEL (celles affichées à l'écran) :
--   AAGEST, C_PCB, L_PCB, N_AD, C_MIN, C_MIS, L_MIS, C_PROG, C_ACT, C_TITR,
--   C_BOP, C_UO, L_UO, M_DEL (montant), RAP (reste à payer).
-- L'export Excel prend SELECT * : il peut contenir d'autres colonnes de la vue.
--
-- Points à vérifier :
--   1. Schéma de la vue (DMC supposé) et sa définition :
--        SELECT owner, text FROM all_views WHERE view_name IN ('V_CDEL', 'V_CDEL_DET');
--      Merci de me renvoyer ce texte : c'est la vraie logique du reste à payer.
--   2. Alias : ceux de GESPOF (PC, N_AD, …, MONTANT, RESTE_A_PAYER) sont ajoutés
--      à côté des colonnes d'origine.
--
-- Données d'entrée :
--   :exercice — année d'exercice (ex. 2026)
--   :pc       — poste comptable ; NULL, '*' ou '0000' = tous les postes ;
--               '0001' = PC intérieur ; '0002' = paieries étranger
-- Montants en FCFA. Contrôle import : RESTE_A_PAYER ≤ 0 exclu (RAP > 0).

SELECT v.aagest                                                  AS aagest,
       v.c_pcb                                                   AS pc,
       v.l_pcb                                                   AS lib_pc,
       v.n_ad                                                    AS n_ad,
       v.c_min                                                   AS ministere,
       v.c_mis                                                   AS mission,
       v.l_mis                                                   AS lib_mission,
       v.c_prog                                                  AS programme,
       v.c_act                                                   AS action,
       v.c_titr                                                  AS titre,
       v.c_bop                                                   AS bop,
       v.c_uo                                                    AS uo,
       v.l_uo                                                    AS lib_uo,
       v.m_del                                                   AS montant,
       v.rap                                                     AS reste_a_payer
FROM   DMC.V_CDEL v
WHERE  v.aagest = TO_NUMBER(:exercice)
AND    (   :pc IS NULL
        OR :pc IN ('*', '0000')
        OR (:pc = '0001' AND v.c_pcb BETWEEN 2000 AND 2999)
        OR (:pc = '0002' AND v.c_pcb BETWEEN 3000 AND 3999)
        OR (:pc NOT IN ('*', '0000', '0001', '0002') AND v.c_pcb = TO_NUMBER(:pc)))
ORDER  BY v.c_pcb, v.n_ad;
