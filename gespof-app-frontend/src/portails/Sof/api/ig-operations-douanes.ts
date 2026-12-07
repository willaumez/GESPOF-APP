import { API_CONFIG } from "@/shared/config/app";
import { requeteApi } from "@/shared/lib/api";
import { requeteApiDifferee } from "@/portails/Sof/lib/requete-differee";
import { SERVICE_OPERATIONS_ENDPOINTS } from "./endpoints";
import type { LotImportSof } from "@/portails/Sof/types/imports.interface";
import type { LigneIgOperation } from "./ig-operations-petrole";

const BASE = SERVICE_OPERATIONS_ENDPOINTS.IG_OPERATIONS_DOUANES;

export interface LigneGrilleDouane {
  compte: string;
  libelle: string;
  type: string;
  type_libelle: string;
  montant: string;
  nb_lignes: number;
  operations: string;
  bancaire_seulement: boolean;
  lot: LotImportSof | null;
}

export interface RusidSynthese {
  compte: string;
  libelle: string;
  montant: string;
  sens: string;
  source: string | null;
}

export function listerGrilleDouanes(periodeId?: number): Promise<{
  periode: { id: number; mois: number; exercice_annee: number } | null;
  lignes: LigneGrilleDouane[];
  rusid: RusidSynthese | null;
  message: string | null;
}> {
  const q =
    periodeId != null
      ? `?periode_id=${encodeURIComponent(String(periodeId))}`
      : "";
  // Relit l'extraction Oracle du mois (83 à 234 s mesurés) : exécutée en différé.
  return requeteApiDifferee(`${BASE}${q}`);
}

export type RapprochementCompteDetail = {
  cle: string;
  libelle: string;
  montant_domf: string;
  montant_externe: string;
  ecart: string;
  commentaire: string | null;
  valide: boolean;
};

export function obtenirCompteDouane(params: {
  compte: string;
  periode_id?: number;
  page?: number;
  page_size?: number;
  force?: boolean;
}): Promise<{
  compte: string;
  libelle: string;
  lot: LotImportSof | null;
  lignes: LigneIgOperation[];
  nombre: number;
  total: string;
  page: number;
  page_size: number;
  pages: number;
  message: string | null;
  source?: string;
  plage?: { debut: string; fin: string };
  rapprochement?: RapprochementCompteDetail | null;
}> {
  const q = new URLSearchParams();
  q.set("compte", params.compte);
  if (params.periode_id != null) q.set("periode_id", String(params.periode_id));
  if (params.page != null) q.set("page", String(params.page));
  if (params.page_size != null) q.set("page_size", String(params.page_size));
  if (params.force) q.set("force", "1");
  return requeteApi(`${BASE}/compte?${q}`);
}

export function importerOperationsIgDouanes(donnees: {
  date_debut: string;
  date_fin: string;
  periode_id?: number;
}): Promise<{
  comptes: Array<{
    compte: string;
    nb_lignes: number;
    montant_total: string;
  }>;
  rusid: RusidSynthese;
  message: string | null;
}> {
  return requeteApi(`${BASE}/importer`, {
    method: "POST",
    body: JSON.stringify(donnees),
    timeoutMs: API_CONFIG.TIMEOUT_ORACLE,
  });
}
