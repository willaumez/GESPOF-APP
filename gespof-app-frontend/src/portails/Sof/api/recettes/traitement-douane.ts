import {
  keepPreviousData,
  queryOptions,
  useMutation,
  useQueryClient,
} from "@tanstack/react-query";
import { requeteApi, type OptionsLecture } from "@/shared/lib/api";
import {
  CLE_RACINE_SOF,
  enTetesSof,
  type ContexteRequetesSof,
} from "@/portails/Sof/api/commun/contexte-requetes";
import { requeteApiDifferee, type TraitementDiffere } from "@/portails/Sof/lib/requete-differee";
import { ENDPOINTS_RECETTES } from "./endpoints";

/**
 * Recettes douanières › Traitement du mois : une exécution par période (plage de la barre du
 * haut), de l'extraction Oracle (Hors RUSID et RUSID) au report SROT. Types, appels d'API,
 * clés et hooks TanStack.
 */
const BASE = ENDPOINTS_RECETTES.TRAITEMENT_DOUANE;

export type NatureDouane = "HORS_RUSID" | "RUSID";
export type StatutOperationDouane = "RETENUE" | "ECARTEE";

export interface ExecutionDouane {
  id: number;
  debut: string;
  fin: string;
  statut: "OUVERTE" | "CLOTUREE";
  statut_libelle: string;
  extrait_le: string | null;
  extrait_par: string | null;
  cloture_le: string | null;
  cloture_par: string | null;
  comptes_non_references: number;
}

export interface AlerteDouane {
  genre: string;
  titre: string;
  detail?: string;
  compte?: string;
  type?: string;
  nombre?: number;
  montant?: string;
}

export interface TotalTypeDouane {
  type: string;
  libelle: string;
  nature: NatureDouane;
  nature_libelle: string;
  nombre: number;
  montant: string;
}

export interface SyntheseDouane {
  periode: { debut: string; fin: string };
  execution: ExecutionDouane | null;
  statuts: Array<{ statut: StatutOperationDouane; libelle: string; nombre: number; montant: string }>;
  conservation: { extrait: string; retenu: string; ecarte: string; ecart: string; equilibre: boolean };
  par_type: TotalTypeDouane[];
  par_nature: Array<{ nature: NatureDouane; libelle: string; nombre: number; montant: string }>;
  total: { nombre: number; montant: string };
  alertes: AlerteDouane[];
  message: string | null;
  extraction?: Record<string, number>;
}

export interface OperationDouane {
  id: number;
  nature: NatureDouane;
  nature_libelle: string;
  compte: string;
  compte_libelle: string | null;
  type: string | null;
  type_libelle: string | null;
  d_cpta: string;
  date_encaissement: string | null;
  /** Mois où la ligne est comptée (date d'encaissement retenue, sinon comptable). */
  mois: string | null;
  hors_periode: boolean;
  poste: string | null;
  n_regl: string | null;
  n_op: string | null;
  c_nat: string | null;
  matricule: string | null;
  /** Tiers (Hors RUSID) ou libellé du poste comptable (RUSID). */
  libelle: string | null;
  disponibilite: string | null;
  disponibilite_libelle: string | null;
  nb_lignes: number;
  montant: string;
  statut: StatutOperationDouane;
  statut_libelle: string;
  motif: string | null;
  decide_par: string | null;
  decide_le: string | null;
}

export interface OptionDouane {
  valeur: string;
  libelle: string;
}

export interface FiltresOperationsDouane {
  nature?: NatureDouane;
  compte?: string;
  type?: string;
  disponibilite?: string;
  statut?: string;
  corrigees?: boolean;
  recherche?: string;
  page?: number;
  par_page?: number;
  /** Agrégation SQL par compte (onglet Opérations) — ne renvoie pas les lignes détail. */
  resume_comptes?: boolean;
}

export interface ResumeCompteDouaneApi {
  compte: string;
  libelle: string;
  type: string;
  type_libelle: string;
  nombre: number;
  montant: string;
}

export interface PageOperationsDouane {
  execution: ExecutionDouane | null;
  lignes: OperationDouane[];
  /** Présent si `resume_comptes=true` (agrégation SQL, sans lignes détail). */
  comptes?: ResumeCompteDouaneApi[];
  total: number;
  montant: string;
  page: number;
  par_page: number;
  pages: number;
  options: {
    natures: OptionDouane[];
    types: OptionDouane[];
    comptes: OptionDouane[];
    statuts: OptionDouane[];
    disponibilites: OptionDouane[];
  };
}

export interface LigneRdModelDouane {
  compte: string;
  libelle: string;
  actif: boolean;
  montants: string[];
  total: string;
}

export interface BlocRdModelDouane {
  type: string | null;
  libelle: string;
  libelle_total: string;
  nature: NatureDouane | null;
  nature_libelle: string | null;
  ligne_srot: string | null;
  ligne_srot_libelle: string | null;
  actif: boolean;
  lignes: LigneRdModelDouane[];
  montants: string[];
  total: string;
}

export interface RdModelDouane {
  annee: number;
  mois: string[];
  blocs: BlocRdModelDouane[];
  total_douane: { libelle: string; montants: string[]; total: string };
  srot: Array<{ ligne: string; libelle: string | null; types: string[]; montants: string[]; total: string }>;
  alertes: AlerteDouane[];
  executions: ExecutionDouane[];
  /** Mois (1–12) couverts par une extraction. */
  mois_extraits: number[];
}

export type DecisionDouane =
  | { action: "corriger_date"; ids: number[]; date_encaissement: string; motif: string }
  | { action: "ecarter"; ids: number[]; motif: string }
  | { action: "annuler"; ids: number[] };

// ------------------------------------------------------------------ appels

export function lireSyntheseDouane(
  contexte: ContexteRequetesSof,
  options: OptionsLecture = {},
): Promise<SyntheseDouane> {
  return requeteApi(BASE, { ...options, contexteSof: enTetesSof(contexte) });
}

export function lireOperationsDouane(
  contexte: ContexteRequetesSof,
  filtres: FiltresOperationsDouane,
  options: OptionsLecture = {},
): Promise<PageOperationsDouane> {
  const q = new URLSearchParams();
  for (const [cle, valeur] of Object.entries(filtres)) {
    if (valeur !== undefined && valeur !== null && valeur !== "" && valeur !== false) q.set(cle, String(valeur));
  }
  return requeteApi(`${BASE}/operations?${q.toString()}`, {
    ...options,
    contexteSof: enTetesSof(contexte),
  });
}

export function lireRdModelDouane(
  contexte: ContexteRequetesSof,
  options: OptionsLecture = {},
): Promise<RdModelDouane> {
  return requeteApi(`${BASE}/rd-model`, { ...options, contexteSof: enTetesSof(contexte) });
}

/** Extraire / Relancer : Oracle Hors RUSID, RUSID et contrôle, en traitement différé. */
export function extraireDouane(
  contexte: ContexteRequetesSof,
  surProgression?: (t: TraitementDiffere) => void,
): Promise<SyntheseDouane> {
  return requeteApiDifferee(`${BASE}/extraire`, { method: "POST", surProgression, contexteSof: enTetesSof(contexte) });
}

export function cloturerDouane(contexte: ContexteRequetesSof): Promise<SyntheseDouane> {
  return requeteApi(`${BASE}/cloturer`, { method: "POST", contexteSof: enTetesSof(contexte) });
}

export function deciderDouane(
  contexte: ContexteRequetesSof,
  decision: DecisionDouane,
): Promise<{ nombre: number; message: string }> {
  return requeteApi(`${BASE}/decisions`, {
    method: "POST",
    body: JSON.stringify(decision),
    contexteSof: enTetesSof(contexte),
  });
}

// ------------------------------------------------------------------ TanStack

/** Clés : `['sof', 'recettes', 'traitement-douane', contexte, ressource, …]`. */
export const clesTraitementDouane = {
  racine: [...CLE_RACINE_SOF, "recettes", "traitement-douane"] as const,
  synthese: (contexte: ContexteRequetesSof) =>
    [...CLE_RACINE_SOF, "recettes", "traitement-douane", contexte, "synthese"] as const,
  operations: (contexte: ContexteRequetesSof, filtres: FiltresOperationsDouane) =>
    [...CLE_RACINE_SOF, "recettes", "traitement-douane", contexte, "operations", filtres] as const,
  rdModel: (contexte: ContexteRequetesSof) =>
    [...CLE_RACINE_SOF, "recettes", "traitement-douane", contexte, "rd-model"] as const,
};

const plagePrete = (contexte: ContexteRequetesSof) => Boolean(contexte.debut && contexte.fin);

export function optionsSyntheseDouane(contexte: ContexteRequetesSof) {
  return queryOptions({
    queryKey: clesTraitementDouane.synthese(contexte),
    queryFn: ({ signal }) => lireSyntheseDouane(contexte, { signal }),
    enabled: plagePrete(contexte),
  });
}

export function optionsOperationsDouane(contexte: ContexteRequetesSof, filtres: FiltresOperationsDouane) {
  return queryOptions({
    queryKey: clesTraitementDouane.operations(contexte, filtres),
    queryFn: ({ signal }) => lireOperationsDouane(contexte, filtres, { signal }),
    enabled: plagePrete(contexte),
    placeholderData: keepPreviousData,
  });
}

export function optionsRdModelDouane(contexte: ContexteRequetesSof) {
  return queryOptions({
    queryKey: clesTraitementDouane.rdModel(contexte),
    queryFn: ({ signal }) => lireRdModelDouane(contexte, { signal }),
    enabled: plagePrete(contexte),
  });
}

function useInvaliderTraitementDouane() {
  const queryClient = useQueryClient();
  return () => queryClient.invalidateQueries({ queryKey: clesTraitementDouane.racine });
}

export function useExtraireDouaneMutation(contexte: ContexteRequetesSof, surProgression?: (t: TraitementDiffere) => void) {
  const invalider = useInvaliderTraitementDouane();
  return useMutation({
    mutationFn: () => extraireDouane(contexte, surProgression),
    onSuccess: () => invalider(),
  });
}

export function useCloturerDouaneMutation(contexte: ContexteRequetesSof) {
  const invalider = useInvaliderTraitementDouane();
  return useMutation({
    mutationFn: () => cloturerDouane(contexte),
    onSuccess: () => invalider(),
  });
}

export function useDeciderDouaneMutation(contexte: ContexteRequetesSof) {
  const invalider = useInvaliderTraitementDouane();
  return useMutation({
    mutationFn: (decision: DecisionDouane) => deciderDouane(contexte, decision),
    onSuccess: () => invalider(),
  });
}
