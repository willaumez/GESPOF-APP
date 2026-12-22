import { afterEach, beforeEach, describe, expect, it, vi } from "vitest";
import { cleanup, fireEvent, render, screen, waitFor, within } from "@testing-library/react";
import { QueryClient, QueryClientProvider } from "@tanstack/react-query";
import { MemoryRouter } from "react-router-dom";
import ReferentielDouane from "./ReferentielDouane";

const etat = vi.hoisted(() => ({ chef: true, requete: vi.fn() }));

vi.mock("@/shared/lib/api", async (original) => {
  const vrai = await original<typeof import("@/shared/lib/api")>();
  return { ...vrai, requeteApi: (...args: unknown[]) => etat.requete(...args) };
});
vi.mock("@/shared/hooks/use-auth", () => ({
  useAuth: () => ({ hasAnyRole: () => etat.chef }),
}));

const options = {
  types: [
    { code: "DOUANE_A_CREDIT", libelle: "DOUANE A CRÉDIT", nature: "HORS_RUSID", bancaire_seulement: true, actif: true },
    { code: "RUSID", libelle: "RUSID", nature: "RUSID", bancaire_seulement: false, actif: true },
  ],
  natures: [
    { code: "HORS_RUSID", libelle: "Hors RUSID" },
    { code: "RUSID", libelle: "RUSID" },
  ],
  lignes_srot: [{ code: "300", libelle: "A. DOUANES" }],
};

const types = [
  {
    code: "DOUANE_A_CREDIT",
    libelle: "DOUANE A CRÉDIT",
    libelle_total: "Total Douane à Crédit",
    nature: { code: "HORS_RUSID", libelle: "Hors RUSID" },
    bancaire_seulement: true,
    ligne_srot: { code: "300", libelle: "A. DOUANES" },
    prefixe_controle: "4784-1",
    nb_comptes: 12,
    ordre: 1,
    actif: true,
  },
  {
    code: "RUSID",
    libelle: "RUSID",
    libelle_total: "Total RUSID",
    nature: { code: "RUSID", libelle: "RUSID" },
    bancaire_seulement: false,
    ligne_srot: { code: "300", libelle: "A. DOUANES" },
    prefixe_controle: null,
    nb_comptes: 1,
    ordre: 4,
    actif: true,
  },
];

const comptes = [
  {
    id: 1,
    compte: "4784-101",
    libelle: "REC DOUANE A CRD OWENDO",
    type: {
      code: "DOUANE_A_CREDIT",
      libelle: "DOUANE A CRÉDIT",
      libelle_total: "Total Douane à Crédit",
      ordre: 1,
      actif: true,
    },
    nature: { code: "HORS_RUSID", libelle: "Hors RUSID" },
    ligne_srot: { code: "300", libelle: "A. DOUANES" },
    bancaire_seulement: true,
    ordre: 1,
    actif: true,
  },
  {
    id: 26,
    compte: "4663-218",
    libelle: "RUSID",
    type: { code: "RUSID", libelle: "RUSID", libelle_total: "Total RUSID", ordre: 4, actif: true },
    nature: { code: "RUSID", libelle: "RUSID" },
    ligne_srot: { code: "300", libelle: "A. DOUANES" },
    bancaire_seulement: false,
    ordre: 26,
    actif: true,
  },
];

function page<T>(items: T[]) {
  return { items, total: items.length, page: 1, par_page: 25, pages: 1 };
}

function repondre(url: string) {
  if (url.includes("/options")) return options;
  if (url.includes("/referentiel/douane/types")) return page(types);
  const params = new URLSearchParams(url.split("?")[1] ?? "");
  const nature = params.get("nature");
  return page(nature ? comptes.filter((c) => c.nature.code === nature) : comptes);
}

function afficher(url = "/sof/referentiels/recettes-douanes") {
  const client = new QueryClient({ defaultOptions: { queries: { retry: false } } });
  return render(
    <QueryClientProvider client={client}>
      <MemoryRouter initialEntries={[url]}>
        <ReferentielDouane />
      </MemoryRouter>
    </QueryClientProvider>,
  );
}

/** URL des appels de liste des comptes. */
function appelsComptes(): string[] {
  return etat.requete.mock.calls
    .map((appel) => String(appel[0]))
    .filter((url) => url.includes("/referentiel/douane/comptes"));
}

describe("Référentiel Recettes douanes", () => {
  beforeEach(() => {
    etat.chef = true;
    etat.requete.mockReset();
    etat.requete.mockImplementation(async (url: string) => repondre(url));
  });
  afterEach(() => cleanup());

  it("ouvre les types de comptes, avec la nature en mode de récupération", async () => {
    afficher();

    expect(await screen.findByText("Total Douane à Crédit")).toBeTruthy();
    const onglets = screen.getAllByRole("tab").map((o) => o.textContent);
    expect(onglets).toEqual(["Types de comptes 2", "Comptes"]);
    expect(screen.getByRole("tab", { name: "Types de comptes 2" }).getAttribute("aria-selected")).toBe("true");
    const entetes = screen.getAllByRole("columnheader").map((th) => th.textContent?.trim());
    expect(entetes).toEqual([
      "Code",
      "Libellé",
      "Nature (mode de récupération)",
      "Bancaire seulement",
      "Ligne SROT",
      "Nb comptes",
      "Ordre",
      "Statut",
      "Actions",
    ]);
  });

  it("passe à l'onglet Comptes et filtre par nature", async () => {
    afficher();
    await screen.findByText("Total Douane à Crédit");

    fireEvent.click(screen.getByRole("tab", { name: "Comptes" }));
    expect(await screen.findByText("4784-101")).toBeTruthy();
    expect(screen.getByText("4663-218")).toBeTruthy();

    fireEvent.change(screen.getByLabelText("Nature"), { target: { value: "RUSID" } });
    await waitFor(() => expect(appelsComptes().some((u) => u.includes("nature=RUSID"))).toBe(true));
    await waitFor(() => expect(screen.queryByText("4784-101")).toBeNull());
    expect(screen.getByText("4663-218")).toBeTruthy();
    // Le nombre de l'onglet suit le filtre.
    expect(await screen.findByRole("tab", { name: "Comptes 1" })).toBeTruthy();
    expect(screen.queryByTestId("compteur")).toBeNull();
  });

  it("masque les boutons d'édition sans le rôle chef SOF", async () => {
    etat.chef = false;
    afficher("/sof/referentiels/recettes-douanes?onglet=comptes");

    expect(await screen.findByText("4784-101")).toBeTruthy();
    expect(screen.queryByRole("button", { name: /Ajouter/ })).toBeNull();
    expect(screen.queryByRole("button", { name: /Importer/ })).toBeNull();
    expect(screen.queryByRole("button", { name: /Modifier 4784-101/ })).toBeNull();
    expect(screen.queryByRole("button", { name: /Supprimer 4784-101/ })).toBeNull();
    expect(screen.getByRole("button", { name: /Exporter/ })).toBeTruthy();
    expect(screen.getAllByRole("columnheader").map((th) => th.textContent?.trim())).not.toContain("Actions");
  });

  it("ouvre le dialogue d'export multi-feuilles", async () => {
    afficher();
    await screen.findByText("Total Douane à Crédit");
    fireEvent.click(screen.getByRole("button", { name: /^Exporter$/ }));
    expect(await screen.findByText("Exporter · Recettes douanes")).toBeTruthy();
    expect(screen.getByText("Tout sélectionner")).toBeTruthy();
    expect(screen.getByRole("checkbox", { name: "Types de comptes" })).toBeTruthy();
    expect(screen.getByRole("checkbox", { name: "Comptes" })).toBeTruthy();
  });

  it("affiche la nature du compte en lecture seule, donnée par le type", async () => {
    afficher("/sof/referentiels/recettes-douanes?onglet=comptes");
    await screen.findByText("4663-218");

    fireEvent.click(screen.getByRole("button", { name: "Modifier 4663-218 · RUSID" }));
    const dialogue = await screen.findByRole("dialog");
    const nature = within(dialogue).getByText("Nature (mode de récupération)");
    const champ = dialogue.querySelector(`#${nature.getAttribute("for")}`);
    expect(champ?.tagName).toBe("OUTPUT");
    expect(champ?.textContent).toBe("RUSID");
    expect(within(dialogue).queryByRole("combobox", { name: /Nature/ })).toBeNull();
  });

  it("propose de désactiver un compte dont la suppression est refusée", async () => {
    const { ErreurApi } = await import("@/shared/lib/api");
    etat.requete.mockImplementation(async (url: string, init?: { method?: string }) => {
      if (init?.method === "DELETE") {
        throw new ErreurApi(409, "Ce compte a des opérations (3 opérations) : désactivez-le.");
      }
      if (init?.method === "POST" && url.endsWith("/desactiver")) return { ...comptes[0], actif: false };
      return repondre(url);
    });
    afficher("/sof/referentiels/recettes-douanes?onglet=comptes");
    await screen.findByText("4784-101");

    fireEvent.click(screen.getByRole("button", { name: "Supprimer 4784-101 · REC DOUANE A CRD OWENDO" }));
    fireEvent.click(await screen.findByRole("button", { name: "Supprimer" }));

    expect(await screen.findByText("Ce compte a des opérations (3 opérations) : désactivez-le.")).toBeTruthy();
    expect(screen.getByText(/exclut des extractions de toutes les périodes/)).toBeTruthy();
    fireEvent.click(screen.getByRole("button", { name: "Désactiver" }));
    await waitFor(() =>
      expect(
        etat.requete.mock.calls.some(
          ([url, init]) => String(url).endsWith("/comptes/4784-101/desactiver") && (init as { method?: string })?.method === "POST",
        ),
      ).toBe(true),
    );
  });
});
