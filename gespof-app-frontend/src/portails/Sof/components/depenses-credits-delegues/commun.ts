import type { ExerciceCreditDelegue, StatutCreditDelegue } from "@/portails/Sof/api/depenses/traitement-credits-delegues";

/** Éléments communs aux pages Dépenses › Crédits délégués. */

export { MOIS, afficher, nomMois } from "@/portails/Sof/components/recettes-correspondants/commun";

export const TRAITEMENT = "/sof/depenses/credits-delegues/traitement";
export const SROT = "/sof/depenses/credits-delegues/srot";
export const CONTROLES = "/sof/depenses/credits-delegues/controles";
export const REFERENTIEL = "/sof/referentiels/credits-delegues";
/** Imports › Extractions IG, opérations du compte 4742 (fichier VIDR ou extraction Oracle). */
export const IMPORT_IG = "/sof/imports/extractions?onglet=ig-operations&preset=ig-cdel-4742";
/** Imports › Extractions DC, situation des crédits délégués (fichier CDEL) pour le rapprochement. */
export const IMPORT_DC = "/sof/imports/extractions?onglet=dc-ordonnances&preset=dc-cdel";

export const COULEURS_STATUT: Record<StatutCreditDelegue, string> = {
  RETENU: "bg-[#ecfdf5] text-[#047857]",
  HORS_SROT: "bg-[#f1f5f9] text-[#475569]",
  A_CONFIRMER: "bg-[#fef3c7] text-[#92400e]",
};

export const STATUTS: ReadonlyArray<{ valeur: StatutCreditDelegue; libelle: string }> = [
  { valeur: "RETENU", libelle: "Retenu" },
  { valeur: "HORS_SROT", libelle: "Hors SROT" },
  { valeur: "A_CONFIRMER", libelle: "À confirmer" },
];

export const EXERCICES: ReadonlyArray<{ valeur: ExerciceCreditDelegue; libelle: string }> = [
  { valeur: "COURANT", libelle: "Courant" },
  { valeur: "ARRIERE", libelle: "Arriéré" },
];

export const DISPONIBILITES: ReadonlyArray<{ valeur: string; libelle: string }> = [
  { valeur: "N", libelle: "Numéraire" },
  { valeur: "B", libelle: "Bancaire" },
  { valeur: "R", libelle: "Opération d’ordre" },
];

export const TITRES = ["0", "1", "2", "3", "4", "5", "6"].map((t) => ({ valeur: t, libelle: t === "0" ? "Titre inconnu" : `Titre ${t}` }));
