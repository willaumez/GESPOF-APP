import { afterEach, describe, expect, it, vi } from "vitest";
import { cleanup, render, screen } from "@testing-library/react";
import { MemoryRouter, Outlet, useLocation } from "react-router-dom";
import { AppRoutes } from "./router";

function Adresse() {
  const { pathname, search } = useLocation();
  return <p data-testid="adresse">{pathname + search}</p>;
}

vi.mock("@/shared/hooks/use-auth", () => ({ useAuth: () => ({ isAuthenticated: true, loading: false }) }));
vi.mock("@/portails/Sof/layout/SofLayout", () => ({ default: () => <Outlet /> }));
vi.mock("@/portails/Sof/pages/recettes/TraitementFiscal", () => ({ default: Adresse }));
vi.mock("@/portails/Sof/pages/recettes/FeuilleImpots", () => ({ default: Adresse }));
vi.mock("@/portails/Sof/pages/recettes/RapprochementDgi", () => ({ default: Adresse }));

afterEach(cleanup);

describe("anciennes adresses des recettes fiscales", () => {
  it.each([
    ["/sof/recettes/impots", "/sof/recettes/fiscales/impots"],
    ["/sof/recettes/dgi/drhp", "/sof/recettes/fiscales/rapprochement?onglet=drhp"],
    ["/sof/recettes/fiscales/mode", "/sof/recettes/fiscales/rapprochement?onglet=mode"],
    ["/sof/recettes/fiscales/appariement", "/sof/recettes/fiscales/traitement?onglet=appariement"],
    ["/sof/recettes/fiscales/nature", "/sof/recettes/fiscales/impots?onglet=nature"],
  ])("%s mène à %s", async (ancienne, nouvelle) => {
    render(
      <MemoryRouter initialEntries={[ancienne]}>
        <AppRoutes />
      </MemoryRouter>,
    );
    expect((await screen.findByTestId("adresse")).textContent).toBe(nouvelle);
  });
});
