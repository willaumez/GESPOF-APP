import { requeteApi } from "@/shared/lib/api";
import { SERVICE_OPERATIONS_ENDPOINTS } from "./endpoints";
import type {
  AnomalieImportSof,
  ComparaisonLotsSof,
  LotImportSof,
  StatutLotImport,
} from "@/portails/Sof/types/imports.interface";

export function listerLotsImport(filtres?: {
  periode_id?: number;
  statut?: StatutLotImport | "tous";
}): Promise<{ lots: LotImportSof[] }> {
  const params = new URLSearchParams();
  if (filtres?.periode_id != null) {
    params.set("periode_id", String(filtres.periode_id));
  }
  if (filtres?.statut && filtres.statut !== "tous") {
    params.set("statut", filtres.statut);
  }
  const q = params.toString();
  return requeteApi(
    `${SERVICE_OPERATIONS_ENDPOINTS.LOTS_IMPORT}${q ? `?${q}` : ""}`,
  );
}

export function obtenirLotImport(
  id: number,
): Promise<{ lot: LotImportSof & { anomalies?: AnomalieImportSof[] } }> {
  return requeteApi(`${SERVICE_OPERATIONS_ENDPOINTS.LOTS_IMPORT}/${id}`);
}

export function listerAnomaliesLot(
  lotId: number,
): Promise<{ anomalies: AnomalieImportSof[] }> {
  return requeteApi(
    `${SERVICE_OPERATIONS_ENDPOINTS.LOTS_IMPORT}/${lotId}/anomalies`,
  );
}

export type SyntheseCompteLot = {
  compte: string;
  libelle: string;
  type: string;
  nb_lignes: number;
  montant_domf: string;
  lot_id: number;
};

export type ApercuLignesLot = {
  lot_id: number;
  format: string;
  format_libelle: string;
  colonnes: string[];
  lignes: Array<Record<string, string | number | null>>;
  total: number;
  limite: number;
  tronque: boolean;
  lot_ids?: number[];
  lots_agreges?: number;
  sql_file?: string | null;
  vue?: "totaux_comptes" | "lignes" | string;
  synthese_comptes?: SyntheseCompteLot[];
};

export function obtenirLignesLot(
  lotId: number,
  limite = 100,
): Promise<ApercuLignesLot> {
  const q = limite !== 100 ? `?limite=${limite}` : "";
  return requeteApi(
    `${SERVICE_OPERATIONS_ENDPOINTS.LOTS_IMPORT}/${lotId}/lignes${q}`,
  );
}

export function annulerLotImport(
  id: number,
  motif: string,
): Promise<{ lot: LotImportSof }> {
  return requeteApi(`${SERVICE_OPERATIONS_ENDPOINTS.LOTS_IMPORT}/${id}/annuler`, {
    method: "POST",
    body: JSON.stringify({ motif }),
  });
}

export function comparerLotsImport(
  lotIds: [number, number],
): Promise<{ comparaison: ComparaisonLotsSof }> {
  return requeteApi(`${SERVICE_OPERATIONS_ENDPOINTS.LOTS_IMPORT}/comparer`, {
    method: "POST",
    body: JSON.stringify({ lot_ids: lotIds }),
  });
}
