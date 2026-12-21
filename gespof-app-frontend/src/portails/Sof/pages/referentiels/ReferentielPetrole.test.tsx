import { afterEach, beforeEach, describe, expect, it, vi } from "vitest";
import { cleanup, fireEvent, render, screen } from "@testing-library/react";
import { QueryClient, QueryClientProvider } from "@tanstack/react-query";
import { MemoryRouter } from "react-router-dom";
import ReferentielPetrole from "./ReferentielPetrole";

const etat = vi.hoisted(() => ({ requete: vi.fn() }));

vi.mock("@/shared/lib/api", async (original) => {
  const vrai = await original<typeof import("@/shared/lib/api")>();
  return { ...vrai, requeteApi: (...args: unknown[]) => etat.requete(...args) };
});
vi.mock("@/shared/hooks/use-auth", () => ({
  useAuth: () => ({ hasAnyRole: () => true }),
}));

const TOTAUX: Record<string, number> = { types: 8, comptes: 31, societes: 12, "societes-types": 20 };

function repondre(url: string) {
  const ressource = url.split("?")[0].split("/").pop() ?? "";
  if (ressource === "options") return { types: [], societes: [], lignes_srot: [] };
  return { items: [], total: TOTAUX[ressource], page: 1, par_page: 25, pages: 1 };
}

describe("Référentiel Recettes pétrolières", () => {
  beforeEach(() => {
    etat.requete.mockReset();
    etat.requete.mockImplementation(async (url: string) => repondre(url));
  });
  afterEach(() => cleanup());

  it("affiche le nombre de lignes dans l'onglet actif, pour chacun des onglets", async () => {
    const client = new QueryClient({ defaultOptions: { queries: { retry: false } } });
    render(
      <QueryClientProvider client={client}>
        <MemoryRouter initialEntries={["/sof/referentiels/recettes-petrolieres"]}>
          <ReferentielPetrole />
        </MemoryRouter>
      </QueryClientProvider>,
    );

    const attendus = Object.values(TOTAUX);
    expect(screen.getAllByRole("tab")).toHaveLength(attendus.length);
    for (const [rang, total] of attendus.entries()) {
      fireEvent.click(screen.getAllByRole("tab")[rang]!);
      expect((await screen.findByRole("tab", { selected: true, name: new RegExp(` ${total}$`) }))).toBe(
        screen.getAllByRole("tab")[rang],
      );
      expect(screen.getAllByTestId("compteur-onglet")).toHaveLength(1);
      expect(screen.queryByTestId("compteur")).toBeNull();
    }
  });
});
