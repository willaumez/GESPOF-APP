import { CLE_RACINE_SOF } from "@/portails/Sof/api/commun/contexte-requetes";
import { requeteApi, requeteApiBlob } from "@/shared/lib/api";
import { ENDPOINTS_REFERENTIELS } from "./endpoints";

/**
 * API du référentiel des recettes pétrolières (Configuration › Référentiels › Recettes pétrolières).
 * Quatre listes : types de recettes, comptes, sociétés, sociétés par type.
 */

export type RessourcePetrole = "types" | "comptes" | "societes" | "societes-types";

export type LigneSrotRef = { code: string; libelle: string };
export type TypeResumeRef = { code: string; libelle: string; ordre: number };

export type TypeRecettePetroliereRef = {
  code: string;
  libelle: string;
  ligne_srot: LigneSrotRef | null;
  codes_beac: string[];
  nb_comptes: number;
  nb_societes: number;
  ordre: number;
  actif: boolean;
};

export type ComptePetroleRef = {
  id: number;
  compte: string;
  /** Vide = toutes les natures. */
  nature: string | null;
  /** Clé fichier = compte[-nature]. */
  fichier: string | null;
  libelle: string;
  ligne_srot: LigneSrotRef | null;
  type: TypeResumeRef | null;
  valide_du: string | null;
  valide_au: string | null;
  actif: boolean;
};

export type SocietePetroleRef = {
  matricule: string;
  nif: string | null;
  nom: string;
  societe_principale: { matricule: string; nom: string } | null;
  types_payes: Array<{ code: string; libelle: string }>;
  nb_types: number;
  liste_tva: boolean;
  actif: boolean;
};

export type SocieteTypePetroleRef = {
  id: number;
  type: TypeResumeRef;
  societe: { matricule: string; nif: string | null; nom: string };
  ordre: number;
  valide_du: string | null;
  valide_au: string | null;
  actif: boolean;
};

export type LigneParRessource = {
  types: TypeRecettePetroliereRef;
  comptes: ComptePetroleRef;
  societes: SocietePetroleRef;
  "societes-types": SocieteTypePetroleRef;
};

/** Paramètres de liste : q, page, par_page, tri, ordre et filtres de l'onglet. */
export type CriteresListe = Record<string, string | number | undefined | null>;

export type ListePaginee<T> = {
  items: T[];
  total: number;
  page: number;
  par_page: number;
  pages: number;
};

export type OptionsReferentielPetrole = {
  types: Array<{ code: string; libelle: string; actif: boolean; ligne_srot: LigneSrotRef | null }>;
  lignes_srot: LigneSrotRef[];
  societes: Array<{ matricule: string; nom: string; nif: string | null; actif: boolean }>;
};

export type ApercuImportPetrole = {
  crees: number;
  modifies: number;
  ignores: number;
  apercu: Array<Record<string, unknown>>;
};

export type ResultatImportPetrole = {
  crees: number;
  modifies: number;
  ignores: number;
  erreurs: Array<{ ligne: number; motif: string }>;
};

const BASE = ENDPOINTS_REFERENTIELS.REFERENTIEL_PETROLE;

/** Clés TanStack : `['sof', 'referentiels', 'petrole', ressource, critères]` (hors période). */
export const clesReferentielPetrole = {
  racine: [...CLE_RACINE_SOF, "referentiels", "petrole"] as const,
  ressource: (ressource: RessourcePetrole) =>
    [...CLE_RACINE_SOF, "referentiels", "petrole", ressource] as const,
  liste: (ressource: RessourcePetrole, criteres: CriteresListe) =>
    [...CLE_RACINE_SOF, "referentiels", "petrole", ressource, criteres] as const,
  options: () => [...CLE_RACINE_SOF, "referentiels", "petrole", "options"] as const,
};

/** Critères → chaîne de requête (valeurs vides omises). */
export function chaineCriteres(criteres: CriteresListe): string {
  const params = new URLSearchParams();
  for (const [cle, valeur] of Object.entries(criteres)) {
    if (valeur === undefined || valeur === null || String(valeur).trim() === "") continue;
    params.set(cle, String(valeur));
  }
  const qs = params.toString();
  return qs ? `?${qs}` : "";
}

function chemin(ressource: RessourcePetrole, cle?: string | number): string {
  return cle === undefined
    ? `${BASE}/${ressource}`
    : `${BASE}/${ressource}/${encodeURIComponent(String(cle))}`;
}

function lister<R extends RessourcePetrole>(
  ressource: R,
  criteres: CriteresListe,
  signal?: AbortSignal,
): Promise<ListePaginee<LigneParRessource[R]>> {
  return requeteApi(`${chemin(ressource)}${chaineCriteres(criteres)}`, { signal });
}

function detail<R extends RessourcePetrole>(
  ressource: R,
  cle: string | number,
  signal?: AbortSignal,
): Promise<LigneParRessource[R]> {
  return requeteApi(chemin(ressource, cle), { signal });
}

function creer<R extends RessourcePetrole>(
  ressource: R,
  donnees: Record<string, unknown>,
): Promise<LigneParRessource[R]> {
  return requeteApi(chemin(ressource), { method: "POST", body: JSON.stringify(donnees) });
}

function modifier<R extends RessourcePetrole>(
  ressource: R,
  cle: string | number,
  donnees: Record<string, unknown>,
): Promise<LigneParRessource[R]> {
  return requeteApi(chemin(ressource, cle), { method: "PUT", body: JSON.stringify(donnees) });
}

/** Désactive (statut inactif, ou fin de validité au `valideAu` inclus, aujourd'hui par défaut). */
function desactiver<R extends RessourcePetrole>(
  ressource: R,
  cle: string | number,
  valideAu?: string,
): Promise<LigneParRessource[R]> {
  return requeteApi(`${chemin(ressource, cle)}${chaineCriteres({ valide_au: valideAu })}`, {
    method: "DELETE",
  });
}

/** Réactive (statut actif, ou fin de validité levée). */
function reactiver<R extends RessourcePetrole>(
  ressource: R,
  cle: string | number,
): Promise<LigneParRessource[R]> {
  return requeteApi(`${chemin(ressource, cle)}/reactiver`, { method: "POST" });
}

/** Excel de la liste filtrée (toutes les pages). */
function exporter(ressource: RessourcePetrole, criteres: CriteresListe): Promise<Blob> {
  const filtres = { ...criteres };
  delete filtres.page;
  delete filtres.par_page;
  return requeteApiBlob(`${chemin(ressource)}/export${chaineCriteres(filtres)}`);
}

function apercuImport(
  ressource: RessourcePetrole,
  lignes: Array<Record<string, string>>,
): Promise<ApercuImportPetrole> {
  return requeteApi(`${chemin(ressource)}/import/apercu`, {
    method: "POST",
    body: JSON.stringify({ lignes }),
  });
}

function importer(
  ressource: RessourcePetrole,
  lignes: Array<Record<string, string>>,
): Promise<ResultatImportPetrole> {
  return requeteApi(`${chemin(ressource)}/import`, {
    method: "POST",
    body: JSON.stringify({ lignes }),
  });
}

function options(signal?: AbortSignal): Promise<OptionsReferentielPetrole> {
  return requeteApi(`${BASE}/options`, { signal });
}

export const apiReferentielPetrole = {
  lister,
  detail,
  creer,
  modifier,
  desactiver,
  reactiver,
  exporter,
  apercuImport,
  importer,
  options,
};
