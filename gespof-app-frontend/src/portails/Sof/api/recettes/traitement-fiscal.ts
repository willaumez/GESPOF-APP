import { keepPreviousData, queryOptions, useMutation, useQueryClient } from "@tanstack/react-query";
import { requeteApi, type OptionsLecture } from "@/shared/lib/api";
import { CLE_RACINE_SOF, enTetesSof, type ContexteRequetesSof } from "@/portails/Sof/api/commun/contexte-requetes";
import { requeteApiDifferee, type TraitementDiffere } from "@/portails/Sof/lib/requete-differee";
import { ENDPOINTS_RECETTES } from "./endpoints";

/**
 * Recettes fiscales : traitement du mois (une exécution par période, de l'extraction Oracle au
 * report SROT), feuille Impôts de l'exercice et rapprochement DGI. Types, appels d'API, clés et
 * hooks TanStack.
 */
const TRAITEMENT = `${ENDPOINTS_RECETTES.RECETTES_FISCALES}/traitement`;
const RAPPROCHEMENT = `${ENDPOINTS_RECETTES.RECETTES_FISCALES}/rapprochement`;

export type StatutOperationFiscale =
  | "RETENUE"
  | "ECARTEE_PETROLE"
  | "ECARTEE_SANS_NATURE"
  | "ECARTEE_CONTROLE"
  | "ECARTEE_PEC_TRANSFERT"
  | "ECARTEE_MOTIF";

export interface ExecutionFiscale {
  id: number;
  debut: string;
  fin: string;
  statut: "OUVERTE" | "CLOTUREE";
  statut_libelle: string;
  extrait_le: string | null;
  extrait_par: string | null;
  calcule_le: string | null;
  cloture_le: string | null;
  cloture_par: string | null;
}

export interface AlerteFiscale {
  genre: string;
  titre: string;
  detail: string;
  /** Empêche la clôture. */
  bloquante: boolean;
  nombre: number;
  montant: string;
  compte?: string;
}

export interface NatureAVerifier {
  table: string | null;
  nature: string | null;
  libelle: string | null;
  code_rf: string | null;
  code_rf_libelle: string | null;
  inconnue: boolean;
  nombre: number;
  montant: string;
}

export interface SyntheseFiscale {
  periode: { debut: string; fin: string };
  execution: ExecutionFiscale | null;
  statuts: Array<{ statut: StatutOperationFiscale; libelle: string; nombre: number; montant: string }>;
  conservation: { extrait: string; retenu: string; ecarte: string; ecart: string; equilibre: boolean };
  par_ligne: Array<{ ligne_srot: string | null; libelle: string; montant: string }>;
  petrole: { couverte: boolean; retenues: number; a_qualifier: { nombre: number; montant: string } };
  a_recalculer: boolean;
  natures_a_verifier: NatureAVerifier[];
  alertes: AlerteFiscale[];
  message: string | null;
  extraction?: Record<string, number>;
}

export interface PriseEnCharge {
  id: number;
  compte: string;
  d_cpta: string;
  n_regl: string;
  poste: string;
  table: string | null;
  nature: string | null;
  nature_libelle: string | null;
  mois_suivant: boolean;
}

export interface OperationFiscale {
  id: number;
  poste: string;
  d_cpta: string;
  n_regl: string;
  n_lig_r: string;
  matricule: string | null;
  tiers: string | null;
  compte: string;
  compte_libelle: string | null;
  transfert: boolean;
  nature: string | null;
  montant: string;
  disponibilite: string | null;
  mode_reglement: string | null;
  mode_recouvrement: string | null;
  mode_recouvrement_libelle: string | null;
  statut: StatutOperationFiscale;
  statut_libelle: string;
  table_retenue: string | null;
  nature_retenue: string | null;
  nature_libelle: string | null;
  code_rf: string | null;
  code_rf_libelle: string | null;
  ligne_srot: string | null;
  ligne_srot_libelle: string | null;
  correspondance_validee: boolean;
  controle_contentieux: boolean;
  anomalie: string | null;
  anomalie_libelle: string | null;
  pec: PriseEnCharge | null;
  /** L'agent a choisi la prise en charge, ou défait l'appariement. */
  pec_choisie: boolean;
  decision: string | null;
  motif: string | null;
  decide_par: string | null;
  decide_le: string | null;
}

export interface OptionFiscale {
  valeur: string;
  libelle: string;
}

export interface FiltresOperationsFiscales {
  statut?: string;
  compte?: string;
  groupe?: string;
  ligne_srot?: string;
  code_rf?: string;
  correspondance?: string;
  anomalie?: string;
  table?: string;
  nature?: string;
  controle?: string;
  recherche?: string;
  tri?: string;
  ordre?: "asc" | "desc";
  page?: number;
  par_page?: number;
}

interface PageListe {
  execution: ExecutionFiscale | null;
  total: number;
  page: number;
  par_page: number;
  pages: number;
}

export interface PageOperationsFiscales extends PageListe {
  lignes: OperationFiscale[];
  montant: string;
  options: {
    statuts: OptionFiscale[];
    anomalies: OptionFiscale[];
    groupes: OptionFiscale[];
    comptes: OptionFiscale[];
    codes_rf: OptionFiscale[];
    lignes_srot: OptionFiscale[];
  };
}

export type VueAppariements = "sans_pec" | "apparies";

export interface PageAppariements extends PageListe {
  vue: VueAppariements;
  totaux: Record<VueAppariements, { nombre: number; montant: string }>;
  lignes: Array<OperationFiscale & { candidats: PriseEnCharge[] }>;
}

export interface DetailRf {
  code_rf: string | null;
  libelle: string;
  montants: string[];
  natures: Array<{ table: string | null; nature: string | null; libelle: string; montants: string[] }>;
}

export interface LigneImpots {
  code: string;
  libelle: string;
  calcule: string[];
  ajustement: string[];
  /** Total repris d'une saisie antérieure à la chaîne ; null : le mois suit la chaîne. */
  reprise: Array<string | null>;
  total: string[];
  cumul: string;
  detail: DetailRf[];
}

export interface NoeudImpots {
  ligne_rd: number;
  /** Code SROT d'une ligne ; null pour un agrégat. */
  code: string | null;
  libelle: string;
  niveau: number;
  montants: string[];
  cumul: string;
}

export interface SaisieFiscale {
  mois: number;
  ligne_srot: string;
  genre: "AJUSTEMENT" | "REPRISE" | "DRHP";
  genre_libelle: string;
  montant: string;
  motif: string | null;
  saisi_par: string | null;
  saisi_le: string;
}

/** Montants GESPOF et DGI, par mois. */
export interface ComparaisonMois {
  gespof: string[];
  dgi: string[];
  ecart: string[];
}

export interface RecettesARepartir {
  ligne_srot: string;
  source: string;
  source_libelle: string;
  drhp: Array<string | null>;
  calcule: string[];
  ecart: string[];
}

export interface EtatImpots {
  annee: number;
  mois: string[];
  mois_extraits: number[];
  executions: ExecutionFiscale[];
  lignes: LigneImpots[];
  arbre: NoeudImpots[];
  total: { montants: string[]; cumul: string };
  non_reporte: { montants: string[]; detail: DetailRf[] };
  a_repartir: RecettesARepartir;
  saisies: SaisieFiscale[];
  controles: { impot_rd: ComparaisonMois; modes: Array<{ mode: string; libelle: string } & ComparaisonMois> };
}

export interface RapprochementFiscal {
  annee: number;
  mois: number;
  mois_libelle: string | null;
  periode_id: number | null;
  fichier_dgi: boolean;
  extraction: boolean;
  modes: Array<{
    mode: string;
    libelle: string;
    /** false : absent du fichier DGI, montré pour information. */
    comparable: boolean;
    gespof: string;
    dgi: string;
    ecart: string;
    commentaire: string | null;
  }>;
  ecarts_commentes: boolean;
  valide: boolean;
  a_revalider: boolean;
  valide_par: string | null;
  valide_le: string | null;
  lignes: Array<{ code: string; libelle: string } & ComparaisonMois>;
  impot_rd: ComparaisonMois;
  a_repartir: RecettesARepartir;
}

export type DecisionFiscale =
  | { action: "ecarter"; ids: number[]; motif: string }
  | { action: "apparier"; ids: number[]; pec_id: number }
  | { action: "desapparier" | "annuler"; ids: number[] }
  | { action: "recalculer" };

export interface AjustementFiscal {
  action?: "lever_reprise";
  annee: number;
  mois: number;
  ligne_srot: string;
  montant?: string;
  motif: string;
}

// ------------------------------------------------------------------ appels

function chaine(filtres: object): string {
  const q = new URLSearchParams();
  for (const [cle, valeur] of Object.entries(filtres)) {
    if (valeur !== undefined && valeur !== null && valeur !== "") q.set(cle, String(valeur));
  }
  return q.toString();
}

const lire = <T>(url: string, contexte: ContexteRequetesSof, options: OptionsLecture = {}): Promise<T> =>
  requeteApi(url, { ...options, contexteSof: enTetesSof(contexte) });

const ecrire = <T>(url: string, method: "POST" | "PUT", contexte: ContexteRequetesSof, corps?: object): Promise<T> =>
  requeteApi(url, { method, contexteSof: enTetesSof(contexte), ...(corps ? { body: JSON.stringify(corps) } : {}) });

/** Remplace les montants DRHP de l'exercice (FCFA). */
function enregistrerDrhp(exercice: number, montants: string[]): Promise<unknown> {
  return requeteApi(ENDPOINTS_RECETTES.DGI_DRHP, {
    method: "PUT",
    body: JSON.stringify({ exercice, lignes: montants.map((montant_fcfa, i) => ({ mois: i + 1, montant_fcfa })) }),
  });
}

// ------------------------------------------------------------------ TanStack

const RACINE = [...CLE_RACINE_SOF, "recettes", "fiscales"] as const;

/** Clés : `['sof', 'recettes', 'fiscales', contexte, ressource, …]`. */
export const clesFiscales = {
  racine: RACINE,
  synthese: (c: ContexteRequetesSof) => [...RACINE, c, "synthese"] as const,
  operations: (c: ContexteRequetesSof, f: FiltresOperationsFiscales) => [...RACINE, c, "operations", f] as const,
  appariements: (c: ContexteRequetesSof, f: object) => [...RACINE, c, "appariements", f] as const,
  etat: (c: ContexteRequetesSof) => [...RACINE, c, "etat-impots"] as const,
  rapprochement: (c: ContexteRequetesSof) => [...RACINE, c, "rapprochement"] as const,
};

const plagePrete = (c: ContexteRequetesSof) => Boolean(c.debut && c.fin);

export function optionsSyntheseFiscale(contexte: ContexteRequetesSof) {
  return queryOptions({
    queryKey: clesFiscales.synthese(contexte),
    queryFn: ({ signal }) => lire<SyntheseFiscale>(TRAITEMENT, contexte, { signal }),
    enabled: plagePrete(contexte),
  });
}

export function optionsOperationsFiscales(contexte: ContexteRequetesSof, filtres: FiltresOperationsFiscales) {
  return queryOptions({
    queryKey: clesFiscales.operations(contexte, filtres),
    queryFn: ({ signal }) => lire<PageOperationsFiscales>(`${TRAITEMENT}/operations?${chaine(filtres)}`, contexte, { signal }),
    enabled: plagePrete(contexte),
    placeholderData: keepPreviousData,
  });
}

type FiltresAppariements = { vue: VueAppariements; recherche?: string; page: number; par_page: number };

export function lireAppariements(
  contexte: ContexteRequetesSof,
  filtres: FiltresAppariements,
  options: OptionsLecture = {},
): Promise<PageAppariements> {
  return lire(`${TRAITEMENT}/appariements?${chaine(filtres)}`, contexte, options);
}

export function optionsAppariements(contexte: ContexteRequetesSof, filtres: FiltresAppariements) {
  return queryOptions({
    queryKey: clesFiscales.appariements(contexte, filtres),
    queryFn: ({ signal }) => lireAppariements(contexte, filtres, { signal }),
    enabled: plagePrete(contexte),
    placeholderData: keepPreviousData,
  });
}

export function optionsEtatImpots(contexte: ContexteRequetesSof) {
  return queryOptions({
    queryKey: clesFiscales.etat(contexte),
    queryFn: ({ signal }) => lire<EtatImpots>(`${TRAITEMENT}/etat-impots`, contexte, { signal }),
    enabled: plagePrete(contexte),
  });
}

export function optionsRapprochementFiscal(contexte: ContexteRequetesSof) {
  return queryOptions({
    queryKey: clesFiscales.rapprochement(contexte),
    queryFn: ({ signal }) => lire<RapprochementFiscal>(RAPPROCHEMENT, contexte, { signal }),
    enabled: plagePrete(contexte),
  });
}

/** Mutation qui rafraîchit ensuite toutes les pages des recettes fiscales. */
function useMutationFiscale<V, R>(mutationFn: (variables: V) => Promise<R>) {
  const queryClient = useQueryClient();
  return useMutation({
    mutationFn,
    onSuccess: () => queryClient.invalidateQueries({ queryKey: RACINE }),
  });
}

/** Extraire / Relancer : Oracle, calcul et report SROT, en traitement différé. */
export const useExtraireFiscal = (contexte: ContexteRequetesSof, surProgression?: (t: TraitementDiffere) => void) =>
  useMutationFiscale<void, SyntheseFiscale>(() =>
    requeteApiDifferee(`${TRAITEMENT}/extraire`, { method: "POST", surProgression, contexteSof: enTetesSof(contexte) }),
  );

export const useCloturerFiscal = (contexte: ContexteRequetesSof) =>
  useMutationFiscale<void, SyntheseFiscale>(() => ecrire(`${TRAITEMENT}/cloturer`, "POST", contexte));

export const useDeciderFiscal = (contexte: ContexteRequetesSof) =>
  useMutationFiscale<DecisionFiscale, { nombre: number; message: string }>((decision) =>
    ecrire(`${TRAITEMENT}/decisions`, "POST", contexte, decision),
  );

export const useAjusterFiscal = (contexte: ContexteRequetesSof) =>
  useMutationFiscale<AjustementFiscal, { message: string }>((ajustement) =>
    ecrire(`${TRAITEMENT}/ajustements`, "PUT", contexte, ajustement),
  );

export const useCommenterRapprochementFiscal = (contexte: ContexteRequetesSof) =>
  useMutationFiscale<{ periode_id: number; mode: string; commentaire: string }, RapprochementFiscal>((corps) =>
    ecrire(`${RAPPROCHEMENT}/ligne`, "PUT", contexte, corps),
  );

export const useValiderRapprochementFiscal = (contexte: ContexteRequetesSof) =>
  useMutationFiscale<{ periode_id: number }, RapprochementFiscal>((corps) =>
    ecrire(`${RAPPROCHEMENT}/valider`, "POST", contexte, corps),
  );

export const useEnregistrerDrhp = () =>
  useMutationFiscale<{ exercice: number; montants: string[] }, unknown>(({ exercice, montants }) =>
    enregistrerDrhp(exercice, montants),
  );
