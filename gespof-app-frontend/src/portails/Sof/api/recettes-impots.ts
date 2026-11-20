import { requeteApi } from "@/shared/lib/api";
import { SERVICE_OPERATIONS_ENDPOINTS } from "./endpoints";

export interface LigneImpotsSaisie {
  code: string;
  libelle: string;
  ligne_rd: number;
  mois: string[];
  mois_fcfa: string[];
  total_fcfa: string;
}

export interface ImpotsSaisiePage {
  exercice_annee: number;
  unite_saisie: string;
  nb_lignes: number;
  lignes: LigneImpotsSaisie[];
  controle: {
    libelle: string;
    montant_impot_rd_fcfa: string;
    ligne_107_fcfa: string | null;
    ecart_fcfa: string | null;
    message: string;
  };
  message: string | null;
}

export function obtenirImpotsSaisie(exerciceAnnee: number) {
  return requeteApi<ImpotsSaisiePage>(
    `${SERVICE_OPERATIONS_ENDPOINTS.RECETTES_IMPOTS}/${exerciceAnnee}`,
  );
}

export function enregistrerImpotsSaisie(
  exerciceAnnee: number,
  lignes: Array<{ code: string; mois: string[] }>,
) {
  return requeteApi<ImpotsSaisiePage>(
    `${SERVICE_OPERATIONS_ENDPOINTS.RECETTES_IMPOTS}/${exerciceAnnee}`,
    { method: "PUT", body: JSON.stringify({ lignes }) },
  );
}
