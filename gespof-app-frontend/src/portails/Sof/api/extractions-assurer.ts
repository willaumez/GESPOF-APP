import { API_CONFIG } from "@/shared/config/app";
import { ErreurApi, requeteApi } from "@/shared/lib/api";
import { SERVICE_OPERATIONS_ENDPOINTS } from "./endpoints";

export type StatutAssurer =
  | "frais"
  | "extrait"
  | "en_cours"
  | "fige"
  | "excel"
  | "apercu"
  | "fichier"
  | "erreur";

export interface PresetAssurer {
  preset: string;
  libelle: string;
  statut: StatutAssurer;
  mode: "enregistre" | "apercu";
  plage_effective: {
    debut: string;
    fin: string;
    ignore_debut_topbar: boolean;
  };
  lot_id: number | null;
  extrait_le: string | null;
  nb_lignes: number | null;
  montant_total: string | null;
  fichier_nom: string | null;
  lancement_id: number | null;
  message: string | null;
}

export interface ReponseAssurer {
  presets: PresetAssurer[];
  plage: {
    debut: string;
    fin: string;
    periode_id: number | null;
  };
}

export type ElementLancementAssurer = {
  id?: number;
  code_preset?: string | null;
  titre?: string;
  statut?: string;
  pourcentage?: number;
  message?: string | null;
  lignes_traitees?: number | null;
};

export type LancementAssurer = {
  id: number;
  statut: string;
  pourcentage: number;
  index?: number;
  total?: number;
  elements?: ElementLancementAssurer[];
};

export type ProgressionAssurerLot = {
  preset: string;
  libelle: string;
  index: number;
  total: number;
  /** 0–100 sur le preset courant (lancement) ou estimation. */
  pourcentage: number;
  message?: string | null;
};

export function assurerExtractions(
  presets: string[],
  forcer = false,
): Promise<ReponseAssurer> {
  return requeteApi(`${SERVICE_OPERATIONS_ENDPOINTS.EXTRACTIONS}/assurer`, {
    method: "POST",
    body: JSON.stringify({ presets, forcer }),
    timeoutMs: API_CONFIG.TIMEOUT_ORACLE,
  });
}

export function avancerLancementExtraction(
  id: number,
): Promise<LancementAssurer> {
  return requeteApi(
    `${SERVICE_OPERATIONS_ENDPOINTS.EXTRACTIONS}/lancements/${id}/avancer`,
    { method: "POST", timeoutMs: API_CONFIG.TIMEOUT_ORACLE },
  );
}

export function obtenirLancementExtraction(
  id: number,
  timeoutMs = API_CONFIG.TIMEOUT,
): Promise<LancementAssurer> {
  return requeteApi(
    `${SERVICE_OPERATIONS_ENDPOINTS.EXTRACTIONS}/lancements/${id}`,
    { method: "GET", timeoutMs },
  );
}

function pause(ms: number): Promise<void> {
  return new Promise((r) => {
    window.setTimeout(r, ms);
  });
}

function estTimeout(e: unknown): boolean {
  return e instanceof ErreurApi && e.status === 408;
}

/**
 * Avance un lancement. Si le client coupe (délai), on poll le GET :
 * sous PHP mono-worker la requête avancer continue côté serveur.
 */
export async function avancerJusquaFin(
  lancementId: number,
  onTick?: (lan: LancementAssurer) => void,
): Promise<LancementAssurer> {
  let garde = 120;
  let dernier: LancementAssurer | null = null;

  while (garde-- > 0) {
    try {
      const lan = await avancerLancementExtraction(lancementId);
      dernier = lan;
      onTick?.(lan);
      if (lan.statut !== "EN_COURS") return lan;
      await pause(250);
    } catch (e) {
      if (!estTimeout(e)) throw e;
      // Client abort : le serveur peut encore extraire — attendre via GET.
      for (let i = 0; i < 90; i++) {
        await pause(2000);
        try {
          const snap = await obtenirLancementExtraction(
            lancementId,
            API_CONFIG.TIMEOUT_ORACLE,
          );
          dernier = snap;
          onTick?.(snap);
          if (snap.statut !== "EN_COURS") return snap;
        } catch (e2) {
          if (!estTimeout(e2)) throw e2;
        }
      }
      // Une reprise avancer après longue attente.
      const lan = await avancerLancementExtraction(lancementId);
      dernier = lan;
      onTick?.(lan);
      if (lan.statut !== "EN_COURS") return lan;
    }
  }

  if (dernier) return dernier;
  throw new ErreurApi(408, "Extraction trop longue. Réessayez plus tard.");
}

/**
 * Assure puis avance — **un preset à la fois** (évite les timeouts
 * en lançant 18 Oracle d'un coup depuis Fraîcheur des sources).
 */
export async function attendreAssurerExtractions(
  presets: string[],
  forcer = false,
  onProgress?: (p: ProgressionAssurerLot) => void,
): Promise<{
  ok: number;
  erreurs: Array<{ preset: string; message: string }>;
  dernier: ReponseAssurer | null;
}> {
  const erreurs: Array<{ preset: string; message: string }> = [];
  let ok = 0;
  let dernier: ReponseAssurer | null = null;
  const total = presets.length;

  for (let i = 0; i < presets.length; i++) {
    const code = presets[i]!;
    onProgress?.({
      preset: code,
      libelle: code,
      index: i + 1,
      total,
      pourcentage: Math.round(((i) / Math.max(1, total)) * 100),
      message: `Preset ${i + 1} / ${total}`,
    });

    try {
      let res = await assurerExtractions([code], forcer);
      dernier = res;
      const p0 = res.presets[0];
      const libelle = p0?.libelle || code;

      let tours = 0;
      while (tours++ < 8) {
        const enCours = res.presets.find(
          (p) => p.statut === "en_cours" && p.lancement_id,
        );
        if (!enCours?.lancement_id) break;

        await avancerJusquaFin(enCours.lancement_id, (lan) => {
          const pctLan = Math.max(0, Math.min(100, lan.pourcentage ?? 0));
          const base = (i / Math.max(1, total)) * 100;
          const slice = (1 / Math.max(1, total)) * 100;
          onProgress?.({
            preset: code,
            libelle,
            index: i + 1,
            total,
            pourcentage: Math.round(base + (pctLan / 100) * slice),
            message: lan.elements?.find((e) => e.statut === "EN_COURS")?.message
              ?? `Extraction ${libelle}`,
          });
        });

        res = await assurerExtractions([code], false);
        dernier = res;
      }

      const err = res.presets.find((p) => p.statut === "erreur");
      if (err) {
        erreurs.push({
          preset: code,
          message: err.message ?? "Erreur Oracle",
        });
      } else {
        ok += 1;
      }
    } catch (e) {
      erreurs.push({
        preset: code,
        message: e instanceof Error ? e.message : "Échec",
      });
    }

    onProgress?.({
      preset: code,
      libelle: code,
      index: i + 1,
      total,
      pourcentage: Math.round(((i + 1) / Math.max(1, total)) * 100),
      message: `Terminé ${i + 1} / ${total}`,
    });
  }

  return { ok, erreurs, dernier };
}
