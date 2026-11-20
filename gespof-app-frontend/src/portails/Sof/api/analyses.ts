import { requeteApi } from "@/shared/lib/api";
import { SERVICE_OPERATIONS_ENDPOINTS } from "./endpoints";

export type AnalyseId =
  | "recettes-budgetaires"
  | "recettes-mensualisees"
  | "comparaison-n1"
  | "hors-exceptionnelles"
  | "recettes-affectees"
  | "tirages"
  | "autres-recettes"
  | "titrisation-charges";

export function obtenirAnalyse(
  analyse: AnalyseId,
  opts?: {
    exercice?: number | null;
    mois?: number | null;
    reference?: boolean;
  },
) {
  const params = new URLSearchParams();
  if (opts?.exercice) params.set("exercice", String(opts.exercice));
  if (opts?.mois) params.set("mois", String(opts.mois));
  if (opts?.reference) params.set("reference", "1");
  const q = params.toString();
  return requeteApi<{
    analyse: string;
    exercice: number;
    mois: number;
    unite: string;
    source: string;
    nb_lignes: number;
    lignes: Array<Record<string, string | number | null | boolean>>;
  }>(
    `${SERVICE_OPERATIONS_ENDPOINTS.ANALYSES}/${analyse}${q ? `?${q}` : ""}`,
  );
}
