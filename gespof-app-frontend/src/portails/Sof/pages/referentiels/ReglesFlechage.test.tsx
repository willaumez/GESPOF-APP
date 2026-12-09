import { beforeEach, describe, expect, it, vi } from "vitest";
import { fireEvent, render, screen, waitFor, within } from "@testing-library/react";
import { MemoryRouter } from "react-router-dom";
import {
  lireDomainesFlechage,
  lireImpactFlechage,
  testerFlechage,
} from "@/portails/Sof/api/referentiels/regles-flechage";
import type {
  ChaineFlechageVue,
  DomainesFlechageVue,
  ResultatTestFlechage,
  TableDecisionVue,
} from "@/portails/Sof/types/regles-flechage.interface";
import ReglesFlechage from "./ReglesFlechage";

const auth = vi.hoisted(() => ({ roles: ["CHEF_SOF"] as string[] }));

vi.mock("@/shared/hooks/use-auth", () => ({
  useAuth: () => ({ hasAnyRole: (roles: string[]) => roles.some((r) => auth.roles.includes(r)) }),
}));
vi.mock("@/portails/Sof/hooks/PeriodeContext", () => ({
  usePeriode: () => ({ periodeSof: { id: 4, exercice_annee: 2024, mois: 1 } }),
}));
vi.mock("@/portails/Sof/api/referentiels/regles-flechage", () => ({
  lireDomainesFlechage: vi.fn(),
  lireImpactFlechage: vi.fn(),
  testerFlechage: vi.fn(),
  lireValeursFlechage: vi.fn(async () => ({ colonne: "CATEGORIE", domaine: "corresp_depense", valeurs: [] })),
  lireCouvertureFlechage: vi.fn(),
}));
vi.mock("@/portails/Sof/api/depenses/depenses-automatisees", () => ({
  recalculerDepensesAutomatisees: vi.fn(),
}));
vi.mock("@/portails/Sof/api/referentiels/referentiels-parametrables", () => ({
  creerBrouillonReferentiel: vi.fn(),
}));

const version = { numero: 1, date_effet: "2024-01-01", publie_le: null, auteur: null, motif: null, empreinte: null };

function table(code: string, colonnes: [string, string, string?][], lignes: Record<string, unknown>[], enVigueur = true): TableDecisionVue {
  return {
    code,
    libelle: `Table ${code}`,
    source_origine: "VBA",
    description: null,
    colonnes: colonnes.map(([c, role, expression], i) => ({
      code: c,
      libelle: null,
      role,
      type: "texte",
      expression: expression ?? null,
      ordre: i + 1,
    })),
    version_en_vigueur: enVigueur ? version : null,
    brouillon: null,
    lignes: lignes.map((v, i) => ({
      cle: String(i),
      priorite: Number(v.priorite),
      variante: "TOUTES",
      valeurs: v,
      motif: (v.motif as string) ?? null,
      actif: true,
    })),
  };
}

function chaine(code: string, domaine: ChaineFlechageVue["domaine"], etapes: [string, string | null][]): ChaineFlechageVue {
  return {
    code,
    domaine,
    libelle: code,
    nomenclature: domaine === "corresp_recette" ? "recettes" : "depenses",
    etapes: etapes.map(([t, condition], i) => ({
      etape: t === "CDEL_EXERCICE" ? 0 : i,
      table: t,
      entrees: {},
      condition,
      sortie: "CODE",
      avant_chaine: t === "CDEL_EXERCICE",
    })),
  };
}

const vue: DomainesFlechageVue = {
  date: "2024-01-31",
  variante: { compat_excel: true, variante: "COMPAT", libelle: "Compatible Excel", source: "environnement" },
  libelles_codes: { depenses: { AL: "ASSURANCE MALADIE", C: "B. DETTE PUBLIQUE" }, recettes: {} },
  domaines: [
    {
      onglet: "corr",
      libelle: "Correspondants",
      domaines: ["corresp_recette", "corresp_depense"],
      chaines: [
        chaine("CORRESPONDANTS_RECETTES", "corresp_recette", [["CORR_RECETTES", null]]),
        chaine("CORRESPONDANTS_DEPENSES", "corresp_depense", [["CORR_DEPENSES", null]]),
      ],
      tables: [
        table("CORR_RECETTES", [["CATEGORIE", "ENTREE"], ["CODE", "SORTIE"]], [{ priorite: 10, CATEGORIE: "Assurance Maladie CNAMGS", CODE: "AAA" }]),
        table("CORR_DEPENSES", [["CATEGORIE", "ENTREE"], ["C_IT", "ENTREE"], ["CODE", "SORTIE"]], [{ priorite: 10, CATEGORIE: "Assurance Maladie CNAMGS", C_IT: "", CODE: "AL" }]),
      ],
    },
    {
      onglet: "ord",
      libelle: "Règlements sur ordonnances",
      domaines: ["reglement"],
      chaines: [chaine("REGLEMENTS_ORDONNANCES", "reglement", [["REGLEMENTS", null]])],
      tables: [
        table(
          "REGLEMENTS",
          [["CATEG", "ENTREE"], ["MDR", "ENTREE"], ["NAT3", "DERIVEE", "ent(NAT/1000)"], ["CODE", "SORTIE"]],
          [
            { priorite: 10, CATEG: "!REG|TPG", MDR: "", NAT3: "", CODE: "(vide)", motif: "Catégorie hors REG et TPG" },
            { priorite: 20, CATEG: "", MDR: ">=700", NAT3: "", CODE: "(vide)" },
            { priorite: 100, CATEG: "REG", MDR: "", NAT3: "", CODE: "C" },
          ],
        ),
      ],
    },
    {
      onglet: "cd",
      libelle: "Crédits délégués",
      domaines: ["credit_delegue"],
      chaines: [chaine("CREDITS_DELEGUES", "credit_delegue", [["CDEL_EXERCICE", null], ["CDEL_CODE", null]])],
      tables: [
        table("CDEL_EXERCICE", [["C_REF1", "ENTREE"], ["EXERCICE", "SORTIE"]], [], false),
        table("CDEL_CODE", [["EXERCICE", "ENTREE"], ["C_NOP", "ENTREE"], ["CODE", "SORTIE"]], [{ priorite: 10, EXERCICE: "Courant", C_NOP: "N|B", CODE: "AI" }]),
      ],
    },
  ],
};

function afficher() {
  return render(
    <MemoryRouter>
      <ReglesFlechage />
    </MemoryRouter>,
  );
}

describe("Règles de fléchage", () => {
  beforeEach(() => {
    auth.roles = ["CHEF_SOF"];
    vi.mocked(lireDomainesFlechage).mockResolvedValue(vue);
    vi.mocked(lireImpactFlechage).mockResolvedValue({ table: null, nombre_periodes: 0, periodes: [] });
    vi.mocked(testerFlechage).mockReset();
  });

  it("lit les règles à la fin du mois de la période et affiche les versions en vigueur", async () => {
    afficher();

    expect(await screen.findByText("Règles en vigueur au 31/01/2024 :")).toBeTruthy();
    expect(lireDomainesFlechage).toHaveBeenCalledWith({ periodeId: 4 }, expect.anything());
    expect(screen.getByText(/Compatible Excel/)).toBeTruthy();
  });

  it("génère les colonnes depuis les métadonnées et lit les conditions en clair", async () => {
    afficher();
    fireEvent.click(await screen.findByRole("tab", { name: "Règlements sur ordonnances" }));

    const tableRegles = screen.getByRole("region", { name: "Table REGLEMENTS" });
    const entetes = within(tableRegles).getAllByRole("columnheader").map((th) => th.textContent);
    expect(entetes).toEqual(["Priorité", "CATEG", "MDR", "NAT3ƒ", "→ CODE", "Variante", "Motif"]);
    expect(within(tableRegles).getByText("hors REG, TPG")).toBeTruthy();
    expect(within(tableRegles).getByText("≥ 700")).toBeTruthy();
    expect(within(tableRegles).getAllByText("non retenue")).toHaveLength(2);
    expect(within(tableRegles).getByText("C").getAttribute("title")).toBe("B. DETTE PUBLIQUE");
  });

  it("annonce une table sans version en vigueur à la date", async () => {
    afficher();
    fireEvent.click(await screen.findByRole("tab", { name: "Crédits délégués" }));

    expect(screen.getByText("Aucune version publiée en vigueur au 31/01/2024 pour CDEL_EXERCICE.")).toBeTruthy();
  });

  it("le testeur envoie le domaine de l'onglet et surligne la règle retenue", async () => {
    const resultat: ResultatTestFlechage = {
      trouve: true,
      code: "AI",
      libelle: "G. CREDITS DELEGUES",
      motif: null,
      titre: 3,
      titre_bud: null,
      titre_ab: null,
      type_exercice: "courant",
      nature: 611101,
      anomalies: [],
      meta: {},
      domaine: "credit_delegue",
      date: "2024-01-31",
      compat_excel: true,
      variante: vue.variante,
      trace: [{ etape: 1, table: "CDEL_CODE", version: 1, priorite: 10, motif: null }],
      message: "",
    };
    vi.mocked(testerFlechage).mockResolvedValue({ resultat });
    afficher();
    fireEvent.click(await screen.findByRole("tab", { name: "Crédits délégués" }));

    fireEvent.change(screen.getByLabelText("c_ref1"), { target: { value: "2401234567" } });
    fireEvent.change(screen.getByLabelText("c_ref2"), { target: { value: "611101" } });
    fireEvent.click(screen.getByRole("button", { name: /Tester/ }));

    await waitFor(() =>
      expect(testerFlechage).toHaveBeenCalledWith({
        domaine: "credit_delegue",
        entrees: { c_nop: "N", c_ref1: "2401234567", c_ref2: "611101" },
        date: "2024-01-31",
      }),
    );
    const zone = await screen.findByRole("region", { name: "Résultat du test" });
    expect(within(zone).getByText("AI")).toBeTruthy();
    const ligneRetenue = screen.getByRole("region", { name: "Table CDEL_CODE" }).querySelector("tr[data-retenue='oui']");
    expect(ligneRetenue?.textContent).toContain("AI");
  });

  it("correspondants : le sens choisit la table et le domaine du test", async () => {
    vi.mocked(testerFlechage).mockResolvedValue({ resultat: { ...({} as ResultatTestFlechage), trace: [], anomalies: [], variante: vue.variante } });
    afficher();
    await screen.findByRole("region", { name: "Table CORR_DEPENSES" });
    expect(screen.queryByRole("region", { name: "Table CORR_RECETTES" })).toBeNull();

    fireEvent.click(screen.getByRole("button", { name: "Recettes" }));
    expect(screen.getByRole("region", { name: "Table CORR_RECETTES" })).toBeTruthy();
    fireEvent.click(screen.getByRole("button", { name: /Tester/ }));
    await waitFor(() => expect(vi.mocked(testerFlechage).mock.calls[0][0].domaine).toBe("corresp_recette"));
  });

  it("sans le rôle Chef SOF : ni « Modifier les règles » ni « Recalculer »", async () => {
    auth.roles = ["AGENT_SOF"];
    vi.mocked(lireImpactFlechage).mockResolvedValue({
      table: null,
      nombre_periodes: 1,
      periodes: [{ periode: { id: 4, annee: 2024, mois: 1, statut: "ouverte" }, lignes: 3, pages: [] }],
    });
    afficher();

    expect(await screen.findByText(/1 période a été fléchée/)).toBeTruthy();
    expect(screen.queryByRole("button", { name: "Modifier les règles" })).toBeNull();
    expect(screen.queryByRole("button", { name: /Recalculer/ })).toBeNull();
    expect(screen.getByRole("button", { name: "Couverture" })).toBeTruthy();
  });
});
