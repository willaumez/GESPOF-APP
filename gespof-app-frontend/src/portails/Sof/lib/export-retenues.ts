import type { EtatSrotRetenues, MouvementRetenue } from "@/portails/Sof/api/recettes/traitement-retenues";
import type { Cellule } from "./export-recettes";

/** Feuilles Excel des pages des retenues pension et CNAMGS : montants en FCFA. */

const MOIS = ["JANVIER", "FÉVRIER", "MARS", "AVRIL", "MAI", "JUIN", "JUILLET", "AOÛT", "SEPTEMBRE", "OCTOBRE", "NOVEMBRE", "DÉCEMBRE"];
const date = (iso: string) => iso.slice(0, 10).split("-").reverse().join("/");
const nombre = (m: string | null) => (m === null ? null : Number(m));

/**
 * Format des lignes 76 à 80 de « Imputations Dépenses » : chaque ligne SROT (RETENUES PENSION · 410)
 * puis ses comptes (« Régime général (4311-1) »), × 12 mois, et le total.
 */
export function feuilleRetenuesSrot(etat: EtatSrotRetenues): Cellule[][] {
  const lignes: Cellule[][] = [["Libellé", "Code", ...MOIS, "TOTAL"]];
  for (const l of etat.lignes) {
    lignes.push([l.libelle, l.code, ...l.mois.map(Number), Number(l.total)]);
    for (const c of l.comptes) lignes.push([`${c.libelle_ligne} (${c.compte})`, null, ...c.mois.map(Number), Number(c.total)]);
  }
  lignes.push(["TOTAL", null, ...etat.total.mois.map(Number), Number(etat.total.total)]);
  return lignes;
}

export function feuilleMouvementsRetenues(mouvements: MouvementRetenue[]): Cellule[][] {
  return [
    ["Date", "Compte", "Pièce", "Libellé", "Débit", "Crédit", "Compté", "Statut", "Motif", "Fichier"],
    ...mouvements.map((m): Cellule[] => [
      date(m.d_cpta),
      m.compte,
      m.piece,
      m.libelle,
      nombre(m.debit),
      nombre(m.credit),
      Number(m.montant_retenu),
      m.statut.libelle,
      m.motif_ecart,
      m.origine,
    ]),
  ];
}
