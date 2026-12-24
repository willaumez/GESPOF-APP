import { keepPreviousData, queryOptions, useMutation, useQueryClient } from "@tanstack/react-query";
import { requeteApi } from "@/shared/lib/api";
import { CLE_RACINE_SOF, enTetesSof, type ContexteRequetesSof } from "@/portails/Sof/api/commun/contexte-requetes";
import { clesReferentielRetenues } from "@/portails/Sof/api/referentiels/referentielRetenues";
import { ENDPOINTS_RECETTES } from "./endpoints";

/**
 * Retenues pension et CNAMGS (lignes SROT 410 et 420) : une exécution par exercice, du 1er janvier à
 * la date de fin de la barre du haut. Types, appels d'API, clés et hooks TanStack.
 */
const TRAITEMENT = `${ENDPOINTS_RECETTES.RECETTES_RETENUES}/traitement`;

export type StatutMouvement = "RETENU" | "NON_COMPTE" | "ECARTE" | "HORS_REFERENTIEL";
export type ChoixRetenue = { code: string; libelle: string };

export interface ExecutionRetenues {
  id: number;
  annee: number;
  source: string;
  source_libelle: string;
  lu_jusquau: string | null;
  /** false : la période affichée n'est pas lue jusqu'à son dernier jour. */
  periode_lue: boolean;
  /** Dernier mois clôturé ; 0 : aucun. */
  mois_cloture: number;
  extrait_le: string | null;
  extrait_par: string | null;
  reprise_le: string | null;
  cloture_le: string | null;
  cloture_par: string | null;
}

export interface AlerteRetenues {
  genre: string;
  titre: string;
  detail: string;
  nombre: number;
  montant: string;
  bloquante: boolean;
}

export interface MontantsRetenue {
  credits: string;
  debits: string;
  retenu: string;
  ajustement: string;
  montant: string;
}

export interface CompteSynthese {
  compte: string;
  libelle_ligne: string;
  ligne_srot: ChoixRetenue;
  actif: boolean;
  /** Mois de la date de fin. */
  mois: MontantsRetenue;
  /** Du 1er janvier au mois de la date de fin. */
  cumul: MontantsRetenue;
}

export interface SyntheseRetenues {
  periode: { debut: string; fin: string };
  execution: ExecutionRetenues | null;
  source: ChoixRetenue & { disponible: boolean };
  montant_retenu: ChoixRetenue;
  comptes: CompteSynthese[];
  lignes: Array<ChoixRetenue & { mois: string; cumul: string }>;
  statuts: Array<{ statut: StatutMouvement; libelle: string; nombre: number; montant: string }>;
  conservation: { lu: string; somme: string; ecart: string; equilibre: boolean };
  a_recalculer: boolean;
  alertes: AlerteRetenues[];
  message: string | null;
  /** Réponse de « Lire la source » seulement. */
  extraction?: {
    source: string;
    mouvements: number;
    ignorees: number;
    hors_referentiel: number;
    reprise: { ajustements: number; montant: string } | null;
    ecarts_srot: Array<{ code: string; mois: number; avant: string; apres: string }>;
  };
}

export interface MouvementRetenue {
  id: number;
  compte: string;
  libelle_ligne: string | null;
  d_cpta: string;
  mois: number;
  piece: string | null;
  libelle: string | null;
  debit: string | null;
  credit: string | null;
  /** Part comptée, signée ; 0 si le mouvement ne compte pas. */
  montant_retenu: string;
  statut: { code: StatutMouvement; libelle: string };
  explication: string | null;
  motif_ecart: string | null;
  decide_par: string | null;
  /** Fichier déposé d'où vient la ligne. */
  origine: string | null;
  cloture: boolean;
}

export interface PageMouvements {
  execution: ExecutionRetenues | null;
  lignes: MouvementRetenue[];
  total: number;
  montant: string;
  page: number;
  par_page: number;
  pages: number;
  options: { statuts: Array<{ valeur: string; libelle: string }>; comptes: Array<{ valeur: string; libelle: string }> };
}

export interface AjustementRetenue {
  id: number;
  compte: string;
  libelle_ligne: string;
  mois: number;
  montant: string;
  motif: string;
  origine: ChoixRetenue;
  auteur: string | null;
  modifie_le: string;
  cloture: boolean;
}

export interface Ajustements {
  execution: ExecutionRetenues | null;
  lignes: AjustementRetenue[];
  comptes: Array<{ valeur: string; libelle: string }>;
}

export interface CompteEtatSrot {
  compte: string;
  libelle_ligne: string;
  /** Douze montants FCFA : mouvements retenus + ajustement. */
  mois: string[];
  ajustements: string[];
  total: string;
}

export interface EtatSrotRetenues {
  annee: number;
  mois: number;
  execution: ExecutionRetenues | null;
  lignes: Array<ChoixRetenue & { comptes: CompteEtatSrot[]; mois: string[]; total: string }>;
  total: { mois: string[]; total: string };
}

export interface ControlesRetenues {
  annee: number;
  mois: number;
  execution: ExecutionRetenues | null;
  reversements: Array<{
    compte: string;
    libelle_ligne: string;
    ligne_srot: ChoixRetenue;
    /** Même compte dans le référentiel des correspondants : lignes où il y est aussi compté. */
    correspondants: { depenses: ChoixRetenue | null; recettes: ChoixRetenue | null };
    mois: Array<{ mois: number; retenues: string; reversements: string; reste: string }>;
  }>;
  sans_mouvement: Array<{ compte: string; mois: number }>;
  hors_referentiel: Array<{ compte: string; nombre: number; montant: string; explication: string }>;
  fiche_oracle: { disponible: boolean; message: string };
}

export type DecisionRetenues = { action: "ecarter"; ids: number[]; motif: string } | { action: "annuler"; ids: number[] } | { action: "recalculer" };

export type FiltresMouvements = Partial<Record<"compte" | "statut" | "sens" | "q" | "tri" | "ordre", string>> & {
  mois?: number;
  page?: number;
  par_page?: number;
};

export type SaisieAjustement = { compte: string; mois: number; montant: string; motif: string };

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

export const listerMouvementsRetenues = (contexte: ContexteRequetesSof, filtres: FiltresMouvements, signal?: AbortSignal): Promise<PageMouvements> =>
  lire(`${TRAITEMENT}/mouvements?${chaine(filtres)}`, contexte, signal);

// ------------------------------------------------------------------ TanStack

const RACINE = [...CLE_RACINE_SOF, "recettes", "retenues"] as const;

/** Clés : `['sof', 'recettes', 'retenues', contexte, ressource, …]`. */
export const clesRetenues = {
  racine: RACINE,
  de: (c: ContexteRequetesSof, ressource: string, filtres?: object) => [...RACINE, c, ressource, ...(filtres ? [filtres] : [])] as const,
};

const plagePrete = (c: ContexteRequetesSof) => Boolean(c.debut && c.fin);

export const optionsSyntheseRetenues = (contexte: ContexteRequetesSof) =>
  queryOptions({
    queryKey: clesRetenues.de(contexte, "synthese"),
    queryFn: ({ signal }) => lire<SyntheseRetenues>(TRAITEMENT, contexte, signal),
    enabled: plagePrete(contexte),
  });

export const optionsMouvementsRetenues = (contexte: ContexteRequetesSof, filtres: FiltresMouvements) =>
  queryOptions({
    queryKey: clesRetenues.de(contexte, "mouvements", filtres),
    queryFn: ({ signal }) => listerMouvementsRetenues(contexte, filtres, signal),
    enabled: plagePrete(contexte),
    placeholderData: keepPreviousData,
  });

export const optionsAjustementsRetenues = (contexte: ContexteRequetesSof) =>
  queryOptions({
    queryKey: clesRetenues.de(contexte, "ajustements"),
    queryFn: ({ signal }) => lire<Ajustements>(`${TRAITEMENT}/ajustements`, contexte, signal),
    enabled: plagePrete(contexte),
  });

export const optionsEtatSrotRetenues = (contexte: ContexteRequetesSof) =>
  queryOptions({
    queryKey: clesRetenues.de(contexte, "etat-srot"),
    queryFn: ({ signal }) => lire<EtatSrotRetenues>(`${TRAITEMENT}/etat-srot`, contexte, signal),
    enabled: plagePrete(contexte),
  });

export const optionsControlesRetenues = (contexte: ContexteRequetesSof) =>
  queryOptions({
    queryKey: clesRetenues.de(contexte, "controles"),
    queryFn: ({ signal }) => lire<ControlesRetenues>(`${TRAITEMENT}/controles`, contexte, signal),
    enabled: plagePrete(contexte),
  });

/** Mutation qui rafraîchit ensuite toutes les pages des retenues, et leur référentiel. */
function useMutationRetenues<V, R>(mutationFn: (variables: V) => Promise<R>) {
  const queryClient = useQueryClient();
  return useMutation({
    mutationFn,
    onSuccess: () =>
      Promise.all([
        queryClient.invalidateQueries({ queryKey: RACINE }),
        queryClient.invalidateQueries({ queryKey: clesReferentielRetenues.racine }),
      ]),
  });
}

/** Lire la source / Relancer : fiches de comptes, calcul et report SROT (quelques secondes). */
export const useExtraireRetenues = (contexte: ContexteRequetesSof) =>
  useMutationRetenues<void, SyntheseRetenues>(() => ecrire(`${TRAITEMENT}/extraire`, contexte, "POST"));

export const useCloturerRetenues = (contexte: ContexteRequetesSof) =>
  useMutationRetenues<void, SyntheseRetenues>(() => ecrire(`${TRAITEMENT}/cloturer`, contexte, "POST"));

export const useDeciderRetenues = (contexte: ContexteRequetesSof) =>
  useMutationRetenues<DecisionRetenues, { nombre: number; message: string }>((decision) => ecrire(`${TRAITEMENT}/decisions`, contexte, "POST", decision));

/** Ajouter (sans id), modifier (avec id) ou supprimer un ajustement. */
export const useAjustementRetenues = (contexte: ContexteRequetesSof) =>
  useMutationRetenues<
    { id?: number; saisie?: SaisieAjustement | Pick<SaisieAjustement, "montant" | "motif">; supprimer?: boolean },
    { id: number; message: string }
  >(({ id, saisie, supprimer }) =>
    id === undefined
      ? ecrire(`${TRAITEMENT}/ajustements`, contexte, "POST", saisie)
      : ecrire(`${TRAITEMENT}/ajustements/${id}`, contexte, supprimer ? "DELETE" : "PUT", supprimer ? undefined : saisie),
  );
