import { requeteApi } from "@/shared/lib/api";
import { ENDPOINTS_RECETTES } from "./endpoints";
import {
  envoyerFormulaire,
  type AnomalieImportSof,
  type PeriodeImportSof,
} from "../imports/import-extraction";
import type { LotImportSof } from "@/portails/Sof/types/imports.interface";

export type SensCorrespondant = "DEPENSE" | "RECETTE";

/** Ligne de la grille corr (catégorie · compte · libellé · M01…M12). */
export interface LigneGrilleCorrespondant {
  categorie: string | null;
  compte: string | null;
  libelle: string | null;
  /** 12 montants FCFA (janvier → décembre). */
  mois: string[];
  total: string;
}

export interface OngletCorrespondants {
  sens: SensCorrespondant;
  lot: LotImportSof | null;
  lignes: LigneGrilleCorrespondant[];
  anomalies: AnomalieImportSof[];
  nombre: number;
  total: string;
}

export interface EtatCorrespondantsImport {
  periode: PeriodeImportSof | null;
  source: string;
  format: string;
  colonnes: string[];
  unite_import?: string;
  onglets: Partial<Record<SensCorrespondant, OngletCorrespondants>>;
  imports?: Record<
    string,
    {
      lot_id: number;
      nb_lignes: number;
      montant_total: string;
      nb_anomalies: number;
      categories_inconnues?: string[];
    }
  >;
  /** Catégories du fichier absentes du référentiel Correspondants. */
  categories_inconnues?: string[];
  alerte_categories?: string | null;
  message: string | null;
}

export function obtenirEtatCorrespondants(params?: {
  periode_id?: number;
  sens?: SensCorrespondant;
}): Promise<EtatCorrespondantsImport> {
  const q = new URLSearchParams();
  if (params?.periode_id != null) q.set("periode_id", String(params.periode_id));
  if (params?.sens) q.set("sens", params.sens);
  const qs = q.toString();
  return requeteApi(
    `${ENDPOINTS_RECETTES.SERVICE_CORRESPONDANTS}${qs ? `?${qs}` : ""}`,
  );
}

export function importerExcelCorrespondants(params: {
  fichier: File;
  periode_id: number;
  sens?: SensCorrespondant;
}): Promise<EtatCorrespondantsImport> {
  const fd = new FormData();
  fd.append("fichier", params.fichier);
  fd.append("periode_id", String(params.periode_id));
  if (params.sens) fd.append("sens", params.sens);
  return envoyerFormulaire(
    `${ENDPOINTS_RECETTES.SERVICE_CORRESPONDANTS}/importer-excel`,
    fd,
  );
}
