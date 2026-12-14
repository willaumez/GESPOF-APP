import { requeteApi } from "@/shared/lib/api";
import { ENDPOINTS_RECETTES } from "./endpoints";

const BASE = ENDPOINTS_RECETTES.RECETTES_PETROLIERES_PAGES;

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
