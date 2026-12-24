import type { LigneSrotAppuiCode, StatutSourceAppui } from "@/portails/Sof/api/recettes/traitement-appuis";

/** Éléments communs aux pages des appuis, avances et emprunts. */

export { MOIS, afficher, nomMois } from "@/portails/Sof/components/recettes-correspondants/commun";

export const TRAITEMENT = "/sof/recettes/appuis-avances-emprunts/traitement";
export const REFERENTIEL = "/sof/referentiels/appuis-emprunts";

export const COULEURS_STATUT: Record<StatutSourceAppui, string> = {
  RECU: "bg-[#ecfdf5] text-[#047857]",
  NEANT: "bg-[#f1f5f9] text-[#475569]",
  MANQUANT: "bg-[#ffe4e6] text-[#be123c]",
};

/** « 83 · AUU », ou « Information » pour une ligne sans ligne SROT (avance BEAC). */
export const codeLigne = (ligne: LigneSrotAppuiCode | null) => (ligne ? `${ligne.ligne_rd} · ${ligne.code}` : "Information");
