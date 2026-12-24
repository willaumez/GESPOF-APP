import type { EtatSrotCreditsDelegues, ReglementCreditDelegue } from "@/portails/Sof/api/depenses/traitement-credits-delegues";
import type { Cellule } from "./export-recettes";

/** Feuilles Excel des pages des crédits délégués : montants en FCFA. */

const MOIS = ["JANVIER", "FÉVRIER", "MARS", "AVRIL", "MAI", "JUIN", "JUILLET", "AOÛT", "SEPTEMBRE", "OCTOBRE", "NOVEMBRE", "DÉCEMBRE"];
const date = (iso: string | null) => (iso ? iso.slice(0, 10).split("-").reverse().join("/") : null);

/**
 * Part des crédits délégués par ligne SROT et par mois, comme la page : chaque ligne (AI, D1) avec
 * son détail par disponibilité, le total, les lignes à confirmer, puis le hors SROT par motif.
 */
export function feuilleCreditsDeleguesSrot(etat: EtatSrotCreditsDelegues): Cellule[][] {
  const lignes: Cellule[][] = [["Ligne SROT", "Code", ...MOIS, "TOTAL"]];
  for (const l of etat.lignes) {
    lignes.push([l.libelle, l.code, ...l.mois.map(Number), Number(l.total)]);
    for (const d of l.disponibilites) lignes.push([`  dont ${d.libelle.toLowerCase()}`, null, ...d.mois.map(Number), Number(d.total)]);
  }
  lignes.push(["Total crédits délégués", null, ...etat.total.mois.map(Number), Number(etat.total.total)]);
  if (Number(etat.a_confirmer.total) !== 0) lignes.push(["À confirmer", null, ...etat.a_confirmer.mois.map(Number), Number(etat.a_confirmer.total)]);
  for (const h of etat.hors_srot) lignes.push([`Hors SROT · ${h.motif}`, null, ...h.mois.map(Number), Number(h.total)]);
  return lignes;
}

export function feuilleLignesCreditsDelegues(lignes: ReglementCreditDelegue[]): Cellule[][] {
  return [
    ["Date", "Poste", "N° règlement", "N° d'AD", "Exercice", "Référence", "Nature", "Titre", "Disponibilité", "Bénéficiaire", "Montant", "Statut", "Ligne SROT", "Motif", "Décision"],
    ...lignes.map((l): Cellule[] => [
      date(l.date),
      l.poste,
      l.numero_reglement,
      l.numero_ad,
      l.exercice.libelle,
      l.reference,
      l.nature,
      l.titre.code,
      l.disponibilite,
      l.beneficiaire,
      Number(l.montant),
      l.statut.libelle,
      l.code_srot,
      l.motif,
      l.decision ? "Oui" : null,
    ]),
  ];
}
