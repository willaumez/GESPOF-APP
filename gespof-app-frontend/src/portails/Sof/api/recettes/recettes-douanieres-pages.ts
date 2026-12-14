import { queryOptions } from "@tanstack/react-query";
import { API_CONFIG } from "@/shared/config/app";
import { requeteApi, type OptionsLecture } from "@/shared/lib/api";
import { CLE_RACINE_SOF, type ContexteRequetesSof } from "@/portails/Sof/api/commun/contexte-requetes";
import { ENDPOINTS_RECETTES } from "./endpoints";
import type {
  LigneRapprochement,
  RapprochementPage,
} from "./recettes-petrolieres-pages";

/**
 * Recettes douanières › Rapprochement SRD/DRHP : un montant DOMF (lignes retenues par
 * « Traitement du mois ») et un montant DRHP saisi par compte, sous-totaux par type.
 */

const BASE = ENDPOINTS_RECETTES.RECETTES_DOUANIERES_PAGES;

export type { LigneRapprochement };

export interface GroupeRapprochementDouane {
  libelle: string;
  /** Code du type de compte (référentiel « Recettes douanes »). */
  type?: string;
  /** Libellé de la ligne de sous-total (ex. Total Douane à Crédit). */
  libelle_total?: string;
  lignes: LigneRapprochement[];
}

export interface RapprochementDouanePage extends RapprochementPage {
  groupes: GroupeRapprochementDouane[];
}

export function obtenirRapprochementDouane(
  periodeId?: number,
  options: OptionsLecture = {},
): Promise<RapprochementDouanePage> {
  const q =
    periodeId != null
      ? `?periode_id=${encodeURIComponent(String(periodeId))}`
      : "";
  return requeteApi(`${BASE}/rapprochement${q}`, options);
}

/** Clé : `['sof', 'recettes', 'rapprochement-douane', contexte]`. */
export const clesRapprochementDouane = {
  racine: [...CLE_RACINE_SOF, "recettes", "rapprochement-douane"] as const,
  page: (contexte: ContexteRequetesSof) =>
    [...CLE_RACINE_SOF, "recettes", "rapprochement-douane", contexte] as const,
};

export function optionsRapprochementDouane(contexte: ContexteRequetesSof) {
  return queryOptions({
    queryKey: clesRapprochementDouane.page(contexte),
    queryFn: ({ signal }) =>
      obtenirRapprochementDouane(contexte.periodeId ?? undefined, { signal }),
    enabled: contexte.periodeId != null,
  });
}

export function enregistrerLigneRapprochementDouane(donnees: {
  periode_id: number;
  cle: string;
  montant_externe?: string;
  commentaire?: string | null;
}): Promise<{ ligne: LigneRapprochement }> {
  return requeteApi(`${BASE}/rapprochement/ligne`, {
    method: "PUT",
    body: JSON.stringify(donnees),
  });
}

export function validerRapprochementDouane(
  periodeId?: number,
): Promise<RapprochementDouanePage> {
  return requeteApi(`${BASE}/rapprochement/valider`, {
    method: "POST",
    body: JSON.stringify(
      periodeId != null ? { periode_id: periodeId } : {},
    ),
  });
}

export interface LigneVueAnnuelleDouane {
  compte: string;
  libelle: string;
  type: string;
  type_libelle: string;
  montants: string[];
}

export interface GroupeVueAnnuelleDouane {
  type: string;
  type_libelle: string;
  libelle_total: string;
  lignes: LigneVueAnnuelleDouane[];
}

export interface VueAnnuelleDouanePage {
  exercice_annee: number | null;
  mois_courant: number | null;
  /** Libellés alignés sur mois_enregistres (sinon 12 mois). */
  mois_libelles: string[];
  /** Numéros de mois 1–12 déjà enregistrés (rapprochement / lots). */
  mois_enregistres?: number[];
  /** mois (string) → periode_id pour ouvrir le détail. */
  periodes_par_mois?: Record<string, number>;
  lignes: LigneVueAnnuelleDouane[];
  groupes: GroupeVueAnnuelleDouane[];
  totaux: string[];
  message: string | null;
}

export function obtenirVueAnnuelleDouane(params?: {
  periodeId?: number;
}): Promise<VueAnnuelleDouanePage> {
  const q = new URLSearchParams();
  if (params?.periodeId != null) q.set("periode_id", String(params.periodeId));
  const qs = q.toString();
  return requeteApi(`${BASE}/annuelle${qs ? `?${qs}` : ""}`);
}

export function recalculerVueAnnuelleDouane(
  periodeId?: number,
): Promise<VueAnnuelleDouanePage> {
  return requeteApi(`${BASE}/annuelle/recalculer`, {
    method: "POST",
    body: JSON.stringify(periodeId != null ? { periode_id: periodeId } : {}),
    timeoutMs: API_CONFIG.TIMEOUT_ORACLE,
  });
}
