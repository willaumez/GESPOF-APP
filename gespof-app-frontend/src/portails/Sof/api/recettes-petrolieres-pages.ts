import { API_CONFIG } from "@/shared/config/app";
import { requeteApi } from "@/shared/lib/api";
import { requeteApiDifferee } from "@/portails/Sof/lib/requete-differee";
import { SERVICE_OPERATIONS_ENDPOINTS } from "./endpoints";
import type { RecapBeacSof } from "./recap-beac";

const BASE = SERVICE_OPERATIONS_ENDPOINTS.RECETTES_PETROLIERES_PAGES;

export function obtenirRecapBeacPage(periodeId?: number): Promise<RecapBeacSof> {
  const q =
    periodeId != null
      ? `?periode_id=${encodeURIComponent(String(periodeId))}`
      : "";
  return requeteApi(`${BASE}/recap-beac${q}`);
}

export interface LigneQualification {
  ig_operation_id: number;
  d_cpta: string | null;
  n_regl: string | null;
  n_mattir: string | null;
  societe_matricule: string | null;
  societe_nom: string | null;
  montant: string;
  mode: string;
  c_nop: string | null;
  type_recette: string;
  type_recette_libelle: string;
  type_suggere?: string | null;
  type_suggere_libelle?: string | null;
  /** Ligne importée N/A — affichage manuel, sans préqualification BEAC. */
  est_na?: boolean;
  verifie_bgfi: boolean;
  exclu: boolean;
  motif: string | null;
}

export interface CandidatBeac {
  score: number;
  d_oper: string | null;
  d_cpta: string | null;
  n_regl: string | null;
  montant: string;
  l_tiers: string | null;
  compte: string | null;
  libelle_compte: string | null;
  ref_etax: string | null;
  motif_etax: string | null;
  l_obj: string | null;
  l_com: string | null;
  type_suggere: string | null;
  type_suggere_libelle: string | null;
  details_etax?: Array<{
    nature?: string | null;
    libelle_nature?: string | null;
    montant: string;
  }>;
}

export interface DetailBeacTransfert {
  ig_operation_id: number;
  operation: {
    n_regl: string | null;
    d_cpta: string | null;
    montant: string;
    n_mattir: string | null;
    l_tiers: string | null;
    c_nop: string | null;
  };
  candidats: CandidatBeac[];
  details_etax: Array<{
    nature?: string | null;
    libelle_nature?: string | null;
    montant: string;
  }>;
  type_suggere: string | null;
  type_suggere_libelle: string | null;
  message: string | null;
}

export interface QualificationPage {
  periode: { id: number; mois: number; exercice_annee: number; mois_libelle: string | null } | null;
  lot: { id: number; reference: string; nb_lignes: number; montant_total: string } | null;
  lignes: LigneQualification[];
  kpis: { operations: number; non_qualifiees: number; verifiees_bgfi: number };
  types: Array<{ valeur: string; libelle: string }>;
  nombre: number;
  page: number;
  page_size: number;
  pages: number;
  message: string | null;
}

export function listerQualifications(
  periodeId?: number,
  afficherNa = false,
  page = 1,
  pageSize = 100,
): Promise<QualificationPage> {
  const q = new URLSearchParams();
  if (periodeId != null) q.set("periode_id", String(periodeId));
  if (afficherNa) q.set("afficher_na", "1");
  q.set("page", String(page));
  q.set("page_size", String(pageSize));
  const qs = q.toString();
  // Relit l'extraction Oracle 1812-201 (11 à 33 s mesurés, au-delà du délai de lecture) : en différé.
  return requeteApiDifferee(`${BASE}/transferts${qs ? `?${qs}` : ""}`);
}

export function enregistrerQualification(
  igOperationId: number,
  donnees: Partial<{
    type_recette: string;
    societe_matricule: string | null;
    verifie_bgfi: boolean;
    exclu: boolean;
    motif: string | null;
  }>,
): Promise<{ qualification: LigneQualification }> {
  return requeteApi(`${BASE}/transferts/${igOperationId}`, {
    method: "PUT",
    body: JSON.stringify(donnees),
  });
}

/** Enregistre les qualifications puis recalcule automatiquement la consolidation. */
export function qualifierEtRecalculer(
  periodeId: number,
  lignes: Array<{
    ig_operation_id: number;
    type_recette?: string;
    societe_matricule?: string | null;
    verifie_bgfi?: boolean;
    exclu?: boolean;
    motif?: string | null;
  }>,
): Promise<{
  nb_qualifiees: number;
  qualifications: LigneQualification[];
  consolidation: ConsolidationPage;
  message: string | null;
}> {
  return requeteApi(`${BASE}/transferts/qualifier`, {
    method: "POST",
    body: JSON.stringify({ periode_id: periodeId, lignes }),
  });
}

export function obtenirDetailBeacTransfert(
  igOperationId: number,
): Promise<DetailBeacTransfert> {
  // Lecture Oracle à la demande (180 s côté serveur) : au-delà du délai par défaut des lectures.
  return requeteApi(`${BASE}/transferts/${igOperationId}/beac`, { timeoutMs: 180_000 });
}

export interface ConsolidationPage {
  periode: { id: number; mois: number; exercice_annee: number; mois_libelle: string | null } | null;
  lignes: Array<{
    type: string;
    type_libelle: string;
    rubrique_code: string;
    montant: string;
  }>;
  total: string;
  alertes: Array<{
    titre: string;
    detail: string;
    ig_operation_id: number;
    exclu: boolean;
  }>;
  message: string | null;
}

export function obtenirConsolidation(periodeId?: number): Promise<ConsolidationPage> {
  const q =
    periodeId != null
      ? `?periode_id=${encodeURIComponent(String(periodeId))}`
      : "";
  return requeteApi(`${BASE}/consolidation${q}`);
}

export function recalculerConsolidation(periodeId?: number): Promise<ConsolidationPage> {
  return requeteApi(`${BASE}/consolidation/recalculer`, {
    method: "POST",
    body: JSON.stringify(periodeId != null ? { periode_id: periodeId } : {}),
    timeoutMs: API_CONFIG.TIMEOUT_ORACLE,
  });
}

export interface DetailSocieteEnfant {
  matricule: string | null;
  nom: string;
  champ_nif: string | null;
  montants: string[];
}

export interface DetailSocieteGroupe {
  type: string;
  type_libelle: string;
  rubrique_code: string | null;
  montants: string[];
  societes: DetailSocieteEnfant[];
}

export interface DetailParSocietePage {
  exercice_annee: number | null;
  mois_courant: number | null;
  mois_libelles: string[];
  societes: Array<{ matricule: string; nom: string }>;
  groupes: DetailSocieteGroupe[];
  totaux: string[];
  message: string | null;
}

export function obtenirDetailParSociete(params?: {
  periodeId?: number;
  societe?: string;
}): Promise<DetailParSocietePage> {
  const q = new URLSearchParams();
  if (params?.periodeId != null) q.set("periode_id", String(params.periodeId));
  if (params?.societe && params.societe !== "Toutes") {
    q.set("societe", params.societe);
  }
  const qs = q.toString();
  return requeteApi(`${BASE}/societes${qs ? `?${qs}` : ""}`);
}

export interface LigneRapprochement {
  id: number | null;
  cle: string;
  libelle: string;
  montant_domf: string;
  montant_externe: string;
  ecart: string;
  commentaire: string | null;
  valide: boolean;
  valide_par: string | null;
  valide_le: string | null;
}

export interface RapprochementPage {
  periode: {
    id: number;
    mois: number;
    exercice_annee: number;
    mois_libelle: string | null;
  } | null;
  domaine: string;
  lignes: LigneRapprochement[];
  ecart_total: string;
  ecarts_commentes: boolean;
  valide: boolean;
  mode?: "enregistre" | "apercu";
  plage?: { debut: string; fin: string } | null;
  message: string | null;
}

export function obtenirRapprochementDrphp(
  periodeId?: number,
): Promise<RapprochementPage> {
  const q =
    periodeId != null
      ? `?periode_id=${encodeURIComponent(String(periodeId))}`
      : "";
  return requeteApi(`${BASE}/rapprochement${q}`);
}

export function enregistrerLigneRapprochement(donnees: {
  periode_id: number;
  cle: string;
  montant_externe?: string;
  commentaire?: string | null;
}): Promise<{ ligne: LigneRapprochement }> {
  return requeteApi(`${BASE}/rapprochement/ligne`, {
    method: "PUT",
    body: JSON.stringify(donnees),
  });
}

export function validerRapprochementDrphp(
  periodeId?: number,
): Promise<RapprochementPage> {
  return requeteApi(`${BASE}/rapprochement/valider`, {
    method: "POST",
    body: JSON.stringify(periodeId != null ? { periode_id: periodeId } : {}),
  });
}
