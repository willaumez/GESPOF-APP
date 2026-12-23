import type { StatutReglement } from "@/portails/Sof/api/depenses/traitement-reglements";

/** Éléments communs aux pages Dépenses › Règlements sur ordonnances. */

export { MOIS, afficher, nomMois } from "@/portails/Sof/components/recettes-correspondants/commun";

export const TRAITEMENT = "/sof/depenses/reglements/traitement";
export const SROT = "/sof/depenses/reglements/srot";
export const CONTROLES = "/sof/depenses/reglements/controles";
export const REFERENTIEL = "/sof/referentiels/reglements-ordonnances";
/** Imports › Extractions DC, onglet des règlements sur ordonnances (fichier XRGV ou extraction Oracle). */
export const IMPORT_XRGV = "/sof/imports/extractions?onglet=dc-reglements&preset=dc-xrgv";

export const COULEURS_STATUT: Record<StatutReglement, string> = {
  RETENU: "bg-[#ecfdf5] text-[#047857]",
  HORS_SROT: "bg-[#f1f5f9] text-[#475569]",
  A_CLASSER: "bg-[#fef3c7] text-[#92400e]",
  DOUBLON: "bg-[#ffe4e6] text-[#be123c]",
};

export const STATUTS: ReadonlyArray<{ valeur: StatutReglement; libelle: string }> = [
  { valeur: "RETENU", libelle: "Retenu" },
  { valeur: "HORS_SROT", libelle: "Hors SROT" },
  { valeur: "A_CLASSER", libelle: "À classer" },
  { valeur: "DOUBLON", libelle: "Doublon" },
];
