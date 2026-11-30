import { envoyerFichier, requeteApi } from "@/shared/lib/api";
import { SERVICE_OPERATIONS_ENDPOINTS } from "./endpoints";

export type DepotExcelMeta = {
  id: string;
  preset: string;
  libelle: string;
  fichier_nom: string | null;
  depose_le: string | null;
  nb_lignes: number;
  periode_id: number | null;
  plage: { debut: string | null; fin: string | null };
  source: "excel_temp";
};

export function listerDepotsExcel(preset: string): Promise<{
  preset: string;
  depots: DepotExcelMeta[];
  source: string;
}> {
  return requeteApi(
    `${SERVICE_OPERATIONS_ENDPOINTS.DEPOT_EXCEL}/${encodeURIComponent(preset)}`,
  );
}

export function deposerExcel(params: {
  preset: string;
  fichier: File;
  periodeId?: number | null;
  dateDebut?: string | null;
  dateFin?: string | null;
}): Promise<DepotExcelMeta> {
  const q = new URLSearchParams();
  if (params.periodeId != null) q.set("periode_id", String(params.periodeId));
  if (params.dateDebut) q.set("date_debut", params.dateDebut);
  if (params.dateFin) q.set("date_fin", params.dateFin);
  const qs = q.toString();
  const chemin = `${SERVICE_OPERATIONS_ENDPOINTS.DEPOT_EXCEL}/${encodeURIComponent(params.preset)}${qs ? `?${qs}` : ""}`;
  return envoyerFichier<DepotExcelMeta>(chemin, params.fichier);
}
