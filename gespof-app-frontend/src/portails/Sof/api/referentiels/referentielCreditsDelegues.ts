import { CLE_RACINE_SOF } from "@/portails/Sof/api/commun/contexte-requetes";
import { requeteApi } from "@/shared/lib/api";
import { ENDPOINTS_REFERENTIELS } from "./endpoints";

/**
 * API du référentiel « Crédits délégués » (Configuration › Référentiels) : exceptions par n° d'AD,
 * lignes SROT par exercice (disponibilités retenues), titre budgétaire en lecture seule.
 */

export type ChoixCreditDelegue = { code: string; libelle: string };

export type ExceptionCreditDelegue = {
  id: number;
  numero_ad: string;
  exercice: ChoixCreditDelegue;
  motif: string;
  /** N° d'AD de 10 chiffres. */
  conforme: boolean;
  cree_par: string | null;
  cree_le: string;
};

export type LigneCreditDelegue = {
  exercice: ChoixCreditDelegue;
  code_srot: string;
  libelle_srot: string | null;
  /** Disponibilités retenues (N, B, R). */
  disponibilites: string[];
  motif_hors: string;
};

export type ReferentielCreditsDelegues = {
  exercice: { annee: number; prefixe_ad: number } | null;
  ad_non_conforme: { chiffres: number; exercice_propose: ChoixCreditDelegue };
  exceptions: ExceptionCreditDelegue[];
  lignes: LigneCreditDelegue[];
  titres: Array<{ grandes_natures: string; titre: string; libelle: string }>;
  options: {
    exercices: ChoixCreditDelegue[];
    disponibilites: ChoixCreditDelegue[];
    lignes_srot: Array<{ code: string; libelle: string; ligne_rd: number }>;
  };
};

export type SaisieExceptionCreditDelegue = { numero_ad?: string; exercice?: string; motif?: string };
export type SaisieLigneCreditDelegue = { code_srot?: string; disponibilites?: string[]; motif_hors?: string };

const BASE = ENDPOINTS_REFERENTIELS.REFERENTIEL_CREDITS_DELEGUES;
const RACINE = [...CLE_RACINE_SOF, "referentiels", "credits-delegues"] as const;

/** Clés TanStack : `['sof', 'referentiels', 'credits-delegues', annee]` (hors période). */
export const clesReferentielCreditsDelegues = {
  racine: RACINE,
  tout: (annee: number | null) => [...RACINE, annee] as const,
};

const ecrire = <T>(url: string, method: "POST" | "PUT" | "DELETE", corps?: unknown): Promise<T> =>
  requeteApi(url, { method, ...(corps !== undefined ? { body: JSON.stringify(corps) } : {}) });

export const apiReferentielCreditsDelegues = {
  obtenir: (annee: number | null, signal?: AbortSignal): Promise<ReferentielCreditsDelegues> =>
    requeteApi(annee !== null ? `${BASE}?annee=${annee}` : BASE, { signal }),
  creerException: (donnees: SaisieExceptionCreditDelegue): Promise<ExceptionCreditDelegue> => ecrire(`${BASE}/exceptions`, "POST", donnees),
  modifierException: (id: number, donnees: SaisieExceptionCreditDelegue): Promise<ExceptionCreditDelegue> => ecrire(`${BASE}/exceptions/${id}`, "PUT", donnees),
  supprimerException: (id: number): Promise<{ supprime: true }> => ecrire(`${BASE}/exceptions/${id}`, "DELETE"),
  modifierLigne: (exercice: string, donnees: SaisieLigneCreditDelegue): Promise<LigneCreditDelegue> => ecrire(`${BASE}/lignes/${exercice}`, "PUT", donnees),
};
