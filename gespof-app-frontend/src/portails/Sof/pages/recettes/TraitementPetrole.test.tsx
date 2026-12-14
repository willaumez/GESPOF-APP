import { afterEach, beforeEach, describe, expect, it, vi } from "vitest";
import { cleanup, fireEvent, render, screen, waitFor, within } from "@testing-library/react";
import { QueryClient, QueryClientProvider } from "@tanstack/react-query";
import { MemoryRouter } from "react-router-dom";
import type {
  OperationPetrole,
  PageOperationsPetrole,
  SynthesePetrole,
} from "@/portails/Sof/api/recettes/traitement-petrole";
import TraitementPetrole from "./TraitementPetrole";

const etat = vi.hoisted(() => ({ chef: true, requete: vi.fn() }));

vi.mock("@/shared/lib/api", async (original) => {
  const vrai = await original<typeof import("@/shared/lib/api")>();
  return { ...vrai, requeteApi: (...args: unknown[]) => etat.requete(...args) };
});
vi.mock("@/shared/hooks/use-auth", () => ({
  useAuth: () => ({ hasAnyRole: () => etat.chef }),
}));
vi.mock("@/portails/Sof/hooks/useContexteRequetesSof", () => ({
  useContexteRequetesSof: () => ({ periodeId: 4, periode: "2022-01", debut: "2022-01-01", fin: "2022-01-31" }),
}));

const TOTAL = 37;

const synthese: SynthesePetrole = {
  periode: { debut: "2022-01-01", fin: "2022-01-31" },
  execution: {
    id: 1,
    debut: "2022-01-01",
    fin: "2022-01-31",
    statut: "OUVERTE",
    statut_libelle: "Ouverte",
    extrait_le: "2026-12-14T10:00:00+01:00",
    extrait_par: "Chef SOF",
    cloture_le: null,
    cloture_par: null,
    paiements_op_beac: 3,
  },
  statuts: [
    { statut: "RETENUE", libelle: "Retenue", nombre: 30, montant: "2000000.00" },
    { statut: "A_QUALIFIER", libelle: "À qualifier", nombre: 7, montant: "40000.00" },
  ],
  conservation: {
    extrait: "2040000.00",
    retenu: "2000000.00",
    ecarte: "0.00",
    hors_couple: "0.00",
    a_qualifier: "40000.00",
    ecart: "0.00",
    equilibre: true,
  },
  alertes: [],
  controle_beac: {
    types: [{ type: "IS", libelle: "I.S. PETROLE", op_beac: "800000.00", gespof: "800000.00", ecart: "0.00" }],
    non_rapproches: [],
    total_op_beac: "800000.00",
    total_gespof: "800000.00",
    ecart: "0.00",
  },
  types_qualification: [{ valeur: "IS", libelle: "I.S. PETROLE", ligne_srot: "103" }],
  message: null,
};

function operation(i: number): OperationPetrole {
  return {
    id: i,
    date: "2022-01-05",
    n_regl: `1400${String(i).padStart(4, "0")}`,
    compte: "1812-201",
    nature: null,
    couple: "1812-201",
    matricule: "790335",
    societe: "TOTAL GABON",
    tiers: "TOTAL GABON",
    montant: "800000.00",
    mode: "Bancaire",
    type: "TRANSFERT",
    type_libelle: "TRANSFERTS",
    statut: "A_QUALIFIER",
    statut_libelle: "À qualifier",
    motif: null,
    proposition: {
      score: 100,
      type: "IS",
      type_libelle: "I.S. PETROLE",
      paiement: {
        cle: `GM|${i}|20220105`,
        date: "2022-01-05",
        n_regl: `1400${String(i).padStart(4, "0")}`,
        matricule: "790335",
        tiers: "TOTAL",
        montant: "800000.00",
        motif: "1000 IS Pétrole",
        type: "IS",
        type_libelle: "I.S. PETROLE",
        libelle: `OP BEAC règlement ${i}`,
      },
    },
    preuve: null,
    decision: null,
    decide_par: null,
    decide_le: null,
    exceptionnelle: false,
    doublon_annule: false,
    doublon_de: null,
  };
}

/** Réponse paginée du serveur pour l'URL reçue. */
function pageOperations(url: string): PageOperationsPetrole {
  const q = new URL(url, "http://x").searchParams;
  const parPage = Number(q.get("par_page") ?? 25);
  const page = Number(q.get("page") ?? 1);
  const tous = Array.from({ length: TOTAL }, (_, i) => operation(i + 1));
  return {
    execution: synthese.execution,
    lignes: tous.slice((page - 1) * parPage, page * parPage),
    total: TOTAL,
    page,
    par_page: parPage,
    pages: Math.ceil(TOTAL / parPage),
    options: {
      statuts: [
        { valeur: "RETENUE", libelle: "Retenue" },
        { valeur: "A_QUALIFIER", libelle: "À qualifier" },
      ],
      types: [{ valeur: "IS", libelle: "I.S. PETROLE" }],
      types_qualification: synthese.types_qualification,
      comptes: ["1812-201", "4783-51"],
      societes: [{ valeur: "790335", libelle: "TOTAL GABON" }],
      paiements: [],
    },
  };
}

function rendre(onglet = "synthese") {
  const client = new QueryClient({ defaultOptions: { queries: { retry: false } } });
  return render(
    <QueryClientProvider client={client}>
      <MemoryRouter initialEntries={[`/sof/recettes/petrolieres/traitement?onglet=${onglet}`]}>
        <TraitementPetrole />
      </MemoryRouter>
    </QueryClientProvider>,
  );
}

/** URL des appels GET /operations reçus. */
function appelsOperations(): string[] {
  return etat.requete.mock.calls.map((c) => String(c[0])).filter((u) => u.includes("/operations"));
}

beforeEach(() => {
  etat.chef = true;
  etat.requete.mockImplementation(async (url: string) => {
    if (url.includes("/operations")) return pageOperations(url);
    if (url.includes("/decisions")) return { nombre: 1, message: "ok" };
    return synthese;
  });
});

afterEach(() => {
  cleanup();
  etat.requete.mockReset();
});

describe("Traitement du mois (recettes pétrolières)", () => {
  it("affiche les six onglets et change de contenu", async () => {
    rendre();
    const onglets = within(screen.getByRole("tablist")).getAllByRole("tab");
    expect(onglets.map((o) => o.textContent)).toEqual([
      "Synthèse",
      "Transferts à qualifier",
      "Opérations",
      "Doublons 18 / 47",
      "RD Model",
      "Contrôle OP BEAC",
    ]);
    expect(await screen.findByText("Règle de conservation")).toBeTruthy();

    fireEvent.click(screen.getByRole("tab", { name: "Contrôle OP BEAC" }));
    expect(await screen.findByText("Contrôle OP BEAC par type")).toBeTruthy();
    expect(screen.getByRole("tab", { name: "Contrôle OP BEAC" }).getAttribute("aria-selected")).toBe("true");
  });

  it("filtre et pagine la liste des opérations côté serveur", async () => {
    rendre("operations");
    expect(await screen.findByText("37 opération(s)")).toBeTruthy();
    expect(appelsOperations().at(-1)).toContain("par_page=25");

    fireEvent.change(screen.getByRole("combobox", { name: "Statut" }), { target: { value: "A_QUALIFIER" } });
    await waitFor(() => expect(appelsOperations().at(-1)).toContain("statut=A_QUALIFIER"));

    fireEvent.change(screen.getByRole("combobox", { name: "Type" }), { target: { value: "IS" } });
    await waitFor(() => expect(appelsOperations().at(-1)).toMatch(/statut=A_QUALIFIER.*type=IS|type=IS.*statut=A_QUALIFIER/));

    fireEvent.click(screen.getByRole("button", { name: "Page suivante" }));
    await waitFor(() => expect(appelsOperations().at(-1)).toContain("page=2"));
    expect(await screen.findByText("Page 2 / 2")).toBeTruthy();

    fireEvent.change(screen.getByRole("combobox", { name: "Opérations par page" }), { target: { value: "10" } });
    await waitFor(() => expect(appelsOperations().at(-1)).toMatch(/page=1.*par_page=10|par_page=10.*page=1/));
    expect(await screen.findByText("Page 1 / 4")).toBeTruthy();
  });

  it("propose les actions de qualification au chef SOF", async () => {
    rendre("transferts");
    expect((await screen.findAllByRole("button", { name: "Valider" })).length).toBeGreaterThan(0);
    expect(screen.getByRole("button", { name: /Valider toutes les propositions à 100/ })).toBeTruthy();
    expect(screen.getByRole("button", { name: "Relancer" })).toBeTruthy();

    fireEvent.click(screen.getAllByRole("button", { name: "Valider" })[0]);
    await waitFor(() =>
      expect(etat.requete).toHaveBeenCalledWith(
        expect.stringContaining("/decisions"),
        expect.objectContaining({ method: "POST", body: JSON.stringify({ action: "valider", ids: [1] }) }),
      ),
    );
  });

  it("masque les actions de qualification sans le rôle chef SOF", async () => {
    etat.chef = false;
    rendre("transferts");
    expect(await screen.findByText("25 opération(s)".replace("25", "37"))).toBeTruthy();
    expect(screen.queryByRole("button", { name: "Valider" })).toBeNull();
    expect(screen.queryByRole("button", { name: /Valider toutes les propositions/ })).toBeNull();
    expect(screen.queryByRole("button", { name: "Écarter" })).toBeNull();
    expect(screen.queryByRole("button", { name: "Relancer" })).toBeNull();
    expect(screen.queryByRole("button", { name: "Clôturer" })).toBeNull();
  });
});
