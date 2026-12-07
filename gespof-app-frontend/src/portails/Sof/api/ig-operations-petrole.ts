import { requeteApi } from "@/shared/lib/api";
import { requeteApiDifferee } from "@/portails/Sof/lib/requete-differee";
import { SERVICE_OPERATIONS_ENDPOINTS } from "./endpoints";
import type { LotImportSof } from "@/portails/Sof/types/imports.interface";

export interface FeuilleIgPetrole {
  compte: string;
  nature: string | null;
  libelle: string;
  cle: string;
  lot: LotImportSof | null;
  nb_lignes: number;
  montant_total: string;
}

export interface LigneIgOperation {
  id: number;
  c_pca: string | null;
  d_cpta: string | null;
  n_regl: string | null;
  n_lig_r: number | null;
  c_typ_op: string | null;
  n_op: string | null;
  c_guic: string | null;
  n_mattir: string | null;
  l_np: string | null;
  c_ope: string | null;
  c_it: string | null;
  c_nat: string | null;
  c_ref1: string | null;
  c_ref2: string | null;
  m_regl: string | null;
  c_nop: string | null;
  c_mdr: string | null;
  n_cheq: string | null;
  c_cais: string | null;
  l_tiers: string | null;
}

export function listerFeuillesIgPetrole(
  periodeId?: number,
  opts?: { force?: boolean },
): Promise<{
  periode: { id: number } | null;
  feuilles: FeuilleIgPetrole[];
  message: string | null;
}> {
  const q = new URLSearchParams();
  if (periodeId != null) q.set("periode_id", String(periodeId));
  if (opts?.force) q.set("force", "1");
  const qs = q.toString();
  // Lecture Oracle des feuilles du mois (118 à 242 s mesurés) : exécutée en différé.
  return requeteApiDifferee(
    `${SERVICE_OPERATIONS_ENDPOINTS.IG_OPERATIONS_PETROLE}${qs ? `?${qs}` : ""}`,
  );
}

export function obtenirFeuilleIgPetrole(params: {
  compte: string;
  nature?: string | null;
  periode_id?: number;
  page?: number;
  page_size?: number;
  force?: boolean;
}): Promise<{
  feuille: { compte: string; nature: string | null; libelle: string; cle: string };
  lot: LotImportSof | null;
  lignes: LigneIgOperation[];
  nombre: number;
  total: string;
  page: number;
  page_size: number;
  pages: number;
  message: string | null;
}> {
  const q = new URLSearchParams();
  q.set("compte", params.compte);
  if (params.nature != null && params.nature !== "") {
    q.set("nature", params.nature);
  }
  if (params.periode_id != null) {
    q.set("periode_id", String(params.periode_id));
  }
  if (params.page != null) q.set("page", String(params.page));
  if (params.page_size != null) q.set("page_size", String(params.page_size));
  if (params.force) q.set("force", "1");
  return requeteApi(
    `${SERVICE_OPERATIONS_ENDPOINTS.IG_OPERATIONS_PETROLE}/feuille?${q}`,
  );
}

export function importerOperationsIgPetrole(donnees: {
  date_debut: string;
  date_fin: string;
  periode_id?: number;
}): Promise<{
  feuilles: Array<{
    compte: string;
    nature: string | null;
    libelle: string;
    cle: string;
    lot_id: number;
    nb_lignes: number;
    montant_total: string;
  }>;
  message: string | null;
}> {
  return requeteApi(
    `${SERVICE_OPERATIONS_ENDPOINTS.IG_OPERATIONS_PETROLE}/importer`,
    { method: "POST", body: JSON.stringify(donnees) },
  );
}
