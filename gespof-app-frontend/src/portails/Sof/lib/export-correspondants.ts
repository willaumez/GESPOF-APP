import type { ControleDsi, EtatSensSrot, MontantCompte } from "@/portails/Sof/api/recettes/traitement-correspondants";
import type { Cellule } from "./export-recettes";

/** Feuilles Excel des pages des correspondants : en-têtes en première ligne, montants en FCFA. */

const MOIS = ["JANVIER", "FÉVRIER", "MARS", "AVRIL", "MAI", "JUIN", "JUILLET", "AOÛT", "SEPTEMBRE", "OCTOBRE", "NOVEMBRE", "DÉCEMBRE"];
const sens = (s: string) => (s === "RECETTE" ? "Recettes" : "Dépenses");
const nombre = (m: string | null) => (m === null ? null : Number(m));

/**
 * Une ligne par compte et par code. Un compte dont un seul mois est écarté a deux lignes, pour que la
 * somme d'un code reste celle de la SROT.
 */
export function feuilleComptesCorrespondants(montants: MontantCompte[]): Cellule[][] {
  const lignes = new Map<string, Cellule[]>();
  for (const m of montants) {
    const code = m.ligne_srot && m.statut.code === "RETENU" ? m.ligne_srot.code : m.statut.libelle;
    const cle = `${m.compte}|${code}`;
    const ligne = lignes.get(cle) ?? [m.categorie, m.compte, m.libelle, ...Array<Cellule>(12).fill(null), code];
    ligne[2 + m.mois] = Number(m.montant);
    lignes.set(cle, ligne);
  }
  return [["Catégorie", "C_IT", "Libellé", ...MOIS, "Code"], ...lignes.values()];
}

/** Lignes SROT × 12 mois, total, puis le bloc « Hors SROT ». */
export function feuilleSrotCorrespondants(etat: EtatSensSrot): Cellule[][] {
  const total: Cellule[] = ["", "Total reporté dans la SROT", ...etat.total.mois.map(Number), Number(etat.total.total)];
  return [
    ["Code", "Libellé", ...MOIS, "TOTAL"],
    ...etat.lignes.map((l): Cellule[] => [l.code, l.libelle, ...l.mois.map(Number), Number(l.total)]),
    total,
    ...etat.hors_srot.map((h): Cellule[] => ["Hors SROT", [h.categorie, h.motif].filter(Boolean).join(" · "), ...h.mois.map(Number), Number(h.total)]),
  ];
}

export const feuilleEcartsLignes = (c: ControleDsi): Cellule[][] => [
  ["Sens", "Ligne SROT", "Mois", "Chaîne", "Fichier DSI", "Écart"],
  ...c.lignes.map((l): Cellule[] => [sens(l.sens), l.ligne_srot, l.mois, Number(l.chaine), Number(l.dsi), Number(l.ecart)]),
];

export const PRESENCES = { CHAINE: "Absent du fichier DSI", DSI: "Absent de la chaîne", LES_DEUX: "Montants différents" } as const;

export const feuilleEcartsComptes = (c: ControleDsi): Cellule[][] => [
  ["Sens", "Compte", "Mois", "Chaîne", "Fichier DSI", "Écart", "Raison"],
  ...c.comptes.map((l): Cellule[] => [sens(l.sens), l.compte, l.mois, nombre(l.chaine), nombre(l.dsi), Number(l.ecart), PRESENCES[l.presence]]),
];

export const feuilleCategoriesDsi = (c: ControleDsi): Cellule[][] => [
  ["Compte", "Catégorie du référentiel", "Catégorie du fichier DSI"],
  ...c.categories.map((l): Cellule[] => [l.compte, l.referentiel, l.dsi]),
];
