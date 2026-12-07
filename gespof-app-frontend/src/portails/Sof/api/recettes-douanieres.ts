import { requeteApi } from "@/shared/lib/api";
import { requeteApiDifferee } from "@/portails/Sof/lib/requete-differee";
import { SERVICE_OPERATIONS_ENDPOINTS } from "./endpoints";
import type {
  ExtractionCompteDouane,
  ExtractionLotDouane,
  GroupeCompteDouane,
} from "@/portails/Sof/types/recettes-douanieres.interface";

const BASE = SERVICE_OPERATIONS_ENDPOINTS.RECETTES_DOUANIERES;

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
): Promise<ExtractionLotDouane> {
  const query = new URLSearchParams({
    date_debut: dateDebut,
    date_fin: dateFin,
  });
  return requeteApiDifferee(`${BASE}/extraction/lot?${query.toString()}`);
}

export function extraireRusid(
  dateDebut: string,
  dateFin: string,
): Promise<ExtractionCompteDouane> {
  const query = new URLSearchParams({
    date_debut: dateDebut,
    date_fin: dateFin,
  });
  return requeteApiDifferee(`${BASE}/extraction/rusid?${query.toString()}`);
}
