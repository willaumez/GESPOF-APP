import type { EtatSrotAppuis, OperationAppui } from "@/portails/Sof/api/recettes/traitement-appuis";
import type { Cellule } from "./export-recettes";

/** Feuilles Excel des pages des appuis, avances et emprunts : montants en FCFA. */

const MOIS = ["JANVIER", "FÉVRIER", "MARS", "AVRIL", "MAI", "JUIN", "JUILLET", "AOÛT", "SEPTEMBRE", "OCTOBRE", "NOVEMBRE", "DÉCEMBRE"];
const date = (iso: string) => iso.slice(0, 10).split("-").reverse().join("/");

/**
 * Format de la feuille « Avance Appuis et Emprunts » du RD Model : chaque ligne (et son code SROT),
 * son émission et son remboursement (dépense, pour information), le détail par bailleur, puis le total
 * des lignes 83 à 89.
 */
export function feuilleAppuisSrot(etat: EtatSrotAppuis): Cellule[][] {
  const lignes: Cellule[][] = [["Natures", "Code", ...MOIS, "TOTAL"]];
  for (const l of etat.lignes) {
    const code = l.ligne_srot?.code ?? null;
    const libelle = l.ligne_srot ? l.libelle_agent : `${l.libelle_agent} (information)`;
    if (l.remboursement) {
      lignes.push([libelle, null, ...l.mois.map(Number), Number(l.total)]);
      lignes.push(["  Émission", code, ...l.mois.map(Number), Number(l.total)]);
      lignes.push(["  Remboursement (dépense)", l.remboursement.code, ...l.remboursement.mois.map(Number), Number(l.remboursement.total)]);
    } else {
      lignes.push([libelle, code, ...l.mois.map(Number), Number(l.total)]);
    }
    for (const b of l.bailleurs) lignes.push([`  ${b.libelle}`, b.code, ...b.mois.map(Number), Number(b.total)]);
  }
  lignes.push([`Total Emprunts (lignes ${etat.total.lignes_srot.join(", ")})`, "82", ...etat.total.mois.map(Number), Number(etat.total.total)]);
  return lignes;
}

export function feuilleOperationsAppuis(operations: OperationAppui[]): Cellule[][] {
  return [
    ["Date", "Ligne SROT", "Ligne", "Bailleur", "Référence", "Montant", "Origine", "Par", "Commentaire"],
    ...operations.map((o): Cellule[] => [
      date(o.date),
      o.ligne.ligne_srot ? `${o.ligne.ligne_srot.ligne_rd} · ${o.ligne.ligne_srot.code}` : null,
      o.ligne.libelle_agent,
      o.bailleur?.code ?? null,
      o.reference || null,
      Number(o.montant),
      o.origine.libelle,
      o.auteur,
      o.commentaire,
    ]),
  ];
}
