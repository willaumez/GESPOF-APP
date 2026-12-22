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
 * API du référentiel des retenues pension et CNAMGS (Configuration › Référentiels › Retenues pension
 * et CNAMGS) : comptes, ligne SROT de chacun, paramètres de la chaîne. Un compte jamais lu se
 * supprime ; sinon la suppression est refusée (409) et on le désactive.
 */

export type RessourceRetenues = "comptes";

export type CompteRetenueRef = {
  compte: string;
  /** Ce que l'agent lit dans les tableaux : « Régime général »… */
  libelle_ligne: string;
  /** Libellé Oracle (GTR.VBAL), vide tant qu'il n'est pas repris. */
  libelle: string;
  ligne_srot: LigneSrotRef;
  ordre: number;
  actif: boolean;
};

export type LigneParRessourceRetenues = { comptes: CompteRetenueRef };

export type OptionsReferentielRetenues = {
  /** Lignes de la Nomenclature SROT recettes alimentées par les retenues (410, 420). */
  lignes_srot: LigneSrotRef[];
  /** `disponible` faux : la chaîne ne sait pas encore lire cette source. */
  sources: Array<ChoixRef & { disponible: boolean }>;
  montants: ChoixRef[];
};

export type ParametresRetenues = {
  source_montants: string;
  montant_retenu: string;
};

const BASE = ENDPOINTS_REFERENTIELS.REFERENTIEL_RETENUES;
const RACINE = [...CLE_RACINE_SOF, "referentiels", "retenues"] as const;

/** Clés TanStack : `['sof', 'referentiels', 'retenues', ressource, critères]` (hors période). */
export const clesReferentielRetenues = {
  racine: RACINE,
  liste: (ressource: RessourceRetenues, criteres: CriteresListe) => [...RACINE, ressource, criteres] as const,
  options: () => [...RACINE, "options"] as const,
  parametres: () => [...RACINE, "parametres"] as const,
};

const chemin = (ressource: RessourceRetenues, cle?: string) =>
  cle === undefined ? `${BASE}/${ressource}` : `${BASE}/${ressource}/${encodeURIComponent(cle)}`;

function lister<R extends RessourceRetenues>(
  ressource: R,
  criteres: CriteresListe,
  signal?: AbortSignal,
): Promise<ListePaginee<LigneParRessourceRetenues[R]>> {
  return requeteApi(`${chemin(ressource)}${chaineCriteres(criteres)}`, { signal });
}

const ecrire = <T>(url: string, method: "POST" | "PUT" | "DELETE", corps?: unknown): Promise<T> =>
  requeteApi(url, { method, ...(corps !== undefined ? { body: JSON.stringify(corps) } : {}) });

export const apiReferentielRetenues = {
  lister,
  creer: (ressource: RessourceRetenues, donnees: Record<string, unknown>): Promise<unknown> => ecrire(chemin(ressource), "POST", donnees),
  modifier: (ressource: RessourceRetenues, cle: string, donnees: Record<string, unknown>): Promise<unknown> =>
    ecrire(chemin(ressource, cle), "PUT", donnees),
  /** Supprime un compte jamais lu ; sinon ErreurApi 409 avec le motif. */
  supprimer: (ressource: RessourceRetenues, cle: string): Promise<unknown> => ecrire(chemin(ressource, cle), "DELETE"),
  desactiver: (ressource: RessourceRetenues, cle: string): Promise<unknown> => ecrire(`${chemin(ressource, cle)}/desactiver`, "POST"),
  reactiver: (ressource: RessourceRetenues, cle: string): Promise<unknown> => ecrire(`${chemin(ressource, cle)}/reactiver`, "POST"),
  /** Excel de la liste filtrée (toutes les pages). */
  exporter: (ressource: RessourceRetenues, criteres: CriteresListe): Promise<Blob> =>
    requeteApiBlob(`${chemin(ressource)}/export${chaineCriteres({ ...criteres, page: undefined, par_page: undefined })}`),
  apercuImport: (ressource: RessourceRetenues, lignes: Array<Record<string, string>>): Promise<ApercuImportPetrole> =>
    ecrire(`${chemin(ressource)}/import/apercu`, "POST", { lignes }),
  importer: (ressource: RessourceRetenues, lignes: Array<Record<string, string>>): Promise<ResultatImportPetrole> =>
    ecrire(`${chemin(ressource)}/import`, "POST", { lignes }),
  options: (signal?: AbortSignal): Promise<OptionsReferentielRetenues> => requeteApi(`${BASE}/options`, { signal }),
  parametres: (signal?: AbortSignal): Promise<ParametresRetenues> => requeteApi(`${BASE}/parametres`, { signal }),
  enregistrerParametres: (donnees: Partial<ParametresRetenues>): Promise<ParametresRetenues> => ecrire(`${BASE}/parametres`, "PUT", donnees),
  /** Libellé Oracle du compte (GTR.VBAL). */
  libelleOracle: async (compte: string): Promise<string> =>
    (await requeteApi<{ libelle: string }>(`${BASE}/libelle-oracle${chaineCriteres({ compte })}`)).libelle,
};
