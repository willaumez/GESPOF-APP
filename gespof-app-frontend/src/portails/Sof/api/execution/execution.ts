import { API_CONFIG } from "@/shared/config/app";
import { requeteApi, requeteApiBlob, type OptionsLecture } from "@/shared/lib/api";
import { ENDPOINTS_EXECUTION } from "./endpoints";

const optsOracle = { timeoutMs: API_CONFIG.TIMEOUT_ORACLE };

type SourceMeta = {
  nombre?: number;
  total?: string;
  extrait_le?: string | null;
  libelle?: string;
  erreur?: string;
};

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
    `${ENDPOINTS_EXECUTION.EXECUTION}/rap${q(periodeId, extra)}`,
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
    `${ENDPOINTS_EXECUTION.EXECUTION}/rap/bop${q(periodeId, extra)}`,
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
    `${ENDPOINTS_EXECUTION.EXECUTION}/rap/cdel${q(periodeId, extra)}`,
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
    `${ENDPOINTS_EXECUTION.EXECUTION}/rap/synthese${q(periodeId)}`,
  );
}

function qDepenses(
  periodeId?: number | null,
  extra?: Record<string, string | number | boolean | undefined>,
) {
  const p = new URLSearchParams();
  if (periodeId != null && periodeId > 0) p.set("periode_id", String(periodeId));
  if (extra) {
    for (const [k, v] of Object.entries(extra)) {
      if (v === undefined || v === false) continue;
      p.set(k, String(v));
    }
  }
  const s = p.toString();
  return s ? `?${s}` : "";
}

export function obtenirExecutionSources(
  periodeId?: number | null,
  force = false,
) {
  return requeteApi<{
    sources: Record<string, SourceMeta>;
    stats: Record<string, string | number>;
    manques: string[];
  }>(
    `${ENDPOINTS_EXECUTION.EXECUTION}/depenses/sources${qDepenses(periodeId, { force: force || undefined })}`,
    optsOracle,
  );
}

/** État d'une chaîne dépenses lue par l'exécution (avances au budget, crédits délégués). */
export type EtatChaineExecution = {
  cle: "avances" | "cdel";
  libelle: string;
  calcule: boolean;
  mois_non_calcules: number[];
  /** Page Traitement du mois de la chaîne. */
  lien: string;
  message: string | null;
};

export type ColonneExecution = {
  etat?: string;
  cle: string;
  libelle: string;
  ordre?: number;
  visible_ecran?: boolean;
  visible_export?: boolean;
  largeur?: string;
};

export function obtenirExecutionTitres(
  periodeId?: number | null,
  force = false,
  options?: OptionsLecture,
) {
  return requeteApi<{
    lignes: Array<Record<string, string | number | null | boolean>>;
    blocage_publication?: boolean;
    manques?: string[];
    sources?: Record<string, SourceMeta>;
    nb_restes_negatifs?: number;
    colonnes?: ColonneExecution[];
    chaines?: EtatChaineExecution[];
    note?: string;
  }>(
    `${ENDPOINTS_EXECUTION.EXECUTION}/depenses/titres${qDepenses(periodeId, { force: force || undefined })}`,
    { ...optsOracle, ...options },
  );
}

export function obtenirExecutionTitresNatures(
  periodeId?: number | null,
  force = false,
  options?: OptionsLecture,
) {
  return requeteApi<{
    lignes: Array<Record<string, string | number | null | boolean>>;
    manques?: string[];
    sources?: Record<string, SourceMeta>;
    chaines?: EtatChaineExecution[];
    colonnes?: ColonneExecution[];
  }>(
    `${ENDPOINTS_EXECUTION.EXECUTION}/depenses/titres-natures${qDepenses(periodeId, { force: force || undefined })}`,
    { ...optsOracle, ...options },
  );
}

export function obtenirExecutionMissions(
  periodeId?: number | null,
  force = false,
  options?: OptionsLecture,
) {
  return requeteApi<{
    lignes: Array<Record<string, string | number | null | boolean>>;
    hors_lf?: string[];
    manques?: string[];
    sources?: Record<string, SourceMeta>;
    chaines?: EtatChaineExecution[];
    colonnes?: ColonneExecution[];
  }>(
    `${ENDPOINTS_EXECUTION.EXECUTION}/depenses/missions${qDepenses(periodeId, { force: force || undefined })}`,
    { ...optsOracle, ...options },
  );
}

export function obtenirHorsOrdonnances(
  periodeId?: number | null,
  opts?: { page?: number; pageSize?: number; force?: boolean },
  options?: OptionsLecture,
) {
  return requeteApi<{
    kpis: {
      nb_lignes: number;
      total_hors: string;
      part_pct: string;
      total_reglements?: string;
    } | null;
    nombre: number;
    page: number;
    pages: number;
    page_size: number;
    lignes: Array<Record<string, string | number | null>>;
    manques?: string[];
    sources?: Record<string, SourceMeta>;
    colonnes?: ColonneExecution[];
  }>(
    `${ENDPOINTS_EXECUTION.EXECUTION}/depenses/hors-ordonnances${qDepenses(periodeId, {
      page: opts?.page,
      page_size: opts?.pageSize,
      force: opts?.force || undefined,
    })}`,
    { ...optsOracle, ...options },
  );
}

export function obtenirExecutionControles(
  periodeId?: number | null,
  force = false,
  options?: OptionsLecture,
) {
  return requeteApi<{
    controles: Array<{
      code: string;
      niveau: string;
      message: string;
      detail?: unknown;
      ok?: boolean;
      libelle?: string;
      lien?: string | null;
    }>;
    nb_restes_negatifs: number;
    manques: string[];
    sources?: Record<string, SourceMeta>;
    chaines?: EtatChaineExecution[];
    blocage_publication?: boolean;
  }>(
    `${ENDPOINTS_EXECUTION.EXECUTION}/depenses/controles${qDepenses(periodeId, { force: force || undefined })}`,
    { ...optsOracle, ...options },
  );
}

export function telechargerExecutionDepensesXlsx(periodeId?: number | null) {
  return telechargerBlob(
    `${ENDPOINTS_EXECUTION.EXECUTION}/depenses/export${q(periodeId)}`,
    "Execution_depenses.xlsx",
    API_CONFIG.TIMEOUT_ORACLE,
  );
}

export function obtenirResumeExecution(periodeId?: number | null) {
  return requeteApi<{
    a_venir?: boolean;
    message?: string;
    lignes: Array<Record<string, string | number | null>>;
  }>(`${ENDPOINTS_EXECUTION.EXECUTION}/resume${q(periodeId)}`);
}

export type ExecDepensesProduction = {
  id: number;
  exercice: number;
  version: number;
  date_valeur: string;
  statut: string;
  etat_job: string;
  progression: number;
  message_job?: string | null;
  erreur?: string[] | null;
  fichier_excel?: boolean;
  produit_le?: string;
};

export function lancerProductionExecutionDepenses(periodeId?: number | null) {
  return requeteApi<ExecDepensesProduction>(
    `${ENDPOINTS_EXECUTION.EXECUTION}/depenses/productions${q(periodeId)}`,
    { method: "POST", timeoutMs: API_CONFIG.TIMEOUT_ORACLE },
  );
}

/** État d'une production (suivi du job après le POST, qui répond 202). */
export function obtenirProductionExecutionDepenses(id: number) {
  return requeteApi<ExecDepensesProduction>(
    `${ENDPOINTS_EXECUTION.EXECUTION}/depenses/productions/${id}`,
  );
}

export function historiqueProductionExecutionDepenses(
  exercice: number,
  options?: OptionsLecture,
) {
  return requeteApi<{ productions: ExecDepensesProduction[] }>(
    `${ENDPOINTS_EXECUTION.EXECUTION}/depenses/productions/historique?exercice=${exercice}`,
    options,
  );
}

export function telechargerProductionExecutionDepenses(id: number) {
  return telechargerBlob(
    `${ENDPOINTS_EXECUTION.EXECUTION}/depenses/productions/${id}/telecharger`,
    `Execution_depenses_${id}.xlsx`,
    API_CONFIG.TIMEOUT_ORACLE,
  );
}

export function supprimerProductionExecutionDepenses(id: number) {
  return requeteApi(
    `${ENDPOINTS_EXECUTION.EXECUTION}/depenses/productions/${id}`,
    { method: "DELETE" },
  );
}

export type ResumeExecutionProduction = {
  id: number;
  exercice: number;
  version: number;
  date_valeur: string;
  statut: string;
  etat_job: string;
  progression: number;
  message_job?: string | null;
  options?: Record<string, unknown>;
  exec_production_id?: number | null;
  rap_production_id?: number | null;
  fichier_pdf?: boolean;
};

export function lancerResumeExecution(body: {
  exercice: number;
  date_valeur: string;
  exec_production_id: number;
  rap_production_id: number;
  options?: {
    inclure_recettes?: boolean;
    variante?: string;
    loi?: string;
  };
}) {
  return requeteApi<ResumeExecutionProduction>(
    `${ENDPOINTS_EXECUTION.EXECUTION}/resume/productions`,
    {
      method: "POST",
      body: JSON.stringify(body),
      timeoutMs: API_CONFIG.TIMEOUT_ORACLE,
    },
  );
}

/** État d'une production de résumé (suivi du job après le POST, qui répond 202). */
export function obtenirProductionResumeExecution(id: number) {
  return requeteApi<ResumeExecutionProduction>(
    `${ENDPOINTS_EXECUTION.EXECUTION}/resume/productions/${id}`,
  );
}

export function historiqueResumeExecution(exercice: number) {
  return requeteApi<{ productions: ResumeExecutionProduction[] }>(
    `${ENDPOINTS_EXECUTION.EXECUTION}/resume/productions/historique?exercice=${exercice}`,
  );
}

export function telechargerResumeExecutionPdf(id: number) {
  return telechargerBlob(
    `${ENDPOINTS_EXECUTION.EXECUTION}/resume/productions/${id}/telecharger`,
    `Analyse_Reglements_${id}.pdf`,
    API_CONFIG.TIMEOUT_ORACLE,
  );
}

async function telechargerBlob(
  chemin: string,
  nomDefaut: string,
  timeoutMs?: number,
) {
  const blob = await requeteApiBlob(chemin, { timeoutMs });
  const url = URL.createObjectURL(blob);
  const a = document.createElement("a");
  a.href = url;
  a.download = nomDefaut;
  a.click();
  URL.revokeObjectURL(url);
}

export function telechargerRapBopXlsx(periodeId?: number | null) {
  return telechargerBlob(
    `${ENDPOINTS_EXECUTION.EXECUTION}/rap/bop/export${q(periodeId)}`,
    "RAP mode BOP.xlsx",
  );
}

export function telechargerRapCdelXlsx(periodeId?: number | null) {
  return telechargerBlob(
    `${ENDPOINTS_EXECUTION.EXECUTION}/rap/cdel/export${q(periodeId)}`,
    "CDEL.xlsx",
  );
}
