import { API_CONFIG } from "@/shared/config/app";
import { ErreurApi, requeteApi } from "@/shared/lib/api";
import { SERVICE_OPERATIONS_ENDPOINTS } from "./endpoints";
import {
  avancerJusquaFin,
  type LancementAssurer,
  type ProgressionAssurerLot,
} from "./extractions-assurer";

export type StatutSync =
  | "frais"
  | "perime"
  | "extrait"
  | "en_cours"
  | "fige"
  | "excel"
  | "apercu"
  | "fichier"
  | "absent"
  | "erreur";

export interface PresetSync {
  preset: string;
  libelle: string;
  statut: StatutSync;
  mode: "enregistre" | "apercu";
  plage_effective: {
    debut: string;
    fin: string;
    ignore_debut_topbar: boolean;
  };
  snapshot_id: number | null;
  lot_id: number | null;
  extrait_le: string | null;
  nb_lignes: number | null;
  montant_total: string | null;
  fichier_nom: string | null;
  lancement_id: number | null;
  message: string | null;
}

export interface ReponseSync {
  presets: PresetSync[];
  plage: {
    debut: string;
    fin: string;
    periode_id: number | null;
  };
  jobs?: Array<{ lancement_id: number }>;
  attendu?: boolean;
  origine?: string;
  synchro_en_cours?: boolean;
  derniere_synchro_at?: string | null;
}

export function consulterExtractions(
  presets: string[],
): Promise<ReponseSync> {
  return requeteApi(`${SERVICE_OPERATIONS_ENDPOINTS.EXTRACTIONS}/consulter`, {
    method: "POST",
    body: JSON.stringify({ presets }),
  });
}

/**
 * @param attendre true = traite dans la requête (bouton Recharger)
 */
export function syncExtractions(
  presets: string[],
  forcer = false,
  attendre = false,
): Promise<ReponseSync> {
  return requeteApi(`${SERVICE_OPERATIONS_ENDPOINTS.EXTRACTIONS}/sync`, {
    method: "POST",
    body: JSON.stringify({ presets, forcer, attendre }),
    timeoutMs: attendre ? API_CONFIG.TIMEOUT_ORACLE : API_CONFIG.TIMEOUT,
  });
}

function pause(ms: number): Promise<void> {
  return new Promise((r) => {
    window.setTimeout(r, ms);
  });
}

/**
 * Sync forcée page par page : attendre=true côté API ; secours poll avancer si jobs restants.
 */
export async function rechargerExtractions(
  presets: string[],
  onProgress?: (p: ProgressionAssurerLot) => void,
): Promise<ReponseSync> {
  const total = presets.length;
  onProgress?.({
    preset: presets[0] ?? "",
    libelle: "Rechargement…",
    index: 0,
    total,
    pourcentage: 2,
    message: "Demande de sync Oracle",
  });

  // Un preset à la fois pour éviter les timeouts / collisions lancement.
  let dernier: ReponseSync | null = null;
  for (let i = 0; i < presets.length; i++) {
    const code = presets[i]!;
    onProgress?.({
      preset: code,
      libelle: code,
      index: i + 1,
      total,
      pourcentage: Math.round((i / Math.max(1, total)) * 100),
      message: `Preset ${i + 1} / ${total}`,
    });

    let res = await syncExtractions([code], true, true);
    dernier = res;
    const p0 = res.presets[0];

    // Secours : si encore en_cours (timeout mid-flight), avancer côté FE.
    let tours = 0;
    while (tours++ < 8) {
      const enCours = res.presets.find(
        (p) => p.statut === "en_cours" && p.lancement_id,
      );
      if (!enCours?.lancement_id) break;

      await avancerJusquaFin(enCours.lancement_id, (lan: LancementAssurer) => {
        const pctLan = Math.max(0, Math.min(100, lan.pourcentage ?? 0));
        const base = (i / Math.max(1, total)) * 100;
        const slice = (1 / Math.max(1, total)) * 100;
        onProgress?.({
          preset: code,
          libelle: p0?.libelle || code,
          index: i + 1,
          total,
          pourcentage: Math.round(base + (pctLan / 100) * slice),
          message:
            lan.elements?.find((e) => e.statut === "EN_COURS")?.message ??
            `Sync ${p0?.libelle || code}`,
        });
      });

      res = await consulterExtractions([code]);
      dernier = res;
    }

    onProgress?.({
      preset: code,
      libelle: p0?.libelle || code,
      index: i + 1,
      total,
      pourcentage: Math.round(((i + 1) / Math.max(1, total)) * 100),
      message: `Terminé ${i + 1} / ${total}`,
    });
  }

  if (!dernier) {
    throw new ErreurApi(500, "Rechargement impossible.");
  }
  await pause(50);
  return dernier;
}

/**
 * Première sync non forcée si données absentes (ouverture page vide).
 */
export async function assurerAbsentSiBesoin(
  presets: string[],
  onProgress?: (p: ProgressionAssurerLot) => void,
): Promise<ReponseSync | null> {
  const consultation = await consulterExtractions(presets);
  const absents = consultation.presets.filter((p) => p.statut === "absent");
  if (absents.length === 0) {
    // Sync déjà en cours ailleurs.
    const enCours = consultation.presets.filter(
      (p) => p.statut === "en_cours" && p.lancement_id,
    );
    if (enCours.length === 0) return consultation;

    for (const p of enCours) {
      if (!p.lancement_id) continue;
      await avancerJusquaFin(p.lancement_id, (lan) => {
        onProgress?.({
          preset: p.preset,
          libelle: p.libelle,
          index: 1,
          total: 1,
          pourcentage: Math.max(0, Math.min(100, lan.pourcentage ?? 0)),
          message: lan.elements?.find((e) => e.statut === "EN_COURS")?.message,
        });
      });
    }
    return consulterExtractions(presets);
  }

  const codes = absents.map((p) => p.preset);
  let dernier: ReponseSync | null = consultation;
  for (let i = 0; i < codes.length; i++) {
    const code = codes[i]!;
    onProgress?.({
      preset: code,
      libelle: code,
      index: i + 1,
      total: codes.length,
      pourcentage: Math.round((i / Math.max(1, codes.length)) * 90),
      message: `Chargement initial ${i + 1} / ${codes.length}`,
    });
    let res = await syncExtractions([code], false, true);
    dernier = res;
    const enCours = res.presets.find(
      (p) => p.statut === "en_cours" && p.lancement_id,
    );
    if (enCours?.lancement_id) {
      await avancerJusquaFin(enCours.lancement_id);
      res = await consulterExtractions([code]);
      dernier = res;
    }
  }
  return dernier;
}
