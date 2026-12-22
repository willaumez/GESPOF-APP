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
 * Recettes pétrolières › Traitement du mois : une exécution par période (plage de la barre du
 * haut), de l'extraction Oracle au report SROT. Types, appels d'API, clés et hooks TanStack.
 */
const BASE = ENDPOINTS_RECETTES.TRAITEMENT_PETROLE;

export type StatutOperationPetrole =
  | "RETENUE"
  | "A_QUALIFIER"
  | "QUALIFIEE"
  | "ECARTEE_NON_PETROLIERE"
  | "ECARTEE_NON_QUALIFIEE"
  | "ECARTEE_DOUBLON"
  | "ECARTEE_MOTIF"
  | "HORS_COUPLE";

export interface ExecutionPetrole {
  id: number;
  debut: string;
  fin: string;
  statut: "OUVERTE" | "CLOTUREE";
  statut_libelle: string;
  extrait_le: string | null;
  extrait_par: string | null;
  cloture_le: string | null;
  cloture_par: string | null;
  paiements_op_beac: number;
}

export interface TotalStatutPetrole {
  statut: StatutOperationPetrole;
  libelle: string;
  nombre: number;
  montant: string;
}

export interface ConservationPetrole {
  extrait: string;
  retenu: string;
  ecarte: string;
  hors_couple: string;
  a_qualifier: string;
  ecart: string;
  equilibre: boolean;
}

export interface AlertePetrole {
  genre: "hors_couple" | "a_qualifier" | "societe_non_prevue" | "ecart_beac" | "srot_sans_periode";
  titre: string;
  detail: string;
  compte?: string;
  nature?: string | null;
  nombre?: number;
  montant?: string;
  type?: string;
  societe?: string;
}

export interface PaiementOpBeac {
  cle: string;
  date: string | null;
  n_regl: string | null;
  matricule: string | null;
  tiers: string | null;
  montant: string;
  motif: string;
  type: string | null;
  type_libelle: string | null;
  libelle: string;
  /** Déjà retenu comme preuve d'un transfert qualifié. */
  pris?: boolean;
}

export interface ControleOpBeac {
  types: Array<{ type: string; libelle: string; op_beac: string; gespof: string; ecart: string }>;
  non_rapproches: PaiementOpBeac[];
  total_op_beac: string;
  total_gespof: string;
  ecart: string;
}

export interface OptionPetrole {
  valeur: string;
  libelle: string;
}

export interface SynthesePetrole {
  periode: { debut: string; fin: string };
  execution: ExecutionPetrole | null;
  statuts: TotalStatutPetrole[];
  conservation: ConservationPetrole;
  alertes: AlertePetrole[];
  controle_beac: ControleOpBeac;
  types_qualification: Array<OptionPetrole & { ligne_srot: string }>;
  message: string | null;
  extraction?: {
    operations: number;
    paiements_op_beac: number;
    creees: number;
    mises_a_jour: number;
    retirees: number;
  };
}

export interface OperationPetrole {
  id: number;
  date: string | null;
  n_regl: string | null;
  compte: string;
  nature: string | null;
  couple: string;
  matricule: string | null;
  societe: string | null;
  tiers: string | null;
  montant: string;
  mode: string | null;
  type: string | null;
  type_libelle: string | null;
  statut: StatutOperationPetrole;
  statut_libelle: string;
  motif: string | null;
  proposition: {
    score: number | null;
    type: string | null;
    type_libelle: string | null;
    paiement: PaiementOpBeac | null;
  } | null;
  preuve: { genre: "OP_BEAC" | "BGFI"; libelle: string; reference: string; detail: string | null } | null;
  decision: "VALIDEE" | "ECARTEE" | null;
  decide_par: string | null;
  decide_le: string | null;
  exceptionnelle: boolean;
  doublon_annule: boolean;
  doublon_de: {
    id: number;
    couple: string;
    n_regl: string | null;
    date: string | null;
    montant: string;
    type_libelle: string | null;
  } | null;
}

export interface FiltresOperationsPetrole {
  vue?: "transferts" | "doublons";
  statut?: string;
  type?: string;
  societe?: string;
  compte?: string;
  nature?: string;
  recherche?: string;
  page: number;
  par_page: number;
}

export interface PageOperationsPetrole {
  execution: ExecutionPetrole | null;
  lignes: OperationPetrole[];
  total: number;
  page: number;
  par_page: number;
  pages: number;
  options: {
    statuts: OptionPetrole[];
    types: OptionPetrole[];
    types_qualification: Array<OptionPetrole & { ligne_srot: string }>;
    comptes: string[];
    societes?: OptionPetrole[];
    paiements?: PaiementOpBeac[];
  };
}

export interface LigneRdModel {
  genre: "societe" | "non_prevue" | "exceptionnelle";
  code: string;
  libelle: string;
  matricule?: string;
  societes?: Array<{ matricule: string; nom: string; total: string }>;
  montants: string[];
  total: string;
}

export interface BlocRdModel {
  type: string;
  /** Clé de bloc RD Model (compteNnature, ex. 4781-11N04). */
  cle_bloc: string;
  libelle: string;
  ligne_srot: string;
  ligne_srot_libelle: string | null;
  lignes: LigneRdModel[];
  montants: string[];
  total: string;
}

export interface RdModelPetrole {
  annee: number;
  mois: string[];
  blocs: BlocRdModel[];
  pied: { total_net: { libelle: string; montants: string[]; total: string } };
  srot: Array<{ ligne: string; libelle: string | null; types: string[]; montants: string[]; total: string }>;
  alertes: AlertePetrole[];
  signalements: string[];
  executions: ExecutionPetrole[];
}

export type DecisionPetrole =
  | { action: "valider"; ids: number[]; type?: string; preuve?: { genre: "OP_BEAC" | "BGFI"; reference: string } }
  | { action: "valider_100" }
  | { action: "ecarter"; ids: number[]; motif: string }
  | { action: "ecarter_groupe"; compte: string; nature: string | null; motif: string }
  | { action: "annuler" | "annuler_doublon" | "retablir_doublon"; ids: number[] }
  | { action: "exceptionnelle"; ids: number[]; valeur: boolean };

// ------------------------------------------------------------------ appels

export function lireSynthesePetrole(
  contexte: ContexteRequetesSof,
  options: OptionsLecture = {},
): Promise<SynthesePetrole> {
  return requeteApi(BASE, { ...options, contexteSof: enTetesSof(contexte) });
}

export function lireOperationsPetrole(
  contexte: ContexteRequetesSof,
  filtres: FiltresOperationsPetrole,
  options: OptionsLecture = {},
): Promise<PageOperationsPetrole> {
  const q = new URLSearchParams();
  for (const [cle, valeur] of Object.entries(filtres)) {
    if (valeur !== undefined && valeur !== null && valeur !== "") q.set(cle, String(valeur));
  }
  return requeteApi(`${BASE}/operations?${q.toString()}`, {
    ...options,
    contexteSof: enTetesSof(contexte),
  });
}

export function lireRdModelPetrole(
  contexte: ContexteRequetesSof,
  options: OptionsLecture = {},
): Promise<RdModelPetrole> {
  return requeteApi(`${BASE}/rd-model`, { ...options, contexteSof: enTetesSof(contexte) });
}

/** Extraire / Relancer : Oracle IG et OP BEAC (plusieurs minutes), en traitement différé. */
export function extrairePetrole(
  contexte: ContexteRequetesSof,
  surProgression?: (t: TraitementDiffere) => void,
): Promise<SynthesePetrole> {
  return requeteApiDifferee(`${BASE}/extraire`, { method: "POST", surProgression, contexteSof: enTetesSof(contexte) });
}

export function cloturerPetrole(contexte: ContexteRequetesSof): Promise<SynthesePetrole> {
  return requeteApi(`${BASE}/cloturer`, { method: "POST", contexteSof: enTetesSof(contexte) });
}

export function deciderPetrole(
  contexte: ContexteRequetesSof,
  decision: DecisionPetrole,
): Promise<{ nombre: number; message: string }> {
  return requeteApi(`${BASE}/decisions`, {
    method: "POST",
    body: JSON.stringify(decision),
    contexteSof: enTetesSof(contexte),
  });
}

// ------------------------------------------------------------------ TanStack

/** Clés : `['sof', 'recettes', 'traitement-petrole', contexte, ressource, …]`. */
export const clesTraitementPetrole = {
  racine: [...CLE_RACINE_SOF, "recettes", "traitement-petrole"] as const,
  synthese: (contexte: ContexteRequetesSof) =>
    [...CLE_RACINE_SOF, "recettes", "traitement-petrole", contexte, "synthese"] as const,
  operations: (contexte: ContexteRequetesSof, filtres: FiltresOperationsPetrole) =>
    [...CLE_RACINE_SOF, "recettes", "traitement-petrole", contexte, "operations", filtres] as const,
  rdModel: (contexte: ContexteRequetesSof) =>
    [...CLE_RACINE_SOF, "recettes", "traitement-petrole", contexte, "rd-model"] as const,
};

const plagePrete = (contexte: ContexteRequetesSof) => Boolean(contexte.debut && contexte.fin);

export function optionsSynthesePetrole(contexte: ContexteRequetesSof) {
  return queryOptions({
    queryKey: clesTraitementPetrole.synthese(contexte),
    queryFn: ({ signal }) => lireSynthesePetrole(contexte, { signal }),
    enabled: plagePrete(contexte),
  });
}

export function optionsOperationsPetrole(
  contexte: ContexteRequetesSof,
  filtres: FiltresOperationsPetrole,
) {
  return queryOptions({
    queryKey: clesTraitementPetrole.operations(contexte, filtres),
    queryFn: ({ signal }) => lireOperationsPetrole(contexte, filtres, { signal }),
    enabled: plagePrete(contexte),
    placeholderData: keepPreviousData,
  });
}

export function optionsRdModelPetrole(contexte: ContexteRequetesSof) {
  return queryOptions({
    queryKey: clesTraitementPetrole.rdModel(contexte),
    queryFn: ({ signal }) => lireRdModelPetrole(contexte, { signal }),
    enabled: plagePrete(contexte),
  });
}

function useInvaliderTraitementPetrole() {
  const queryClient = useQueryClient();
  return () => queryClient.invalidateQueries({ queryKey: clesTraitementPetrole.racine });
}

export function useExtrairePetroleMutation(contexte: ContexteRequetesSof, surProgression?: (t: TraitementDiffere) => void) {
  const invalider = useInvaliderTraitementPetrole();
  return useMutation({
    mutationFn: () => extrairePetrole(contexte, surProgression),
    onSuccess: () => invalider(),
  });
}

export function useCloturerPetroleMutation(contexte: ContexteRequetesSof) {
  const invalider = useInvaliderTraitementPetrole();
  return useMutation({
    mutationFn: () => cloturerPetrole(contexte),
    onSuccess: () => invalider(),
  });
}

export function useDeciderPetroleMutation(contexte: ContexteRequetesSof) {
  const invalider = useInvaliderTraitementPetrole();
  return useMutation({
    mutationFn: (decision: DecisionPetrole) => deciderPetrole(contexte, decision),
    onSuccess: () => invalider(),
  });
}
