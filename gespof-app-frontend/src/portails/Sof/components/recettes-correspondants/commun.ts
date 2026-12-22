import type { SensCompte, StatutMontant } from "@/portails/Sof/api/recettes/traitement-correspondants";
import { formaterSelonUnite, type UniteMontant } from "@/portails/Sof/lib/unite-montant";
import { nul } from "@/portails/Sof/components/traitement-recettes/styles";

/** Éléments communs aux pages des correspondants. */

export const MOIS = ["Janvier", "Février", "Mars", "Avril", "Mai", "Juin", "Juillet", "Août", "Septembre", "Octobre", "Novembre", "Décembre"] as const;

/** 2 → « février ». */
export const nomMois = (mois: number) => (MOIS[mois - 1] ?? "").toLowerCase();

export const SENS: ReadonlyArray<{ valeur: SensCompte; libelle: string }> = [
  { valeur: "RECETTE", libelle: "Recettes" },
  { valeur: "DEPENSE", libelle: "Dépenses" },
];

export const libelleSens = (sens: SensCompte) => (sens === "RECETTE" ? "Recettes" : "Dépenses");

export const COULEURS_STATUT: Record<StatutMontant, string> = {
  RETENU: "bg-[#ecfdf5] text-[#047857]",
  HORS_SROT: "bg-[#f1f5f9] text-[#475569]",
  SUIVI_AILLEURS: "bg-[#e0f2fe] text-[#075985]",
  A_CLASSER: "bg-[#fef3c7] text-[#92400e]",
  ECARTE: "bg-[#ffe4e6] text-[#be123c]",
};

/** Tiret pour un montant nul. */
export const afficher = (montant: string | null, unite: UniteMontant) => (nul(montant) ? "-" : formaterSelonUnite(montant ?? "0", unite));

export const TRAITEMENT = "/sof/recettes/correspondants/traitement";
