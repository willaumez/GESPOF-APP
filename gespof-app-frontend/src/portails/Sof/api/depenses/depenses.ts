import { requeteApi } from "@/shared/lib/api";
import { paramRelireOracle, type OptionsLectureOracle } from "@/portails/Sof/api/commun/lecture-oracle";
import { ENDPOINTS_DEPENSES } from "./endpoints";
import type {
  ExtractionEtatsLiquidation,
  ExtractionOperationsDope,
  ExtractionReglements,
} from "@/portails/Sof/types/depenses.interface";

const BASE = ENDPOINTS_DEPENSES.DEPENSES;

function queryPeriode(dateDebut: string, dateFin: string, opts?: OptionsLectureOracle): string {
  return new URLSearchParams({
    date_debut: dateDebut,
    date_fin: dateFin,
    ...paramRelireOracle(opts),
  }).toString();
}

export function extraireAvancesEtat(
  dateDebut: string,
  dateFin: string,
): Promise<ExtractionOperationsDope> {
  return requeteApi(`${BASE}/avances/etat?${queryPeriode(dateDebut, dateFin)}`, {
    timeoutMs: 180_000,
  });
}

export function extraireAvancesPoste(
  dateDebut: string,
  dateFin: string,
): Promise<ExtractionOperationsDope> {
  return requeteApi(`${BASE}/avances/poste?${queryPeriode(dateDebut, dateFin)}`, {
    timeoutMs: 180_000,
  });
}

export function extraireEtatsLiquidation(
  dateDebut: string,
  dateFin: string,
  opts?: OptionsLectureOracle,
): Promise<ExtractionEtatsLiquidation> {
  return requeteApi(`${BASE}/etats-liquidation?${queryPeriode(dateDebut, dateFin, opts)}`, {
    timeoutMs: 180_000,
  });
}

export function extraireReglements(
  dateDebut: string,
  dateFin: string,
): Promise<ExtractionReglements> {
  return requeteApi(`${BASE}/reglements?${queryPeriode(dateDebut, dateFin)}`, {
    timeoutMs: 180_000,
  });
}

export function extraireCreditsDelegues(
  dateDebut: string,
  dateFin: string,
): Promise<ExtractionOperationsDope> {
  return requeteApi(`${BASE}/credits-delegues?${queryPeriode(dateDebut, dateFin)}`, {
    timeoutMs: 180_000,
  });
}
