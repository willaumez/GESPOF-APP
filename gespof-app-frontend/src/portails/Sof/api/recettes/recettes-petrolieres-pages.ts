import { queryOptions } from "@tanstack/react-query";
import { requeteApi, type OptionsLecture } from "@/shared/lib/api";
import { CLE_RACINE_SOF, type ContexteRequetesSof } from "@/portails/Sof/api/commun/contexte-requetes";
import { ENDPOINTS_RECETTES } from "./endpoints";

/**
 * Recettes pétrolières › Rapprochement SRP/DRAP : un montant DOMF (montants retenus par
 * « Traitement du mois ») et un montant SRP/DRAP saisi par type de recette.
 */

const BASE = ENDPOINTS_RECETTES.RECETTES_PETROLIERES_PAGES;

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

export function obtenirRapprochementPetrole(
  periodeId?: number,
  options: OptionsLecture = {},
): Promise<RapprochementPage> {
  const q =
    periodeId != null
      ? `?periode_id=${encodeURIComponent(String(periodeId))}`
      : "";
  return requeteApi(`${BASE}/rapprochement${q}`, options);
}

/** Clé : `['sof', 'recettes', 'rapprochement-petrole', contexte]`. */
export const clesRapprochementPetrole = {
  racine: [...CLE_RACINE_SOF, "recettes", "rapprochement-petrole"] as const,
  page: (contexte: ContexteRequetesSof) =>
    [...CLE_RACINE_SOF, "recettes", "rapprochement-petrole", contexte] as const,
};

export function optionsRapprochementPetrole(contexte: ContexteRequetesSof) {
  return queryOptions({
    queryKey: clesRapprochementPetrole.page(contexte),
    queryFn: ({ signal }) =>
      obtenirRapprochementPetrole(contexte.periodeId ?? undefined, { signal }),
    enabled: contexte.periodeId != null,
  });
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

export function validerRapprochementPetrole(
  periodeId?: number,
): Promise<RapprochementPage> {
  return requeteApi(`${BASE}/rapprochement/valider`, {
    method: "POST",
    body: JSON.stringify(periodeId != null ? { periode_id: periodeId } : {}),
  });
}
