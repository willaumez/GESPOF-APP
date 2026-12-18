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
 * API du référentiel des recettes fiscales (Configuration › Référentiels › Recettes fiscales) :
 * groupes de comptes, comptes, matrice RF, natures, modes de règlement et paramètres de la chaîne.
 * Une ligne jamais utilisée se supprime ; sinon la suppression est refusée (409) et on la désactive.
 */

export type RessourceFiscale = "groupes" | "comptes" | "matrice" | "natures" | "modes";

export type ChoixRef = { code: string; libelle: string };

export type GroupeFiscalRef = {
  code: string;
  libelle: string;
  role: ChoixRef;
  table_nature: string | null;
  nb_comptes: number;
  ordre: number;
  actif: boolean;
};

export type CompteFiscalRef = {
  compte: string;
  libelle: string;
  groupe: { code: string; libelle: string; actif: boolean };
  /** Rôle et table : donnés par le groupe. */
  role: ChoixRef;
  table_nature: string | null;
  exercice: ChoixRef;
  controle_contentieux: boolean;
  disponibilite_ordre: boolean;
  petroliere_probable: boolean;
  ordre: number;
  actif: boolean;
};

export type CodeRfRef = {
  code_rf: string;
  libelle: string;
  niveau: { code: "RUBRIQUE" | "SOUS_RUBRIQUE" | "DETAIL"; libelle: string };
  parent: ChoixRef | null;
  /** Ligne résolue : la sienne, sinon celle de sa sous-rubrique (`ligne_srot_heritee`). */
  ligne_srot: LigneSrotRef | null;
  ligne_srot_heritee: boolean;
  petroliere: boolean;
  validee: boolean;
  nb_natures: number;
  ordre: number;
  actif: boolean;
};

export type NatureFiscaleRef = {
  /** « table-nature » (ex. 52-81). */
  cle: string;
  table_nature: string;
  nature: string;
  libelle: string;
  code_rf: ChoixRef | null;
  /** Calculée : ligne du code RF, sinon la ligne directe. */
  ligne_srot: LigneSrotRef | null;
  ligne_srot_directe: string | null;
  petroliere: boolean;
  validee: boolean;
  actif: boolean;
};

export type ModeReglementFiscalRef = {
  code: string;
  libelle: string;
  mode_recouvrement: ChoixRef;
  prise_en_charge_transfert: boolean;
  actif: boolean;
};

export type LigneParRessourceFiscale = {
  groupes: GroupeFiscalRef;
  comptes: CompteFiscalRef;
  matrice: CodeRfRef;
  natures: NatureFiscaleRef;
  modes: ModeReglementFiscalRef;
};

export type OptionsReferentielFiscal = {
  groupes: Array<{ code: string; libelle: string; role: ChoixRef; table_nature: string | null; actif: boolean }>;
  codes_rf: Array<{
    code: string;
    libelle: string;
    niveau: "RUBRIQUE" | "SOUS_RUBRIQUE" | "DETAIL";
    ligne_srot: LigneSrotRef | null;
    petroliere: boolean;
    actif: boolean;
  }>;
  lignes_srot: LigneSrotRef[];
  roles: ChoixRef[];
  tables: ChoixRef[];
  exercices: ChoixRef[];
  niveaux: ChoixRef[];
  modes_recouvrement: ChoixRef[];
  sources_a_repartir: ChoixRef[];
};

export type ParametresFiscaux = {
  prefixe_poste_receveur: string;
  exclure_controles_contentieux: boolean;
  source_ligne_a_repartir: string;
  ligne_srot_a_repartir: string;
  code_rf_a_repartir: string;
  code_rf_disponibilite_ordre: string;
};

const BASE = ENDPOINTS_REFERENTIELS.REFERENTIEL_FISCAL;

/** Clés TanStack : `['sof', 'referentiels', 'fiscal', ressource, critères]` (hors période). */
export const clesReferentielFiscal = {
  racine: [...CLE_RACINE_SOF, "referentiels", "fiscal"] as const,
  liste: (ressource: RessourceFiscale, criteres: CriteresListe) =>
    [...CLE_RACINE_SOF, "referentiels", "fiscal", ressource, criteres] as const,
  options: () => [...CLE_RACINE_SOF, "referentiels", "fiscal", "options"] as const,
  parametres: () => [...CLE_RACINE_SOF, "referentiels", "fiscal", "parametres"] as const,
};

function chemin(ressource: RessourceFiscale, cle?: string): string {
  return cle === undefined ? `${BASE}/${ressource}` : `${BASE}/${ressource}/${encodeURIComponent(cle)}`;
}

function lister<R extends RessourceFiscale>(
  ressource: R,
  criteres: CriteresListe,
  signal?: AbortSignal,
): Promise<ListePaginee<LigneParRessourceFiscale[R]>> {
  return requeteApi(`${chemin(ressource)}${chaineCriteres(criteres)}`, { signal });
}

export const apiReferentielFiscal = {
  lister,
  creer: (ressource: RessourceFiscale, donnees: Record<string, unknown>): Promise<unknown> =>
    requeteApi(chemin(ressource), { method: "POST", body: JSON.stringify(donnees) }),
  modifier: (ressource: RessourceFiscale, cle: string, donnees: Record<string, unknown>): Promise<unknown> =>
    requeteApi(chemin(ressource, cle), { method: "PUT", body: JSON.stringify(donnees) }),
  /** Supprime une ligne jamais utilisée ; sinon ErreurApi 409 avec le motif. */
  supprimer: (ressource: RessourceFiscale, cle: string): Promise<unknown> =>
    requeteApi(chemin(ressource, cle), { method: "DELETE" }),
  desactiver: (ressource: RessourceFiscale, cle: string): Promise<unknown> =>
    requeteApi(`${chemin(ressource, cle)}/desactiver`, { method: "POST" }),
  reactiver: (ressource: RessourceFiscale, cle: string): Promise<unknown> =>
    requeteApi(`${chemin(ressource, cle)}/reactiver`, { method: "POST" }),
  /** Excel de la liste filtrée (toutes les pages). */
  exporter: (ressource: RessourceFiscale, criteres: CriteresListe): Promise<Blob> =>
    requeteApiBlob(
      `${chemin(ressource)}/export${chaineCriteres({ ...criteres, page: undefined, par_page: undefined })}`,
    ),
  apercuImport: (ressource: RessourceFiscale, lignes: Array<Record<string, string>>): Promise<ApercuImportPetrole> =>
    requeteApi(`${chemin(ressource)}/import/apercu`, { method: "POST", body: JSON.stringify({ lignes }) }),
  importer: (ressource: RessourceFiscale, lignes: Array<Record<string, string>>): Promise<ResultatImportPetrole> =>
    requeteApi(`${chemin(ressource)}/import`, { method: "POST", body: JSON.stringify({ lignes }) }),
  options: (signal?: AbortSignal): Promise<OptionsReferentielFiscal> => requeteApi(`${BASE}/options`, { signal }),
  parametres: (signal?: AbortSignal): Promise<ParametresFiscaux> => requeteApi(`${BASE}/parametres`, { signal }),
  enregistrerParametres: (donnees: Partial<ParametresFiscaux>): Promise<ParametresFiscaux> =>
    requeteApi(`${BASE}/parametres`, { method: "PUT", body: JSON.stringify(donnees) }),
  /** Libellé Oracle d'un compte, ou d'une nature dans sa table. */
  libelleOracle: async (valeurs: { compte: string } | { table: string; nature: string }): Promise<string> =>
    (await requeteApi<{ libelle: string }>(`${BASE}/libelle-oracle${chaineCriteres(valeurs)}`)).libelle,
};
