import { CLE_RACINE_SOF } from "@/portails/Sof/api/commun/contexte-requetes";
import { requeteApi, requeteApiBlob } from "@/shared/lib/api";
import { ENDPOINTS_REFERENTIELS } from "./endpoints";
import type { ChoixRef } from "./referentielFiscal";
import { chaineCriteres, type CriteresListe, type ListePaginee } from "./referentielPetrole";

/**
 * API du référentiel « Appuis, avances et emprunts » (Configuration › Référentiels) : les lignes (source
 * du montant de chaque ligne SROT du bloc Emprunts, 83 à 89, et avance BEAC) et les bailleurs des appuis
 * budgétaires. Un élément jamais cité par la chaîne du mois se supprime ; sinon la suppression est
 * refusée (409) et on le désactive.
 */

export type RessourceAppuisEmprunts = "lignes" | "bailleurs";

/** Ligne de la Nomenclature SROT recettes du bloc Emprunts. */
export type LigneSrotAppui = { ligne_rd: number; code: string; libelle: string };

/** Ligne CodeM du modèle Imputations des dépenses manuelles. */
export type CodeMAppui = { code: string; ligne: number | null; libelle: string };

export type LigneAppuiRef = {
  id: number;
  /** null : information seulement (avance BEAC), rien n'est reporté dans la SROT. */
  ligne_srot: LigneSrotAppui | null;
  libelle_agent: string;
  alimentation: ChoixRef;
  code_m: CodeMAppui | null;
  code_m_remboursement: CodeMAppui | null;
  detail_bailleur: boolean;
  service: string;
  preset_import: string | null;
  ordre: number;
  actif: boolean;
};

export type BailleurAppuiRef = {
  id: number;
  code: string;
  libelle: string;
  ligne_imputations: { ligne: number; libelle: string } | null;
  ordre: number;
  actif: boolean;
};

export type LigneParRessourceAppuis = { lignes: LigneAppuiRef; bailleurs: BailleurAppuiRef };

export type OptionsReferentielAppuis = {
  lignes_srot: LigneSrotAppui[];
  alimentations: ChoixRef[];
  /** Lignes CodeM calculées (source d'une ligne « Calculée »). */
  lignes_calcul: ChoixRef[];
  /** Toutes les lignes CodeM (copie d'une ligne saisie, remboursement). */
  lignes_imputations: ChoixRef[];
  /** Lignes saisies du modèle Imputations, pour un bailleur. */
  lignes_bailleur: Array<{ ligne: number; libelle: string }>;
  imports: Array<{ code: string; libelle: string; page: string | null }>;
};

export type ComparaisonAncienneCorrespondance = {
  lignes: Array<{
    code_m: string;
    libelle: string;
    code_srot: string | null;
    nature: string;
    ligne_referentiel: { id: number; libelle_agent: string; actif: boolean } | null;
    identique: boolean;
    constat: string;
  }>;
  identiques: number;
  differences: number;
};

const BASE = ENDPOINTS_REFERENTIELS.REFERENTIEL_APPUIS_EMPRUNTS;
const RACINE = [...CLE_RACINE_SOF, "referentiels", "appuis-emprunts"] as const;

/** Clés TanStack : `['sof', 'referentiels', 'appuis-emprunts', ressource, critères]` (hors période). */
export const clesReferentielAppuis = {
  racine: RACINE,
  liste: (ressource: RessourceAppuisEmprunts, criteres: CriteresListe) => [...RACINE, ressource, criteres] as const,
  options: () => [...RACINE, "options"] as const,
  ancienneCorrespondance: () => [...RACINE, "ancienne-correspondance"] as const,
};

const chemin = (ressource: RessourceAppuisEmprunts, cle?: string) =>
  cle === undefined ? `${BASE}/${ressource}` : `${BASE}/${ressource}/${encodeURIComponent(cle)}`;

function lister<R extends RessourceAppuisEmprunts>(
  ressource: R,
  criteres: CriteresListe,
  signal?: AbortSignal,
): Promise<ListePaginee<LigneParRessourceAppuis[R]>> {
  return requeteApi(`${chemin(ressource)}${chaineCriteres(criteres)}`, { signal });
}

const ecrire = <T>(url: string, method: "POST" | "PUT" | "DELETE", corps?: unknown): Promise<T> =>
  requeteApi(url, { method, ...(corps !== undefined ? { body: JSON.stringify(corps) } : {}) });

export const apiReferentielAppuis = {
  lister,
  creer: (ressource: RessourceAppuisEmprunts, donnees: Record<string, unknown>): Promise<unknown> => ecrire(chemin(ressource), "POST", donnees),
  modifier: (ressource: RessourceAppuisEmprunts, cle: string, donnees: Record<string, unknown>): Promise<unknown> =>
    ecrire(chemin(ressource, cle), "PUT", donnees),
  /** Supprime un élément jamais cité ; sinon ErreurApi 409 avec le motif. */
  supprimer: (ressource: RessourceAppuisEmprunts, cle: string): Promise<unknown> => ecrire(chemin(ressource, cle), "DELETE"),
  desactiver: (ressource: RessourceAppuisEmprunts, cle: string): Promise<unknown> => ecrire(`${chemin(ressource, cle)}/desactiver`, "POST"),
  reactiver: (ressource: RessourceAppuisEmprunts, cle: string): Promise<unknown> => ecrire(`${chemin(ressource, cle)}/reactiver`, "POST"),
  /** Excel de la liste filtrée (toutes les pages). */
  exporter: (ressource: RessourceAppuisEmprunts, criteres: CriteresListe): Promise<Blob> =>
    requeteApiBlob(`${chemin(ressource)}/export${chaineCriteres({ ...criteres, page: undefined, par_page: undefined })}`),
  options: (signal?: AbortSignal): Promise<OptionsReferentielAppuis> => requeteApi(`${BASE}/options`, { signal }),
  /** Ancienne correspondance en dur comparée au référentiel (vérification de la migration). */
  ancienneCorrespondance: (signal?: AbortSignal): Promise<ComparaisonAncienneCorrespondance> =>
    requeteApi(`${BASE}/ancienne-correspondance`, { signal }),
};
