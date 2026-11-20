import { requeteApi } from "@/shared/lib/api";
import { SERVICE_OPERATIONS_ENDPOINTS } from "./endpoints";
import type { GrilleSof } from "@/portails/Sof/types/parametrage.interface";

export type TypeDepensesManuelles =
  | "DETTE_BRUTE"
  | "RECAP_BTA_OTA"
  | "FACILITES_AGIOS"
  | "FACILITES"
  | "AGIOS"
  | "FONDS_COVID"
  | "PERSONNEL"
  | "RETENUES"
  | "IMPUTATIONS";

export function obtenirDepensesManuelles(
  exerciceAnnee: number,
  type: TypeDepensesManuelles,
) {
  return requeteApi<{ grille: GrilleSof & { lecture_seule?: boolean } }>(
    `${SERVICE_OPERATIONS_ENDPOINTS.DEPENSES_MANUELLES}/${exerciceAnnee}/${type}`,
  );
}

export function enregistrerDepensesManuelles(
  exerciceAnnee: number,
  type: TypeDepensesManuelles,
  donnees: { unite_saisie?: string; lignes: GrilleSof["lignes"] },
) {
  return requeteApi<{ grille: GrilleSof & { lecture_seule?: boolean } }>(
    `${SERVICE_OPERATIONS_ENDPOINTS.DEPENSES_MANUELLES}/${exerciceAnnee}/${type}`,
    { method: "PUT", body: JSON.stringify(donnees) },
  );
}

export function synchroniserDepensesManuelles(exerciceAnnee: number) {
  return requeteApi<{ ok: boolean; exercice_annee: number }>(
    `${SERVICE_OPERATIONS_ENDPOINTS.DEPENSES_MANUELLES}/sync/${exerciceAnnee}`,
    { method: "POST" },
  );
}
