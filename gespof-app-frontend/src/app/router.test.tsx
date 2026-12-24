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
vi.mock("@/portails/Sof/pages/recettes/TraitementTva", () => ({ default: Adresse }));
vi.mock("@/portails/Sof/pages/recettes/RapTofeTva", () => ({ default: Adresse }));
vi.mock("@/portails/Sof/pages/recettes/TraitementCorrespondants", () => ({ default: Adresse }));
vi.mock("@/portails/Sof/pages/recettes/TraitementRetenues", () => ({ default: Adresse }));
vi.mock("@/portails/Sof/pages/recettes/TraitementAppuisEmprunts", () => ({ default: Adresse }));
vi.mock("@/portails/Sof/pages/depenses/TraitementReglements", () => ({ default: Adresse }));
vi.mock("@/portails/Sof/pages/depenses/TraitementCreditsDelegues", () => ({ default: Adresse }));
vi.mock("@/portails/Sof/pages/depenses/TraitementAvances", () => ({ default: Adresse }));

afterEach(cleanup);

describe("anciennes adresses des recettes fiscales, de la TVA, des correspondants, des retenues, des appuis, des règlements, des crédits délégués et des avances", () => {
  it.each([
    ["/sof/recettes/impots", "/sof/recettes/fiscales/impots"],
    ["/sof/recettes/dgi/drhp", "/sof/recettes/fiscales/rapprochement?onglet=drhp"],
    ["/sof/recettes/fiscales/mode", "/sof/recettes/fiscales/rapprochement?onglet=mode"],
    ["/sof/recettes/fiscales/appariement", "/sof/recettes/fiscales/traitement?onglet=appariement"],
    ["/sof/recettes/fiscales/nature", "/sof/recettes/fiscales/impots?onglet=nature"],
    ["/sof/recettes/tva/rapprochement", "/sof/recettes/tva/traitement?onglet=appariement"],
    ["/sof/recettes/tva/rap", "/sof/recettes/tva/tofe?onglet=rap"],
    ["/sof/recettes/correspondants", "/sof/recettes/correspondants/traitement"],
    ["/sof/recettes/retenues", "/sof/recettes/retenues/traitement"],
    ["/sof/depenses/manuelles/retenues", "/sof/recettes/retenues/traitement"],
    ["/sof/recettes/appuis-avances-emprunts", "/sof/recettes/appuis-avances-emprunts/traitement"],
    ["/sof/depenses/reglements", "/sof/depenses/reglements/traitement"],
    ["/sof/srot-depenses/reglements", "/sof/depenses/reglements/traitement"],
    ["/sof/depenses/credits-delegues", "/sof/depenses/credits-delegues/traitement"],
    ["/sof/srot-depenses/credits", "/sof/depenses/credits-delegues/traitement"],
    ["/sof/depenses/avances", "/sof/depenses/avances/traitement"],
    ["/sof/srot-depenses/avances", "/sof/depenses/avances/traitement"],
  ])("%s mène à %s", async (ancienne, nouvelle) => {
    render(
      <MemoryRouter initialEntries={[ancienne]}>
        <AppRoutes />
      </MemoryRouter>,
    );
    expect((await screen.findByTestId("adresse")).textContent).toBe(nouvelle);
  });
});
