import { describe, expect, it, vi } from "vitest";
import { render, screen } from "@testing-library/react";
import { GrilleReferentiel } from "./GrilleReferentiel";
import type {
  ReferentielColonneParam,
  ReferentielLigneParam,
} from "@/portails/Sof/types/referentiel-parametrable.interface";
import {
  validerSyntaxeCellule,
  normaliserValeurEnvoi,
} from "@/portails/Sof/lib/referentiel-parametrable";

const colonnesListe: ReferentielColonneParam[] = [
  {
    code: "CODE",
    libelle: "Code",
    type: "texte",
    role: "CLE",
    obligatoire: true,
    systeme: true,
    ordre: 1,
  },
  {
    code: "LIBELLE",
    libelle: "Libellé",
    type: "texte",
    role: "ATTRIBUT",
    obligatoire: false,
    systeme: false,
    ordre: 2,
  },
];

const lignesListe: ReferentielLigneParam[] = [
  {
    cle: "4",
    valeurs: { CODE: "4", LIBELLE: "IS pétrole" },
    priorite: null,
    variante: "TOUTES",
    actif: true,
  },
];

const colonnesDecision: ReferentielColonneParam[] = [
  {
    code: "CATEG",
    libelle: "Catégorie",
    type: "texte",
    role: "ENTREE",
    obligatoire: true,
    systeme: true,
    ordre: 1,
  },
  {
    code: "CODE_SROT",
    libelle: "Code SROT",
    type: "texte",
    role: "SORTIE",
    obligatoire: true,
    systeme: true,
    ordre: 2,
  },
];

const lignesDecision: ReferentielLigneParam[] = [
  {
    cle: "00010",
    valeurs: { CATEG: "REG", CODE_SROT: "A1" },
    priorite: 10,
    variante: "COMPAT",
    actif: true,
  },
];

describe("referentiel-parametrable helpers", () => {
  it("valide la syntaxe des cellules de décision", () => {
    expect(validerSyntaxeCellule("", "ENTREE")).toBeNull();
    expect(validerSyntaxeCellule("A|B", "ENTREE")).toBeNull();
    expect(validerSyntaxeCellule(">=700", "ENTREE")).toBeNull();
    expect(validerSyntaxeCellule("(vide)", "SORTIE")).toBeNull();
  });

  it("normalise montants pour l'API", () => {
    expect(normaliserValeurEnvoi("1 234,56", "montant")).toBe("1234.56");
  });
});

describe("GrilleReferentiel", () => {
  it("affiche une grille LISTE en lecture seule", () => {
    render(
      <GrilleReferentiel
        nature="LISTE"
        colonnes={colonnesListe}
        lignes={lignesListe}
        lectureSeule
      />,
    );
    expect(screen.getByText("IS pétrole")).toBeTruthy();
    // Colonne « Clé » + cellule CODE : la clé « 4 » est affichée deux fois.
    expect(screen.getAllByText("4")).toHaveLength(2);
    expect(screen.getByText(/Lecture seule/i)).toBeTruthy();
  });

  it("affiche une TABLE_DECISION avec priorité et badge variante", () => {
    const onMeta = vi.fn();
    render(
      <GrilleReferentiel
        nature="TABLE_DECISION"
        colonnes={colonnesDecision}
        lignes={lignesDecision}
        lectureSeule={false}
        onModifierMeta={onMeta}
      />,
    );
    expect(screen.getByText("COMPAT")).toBeTruthy();
    expect(screen.getByDisplayValue("10")).toBeTruthy();
    expect(screen.getByText(/vide ou \*/i)).toBeTruthy();
  });
});
