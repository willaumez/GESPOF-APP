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
  );
}
