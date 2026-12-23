import { CLE_RACINE_SOF } from "@/portails/Sof/api/commun/contexte-requetes";
import { requeteApi } from "@/shared/lib/api";
import { ENDPOINTS_REFERENTIELS } from "./endpoints";

/**
 * API du référentiel « Règlements sur ordonnances » (Configuration › Référentiels) : règles de
 * classement d'un règlement, lues dans l'ordre, et colonnes comparées pour les doublons.
 */

export type ChoixReglement = { code: string; libelle: string };

export type RegleReglement = {
  id: number;
  ordre: number;
  exercice: ChoixReglement;
  titre: ChoixReglement;
  nature_condition: ChoixReglement;
  natures: string[];
  /** Catégories exclues : la règle vaut pour une catégorie qui n'en est pas. Vide : toutes. */
  categorie_autre_que: string[];
  /** Mode de règlement à partir duquel la règle vaut. Null : tous. */
  mode_minimum: number | null;
  /** Ligne SROT ; null : Hors SROT, avec son motif. */
  code_srot: string | null;
  libelle_srot: string | null;
  motif_hors: string | null;
  note: string;
  actif: boolean;
  /** La règle lue comme une phrase. */
  phrase: string;
};

export type LigneSrotReglement = { code: string; libelle: string; ligne_rd: number };

export type ReferentielReglements = {
  regles: RegleReglement[];
  doublons: { colonnes: string[] };
  options: {
    exercices: ChoixReglement[];
    titres: ChoixReglement[];
    conditions_nature: ChoixReglement[];
    lignes_srot: LigneSrotReglement[];
    motifs: string[];
  };
};

/** Corps envoyé à la création et à la modification (champs absents : inchangés). */
export type SaisieRegleReglement = {
  ordre?: string;
  exercice?: string;
  titre?: string;
  nature_condition?: string;
  natures?: string;
  categorie_autre_que?: string;
  mode_minimum?: string;
  code_srot?: string;
  motif_hors?: string;
  note?: string;
  actif?: boolean;
};

export type LigneATester = { exercice: string; titre: string; nature: string; categorie: string; mode: string };

export type ResultatTestReglement = {
  statut: "RETENU" | "HORS_SROT" | "A_CLASSER";
  code: string | null;
  libelle: string | null;
  motif: string | null;
  regle: RegleReglement | null;
};

const BASE = ENDPOINTS_REFERENTIELS.REFERENTIEL_REGLEMENTS;
const RACINE = [...CLE_RACINE_SOF, "referentiels", "reglements-ordonnances"] as const;

/** Clés TanStack : `['sof', 'referentiels', 'reglements-ordonnances']` (hors période). */
export const clesReferentielReglements = {
  racine: RACINE,
  tout: () => [...RACINE, "tout"] as const,
};

const ecrire = <T>(url: string, method: "POST" | "PUT" | "DELETE", corps?: unknown): Promise<T> =>
  requeteApi(url, { method, ...(corps !== undefined ? { body: JSON.stringify(corps) } : {}) });

export const apiReferentielReglements = {
  obtenir: (signal?: AbortSignal): Promise<ReferentielReglements> => requeteApi(BASE, { signal }),
  creer: (donnees: SaisieRegleReglement): Promise<RegleReglement> => ecrire(`${BASE}/regles`, "POST", donnees),
  modifier: (id: number, donnees: SaisieRegleReglement): Promise<RegleReglement> => ecrire(`${BASE}/regles/${id}`, "PUT", donnees),
  supprimer: (id: number): Promise<{ supprime: true }> => ecrire(`${BASE}/regles/${id}`, "DELETE"),
  tester: (ligne: LigneATester): Promise<ResultatTestReglement> => ecrire(`${BASE}/tester`, "POST", ligne),
};
