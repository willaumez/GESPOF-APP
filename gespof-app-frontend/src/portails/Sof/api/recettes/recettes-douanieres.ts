import { requeteApi } from "@/shared/lib/api";
import { requeteApiDifferee } from "@/portails/Sof/lib/requete-differee";
import { paramRelireOracle, type OptionsLectureOracle } from "@/portails/Sof/api/commun/lecture-oracle";
import { ENDPOINTS_RECETTES } from "./endpoints";
import type {
  ExtractionCompteDouane,
  ExtractionLotDouane,
  GroupeCompteDouane,
} from "@/portails/Sof/types/recettes-douanieres.interface";

const BASE = ENDPOINTS_RECETTES.RECETTES_DOUANIERES;

export function listerComptesDouane(): Promise<{ comptes: GroupeCompteDouane[] }> {
  return requeteApi(`${BASE}/comptes`);
}

export function extraireCompteDouane(
  dateDebut: string,
  dateFin: string,
  compte: string,
): Promise<ExtractionCompteDouane> {
  const query = new URLSearchParams({
    date_debut: dateDebut,
    date_fin: dateFin,
    compte,
  });
  return requeteApiDifferee(`${BASE}/extraction?${query.toString()}`);
}

export function extraireLotDouane(
  dateDebut: string,
  dateFin: string,
  opts?: OptionsLectureOracle,
): Promise<ExtractionLotDouane> {
  const query = new URLSearchParams({
    date_debut: dateDebut,
    date_fin: dateFin,
    ...paramRelireOracle(opts),
  });
  return requeteApiDifferee(`${BASE}/extraction/lot?${query.toString()}`);
}

export function extraireRusid(
  dateDebut: string,
  dateFin: string,
  opts?: OptionsLectureOracle,
): Promise<ExtractionCompteDouane> {
  const query = new URLSearchParams({
    date_debut: dateDebut,
    date_fin: dateFin,
    ...paramRelireOracle(opts),
  });
  return requeteApiDifferee(`${BASE}/extraction/rusid?${query.toString()}`);
}
