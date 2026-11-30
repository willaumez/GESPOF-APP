import { requeteApi, requeteApiBlob } from "@/shared/lib/api";
import { SERVICE_OPERATIONS_ENDPOINTS } from "./endpoints";

function q(periodeId?: number | null, extra?: Record<string, string>): string {
  const params = new URLSearchParams();
  if (periodeId) params.set("periode_id", String(periodeId));
  if (extra) {
    for (const [k, v] of Object.entries(extra)) params.set(k, v);
  }
  const s = params.toString();
  return s ? `?${s}` : "";
}

export function obtenirSituationRap(
  periodeId?: number | null,
  vue?: string,
  opts?: { page?: number; pageSize?: number },
): Promise<{
  periode: { id: number; exercice_annee: number; mois: number };
  kpis: {
    nb_lignes: number;
    total_rap: string;
    nb_rap_negatifs: number;
  };
  vues: string[];
  agrege_vues: Record<string, { nb: number; rap: string; brut: string }>;
  synthese: {
    lignes: Array<{
      c_categ: string;
      type: string;
      exercice: string;
      rap: string;
    }>;
    matrice?: Array<{
      bloc: string;
      c_categ: string;
      libelle: string;
      fct: string;
      inv: string;
      total: string;
    }>;
    totaux: { antérieurs: string; exercice: string; total: string };
    reference?: { antérieurs: string; exercice: string; total: string };
  };
  lignes: Array<Record<string, string | number | null>>;
  nombre: number;
  nombre_filtre: number;
  page: number;
  page_size: number;
  pages: number;
  note?: string;
}> {
  const extra: Record<string, string> = {};
  if (vue) extra.vue = vue;
  if (opts?.page != null) extra.page = String(opts.page);
  if (opts?.pageSize != null) extra.page_size = String(opts.pageSize);
  return requeteApi(
    `${SERVICE_OPERATIONS_ENDPOINTS.EXECUTION}/rap${q(periodeId, extra)}`,
  );
}

export type ApercuRapBop = {
  bloc: "bop";
  preset: string;
  periode: {
    id: number;
    exercice_annee: number;
    mois: number;
    date_valeur: string;
  };
  parametres: {
    d_debut: string;
    d_fin: string;
    c_typ: string;
    c_nop: string;
    c_categ: string;
    libelle: string;
  };
  lot: {
    id: number;
    nb_lignes: number;
    montant_total: string;
    importe_le: string | null;
    date_debut: string | null;
    date_fin: string | null;
    mode: string | null;
  } | null;
  colonnes: string[];
  kpis: { nb_lignes: number; total_rap: string; total_m_brut?: string };
  page: number;
  page_size: number;
  pages: number;
  nombre: number;
  lignes: Array<Record<string, string | null>>;
  message: string | null;
};

export type ApercuRapCdel = {
  bloc: "cdel";
  preset: string;
  periode: {
    id: number;
    exercice_annee: number;
    mois: number;
    date_valeur: string;
  };
  parametres: {
    exercice: number;
    libelle: string;
  };
  lot: {
    id: number;
    nb_lignes: number;
    montant_total: string;
    importe_le: string | null;
    date_debut: string | null;
    date_fin: string | null;
    mode: string | null;
  } | null;
  exercice: number;
  colonnes: string[];
  kpis: {
    nb_lignes: number;
    total_m_del: string;
    total_m_regl: string;
    total_rap: string;
  };
  page: number;
  page_size: number;
  pages: number;
  nombre: number;
  lignes: Array<Record<string, string | null>>;
  message: string | null;
};

export function obtenirApercuRapBop(
  periodeId?: number | null,
  opts?: { page?: number; pageSize?: number; force?: boolean },
): Promise<ApercuRapBop> {
  const extra: Record<string, string> = {};
  if (opts?.page != null) extra.page = String(opts.page);
  if (opts?.pageSize != null) extra.page_size = String(opts.pageSize);
  if (opts?.force) extra.force = "1";
  return requeteApi(
    `${SERVICE_OPERATIONS_ENDPOINTS.EXECUTION}/rap/bop${q(periodeId, extra)}`,
  );
}

export function obtenirApercuRapCdel(
  periodeId?: number | null,
  opts?: { page?: number; pageSize?: number; force?: boolean },
): Promise<ApercuRapCdel> {
  const extra: Record<string, string> = {};
  if (opts?.page != null) extra.page = String(opts.page);
  if (opts?.pageSize != null) extra.page_size = String(opts.pageSize);
  if (opts?.force) extra.force = "1";
  return requeteApi(
    `${SERVICE_OPERATIONS_ENDPOINTS.EXECUTION}/rap/cdel${q(periodeId, extra)}`,
  );
}

export function obtenirRapSynthese(periodeId?: number | null): Promise<{
  synthese: {
    lignes: Array<{
      c_categ: string;
      type: string;
      exercice: string;
      rap: string;
    }>;
    matrice?: Array<{
      bloc: string;
      c_categ: string;
      libelle: string;
      fct: string;
      inv: string;
      total: string;
    }>;
    totaux: { antérieurs: string; exercice: string; total: string };
    reference?: { antérieurs: string; exercice: string; total: string };
  };
  kpis: Record<string, string | number>;
}> {
  return requeteApi(
    `${SERVICE_OPERATIONS_ENDPOINTS.EXECUTION}/rap/synthese${q(periodeId)}`,
  );
}

export function obtenirExecutionTitres(periodeId?: number | null) {
  return requeteApi<{
    lignes: Array<Record<string, string | number | null | boolean>>;
    blocage_publication?: boolean;
    note?: string;
  }>(
    `${SERVICE_OPERATIONS_ENDPOINTS.EXECUTION}/depenses/titres${q(periodeId)}`,
  );
}

export function obtenirExecutionTitresNatures(periodeId?: number | null) {
  return requeteApi<{
    lignes: Array<Record<string, string | number | null | boolean>>;
  }>(
    `${SERVICE_OPERATIONS_ENDPOINTS.EXECUTION}/depenses/titres-natures${q(periodeId)}`,
  );
}

export function obtenirExecutionMissions(periodeId?: number | null) {
  return requeteApi<{
    lignes: Array<Record<string, string | number | null | boolean>>;
  }>(
    `${SERVICE_OPERATIONS_ENDPOINTS.EXECUTION}/depenses/missions${q(periodeId)}`,
  );
}

export function obtenirHorsOrdonnances(periodeId?: number | null) {
  return requeteApi<{
    kpis: {
      nb_lignes: number;
      total_hors: string;
      part_pct: string;
    };
    lignes: Array<Record<string, string | number | null>>;
  }>(
    `${SERVICE_OPERATIONS_ENDPOINTS.EXECUTION}/depenses/hors-ordonnances${q(periodeId)}`,
  );
}

export function obtenirResumeExecution(periodeId?: number | null) {
  return requeteApi<{
    lignes: Array<Record<string, string | number | null>>;
  }>(`${SERVICE_OPERATIONS_ENDPOINTS.EXECUTION}/resume${q(periodeId)}`);
}

async function telechargerBlob(chemin: string, nomDefaut: string) {
  const blob = await requeteApiBlob(chemin);
  const url = URL.createObjectURL(blob);
  const a = document.createElement("a");
  a.href = url;
  a.download = nomDefaut;
  a.click();
  URL.revokeObjectURL(url);
}

export function telechargerRapBopXlsx(periodeId?: number | null) {
  return telechargerBlob(
    `${SERVICE_OPERATIONS_ENDPOINTS.EXECUTION}/rap/bop/export${q(periodeId)}`,
    "RAP mode BOP.xlsx",
  );
}

export function telechargerRapCdelXlsx(periodeId?: number | null) {
  return telechargerBlob(
    `${SERVICE_OPERATIONS_ENDPOINTS.EXECUTION}/rap/cdel/export${q(periodeId)}`,
    "CDEL.xlsx",
  );
}
