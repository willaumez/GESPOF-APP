import { describe, expect, it } from "vitest";
import type { NoeudSrot } from "@/portails/Sof/types/regles-flechage.interface";
import { saisieDepuisGroupe } from "./a-traiter";
import { filtrerArbre, ligneParDefaut, lignesChoisissables, trouverLigne } from "./arbre-srot";

function n(code: string, libelle: string, p: Partial<NoeudSrot> = {}): NoeudSrot {
  return {
    code,
    libelle,
    niveau: 1,
    groupe: false,
    detail: false,
    provisoire: false,
    choisissable: true,
    chemin: [],
    regles: [],
    enfants: [],
    ...p,
  };
}

const arbre: NoeudSrot[] = [
  n("DEP-G11", "C. Biens et services", {
    groupe: true,
    choisissable: false,
    enfants: [
      n("X", "Locations", { chemin: ["C. Biens et services"], regles: [{} as never] }),
      n("Z", "Autres biens et services", { chemin: ["C. Biens et services"] }),
      n("DEP-G04", "Rappels pensions", { provisoire: true, choisissable: false, chemin: ["C. Biens et services"] }),
    ],
  }),
  n("I", "E. Dépenses d'investissement", { enfants: [n("J", "Dont ANGT", { detail: true, choisissable: false })] }),
];

describe("arbre de la nomenclature", () => {
  it("cherche par code ou libellé en gardant les regroupements parents", () => {
    const res = filtrerArbre(arbre, "locat");
    expect(res).toHaveLength(1);
    expect(res[0].enfants.map((e) => e.code)).toEqual(["X"]);
    // Un code provisoire ne se cherche pas.
    expect(filtrerArbre(arbre, "DEP-G04")).toEqual([]);
    expect(filtrerArbre(arbre, "")).toBe(arbre);
  });

  it("ne propose comme destination que les lignes choisissables, avec leur regroupement", () => {
    expect(lignesChoisissables(arbre)).toEqual([
      { code: "X", libelle: "Locations", regroupement: "C. Biens et services" },
      { code: "Z", libelle: "Autres biens et services", regroupement: "C. Biens et services" },
      { code: "I", libelle: "E. Dépenses d'investissement", regroupement: "" },
    ]);
  });

  it("trouve une ligne et choisit par défaut la première qui reçoit des règles", () => {
    expect(trouverLigne(arbre, "J")?.libelle).toBe("Dont ANGT");
    expect(trouverLigne(arbre, "DEP-G11")).toBeNull();
    expect(ligneParDefaut(arbre)?.code).toBe("X");
  });
});

describe("opérations à traiter", () => {
  const groupe = { table: null, regle: null, motif: "", nombre: 1, montant: "1", a_traiter: true, libelle: "", type_libelle: "" };

  it("pré-remplit l'éditeur avec la valeur du groupe", () => {
    expect(saisieDepuisGroupe({ ...groupe, domaine: "corresp_depense", valeurs: { categorie: "Fonds de Garantie" } })).toEqual({
      type: "CORR_DEPENSES",
      categorie: "Fonds de Garantie",
    });
    expect(saisieDepuisGroupe({ ...groupe, domaine: "avance", valeurs: { exercice: "exercice", nature_ig: "48", titre: "" } })).toEqual({
      type: "ABCD",
      exercice: "exercice",
      natures_ig: "48",
    });
    expect(
      saisieDepuisGroupe({ ...groupe, domaine: "reglement", valeurs: { exercice: "anterieur", titre: "7", nature: "701000" } }),
    ).toEqual({ type: "REGLEMENTS", exercice: "anterieur", titre: undefined, natures: { mode: "exactes", valeurs: "701000" } });
    expect(saisieDepuisGroupe({ ...groupe, domaine: "credit_delegue", valeurs: { nature_operation: "R" } })).toBeNull();
  });
});
