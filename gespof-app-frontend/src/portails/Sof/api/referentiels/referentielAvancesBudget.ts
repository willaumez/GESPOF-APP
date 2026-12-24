import { CLE_RACINE_SOF } from "@/portails/Sof/api/commun/contexte-requetes";
import { requeteApi } from "@/shared/lib/api";
import { ENDPOINTS_REFERENTIELS } from "./endpoints";

/**
 * API du référentiel « Avances au budget » (Configuration › Référentiels) : exercice d'une avance,
 * natures à 2 chiffres, grille du titre budgétaire (aussi pour les crédits délégués), « Tester ».
 */

export type ExerciceAvance = "EXERCICE" | "ANTERIEURE";

export type CoteNatureAvance = { code_srot: string | null; libelle_srot: string | null; motif: string | null };

export type NatureAvance = {
  id: number;
  natures: string[];
  /** « 54, 55, 57, 59 » ou « vide ». */
  libelle: string;
  exercice: CoteNatureAvance;
  anterieure: CoteNatureAvance;
  titre_budgetaire: number;
  actif: boolean;
  modifie_par: string | null;
  modifie_le: string;
};

export type TitreGrandeNature = {
  id: number;
  grandes_natures: number[];
  /** « 60, 61, 62 », « 20 à 26 », « 00 », « autre ». */
  libelle: string;
  titre_avance: { code: number; libelle: string };
  titre_credit_delegue: { code: number; libelle: string };
};

export type ReferentielAvancesBudget = {
  exercice: { annee: number; deux_chiffres: string } | null;
  familles: Array<{ compte: string; prefixe: string; lot: string }>;
  natures: NatureAvance[];
  titres: TitreGrandeNature[];
  options: {
    exercices: Array<{ code: ExerciceAvance; libelle: string }>;
    titres: Array<{ code: number; libelle: string }>;
    lignes_srot: Array<{ code: string; libelle: string; ligne_rd: number }>;
  };
};

export type ResultatTestAvance = {
  exercice: { code: ExerciceAvance; libelle: string };
  nature: number | null;
  grande_nature: number;
  titre: { code: number; libelle: string };
  source: "NATURES" | "REGLEMENTS";
  code_srot: string | null;
  libelle_srot: string | null;
  motif: string | null;
  regle: { ordre: number; phrase: string } | null;
  a_classer: boolean;
  titre_budgetaire: number;
};

export type SaisieNatureAvance = {
  natures?: string;
  code_exercice?: string;
  motif_exercice?: string;
  code_anterieure?: string;
  motif_anterieure?: string;
  titre_budgetaire?: number;
  actif?: boolean;
};

const BASE = ENDPOINTS_REFERENTIELS.REFERENTIEL_AVANCES_BUDGET;
const RACINE = [...CLE_RACINE_SOF, "referentiels", "avances-budget"] as const;

/** Clés TanStack : `['sof', 'referentiels', 'avances-budget', annee]` (hors période). */
export const clesReferentielAvancesBudget = {
  racine: RACINE,
  tout: (annee: number | null) => [...RACINE, annee] as const,
};

const ecrire = <T>(url: string, method: "POST" | "PUT" | "DELETE", corps?: unknown): Promise<T> =>
  requeteApi(url, { method, ...(corps !== undefined ? { body: JSON.stringify(corps) } : {}) });

export const apiReferentielAvancesBudget = {
  obtenir: (annee: number | null, signal?: AbortSignal): Promise<ReferentielAvancesBudget> =>
    requeteApi(annee !== null ? `${BASE}?annee=${annee}` : BASE, { signal }),
  tester: (exercice: ExerciceAvance, nature: string, signal?: AbortSignal): Promise<ResultatTestAvance> =>
    requeteApi(`${BASE}/tester?${new URLSearchParams({ exercice, nature }).toString()}`, { signal }),
  creerNature: (donnees: SaisieNatureAvance): Promise<NatureAvance> => ecrire(`${BASE}/natures`, "POST", donnees),
  modifierNature: (id: number, donnees: SaisieNatureAvance): Promise<NatureAvance> => ecrire(`${BASE}/natures/${id}`, "PUT", donnees),
  supprimerNature: (id: number): Promise<{ supprime: true }> => ecrire(`${BASE}/natures/${id}`, "DELETE"),
  modifierTitre: (id: number, donnees: { titre_avance?: number; titre_credit_delegue?: number }): Promise<TitreGrandeNature> =>
    ecrire(`${BASE}/titres/${id}`, "PUT", donnees),
};
