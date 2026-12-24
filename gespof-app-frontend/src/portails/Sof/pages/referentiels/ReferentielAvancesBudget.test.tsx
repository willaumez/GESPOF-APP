import { afterEach, beforeEach, describe, expect, it, vi } from "vitest";
import { cleanup, fireEvent, render, screen, waitFor, within } from "@testing-library/react";
import { QueryClient, QueryClientProvider } from "@tanstack/react-query";
import { MemoryRouter } from "react-router-dom";
import { ErreurApi } from "@/shared/lib/api";
import { MENU_SOF } from "@/portails/Sof/menu";
import type { MenuNavItem } from "@/shared/types/menu.interface";
import type { ReferentielAvancesBudget } from "@/portails/Sof/api/referentiels/referentielAvancesBudget";
import ReferentielAvancesBudgetPage from "./ReferentielAvancesBudget";

const etat = vi.hoisted(() => ({
  chef: true,
  requete: vi.fn(),
  contexte: { periodeId: 3 as number | null, periode: "2025-03", debut: "2025-03-01", fin: "2025-03-31" },
}));

vi.mock("@/shared/lib/api", async (original) => {
  const vrai = await original<typeof import("@/shared/lib/api")>();
  return { ...vrai, requeteApi: (...args: unknown[]) => etat.requete(...args) };
});
vi.mock("@/shared/hooks/use-auth", () => ({ useAuth: () => ({ hasAnyRole: () => etat.chef }) }));
vi.mock("@/portails/Sof/hooks/useContexteRequetesSof", () => ({ useContexteRequetesSof: () => etat.contexte }));

const cote = (code: string | null, motif: string | null = null) => ({ code_srot: code, libelle_srot: code ? `Ligne ${code}` : null, motif });
const titre = (code: number, libelle: string) => ({ code, libelle });

const referentiel: ReferentielAvancesBudget = {
  exercice: { annee: 2025, deux_chiffres: "25" },
  familles: [
    { compte: "4701-5", prefixe: "4701-5", lot: "ig-avances-4701" },
    { compte: "4706-1", prefixe: "4706-1", lot: "ig-avances-4706" },
  ],
  natures: [
    { id: 1, natures: ["51"], libelle: "51", exercice: cote("X"), anterieure: cote("D"), titre_budgetaire: 3, actif: true, modifie_par: null, modifie_le: "2025-01-01T00:00:00+01:00" },
    { id: 2, natures: ["31", "33"], libelle: "31, 33", exercice: cote(null, "Solde ou main-d’œuvre de l’exercice (dépenses manuelles)"), anterieure: cote("A"), titre_budgetaire: 0, actif: true, modifie_par: null, modifie_le: "2025-01-01T00:00:00+01:00" },
    { id: 3, natures: [], libelle: "vide", exercice: cote(null, "Nature absente"), anterieure: cote(null, "Nature absente"), titre_budgetaire: 0, actif: true, modifie_par: null, modifie_le: "2025-01-01T00:00:00+01:00" },
  ],
  titres: [
    { id: 10, grandes_natures: [66], libelle: "66", titre_avance: titre(2, "Personnel"), titre_credit_delegue: titre(2, "Personnel") },
    { id: 11, grandes_natures: [0], libelle: "00", titre_avance: titre(0, "inconnu"), titre_credit_delegue: titre(2, "Personnel") },
  ],
  options: {
    exercices: [
      { code: "EXERCICE", libelle: "Avance de l’exercice" },
      { code: "ANTERIEURE", libelle: "Avance antérieure" },
    ],
    titres: [titre(0, "inconnu"), titre(2, "Personnel"), titre(3, "Biens et services")],
    lignes_srot: [
      { code: "D", libelle: "Biens et services (ant.)", ligne_rd: 10 },
      { code: "X", libelle: "Locations", ligne_rd: 40 },
    ],
  },
};

const appels = (fin: string, methode?: string) =>
  etat.requete.mock.calls.filter(([url, options]) => String(url).split("?")[0].endsWith(fin) && (options as { method?: string } | undefined)?.method === methode);

beforeEach(() => {
  etat.chef = true;
  etat.requete.mockImplementation(async (url: string, options?: { method?: string; body?: string }) => {
    if (options?.method === "POST" && url.endsWith("/natures")) {
      const corps = JSON.parse(options.body ?? "{}");
      if (!corps.motif_anterieure && !corps.code_anterieure) throw new ErreurApi(400, "Refusé", { erreurs: { motif_anterieure: "Choisissez une ligne SROT, ou donnez le motif hors SROT." } });
      return { ...referentiel.natures[0], id: 9 };
    }
    if (options?.method) return {};
    if (url.includes("/tester")) {
      return {
        exercice: { code: "ANTERIEURE", libelle: "Avance antérieure" },
        nature: 602504,
        grande_nature: 60,
        titre: titre(3, "Biens et services"),
        source: "REGLEMENTS",
        code_srot: "D",
        libelle_srot: "Biens et services (ant.)",
        motif: null,
        regle: { ordre: 140, phrase: "Exercice antérieur, titre 3" },
        a_classer: false,
        titre_budgetaire: 3,
      };
    }
    return referentiel;
  });
});

afterEach(() => {
  cleanup();
  vi.clearAllMocks();
});

function afficher() {
  const client = new QueryClient({ defaultOptions: { queries: { retry: false } } });
  return render(
    <QueryClientProvider client={client}>
      <MemoryRouter>
        <ReferentielAvancesBudgetPage />
      </MemoryRouter>
    </QueryClientProvider>,
  );
}

const toutes = (e: MenuNavItem[]): MenuNavItem[] => e.flatMap((x) => [x, ...toutes(x.children ?? [])]);

describe("ReferentielAvancesBudget", () => {
  it("est dans le menu des référentiels, après les crédits délégués", () => {
    const chemins = toutes(MENU_SOF.sections.flatMap((s) => s.items)).map((e) => e.path);
    expect(chemins.indexOf("/sof/referentiels/avances-budget")).toBe(chemins.indexOf("/sof/referentiels/credits-delegues") + 1);
  });

  it("présente les quatre onglets", async () => {
    afficher();
    expect((await screen.findByTestId("regle-exercice")).textContent).toContain("finit par 25");
    expect(screen.getByText("ig-avances-4706")).toBeTruthy();

    fireEvent.click(screen.getByRole("tab", { name: /Natures à 2 chiffres/ }));
    const lignes = screen.getAllByTestId("nature-avance");
    expect(lignes).toHaveLength(3);
    expect(within(lignes[1]).getByText("Solde ou main-d’œuvre de l’exercice (dépenses manuelles)")).toBeTruthy();
    expect(within(lignes[2]).getAllByText("Nature absente")).toHaveLength(2);
    expect(screen.getByText(/653104/)).toBeTruthy();

    fireEvent.click(screen.getByRole("tab", { name: /Natures à 6 chiffres/ }));
    expect(screen.getByRole("link", { name: "Ouvrir le référentiel" }).getAttribute("href")).toBe("/sof/referentiels/reglements-ordonnances");

    fireEvent.click(screen.getByRole("tab", { name: /Titre budgétaire/ }));
    const titres = screen.getAllByTestId("titre-grande-nature");
    expect(within(titres[1]).getByText("0 · inconnu")).toBeTruthy();
    expect(within(titres[1]).getByText("2 · Personnel")).toBeTruthy();
  });

  it("« Tester » donne le titre, la règle et la ligne SROT", async () => {
    afficher();
    fireEvent.click(await screen.findByRole("tab", { name: /Natures à 6 chiffres/ }));
    fireEvent.change(screen.getByLabelText("Nature à tester"), { target: { value: "602504" } });
    fireEvent.click(screen.getByRole("button", { name: "Tester" }));
    const resultat = await screen.findByTestId("resultat-test");
    expect(resultat.textContent).toContain("Grande nature 60 → 3 · Biens et services");
    expect(resultat.textContent).toContain("Règle 140");
    const appel = etat.requete.mock.calls.find(([url]) => String(url).includes("/tester"));
    expect(String(appel![0])).toContain("exercice=ANTERIEURE");
    expect(String(appel![0])).toContain("nature=602504");
  });

  it("ajoute une nature, le motif hors SROT étant obligatoire", async () => {
    afficher();
    fireEvent.click(await screen.findByRole("tab", { name: /Natures à 2 chiffres/ }));
    fireEvent.click(screen.getByRole("button", { name: "Ajouter" }));
    fireEvent.change(await screen.findByLabelText("Natures"), { target: { value: "98" } });
    fireEvent.change(screen.getByLabelText("Avance de l’exercice"), { target: { value: "X" } });
    fireEvent.click(screen.getByRole("button", { name: "Enregistrer" }));
    expect(await screen.findByText("Choisissez une ligne SROT, ou donnez le motif hors SROT.")).toBeTruthy();

    fireEvent.change(screen.getByLabelText("Motif · Avance antérieure"), { target: { value: "Pas d’avance antérieure" } });
    fireEvent.click(screen.getByRole("button", { name: "Enregistrer" }));
    await waitFor(() => expect(appels("/natures", "POST")).toHaveLength(2));
    expect(JSON.parse(String((appels("/natures", "POST")[1][1] as { body: string }).body))).toMatchObject({ natures: "98", code_exercice: "X", code_anterieure: "", motif_anterieure: "Pas d’avance antérieure" });
  });

  it("sans le rôle chef SOF, aucun bouton de modification", async () => {
    etat.chef = false;
    afficher();
    fireEvent.click(await screen.findByRole("tab", { name: /Natures à 2 chiffres/ }));
    expect(screen.queryByRole("button", { name: "Ajouter" })).toBeNull();
    expect(screen.queryByRole("button", { name: /Modifier la nature/ })).toBeNull();
    fireEvent.click(screen.getByRole("tab", { name: /Titre budgétaire/ }));
    expect(screen.queryByRole("button", { name: /Modifier la grande nature/ })).toBeNull();
    fireEvent.click(screen.getByRole("tab", { name: /Natures à 6 chiffres/ }));
    expect(screen.getByRole("button", { name: "Tester" })).toBeTruthy();
  });
});
