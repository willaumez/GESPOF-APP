import type { StatutMouvement } from "@/portails/Sof/api/recettes/traitement-retenues";

/** Éléments communs aux pages des retenues pension et CNAMGS. */

export { MOIS, afficher, nomMois } from "@/portails/Sof/components/recettes-correspondants/commun";

export const TRAITEMENT = "/sof/recettes/retenues/traitement";
export const FICHES_COMPTES = "/sof/imports/services/fiches-comptes";
export const REFERENTIEL = "/sof/referentiels/retenues";

export const COULEURS_STATUT: Record<StatutMouvement, string> = {
  RETENU: "bg-[#ecfdf5] text-[#047857]",
  NON_COMPTE: "bg-[#f1f5f9] text-[#475569]",
  ECARTE: "bg-[#ffe4e6] text-[#be123c]",
  HORS_REFERENTIEL: "bg-[#fef3c7] text-[#92400e]",
};
