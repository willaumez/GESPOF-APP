import { afterEach, beforeEach, describe, expect, it, vi } from "vitest";
import { cleanup, render, screen, within } from "@testing-library/react";
import { MemoryRouter } from "react-router-dom";
import type { EtatChaineExecution } from "@/portails/Sof/api/execution";
import ExecutionDepenses from "./ExecutionDepenses";

const api = vi.hoisted(() => ({
  titresNatures: vi.fn(),
}));

vi.mock("@/portails/Sof/api/execution", () => ({
  obtenirExecutionTitresNatures: (...a: unknown[]) => api.titresNatures(...a),
  obtenirExecutionTitres: vi.fn(),
  obtenirExecutionMissions: vi.fn(),
  obtenirExecutionControles: vi.fn(),
  obtenirHorsOrdonnances: vi.fn(),
  telechargerExecutionDepensesXlsx: vi.fn(),
}));
vi.mock("@/portails/Sof/hooks/PeriodeContext", () => ({ usePeriode: () => ({ periodeSof: { id: 3 } }) }));

const chaine = (p: Partial<EtatChaineExecution> & Pick<EtatChaineExecution, "cle">): EtatChaineExecution => ({
  libelle: p.cle === "avances" ? "Avances au budget" : "Crédits délégués",
  calcule: true,
  mois_non_calcules: [],
  lien: p.cle === "avances" ? "/sof/depenses/avances/traitement" : "/sof/depenses/credits-delegues/traitement",
  message: null,
  ...p,
});

function afficher() {
  return render(
    <MemoryRouter initialEntries={["/sof/execution/depenses?onglet=titres-natures"]}>
      <ExecutionDepenses />
    </MemoryRouter>,
  );
}

beforeEach(() => {
  api.titresNatures.mockResolvedValue({ lignes: [], manques: [], sources: {}, chaines: [] });
});

afterEach(() => {
  cleanup();
  vi.clearAllMocks();
});

describe("Exécution des dépenses : chaînes dépenses", () => {
  it("une chaîne non calculée est signalée avec un lien vers son Traitement du mois", async () => {
    api.titresNatures.mockResolvedValue({
      lignes: [],
      manques: [],
      sources: {},
      chaines: [
        chaine({ cle: "avances", calcule: false, mois_non_calcules: [2, 3], message: "Avances au budget : chaîne non calculée pour février et mars 2025. Le bloc ne compte pas ces mois." }),
        chaine({ cle: "cdel" }),
      ],
    });
    afficher();

    const bandeau = await screen.findByTestId("chaine-avances");
    expect(bandeau.textContent).toContain("chaîne non calculée pour février et mars 2025");
    expect(within(bandeau).getByRole("link", { name: "Traitement du mois" }).getAttribute("href")).toBe("/sof/depenses/avances/traitement");
    // Les crédits délégués sont calculés : rien à signaler.
    expect(screen.queryByTestId("chaine-cdel")).toBeNull();
  });

  it("chaînes calculées ou réponse sans état (ancienne capture) : aucun bandeau", async () => {
    api.titresNatures.mockResolvedValue({ lignes: [], manques: [], sources: {} });
    afficher();
    await screen.findByText("Titres et natures", { selector: "button" });
    expect(screen.queryByTestId("chaine-avances")).toBeNull();
    expect(screen.queryByTestId("chaine-cdel")).toBeNull();
  });
});
