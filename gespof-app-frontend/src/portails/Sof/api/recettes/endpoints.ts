/** URL de l'API SOF du domaine « recettes » (back : Module/ServiceOperationsFinancieres). */
export const ENDPOINTS_RECETTES = {
  RECAP_BEAC: "/api/v1/sof/imports/ig/petrole/recap-beac",
  SERVICE_CORRESPONDANTS: "/api/v1/sof/imports/services/correspondants",
  RECETTES_CORRESPONDANTS: "/api/v1/sof/recettes/correspondants",
  /** Retenues pension et CNAMGS (410, 420) : /traitement. */
  RECETTES_RETENUES: "/api/v1/sof/recettes/retenues",
  RECETTES_TVA: "/api/v1/sof/recettes/tva",
  RECETTES_FISCALES: "/api/v1/sof/recettes/fiscales",
  /** Montant DRHP des recettes à répartir, douze mois d’un exercice. */
  DGI_DRHP: "/api/v1/sof/recettes/dgi/drhp",
  RECETTES_APPUIS_EMPRUNTS: "/api/v1/sof/recettes/appuis-emprunts",
  RECETTES_DOUANIERES: "/api/v1/sof/recettes-douanieres",
  RECETTES_PETROLIERES: "/api/v1/sof/recettes-petrolieres",
  RECETTES_PETROLIERES_PAGES: "/api/v1/sof/recettes/petrolieres",
  TRAITEMENT_PETROLE: "/api/v1/sof/recettes/petrolieres/traitement",
  RECETTES_DOUANIERES_PAGES: "/api/v1/sof/recettes/douanieres",
  TRAITEMENT_DOUANE: "/api/v1/sof/recettes/douanieres/traitement",
} as const;
