import type { EtatSrotTva, MandatTva } from "@/portails/Sof/api/recettes/traitement-tva";

type Cellule = string | number | null;

/**
 * Feuille « TCD TVA DC » : une ligne par code SROT et par mois, en FCFA. Le RD Model lit ces trois
 * colonnes (SOMME.SI.ENS sur CODE et MOIS).
 */
export function feuilleTcdTva(etat: EtatSrotTva): Cellule[][] {
  const lignes: Cellule[][] = [["CODE", "MOIS", "MONTANT"]];
  for (const l of etat.lignes) {
    l.total.forEach((montant, i) => {
      if (Number(montant) !== 0) lignes.push([l.code, i + 1, Number(montant)]);
    });
  }
  return lignes;
}

const iso = (date: string | null) => (date ? date.slice(0, 10).split("-").reverse().join("/") : "");

/** Feuille de détail : un mandat retenu par ligne, avec son règlement IG. */
export function feuilleMandatsTva(mandats: MandatTva[]): Cellule[][] {
  return [
    ["CODE", "MOIS", "EXERCICE", "SOCIÉTÉ", "DAT_REGL", "N_EMIS", "N_REGL", "D_EMIS", "MATRIC", "BÉNÉFICIAIRE", "MONTANT DC", "REG (IG)", "DATE IG", "N_REGL IG"],
    ...mandats.map((m): Cellule[] => [
      m.ligne_srot,
      m.mois,
      m.exercice_libelle,
      m.petrole ? "Pétrole" : "Hors pétrole",
      iso(m.dat_regl),
      m.n_emis,
      m.n_regl,
      iso(m.d_emis),
      m.matricule,
      m.beneficiaire,
      Number(m.montant),
      m.reglement ? Number(m.reglement.montant) : null,
      iso(m.reglement?.d_cpta ?? null),
      m.reglement?.n_regl ?? null,
    ]),
  ];
}
