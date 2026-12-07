import { describe, expect, it, vi } from "vitest";
import { render, screen } from "@testing-library/react";
import { QueryClientProvider } from "@tanstack/react-query";
import { MemoryRouter } from "react-router-dom";
import { creerQueryClient } from "@/shared/lib/query-client";
import { obtenirSituationSrot } from "@/portails/Sof/api/srot/srot";
import Page from "./SituationResumee";

const contexte = { periodeId: 4, periode: "2022-03", debut: "2022-01-01", fin: "2022-03-31" };

vi.mock("@/portails/Sof/hooks/useContexteRequetesSof", () => ({
  useContexteRequetesSof: () => contexte,
}));
vi.mock("@/portails/Sof/components/FraicheurSources", () => ({
  FraicheurSources: () => null,
}));
vi.mock("@/portails/Sof/api/srot/srot", () => ({
  obtenirSituationSrot: vi.fn(async () => ({
    periode: { id: 4, exercice_annee: 2022, mois: 3, statut: "OUVERTE" },
    lignes: [
      { id: "100", libelle: "Balance d'entrée", niveau: 0, section: true, cumul_precedent: "10", mois: "5", cumul: "15" },
      { id: "110", libelle: "Recettes douanières", niveau: 1, section: false, cumul_precedent: "1", mois: "2", cumul: "3" },
    ],
  })),
}));

describe("Situation résumée (TanStack Query)", () => {
  it("affiche les lignes et interroge l'API avec le signal et la période de la clé", async () => {
    const client = creerQueryClient();
    render(
      <QueryClientProvider client={client}>
        <MemoryRouter>
          <Page />
        </MemoryRouter>
      </QueryClientProvider>,
    );

    expect(await screen.findByText("Recettes douanières")).toBeTruthy();
    expect(screen.getByText(/Exercice 2022 · mois 3/)).toBeTruthy();

    const appel = vi.mocked(obtenirSituationSrot).mock.calls[0];
    expect(appel[0]).toBe(4);
    expect(appel[1]?.signal).toBeInstanceOf(AbortSignal);
    expect(appel[1]?.contexteSof).toEqual({ periode: "2022-03", debut: "2022-01-01", fin: "2022-03-31" });
  });
});
