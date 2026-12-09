import { describe, expect, it } from "vitest";
import type { LigneRegleVue, TableDecisionVue } from "@/portails/Sof/types/regles-flechage.interface";
import {
  cheminPageDepenses,
  colonnesAffichees,
  exerciceDeduitAvance,
  formaterCondition,
  formaterDate,
  formaterSortie,
  libelleEtape,
  ligneCorrespond,
  reglesRetenues,
} from "./format";

describe("règles de fléchage : cellules lisibles", () => {
  it("lit les conditions", () => {
    expect(formaterCondition("!REG|TPG")).toBe("hors REG, TPG");
    expect(formaterCondition(">=700")).toBe("≥ 700");
    expect(formaterCondition("<= 99")).toBe("≤ 99");
    expect(formaterCondition("1..5")).toBe("de 1 à 5");
    expect(formaterCondition("")).toBe("toute valeur");
    expect(formaterCondition(null)).toBe("toute valeur");
    expect(formaterCondition("Assurance Maladie CNAMGS")).toBe("Assurance Maladie CNAMGS");
    expect(formaterCondition("661901|669101")).toBe("661901, 669101");
  });

  it("lit les sorties", () => {
    expect(formaterSortie("(vide)")).toBe("non retenue");
    expect(formaterSortie("")).toBe("—");
    expect(formaterSortie("=TITRE")).toBe("valeur de TITRE");
    expect(formaterSortie("AL")).toBe("AL");
  });

  it("génère les colonnes depuis les métadonnées : conditions puis sorties, dans l'ordre", () => {
    const table = {
      colonnes: [
        { code: "CODE", libelle: null, role: "SORTIE", type: "texte", expression: null, ordre: 8 },
        { code: "NAT3", libelle: null, role: "DERIVEE", type: "entier", expression: "ent(NAT/1000)", ordre: 6 },
        { code: "CATEG", libelle: null, role: "ENTREE", type: "texte", expression: null, ordre: 1 },
      ],
    } as TableDecisionVue;
    const { conditions, sorties } = colonnesAffichees(table);
    expect(conditions.map((c) => c.code)).toEqual(["CATEG", "NAT3"]);
    expect(sorties.map((c) => c.code)).toEqual(["CODE"]);
  });

  it("libelle les étapes de la chaîne", () => {
    expect(
      libelleEtape({ etape: 2, table: "ABCD", entrees: {}, condition: "C_NAT < 100", sortie: "CODE", avant_chaine: false }),
    ).toBe("2 · ABCD si C_NAT < 100 → CODE");
    expect(
      libelleEtape({ etape: 0, table: "CDEL_EXERCICE", entrees: {}, condition: null, sortie: "EXERCICE", avant_chaine: true }),
    ).toBe("0 · CDEL_EXERCICE → EXERCICE (avant la chaîne)");
  });

  it("cherche dans les cellules, le motif et le libellé SROT des codes", () => {
    const ligne: LigneRegleVue = {
      cle: "00020",
      priorite: 20,
      variante: "TOUTES",
      valeurs: { MDR: ">=700", CODE: "AL" },
      motif: "Mode de règlement 7xx",
      actif: true,
    };
    const libelle = (c: string) => (c === "AL" ? "ASSURANCE MALADIE" : undefined);
    expect(ligneCorrespond(ligne, "≥ 700", libelle)).toBe(true);
    expect(ligneCorrespond(ligne, "assurance", libelle)).toBe(true);
    expect(ligneCorrespond(ligne, "7xx", libelle)).toBe(true);
    expect(ligneCorrespond(ligne, "zzz", libelle)).toBe(false);
  });

  it("déduit l'exercice d'une avance et date en JJ/MM/AAAA", () => {
    expect(exerciceDeduitAvance("4701-25", "2025-06-30")).toBe("EX");
    expect(exerciceDeduitAvance("4701-24", "2025-06-30")).toBe("ANT");
    expect(exerciceDeduitAvance("", "2025-06-30")).toBeNull();
    expect(formaterDate("2024-01-31")).toBe("31/01/2024");
  });

  it("repère les règles retenues par un test et les pages Dépenses", () => {
    const retenues = reglesRetenues([
      { table: "CDEL_EXERCICE", priorite: 10 },
      { table: "REGLEMENTS", ignoree: true, condition: "C_NAT >= 100" },
      { table: "TITRE_AB", priorite: 40 },
    ]);
    expect([...retenues]).toEqual(["CDEL_EXERCICE|10", "TITRE_AB|40"]);
    expect(cheminPageDepenses("ordonnances")).toBe("/sof/depenses/reglements");
    expect(cheminPageDepenses(null)).toBeNull();
  });
});
