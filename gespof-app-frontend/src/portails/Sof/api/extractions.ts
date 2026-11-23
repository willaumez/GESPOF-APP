import { API_CONFIG } from "@/shared/config/app";
import { requeteApi } from "@/shared/lib/api";
import { SERVICE_OPERATIONS_ENDPOINTS } from "./endpoints";

const BASE = SERVICE_OPERATIONS_ENDPOINTS.EXTRACTIONS;

export type GroupeExtraction = {
  id: string;
  libelle: string;
  ordre: number;
};

export type CategorieExtraction = {
  id: string;
  libelle: string;
  slug: string;
  groupes: GroupeExtraction[];
};

export type AlimenteExtraction = {
  libelle: string;
  route: string;
};

export type PresetDefinition = {
  code: string;
  libelle: string;
  source: "IG" | "DC" | "FICHIER";
  categorie: string;
  categorie_libelle: string;
  groupe: string;
  alimente: AlimenteExtraction | null;
  portee: "MOIS" | "CUMUL" | "DEPUIS_2014" | "UNE_FOIS" | string;
  page_depot: string | null;
  ecran: string;
  format: string;
  sql_file: string | null;
  periode_par_defaut: string;
  disponible: boolean;
  depot_excel_uniquement: boolean;
  oracle_disponible?: boolean;
  requete_a_verifier?: boolean;
  motif_indisponible: string;
  ref_manuel: string | null;
  source_lot: string;
  /** Alias une version */
  famille?: string;
  domaine?: string;
  domaine_libelle?: string;
};

export type StatutPreset = {
  code: string;
  statut:
    | "a_extraire"
    | "a_deposer"
    | "a_jour"
    | "indisponible"
    | "excel"
    | string;
  periode_calculee: { debut: string | null; fin: string | null };
  dernier_lot: {
    id: number;
    importe_le: string;
    nb_lignes: number;
    montant_total: string;
    statut: string;
  } | null;
};

export type ResumeCategorie = {
  categorie: string;
  total: number;
  a_jour: number;
  a_faire: number;
  indisponible: number;
};

export type LotResultatExtraction = {
  id: number;
  source: string;
  source_libelle: string;
  nb_lignes: number;
  montant_total: string;
  statut: string;
  importe_le: string;
  fichier_nom: string | null;
  date_debut: string | null;
  date_fin: string | null;
};

export type ElementLancement = {
  id: number;
  parent_id: number | null;
  ordre: number;
  code_preset: string | null;
  compte: string | null;
  nature: string | null;
  titre: string;
  statut: string;
  lignes_traitees: number | null;
  lignes_a_extraire: number | null;
  pourcentage: number;
  message: string | null;
  lot_id: number | null;
  lot?: LotResultatExtraction | null;
};

export type LancementExtraction = {
  id: number;
  periode_id: number;
  exercice: number;
  date_situation: string;
  statut: string;
  pourcentage: number;
  debut: string;
  fin: string | null;
  temps_ecoule_s: number;
  elements: ElementLancement[];
};

export type DefinitionsResponse = {
  categories: CategorieExtraction[];
  presets: PresetDefinition[];
  familles?: Array<{ id: string; libelle: string }>;
};

export type StatutsResponse = {
  periode_id: number | null;
  exercice: number;
  date_situation: string;
  presets: StatutPreset[];
  resume: ResumeCategorie[];
  lancement_en_cours_id: number | null;
};

export function obtenirDefinitionsExtractions() {
  return requeteApi<DefinitionsResponse>(`${BASE}/definitions`);
}

export type SurchargePreset = {
  date_debut?: string;
  date_fin?: string;
};

export function obtenirStatutsExtractions(
  periodeId?: number | null,
  dateSituation?: string | null,
) {
  const params = new URLSearchParams();
  if (periodeId != null && periodeId > 0) {
    params.set("periode_id", String(periodeId));
  }
  if (dateSituation) {
    params.set("date_situation", dateSituation);
  }
  const q = params.toString() ? `?${params.toString()}` : "";
  return requeteApi<StatutsResponse>(`${BASE}/statuts${q}`);
}

export function executerExtractions(payload: {
  periodeId: number;
  codes?: string[];
  categorie?: string;
  date_situation?: string;
  surcharges?: Record<string, SurchargePreset>;
}) {
  return requeteApi<LancementExtraction>(`${BASE}/executer`, {
    method: "POST",
    body: JSON.stringify(payload),
    timeoutMs: API_CONFIG.TIMEOUT,
  });
}

export function obtenirLancement(id: number) {
  return requeteApi<LancementExtraction>(`${BASE}/lancements/${id}`);
}

export function avancerLancement(id: number) {
  return requeteApi<LancementExtraction>(`${BASE}/lancements/${id}/avancer`, {
    method: "POST",
    timeoutMs: API_CONFIG.TIMEOUT_ORACLE,
  });
}

export function annulerLancement(id: number) {
  return requeteApi<LancementExtraction>(`${BASE}/lancements/${id}/annuler`, {
    method: "POST",
  });
}
