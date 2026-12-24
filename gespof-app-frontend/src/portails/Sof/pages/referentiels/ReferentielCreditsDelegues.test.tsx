import { afterEach, beforeEach, describe, expect, it, vi } from "vitest";
import { cleanup, fireEvent, render, screen, waitFor, within } from "@testing-library/react";
import { QueryClient, QueryClientProvider } from "@tanstack/react-query";
import { MemoryRouter } from "react-router-dom";
import { ErreurApi } from "@/shared/lib/api";
import { MENU_SOF } from "@/portails/Sof/menu";
import type { MenuNavItem } from "@/shared/types/menu.interface";
import type { ReferentielCreditsDelegues } from "@/portails/Sof/api/referentiels/referentielCreditsDelegues";
import ReferentielCreditsDeleguesPage from "./ReferentielCreditsDelegues";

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

const choix = (code: string, libelle: string) => ({ code, libelle });

const referentiel: ReferentielCreditsDelegues = {
  exercice: { annee: 2025, prefixe_ad: 25 },
  ad_non_conforme: { chiffres: 10, exercice_propose: choix("ARRIERE", "Arriéré") },
  exceptions: [{ id: 4, numero_ad: "2421001041", exercice: choix("COURANT", "Courant"), motif: "AD reconduit", conforme: true, cree_par: "Chef SOF", cree_le: "2025-01-15T10:00:00+01:00" }],
  lignes: [
    { exercice: choix("COURANT", "Courant"), code_srot: "AI", libelle_srot: "G. CREDITS DELEGUES", disponibilites: ["N", "B"], motif_hors: "Opération d’ordre" },
    { exercice: choix("ARRIERE", "Arriéré"), code_srot: "D1", libelle_srot: "C2. CREDITS DELEGUES", disponibilites: ["N", "B"], motif_hors: "Opération d’ordre" },
  ],
  titres: [
    { grandes_natures: "67", titre: "1", libelle: "Dette" },
    { grandes_natures: "66, 0", titre: "2", libelle: "Personnel" },
  ],
  options: {
    exercices: [choix("COURANT", "Courant"), choix("ARRIERE", "Arriéré")],
    disponibilites: [choix("N", "Numéraire"), choix("B", "Bancaire"), choix("R", "Opération d’ordre")],
    lignes_srot: [
      { code: "D1", libelle: "C2. CREDITS DELEGUES", ligne_rd: 15 },
      { code: "AI", libelle: "G. CREDITS DELEGUES", ligne_rd: 74 },
    ],
  },
};

const appels = (fin: string, methode: string) =>
  etat.requete.mock.calls.filter(([url, options]) => String(url).endsWith(fin) && (options as { method?: string } | undefined)?.method === methode);

beforeEach(() => {
  etat.chef = true;
  etat.requete.mockImplementation(async (url: string, options?: { method?: string; body?: string }) => {
    if (options?.method === "POST" && url.endsWith("/exceptions")) {
      const corps = JSON.parse(options.body ?? "{}");
      if (!corps.motif) throw new ErreurApi(400, "Refusé", { erreurs: { motif: "Le motif est obligatoire." } });
      return { ...referentiel.exceptions[0], id: 9, numero_ad: corps.numero_ad };
    }
    if (options?.method) return {};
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
        <ReferentielCreditsDeleguesPage />
      </MemoryRouter>
    </QueryClientProvider>,
  );
}

describe("ReferentielCreditsDelegues", () => {
  it("est dans Configuration › Référentiels, après Règlements sur ordonnances", () => {
    const toutes = (e: MenuNavItem[]): MenuNavItem[] => e.flatMap((x) => [x, ...toutes(x.children ?? [])]);
    const refs = toutes(MENU_SOF.sections.flatMap((s) => s.items)).find((e) => e.id === "sof-referentiels")!.children!.map((e) => e.id);
    expect(refs.indexOf("sof-ref-credits-delegues")).toBe(refs.indexOf("sof-ref-reglements") + 1);
  });

  it("montre les trois onglets : préfixe et exceptions, lignes SROT, titre budgétaire", async () => {
    afficher();
    const regle = await screen.findByTestId("regle-prefixe");
    expect(regle.textContent).toContain("Exercice 2025 : un n° d’AD qui commence par 25 est un crédit de l’exercice");
    expect(within(regle).getByRole("link", { name: "Modifier sur la page Exercice" }).getAttribute("href")).toBe("/sof/parametrage/exercice");
    expect(screen.getByText("2421001041")).toBeTruthy();
    expect(etat.requete.mock.calls[0][0]).toBe("/api/v1/sof/referentiel/credits-delegues?annee=2025");

    fireEvent.click(screen.getByRole("tab", { name: "Lignes SROT" }));
    const lignes = screen.getAllByRole("row").slice(1);
    expect(within(lignes[0]).getByText("AI")).toBeTruthy();
    expect(within(lignes[1]).getByText("Numéraire (N), Bancaire (B)")).toBeTruthy();

    fireEvent.click(screen.getByRole("tab", { name: "Titre budgétaire" }));
    expect(screen.getByText("66, 0")).toBeTruthy();
    expect(screen.getByText(/Sert à l’exécution budgétaire, pas à la SROT/)).toBeTruthy();
  });

  it("ajoute une exception, le motif étant obligatoire", async () => {
    afficher();
    fireEvent.click(await screen.findByRole("button", { name: "Ajouter une exception" }));
    fireEvent.change(screen.getByLabelText("N° d’AD"), { target: { value: "2421001099" } });
    fireEvent.change(screen.getByLabelText("Exercice forcé"), { target: { value: "ARRIERE" } });
    fireEvent.click(screen.getByRole("button", { name: "Enregistrer" }));
    expect(await screen.findByText("Le motif est obligatoire.")).toBeTruthy();
    fireEvent.change(screen.getByLabelText("Motif de l’exception"), { target: { value: "AD de 2024 soldé en 2025" } });
    fireEvent.click(screen.getByRole("button", { name: "Enregistrer" }));
    await waitFor(() => expect(appels("/exceptions", "POST")).toHaveLength(2));
    expect(JSON.parse(String((appels("/exceptions", "POST")[1][1] as { body: string }).body))).toEqual({ numero_ad: "2421001099", exercice: "ARRIERE", motif: "AD de 2024 soldé en 2025" });
  });

  it("modifie les disponibilités retenues d'une ligne", async () => {
    afficher();
    fireEvent.click(await screen.findByRole("tab", { name: "Lignes SROT" }));
    fireEvent.click(screen.getByRole("button", { name: "Modifier la ligne Arriéré" }));
    fireEvent.click(screen.getByRole("checkbox", { name: "Opération d’ordre (R)" }));
    fireEvent.click(screen.getByRole("button", { name: "Enregistrer" }));
    await waitFor(() => expect(appels("/lignes/ARRIERE", "PUT")).toHaveLength(1));
    expect(JSON.parse(String((appels("/lignes/ARRIERE", "PUT")[0][1] as { body: string }).body)).disponibilites).toEqual(["N", "B", "R"]);
  });

  it("sans le rôle chef SOF, les boutons de réglage sont masqués", async () => {
    etat.chef = false;
    afficher();
    await screen.findByTestId("regle-prefixe");
    expect(screen.queryByRole("button", { name: "Ajouter une exception" })).toBeNull();
    expect(screen.queryByRole("button", { name: /Modifier l’exception/ })).toBeNull();
    fireEvent.click(screen.getByRole("tab", { name: "Lignes SROT" }));
    expect(screen.queryByRole("button", { name: /Modifier la ligne/ })).toBeNull();
  });
});
