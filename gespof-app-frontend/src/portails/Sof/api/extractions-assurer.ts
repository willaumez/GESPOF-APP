import { API_CONFIG } from "@/shared/config/app";
import { requeteApi } from "@/shared/lib/api";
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

export function avancerLancementExtraction(id: number): Promise<{
  id: number;
  statut: string;
  elements?: Array<{
    code_preset?: string;
    statut?: string;
    message?: string;
    libelle?: string;
  }>;
  index?: number;
  total?: number;
}> {
  return requeteApi(
    `${SERVICE_OPERATIONS_ENDPOINTS.EXTRACTIONS}/lancements/${id}/avancer`,
    { method: "POST", timeoutMs: API_CONFIG.TIMEOUT_ORACLE },
  );
}
