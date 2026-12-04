import { API_CONFIG } from "@/shared/config/app";
import { requeteApi, requeteApiBlob } from "@/shared/lib/api";
import { SERVICE_OPERATIONS_ENDPOINTS } from "./endpoints";

export type RapProduction = {
  id: number;
  exercice: number;
  type: "BRUT" | "FINAL";
  version: number;
  date_debut: string;
  date_fin: string;
  production_brut_id?: number | null;
  statut: string;
  etat_job: string;
  progression: number;
  message_job?: string | null;
  erreurs?: string[] | null;
  parametres?: Record<string, unknown>;
  totaux?: Record<string, unknown> | null;
  auteur?: string | null;
  cree_le: string;
  fichier_disponible?: boolean;
  reference?: boolean;
  extraction_xrav_at?: string | null;
  extraction_cdel_at?: string | null;
};

export function obtenirEtape1RapProduction(): Promise<Record<string, unknown>> {
  return requeteApi(`${SERVICE_OPERATIONS_ENDPOINTS.RAP_PRODUCTIONS}/etape1`);
}

export function lancerEtatBrutRap(): Promise<RapProduction> {
  return requeteApi(`${SERVICE_OPERATIONS_ENDPOINTS.RAP_PRODUCTIONS}/brut`, {
    method: "POST",
    timeoutMs: API_CONFIG.TIMEOUT_ORACLE,
  });
}

export function obtenirRapProduction(id: number): Promise<RapProduction> {
  return requeteApi(`${SERVICE_OPERATIONS_ENDPOINTS.RAP_PRODUCTIONS}/${id}`);
}

export function apercuMiseEnPageRap(
  brutId: number,
  options?: Record<string, unknown>,
): Promise<Record<string, unknown>> {
  return requeteApi(
    `${SERVICE_OPERATIONS_ENDPOINTS.RAP_PRODUCTIONS}/${brutId}/mise-en-page`,
    { method: "POST", body: JSON.stringify(options ?? {}) },
  );
}

export function lancerEtatFinalRap(
  brutId: number,
  options?: Record<string, unknown>,
): Promise<RapProduction> {
  return requeteApi(
    `${SERVICE_OPERATIONS_ENDPOINTS.RAP_PRODUCTIONS}/${brutId}/final`,
    {
      method: "POST",
      body: JSON.stringify(options ?? {}),
      timeoutMs: API_CONFIG.TIMEOUT_ORACLE,
    },
  );
}

export function historiqueRapProductions(
  exercice: number,
): Promise<{ productions: RapProduction[] }> {
  return requeteApi(
    `${SERVICE_OPERATIONS_ENDPOINTS.RAP_PRODUCTIONS}/historique?exercice=${exercice}`,
  );
}

/** Télécharge le classeur via l’API (JWT) — ne pas utiliser un `<a href>` relatif (404 SPA). */
export async function telechargerRapProduction(
  id: number,
  type: "BRUT" | "FINAL" | string = "BRUT",
): Promise<void> {
  const blob = await requeteApiBlob(
    `${SERVICE_OPERATIONS_ENDPOINTS.RAP_PRODUCTIONS}/${id}/telecharger`,
    { timeoutMs: API_CONFIG.TIMEOUT_ORACLE },
  );
  const url = URL.createObjectURL(blob);
  const a = document.createElement("a");
  a.href = url;
  a.download =
    type === "FINAL" ? `RAP_etat_final_${id}.xlsx` : `RAP_etat_brut_${id}.xlsx`;
  a.click();
  URL.revokeObjectURL(url);
}

export type RapClasseurFeuille = {
  nom: string;
  colonnes: string[];
  lignes: Array<Array<string | null>>;
  nb_total: number;
  tronque: boolean;
};

export type RapClasseurApercu = {
  production: RapProduction;
  fichier: string;
  feuilles: RapClasseurFeuille[];
};

export function apercuClasseurRapProduction(
  id: number,
): Promise<RapClasseurApercu> {
  return requeteApi(
    `${SERVICE_OPERATIONS_ENDPOINTS.RAP_PRODUCTIONS}/${id}/apercu`,
    { timeoutMs: API_CONFIG.TIMEOUT_ORACLE },
  );
}

export function supprimerRapProduction(
  id: number,
): Promise<{ id: number; type: string; version: number; fichier_supprime: boolean }> {
  return requeteApi(`${SERVICE_OPERATIONS_ENDPOINTS.RAP_PRODUCTIONS}/${id}`, {
    method: "DELETE",
  });
}
