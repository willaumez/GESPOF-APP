import { keepPreviousData, queryOptions, useMutation, useQueryClient } from "@tanstack/react-query";
import { requeteApi } from "@/shared/lib/api";
import { CLE_RACINE_SOF, enTetesSof, type ContexteRequetesSof } from "@/portails/Sof/api/commun/contexte-requetes";
import { clesReferentielCreditsDelegues } from "@/portails/Sof/api/referentiels/referentielCreditsDelegues";
import { requeteApiDifferee, type TraitementDiffere } from "@/portails/Sof/lib/requete-differee";
import type { AlerteReglements, EcartReport, LotReglements, NombreMontant } from "./traitement-reglements";
import { ENDPOINTS_DEPENSES } from "./endpoints";

/**
 * Dépenses › Crédits délégués : chaîne du mois à partir du lot IG 4742 (ig-cdel). Le mois est celui de
 * la date de fin de la barre du haut. Types, appels d'API, clés et hooks TanStack.
 */
const TRAITEMENT = `${ENDPOINTS_DEPENSES.DEPENSES_CREDITS_DELEGUES}/traitement`;

export type StatutCreditDelegue = "RETENU" | "HORS_SROT" | "A_CONFIRMER";
export type ExerciceCreditDelegue = "COURANT" | "ARRIERE";
/** Origine de l'exercice : exception sur le n° d'AD, préfixe de l'AD, n° non conforme, décision. */
export type SourceExerciceCreditDelegue = "EXCEPTION" | "PREFIXE" | "NON_CONFORME" | "DECISION";
type Choix<C extends string> = { code: C; libelle: string };

export interface CalculCreditsDelegues {
  mois: number;
  calcule_le: string;
  calcule_par: string | null;
  lot_id: number;
  lot_date_fin: string | null;
  prefixe_ad: number;
  lignes: number;
  sans_date: number;
  totaux: Record<StatutCreditDelegue, NombreMontant>;
  ecarts_report: EcartReport[];
}

export interface ConservationCreditsDelegues {
  total_lot: string;
  retenu: string;
  hors_srot: string;
  a_confirmer: string;
  somme: string;
  ecart: string;
  ok: boolean;
}

export interface MontantParTitre extends NombreMontant {
  exercice: Choix<ExerciceCreditDelegue>;
  titre: number;
  libelle_titre: string;
}

export interface SyntheseCreditsDelegues {
  exercice: number;
  mois: number;
  libelle_mois: string;
  prefixe_ad: number | null;
  lot: LotReglements | null;
  source_manquante: boolean;
  execution: { mois_cloture: number; cloture_le: string | null; cloture_par: string | null };
  mois_clos: boolean;
  calcul: CalculCreditsDelegues | null;
  /** Un lot plus récent a été importé depuis le calcul. */
  a_recalculer: boolean;
  cartes: Array<{ statut: StatutCreditDelegue; libelle: string } & NombreMontant>;
  conservation: ConservationCreditsDelegues | null;
  /** Montants du mois par exercice et par titre (périmètre de l'exécution budgétaire). */
  par_titre: MontantParTitre[];
  alertes: AlerteReglements[];
  cloture_possible: boolean;
  refus_cloture: string[];
}

export interface ReglementCreditDelegue {
  id: number;
  mois: number;
  date: string | null;
  poste: string | null;
  numero_reglement: string | null;
  numero_ad: string | null;
  ad_conforme: boolean;
  exercice: Choix<ExerciceCreditDelegue>;
  source_exercice: SourceExerciceCreditDelegue;
  reference: string | null;
  nature: number | null;
  titre: { code: number; libelle: string };
  disponibilite: string | null;
  beneficiaire: string | null;
  montant: string;
  statut: Choix<StatutCreditDelegue>;
  code_srot: string | null;
  libelle_srot: string | null;
  motif: string | null;
  /** Exercice choisi par une décision de l'agent. */
  decision: boolean;
}

export interface PageLignesCreditsDelegues {
  items: ReglementCreditDelegue[];
  total: number;
  montant: string;
  page: number;
  par_page: number;
  pages: number;
}

export type FiltresLignesCreditsDelegues = {
  statut?: StatutCreditDelegue;
  exercice?: ExerciceCreditDelegue;
  disponibilite?: string;
  titre?: string;
  q?: string;
  page?: number;
  par_page?: number;
};

export interface SerieMois {
  mois: string[];
  total: string;
}

export interface LigneSrotCreditsDelegues extends SerieMois {
  code: string;
  libelle: string;
  exercice: Choix<ExerciceCreditDelegue> | null;
  disponibilites: Array<{ disponibilite: string; libelle: string } & SerieMois>;
}

export interface EtatSrotCreditsDelegues {
  exercice: number;
  mois_calcules: number[];
  mois_cloture: number;
  lignes: LigneSrotCreditsDelegues[];
  total: SerieMois;
  a_confirmer: SerieMois;
  hors_srot: Array<{ motif: string } & SerieMois>;
}

export type CelluleCreditsDelegues = { mois: number; code?: string; disponibilite?: string; motif?: string; page?: number; par_page?: number };

export type DetailCelluleCreditsDelegues = PageLignesCreditsDelegues & { mois: number; libelle_mois: string; code: string | null; motif: string | null };

export interface RapprochementDc {
  depot: { fichier_nom: string; depose_le: string; fin: string | null } | null;
  nb_ad_ig: number;
  total_ig?: string;
  nb_ad_communs?: number;
  nb_ad_ig_absents_dc?: number;
  total_ig_communs?: string;
  total_dc_communs?: string;
  ecart?: string;
  nb_ecarts?: number;
  ecarts?: Array<{ numero_ad: string; ig: string; dc: string; ecart: string }>;
  /** Pas de situation DC déposée, ou fichier illisible. */
  message: string | null;
}

export interface ControlesCreditsDelegues {
  exercice: number;
  mois: number;
  libelle_mois: string;
  prefixe_ad: number | null;
  prefixes: Array<{ prefixe: string | null; exercice: ExerciceCreditDelegue; libelle: string; libelle_exercice: string } & NombreMontant>;
  rapprochement_dc: RapprochementDc;
  /** Cumul de janvier au mois, par exercice et par titre. */
  par_titre: MontantParTitre[];
  cles_en_double: Array<{ cle: string } & NombreMontant>;
  natures_illisibles: NombreMontant;
  decisions_sans_objet: Array<{ cle: string; mois: number }>;
  fleche_etranger: NombreMontant;
}

export type DecisionCreditsDelegues = { ids: number[]; exercice: ExerciceCreditDelegue; commentaire: string };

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

export const listerLignesCreditsDelegues = (contexte: ContexteRequetesSof, filtres: FiltresLignesCreditsDelegues, signal?: AbortSignal): Promise<PageLignesCreditsDelegues> =>
  lire(`${TRAITEMENT}/lignes?${chaine(filtres)}`, contexte, signal);

export const detailCelluleCreditsDelegues = (contexte: ContexteRequetesSof, cellule: CelluleCreditsDelegues, signal?: AbortSignal): Promise<DetailCelluleCreditsDelegues> =>
  lire(`${TRAITEMENT}/srot/detail?${chaine(cellule)}`, contexte, signal);

// ------------------------------------------------------------------ TanStack

const RACINE = [...CLE_RACINE_SOF, "depenses", "credits-delegues"] as const;

/** Clés : `['sof', 'depenses', 'credits-delegues', contexte, ressource, …]`. */
export const clesCreditsDelegues = {
  racine: RACINE,
  de: (c: ContexteRequetesSof, ressource: string, filtres?: object) => [...RACINE, c, ressource, ...(filtres ? [filtres] : [])] as const,
};

const plagePrete = (c: ContexteRequetesSof) => Boolean(c.debut && c.fin);

export const optionsSyntheseCreditsDelegues = (contexte: ContexteRequetesSof) =>
  queryOptions({
    queryKey: clesCreditsDelegues.de(contexte, "synthese"),
    queryFn: ({ signal }) => lire<SyntheseCreditsDelegues>(TRAITEMENT, contexte, signal),
    enabled: plagePrete(contexte),
  });

export const optionsLignesCreditsDelegues = (contexte: ContexteRequetesSof, filtres: FiltresLignesCreditsDelegues) =>
  queryOptions({
    queryKey: clesCreditsDelegues.de(contexte, "lignes", filtres),
    queryFn: ({ signal }) => listerLignesCreditsDelegues(contexte, filtres, signal),
    enabled: plagePrete(contexte),
    placeholderData: keepPreviousData,
  });

export const optionsEtatSrotCreditsDelegues = (contexte: ContexteRequetesSof) =>
  queryOptions({
    queryKey: clesCreditsDelegues.de(contexte, "srot"),
    queryFn: ({ signal }) => lire<EtatSrotCreditsDelegues>(`${TRAITEMENT}/srot`, contexte, signal),
    enabled: plagePrete(contexte),
  });

export const optionsDetailCelluleCreditsDelegues = (contexte: ContexteRequetesSof, cellule: CelluleCreditsDelegues) =>
  queryOptions({
    queryKey: clesCreditsDelegues.de(contexte, "detail", cellule),
    queryFn: ({ signal }) => detailCelluleCreditsDelegues(contexte, cellule, signal),
    enabled: plagePrete(contexte),
    placeholderData: keepPreviousData,
  });

export const optionsControlesCreditsDelegues = (contexte: ContexteRequetesSof) =>
  queryOptions({
    queryKey: clesCreditsDelegues.de(contexte, "controles"),
    queryFn: ({ signal }) => lire<ControlesCreditsDelegues>(`${TRAITEMENT}/controles`, contexte, signal),
    enabled: plagePrete(contexte),
  });

/** Mutation qui rafraîchit ensuite toutes les pages des crédits délégués, et leur référentiel. */
function useMutationCreditsDelegues<V, R>(mutationFn: (variables: V) => Promise<R>) {
  const queryClient = useQueryClient();
  return useMutation({
    mutationFn,
    onSuccess: () =>
      Promise.all([queryClient.invalidateQueries({ queryKey: RACINE }), queryClient.invalidateQueries({ queryKey: clesReferentielCreditsDelegues.racine })]),
  });
}

/** Calculer / Relancer : lecture du lot, classement et report SROT du mois, en traitement différé. */
export const useCalculerCreditsDelegues = (contexte: ContexteRequetesSof, surProgression?: (t: TraitementDiffere) => void) =>
  useMutationCreditsDelegues<void, CalculCreditsDelegues>(() =>
    requeteApiDifferee(`${TRAITEMENT}/calculer`, { method: "POST", surProgression, contexteSof: enTetesSof(contexte) }),
  );

export const useCloturerCreditsDelegues = (contexte: ContexteRequetesSof) =>
  useMutationCreditsDelegues<void, SyntheseCreditsDelegues>(() => ecrire(`${TRAITEMENT}/cloturer`, contexte, "POST"));

/** Exercice choisi pour une ou plusieurs lignes à confirmer (n° d'AD non conforme). */
export const useDeciderCreditsDelegues = (contexte: ContexteRequetesSof) =>
  useMutationCreditsDelegues<DecisionCreditsDelegues, { nombre: number; message: string }>((d) => ecrire(`${TRAITEMENT}/decisions`, contexte, "POST", d));

/** Retire la décision : la ligne redevient à confirmer. */
export const useAnnulerDecisionCreditsDelegues = (contexte: ContexteRequetesSof) =>
  useMutationCreditsDelegues<number, ReglementCreditDelegue>((id) => ecrire(`${TRAITEMENT}/lignes/${id}/decision`, contexte, "DELETE"));
