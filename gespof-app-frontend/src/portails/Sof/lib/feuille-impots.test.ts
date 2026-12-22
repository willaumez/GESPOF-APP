import { describe, expect, it } from "vitest";
import type { DetailRf, EtatImpots, LigneImpots } from "@/portails/Sof/api/recettes/traitement-fiscal";
import type { OptionsReferentielFiscal } from "@/portails/Sof/api/referentiels/referentielFiscal";
import { feuilleImpots, ventilationParNature } from "./feuille-impots";

const douze = (janvier: string) => [janvier, ...Array.from({ length: 11 }, () => "0.00")];

const detail = (code_rf: string | null, libelle: string, montant: string, nature = "81"): DetailRf => ({
  code_rf,
  libelle,
  montants: douze(montant),
  natures: [{ table: "52", nature, libelle: `Nature ${nature}`, montants: douze(montant) }],
});

const ligne = (code: string, calcule: string, total: string, details: DetailRf[]): LigneImpots => ({
  code,
  libelle: `Ligne ${code}`,
  calcule: douze(calcule),
  ajustement: douze((Number(total) - Number(calcule)).toFixed(2)),
  reprise: Array.from({ length: 12 }, () => null),
  total: douze(total),
  cumul: total,
  detail: details,
});

const etat = {
  annee: 2022,
  mois: ["Janvier", "Février", "Mars", "Avril", "Mai", "Juin", "Juillet", "Août", "Septembre", "Octobre", "Novembre", "Décembre"],
  lignes: [
    ligne("110", "3000000.00", "3500000.00", [detail("RF2", "TVA", "3000000.00")]),
    ligne("200", "400000.00", "400000.00", []),
    ligne("187", "0.00", "250000.00", []),
  ],
  total: { montants: douze("4150000.00"), cumul: "4150000.00" },
  a_repartir: { ligne_srot: "200" },
  non_reporte: { montants: douze("10.00"), detail: [detail("RF90", "Pétrole", "10.00", "99")] },
} as unknown as EtatImpots;

const rf = (code: string, libelle: string, niveau: "RUBRIQUE" | "SOUS_RUBRIQUE" | "DETAIL", srot: string | null, actif = true) => ({
  code,
  libelle,
  niveau,
  ligne_srot: srot ? { code: srot, libelle: `Ligne ${srot}` } : null,
  petroliere: false,
  actif,
});

const codes = [
  rf("RF1", "Taxes", "RUBRIQUE", null),
  rf("RF10", "Taxe sur la valeur ajoutée", "SOUS_RUBRIQUE", "110"),
  rf("RF2", "TVA", "DETAIL", "110"),
  rf("RF11", "Autre sous-rubrique de la même ligne", "SOUS_RUBRIQUE", "110"),
  rf("RF12", "Ancienne", "DETAIL", null, false),
  rf("RF137", "À répartir", "RUBRIQUE", null),
  rf("RF138", "TOTAL", "RUBRIQUE", null),
] as unknown as OptionsReferentielFiscal["codes_rf"];

describe("feuille Impôts exportée", () => {
  const feuille = feuilleImpots(etat, codes, "RF137");
  const rangee = (libelle: string) => feuille.find((r) => r[0] === libelle);

  it("porte l’en-tête du RD Model et les mois", () => {
    expect(feuille[0]).toEqual(["Recettes Fiscales"]);
    expect(feuille[1]?.slice(0, 4)).toEqual(["Direction Générale des Impôts", "Code", "janvier", "février"]);
    expect(feuille[1]).toHaveLength(14);
  });

  it("met le total ajusté sur la sous-rubrique et le calculé sur le détail, en millions", () => {
    expect(rangee("Taxe sur la valeur ajoutée")?.slice(0, 3)).toEqual(["Taxe sur la valeur ajoutée", "110", 3.5]);
    expect(rangee("TVA")?.slice(0, 3)).toEqual(["TVA", null, 3]);
    expect(rangee("Taxes")?.slice(0, 3)).toEqual(["Taxes", null, 3.5]);
  });

  it("ne porte chaque code SROT qu’une fois, pour ne pas doubler la somme par code du RD Model", () => {
    const codesPortes = feuille.slice(2).map((r) => r[1]).filter(Boolean);
    expect(codesPortes).toEqual(["110", "187", "200"]);
    const somme = feuille.slice(2).filter((r) => r[1]).reduce((s, r) => s + Number(r[2]), 0);
    expect(somme).toBe(4.15);
  });

  it("finit par les lignes hors matrice, les recettes à répartir et le total, sans doublon", () => {
    expect(feuille.slice(-3).map((r) => r.slice(0, 3))).toEqual([
      ["Ligne 187", "187", 0.25],
      ["À répartir", "200", 0.4],
      ["TOTAL", null, 4.15],
    ]);
    // Paramètre absent ou inconnu : mêmes montants, libellés par défaut.
    expect(feuilleImpots(etat, codes.slice(0, 5), "").slice(-2).map((r) => r[2])).toEqual([0.4, 4.15]);
  });

  it("laisse de côté les codes RF inactifs", () => {
    expect(rangee("Ancienne")).toBeUndefined();
  });
});

describe("ventilation par nature", () => {
  it("donne une ligne par nature, de la plus grosse à la plus petite, natures pétrolières comprises", () => {
    expect(ventilationParNature(etat).map((n) => [n.nature, n.ligne_srot, n.cumul])).toEqual([
      ["81", "110", 3000000],
      ["99", null, 10],
    ]);
  });
});
