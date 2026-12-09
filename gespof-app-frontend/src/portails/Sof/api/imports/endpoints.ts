/** URL de l'API SOF du domaine « imports » (back : Module/ServiceOperationsFinancieres). */
export const ENDPOINTS_IMPORTS = {
  LOTS_IMPORT: "/api/v1/sof/imports/lots",
  IMPORTS_FORMATS: "/api/v1/sof/imports",
  EXTRACTIONS: "/api/v1/sof/extractions",
  DEPOT_EXCEL: "/api/v1/sof/depot-excel",
  IG_OPERATIONS_PETROLE: "/api/v1/sof/imports/ig/petrole/operations",
  IG_OPERATIONS_DOUANES: "/api/v1/sof/imports/ig/douanes",
  DC_REGLEMENTS_ORDONNANCES: "/api/v1/sof/imports/dc/reglements",
  DC_REGLEMENTS_TVA: "/api/v1/sof/imports/dc/reglements-tva",
  DC_RAP_TVA: "/api/v1/sof/imports/dc/rap-tva",
  IG_CREDITS_DELEGUES: "/api/v1/sof/imports/ig/credits-delegues",
  IG_AVANCES_BUDGET: "/api/v1/sof/imports/ig/avances",
  IG_REGLEMENTS_TVA: "/api/v1/sof/imports/ig/reglements-tva",
} as const;
