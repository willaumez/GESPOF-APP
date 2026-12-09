/**
 * Pages SOF à données Oracle enregistrées (useDonneesOracle + GET /pages/{code}/donnees) :
 * route du menu → code de page du catalogue back (SofPageOracleCatalogue).
 * Sert au préchargement des données au survol du menu (usePrechargementDonneesSof).
 */
export const PAGES_ORACLE_PAR_CHEMIN: Readonly<Record<string, string>> = {
  "/sof/depenses/reglements": "depenses.ordonnances",
  "/sof/depenses/credits-delegues": "depenses.credits-delegues",
  "/sof/depenses/avances": "depenses.avances",
  "/sof/depenses/correspondants": "depenses.correspondants",
  "/sof/depenses/manuelles/personnel": "depenses.personnel-rcdd",
  "/sof/execution/depenses": "execution.depenses",
  "/sof/execution/rap": "execution.rap",
  "/sof/recettes/petrolieres/consolidation": "recettes.petrole.consolidation",
  "/sof/recettes/petrolieres/societes": "recettes.petrole.detail",
  "/sof/recettes/petrolieres/rapprochement": "recettes.petrole.drphp",
  "/sof/recettes/petrolieres/beac": "recettes.petrole.beac",
  "/sof/recettes/petrolieres/transferts": "recettes.petrole.1812",
  "/sof/recettes/fiscales/appariement": "recettes.fiscales.appariement",
  "/sof/recettes/douanieres/mois": "recettes.douanes.rapprochement",
  "/sof/recettes/douanieres/annuelle": "recettes.douanes.annuelle",
  "/sof/recettes/tva/rap": "recettes.tva.rap",
  "/sof/recettes/tva/rapprochement": "recettes.tva.rapprochement",
  "/sof/recettes/tva/remboursements": "recettes.tva.remboursements",
  "/sof/srot/depots": "cut.mvm",
};
