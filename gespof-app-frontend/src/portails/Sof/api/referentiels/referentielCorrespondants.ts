import { CLE_RACINE_SOF } from "@/portails/Sof/api/commun/contexte-requetes";
import { requeteApi, requeteApiBlob } from "@/shared/lib/api";
import { ENDPOINTS_REFERENTIELS } from "./endpoints";
import {
  chaineCriteres,
  type ApercuImportPetrole,
  type CriteresListe,
  type LigneSrotRef,
  type ListePaginee,
  type ResultatImportPetrole,
} from "./referentielPetrole";

/**
 * API du référentiel des correspondants (Configuration › Référentiels › Correspondants) :
 * catégories, comptes et racines surveillées. Une ligne jamais utilisée se supprime ; sinon la
 * suppression est refusée (409) et on la désactive.
 */

export type RessourceCorrespondants = "categories" | "comptes" | "racines";

/** Valeur de saisie d'une ligne « Hors SROT » (dans les réponses : `code` null). */
export const HORS_SROT = "HORS_SROT";

/** Ligne SROT d'un sens. `code` null : Hors SROT, avec son motif. */
export type LigneCorrespondant = {
  code: string | null;
  libelle: string;
  motif: string | null;
  /** Ligne propre au compte, et non celle de sa catégorie. */
  exception: boolean;
};

export type CategorieCorrespondantRef = {
  id: number;
  categorie: string;
  recettes: LigneCorrespondant;
  depenses: LigneCorrespondant;
  nb_comptes: number;
  ordre: number;
  actif: boolean;
};

type CategorieLiee = { id: number; libelle: string; actif: boolean };

export type CompteCorrespondantRef = {
  compte: string;
  /** Vide pour les comptes sans libellé dans le fichier DSI. */
  libelle: string;
  inclut_sous_comptes: boolean;
  categorie: CategorieLiee;
  /** Lignes effectives. */
  recettes: LigneCorrespondant;
  depenses: LigneCorrespondant;
  /** Lignes propres au compte : null = suit la catégorie. */
  ligne_recettes_particuliere: string | null;
  ligne_depenses_particuliere: string | null;
  motif_hors_srot: string | null;
  /** Autres référentiels qui contiennent ce compte. */
  suivi_ailleurs: string[];
  actif: boolean;
};

export type RacineCorrespondantRef = {
  racine: string;
  categorie: CategorieLiee | null;
  nb_comptes: number;
  actif: boolean;
};

export type LigneParRessourceCorrespondants = {
  categories: CategorieCorrespondantRef;
  comptes: CompteCorrespondantRef;
  racines: RacineCorrespondantRef;
};

export type OptionsReferentielCorrespondants = {
  categories: CategorieLiee[];
  lignes_recettes: LigneSrotRef[];
  lignes_depenses: LigneSrotRef[];
};

const BASE = ENDPOINTS_REFERENTIELS.REFERENTIEL_CORRESPONDANTS;
const RACINE = [...CLE_RACINE_SOF, "referentiels", "correspondants"] as const;

/** Clés TanStack : `['sof', 'referentiels', 'correspondants', ressource, critères]` (hors période). */
export const clesReferentielCorrespondants = {
  racine: RACINE,
  liste: (ressource: RessourceCorrespondants, criteres: CriteresListe) => [...RACINE, ressource, criteres] as const,
  options: () => [...RACINE, "options"] as const,
};

const chemin = (ressource: RessourceCorrespondants, cle?: string) =>
  cle === undefined ? `${BASE}/${ressource}` : `${BASE}/${ressource}/${encodeURIComponent(cle)}`;

function lister<R extends RessourceCorrespondants>(
  ressource: R,
  criteres: CriteresListe,
  signal?: AbortSignal,
): Promise<ListePaginee<LigneParRessourceCorrespondants[R]>> {
  return requeteApi(`${chemin(ressource)}${chaineCriteres(criteres)}`, { signal });
}

const ecrire = <T>(url: string, method: "POST" | "PUT" | "DELETE", corps?: unknown): Promise<T> =>
  requeteApi(url, { method, ...(corps !== undefined ? { body: JSON.stringify(corps) } : {}) });

export const apiReferentielCorrespondants = {
  lister,
  creer: (ressource: RessourceCorrespondants, donnees: Record<string, unknown>): Promise<unknown> =>
    ecrire(chemin(ressource), "POST", donnees),
  modifier: (ressource: RessourceCorrespondants, cle: string, donnees: Record<string, unknown>): Promise<unknown> =>
    ecrire(chemin(ressource, cle), "PUT", donnees),
  /** Supprime une ligne jamais utilisée ; sinon ErreurApi 409 avec le motif. */
  supprimer: (ressource: RessourceCorrespondants, cle: string): Promise<unknown> => ecrire(chemin(ressource, cle), "DELETE"),
  desactiver: (ressource: RessourceCorrespondants, cle: string): Promise<unknown> =>
    ecrire(`${chemin(ressource, cle)}/desactiver`, "POST"),
  reactiver: (ressource: RessourceCorrespondants, cle: string): Promise<unknown> =>
    ecrire(`${chemin(ressource, cle)}/reactiver`, "POST"),
  /** Excel de la liste filtrée (toutes les pages). */
  exporter: (ressource: RessourceCorrespondants, criteres: CriteresListe): Promise<Blob> =>
    requeteApiBlob(`${chemin(ressource)}/export${chaineCriteres({ ...criteres, page: undefined, par_page: undefined })}`),
  apercuImport: (ressource: RessourceCorrespondants, lignes: Array<Record<string, string>>): Promise<ApercuImportPetrole> =>
    ecrire(`${chemin(ressource)}/import/apercu`, "POST", { lignes }),
  importer: (ressource: RessourceCorrespondants, lignes: Array<Record<string, string>>): Promise<ResultatImportPetrole> =>
    ecrire(`${chemin(ressource)}/import`, "POST", { lignes }),
  options: (signal?: AbortSignal): Promise<OptionsReferentielCorrespondants> => requeteApi(`${BASE}/options`, { signal }),
  /** Libellé Oracle d'un compte (GTR.VBAL). */
  libelleOracle: async (compte: string): Promise<string> =>
    (await requeteApi<{ libelle: string }>(`${BASE}/libelle-oracle${chaineCriteres({ compte })}`)).libelle,
};
