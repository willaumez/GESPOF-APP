/** URL de l'API SOF du domaine « commun » (back : Module/ServiceOperationsFinancieres). */
export const ENDPOINTS_COMMUN = {
  ORACLE_LIVE: "/api/v1/sof/oracle-live",
  PAGES: "/api/v1/sof/pages",
  PERIODE_EN_COURS: "/api/v1/sof/periode-en-cours",
  PERIODES_ACTIONS: "/api/v1/sof/periodes",
  /** Environnement « dev » du serveur seulement. */
  DEV_CHARGEMENTS: "/api/v1/dev/sof/chargements",
} as const;
