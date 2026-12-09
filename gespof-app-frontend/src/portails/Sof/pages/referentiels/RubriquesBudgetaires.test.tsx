import { beforeEach, describe, expect, it, vi } from "vitest";
import { fireEvent, render, screen, waitFor, within } from "@testing-library/react";
import {
  deplacerRubriqueRecette,
  enregistrerRubriqueRecette,
  listerRubriquesDepenses,
  listerRubriquesRecettes,
} from "@/portails/Sof/api/referentiels/referentiel";
import type { RubriqueRecetteNoeud } from "@/portails/Sof/types/referentiel.interface";
import RubriquesBudgetaires from "./RubriquesBudgetaires";

const auth = vi.hoisted(() => ({ roles: ["CHEF_SOF"] as string[] }));

vi.mock("@/shared/hooks/use-auth", () => ({
  useAuth: () => ({ hasAnyRole: (roles: string[]) => roles.some((r) => auth.roles.includes(r)) }),
}));
vi.mock("@/portails/Sof/api/referentiels/referentiel", () => ({
  listerRubriquesRecettes: vi.fn(),
  listerRubriquesDepenses: vi.fn(),
  creerRubriqueRecette: vi.fn(),
  creerRubriqueDepense: vi.fn(),
  enregistrerRubriqueRecette: vi.fn(async () => ({})),
  enregistrerRubriqueDepense: vi.fn(async () => ({})),
  deplacerRubriqueRecette: vi.fn(async () => ({})),
  deplacerRubriqueDepense: vi.fn(async () => ({})),
}));

function noeud(
  code: string,
  libelle: string,
  parent: string | null,
  enfants: RubriqueRecetteNoeud[] = [],
  titre = false,
): RubriqueRecetteNoeud {
  return {
    code,
    libelle,
    niveau: 1,
    niveau_libelle: "",
    ordre: 0,
    code_tofe: null,
    actif: true,
    section: "recettes_fiscales",
    section_libelle: "Recettes fiscales",
    code_synthetique: titre,
    est_racine: parent === null,
    parent_code: parent,
    parent_libelle: null,
    enfants,
  };
}

// REC-G03 RECETTES FISCALES ─┬─ 300 A. DOUANES
//                            └─ REC-G04 B. TAXES ── 187 TAXES SUR ACTIV.
const arbre = [
  noeud(
    "REC-G03",
    "RECETTES FISCALES",
    null,
    [
      noeud("300", "A. DOUANES", "REC-G03"),
      noeud("REC-G04", "B. TAXES", "REC-G03", [noeud("187", "TAXES SUR ACTIV.", "REC-G04")], true),
    ],
    true,
  ),
];

function ligne(code: string): HTMLElement {
  const cellule = screen.getAllByText(code).find((el) => el.closest("[draggable]"));
  const l = cellule?.closest("[draggable]");
  if (!(l instanceof HTMLElement)) throw new Error(`ligne ${code} absente`);
  return l;
}

const transfert = () => ({ setData: vi.fn(), effectAllowed: "", dropEffect: "" });

describe("Nomenclature SROT", () => {
  beforeEach(() => {
    vi.mocked(listerRubriquesRecettes).mockResolvedValue({ rubriques: arbre });
    vi.mocked(listerRubriquesDepenses).mockResolvedValue({ rubriques: [] });
    vi.mocked(deplacerRubriqueRecette).mockClear();
    vi.mocked(enregistrerRubriqueRecette).mockClear();
    auth.roles = ["CHEF_SOF"];
  });

  it("aligne les libellés dans leur colonne, en retrait selon la profondeur réelle", async () => {
    render(<RubriquesBudgetaires />);

    const libelleTaxes = await screen.findByText("B. TAXES");
    const libelleActiv = screen.getByText("TAXES SUR ACTIV.");
    // Le code n'est pas dans la cellule du libellé : les libellés d'un même niveau s'alignent.
    expect(libelleTaxes.parentElement?.textContent).not.toContain("REC-G04");
    expect(libelleTaxes.parentElement?.style.paddingLeft).toBe("30px");
    expect(libelleActiv.parentElement?.style.paddingLeft).toBe("50px");
  });

  it("glisser une rubrique au milieu d'une autre la range dedans, en dernier", async () => {
    render(<RubriquesBudgetaires />);
    await screen.findByText("A. DOUANES");
    fireEvent.click(screen.getByRole("button", { name: /Déplacer/ }));

    fireEvent.dragStart(ligne("300"), { dataTransfer: transfert() });
    // jsdom : hauteur de ligne nulle → zone « dans ».
    fireEvent.dragOver(ligne("REC-G04"), { dataTransfer: transfert() });
    fireEvent.drop(ligne("REC-G04"), { dataTransfer: transfert() });

    await waitFor(() =>
      expect(deplacerRubriqueRecette).toHaveBeenCalledWith("300", {
        parent_code: "REC-G04",
        position: 1,
      }),
    );
  });

  it("refuse de ranger une rubrique sous sa propre sous-rubrique", async () => {
    render(<RubriquesBudgetaires />);
    await screen.findByText("A. DOUANES");
    fireEvent.click(screen.getByRole("button", { name: /Déplacer/ }));

    fireEvent.dragStart(ligne("REC-G03"), { dataTransfer: transfert() });
    fireEvent.drop(ligne("187"), { dataTransfer: transfert() });

    await new Promise((r) => setTimeout(r, 0));
    expect(deplacerRubriqueRecette).not.toHaveBeenCalled();
  });

  it("changer le parent dans la fiche déplace la rubrique en dernier sous ce parent, sans renvoyer l'ordre", async () => {
    render(<RubriquesBudgetaires />);
    fireEvent.click(await screen.findByText("A. DOUANES"));

    const fiche = await screen.findByRole("dialog");
    fireEvent.change(within(fiche).getByRole("combobox", { name: "Parent" }), {
      target: { value: "REC-G04" },
    });
    fireEvent.click(within(fiche).getByRole("button", { name: /Enregistrer/ }));

    await waitFor(() =>
      expect(deplacerRubriqueRecette).toHaveBeenCalledWith("300", {
        parent_code: "REC-G04",
        position: 1,
      }),
    );
    expect(vi.mocked(enregistrerRubriqueRecette).mock.calls[0][1]).not.toHaveProperty("ordre");
  });

  it("lecture seule : pas de déplacement ni de choix du parent", async () => {
    auth.roles = ["AGENT_SOF"];
    render(<RubriquesBudgetaires />);
    await screen.findByText("A. DOUANES");
    expect((screen.getByRole("button", { name: /Déplacer/ }) as HTMLButtonElement).disabled).toBe(true);

    fireEvent.click(screen.getByText("A. DOUANES"));
    const fiche = await screen.findByRole("dialog");
    expect(within(fiche).getByText(/^REC-G03 ·/)).toBeTruthy(); // parent affiché, non modifiable
    expect(within(fiche).queryByRole("combobox", { name: "Parent" })).toBeNull();
  });
});
