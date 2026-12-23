import { afterEach, beforeEach, describe, expect, it, vi } from "vitest";
import { cleanup, fireEvent, render, screen, within } from "@testing-library/react";
import { QueryClient, QueryClientProvider } from "@tanstack/react-query";
import { MemoryRouter } from "react-router-dom";
import ReferentielAppuisEmprunts from "./ReferentielAppuisEmprunts";

const etat = vi.hoisted(() => ({ chef: true, requete: vi.fn() }));

vi.mock("@/shared/lib/api", async (original) => {
  const vrai = await original<typeof import("@/shared/lib/api")>();
  return { ...vrai, requeteApi: (...args: unknown[]) => etat.requete(...args) };
});
vi.mock("@/shared/hooks/use-auth", () => ({ useAuth: () => ({ hasAnyRole: () => etat.chef }) }));

const options = {
  lignes_srot: [
    { ligne_rd: 83, code: "AUU", libelle: "OTA" },
    { ligne_rd: 89, code: "AY3", libelle: "Appuis budgétaires" },
  ],
  alimentations: [
    { code: "CALCULEE", libelle: "Calculée (dépenses manuelles)" },
    { code: "SAISIE", libelle: "Saisie d’opérations" },
  ],
  lignes_calcul: [{ code: "AAE4", libelle: "Ligne 64 · EMISSION O.T.A" }],
  lignes_imputations: [{ code: "AAE4", libelle: "Ligne 64 · EMISSION O.T.A" }],
  lignes_bailleur: [{ ligne: 70, libelle: "Ligne 70 · BAD" }],
  imports: [{ code: "titres-smc", libelle: "Émissions BTA / OTA (SMC)", page: "/sof/imports/services/titres" }],
};
const ligne = (id: number, ligneSrot: { ligne_rd: number; code: string; libelle: string } | null, libelle: string, calculee: boolean) => ({
  id,
  ligne_srot: ligneSrot,
  libelle_agent: libelle,
  alimentation: calculee ? options.alimentations[0] : options.alimentations[1],
  code_m: calculee ? { code: "AAE4", ligne: 64, libelle: "EMISSION O.T.A" } : { code: "AAE8", ligne: 69, libelle: "Appuis budgétaires" },
  code_m_remboursement: null,
  detail_bailleur: !calculee && ligneSrot !== null,
  service: calculee ? "SMC" : "Prévision",
  preset_import: calculee ? "titres-smc" : null,
  ordre: id * 10,
  actif: true,
});
const lignes = [
  ligne(1, options.lignes_srot[0], "OTA · émissions", true),
  ligne(7, options.lignes_srot[1], "Appuis budgétaires", false),
  ligne(8, null, "Avance BEAC (information)", false),
];
const bailleurs = [{ id: 1, code: "BAD", libelle: "Banque africaine de développement", ligne_imputations: { ligne: 70, libelle: "BAD" }, ordre: 1, actif: true }];

function afficher(onglet?: string) {
  const client = new QueryClient({ defaultOptions: { queries: { retry: false } } });
  return render(
    <QueryClientProvider client={client}>
      <MemoryRouter initialEntries={[`/sof/referentiels/appuis-emprunts${onglet ? `?onglet=${onglet}` : ""}`]}>
        <ReferentielAppuisEmprunts />
      </MemoryRouter>
    </QueryClientProvider>,
  );
}

vi.stubGlobal("ResizeObserver", class { observe() {} unobserve() {} disconnect() {} });
Element.prototype.scrollIntoView = () => undefined;

describe("Référentiel Appuis, avances et emprunts", () => {
  beforeEach(() => {
    etat.chef = true;
    etat.requete.mockReset();
    etat.requete.mockImplementation(async (url: string) => {
      if (url.includes("/options")) return options;
      if (url.includes("/ancienne-correspondance")) {
        return {
          lignes: [{ code_m: "AAE4", libelle: "OTA émission", code_srot: "AUU", nature: "Ressource", ligne_referentiel: { id: 1, libelle_agent: "OTA · émissions", actif: true }, identique: true, constat: "Identique" }],
          identiques: 1,
          differences: 0,
        };
      }
      if (url.includes("/bailleurs")) return { items: bailleurs, total: 1, page: 1, par_page: 25, pages: 1 };
      return { items: lignes, total: 3, page: 1, par_page: 25, pages: 1 };
    });
  });
  afterEach(() => cleanup());

  it("présente les deux onglets, la ligne SROT et la ligne de calcul de chaque ligne", async () => {
    afficher();
    expect(await screen.findByText("OTA · émissions")).toBeTruthy();
    expect(screen.getAllByRole("tab").map((o) => o.textContent)).toEqual(["Lignes", "Bailleurs"]);
    const ota = screen.getByText("OTA · émissions").closest("tr")!;
    expect(ota.textContent).toContain("83 · AUU");
    expect(ota.textContent).toContain("AAE4 · ligne 64");
    expect(screen.getByText("Avance BEAC (information)").closest("tr")!.textContent).toContain("Aucune");

    fireEvent.click(screen.getByRole("tab", { name: "Bailleurs" }));
    expect(await screen.findByText("Banque africaine de développement")).toBeTruthy();
    expect(String(etat.requete.mock.calls.at(-1)?.[0])).toContain("/referentiel/appuis-emprunts/bailleurs");
  });

  it("le chef SOF ajoute et compare à l'ancienne correspondance", async () => {
    afficher();
    await screen.findByText("OTA · émissions");
    expect(screen.getByRole("button", { name: "Ajouter" })).toBeTruthy();
    fireEvent.click(screen.getByRole("button", { name: "Reprendre de l'ancienne correspondance" }));
    const dialogue = await screen.findByRole("dialog");
    expect(await within(dialogue).findByText("Les 1 lignes de l'ancienne correspondance sont reprises à l'identique.")).toBeTruthy();
  });

  it("un agent lit sans pouvoir modifier", async () => {
    etat.chef = false;
    afficher();
    await screen.findByText("OTA · émissions");
    expect(screen.queryByRole("button", { name: "Ajouter" })).toBeNull();
    expect(screen.queryByRole("button", { name: "Reprendre de l'ancienne correspondance" })).toBeNull();
    expect(screen.getByRole("button", { name: /Exporter/ })).toBeTruthy();
  });
});
