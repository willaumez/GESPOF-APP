import { CLE_RACINE_SOF } from "@/portails/Sof/api/commun/contexte-requetes";
import { requeteApi, requeteApiBlob } from "@/shared/lib/api";
import { ENDPOINTS_REFERENTIELS } from "./endpoints";
import type { ChoixRef } from "./referentielFiscal";
import {
  chaineCriteres,
  type ApercuImportPetrole,
  type CriteresListe,
  type LigneSrotRef,
  type ListePaginee,
  type ResultatImportPetrole,
} from "./referentielPetrole";

/**
 * API du référentiel des remboursements de TVA (Configuration › Référentiels › Remboursements TVA) :
 * comptes et natures extraits, paramètres de la chaîne. Une ligne jamais utilisée se supprime ;
 * sinon la suppression est refusée (409) et on la désactive.
 */

export type RessourceTva = "comptes";

export type CompteTvaRef = {
  id: number;
  compte: string;
  /** null : opérations sans nature (règlements IG seulement). */
  table_nature: string | null;
  nature: string | null;
  libelle: string;
  role: ChoixRef;
  /** null pour les mandats DC. */
  disponibilites: ChoixRef | null;
  actif: boolean;
};

export type LigneParRessourceTva = { comptes: CompteTvaRef };

export type OptionsReferentielTva = {
  roles: ChoixRef[];
  tables: ChoixRef[];
  disponibilites: ChoixRef[];
  lignes_srot: LigneSrotRef[];
  appariements: ChoixRef[];
  rattachements: ChoixRef[];
  /** Sociétés actives cochées « Liste TVA » dans le référentiel pétrole. */
  nb_societes_tva: number;
};

export type ParametresTva = {
  appariement: string;
  ligne_srot_courants: string;
  ligne_srot_arrieres: string;
  mois_rattachement: string;
};

/** Valeur de « nature » pour les opérations sans nature. */
export const SANS_NATURE = "Sans nature";

const BASE = ENDPOINTS_REFERENTIELS.REFERENTIEL_TVA;
const RACINE = [...CLE_RACINE_SOF, "referentiels", "tva"] as const;

/** Clés TanStack : `['sof', 'referentiels', 'tva', ressource, critères]` (hors période). */
export const clesReferentielTva = {
  racine: RACINE,
  liste: (ressource: RessourceTva, criteres: CriteresListe) => [...RACINE, ressource, criteres] as const,
  options: () => [...RACINE, "options"] as const,
  parametres: () => [...RACINE, "parametres"] as const,
};

const chemin = (ressource: RessourceTva, cle?: string) =>
  cle === undefined ? `${BASE}/${ressource}` : `${BASE}/${ressource}/${encodeURIComponent(cle)}`;

function lister<R extends RessourceTva>(
  ressource: R,
  criteres: CriteresListe,
  signal?: AbortSignal,
): Promise<ListePaginee<LigneParRessourceTva[R]>> {
  return requeteApi(`${chemin(ressource)}${chaineCriteres(criteres)}`, { signal });
}

const ecrire = <T>(url: string, method: "POST" | "PUT" | "DELETE", corps?: unknown): Promise<T> =>
  requeteApi(url, { method, ...(corps !== undefined ? { body: JSON.stringify(corps) } : {}) });

export const apiReferentielTva = {
  lister,
  creer: (ressource: RessourceTva, donnees: Record<string, unknown>): Promise<unknown> => ecrire(chemin(ressource), "POST", donnees),
  modifier: (ressource: RessourceTva, cle: string, donnees: Record<string, unknown>): Promise<unknown> =>
    ecrire(chemin(ressource, cle), "PUT", donnees),
  /** Supprime une ligne jamais utilisée ; sinon ErreurApi 409 avec le motif. */
  supprimer: (ressource: RessourceTva, cle: string): Promise<unknown> => ecrire(chemin(ressource, cle), "DELETE"),
  desactiver: (ressource: RessourceTva, cle: string): Promise<unknown> => ecrire(`${chemin(ressource, cle)}/desactiver`, "POST"),
  reactiver: (ressource: RessourceTva, cle: string): Promise<unknown> => ecrire(`${chemin(ressource, cle)}/reactiver`, "POST"),
  /** Excel de la liste filtrée (toutes les pages). */
  exporter: (ressource: RessourceTva, criteres: CriteresListe): Promise<Blob> =>
    requeteApiBlob(`${chemin(ressource)}/export${chaineCriteres({ ...criteres, page: undefined, par_page: undefined })}`),
  apercuImport: (ressource: RessourceTva, lignes: Array<Record<string, string>>): Promise<ApercuImportPetrole> =>
    ecrire(`${chemin(ressource)}/import/apercu`, "POST", { lignes }),
  importer: (ressource: RessourceTva, lignes: Array<Record<string, string>>): Promise<ResultatImportPetrole> =>
    ecrire(`${chemin(ressource)}/import`, "POST", { lignes }),
  options: (signal?: AbortSignal): Promise<OptionsReferentielTva> => requeteApi(`${BASE}/options`, { signal }),
  parametres: (signal?: AbortSignal): Promise<ParametresTva> => requeteApi(`${BASE}/parametres`, { signal }),
  enregistrerParametres: (donnees: Partial<ParametresTva>): Promise<ParametresTva> => ecrire(`${BASE}/parametres`, "PUT", donnees),
  /** Libellés Oracle du compte et de la nature, lue avec sa table. */
  libelleOracle: async (valeurs: { compte: string; table?: string; nature?: string }): Promise<string> =>
    (await requeteApi<{ libelle: string }>(`${BASE}/libelle-oracle${chaineCriteres(valeurs)}`)).libelle,
};
