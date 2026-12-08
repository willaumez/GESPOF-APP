import { requeteApi } from "@/shared/lib/api";
import { paramRelireOracle, type OptionsLectureOracle } from "@/portails/Sof/api/commun/lecture-oracle";
import { ENDPOINTS_RECETTES } from "./endpoints";
import type {
  ExtractionRapTva,
  ExtractionRemboursementsTvaDc,
  ExtractionRemboursementsTvaIg,
} from "@/portails/Sof/types/tva.interface";

const BASE = ENDPOINTS_RECETTES.TVA;

function queryPeriode(dateDebut: string, dateFin: string, opts?: OptionsLectureOracle): string {
  return new URLSearchParams({
    date_debut: dateDebut,
    date_fin: dateFin,
    ...paramRelireOracle(opts),
  }).toString();
}

export function extraireRapTva(
  dateDebut: string,
  dateFin: string,
  opts?: OptionsLectureOracle,
): Promise<ExtractionRapTva> {
  return requeteApi(`${BASE}/rap?${queryPeriode(dateDebut, dateFin, opts)}`, {
    timeoutMs: 180_000,
  });
}

export function extraireRemboursementsTvaDc(
  dateDebut: string,
  dateFin: string,
  opts?: OptionsLectureOracle,
): Promise<ExtractionRemboursementsTvaDc> {
  return requeteApi(`${BASE}/remboursements-dc?${queryPeriode(dateDebut, dateFin, opts)}`, {
    timeoutMs: 180_000,
  });
}

export function extraireRemboursementsTvaIg(
  dateDebut: string,
  dateFin: string,
  opts?: OptionsLectureOracle,
): Promise<ExtractionRemboursementsTvaIg> {
  return requeteApi(`${BASE}/remboursements-ig?${queryPeriode(dateDebut, dateFin, opts)}`, {
    timeoutMs: 180_000,
  });
}
