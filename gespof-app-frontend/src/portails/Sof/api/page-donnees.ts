import { API_CONFIG } from "@/shared/config/app";
import { requeteApi } from "@/shared/lib/api";
import { INTERVALLE_SUIVI_JOB_MS } from "@/portails/Sof/lib/suivi-job";
import { SERVICE_OPERATIONS_ENDPOINTS } from "./endpoints";

export type EtapeActualisation = {
  code: string;
  libelle: string;
  pourcentage: number;
  statut: string;
};

export type PageDonneesReponse = {
  statut: "vide" | "ok" | string;
  page_code: string;
  plage: { debut: string; fin: string };
  periode_id: number | null;
  extrait_le: string | null;
  presets: string[];
  message: string | null;
  payload: Record<string, unknown> | null;
};

export type ActualisationTableau = {
  colonnes: Array<{ cle: string; libelle: string }>;
  lignes: Array<Record<string, string>>;
  total: number;
  tronque: boolean;
  resume?: {
    nouveaux: number;
    modifies: number;
    identiques: number;
    absents: number;
  };
};

export type ActualisationResultat = {
  page_code?: string;
  tableau?: ActualisationTableau;
  imports?: Array<{
    preset: string;
    libelle: string;
    nb_lignes: number;
    source: string;
    erreur?: string;
  }>;
  nb_lignes_import?: number;
  nb_lignes_metier?: number;
  ecart_total?: string;
  nb_groupes?: number;
  mois_enregistres?: number[];
};

export type ActualisationStatut = {
  id: number;
  page_code: string;
  etat: string;
  statut: string;
  progression: number;
  pourcentage: number;
  etape: string | null;
  message: string | null;
  etapes: EtapeActualisation[];
  detail_etapes: EtapeActualisation[];
  resultat?: ActualisationResultat | null;
};

export function lirePageDonnees(pageCode: string): Promise<PageDonneesReponse> {
  return requeteApi(
    `${SERVICE_OPERATIONS_ENDPOINTS.PAGES}/${encodeURIComponent(pageCode)}/donnees`,
  );
}

export function lancerActualisationPage(
  pageCode: string,
): Promise<ActualisationStatut> {
  return requeteApi(
    `${SERVICE_OPERATIONS_ENDPOINTS.PAGES}/${encodeURIComponent(pageCode)}/actualiser`,
    { method: "POST", timeoutMs: API_CONFIG.TIMEOUT_ORACLE },
  );
}

export function statutActualisationPage(
  id: number,
): Promise<ActualisationStatut> {
  return requeteApi(
    `${SERVICE_OPERATIONS_ENDPOINTS.PAGES}/actualisations/${id}`,
  );
}

export function validerActualisationPage(
  id: number,
  opts?: { force?: boolean },
): Promise<ActualisationStatut> {
  const q = opts?.force ? "?force=1" : "";
  return requeteApi(
    `${SERVICE_OPERATIONS_ENDPOINTS.PAGES}/actualisations/${id}/valider${q}`,
    { method: "POST", timeoutMs: API_CONFIG.TIMEOUT_ORACLE },
  );
}

export async function attendreActualisationPage(
  id: number,
  onProgress?: (s: ActualisationStatut) => void,
  // 2,5 s au lieu de 800 ms : 3 fois moins d'appels pendant une actualisation (le job tourne
  // dans un worker Messenger, la progression avance par étapes de plusieurs secondes).
  intervalMs = INTERVALLE_SUIVI_JOB_MS,
  timeoutMs = 45 * 60 * 1000,
): Promise<ActualisationStatut> {
  const debut = Date.now();
  let stagnantDepuis = Date.now();
  let derniereProgression = -1;
  let echecsReseau = 0;
  for (;;) {
    let s: ActualisationStatut;
    try {
      s = await statutActualisationPage(id);
      echecsReseau = 0;
    } catch (e) {
      echecsReseau += 1;
      if (echecsReseau >= 4) {
        throw e instanceof Error
          ? e
          : new Error("Serveur inaccessible pendant l’actualisation.");
      }
      await new Promise((r) => setTimeout(r, intervalMs));
      continue;
    }
    onProgress?.(s);
    const etat = String(s.etat ?? s.statut ?? "").toUpperCase();
    if (etat === "OK" || etat === "ERREUR" || etat === "A_VALIDER") {
      return s;
    }
    if (s.progression !== derniereProgression) {
      derniereProgression = s.progression;
      stagnantDepuis = Date.now();
    } else if (Date.now() - stagnantDepuis > 3 * 60 * 1000) {
      throw new Error(
        s.progression === 0
          ? "Actualisation bloquée (worker non démarré). Réessayez Actualiser."
          : "Actualisation bloquée (Oracle trop long ou worker interrompu). Réessayez Actualiser.",
      );
    }
    if (Date.now() - debut > timeoutMs) {
      throw new Error("Délai d’actualisation dépassé.");
    }
    await new Promise((r) => setTimeout(r, intervalMs));
  }
}
