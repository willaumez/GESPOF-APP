import { afterEach, beforeEach, describe, expect, it, vi } from "vitest";
import { cleanup, fireEvent, render, screen, waitFor, within } from "@testing-library/react";
import { QueryClient, QueryClientProvider } from "@tanstack/react-query";
import { MemoryRouter } from "react-router-dom";
import { ErreurApi } from "@/shared/lib/api";
import ReferentielTva from "./ReferentielTva";

const etat = vi.hoisted(() => ({ chef: true, requete: vi.fn() }));

vi.mock("@/shared/lib/api", async (original) => {
  const vrai = await original<typeof import("@/shared/lib/api")>();
  return { ...vrai, requeteApi: (...args: unknown[]) => etat.requete(...args) };
});
vi.mock("@/shared/hooks/use-auth", () => ({ useAuth: () => ({ hasAnyRole: () => etat.chef }) }));

const DC = { code: "MANDATS_DC", libelle: "Mandats DC et RAP" };
const IG = { code: "REGLEMENTS_IG", libelle: "Règlements IG" };
const NB = { code: "NB", libelle: "Numéraire et bancaire" };

const options = {
  roles: [DC, IG],
  tables: [{ code: "52", libelle: "52 · Recettes fiscales" }],
  disponibilites: [NB, { code: "B", libelle: "Bancaire" }],
  lignes_srot: [
    { code: "400", libelle: "REMBOURSEMENTS COURANTS" },
    { code: "401", libelle: "REMBOURSEMENTS ARRIERES" },
  ],
  appariements: [
    { code: "MONTANT", libelle: "Montant seul (classeur Analyse TVA)" },
    { code: "MONTANT_MATRICULE", libelle: "Montant et matricule (strict)" },
  ],
  rattachements: [{ code: "REGLEMENT_DC", libelle: "Mois du règlement DC" }],
  nb_societes_tva: 25,
};
const ligne = (id: number, plus = {}) => ({
  id,
  compte: "4781-31",
  table_nature: "52",
  nature: "81",
  libelle: `LIGNE ${id}`,
  role: IG,
  disponibilites: NB,
  actif: true,
  ...plus,
});
const comptes = [ligne(1, { role: DC, disponibilites: null }), ligne(2), ligne(3, { table_nature: null, nature: null, actif: false })];
const parametres = { appariement: "MONTANT", ligne_srot_courants: "400", ligne_srot_arrieres: "401", mois_rattachement: "REGLEMENT_DC" };

function afficher(onglet?: string) {
  const client = new QueryClient({ defaultOptions: { queries: { retry: false } } });
  return render(
    <QueryClientProvider client={client}>
      <MemoryRouter initialEntries={[`/sof/referentiels/remboursements-tva${onglet ? `?onglet=${onglet}` : ""}`]}>
        <ReferentielTva />
      </MemoryRouter>
    </QueryClientProvider>,
  );
}

const corps = (methode: string) => {
  const appel = etat.requete.mock.calls.find(([, init]) => (init as { method?: string } | undefined)?.method === methode);
  return JSON.parse(String((appel?.[1] as { body?: string }).body));
};

/** Champ portant ce libellé dans le formulaire ouvert ; null s'il est masqué. */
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

describe("Référentiel Remboursements TVA", () => {
  beforeEach(() => {
    etat.chef = true;
    etat.requete.mockReset();
    etat.requete.mockImplementation(async (url: string) => {
      if (url.includes("/options")) return options;
      if (url.includes("/parametres")) return parametres;
      if (url.includes("/libelle-oracle")) return { libelle: "LU DANS ORACLE" };
      return { items: comptes, total: 3, page: 1, par_page: 25, pages: 1 };
    });
  });
  afterEach(() => cleanup());

  it("présente deux onglets et les lignes, « Sans nature » comprise", async () => {
    afficher();
    expect(await screen.findByText("LIGNE 1")).toBeTruthy();
    expect(screen.getAllByRole("tab").map((o) => o.textContent)).toEqual(["Comptes et natures", "Paramètres"]);
    expect(within(screen.getByText("LIGNE 3").closest("tr")!).getByText("Sans nature")).toBeTruthy();
    expect(String(etat.requete.mock.calls.find(([u]) => String(u).includes("/comptes?"))?.[0])).toContain("statut=tous");
  });

  it("crée une ligne de règlements IG sans nature", async () => {
    afficher();
    await screen.findByText("LIGNE 1");
    fireEvent.click(screen.getByRole("button", { name: "Ajouter" }));
    expect(await champ("Opérations sans nature")).toBeNull();
    fireEvent.click((await champ("Rôle"))!);
    fireEvent.click(await screen.findByRole("option", { name: "Règlements IG" }));
    fireEvent.change((await champ("Compte"))!, { target: { value: "4781-32" } });
    expect(await champ("Nature")).toBeTruthy();
    fireEvent.click((await champ("Opérations sans nature"))!);
    expect(await champ("Nature")).toBeNull();

    fireEvent.click(screen.getByRole("button", { name: "Reprendre les libellés Oracle" }));
    await waitFor(async () => expect(((await champ("Libellé")) as HTMLInputElement).value).toBe("LU DANS ORACLE"));
    expect(etat.requete.mock.calls.some(([u]) => String(u).endsWith("/libelle-oracle?compte=4781-32"))).toBe(true);

    fireEvent.click(within(screen.getByRole("dialog")).getByRole("button", { name: /^(Enregistrer|Créer|Ajouter)$/ }));
    await waitFor(() =>
      expect(corps("POST")).toEqual({
        role: "REGLEMENTS_IG",
        compte: "4781-32",
        nature: "Sans nature",
        libelle: "LU DANS ORACLE",
        disponibilites: "NB",
        actif: "oui",
      }),
    );
  });

  it("enregistre le paramètre modifié, et affiche l’erreur du serveur sous le champ", async () => {
    afficher("parametres");
    const formulaire = await screen.findByRole("form", { name: "Paramètres de la chaîne" });
    expect(await within(formulaire).findByText(/25 sociétés « Liste TVA »/)).toBeTruthy();
    expect(within(formulaire).getByRole("link").getAttribute("href")).toContain("onglet=societes");
    const bouton = within(formulaire).getByRole("button", { name: "Enregistrer les paramètres" }) as HTMLButtonElement;
    expect(bouton.disabled).toBe(true);

    const normal = etat.requete.getMockImplementation()!;
    etat.requete.mockImplementation(async (url: string, init?: { method?: string }) => {
      if (init?.method === "PUT") throw new ErreurApi(400, "Refusé", { erreurs: { ligne_srot_arrieres: "Chacun sa ligne." } });
      return normal(url, init);
    });
    fireEvent.change(within(formulaire).getByLabelText("Ligne SROT des remboursements arriérés"), { target: { value: "400" } });
    fireEvent.click(bouton);
    expect(await screen.findByText("Chacun sa ligne.")).toBeTruthy();
    expect(corps("PUT")).toEqual({ ligne_srot_arrieres: "400" });
  });

  it("masque l’édition sans le rôle chef SOF", async () => {
    etat.chef = false;
    afficher();
    await screen.findByText("LIGNE 1");
    expect(screen.queryByRole("button", { name: /Ajouter|Importer|Modifier|Supprimer/ })).toBeNull();
    expect(screen.getByRole("button", { name: "Exporter" })).toBeTruthy();
    cleanup();
    afficher("parametres");
    const formulaire = await screen.findByRole("form", { name: "Paramètres de la chaîne" });
    expect((within(formulaire).getByLabelText("Mois de rattachement") as HTMLSelectElement).disabled).toBe(true);
    expect(within(formulaire).queryByRole("button")).toBeNull();
  });
});
