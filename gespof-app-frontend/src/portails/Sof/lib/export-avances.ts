import type { EtatSrotAvances, ReglementAvance } from "@/portails/Sof/api/depenses/traitement-avances";
import type { Cellule } from "./export-recettes";

/** Feuilles Excel des pages des avances au budget : montants en FCFA. */

const MOIS = ["JANVIER", "FÉVRIER", "MARS", "AVRIL", "MAI", "JUIN", "JUILLET", "AOÛT", "SEPTEMBRE", "OCTOBRE", "NOVEMBRE", "DÉCEMBRE"];
const date = (iso: string | null) => (iso ? iso.slice(0, 10).split("-").reverse().join("/") : null);

/**
 * Part des avances par ligne SROT et par mois, comme la page (feuille « Avances au Budget » du RD
 * Model) : bloc des avances antérieures, bloc de l'exercice, total retenu, à classer, hors SROT par motif.
 */
export function feuilleAvancesSrot(etat: EtatSrotAvances): Cellule[][] {
  const lignes: Cellule[][] = [["Ligne SROT", "Code", ...MOIS, "TOTAL"]];
  for (const b of etat.blocs) {
    lignes.push([b.titre, null, ...b.mois.map(Number), Number(b.total)]);
    for (const l of b.lignes) lignes.push([`  ${l.libelle}`, l.code, ...l.mois.map(Number), Number(l.total)]);
  }
  lignes.push(["Retenu en SROT", null, ...etat.total.mois.map(Number), Number(etat.total.total)]);
  if (Number(etat.a_classer.total) !== 0) lignes.push(["À classer", null, ...etat.a_classer.mois.map(Number), Number(etat.a_classer.total)]);
  for (const h of etat.hors_srot) lignes.push([`Hors SROT · ${h.motif}`, null, ...h.mois.map(Number), Number(h.total)]);
  return lignes;
}

export function feuilleLignesAvances(lignes: ReglementAvance[]): Cellule[][] {
  return [
    ["Date", "Poste", "N° règlement", "Compte", "Exercice", "Nature", "Titre", "Titre budgétaire", "Disponibilité", "Bénéficiaire", "Montant", "Statut", "Ligne SROT", "Motif", "Règle", "Décision"],
    ...lignes.map((l): Cellule[] => [
      date(l.date),
      l.poste,
      l.numero_reglement,
      l.compte,
      l.exercice.libelle,
      l.nature,
      l.titre,
      l.titre_budgetaire,
      l.disponibilite,
      l.beneficiaire,
      Number(l.montant),
      l.statut.libelle,
      l.code_srot,
      l.motif,
      l.regle ?? l.source.libelle,
      l.decision ? "Oui" : null,
    ]),
  ];
}
