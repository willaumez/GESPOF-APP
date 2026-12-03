# Écarts C1–C17 — Exécution des dépenses / Résumé (prompt 02/12/2026)

| # | Constat | Statut |
|---|---|---|
| C1 | Deux chemins agreg/détail ; agreg défaut | **Corrigé** — détail défaut (`SOF_EXEC_AGREG=0`) |
| C2 | Cache sans empreinte LF/RAP/manuels | **Corrigé** — empreinte dans la clé |
| C3 | Manuels heuristiques PERSONNEL/DETTE | **Corrigé** — IMPUTATIONS l3/l42/l48 mensuels |
| C4 | Hors ordo / % avec manuels | **Corrigé** — manuels exclus hors + dénominateur |
| C5 | Blocs via `codesAutresCourant` | **Corrigé** — avances/CDEL/AGC/ajustements + trésorerie catalogue |
| C6 | `DIFF_SROT` jamais évalué | **Corrigé** — branché `totaux_controles` SROT |
| C7 | Libellés en dur / ordre / colonne Clé | **Corrigé** — `ExecutionDepensesCatalogue` ; Total en tête |
| C8 | Missions incomplètes | Partiel — union + formules ; libellés LF à peaufiner |
| C9 | Contrôles NAT_VIDE ligne à ligne ; HORS_LF sans montant | **Corrigé** — regroupés |
| C10 | FE note technique ; hors ordo sous-titre | Partiel — note API retirée ; FE bandeau/production en cours |
| C11 | RAP = dernier import sans 31/12/N-1 | **Corrigé** — production brut prioritaire |
| C12 | Export 5 feuilles | **Corrigé** — 10 feuilles métier |
| C13 | Pas de production figée | **Corrigé** — entité + Messenger (A10) |
| C14 | BOM UTF-8 sur SQL détail | **Corrigé** (XLOP/XRGV détail) |
| C15 | `equilibre` LFR÷12 | **Corrigé** — plan sinon exécution |
| C16 | Résumé stub | En cours — page + PDF Dompdf |
| C17 | Analyses tirages / autres-recettes = zéros | **Corrigé** — mensualisee + codes SROT |

Décisions §7 : variante résumé libre (défaut macro) ; prévision sans plan = exécution ; N-1 archive SROT sinon vide + contrôle.
