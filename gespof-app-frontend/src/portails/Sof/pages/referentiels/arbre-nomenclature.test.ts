import { describe, expect, it } from "vitest";
import type { RubriqueRecetteNoeud } from "@/portails/Sof/types/referentiel.interface";
import {
  aplatir,
  cleLigne,
  destinationDepot,
  placeActuelle,
  sousArbre,
  zoneDepot,
} from "./arbre-nomenclature";

function noeud(
  code: string,
  parent: string | null,
  enfants: RubriqueRecetteNoeud[] = [],
  titre = false,
): RubriqueRecetteNoeud {
  return {
    code,
    libelle: code,
    niveau: 1,
    niveau_libelle: "",
    ordre: 0,
    code_tofe: null,
    actif: true,
    section: "petrole",
    section_libelle: "Pétrole",
    code_synthetique: titre,
    est_racine: parent === null,
    parent_code: parent,
    enfants,
  };
}

/**
 * T1 ─┬─ A ── A1
 *     └─ B
 * T2 ── C
 */
const lignes = aplatir(
  [
    noeud("T1", null, [noeud("A", "T1", [noeud("A1", "A")]), noeud("B", "T1")], true),
    noeud("T2", null, [noeud("C", "T2")], true),
  ],
  "Recettes",
);
const toutDeplie = () => true;

describe("nomenclature : mise à plat", () => {
  it("garde l'ordre de l'arbre, les ancêtres et marque les titres", () => {
    expect(lignes.map((l) => l.code)).toEqual(["T1", "A", "A1", "B", "T2", "C"]);
    expect(lignes[2].chemin_parents).toEqual(["T1", "A"]);
    expect(lignes[0]).toMatchObject({ titre: true, nb_enfants: 2 });
    expect(lignes[1]).toMatchObject({ titre: false, nb_enfants: 1 });
  });

  it("distingue un même code dans les deux nomenclatures", () => {
    expect(cleLigne("Recettes", "AW")).not.toBe(cleLigne("Dépenses", "AW"));
  });

  it("le sous-arbre suit la rubrique", () => {
    expect([...sousArbre(lignes, "T1")].sort()).toEqual(["A", "A1", "B", "T1"]);
  });
});

describe("nomenclature : zone de dépôt", () => {
  it("quart haut avant, quart bas après, milieu dedans", () => {
    expect(zoneDepot(5, 40)).toBe("avant");
    expect(zoneDepot(20, 40)).toBe("dans");
    expect(zoneDepot(35, 40)).toBe("apres");
  });
});

describe("nomenclature : destination d'un glisser-déposer", () => {
  it("avant une rubrique d'une autre section : même parent qu'elle, juste avant", () => {
    const r = destinationDepot(lignes, "A1", "C", "avant", toutDeplie);
    expect(r).toMatchObject({
      ok: true,
      destination: { parent_code: "T2", position: 0 },
      origine: { parent_code: "A", position: 0 },
      memePlace: false,
    });
  });

  it("après une rubrique repliée ou sans enfant : juste après, au même niveau", () => {
    expect(destinationDepot(lignes, "C", "B", "apres", toutDeplie)).toMatchObject({
      destination: { parent_code: "T1", position: 2 },
    });
    expect(destinationDepot(lignes, "C", "A", "apres", () => false)).toMatchObject({
      destination: { parent_code: "T1", position: 1 },
    });
  });

  it("après une rubrique dépliée qui a des enfants : premier enfant", () => {
    expect(destinationDepot(lignes, "C", "A", "apres", toutDeplie)).toMatchObject({
      destination: { parent_code: "A", position: 0 },
    });
  });

  it("dedans : dernier enfant de la cible", () => {
    expect(destinationDepot(lignes, "C", "T1", "dans", toutDeplie)).toMatchObject({
      destination: { parent_code: "T1", position: 2 },
    });
  });

  it("réordonner entre frères : le rang ne compte pas la rubrique déplacée", () => {
    expect(destinationDepot(lignes, "A", "B", "apres", toutDeplie)).toMatchObject({
      destination: { parent_code: "T1", position: 1 },
      memePlace: false,
    });
    expect(destinationDepot(lignes, "B", "A", "avant", toutDeplie)).toMatchObject({
      destination: { parent_code: "T1", position: 0 },
    });
  });

  it("reposer une rubrique à sa place ne change rien", () => {
    expect(destinationDepot(lignes, "B", "A", "apres", () => false)).toMatchObject({
      memePlace: true,
    });
    expect(destinationDepot(lignes, "B", "B", "dans", toutDeplie)).toEqual({ ok: false, motif: null });
  });

  it("refuse de placer une rubrique sous ses propres sous-rubriques", () => {
    const r = destinationDepot(lignes, "T1", "A1", "dans", toutDeplie);
    expect(r.ok).toBe(false);
    expect(r.ok ? "" : r.motif).toContain("propres sous-rubriques");
  });

  it("racine : parent null", () => {
    expect(destinationDepot(lignes, "C", "T1", "avant", toutDeplie)).toMatchObject({
      destination: { parent_code: null, position: 0 },
    });
    expect(placeActuelle(lignes, "T2")).toEqual({ parent_code: null, position: 1 });
  });
});
