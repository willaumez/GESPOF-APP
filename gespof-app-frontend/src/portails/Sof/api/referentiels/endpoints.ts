/** URL de l'API SOF du domaine « referentiels » (back : Module/ServiceOperationsFinancieres). */
export const ENDPOINTS_REFERENTIELS = {
  RUBRIQUES_RECETTES: "/api/v1/sof/referentiel/rubriques-recettes",
  RUBRIQUES_DEPENSES: "/api/v1/sof/referentiel/rubriques-depenses",
  EXERCICES: "/api/v1/sof/referentiel/exercices",
  PERIODES: "/api/v1/sof/referentiel/periodes",
  CODES_TOFE: "/api/v1/sof/referentiel/codes-tofe",
  REGLES_FLECHAGE: "/api/v1/sof/referentiel/regles-flechage",
  COMPTES_SUIVI: "/api/v1/sof/referentiel/comptes-suivi",
  COMPTES_EXTRACTION: "/api/v1/sof/referentiel/comptes-extraction",
  CODES_BEAC: "/api/v1/sof/referentiel/codes-beac",
  SOCIETES_PETROLIERES: "/api/v1/sof/referentiel/societes-petrolieres",
  RECETTE_PETROLE: "/api/v1/sof/referentiel/recette-petrole",
  /** Référentiel des recettes pétrolières : /{types|comptes|societes|societes-types}, /options. */
  REFERENTIEL_PETROLE: "/api/v1/sof/referentiel/petrole",
  /** Référentiel des recettes douanes : /{types|comptes}, /options. */
  REFERENTIEL_DOUANE: "/api/v1/sof/referentiel/douane",
  /** Référentiel des recettes fiscales : /{groupes|comptes|matrice|natures|modes}, /options, /parametres. */
  REFERENTIEL_FISCAL: "/api/v1/sof/referentiel/fiscal",
  /** Référentiel des remboursements de TVA : /comptes, /options, /parametres. */
  REFERENTIEL_TVA: "/api/v1/sof/referentiel/tva",
  /** Référentiel des correspondants : /{categories|comptes|racines}, /options, /libelle-oracle. */
  REFERENTIEL_CORRESPONDANTS: "/api/v1/sof/referentiel/correspondants",
  /** Référentiel des retenues pension et CNAMGS : /comptes, /options, /parametres, /libelle-oracle. */
  REFERENTIEL_RETENUES: "/api/v1/sof/referentiel/retenues",
  /** Référentiel des appuis, avances et emprunts : /{lignes|bailleurs}, /options. */
  REFERENTIEL_APPUIS_EMPRUNTS: "/api/v1/sof/referentiel/appuis-emprunts",
  /** Référentiel des règlements sur ordonnances : GET, /regles[/{id}], /tester. */
  REFERENTIEL_REGLEMENTS: "/api/v1/sof/referentiel/reglements-ordonnances",
  /** Référentiel des crédits délégués : GET (?annee), /exceptions[/{id}], /lignes/{exercice}. */
  REFERENTIEL_CREDITS_DELEGUES: "/api/v1/sof/referentiel/credits-delegues",
  REFERENTIEL_AVANCES_BUDGET: "/api/v1/sof/referentiel/avances-budget",
  POSTES_COMPTABLES: "/api/v1/sof/referentiel/postes-comptables",
  EXCLUSIONS_RAP: "/api/v1/sof/referentiel/exclusions-rap",
  COMPLETUDE: "/api/v1/sof/referentiel/completude",
  REFERENTIELS_PARAMETRABLES: "/api/v1/sof/referentiels-parametrables",
} as const;
