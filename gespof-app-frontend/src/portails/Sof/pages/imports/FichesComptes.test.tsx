import { afterEach, describe, expect, it, vi } from "vitest";
import { cleanup, render, screen } from "@testing-library/react";
import { QueryClient, QueryClientProvider } from "@tanstack/react-query";
import { MemoryRouter } from "react-router-dom";
import FichesComptes from "./FichesComptes";

const etat = vi.hoisted(() => ({ requete: vi.fn() }));

vi.mock("@/shared/lib/api", async (original) => {
  const vrai = await original<typeof import("@/shared/lib/api")>();
  return { ...vrai, requeteApi: (...args: unknown[]) => etat.requete(...args) };
});

const compte = (numero: string) => ({ compte: numero, libelle_ligne: "", libelle: "", ligne_srot: { code: "410", libelle: "PENSIONS" }, ordre: 10, actif: true });

function afficher() {
  const client = new QueryClient({ defaultOptions: { queries: { retry: false } } });
  return render(
    <QueryClientProvider client={client}>
      <MemoryRouter initialEntries={["/sof/imports/services/fiches-comptes"]}>
        <FichesComptes />
      </MemoryRouter>
    </QueryClientProvider>,
  );
}

describe("Imports › Fiches de comptes", () => {
  afterEach(() => {
    cleanup();
    etat.requete.mockReset();
  });

  it("liste les comptes actifs du référentiel Retenues et décrit le format FICHE-COMPTE", async () => {
    etat.requete.mockResolvedValue({ items: ["4311-1", "4311-2", "7251-3", "4663-317"].map(compte), total: 4, page: 1, par_page: 100, pages: 1 });
    afficher();

    expect(await screen.findByText("4311-1, 4311-2, 7251-3, 4663-317")).toBeTruthy();
    const appel = String(etat.requete.mock.calls.find(([u]) => String(u).includes("/referentiel/retenues/comptes"))?.[0]);
    expect(appel).toContain("statut=actifs");
    expect(screen.getByText(/Format FICHE-COMPTE : une ligne par écriture, colonnes COMPTE, D_CPTA \(date comptable\), PIECE, LIBELLE, DEBIT, CREDIT\./)).toBeTruthy();
    expect(screen.queryByText(/7251-1|Formulaire de 4 lignes/)).toBeNull();
  });

  it("dit quand le référentiel est indisponible", async () => {
    etat.requete.mockRejectedValue(new Error("Panne"));
    afficher();
    expect(await screen.findByText("Référentiel indisponible")).toBeTruthy();
  });
});
