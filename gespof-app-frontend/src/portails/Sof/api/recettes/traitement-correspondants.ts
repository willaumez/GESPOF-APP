import { keepPreviousData, queryOptions, useMutation, useQueryClient } from "@tanstack/react-query";
import { requeteApi } from "@/shared/lib/api";
import { CLE_RACINE_SOF, enTetesSof, type ContexteRequetesSof } from "@/portails/Sof/api/commun/contexte-requetes";
import { clesReferentielCorrespondants } from "@/portails/Sof/api/referentiels/referentielCorrespondants";
import { requeteApiDifferee, type TraitementDiffere } from "@/portails/Sof/lib/requete-differee";
import { ENDPOINTS_RECETTES } from "./endpoints";

/**
 * Correspondants, recettes et dépenses : une exécution par exercice, du 1er janvier à la date de fin
 * de la barre du haut. Types, appels d'API, clés et hooks TanStack.
 */
const TRAITEMENT = `${ENDPOINTS_RECETTES.RECETTES_CORRESPONDANTS}/traitement`;

export type SensCompte = "RECETTE" | "DEPENSE";
export type StatutMontant = "RETENU" | "HORS_SROT" | "SUIVI_AILLEURS" | "A_CLASSER" | "ECARTE";
export type SourceMontants = "ORACLE" | "DSI";

export interface ExecutionCorrespondants {
  id: number;
  annee: number;
  source: SourceMontants;
  source_libelle: string;
  mois_lus: Array<{ mois: number; jusquau: string }>;
  /** false : le mois de la barre du haut manque ou n'est lu qu'en partie. */
  mois_affiche_lu: boolean;
  /** Dernier mois clôturé ; 0 : aucun. */
  mois_cloture: number;
  extrait_le: string | null;
  extrait_par: string | null;
  cloture_le: string | null;
  cloture_par: string | null;
}

export interface AlerteCorrespondants {
  genre: string;
  titre: string;
  detail: string;
  nombre: number;
  montant: string;
  bloquante: boolean;
}

export interface SyntheseSens {
  sens: SensCompte;
  libelle: string;
  extrait: string;
  statuts: Array<{ statut: StatutMontant; libelle: string; comptes: number; nombre: number; montant: string }>;
  conservation: { extrait: string; somme: string; ecart: string; equilibre: boolean };
}

export interface SyntheseCorrespondants {
  periode: { debut: string; fin: string };
  execution: ExecutionCorrespondants | null;
  /** Source choisie dans les réglages ; `execution.source` est celle de la dernière extraction. */
  source: SourceMontants;
  sens: SyntheseSens[];
  a_recalculer: boolean;
  alertes: AlerteCorrespondants[];
  message: string | null;
  /** Réponse de « Extraire » seulement. */
  extraction?: {
    source: SourceMontants;
    mois_lus: number[];
    operations: number;
    ecarts_srot: Array<{ sens: SensCompte; code: string; mois: number; avant: string; apres: string }>;
  };
}

export interface LigneSrotCorrespondants {
  code: string;
  libelle: string;
}

/** Montant d'un compte, pour un mois et un sens. */
export interface MontantCompte {
  id: number;
  sens: SensCompte;
  compte: string;
  libelle: string;
  categorie: string | null;
  mois: number;
  montant: string;
  /** Opérations Oracle additionnées. */
  nb_lignes: number;
  ligne_srot: LigneSrotCorrespondants | null;
  statut: { code: StatutMontant; libelle: string };
  /** Motif hors SROT, ou référentiel qui suit déjà le compte. */
  explication: string | null;
  motif_ecart: string | null;
  decide_par: string | null;
  cloture: boolean;
}

interface Pages {
  total: number;
  montant: string;
  page: number;
  par_page: number;
  pages: number;
}

export interface PageMontants extends Pages {
  execution: ExecutionCorrespondants | null;
  lignes: MontantCompte[];
  options: {
    statuts: Array<{ valeur: string; libelle: string }>;
    categories: string[];
    lignes_recettes: LigneSrotCorrespondants[];
    lignes_depenses: LigneSrotCorrespondants[];
  };
}

export interface OperationCompte {
  poste: string | null;
  date_comptable: string | null;
  numero_reglement: string | null;
  ligne: string | number | null;
  matricule: string | null;
  libelle: string | null;
  nature: string | null;
  montant: string;
  disponibilite: string | null;
  mode_reglement: string | null;
}

export interface PageOperations extends Pages {
  compte: string;
  mois: number;
  sens: SensCompte;
  lignes: OperationCompte[];
}

export interface CompteAClasser {
  compte: string;
  libelle: string;
  racine: string;
  categorie_proposee: { id: number; libelle: string } | null;
  recettes: string;
  depenses: string;
}

export interface ComptesAClasser {
  lignes: CompteAClasser[];
  categories: Array<{ id: number; libelle: string }>;
}

export interface LigneEtatSrot extends LigneSrotCorrespondants {
  /** Douze montants FCFA. */
  mois: string[];
  total: string;
}

export interface LigneHorsSrot {
  categorie: string | null;
  motif: string | null;
  mois: string[];
  total: string;
}

export interface EtatSensSrot {
  sens: SensCompte;
  /** Lignes de la nomenclature, y compris sans montant. */
  lignes: LigneEtatSrot[];
  total: { mois: string[]; total: string };
  hors_srot: LigneHorsSrot[];
}

export interface EtatSrotCorrespondants {
  annee: number;
  mois: number;
  execution: ExecutionCorrespondants | null;
  etats: EtatSensSrot[];
}

export interface EcartLigneDsi {
  sens: SensCompte;
  /** Code SROT, ou « Hors SROT ». */
  ligne_srot: string;
  mois: number;
  chaine: string;
  dsi: string;
  ecart: string;
}

export interface EcartCompteDsi {
  sens: SensCompte;
  compte: string;
  mois: number;
  chaine: string | null;
  dsi: string | null;
  ecart: string;
  presence: "CHAINE" | "DSI" | "LES_DEUX";
}

export interface ControleDsi {
  annee: number;
  mois: number;
  execution: ExecutionCorrespondants | null;
  fichiers: Array<{ sens: SensCompte; fichier: string | null; importe_le: string | null }>;
  lignes: EcartLigneDsi[];
  /** Comptes en écart seulement. */
  comptes: EcartCompteDsi[];
  comptes_identiques?: number;
  categories: Array<{ compte: string; referentiel: string | null; dsi: string }>;
  message: string | null;
}

export interface ReglagesCorrespondants {
  source_montants: SourceMontants;
  sources: Array<{ valeur: SourceMontants; libelle: string }>;
}

export type DecisionCorrespondants =
  | { action: "ecarter"; ids: number[]; motif: string }
  | { action: "annuler"; ids: number[] }
  | { action: "classer" | "categorie_dsi"; compte: string; categorie: number | string }
  | { action: "recalculer" };

/** Filtres de la liste des montants ; les valeurs vides ne sont pas envoyées. */
export type FiltresMontants = Partial<
  Record<"sens" | "statut" | "ligne_srot" | "categorie" | "compte" | "q" | "tri" | "ordre", string>
> & { mois?: number; page?: number; par_page?: number };

export type CibleOperations = { compte: string; mois: number; sens: SensCompte; page: number; par_page: number };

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

const ecrire = <T>(url: string, contexte: ContexteRequetesSof, corps: object): Promise<T> =>
  requeteApi(url, { method: "POST", body: JSON.stringify(corps), contexteSof: enTetesSof(contexte) });

export const listerMontantsCorrespondants = (contexte: ContexteRequetesSof, filtres: FiltresMontants, signal?: AbortSignal): Promise<PageMontants> =>
  lire(`${TRAITEMENT}/montants?${chaine(filtres)}`, contexte, signal);

// ------------------------------------------------------------------ TanStack

const RACINE = [...CLE_RACINE_SOF, "recettes", "correspondants"] as const;

/** Clés : `['sof', 'recettes', 'correspondants', contexte, ressource, …]`. */
export const clesCorrespondants = {
  racine: RACINE,
  de: (c: ContexteRequetesSof, ressource: string, filtres?: object) => [...RACINE, c, ressource, ...(filtres ? [filtres] : [])] as const,
  reglages: () => [...RACINE, "reglages"] as const,
};

const plagePrete = (c: ContexteRequetesSof) => Boolean(c.debut && c.fin);

export const optionsSyntheseCorrespondants = (contexte: ContexteRequetesSof) =>
  queryOptions({
    queryKey: clesCorrespondants.de(contexte, "synthese"),
    queryFn: ({ signal }) => lire<SyntheseCorrespondants>(TRAITEMENT, contexte, signal),
    enabled: plagePrete(contexte),
  });

export const optionsMontantsCorrespondants = (contexte: ContexteRequetesSof, filtres: FiltresMontants) =>
  queryOptions({
    queryKey: clesCorrespondants.de(contexte, "montants", filtres),
    queryFn: ({ signal }) => listerMontantsCorrespondants(contexte, filtres, signal),
    enabled: plagePrete(contexte),
    placeholderData: keepPreviousData,
  });

export const optionsComptesAClasser = (contexte: ContexteRequetesSof) =>
  queryOptions({
    queryKey: clesCorrespondants.de(contexte, "comptes-a-classer"),
    queryFn: ({ signal }) => lire<ComptesAClasser>(`${TRAITEMENT}/comptes-a-classer`, contexte, signal),
    enabled: plagePrete(contexte),
  });

/** Un compte exact a des opérations ; une racine (« 4742- ») n'en a pas en propre. */
export const aDesOperations = (compte: string) => /^\d{4}-\d{2,3}$/.test(compte);

/** Lecture Oracle à la demande, gardée en cache par le serveur. */
export const optionsOperationsCompte = (contexte: ContexteRequetesSof, cible: CibleOperations) =>
  queryOptions({
    queryKey: clesCorrespondants.de(contexte, "operations", cible),
    queryFn: ({ signal }) => lire<PageOperations>(`${TRAITEMENT}/operations?${chaine(cible)}`, contexte, signal),
    enabled: plagePrete(contexte) && aDesOperations(cible.compte),
    placeholderData: keepPreviousData,
  });

export const optionsEtatSrotCorrespondants = (contexte: ContexteRequetesSof) =>
  queryOptions({
    queryKey: clesCorrespondants.de(contexte, "etat-srot"),
    queryFn: ({ signal }) => lire<EtatSrotCorrespondants>(`${TRAITEMENT}/etat-srot`, contexte, signal),
    enabled: plagePrete(contexte),
  });

export const optionsControleDsi = (contexte: ContexteRequetesSof) =>
  queryOptions({
    queryKey: clesCorrespondants.de(contexte, "controle-dsi"),
    queryFn: ({ signal }) => lire<ControleDsi>(`${TRAITEMENT}/controle-dsi`, contexte, signal),
    enabled: plagePrete(contexte),
  });

export const optionsReglagesCorrespondants = () =>
  queryOptions({
    queryKey: clesCorrespondants.reglages(),
    queryFn: ({ signal }) => requeteApi<ReglagesCorrespondants>(`${TRAITEMENT}/reglages`, { signal }),
  });

/** Mutation qui rafraîchit ensuite toutes les pages des correspondants, et leur référentiel. */
function useMutationCorrespondants<V, R>(mutationFn: (variables: V) => Promise<R>) {
  const queryClient = useQueryClient();
  return useMutation({
    mutationFn,
    onSuccess: () =>
      Promise.all([
        queryClient.invalidateQueries({ queryKey: RACINE }),
        queryClient.invalidateQueries({ queryKey: clesReferentielCorrespondants.racine }),
      ]),
  });
}

/** Extraire / Relancer : lecture des mois manquants, calcul et report SROT, en traitement différé. */
export const useExtraireCorrespondants = (contexte: ContexteRequetesSof, surProgression?: (t: TraitementDiffere) => void) =>
  useMutationCorrespondants<void, SyntheseCorrespondants>(() =>
    requeteApiDifferee(`${TRAITEMENT}/extraire`, { method: "POST", surProgression, contexteSof: enTetesSof(contexte) }),
  );

export const useCloturerCorrespondants = (contexte: ContexteRequetesSof) =>
  useMutationCorrespondants<{ double_comptage_verifie: boolean }, SyntheseCorrespondants>((corps) =>
    ecrire(`${TRAITEMENT}/cloturer`, contexte, corps),
  );

export const useDeciderCorrespondants = (contexte: ContexteRequetesSof) =>
  useMutationCorrespondants<DecisionCorrespondants, { nombre: number; message: string }>((decision) =>
    ecrire(`${TRAITEMENT}/decisions`, contexte, decision),
  );

export const useEnregistrerReglagesCorrespondants = () =>
  useMutationCorrespondants<{ source_montants: SourceMontants }, ReglagesCorrespondants>((corps) =>
    requeteApi(`${TRAITEMENT}/reglages`, { method: "PUT", body: JSON.stringify(corps) }),
  );
