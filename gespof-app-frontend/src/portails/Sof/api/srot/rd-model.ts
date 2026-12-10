import { requeteApi } from "@/shared/lib/api";
import { ENDPOINTS_SROT } from "./endpoints";

export type ModeRdModel = "auto" | "srot";

export type LigneEtatRdModel = {
  ligne_rd?: number;
  code: string;
  /** Code métier brut (vide si synthétique Rxxx/Dxxx). */
  code_source?: string;
  libelle: string;
  type?: string;
  /** Profondeur arbre nomenclature (retrait UI). */
  niveau: number;
  parent_ligne_rd?: number | null;
  code_synthetique: boolean;
  code_tofe?: string | null;
  composition?: string | null;
  exclus_totaux?: boolean;
  mois: string;
  cumul: string;
  millions_mois: string;
  millions_cumul: string;
  drill?: string | null;
  nature?: string;
  nature_libelle?: string;
  section?: string;
  section_libelle?: string;
};

export type EtatRdModel = {
  exercice: number;
  mois: number;
  origine: string;
  mode?: ModeRdModel;
  unite: string;
  formule: string;
  lignes: LigneEtatRdModel[];
  totaux: {
    mois: string;
    cumul: string;
    millions_mois: string;
    millions_cumul: string;
  };
};

export type DrillRdModel = {
  exercice: number;
  mois: number;
  sens: "RECETTE" | "DEPENSE";
  code: string;
  ligne_rd: number | null;
  parts: { AUTO: string; MANUEL: string; AJUSTEMENT: string };
  total: string;
  millions: {
    AUTO: string;
    MANUEL: string;
    AJUSTEMENT: string;
    total: string;
  };
};

export function obtenirEtatDepensesRdModel(
  periodeId?: number | null,
  mode: ModeRdModel = "srot",
): Promise<{ etat: EtatRdModel }> {
  const params = new URLSearchParams();
  if (periodeId) params.set("periode_id", String(periodeId));
  params.set("mode", mode);
  return requeteApi(
    `${ENDPOINTS_SROT.RD_MODEL}/depenses?${params}`,
  );
}

export function obtenirEtatRecettesRdModel(
  periodeId?: number | null,
  mode: ModeRdModel = "srot",
): Promise<{ etat: EtatRdModel }> {
  const params = new URLSearchParams();
  if (periodeId) params.set("periode_id", String(periodeId));
  params.set("mode", mode);
  return requeteApi(
    `${ENDPOINTS_SROT.RD_MODEL}/recettes?${params}`,
  );
}

export function obtenirDrillRdModel(
  sens: "recettes" | "depenses",
  code: string,
  opts?: { periode_id?: number | null; mois?: number },
): Promise<{ drill: DrillRdModel }> {
  const params = new URLSearchParams();
  params.set("code", code);
  if (opts?.periode_id) params.set("periode_id", String(opts.periode_id));
  if (opts?.mois) params.set("mois", String(opts.mois));
  return requeteApi(
    `${ENDPOINTS_SROT.RD_MODEL}/${sens}/drill?${params}`,
  );
}

export function recalculerCumulRdModel(params: {
  exercice?: number;
  periode_id?: number | null;
}): Promise<{
  cumul: {
    exercice: number;
    nb_cellules: number;
    nb_codes: number;
    total: string;
  };
}> {
  return requeteApi(
    `${ENDPOINTS_SROT.RD_MODEL}/cumul/recalculer`,
    {
      method: "POST",
      body: JSON.stringify(params),
    },
  );
}
