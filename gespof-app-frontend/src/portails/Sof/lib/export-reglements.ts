import type { EtatSrotReglements, LigneReglement } from "@/portails/Sof/api/depenses/traitement-reglements";
import type { Cellule } from "./export-recettes";

/** Feuilles Excel des pages des règlements sur ordonnances : montants en FCFA. */

const MOIS = ["JANVIER", "FÉVRIER", "MARS", "AVRIL", "MAI", "JUIN", "JUILLET", "AOÛT", "SEPTEMBRE", "OCTOBRE", "NOVEMBRE", "DÉCEMBRE"];
const date = (iso: string | null) => (iso ? iso.slice(0, 10).split("-").reverse().join("/") : null);

/**
 * Part des règlements par ligne SROT et par mois, comme la page : un bloc par exercice (antérieurs,
 * courant), le total retenu, puis le hors SROT par motif.
 */
export function feuilleReglementsSrot(etat: EtatSrotReglements): Cellule[][] {
  const lignes: Cellule[][] = [["Ligne SROT", "Code", ...MOIS, "TOTAL"]];
  for (const bloc of etat.blocs) {
    lignes.push([bloc.titre, null, ...bloc.mois.map(Number), Number(bloc.total)]);
    for (const l of bloc.lignes) lignes.push([`  ${l.libelle}`, l.code, ...l.mois.map(Number), Number(l.total)]);
  }
  lignes.push(["Retenu en SROT", null, ...etat.total.mois.map(Number), Number(etat.total.total)]);
  for (const h of etat.hors_srot) lignes.push([`Hors SROT · ${h.motif}`, null, ...h.mois.map(Number), Number(h.total)]);
  return lignes;
}

export function feuilleLignesReglements(lignes: LigneReglement[]): Cellule[][] {
  return [
    ["Date", "Ordonnance", "N° règlement", "Exercice", "Titre", "Nature", "Libellé nature", "Mode", "Catégorie", "Bénéficiaire", "Montant", "Statut", "Ligne SROT", "Motif", "Règle"],
    ...lignes.map((l): Cellule[] => [
      date(l.date),
      l.ordonnance,
      l.numero_reglement,
      l.exercice.libelle,
      l.titre,
      l.nature,
      l.libelle_nature,
      l.mode,
      l.categorie,
      l.beneficiaire,
      Number(l.montant),
      l.statut.libelle,
      l.code_srot,
      l.motif,
      l.decision ? "Décision" : l.regle_ordre,
    ]),
  ];
}
