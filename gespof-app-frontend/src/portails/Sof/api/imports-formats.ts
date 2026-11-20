import { API_CONFIG } from "@/shared/config/app";
import { requeteApi } from "@/shared/lib/api";
import { SERVICE_OPERATIONS_ENDPOINTS } from "./endpoints";
import { envoyerFormulaire } from "./import-extraction";

const BASE = SERVICE_OPERATIONS_ENDPOINTS.IMPORTS_FORMATS;

export type ColonneFormatImport = {
  nom: string;
  type: string;
  obligatoire: boolean;
  groupe_optionnel?: boolean;
  alias: string[];
};

export type FormatImportApi = {
  code: string;
  libelle: string;
  ligne_en_tete: number;
  mode_feuille: string;
  nom_feuille: string | null;
  unite: string;
  colonnes: ColonneFormatImport[];
};

export type ApercuImportApi = {
  source: string;
  format: string;
  jeton: string | null;
  controle: {
    valide: boolean;
    manquantes: string[];
    inconnues: string[];
    colonnes: Array<{
      attendu: string;
      trouve: string | null;
      statut: string;
    }>;
  };
  nb_lignes: number;
  montant_total: string;
  apercu: Record<string, unknown>[];
  anomalies: Array<{
    ligne: number;
    colonne: string;
    severite: string;
    message: string;
  }>;
  message: string;
};

export async function listerFormatsImports(): Promise<{
  formats: FormatImportApi[];
  sources: Record<string, string>;
}> {
  return requeteApi(`${BASE}/formats`);
}

export function urlModeleImportFormat(code: string): string {
  return `${API_CONFIG.BASE_URL}${BASE}/formats/${encodeURIComponent(code)}/modele`;
}

export async function apercuImportSource(
  sourceCode: string,
  fichier: File,
  periodeId?: number | null,
): Promise<ApercuImportApi> {
  const fd = new FormData();
  fd.append("fichier", fichier);
  if (periodeId != null) {
    fd.append("periode_id", String(periodeId));
  }
  return envoyerFormulaire<ApercuImportApi>(
    `${BASE}/${encodeURIComponent(sourceCode)}/apercu`,
    fd,
  );
}

export async function validerImportSource(
  sourceCode: string,
  jeton: string,
  opts?: {
    periodeId?: number | null;
    dateDebut?: string;
    dateFin?: string;
    sens?: string;
  },
): Promise<Record<string, unknown>> {
  return requeteApi(`${BASE}/${encodeURIComponent(sourceCode)}/valider`, {
    method: "POST",
    body: JSON.stringify({
      jeton,
      periode_id: opts?.periodeId ?? undefined,
      date_debut: opts?.dateDebut,
      date_fin: opts?.dateFin,
      sens: opts?.sens,
    }),
  });
}