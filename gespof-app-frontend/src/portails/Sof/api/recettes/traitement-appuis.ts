import { keepPreviousData, queryOptions, useMutation, useQueryClient } from "@tanstack/react-query";
import { requeteApi } from "@/shared/lib/api";
import { CLE_RACINE_SOF, enTetesSof, type ContexteRequetesSof } from "@/portails/Sof/api/commun/contexte-requetes";
import { clesReferentielAppuis } from "@/portails/Sof/api/referentiels/referentielAppuisEmprunts";
import { ENDPOINTS_RECETTES } from "./endpoints";

/**
 * Appuis, avances et emprunts (lignes SROT 83 à 89) : une exécution par exercice ; le mois est celui
 * de la date de fin de la barre du haut. Types, appels d'API, clés et hooks TanStack.
 */
const TRAITEMENT = `${ENDPOINTS_RECETTES.RECETTES_APPUIS_EMPRUNTS}/traitement`;

export type StatutSourceAppui = "RECU" | "NEANT" | "MANQUANT";
export type ChoixAppui = { code: string; libelle: string };
export type LigneSrotAppuiCode = { ligne_rd: number; code: string; libelle?: string };
export type CodeMAppuiRef = { code: string; ligne: number | null; libelle: string };

export interface ExecutionAppuis {
  calcule_le: string | null;
  calcule_par: string | null;
  reprise_le: string | null;
  /** Dernier mois clôturé ; 0 : aucun. */
  mois_cloture: number;
  cloture_le: string | null;
  cloture_par: string | null;
}

export interface SourceDuMois {
  ligne: {
    id: number;
    libelle_agent: string;
    ligne_srot: LigneSrotAppuiCode | null;
    alimentation: ChoixAppui;
    code_m: CodeMAppuiRef | null;
    detail_bailleur: boolean;
    service: string;
    /** Import de l'état du service, et grille des dépenses manuelles où se saisit le montant. */
    import: { code: string; libelle: string; page: string | null; grille: { libelle: string; page: string } | null } | null;
  };
  mois: number;
  statut: StatutSourceAppui;
  libelle_statut: string;
  origine: { genre: "IMPORT" | "GRILLE" | "OPERATIONS" | "CONFIRMATION"; libelle: string; date: string | null } | null;
  montant: string;
  confirmation: { id: number; par: string | null; le: string } | null;
}

export interface AlerteAppuis {
  genre: string;
  titre: string;
  detail: string;
  bloquante: boolean;
}

export interface SyntheseAppuis {
  exercice: number;
  mois: number;
  libelle_mois: string;
  execution: ExecutionAppuis | null;
  mois_clos: boolean;
  a_calculer: boolean;
  sources: SourceDuMois[];
  compteurs: Record<StatutSourceAppui, number>;
  lignes_srot: Array<LigneSrotAppuiCode & { libelle_agent: string; alimentation: ChoixAppui; montant: string }>;
  total: string;
  conservation: { ok: boolean; mois: { mois: number; attendu: string; reporte: string; ecart: string } | null };
  alertes: AlerteAppuis[];
  cloture: { possible: boolean; motifs: string[] };
  /** Réponse de « Calculer » seulement. */
  calcul?: {
    lignes_flechees: number;
    reprise: { operations: number; montant: string; ignorees: number } | null;
    mois_sans_periode: number[];
    ecarts_srot: Array<{ code: string; mois: number; avant: string; apres: string }>;
  };
}

export interface OperationAppui {
  id: number;
  date: string;
  mois: number;
  ligne: { id: number; libelle_agent: string; ligne_srot: { ligne_rd: number; code: string } | null };
  bailleur: ChoixAppui | null;
  reference: string;
  montant: string;
  commentaire: string | null;
  origine: ChoixAppui;
  auteur: string | null;
  modifiable: boolean;
}

export interface PageOperationsAppuis {
  items: OperationAppui[];
  total: number;
  montant: string;
  page: number;
  par_page: number;
  pages: number;
  mois: number | null;
}

export type SerieAppui = { mois: string[]; total: string };

export interface LigneEtatSrotAppui extends SerieAppui {
  id: number;
  libelle_agent: string;
  ligne_srot: LigneSrotAppuiCode | null;
  alimentation: ChoixAppui;
  code_m: CodeMAppuiRef | null;
  /** Remboursement (dépense), montré grisé pour information. */
  remboursement: (CodeMAppuiRef & SerieAppui) | null;
  bailleurs: Array<ChoixAppui & SerieAppui>;
}

export interface EtatSrotAppuis {
  exercice: number;
  jusquau: number;
  mois_cloture: number;
  unite: "FCFA";
  lignes: LigneEtatSrotAppui[];
  total: SerieAppui & { lignes_srot: number[] };
  srot: Record<string, string>;
}

export interface DetailCelluleAppui {
  ligne: { id: number; libelle_agent: string; ligne_srot: LigneSrotAppuiCode | null; alimentation: ChoixAppui; code_m: CodeMAppuiRef | null };
  mois: number;
  montant: string;
  statut: ChoixAppui;
  fige: boolean;
  composantes: Array<{ libelle: string; grille: string; cellule: string; montant: string }>;
  depots: Array<{ fichier: string; depose_le: string; page: string | null }>;
  service: string;
  operations: OperationAppui[];
}

export interface ControlesAppuis {
  exercice: number;
  jusquau: number;
  unite: "FCFA";
  flux_nets: Array<{
    id: number;
    libelle_agent: string;
    ligne_srot: LigneSrotAppuiCode | null;
    code_m: CodeMAppuiRef | null;
    code_m_remboursement: CodeMAppuiRef | null;
    emissions: SerieAppui;
    remboursements: SerieAppui;
    net: SerieAppui;
  }>;
  mois_sans_source: Array<{ id: number; libelle_agent: string; ligne_srot: LigneSrotAppuiCode | null; service: string; mois: number[] }>;
  oracle: { disponible: boolean; message: string };
}

export type SaisieOperation = { ligne: number; date: string; bailleur: string; reference: string; montant: string; commentaire: string };

export type FiltresOperations = { mois?: number | "tous"; ligne?: number; tri?: string; ordre?: string; page?: number; par_page?: number };

// ------------------------------------------------------------------ appels

function chaine(filtres: Record<string, string | number | undefined>): string {
  const q = new URLSearchParams();
  for (const [cle, valeur] of Object.entries(filtres)) {
    if (valeur !== undefined && valeur !== "") q.set(cle, String(valeur));
  }
  return q.toString();
}

const lire = <T>(url: string, contexte: ContexteRequetesSof, signal?: AbortSignal): Promise<T> =>
  requeteApi(url, { signal, contexteSof: enTetesSof(contexte) });

const ecrire = <T>(url: string, contexte: ContexteRequetesSof, method: "POST" | "PUT" | "DELETE", corps?: object): Promise<T> =>
  requeteApi(url, { method, contexteSof: enTetesSof(contexte), ...(corps ? { body: JSON.stringify(corps) } : {}) });

export const listerOperationsAppuis = (contexte: ContexteRequetesSof, filtres: FiltresOperations, signal?: AbortSignal): Promise<PageOperationsAppuis> =>
  lire(`${TRAITEMENT}/operations?${chaine(filtres)}`, contexte, signal);

// ------------------------------------------------------------------ TanStack

const RACINE = [...CLE_RACINE_SOF, "recettes", "appuis-emprunts"] as const;

/** Clés : `['sof', 'recettes', 'appuis-emprunts', contexte, ressource, …]`. */
export const clesAppuis = {
  racine: RACINE,
  de: (c: ContexteRequetesSof, ressource: string, filtres?: object) => [...RACINE, c, ressource, ...(filtres ? [filtres] : [])] as const,
};

const plagePrete = (c: ContexteRequetesSof) => Boolean(c.debut && c.fin);

export const optionsSyntheseAppuis = (contexte: ContexteRequetesSof) =>
  queryOptions({
    queryKey: clesAppuis.de(contexte, "synthese"),
    queryFn: ({ signal }) => lire<SyntheseAppuis>(TRAITEMENT, contexte, signal),
    enabled: plagePrete(contexte),
  });

export const optionsOperationsAppuis = (contexte: ContexteRequetesSof, filtres: FiltresOperations) =>
  queryOptions({
    queryKey: clesAppuis.de(contexte, "operations", filtres),
    queryFn: ({ signal }) => listerOperationsAppuis(contexte, filtres, signal),
    enabled: plagePrete(contexte),
    placeholderData: keepPreviousData,
  });

export const optionsEtatSrotAppuis = (contexte: ContexteRequetesSof) =>
  queryOptions({
    queryKey: clesAppuis.de(contexte, "etat-srot"),
    queryFn: ({ signal }) => lire<EtatSrotAppuis>(`${TRAITEMENT}/etat-srot`, contexte, signal),
    enabled: plagePrete(contexte),
  });

export const optionsDetailCelluleAppui = (contexte: ContexteRequetesSof, ligne: number, mois: number) =>
  queryOptions({
    queryKey: clesAppuis.de(contexte, "detail", { ligne, mois }),
    queryFn: ({ signal }) => lire<DetailCelluleAppui>(`${TRAITEMENT}/etat-srot/detail?${chaine({ ligne, mois })}`, contexte, signal),
    enabled: plagePrete(contexte),
  });

export const optionsControlesAppuis = (contexte: ContexteRequetesSof) =>
  queryOptions({
    queryKey: clesAppuis.de(contexte, "controles"),
    queryFn: ({ signal }) => lire<ControlesAppuis>(`${TRAITEMENT}/controles`, contexte, signal),
    enabled: plagePrete(contexte),
  });

/** Mutation qui rafraîchit ensuite toutes les pages des appuis, et leur référentiel. */
function useMutationAppuis<V, R>(mutationFn: (variables: V) => Promise<R>) {
  const queryClient = useQueryClient();
  return useMutation({
    mutationFn,
    onSuccess: () =>
      Promise.all([queryClient.invalidateQueries({ queryKey: RACINE }), queryClient.invalidateQueries({ queryKey: clesReferentielAppuis.racine })]),
  });
}

/** Calculer / Relancer : montants du mois et report SROT de l'exercice (sans Oracle, quelques secondes). */
export const useCalculerAppuis = (contexte: ContexteRequetesSof) =>
  useMutationAppuis<void, SyntheseAppuis>(() => ecrire(`${TRAITEMENT}/calculer`, contexte, "POST"));

export const useCloturerAppuis = (contexte: ContexteRequetesSof) =>
  useMutationAppuis<void, SyntheseAppuis>(() => ecrire(`${TRAITEMENT}/cloturer`, contexte, "POST"));

/** « Néant confirmé » (ligne), ou son annulation (id). */
export const useConfirmationAppuis = (contexte: ContexteRequetesSof) =>
  useMutationAppuis<{ ligne?: number; annuler?: number }, { id: number; message: string }>(({ ligne, annuler }) =>
    annuler === undefined
      ? ecrire(`${TRAITEMENT}/confirmations`, contexte, "POST", { ligne })
      : ecrire(`${TRAITEMENT}/confirmations/${annuler}`, contexte, "DELETE"),
  );

/** Ajouter (sans id), modifier (avec id) ou supprimer une opération. */
export const useOperationAppuis = (contexte: ContexteRequetesSof) =>
  useMutationAppuis<{ id?: number; saisie?: Partial<SaisieOperation>; supprimer?: boolean }, { id: number; message: string }>(({ id, saisie, supprimer }) =>
    id === undefined
      ? ecrire(`${TRAITEMENT}/operations`, contexte, "POST", saisie)
      : ecrire(`${TRAITEMENT}/operations/${id}`, contexte, supprimer ? "DELETE" : "PUT", supprimer ? undefined : saisie),
  );
