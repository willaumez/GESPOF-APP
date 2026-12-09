import { API_CONFIG } from "@/shared/config/app";
import { requeteApi, type OptionsLecture } from "@/shared/lib/api";
import { INTERVALLE_SUIVI_JOB_MS } from "@/portails/Sof/lib/suivi-job";
import { ENDPOINTS_COMMUN } from "./endpoints";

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
  /** Pages à onglets (ex. Situation des RAP) : un tableau de comparaison par onglet. */
  tableaux?: Array<{
    cle: string;
    libelle: string;
    tableau: ActualisationTableau;
  }>;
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

export function lirePageDonnees(
  pageCode: string,
  options?: OptionsLecture,
): Promise<PageDonneesReponse> {
  return requeteApi(
    `${ENDPOINTS_COMMUN.PAGES}/${encodeURIComponent(pageCode)}/donnees`,
    options,
  );
}

/**
 * Lance Actualiser. Par défaut, une lecture Oracle de moins de 30 min (préchargement en
 * arrière-plan, autre page) est réutilisée ; `relireOracle` relit Oracle pour chaque source.
 */
export function lancerActualisationPage(
  pageCode: string,
  opts?: { relireOracle?: boolean },
): Promise<ActualisationStatut> {
  const q = opts?.relireOracle ? "?relire_oracle=1" : "";
  return requeteApi(
    `${ENDPOINTS_COMMUN.PAGES}/${encodeURIComponent(pageCode)}/actualiser${q}`,
    { method: "POST", timeoutMs: API_CONFIG.TIMEOUT_ORACLE },
  );
}

export function statutActualisationPage(
  id: number,
): Promise<ActualisationStatut> {
  return requeteApi(
    `${ENDPOINTS_COMMUN.PAGES}/actualisations/${id}`,
  );
}

export function validerActualisationPage(
  id: number,
  opts?: { force?: boolean },
): Promise<ActualisationStatut> {
  const q = opts?.force ? "?force=1" : "";
  return requeteApi(
    `${ENDPOINTS_COMMUN.PAGES}/actualisations/${id}/valider${q}`,
    { method: "POST", timeoutMs: API_CONFIG.TIMEOUT_ORACLE },
  );
}

/**
 * Une lecture Oracle ne fait pas bouger la progression pendant plusieurs minutes. Le serveur
 * déclare lui-même le job bloqué (20 min par étape) : ce seuil n'est qu'un filet au-delà.
 */
const STAGNATION_MAX_MS = 21 * 60 * 1000;

export async function attendreActualisationPage(
  id: number,
  onProgress?: (s: ActualisationStatut) => void,
  // 2,5 s au lieu de 800 ms : 3 fois moins d'appels pendant une actualisation (le job tourne
  // dans un worker Messenger, la progression avance par étapes de plusieurs secondes).
  intervalMs = INTERVALLE_SUIVI_JOB_MS,
  timeoutMs = 60 * 60 * 1000,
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
    } else if (Date.now() - stagnantDepuis > STAGNATION_MAX_MS) {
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
