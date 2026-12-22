import { afterEach, beforeEach, describe, expect, it, vi } from "vitest";
import { cleanup, fireEvent, render, screen, waitFor, within } from "@testing-library/react";
import { QueryClient, QueryClientProvider } from "@tanstack/react-query";
import { MemoryRouter } from "react-router-dom";
import { ErreurApi } from "@/shared/lib/api";
import ReferentielRetenues from "./ReferentielRetenues";

const etat = vi.hoisted(() => ({ chef: true, requete: vi.fn() }));

vi.mock("@/shared/lib/api", async (original) => {
  const vrai = await original<typeof import("@/shared/lib/api")>();
  return { ...vrai, requeteApi: (...args: unknown[]) => etat.requete(...args) };
});
vi.mock("@/shared/hooks/use-auth", () => ({ useAuth: () => ({ hasAnyRole: () => etat.chef }) }));

const PENSIONS = { code: "410", libelle: "PENSIONS" };
const MALADIE = { code: "420", libelle: "RETENUS ASSURANCE MALADIE" };
const options = {
  lignes_srot: [MALADIE, PENSIONS],
  sources: [
    { code: "FICHE", libelle: "Fiche de compte importée", disponible: true },
    { code: "ORACLE", libelle: "Oracle (IG)", disponible: false },
  ],
  montants: [
    { code: "CREDITS", libelle: "Crédits du mois" },
    { code: "CREDITS_MOINS_DEBITS", libelle: "Crédits − débits du mois" },
  ],
};
const compte = (numero: string, libelle: string, ligne = PENSIONS, actif = true) => ({
  compte: numero,
  libelle_ligne: libelle,
  libelle: "",
  ligne_srot: ligne,
  ordre: 10,
  actif,
});
const comptes = [compte("4311-1", "Régime général"), compte("4663-317", "Assurance maladie (CNAMGS)", MALADIE), compte("7251-1", "Régime général (manuel SROT)", PENSIONS, false)];
const parametres = { source_montants: "FICHE", montant_retenu: "CREDITS" };

function afficher(onglet?: string) {
  const client = new QueryClient({ defaultOptions: { queries: { retry: false } } });
  return render(
    <QueryClientProvider client={client}>
      <MemoryRouter initialEntries={[`/sof/referentiels/retenues${onglet ? `?onglet=${onglet}` : ""}`]}>
        <ReferentielRetenues />
      </MemoryRouter>
    </QueryClientProvider>,
  );
}

const corps = (methode: string) => {
  const appel = etat.requete.mock.calls.find(([, init]) => (init as { method?: string } | undefined)?.method === methode);
  return JSON.parse(String((appel?.[1] as { body?: string }).body));
};

/** Champ portant ce libellé dans le formulaire ouvert. */
async function champ(libelle: string): Promise<HTMLElement | null> {
  const dialogue = await screen.findByRole("dialog");
  const etiquette = within(dialogue).queryAllByText(
    (_, e) => e?.tagName === "LABEL" && (e.textContent ?? "").replace(/ \*$/, "") === libelle,
  )[0];
  return etiquette ? dialogue.querySelector<HTMLElement>(`#${etiquette.getAttribute("for")}`) : null;
}

// jsdom n'a pas ces fonctions, utilisées par la liste avec recherche (cmdk).
vi.stubGlobal("ResizeObserver", class { observe() {} unobserve() {} disconnect() {} });
Element.prototype.scrollIntoView = () => undefined;

describe("Référentiel Retenues pension et CNAMGS", () => {
  beforeEach(() => {
    etat.chef = true;
    etat.requete.mockReset();
    etat.requete.mockImplementation(async (url: string, init?: { method?: string }) => {
      if (url.includes("/options")) return options;
      if (url.includes("/parametres")) {
        if (init?.method === "PUT") throw new ErreurApi(400, "Refusé", { erreurs: { source_montants: "Source Oracle pas encore disponible." } });
        return parametres;
      }
      if (url.includes("/libelle-oracle")) return { libelle: "RETENUES POUR PENSIONS" };
      if (init?.method === "POST") return comptes[0];
      return { items: comptes, total: 3, page: 1, par_page: 25, pages: 1 };
    });
  });
  afterEach(() => cleanup());

  it("présente deux onglets, les comptes inactifs compris, et la ligne SROT de chacun", async () => {
    afficher();
    expect(await screen.findByText("Régime général")).toBeTruthy();
    expect(screen.getAllByRole("tab").map((o) => o.textContent)).toEqual(["Comptes", "Paramètres"]);
    const maladie = screen.getByText("Assurance maladie (CNAMGS)").closest("tr")!;
    expect(maladie.textContent).toContain("420");
    expect(String(etat.requete.mock.calls.find(([u]) => String(u).includes("/comptes?"))?.[0])).toContain("statut=tous");
  });

  it("crée un compte avec son libellé Oracle et sa ligne SROT", async () => {
    afficher();
    await screen.findByText("Régime général");
    fireEvent.click(screen.getByRole("button", { name: "Ajouter" }));
    fireEvent.change((await champ("Compte"))!, { target: { value: "7251-4" } });
    fireEvent.click((await champ("Ligne SROT"))!);
    fireEvent.click(await screen.findByRole("option", { name: "410 · PENSIONS" }));
    fireEvent.change((await champ("Libellé de ligne"))!, { target: { value: "Nouveau régime" } });
    fireEvent.click(screen.getByRole("button", { name: "Reprendre le libellé Oracle" }));
    await waitFor(async () => expect(((await champ("Libellé Oracle")) as HTMLInputElement).value).toBe("RETENUES POUR PENSIONS"));
    expect(etat.requete.mock.calls.some(([u]) => String(u).endsWith("/libelle-oracle?compte=7251-4"))).toBe(true);

    fireEvent.click(within(screen.getByRole("dialog")).getByRole("button", { name: /^(Enregistrer|Créer|Ajouter)$/ }));
    await waitFor(() =>
      expect(corps("POST")).toMatchObject({ compte: "7251-4", ligne_srot: "410", libelle_ligne: "Nouveau régime", libelle: "RETENUES POUR PENSIONS", actif: "oui" }),
    );
  });

  it("paramètres : Oracle signalé « pas encore disponible », et le refus du serveur s'affiche sous le champ", async () => {
    afficher("parametres");
    const formulaire = await screen.findByRole("form", { name: "Paramètres de la chaîne" });
    const source = within(formulaire).getByLabelText("Source des montants") as HTMLSelectElement;
    expect([...source.options].map((o) => o.text)).toEqual(["Fiche de compte importée", "Oracle (IG) (pas encore disponible)"]);
    expect(within(formulaire).getByRole("link", { name: "Imports › Fiches de comptes" }).getAttribute("href")).toBe("/sof/imports/services/fiches-comptes");
    expect(within(formulaire).getByText(/Source Oracle : en attente du form de la fiche de compte\./)).toBeTruthy();

    fireEvent.change(source, { target: { value: "ORACLE" } });
    fireEvent.click(within(formulaire).getByRole("button", { name: "Enregistrer les paramètres" }));
    expect(await within(formulaire).findByText("Source Oracle pas encore disponible.")).toBeTruthy();
    expect(corps("PUT")).toEqual({ source_montants: "ORACLE" });
  });

  it("masque les boutons sans le rôle chef SOF", async () => {
    etat.chef = false;
    afficher();
    await screen.findByText("Régime général");
    expect(screen.queryByRole("button", { name: /Ajouter|Importer|Modifier|Supprimer/ })).toBeNull();
    expect(screen.getByRole("button", { name: "Exporter" })).toBeTruthy();
    cleanup();
    afficher("parametres");
    const formulaire = await screen.findByRole("form", { name: "Paramètres de la chaîne" });
    expect((within(formulaire).getByLabelText("Montant retenu") as HTMLSelectElement).disabled).toBe(true);
    expect(within(formulaire).queryByRole("button")).toBeNull();
  });
});
