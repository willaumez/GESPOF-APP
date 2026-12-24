import type { ExerciceAvanceBudget, StatutAvance } from "@/portails/Sof/api/depenses/traitement-avances";

/** Éléments communs aux pages Dépenses › Avances au budget. */

export { MOIS, afficher, nomMois } from "@/portails/Sof/components/recettes-correspondants/commun";

export const TRAITEMENT = "/sof/depenses/avances/traitement";
export const SROT = "/sof/depenses/avances/srot";
export const CONTROLES = "/sof/depenses/avances/controles";
export const REFERENTIEL = "/sof/referentiels/avances-budget";
/** Imports › Extractions IG, avances au budget (fichier COMPTA ou extraction Oracle). */
export const IMPORT_IG = "/sof/imports/extractions?onglet=ig-operations&preset=ig-avances-etat";

export const COULEURS_STATUT: Record<StatutAvance, string> = {
  RETENU: "bg-[#ecfdf5] text-[#047857]",
  HORS_SROT: "bg-[#f1f5f9] text-[#475569]",
  A_CLASSER: "bg-[#fef3c7] text-[#92400e]",
};

export const STATUTS: ReadonlyArray<{ valeur: StatutAvance; libelle: string }> = [
  { valeur: "RETENU", libelle: "Retenu" },
  { valeur: "HORS_SROT", libelle: "Hors SROT" },
  { valeur: "A_CLASSER", libelle: "À classer" },
];

export const EXERCICES: ReadonlyArray<{ valeur: ExerciceAvanceBudget; libelle: string }> = [
  { valeur: "EXERCICE", libelle: "Avance de l’exercice" },
  { valeur: "ANTERIEURE", libelle: "Avance antérieure" },
];
