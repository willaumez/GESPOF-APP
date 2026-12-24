import { keepPreviousData, queryOptions, useMutation, useQueryClient } from "@tanstack/react-query";
import { requeteApi } from "@/shared/lib/api";
import { CLE_RACINE_SOF, enTetesSof, type ContexteRequetesSof } from "@/portails/Sof/api/commun/contexte-requetes";
import { requeteApiDifferee, type TraitementDiffere } from "@/portails/Sof/lib/requete-differee";
import type { AlerteReglements, EcartReport, LotReglements, NombreMontant } from "./traitement-reglements";
import { ENDPOINTS_DEPENSES } from "./endpoints";

/**
 * Dépenses › Avances au budget : chaîne du mois à partir des deux lots IG (4701-5 État, 4706-1 postes
 * comptables ; un lot vide est présent). Le mois est celui de la date de fin de la barre du haut.
 * Types, appels d'API, clés et hooks TanStack.
 */
const TRAITEMENT = `${ENDPOINTS_DEPENSES.DEPENSES_AVANCES}/traitement`;

export type StatutAvance = "RETENU" | "HORS_SROT" | "A_CLASSER";
/** Exercice de l'avance, par les 2 derniers chiffres du compte. */
export type ExerciceAvanceBudget = "EXERCICE" | "ANTERIEURE";
/** Origine du résultat : table des natures, règles des règlements, opération d'ordre, décision. */
export type SourceAvance = "NATURES" | "REGLEMENTS" | "ORDRE" | "DECISION";
type Choix<C extends string> = { code: C; libelle: string };

export interface LotAvances {
  /** « 4701-5 · avances de l'État ». */
  compte: string;
  prefixe: string;
  source: string;
  lot: (Omit<LotReglements, "couvre_le_mois"> & { lot_vide: string | null }) | null;
  couvre_le_mois: boolean;
}

export interface CalculAvances {
  mois: number;
  calcule_le: string;
  calcule_par: string | null;
  lot_ids: number[];
  lots: Array<{ source: string; id: number; date_fin: string | null; nb_lignes: number }>;
  lignes: number;
  sans_date: number;
  totaux: Record<StatutAvance, NombreMontant>;
  ecarts_report: EcartReport[];
}

export interface ConservationAvances {
  total_lot: string;
  retenu: string;
  hors_srot: string;
  a_classer: string;
  somme: string;
  ecart: string;
  ok: boolean;
}

export interface SyntheseAvances {
  exercice: number;
  mois: number;
  libelle_mois: string;
  lots: LotAvances[];
  source_manquante: boolean;
  execution: { mois_cloture: number; cloture_le: string | null; cloture_par: string | null };
  mois_clos: boolean;
  calcul: CalculAvances | null;
  /** Un lot plus récent a été importé depuis le calcul. */
  a_recalculer: boolean;
  cartes: Array<{ statut: StatutAvance; libelle: string } & NombreMontant>;
  /** Montant retenu du mois par ligne SROT (report de la chaîne). */
  par_ligne: Array<{ code: string; libelle: string; montant: string }>;
  decisions: number;
  sans_nature: NombreMontant;
  conservation: ConservationAvances | null;
  alertes: AlerteReglements[];
  cloture_possible: boolean;
  refus_cloture: string[];
}

export interface ReglementAvance {
  id: number;
  mois: number;
  date: string | null;
  poste: string | null;
  numero_reglement: string | null;
  compte: string | null;
  exercice: Choix<ExerciceAvanceBudget>;
  nature: number | null;
  titre: number;
  titre_budgetaire: number;
  disponibilite: string | null;
  beneficiaire: string | null;
  montant: string;
  statut: Choix<StatutAvance>;
  source: Choix<SourceAvance>;
  code_srot: string | null;
  libelle_srot: string | null;
  motif: string | null;
  /** Ordre de la règle des règlements appliquée. */
  regle: number | null;
  /** Reclassée par une décision de l'agent. */
  decision: boolean;
  /** À classer, ou sans nature : l'agent peut décider. */
  decidable: boolean;
}

export interface PageLignesAvances {
  items: ReglementAvance[];
  total: number;
  montant: string;
  page: number;
  par_page: number;
  pages: number;
}

export type FiltresLignesAvances = {
  statut?: StatutAvance;
  motif?: string;
  compte?: string;
  exercice?: ExerciceAvanceBudget;
  code?: string;
  disponibilite?: string;
  q?: string;
  page?: number;
  par_page?: number;
};

export interface SerieMoisAvances {
  mois: string[];
  total: string;
}

export interface BlocSrotAvances extends SerieMoisAvances {
  exercice: Choix<ExerciceAvanceBudget>;
  /** « Dépenses sur exercices antérieurs », « Dépenses sur exercice ». */
  titre: string;
  lignes: Array<{ code: string; libelle: string } & SerieMoisAvances>;
}

export interface EtatSrotAvances {
  exercice: number;
  mois_calcules: number[];
  mois_cloture: number;
  /** Avances antérieures, puis de l'exercice. */
  blocs: BlocSrotAvances[];
  total: SerieMoisAvances;
  a_classer: SerieMoisAvances;
  hors_srot: Array<{ motif: string; explication: string | null } & SerieMoisAvances>;
}

export type CelluleAvances = { mois: number; code?: string; exercice?: ExerciceAvanceBudget; motif?: string; page?: number; par_page?: number };

export type DetailCelluleAvances = PageLignesAvances & { mois: number; libelle_mois: string; code: string | null; motif: string | null };

export interface ControlesAvances {
  exercice: number;
  mois: number;
  libelle_mois: string;
  hors_srot: Array<{ motif: string; explication: string | null } & NombreMontant>;
  par_compte: Array<{ compte: string | null; exercice: ExerciceAvanceBudget; libelle_exercice: string } & NombreMontant>;
  par_titre: Array<{ titre: number; libelle: string; ex: string; ant: string; total: string }>;
  cles_en_double: Array<{ cle: string } & NombreMontant>;
  decisions_sans_objet: Array<{ cle: string; mois: number }>;
  fleche_etranger: NombreMontant;
}

/** Ligne SROT de dépenses, ou hors SROT avec un motif ; commentaire obligatoire. */
export type DecisionAvances = { id: number; code_srot?: string; motif_hors?: string; commentaire: string };

function chaine(filtres: Record<string, string | number | undefined>): string {
  const q = new URLSearchParams();
  for (const [cle, valeur] of Object.entries(filtres)) {
    if (valeur !== undefined && valeur !== "") q.set(cle, String(valeur));
  }
  return q.toString();
}

const lire = <T>(url: string, contexte: ContexteRequetesSof, signal?: AbortSignal): Promise<T> =>
  requeteApi(url, { signal, contexteSof: enTetesSof(contexte) });

const ecrire = <T>(url: string, contexte: ContexteRequetesSof, method: "POST" | "DELETE", corps?: object): Promise<T> =>
  requeteApi(url, { method, contexteSof: enTetesSof(contexte), ...(corps ? { body: JSON.stringify(corps) } : {}) });

export const listerLignesAvances = (contexte: ContexteRequetesSof, filtres: FiltresLignesAvances, signal?: AbortSignal): Promise<PageLignesAvances> =>
  lire(`${TRAITEMENT}/lignes?${chaine(filtres)}`, contexte, signal);

export const detailCelluleAvances = (contexte: ContexteRequetesSof, cellule: CelluleAvances, signal?: AbortSignal): Promise<DetailCelluleAvances> =>
  lire(`${TRAITEMENT}/srot/detail?${chaine(cellule)}`, contexte, signal);

// ------------------------------------------------------------------ TanStack

const RACINE = [...CLE_RACINE_SOF, "depenses", "avances"] as const;

/** Clés : `['sof', 'depenses', 'avances', contexte, ressource, …]`. */
export const clesAvances = {
  racine: RACINE,
  de: (c: ContexteRequetesSof, ressource: string, filtres?: object) => [...RACINE, c, ressource, ...(filtres ? [filtres] : [])] as const,
};

const plagePrete = (c: ContexteRequetesSof) => Boolean(c.debut && c.fin);

export const optionsSyntheseAvances = (contexte: ContexteRequetesSof) =>
  queryOptions({
    queryKey: clesAvances.de(contexte, "synthese"),
    queryFn: ({ signal }) => lire<SyntheseAvances>(TRAITEMENT, contexte, signal),
    enabled: plagePrete(contexte),
  });

export const optionsLignesAvances = (contexte: ContexteRequetesSof, filtres: FiltresLignesAvances) =>
  queryOptions({
    queryKey: clesAvances.de(contexte, "lignes", filtres),
    queryFn: ({ signal }) => listerLignesAvances(contexte, filtres, signal),
    enabled: plagePrete(contexte),
    placeholderData: keepPreviousData,
  });

export const optionsEtatSrotAvances = (contexte: ContexteRequetesSof) =>
  queryOptions({
    queryKey: clesAvances.de(contexte, "srot"),
    queryFn: ({ signal }) => lire<EtatSrotAvances>(`${TRAITEMENT}/srot`, contexte, signal),
    enabled: plagePrete(contexte),
  });

export const optionsDetailCelluleAvances = (contexte: ContexteRequetesSof, cellule: CelluleAvances) =>
  queryOptions({
    queryKey: clesAvances.de(contexte, "detail", cellule),
    queryFn: ({ signal }) => detailCelluleAvances(contexte, cellule, signal),
    enabled: plagePrete(contexte),
    placeholderData: keepPreviousData,
  });

export const optionsControlesAvances = (contexte: ContexteRequetesSof) =>
  queryOptions({
    queryKey: clesAvances.de(contexte, "controles"),
    queryFn: ({ signal }) => lire<ControlesAvances>(`${TRAITEMENT}/controles`, contexte, signal),
    enabled: plagePrete(contexte),
  });

/** Mutation qui rafraîchit ensuite toutes les pages des avances au budget. */
function useMutationAvances<V, R>(mutationFn: (variables: V) => Promise<R>) {
  const queryClient = useQueryClient();
  return useMutation({ mutationFn, onSuccess: () => queryClient.invalidateQueries({ queryKey: RACINE }) });
}

/** Calculer / Relancer : lecture des deux lots, classement et report SROT du mois, en traitement différé. */
export const useCalculerAvances = (contexte: ContexteRequetesSof, surProgression?: (t: TraitementDiffere) => void) =>
  useMutationAvances<void, CalculAvances>(() => requeteApiDifferee(`${TRAITEMENT}/calculer`, { method: "POST", surProgression, contexteSof: enTetesSof(contexte) }));

export const useCloturerAvances = (contexte: ContexteRequetesSof) => useMutationAvances<void, SyntheseAvances>(() => ecrire(`${TRAITEMENT}/cloturer`, contexte, "POST"));

/** Décision sur une ligne à classer ou sans nature : gardée à la relance. */
export const useDeciderAvances = (contexte: ContexteRequetesSof) =>
  useMutationAvances<DecisionAvances, ReglementAvance>(({ id, ...corps }) => ecrire(`${TRAITEMENT}/lignes/${id}/decision`, contexte, "POST", corps));

/** Retire la décision : la ligne retrouve le résultat du référentiel. */
export const useAnnulerDecisionAvances = (contexte: ContexteRequetesSof) =>
  useMutationAvances<number, ReglementAvance>((id) => ecrire(`${TRAITEMENT}/lignes/${id}/decision`, contexte, "DELETE"));
