import { queryOptions } from "@tanstack/react-query";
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
 * API du référentiel des recettes douanes (Configuration › Référentiels › Recettes douanes).
 * Deux listes : types de comptes, comptes. Un compte ou un type jamais utilisé se supprime ;
 * sinon la suppression est refusée (409) et on le désactive.
 */

export type RessourceDouane = "types" | "comptes";

/** Mode de récupération dans Oracle (pas la nature de recette C_NAT). */
export type NatureDouaneRef = { code: "HORS_RUSID" | "RUSID"; libelle: string };

export type TypeCompteDouaneRef = {
  code: string;
  libelle: string;
  libelle_total: string;
  nature: NatureDouaneRef | null;
  bancaire_seulement: boolean;
  ligne_srot: LigneSrotRef | null;
  prefixe_controle: string | null;
  nb_comptes: number;
  ordre: number;
  actif: boolean;
};

export type CompteDouaneRef = {
  id: number;
  compte: string;
  libelle: string;
  type: {
    code: string;
    libelle: string;
    /** Libellé de la ligne de total du type (ex. « Total Douane à Crédit »). */
    libelle_total?: string;
    ordre: number;
    actif: boolean;
  } | null;
  nature: NatureDouaneRef | null;
  ligne_srot: LigneSrotRef | null;
  bancaire_seulement: boolean;
  ordre: number;
  actif: boolean;
};

export type LigneParRessourceDouane = {
  types: TypeCompteDouaneRef;
  comptes: CompteDouaneRef;
};

export type OptionsReferentielDouane = {
  types: Array<{ code: string; libelle: string; nature: string; bancaire_seulement: boolean; actif: boolean }>;
  natures: Array<{ code: string; libelle: string }>;
  lignes_srot: LigneSrotRef[];
};

const BASE = ENDPOINTS_REFERENTIELS.REFERENTIEL_DOUANE;

/** Clés TanStack : `['sof', 'referentiels', 'douane', ressource, critères]` (hors période). */
export const clesReferentielDouane = {
  racine: [...CLE_RACINE_SOF, "referentiels", "douane"] as const,
  liste: (ressource: RessourceDouane, criteres: CriteresListe) =>
    [...CLE_RACINE_SOF, "referentiels", "douane", ressource, criteres] as const,
  options: () => [...CLE_RACINE_SOF, "referentiels", "douane", "options"] as const,
};

function chemin(ressource: RessourceDouane, cle?: string): string {
  return cle === undefined ? `${BASE}/${ressource}` : `${BASE}/${ressource}/${encodeURIComponent(cle)}`;
}

function lister<R extends RessourceDouane>(
  ressource: R,
  criteres: CriteresListe,
  signal?: AbortSignal,
): Promise<ListePaginee<LigneParRessourceDouane[R]>> {
  return requeteApi(`${chemin(ressource)}${chaineCriteres(criteres)}`, { signal });
}

function creer<R extends RessourceDouane>(
  ressource: R,
  donnees: Record<string, unknown>,
): Promise<LigneParRessourceDouane[R]> {
  return requeteApi(chemin(ressource), { method: "POST", body: JSON.stringify(donnees) });
}

function modifier<R extends RessourceDouane>(
  ressource: R,
  cle: string,
  donnees: Record<string, unknown>,
): Promise<LigneParRessourceDouane[R]> {
  return requeteApi(chemin(ressource, cle), { method: "PUT", body: JSON.stringify(donnees) });
}

/** Supprime une ligne jamais utilisée ; sinon ErreurApi 409 avec le motif. */
function supprimer(ressource: RessourceDouane, cle: string): Promise<{ supprime: true }> {
  return requeteApi(chemin(ressource, cle), { method: "DELETE" });
}

/** Statut inactif : plus extrait, sur aucune période. */
function desactiver<R extends RessourceDouane>(ressource: R, cle: string): Promise<LigneParRessourceDouane[R]> {
  return requeteApi(`${chemin(ressource, cle)}/desactiver`, { method: "POST" });
}

function reactiver<R extends RessourceDouane>(ressource: R, cle: string): Promise<LigneParRessourceDouane[R]> {
  return requeteApi(`${chemin(ressource, cle)}/reactiver`, { method: "POST" });
}

/** Excel de la liste filtrée (toutes les pages). */
function exporter(ressource: RessourceDouane, criteres: CriteresListe): Promise<Blob> {
  const filtres = { ...criteres };
  delete filtres.page;
  delete filtres.par_page;
  return requeteApiBlob(`${chemin(ressource)}/export${chaineCriteres(filtres)}`);
}

function apercuImport(
  ressource: RessourceDouane,
  lignes: Array<Record<string, string>>,
): Promise<ApercuImportPetrole> {
  return requeteApi(`${chemin(ressource)}/import/apercu`, { method: "POST", body: JSON.stringify({ lignes }) });
}

function importer(
  ressource: RessourceDouane,
  lignes: Array<Record<string, string>>,
): Promise<ResultatImportPetrole> {
  return requeteApi(`${chemin(ressource)}/import`, { method: "POST", body: JSON.stringify({ lignes }) });
}

function options(signal?: AbortSignal): Promise<OptionsReferentielDouane> {
  return requeteApi(`${BASE}/options`, { signal });
}

export const apiReferentielDouane = {
  lister,
  creer,
  modifier,
  supprimer,
  desactiver,
  reactiver,
  exporter,
  apercuImport,
  importer,
  options,
};

/** Tous les comptes actifs (une trentaine), triés par type puis par ordre. */
export function optionsComptesDouaneActifs() {
  const criteres: CriteresListe = { statut: "actifs", par_page: 100 };
  return queryOptions({
    queryKey: clesReferentielDouane.liste("comptes", criteres),
    queryFn: ({ signal }) => lister("comptes", criteres, signal),
  });
}
