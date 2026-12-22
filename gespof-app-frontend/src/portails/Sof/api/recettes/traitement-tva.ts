import { keepPreviousData, queryOptions, useMutation, useQueryClient } from "@tanstack/react-query";
import { requeteApi, type OptionsLecture } from "@/shared/lib/api";
import { CLE_RACINE_SOF, enTetesSof, type ContexteRequetesSof } from "@/portails/Sof/api/commun/contexte-requetes";
import { requeteApiDifferee, type TraitementDiffere } from "@/portails/Sof/lib/requete-differee";
import { ENDPOINTS_RECETTES } from "./endpoints";

/**
 * Remboursements de TVA : une exécution par exercice, du 1er janvier à la date de situation. Types,
 * appels d'API, clés et hooks TanStack.
 */
const TRAITEMENT = `${ENDPOINTS_RECETTES.RECETTES_TVA}/traitement`;

export type StatutMandatTva = "RETENU" | "NON_RETROUVE" | "ECARTE";

export interface ExecutionTva {
  id: number;
  annee: number;
  date_situation: string;
  /** Dernier mois clôturé ; 0 : aucun. */
  mois_cloture: number;
  extrait_le: string | null;
  extrait_par: string | null;
  calcule_le: string | null;
  cloture_le: string | null;
  cloture_par: string | null;
}

export interface AlerteTva {
  genre: string;
  titre: string;
  detail: string;
  /** Empêche la clôture. */
  bloquante: boolean;
  /** Rien à corriger. */
  information: boolean;
  nombre: number;
  montant: string;
}

export interface SyntheseTva {
  periode: { debut: string; fin: string };
  execution: ExecutionTva | null;
  statuts: Array<{ statut: StatutMandatTva; libelle: string; nombre: number; montant: string }>;
  conservation: { total_dc: string; reparti: string; ecart: string; equilibre: boolean };
  retenu_ig: string;
  reglements_sans_mandat: { nombre: number; montant: string };
  a_recalculer: boolean;
  alertes: AlerteTva[];
  message: string | null;
  extraction?: { date_situation: string; mandats: number; reglements: number; restes_a_payer: number };
}

export interface ReglementTva {
  id: number;
  d_cpta: string;
  n_regl: string;
  poste: string;
  matricule: string | null;
  tiers: string | null;
  nature: string | null;
  montant: string;
}

export interface MandatTva {
  id: number;
  dat_regl: string;
  n_emis: string;
  n_regl: string;
  d_emis: string | null;
  compte: string;
  poste: string | null;
  mode_reglement: string | null;
  mode_libelle: string | null;
  matricule: string | null;
  beneficiaire: string | null;
  montant: string;
  montant_net: string;
  num_bv: string | null;
  objet: string | null;
  statut: StatutMandatTva;
  statut_libelle: string;
  exercice: "COURANT" | "ANTERIEUR" | null;
  exercice_libelle: string | null;
  ligne_srot: string | null;
  mois: number | null;
  petrole: boolean;
  matricule_different: boolean;
  montant_multiple: boolean;
  motif_non_retrouve: string | null;
  motif_non_retrouve_libelle: string | null;
  reglement: ReglementTva | null;
  decision: "ECARTER" | "APPARIER" | "DESAPPARIER" | null;
  motif: string | null;
  decide_par: string | null;
  decide_le: string | null;
  /** Règlements IG libres de même montant. */
  candidats: ReglementTva[];
}

export interface OptionTva {
  valeur: string;
  libelle: string;
}

interface PageListe {
  execution: ExecutionTva | null;
  montant: string;
  total: number;
  page: number;
  par_page: number;
  pages: number;
}

export interface PageMandatsTva extends PageListe {
  lignes: MandatTva[];
  options: { statuts: OptionTva[]; exercices: OptionTva[]; alertes: OptionTva[] };
}

export interface PageReglementsTva extends PageListe {
  lignes: ReglementTva[];
}

export interface ResteAPayerTva {
  ref: string;
  genre: string;
  genre_libelle: string;
  n_emis: string;
  n_regl: string | null;
  d_emis: string;
  d_regl: string | null;
  poste: string | null;
  matricule: string | null;
  beneficiaire: string | null;
  montant: string;
  petrole: boolean;
  objet: string | null;
  blocage: string | null;
}

export interface TotauxRestesTva {
  nombre: number;
  petrole: string;
  hors_petrole: string;
  total: string;
}

export interface PageRestesTva extends PageListe {
  lignes: ResteAPayerTva[];
  /** Par mois d'émission dans l'exercice, par année avant. */
  par_emission: Array<{ emission: string; libelle: string } & TotauxRestesTva>;
  totaux: TotauxRestesTva;
}

export interface LigneSrotTva {
  code: string;
  libelle: string;
  exercice: "COURANT" | "ANTERIEUR";
  petrole: string[];
  hors_petrole: string[];
  total: string[];
  cumul: string;
}

export interface EtatSrotTva {
  annee: number;
  mois: string[];
  execution: ExecutionTva | null;
  lignes: LigneSrotTva[];
  total: { montants: string[]; cumul: string };
  tva_nette: {
    libelle: string;
    composantes: Array<{ code: string; libelle: string; signe: 1 | -1; montants: string[]; cumul: string }>;
    montants: string[];
    cumul: string;
    /** Mois avec des remboursements mais sans TVA brute : la chaîne fiscale n'est pas faite. */
    mois_sans_brute: number[];
  } | null;
  message: string | null;
}

export interface MoisEtCumul {
  mois: string;
  cumul: string;
}

export interface NatureTofeTva {
  libelle: string;
  restes_a_payer: string;
  reglements_courants: MoisEtCumul;
  reglements_arrieres: MoisEtCumul;
  liquidations: MoisEtCumul;
  /** Hors pétrole seulement. */
  recettes_a_repartir: MoisEtCumul | null;
}

export interface ConversionTva {
  annee: number;
  mois: number;
  devise: string;
  taux_usd_xaf: string | null;
  rmp_assala_usd: string;
  /** false : montant par défaut, pas encore saisi pour ce mois. */
  rmp_assala_saisie: boolean;
  rmp_assala_xaf: string | null;
}

export interface SyntheseTofeTva {
  annee: number;
  mois: number;
  mois_libelle: string;
  execution: ExecutionTva | null;
  ligne_a_repartir: string;
  natures: { petrole: NatureTofeTva; hors_petrole: NatureTofeTva };
  conversion: ConversionTva;
  message: string | null;
}

export type DecisionTva =
  | { action: "ecarter"; ids: number[]; motif: string }
  | { action: "apparier"; ids: number[]; reglement_id: number }
  | { action: "desapparier" | "annuler"; ids: number[] }
  | { action: "recalculer" };

/** Filtres d'une liste ; les valeurs vides ne sont pas envoyées. */
export type FiltresTva = Partial<
  Record<"statut" | "exercice" | "petrole" | "alerte" | "ligne_srot" | "recherche" | "tri" | "ordre" | "emission", string>
> & { mois?: number; page?: number; par_page?: number };

// ------------------------------------------------------------------ appels

function chaine(filtres: FiltresTva): string {
  const q = new URLSearchParams();
  for (const [cle, valeur] of Object.entries(filtres)) {
    if (valeur !== undefined && valeur !== "") q.set(cle, String(valeur));
  }
  return q.toString();
}

const lire = <T>(url: string, contexte: ContexteRequetesSof, options: OptionsLecture = {}): Promise<T> =>
  requeteApi(url, { ...options, contexteSof: enTetesSof(contexte) });

const ecrire = <T>(url: string, contexte: ContexteRequetesSof, corps?: object): Promise<T> =>
  requeteApi(url, { method: "POST", contexteSof: enTetesSof(contexte), ...(corps ? { body: JSON.stringify(corps) } : {}) });

export const listerMandatsTva = (contexte: ContexteRequetesSof, filtres: FiltresTva, signal?: AbortSignal): Promise<PageMandatsTva> =>
  lire(`${TRAITEMENT}/mandats?${chaine(filtres)}`, contexte, { signal });

// ------------------------------------------------------------------ TanStack

const RACINE = [...CLE_RACINE_SOF, "recettes", "tva"] as const;

/** Clés : `['sof', 'recettes', 'tva', contexte, ressource, …]`. */
export const clesTva = {
  racine: RACINE,
  de: (c: ContexteRequetesSof, ressource: string, filtres?: FiltresTva) => [...RACINE, c, ressource, ...(filtres ? [filtres] : [])] as const,
};

const plagePrete = (c: ContexteRequetesSof) => Boolean(c.debut && c.fin);

export const optionsSyntheseTva = (contexte: ContexteRequetesSof) =>
  queryOptions({
    queryKey: clesTva.de(contexte, "synthese"),
    queryFn: ({ signal }) => lire<SyntheseTva>(TRAITEMENT, contexte, { signal }),
    enabled: plagePrete(contexte),
  });

export const optionsMandatsTva = (contexte: ContexteRequetesSof, filtres: FiltresTva) =>
  queryOptions({
    queryKey: clesTva.de(contexte, "mandats", filtres),
    queryFn: ({ signal }) => listerMandatsTva(contexte, filtres, signal),
    enabled: plagePrete(contexte),
    placeholderData: keepPreviousData,
  });

export const optionsReglementsTva = (contexte: ContexteRequetesSof, filtres: FiltresTva) =>
  queryOptions({
    queryKey: clesTva.de(contexte, "reglements-sans-mandat", filtres),
    queryFn: ({ signal }) => lire<PageReglementsTva>(`${TRAITEMENT}/reglements-sans-mandat?${chaine(filtres)}`, contexte, { signal }),
    enabled: plagePrete(contexte),
    placeholderData: keepPreviousData,
  });

export const optionsRestesTva = (contexte: ContexteRequetesSof, filtres: FiltresTva) =>
  queryOptions({
    queryKey: clesTva.de(contexte, "restes-a-payer", filtres),
    queryFn: ({ signal }) => lire<PageRestesTva>(`${TRAITEMENT}/restes-a-payer?${chaine(filtres)}`, contexte, { signal }),
    enabled: plagePrete(contexte),
    placeholderData: keepPreviousData,
  });

export const optionsEtatSrotTva = (contexte: ContexteRequetesSof) =>
  queryOptions({
    queryKey: clesTva.de(contexte, "etat-srot"),
    queryFn: ({ signal }) => lire<EtatSrotTva>(`${TRAITEMENT}/etat-srot`, contexte, { signal }),
    enabled: plagePrete(contexte),
  });

export const optionsTofeTva = (contexte: ContexteRequetesSof) =>
  queryOptions({
    queryKey: clesTva.de(contexte, "tofe"),
    queryFn: ({ signal }) => lire<SyntheseTofeTva>(`${TRAITEMENT}/tofe`, contexte, { signal }),
    enabled: plagePrete(contexte),
  });

/** Mutation qui rafraîchit ensuite toutes les pages TVA. */
function useMutationTva<V, R>(mutationFn: (variables: V) => Promise<R>) {
  const queryClient = useQueryClient();
  return useMutation({ mutationFn, onSuccess: () => queryClient.invalidateQueries({ queryKey: RACINE }) });
}

/** Extraire / Relancer : Oracle, calcul et report SROT, en traitement différé. */
export const useExtraireTva = (contexte: ContexteRequetesSof, surProgression?: (t: TraitementDiffere) => void) =>
  useMutationTva<void, SyntheseTva>(() => requeteApiDifferee(`${TRAITEMENT}/extraire`, { method: "POST", surProgression, contexteSof: enTetesSof(contexte) }));

export const useCloturerTva = (contexte: ContexteRequetesSof) =>
  useMutationTva<void, SyntheseTva>(() => ecrire(`${TRAITEMENT}/cloturer`, contexte));

export const useDeciderTva = (contexte: ContexteRequetesSof) =>
  useMutationTva<DecisionTva, { nombre: number; message: string }>((decision) => ecrire(`${TRAITEMENT}/decisions`, contexte, decision));

/** Taux moyen USD/XAF du mois. */
export const useEnregistrerTauxTva = () =>
  useMutationTva<{ annee: number; mois: number; taux: string }, unknown>(({ annee, mois, taux }) =>
    requeteApi(`${ENDPOINTS_RECETTES.RECETTES_TVA}/taux-change`, {
      method: "PUT",
      body: JSON.stringify({ exercice_annee: annee, taux: [{ mois, devise: "USD", taux }] }),
    }),
  );

/** Montant USD de la RMP Assala, pour le mois de la période SROT. */
export const useEnregistrerRmpTva = () =>
  useMutationTva<{ periode_id: number; rmp_assala_usd: string }, ConversionTva>((corps) =>
    requeteApi(`${ENDPOINTS_RECETTES.RECETTES_TVA}/rmp-assala`, { method: "PUT", body: JSON.stringify(corps) }),
  );
