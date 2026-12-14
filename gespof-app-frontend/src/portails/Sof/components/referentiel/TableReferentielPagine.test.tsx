import { afterEach, beforeEach, describe, expect, it, vi } from "vitest";
import { cleanup, fireEvent, render, screen, waitFor, within } from "@testing-library/react";
import { QueryClient, QueryClientProvider } from "@tanstack/react-query";
import { MemoryRouter } from "react-router-dom";
import type { ComptePetroleRef, CriteresListe } from "@/portails/Sof/api/referentiels/referentielPetrole";
import { TableReferentielPagine, type ConfigOnglet } from "./TableReferentielPagine";
const api = vi.hoisted(() => ({ lister: vi.fn() }));

vi.mock("@/portails/Sof/api/referentiels/referentielPetrole", async (original) => {
  const vrai = await original<typeof import("@/portails/Sof/api/referentiels/referentielPetrole")>();
  return {
    ...vrai,
    apiReferentielPetrole: {
      ...vrai.apiReferentielPetrole,
      lister: (...args: unknown[]) => api.lister(...args),
    },
  };
});

const TOTAL = 31;

function compte(i: number): ComptePetroleRef {
  const nature = i % 2 === 0 ? String(i) : null;
  const numero = `4783-${i}`;
  return {
    id: i,
    compte: numero,
    nature,
    fichier: nature ? `${numero}-${nature}` : numero,
    libelle: `Compte ${i}`,
    ligne_srot: { code: "263", libelle: "REDEVANCE superficiaire" },
    type: { code: i < 10 ? "IS" : "RMP", libelle: i < 10 ? "I.S. PETROLE" : "RMP", ordre: i < 10 ? 1 : 2 },
    valide_du: null,
    valide_au: null,
    actif: true,
  };
}

/** Réponse paginée du serveur pour les critères reçus. */
function reponse(criteres: CriteresListe) {
  const parPage = Number(criteres.par_page ?? 25);
  const pages = Math.max(1, Math.ceil(TOTAL / parPage));
  const page = Math.min(Number(criteres.page ?? 1), pages);
  const tous = Array.from({ length: TOTAL }, (_, i) => compte(i + 1));
  return {
    items: tous.slice((page - 1) * parPage, page * parPage),
    total: TOTAL,
    page,
    par_page: parPage,
    pages,
  };
}

const config: ConfigOnglet<"comptes"> = {
  ressource: "comptes",
  titre: "Comptes",
  unite: { singulier: "compte", pluriel: "comptes" },
  messageVide: "Aucun compte ne correspond à la recherche.",
  placeholderRecherche: "Compte, nature, libellé…",
  colonnes: [
    { cle: "compte", titre: "Compte", tri: "compte", rendu: (c) => c.compte },
    { cle: "nature", titre: "Nature", tri: "nature", rendu: (c) => c.nature ?? "Toutes" },
    { cle: "ligne_srot", titre: "Ligne SROT", rendu: (c) => c.ligne_srot?.code ?? "—" },
  ],
  filtres: [
    {
      cle: "statut", libelle: "Statut", genre: "liste", defaut: "actifs",
      options: [{ valeur: "actifs", libelle: "Actifs" }, { valeur: "tous", libelle: "Tous" }],
    },
  ],
  champs: [{ cle: "compte", libelle: "Compte", genre: "texte", requis: true }],
  titreFormulaire: { creation: "Nouveau compte", modification: "Compte" },
  cle: (c) => String(c.id),
  libelleLigne: (c) => c.compte,
  estActif: (c) => c.actif,
  versFormulaire: (c) => ({ compte: c?.compte ?? "" }),
  desactivation: "date",
  regroupement: { cle: (c) => c.type?.code ?? "", rendu: (c) => `Bloc ${c.type?.code}`, tris: [null, "type"] },
  colonnesImport: [{ cle: "Compte", libelle: "Compte" }],
  nomFichierImport: "comptes.xlsx",
};

function afficher({ peutModifier = true, url = "/?onglet=comptes" } = {}) {
  const client = new QueryClient({ defaultOptions: { queries: { retry: false } } });
  return render(
    <QueryClientProvider client={client}>
      <MemoryRouter initialEntries={[url]}>
        <TableReferentielPagine config={config} peutModifier={peutModifier} />
      </MemoryRouter>
    </QueryClientProvider>,
  );
}

/** Critères du dernier appel de liste. */
function derniersCriteres(): CriteresListe {
  const appels = api.lister.mock.calls;
  return appels[appels.length - 1]?.[1] as CriteresListe;
}

describe("TableReferentielPagine", () => {
  beforeEach(() => {
    api.lister.mockReset();
    api.lister.mockImplementation(async (_ressource: string, criteres: CriteresListe) => reponse(criteres));
  });
  afterEach(() => cleanup());

  it("affiche les colonnes de la configuration, le compteur et le regroupement par type", async () => {
    afficher();

    expect(await screen.findByText("4783-1")).toBeTruthy();
    const entetes = screen.getAllByRole("columnheader").map((th) => th.textContent?.trim());
    expect(entetes).toEqual(["Compte", "Nature", "Ligne SROT", "Actions"]);
    expect(screen.getByTestId("compteur").textContent).toBe("31 comptes");
    expect(screen.getByTestId("plage").textContent).toBe("1–25 sur 31");
    expect(screen.getByText("Bloc IS")).toBeTruthy();
    expect(screen.getByText("Bloc RMP")).toBeTruthy();
    expect(screen.getAllByText("Toutes").length).toBeGreaterThan(0);
    expect(derniersCriteres()).toMatchObject({ page: 1, par_page: 25, statut: "actifs" });
  });

  it("envoie la page, la taille de page et le tri demandés", async () => {
    afficher();
    await screen.findByText("4783-1");

    fireEvent.click(screen.getByRole("button", { name: "Page suivante" }));
    await waitFor(() => expect(derniersCriteres()).toMatchObject({ page: 2, par_page: 25 }));
    expect(await screen.findByText("4783-26")).toBeTruthy();
    expect(screen.getByTestId("plage").textContent).toBe("26–31 sur 31");

    fireEvent.change(screen.getByLabelText("Lignes par page"), { target: { value: "50" } });
    await waitFor(() => expect(derniersCriteres()).toMatchObject({ page: 1, par_page: 50 }));

    fireEvent.click(screen.getByRole("button", { name: /Compte/ }));
    await waitFor(() => expect(derniersCriteres()).toMatchObject({ tri: "compte", ordre: "asc" }));
    fireEvent.click(screen.getByRole("button", { name: /Compte/ }));
    await waitFor(() => expect(derniersCriteres()).toMatchObject({ tri: "compte", ordre: "desc" }));
    // Un autre tri que le type : plus de bandeau de groupe.
    expect(screen.queryByText("Bloc IS")).toBeNull();
  });

  it("n'envoie la recherche qu'après la pause de saisie", async () => {
    afficher();
    await screen.findByText("4783-1");
    const champ = screen.getByLabelText("Recherche");

    fireEvent.change(champ, { target: { value: "p" } });
    fireEvent.change(champ, { target: { value: "pe" } });
    fireEvent.change(champ, { target: { value: "per" } });
    expect(derniersCriteres().q).toBeUndefined();

    await waitFor(() => expect(derniersCriteres()).toMatchObject({ q: "per", page: 1 }));
    const recherches = api.lister.mock.calls.map((c) => (c[1] as CriteresListe).q).filter(Boolean);
    expect(recherches).toEqual(["per"]);
    expect(screen.getByRole("button", { name: /Effacer les filtres/ })).toBeTruthy();
  });

  it("masque l'ajout, l'import et la modification sans le rôle chef SOF", async () => {
    afficher({ peutModifier: false });
    await screen.findByText("4783-1");

    expect(screen.queryByRole("button", { name: /Ajouter/ })).toBeNull();
    expect(screen.queryByRole("button", { name: /Importer/ })).toBeNull();
    expect(screen.queryByRole("button", { name: /Modifier 4783-1/ })).toBeNull();
    expect(screen.getByRole("button", { name: /Exporter/ })).toBeTruthy();
  });

  it("montre les boutons d'édition au chef SOF", async () => {
    afficher({ peutModifier: true });
    await screen.findByText("4783-1");

    expect(screen.getByRole("button", { name: /Ajouter/ })).toBeTruthy();
    expect(screen.getByRole("button", { name: "Modifier 4783-1" })).toBeTruthy();
    expect(screen.getByRole("button", { name: "Désactiver 4783-1" })).toBeTruthy();
  });

  it("affiche l'état vide d'une recherche sans résultat", async () => {
    api.lister.mockImplementation(async () => ({ items: [], total: 0, page: 1, par_page: 25, pages: 1 }));
    afficher({ url: "/?onglet=comptes&q=zzz" });

    expect(await screen.findByText("Aucun compte ne correspond à la recherche.")).toBeTruthy();
    expect(screen.getByTestId("compteur").textContent).toBe("0 compte");
  });

  it("affiche l'erreur et relance la lecture avec « Réessayer »", async () => {
    api.lister.mockRejectedValueOnce(new Error("Serveur inaccessible."));
    afficher();

    const cellule = await screen.findByText("Serveur inaccessible.");
    const bouton = within(cellule.closest("td") as HTMLElement).getByRole("button", { name: /Réessayer/ });
    fireEvent.click(bouton);
    expect(await screen.findByText("4783-1")).toBeTruthy();
  });
});
