/** URL de l'API SOF du domaine « depenses » (back : Module/ServiceOperationsFinancieres). */
export const ENDPOINTS_DEPENSES = {
  DEPENSES_AUTOMATISEES: "/api/v1/sof/depenses/automatisees",
  DEPENSES_MANUELLES: "/api/v1/sof/depenses/manuelles",
  DEPENSES: "/api/v1/sof/depenses",
  /** Règlements sur ordonnances : /traitement, /traitement/lignes, /traitement/srot, /traitement/controles… */
  DEPENSES_REGLEMENTS: "/api/v1/sof/depenses/reglements",
  /** Crédits délégués : /traitement, /traitement/lignes, /traitement/srot, /traitement/controles… */
  DEPENSES_CREDITS_DELEGUES: "/api/v1/sof/depenses/credits-delegues",
  /** Avances au budget : /traitement, /traitement/lignes, /traitement/srot, /traitement/controles… */
  DEPENSES_AVANCES: "/api/v1/sof/depenses/avances",
} as const;
