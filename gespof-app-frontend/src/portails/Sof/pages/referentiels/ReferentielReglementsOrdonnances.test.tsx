import { afterEach, beforeEach, describe, expect, it, vi } from "vitest";
import { cleanup, fireEvent, render, screen, waitFor, within } from "@testing-library/react";
import { QueryClient, QueryClientProvider } from "@tanstack/react-query";
import { MemoryRouter } from "react-router-dom";
import { ErreurApi } from "@/shared/lib/api";
import { MENU_SOF } from "@/portails/Sof/menu";
import type { MenuNavItem } from "@/shared/types/menu.interface";
import type { ReferentielReglements, RegleReglement } from "@/portails/Sof/api/referentiels/referentielReglements";
import ReferentielReglementsOrdonnances from "./ReferentielReglementsOrdonnances";

const etat = vi.hoisted(() => ({ chef: true, requete: vi.fn() }));

vi.mock("@/shared/lib/api", async (original) => {
  const vrai = await original<typeof import("@/shared/lib/api")>();
  return { ...vrai, requeteApi: (...args: unknown[]) => etat.requete(...args) };
});
vi.mock("@/shared/hooks/use-auth", () => ({ useAuth: () => ({ hasAnyRole: () => etat.chef }) }));

// jsdom n'a pas ces fonctions, utilisées par le menu déroulant.
vi.stubGlobal("ResizeObserver", class { observe() {} unobserve() {} disconnect() {} });
Element.prototype.scrollIntoView = () => undefined;

const choix = (code: string, libelle = code) => ({ code, libelle });

const regle = (id: number, ordre: number, extra: Partial<RegleReglement>): RegleReglement => ({
  id,
  ordre,
  exercice: choix("TOUS", "Tous"),
  titre: choix("TOUS", "Tous"),
  nature_condition: choix("TOUTES", "Toutes"),
  natures: [],
  categorie_autre_que: [],
  mode_minimum: null,
  code_srot: null,
  libelle_srot: null,
  motif_hors: null,
  note: "",
  actif: true,
  phrase: `Phrase de la règle ${ordre}`,
  ...extra,
});

const referentiel: ReferentielReglements = {
  regles: [
    regle(1, 10, { categorie_autre_que: ["REG", "TPG"], motif_hors: "Agence comptable", note: "Comptés par les correspondants, ligne AJ." }),
    regle(4, 110, {
      exercice: choix("ANT", "Antérieur"),
      titre: choix("2"),
      nature_condition: choix("LISTE", "Est l’une de"),
      natures: ["669101", "661901"],
      code_srot: "B",
      libelle_srot: "MAIN D'OEUVRE NON PERM.",
      note: "Testée avant la règle 120.",
    }),
    regle(20, 340, {
      exercice: choix("COURANT", "Courant"),
      titre: choix("3"),
      nature_condition: choix("COMMENCE", "Commence par"),
      natures: ["6051", "6052", "6053"],
      code_srot: "V",
      libelle_srot: "SERVICES PUBLICS",
      actif: false,
    }),
  ],
  doublons: { colonnes: ["TYPE", "TYPE_1", "CATEG", "EX", "DAT_REGL"] },
  options: {
    exercices: [choix("TOUS", "Tous"), choix("ANT", "Antérieur"), choix("COURANT", "Courant")],
    titres: [choix("TOUS", "Tous"), choix("1"), choix("2"), choix("3"), choix("HORS", "Hors 1 à 6")],
    conditions_nature: [choix("TOUTES", "Toutes"), choix("COMMENCE", "Commence par"), choix("LISTE", "Est l’une de")],
    lignes_srot: [
      { code: "B", libelle: "MAIN D'OEUVRE NON PERM.", ligne_rd: 8 },
      { code: "Z", libelle: "AUTRES BIENS ET SERVICES", ligne_rd: 55 },
    ],
    motifs: ["Agence comptable"],
  },
};

const appels = (fin: string, methode?: string) =>
  etat.requete.mock.calls.filter(([url, options]) => String(url).endsWith(fin) && (options as { method?: string } | undefined)?.method === methode);

beforeEach(() => {
  etat.chef = true;
  etat.requete.mockImplementation(async (url: string, options?: { method?: string; body?: string }) => {
    if (options?.method === "POST" && url.endsWith("/tester")) {
      return { statut: "RETENU", code: "B", libelle: "MAIN D'OEUVRE NON PERM.", motif: null, regle: referentiel.regles[1] };
    }
    if (options?.method === "POST" && url.endsWith("/regles")) {
      const corps = JSON.parse(options.body ?? "{}");
      if (corps.code_srot === "") throw new ErreurApi(400, "Refusé", { erreurs: { motif_hors: "Une règle « Hors SROT » a besoin de son motif." } });
      return regle(99, Number(corps.ordre), {});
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
        <ReferentielReglementsOrdonnances />
      </MemoryRouter>
    </QueryClientProvider>,
  );
}

describe("ReferentielReglementsOrdonnances", () => {
  it("est dans Configuration › Référentiels, après Appuis et emprunts", () => {
    const toutes = (e: MenuNavItem[]): MenuNavItem[] => e.flatMap((x) => [x, ...toutes(x.children ?? [])]);
    const refs = toutes(MENU_SOF.sections.flatMap((s) => s.items)).find((e) => e.id === "sof-referentiels")!.children!.map((e) => e.id);
    expect(refs.indexOf("sof-ref-reglements")).toBe(refs.indexOf("sof-ref-appuis-emprunts") + 1);
  });

  it("montre deux onglets : les règles dans l'ordre, puis les colonnes des doublons", async () => {
    afficher();
    expect(await screen.findByRole("tab", { name: "Règles de classement (3)" })).toBeTruthy();
    const lignes = screen.getAllByRole("row").slice(1);
    expect(lignes.map((l) => within(l).getAllByRole("cell")[0].textContent)).toEqual(["10", "110", "340"]);
    expect(within(lignes[0]).getByText("Toutes · catégorie autre que REG ou TPG")).toBeTruthy();
    expect(within(lignes[0]).getByText("Hors SROT")).toBeTruthy();
    expect(within(lignes[1]).getByText("Est l’une de : 669101, 661901")).toBeTruthy();
    expect(within(lignes[2]).getByText("Inactif")).toBeTruthy();

    fireEvent.click(screen.getByRole("tab", { name: "Doublons" }));
    expect(await screen.findByText(/identiques sur ces 5 colonnes/)).toBeTruthy();
    expect(screen.getByText("DAT_REGL")).toBeTruthy();
  });

  it("teste une ligne et montre la règle qui s'applique", async () => {
    afficher();
    await screen.findByRole("tab", { name: "Règles de classement (3)" });
    fireEvent.click(screen.getByRole("button", { name: "Tester une ligne" }));
    expect((screen.getByLabelText("Catégorie du règlement") as HTMLInputElement).value).toBe("REG");
    fireEvent.change(screen.getByLabelText("Titre du règlement"), { target: { value: "2" } });
    fireEvent.change(screen.getByLabelText("Nature du règlement"), { target: { value: "661901" } });
    fireEvent.click(screen.getByRole("button", { name: "Tester" }));
    expect(await screen.findByText("Règle 110")).toBeTruthy();
    expect(JSON.parse(String((appels("/tester", "POST")[0][1] as { body: string }).body))).toEqual({ exercice: "ANT", titre: "2", nature: "661901", categorie: "REG", mode: "" });
  });

  it("crée une règle et affiche l'erreur de champ renvoyée", async () => {
    afficher();
    fireEvent.click(await screen.findByRole("button", { name: "Ajouter" }));
    fireEvent.change(screen.getByLabelText("Ordre"), { target: { value: "345" } });
    fireEvent.change(screen.getByLabelText("Résultat"), { target: { value: "HORS" } });
    fireEvent.click(screen.getByRole("button", { name: "Enregistrer" }));
    expect(await screen.findByText("Une règle « Hors SROT » a besoin de son motif.")).toBeTruthy();

    fireEvent.change(screen.getByLabelText("Résultat"), { target: { value: "LIGNE" } });
    fireEvent.change(screen.getByLabelText("Ligne SROT"), { target: { value: "Z" } });
    fireEvent.click(screen.getByRole("button", { name: "Enregistrer" }));
    await waitFor(() => expect(screen.queryByRole("dialog")).toBeNull());
    const corps = JSON.parse(String((appels("/regles", "POST")[1][1] as { body: string }).body));
    expect([corps.ordre, corps.code_srot, corps.motif_hors, corps.natures]).toEqual(["345", "Z", "", ""]);
  });

  it("active une règle inactive depuis le menu de la ligne", async () => {
    afficher();
    await screen.findByRole("tab", { name: "Règles de classement (3)" });
    fireEvent.keyDown(screen.getByRole("button", { name: "Autres actions · règle 340" }), { key: "Enter" });
    fireEvent.click(await screen.findByRole("menuitem", { name: "Activer" }));
    await waitFor(() => expect(appels("/regles/20", "PUT")).toHaveLength(1));
    expect(JSON.parse(String((appels("/regles/20", "PUT")[0][1] as { body: string }).body))).toEqual({ actif: true });
  });

  it("sans le rôle chef SOF, les boutons de réglage sont masqués mais le test reste possible", async () => {
    etat.chef = false;
    afficher();
    await screen.findByRole("tab", { name: "Règles de classement (3)" });
    expect(screen.queryByRole("button", { name: "Ajouter" })).toBeNull();
    expect(screen.queryByRole("button", { name: /Modifier la règle/ })).toBeNull();
    expect(screen.queryByRole("button", { name: /Autres actions/ })).toBeNull();
    expect(screen.getByRole("button", { name: "Tester une ligne" })).toBeTruthy();
  });
});
