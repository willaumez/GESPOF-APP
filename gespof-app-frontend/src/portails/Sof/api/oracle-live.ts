import { API_CONFIG } from "@/shared/config/app";
import { requeteApi } from "@/shared/lib/api";
import { SERVICE_OPERATIONS_ENDPOINTS } from "./endpoints";

export type ReponseOracleLive = {
  preset: string;
  libelle: string;
  plage: { debut: string; fin: string };
  nombre: number;
  page: number;
  page_size: number;
  pages: number;
  lignes: Array<Record<string, unknown>>;
  source: "oracle_live";
};

export function lireOracleLive(
  preset: string,
  page = 1,
  pageSize = 50,
  force = false,
): Promise<ReponseOracleLive> {
  const q = new URLSearchParams({
    page: String(page),
    page_size: String(pageSize),
  });
  if (force) q.set("force", "1");
  return requeteApi(
    `${SERVICE_OPERATIONS_ENDPOINTS.ORACLE_LIVE}/${encodeURIComponent(preset)}?${q}`,
    { timeoutMs: API_CONFIG.TIMEOUT_ORACLE },
  );
}

/**
 * Lance plusieurs lectures Oracle en parallèle (workers PHP-FPM).
 * Remplit SofOracleLignesCache — page_size=1 suffit (cache = extraction complète).
 */
export async function prechaufferOracleLive(
  presets: string[],
  force = false,
): Promise<void> {
  const uniques = [...new Set(presets.map((p) => p.trim()).filter(Boolean))];
  if (uniques.length === 0) return;
  await Promise.all(uniques.map((p) => lireOracleLive(p, 1, 1, force)));
}
