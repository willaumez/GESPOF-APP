import { afterEach, beforeEach, describe, expect, it, vi } from "vitest";
import { cleanup, fireEvent, render, screen, waitFor, within } from "@testing-library/react";
import { QueryClient, QueryClientProvider } from "@tanstack/react-query";
import { MemoryRouter } from "react-router-dom";
import ReferentielCorrespondants from "./ReferentielCorrespondants";

const etat = vi.hoisted(() => ({ chef: true, requete: vi.fn(), exporter: vi.fn(), ecrire: vi.fn() }));

vi.mock("@/shared/lib/api", async (original) => {
  const vrai = await original<typeof import("@/shared/lib/api")>();
  return { ...vrai, requeteApi: (...args: unknown[]) => etat.requete(...args), requeteApiBlob: (...args: unknown[]) => etat.exporter(...args) };
});
vi.mock("xlsx", async (original) => ({ ...(await original<typeof import("xlsx")>()), writeFile: etat.ecrire }));
vi.mock("@/shared/hooks/use-auth", () => ({ useAuth: () => ({ hasAnyRole: () => etat.chef }) }));

const ligne = (code: string, libelle: string, exception = false) => ({ code, libelle, motif: null, exception });
const horsSrot = (motif: string) => ({ code: null, libelle: "Hors SROT", motif, exception: false });
const FONDS = { id: 10, libelle: "Fonds Communs", actif: true };
const options = {
  categories: [FONDS, { id: 28, libelle: "Avances au Budget", actif: true }],
  lignes_recettes: [{ code: "AAE", libelle: "Fonds communs" }],
  lignes_depenses: [
    { code: "AS", libelle: "BONUS" },
    { code: "AU", libelle: "FONDS EQUIPEMENT" },
  ],
};
const categories = [
  { id: 10, categorie: "Fonds Communs", recettes: ligne("AAE", "Fonds communs"), depenses: ligne("AU", "FONDS EQUIPEMENT"), nb_comptes: 13, ordre: 10, actif: true },
  {
    id: 28,
    categorie: "Avances au Budget",
    recettes: horsSrot("Non retenue dans le classeur"),
    depenses: horsSrot("Comptées dans Dépenses › Avances au budget"),
    nb_comptes: 3,
    ordre: 28,
    actif: true,
  },
];
const compte = (numero: string, plus = {}) => ({
  compte: numero,
  libelle: `COMPTE ${numero}`,
  inclut_sous_comptes: false,
  categorie: FONDS,
  recettes: ligne("AAE", "Fonds communs"),
  depenses: ligne("AU", "FONDS EQUIPEMENT"),
  ligne_recettes_particuliere: null,
  ligne_depenses_particuliere: null,
  motif_hors_srot: null,
  suivi_ailleurs: [],
  actif: true,
  ...plus,
});
const comptes = [
  compte("4663-278", { depenses: ligne("AS", "BONUS", true), ligne_depenses_particuliere: "AS" }),
  compte("4663-218", { suivi_ailleurs: ["Recettes douanes"] }),
];

function afficher(onglet?: string) {
  const client = new QueryClient({ defaultOptions: { queries: { retry: false } } });
  return render(
    <QueryClientProvider client={client}>
      <MemoryRouter initialEntries={[`/sof/referentiels/correspondants${onglet ? `?onglet=${onglet}` : ""}`]}>
        <ReferentielCorrespondants />
      </MemoryRouter>
    </QueryClientProvider>,
  );
}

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

describe("Référentiel Correspondants", () => {
  beforeEach(() => {
    etat.chef = true;
    etat.requete.mockReset();
    etat.requete.mockImplementation(async (url: string) => {
      if (url.includes("/options")) return options;
      const items = url.includes("/comptes")
        ? comptes
        : url.includes("/racines")
          ? [{ racine: "4663", categorie: null, nb_comptes: 31, actif: true }]
          : categories;
      return { items, total: items.length, page: 1, par_page: 25, pages: 1 };
    });
  });
  afterEach(() => cleanup());

  it("présente trois onglets, et le motif à la place de la ligne quand la catégorie est Hors SROT", async () => {
    afficher();
    const fonds = (await screen.findByText("Fonds Communs")).closest("tr")!;
    expect(screen.getAllByRole("tab").map((o) => o.textContent)).toEqual(["Catégories 2", "Comptes", "Racines surveillées"]);
    expect(within(fonds).getByText("AU").getAttribute("title")).toBe("FONDS EQUIPEMENT");

    const avances = screen.getByText("Avances au Budget").closest("tr")!;
    expect(within(avances).getAllByText("Hors SROT")).toHaveLength(2);
    expect(within(avances).getByText("Comptées dans Dépenses › Avances au budget")).toBeTruthy();

    fireEvent.click(screen.getByRole("tab", { name: "Racines surveillées" }));
    expect(await screen.findByText("Aucune : plusieurs catégories possibles")).toBeTruthy();
  });

  it("montre la ligne effective d'un compte, l'exception et les autres référentiels", async () => {
    afficher("comptes");
    const exception = (await screen.findByText("4663-278")).closest("tr")!;
    expect(within(exception).getByText("AS")).toBeTruthy();
    expect(within(exception).getAllByText("propre au compte")).toHaveLength(1);
    const rusid = screen.getByText("4663-218").closest("tr")!;
    expect(within(rusid).queryByText("propre au compte")).toBeNull();
    expect(within(rusid).getByText("Recettes douanes")).toBeTruthy();
  });

  it("demande un motif quand une ligne du compte passe Hors SROT, puis enregistre", async () => {
    afficher("comptes");
    const rusid = (await screen.findByText("4663-218")).closest("tr")!;
    fireEvent.click(within(rusid).getByRole("button", { name: /Modifier/ }));
    expect(await champ("Motif hors SROT")).toBeNull();
    fireEvent.click((await champ("Ligne recettes particulière"))!);
    fireEvent.click(await screen.findByRole("option", { name: "Hors SROT" }));
    expect(await champ("Motif hors SROT")).toBeTruthy();

    const enregistrer = () => fireEvent.click(within(screen.getByRole("dialog")).getByRole("button", { name: /^Enregistrer$/ }));
    enregistrer();
    expect(await screen.findByText("Motif hors SROT : champ obligatoire.")).toBeTruthy();
    fireEvent.change((await champ("Motif hors SROT"))!, { target: { value: "Compté dans les douanes" } });
    enregistrer();
    await waitFor(() => {
      const appel = etat.requete.mock.calls.find(([, init]) => (init as { method?: string } | undefined)?.method === "PUT");
      expect(String(appel?.[0])).toContain("/comptes/4663-218");
      expect(JSON.parse(String((appel?.[1] as { body: string }).body))).toMatchObject({
        ligne_recettes: "HORS_SROT",
        ligne_depenses: "",
        motif_hors_srot: "Compté dans les douanes",
        categorie: "10",
      });
    });
  });

  it("exporte les feuilles cochées dans un seul classeur, après un aperçu", async () => {
    const XLSX = await import("xlsx");
    etat.exporter.mockImplementation(async (url: string) => {
      const classeur = XLSX.utils.book_new();
      const lignes = url.includes("/comptes/") ? [["Compte", "Libellé"], ["4663-278", "FONDS"]] : [["Catégorie"], ["Fonds Communs"]];
      XLSX.utils.book_append_sheet(classeur, XLSX.utils.aoa_to_sheet(lignes), "Export");
      const contenu = XLSX.write(classeur, { type: "array", bookType: "xlsx" }) as ArrayBuffer;
      return { arrayBuffer: async () => contenu };
    });
    afficher();
    fireEvent.click(await screen.findByRole("button", { name: "Exporter" }));
    const dialogue = await screen.findByRole("dialog", { name: "Exporter · Correspondants" });
    expect(within(dialogue).getAllByRole("checkbox")).toHaveLength(4);
    expect(await within(dialogue).findByText("Fonds Communs")).toBeTruthy();
    fireEvent.click(within(dialogue).getByLabelText("Racines surveillées"));
    fireEvent.click(within(dialogue).getByRole("button", { name: "Exporter" }));

    await waitFor(() => expect(etat.ecrire).toHaveBeenCalledTimes(1));
    const [classeur, nom] = etat.ecrire.mock.calls[0]!;
    expect(nom).toBe("correspondants.xlsx");
    expect(classeur.SheetNames).toEqual(["Catégories", "Comptes"]);
    expect(classeur.Sheets.Comptes.A2.v).toBe("4663-278");
    expect(String(etat.exporter.mock.calls[0]![0])).toContain("statut=tous");
  });

  it("masque l'édition sans le rôle chef SOF", async () => {
    etat.chef = false;
    afficher("comptes");
    await screen.findByText("4663-278");
    expect(screen.queryByRole("button", { name: /Ajouter|Importer|Modifier|Supprimer/ })).toBeNull();
    expect(screen.getByRole("button", { name: "Exporter" })).toBeTruthy();
  });
});
