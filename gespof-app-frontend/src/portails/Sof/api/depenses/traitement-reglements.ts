import { keepPreviousData, queryOptions, useMutation, useQueryClient } from "@tanstack/react-query";
import { requeteApi } from "@/shared/lib/api";
import { CLE_RACINE_SOF, enTetesSof, type ContexteRequetesSof } from "@/portails/Sof/api/commun/contexte-requetes";
import { clesReferentielReglements } from "@/portails/Sof/api/referentiels/referentielReglements";
import { requeteApiDifferee, type TraitementDiffere } from "@/portails/Sof/lib/requete-differee";
import { ENDPOINTS_DEPENSES } from "./endpoints";

/**
 * Dépenses › Règlements sur ordonnances : chaîne du mois à partir du lot XRGV (dc-regl). Le mois est
 * celui de la date de fin de la barre du haut. Types, appels d'API, clés et hooks TanStack.
 */
const TRAITEMENT = `${ENDPOINTS_DEPENSES.DEPENSES_REGLEMENTS}/traitement`;

export type StatutReglement = "RETENU" | "HORS_SROT" | "A_CLASSER" | "DOUBLON";
export type NombreMontant = { nb: number; montant: string };

export interface LotReglements {
  id: number;
  fichier_nom: string | null;
  mode: string | null;
  date_debut: string | null;
  date_fin: string | null;
  nb_lignes: number;
  montant_total: string;
  importe_le: string;
  /** « Fichier REGL.xlsx » ou « Extraction Oracle ». */
  origine: string;
  couvre_le_mois: boolean;
}

export interface EcartReport {
  code: string;
  avant: string;
  apres: string;
  ecart: string;
}

export interface CalculReglements {
  mois: number;
  calcule_le: string;
  calcule_par: string | null;
  lot_id: number;
  lot_date_fin: string | null;
  lignes: number;
  sans_date: number;
  totaux: Record<StatutReglement, NombreMontant>;
  ecarts_report: EcartReport[];
}

export interface ConservationReglements {
  total_lot: string;
  retenu: string;
  hors_srot: string;
  a_classer: string;
  somme: string;
  ecart: string;
  ok: boolean;
}

export interface AlerteReglements {
  niveau: "BLOQUANT" | "INFO";
  code: string;
  message: string;
}

export interface SyntheseReglements {
  exercice: number;
  mois: number;
  libelle_mois: string;
  lot: LotReglements | null;
  source_manquante: boolean;
  execution: { mois_cloture: number; cloture_le: string | null; cloture_par: string | null };
  mois_clos: boolean;
  calcul: CalculReglements | null;
  /** Un lot plus récent a été importé depuis le calcul. */
  a_recalculer: boolean;
  cartes: Array<{ statut: StatutReglement; libelle: string } & NombreMontant>;
  conservation: ConservationReglements | null;
  alertes: AlerteReglements[];
  cloture_possible: boolean;
  refus_cloture: string[];
}

export interface LigneReglement {
  id: number;
  mois: number;
  date: string | null;
  ordonnance: string | null;
  numero_reglement: string | null;
  exercice: { code: "ANT" | "COURANT"; libelle: string };
  titre: string | null;
  nature: string | null;
  libelle_nature: string | null;
  mode: string | null;
  categorie: string | null;
  beneficiaire: string | null;
  montant: string;
  statut: { code: StatutReglement; libelle: string };
  code_srot: string | null;
  libelle_srot: string | null;
  motif: string | null;
  /** Pourquoi le règlement est (ou était) à classer. */
  raison: string | null;
  regle_ordre: number | null;
  /** Classé par une décision de l'agent. */
  decision: boolean;
}

export interface PageLignesReglements {
  items: LigneReglement[];
  total: number;
  montant: string;
  page: number;
  par_page: number;
  pages: number;
}

export type FiltresLignesReglements = {
  statut?: StatutReglement;
  code?: string;
  titre?: string;
  q?: string;
  page?: number;
  par_page?: number;
};

export interface LigneSrotReglements {
  code: string;
  libelle: string;
  mois: string[];
  total: string;
}

export interface EtatSrotReglements {
  exercice: number;
  mois_calcules: number[];
  mois_cloture: number;
  blocs: Array<{ bloc: "ANT" | "COURANT" | "AUTRES"; titre: string; lignes: LigneSrotReglements[]; mois: string[]; total: string }>;
  total: { mois: string[]; total: string };
  hors_srot: Array<{ motif: string; explication: string | null; mois: string[]; total: string }>;
}

export type DetailCelluleReglements = PageLignesReglements & { mois: number; libelle_mois: string; code: string | null; motif: string | null };

export interface ControlesReglements {
  exercice: number;
  mois: number;
  libelle_mois: string;
  hors_srot: Array<{ motif: string; explication: string | null; mois: NombreMontant; cumul: NombreMontant }>;
  rapprochement: {
    mois: number[];
    titres: Array<{ titre: string; chaine: string; execution: string; ecart: string }>;
    chaine_seulement: Array<{ libelle: string } & NombreMontant>;
    execution_seulement: Array<{ libelle: string } & NombreMontant>;
    message: string | null;
  };
  doublons: { mois: LigneReglement[]; exercice: NombreMontant };
  cles_en_double: Array<{ cle: string } & NombreMontant>;
  decisions_sans_objet: Array<{ cle: string; mois: number }>;
  fleche_etranger: NombreMontant;
}

export type DecisionReglement = { id: number; code_srot?: string; motif_hors?: string; commentaire: string };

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

export const listerLignesReglements = (contexte: ContexteRequetesSof, filtres: FiltresLignesReglements, signal?: AbortSignal): Promise<PageLignesReglements> =>
  lire(`${TRAITEMENT}/lignes?${chaine(filtres)}`, contexte, signal);

export const detailCelluleReglements = (
  contexte: ContexteRequetesSof,
  cellule: { mois: number; code?: string; motif?: string; page?: number; par_page?: number },
  signal?: AbortSignal,
): Promise<DetailCelluleReglements> => lire(`${TRAITEMENT}/srot/detail?${chaine(cellule)}`, contexte, signal);

// ------------------------------------------------------------------ TanStack

const RACINE = [...CLE_RACINE_SOF, "depenses", "reglements"] as const;

/** Clés : `['sof', 'depenses', 'reglements', contexte, ressource, …]`. */
export const clesReglements = {
  racine: RACINE,
  de: (c: ContexteRequetesSof, ressource: string, filtres?: object) => [...RACINE, c, ressource, ...(filtres ? [filtres] : [])] as const,
};

const plagePrete = (c: ContexteRequetesSof) => Boolean(c.debut && c.fin);

export const optionsSyntheseReglements = (contexte: ContexteRequetesSof) =>
  queryOptions({
    queryKey: clesReglements.de(contexte, "synthese"),
    queryFn: ({ signal }) => lire<SyntheseReglements>(TRAITEMENT, contexte, signal),
    enabled: plagePrete(contexte),
  });

export const optionsLignesReglements = (contexte: ContexteRequetesSof, filtres: FiltresLignesReglements) =>
  queryOptions({
    queryKey: clesReglements.de(contexte, "lignes", filtres),
    queryFn: ({ signal }) => listerLignesReglements(contexte, filtres, signal),
    enabled: plagePrete(contexte),
    placeholderData: keepPreviousData,
  });

export const optionsEtatSrotReglements = (contexte: ContexteRequetesSof) =>
  queryOptions({
    queryKey: clesReglements.de(contexte, "srot"),
    queryFn: ({ signal }) => lire<EtatSrotReglements>(`${TRAITEMENT}/srot`, contexte, signal),
    enabled: plagePrete(contexte),
  });

export const optionsDetailCelluleReglements = (contexte: ContexteRequetesSof, cellule: { mois: number; code?: string; motif?: string; page?: number; par_page?: number }) =>
  queryOptions({
    queryKey: clesReglements.de(contexte, "detail", cellule),
    queryFn: ({ signal }) => detailCelluleReglements(contexte, cellule, signal),
    enabled: plagePrete(contexte),
    placeholderData: keepPreviousData,
  });

export const optionsControlesReglements = (contexte: ContexteRequetesSof) =>
  queryOptions({
    queryKey: clesReglements.de(contexte, "controles"),
    queryFn: ({ signal }) => lire<ControlesReglements>(`${TRAITEMENT}/controles`, contexte, signal),
    enabled: plagePrete(contexte),
  });

/** Mutation qui rafraîchit ensuite toutes les pages des règlements, et leur référentiel. */
function useMutationReglements<V, R>(mutationFn: (variables: V) => Promise<R>) {
  const queryClient = useQueryClient();
  return useMutation({
    mutationFn,
    onSuccess: () =>
      Promise.all([queryClient.invalidateQueries({ queryKey: RACINE }), queryClient.invalidateQueries({ queryKey: clesReferentielReglements.racine })]),
  });
}

/** Calculer / Relancer : lecture du lot, classement et report SROT du mois, en traitement différé. */
export const useCalculerReglements = (contexte: ContexteRequetesSof, surProgression?: (t: TraitementDiffere) => void) =>
  useMutationReglements<void, CalculReglements>(() =>
    requeteApiDifferee(`${TRAITEMENT}/calculer`, { method: "POST", surProgression, contexteSof: enTetesSof(contexte) }),
  );

export const useCloturerReglements = (contexte: ContexteRequetesSof) =>
  useMutationReglements<void, SyntheseReglements>(() => ecrire(`${TRAITEMENT}/cloturer`, contexte, "POST"));

/** Décider d'un règlement à classer, ou retirer sa décision (annuler). */
export const useDecisionReglement = (contexte: ContexteRequetesSof) =>
  useMutationReglements<DecisionReglement | { annuler: number }, LigneReglement>((v) =>
    "annuler" in v
      ? ecrire(`${TRAITEMENT}/lignes/${v.annuler}/decision`, contexte, "DELETE")
      : ecrire(`${TRAITEMENT}/lignes/${v.id}/decision`, contexte, "POST", { code_srot: v.code_srot ?? "", motif_hors: v.motif_hors ?? "", commentaire: v.commentaire }),
  );
