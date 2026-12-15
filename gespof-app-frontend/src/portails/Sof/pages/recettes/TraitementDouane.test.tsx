import { afterEach, beforeEach, describe, expect, it, vi } from "vitest";
import { cleanup, fireEvent, render, screen, waitFor, within } from "@testing-library/react";
import { QueryClient, QueryClientProvider } from "@tanstack/react-query";
import { MemoryRouter, Route, Routes } from "react-router-dom";
import type {
  OperationDouane,
  PageOperationsDouane,
  RdModelDouane,
  SyntheseDouane,
} from "@/portails/Sof/api/recettes/traitement-douane";
import type { RapprochementDouanePage } from "@/portails/Sof/api/recettes/recettes-douanieres-pages";
import PageRdModelDouane from "./RdModelDouane";
import RapprochementSrdDrhp from "./RapprochementSrdDrhp";
import TraitementDouane from "./TraitementDouane";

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

const execution = {
  id: 1,
  debut: "2022-01-01",
  fin: "2022-01-31",
  statut: "OUVERTE" as const,
  statut_libelle: "Ouverte",
  extrait_le: "2022-02-01T10:00:00+01:00",
  extrait_par: "Chef SOF",
  cloture_le: null,
  cloture_par: null,
  comptes_non_references: 1,
};

const synthese: SyntheseDouane = {
  periode: { debut: "2022-01-01", fin: "2022-01-31" },
  execution,
  statuts: [
    { statut: "RETENUE", libelle: "Retenue", nombre: 4, montant: "38600000.00" },
    { statut: "ECARTEE", libelle: "Écartée", nombre: 0, montant: "0.00" },
  ],
  conservation: { extrait: "38600000.00", retenu: "38600000.00", ecarte: "0.00", ecart: "0.00", equilibre: true },
  par_type: [
    { type: "DOUANE_A_CREDIT", libelle: "DOUANE A CRÉDIT", nature: "HORS_RUSID", nature_libelle: "Hors RUSID", nombre: 1, montant: "1000000.00" },
    { type: "RUSID", libelle: "RUSID", nature: "RUSID", nature_libelle: "RUSID", nombre: 3, montant: "36850000.00" },
  ],
  par_nature: [
    { nature: "HORS_RUSID", libelle: "Hors RUSID", nombre: 1, montant: "1000000.00" },
    { nature: "RUSID", libelle: "RUSID", nombre: 3, montant: "36850000.00" },
  ],
  total: { nombre: 4, montant: "37850000.00" },
  alertes: [
    {
      genre: "compte_non_reference",
      titre: "Compte douanier non référencé : 4784-114",
      detail: "3 opération(s) sur la période, non comptée(s).",
      compte: "4784-114",
      nombre: 3,
      montant: "7000000.00",
    },
  ],
  message: null,
};

const operation = (id: number, nature: "HORS_RUSID" | "RUSID", compte: string, montant: string): OperationDouane => ({
  id,
  nature,
  nature_libelle: nature === "RUSID" ? "RUSID" : "Hors RUSID",
  compte,
  compte_libelle: nature === "RUSID" ? "RUSID" : "REC DOUANE A CRD OWENDO",
  type: nature === "RUSID" ? "RUSID" : "DOUANE_A_CREDIT",
  type_libelle: nature === "RUSID" ? "RUSID" : "DOUANE A CRÉDIT",
  d_cpta: "2022-01-05",
  date_encaissement: null,
  mois: "Janvier 2022",
  hors_periode: false,
  poste: nature === "RUSID" ? "2103" : "210",
  n_regl: nature === "RUSID" ? null : "14000001",
  n_op: null,
  c_nat: null,
  matricule: null,
  libelle: nature === "RUSID" ? "RECETTE PERCEPTION D'OWENDO" : "Déclarant 1",
  disponibilite: nature === "RUSID" ? null : "B",
  disponibilite_libelle: nature === "RUSID" ? null : "Bancaire",
  nb_lignes: nature === "RUSID" ? 2 : 1,
  montant,
  statut: "RETENUE",
  statut_libelle: "Retenue",
  motif: null,
  decide_par: null,
  decide_le: null,
});

function pageOperations(url: string): PageOperationsDouane {
  const rusid = url.includes("nature=RUSID");
  const resumeComptes = url.includes("resume_comptes=true");
  const lignes = url.includes("corrigees=true")
    ? []
    : rusid
      ? [operation(11, "RUSID", "4663-218", "35415000.00")]
      : resumeComptes
        ? []
        : [operation(1, "HORS_RUSID", "4784-101", "1000000.00")];
  const options = {
    natures: [{ valeur: "HORS_RUSID", libelle: "Hors RUSID" }, { valeur: "RUSID", libelle: "RUSID" }],
    types: [{ valeur: "DOUANE_A_CREDIT", libelle: "DOUANE A CRÉDIT" }, { valeur: "RUSID", libelle: "RUSID" }],
    comptes: [
      { valeur: "4784-101", libelle: "4784-101 · REC DOUANE A CRD OWENDO" },
      { valeur: "4663-218", libelle: "4663-218 · RUSID" },
    ],
    statuts: [{ valeur: "RETENUE", libelle: "Retenue" }, { valeur: "ECARTEE", libelle: "Écartée" }],
    disponibilites: [{ valeur: "N", libelle: "Numéraire" }, { valeur: "B", libelle: "Bancaire" }],
  };
  if (resumeComptes && !rusid) {
    return {
      execution,
      lignes: [],
      comptes: [
        {
          compte: "4784-101",
          libelle: "REC DOUANE A CRD OWENDO",
          type: "DOUANE_A_CREDIT",
          type_libelle: "DOUANE A CRÉDIT",
          nombre: 1,
          montant: "1000000.00",
        },
      ],
      total: 1,
      montant: "1000000.00",
      page: 1,
      par_page: 1,
      pages: 1,
      options,
    };
  }
  return {
    execution,
    lignes,
    total: lignes.length,
    montant: lignes.reduce((s, l) => s + Number(l.montant), 0).toFixed(2),
    page: 1,
    par_page: 25,
    pages: lignes.length > 0 ? 1 : 0,
    options,
  };
}

const douze = (premier: string) => [premier, ...Array.from({ length: 11 }, () => "0.00")];

const rdModel: RdModelDouane = {
  annee: 2022,
  mois: ["Janvier", "Février", "Mars", "Avril", "Mai", "Juin", "Juillet", "Août", "Septembre", "Octobre", "Novembre", "Décembre"],
  blocs: [
    {
      type: "DOUANE_A_CREDIT",
      libelle: "DOUANE A CRÉDIT",
      libelle_total: "Total Douane à Crédit",
      nature: "HORS_RUSID",
      nature_libelle: "Hors RUSID",
      ligne_srot: "300",
      ligne_srot_libelle: "A. DOUANES",
      actif: true,
      lignes: [{ compte: "4784-101", libelle: "REC DOUANE A CRD OWENDO", actif: true, montants: douze("7394914104.00"), total: "7394914104.00" }],
      montants: douze("7394914104.00"),
      total: "7394914104.00",
    },
  ],
  total_douane: { libelle: "TOTAL DOUANE", montants: douze("7394914104.00"), total: "7394914104.00" },
  srot: [{ ligne: "300", libelle: "A. DOUANES", types: ["DOUANE_A_CREDIT"], montants: douze("7394914104.00"), total: "7394914104.00" }],
  alertes: [],
  executions: [execution],
  mois_extraits: [1],
};

const ligne = (cle: string, libelle: string, domf: string, externe: string) => ({
  id: null,
  cle,
  libelle,
  montant_domf: domf,
  montant_externe: externe,
  ecart: (Number(domf) - Number(externe)).toFixed(2),
  commentaire: null,
  valide: false,
  valide_par: null,
  valide_le: null,
});

const rapprochement: RapprochementDouanePage = {
  periode: { id: 4, mois: 1, exercice_annee: 2022, mois_libelle: "janvier" },
  domaine: "DOUANE",
  lignes: [ligne("4784-101", "REC DOUANE A CRD OWENDO", "1000000.00", "0.00"), ligne("4663-218", "RUSID", "36850000.00", "36850000.00")],
  groupes: [
    { libelle: "DOUANE A CRÉDIT", type: "DOUANE_A_CREDIT", libelle_total: "Total Douane à Crédit", lignes: [ligne("4784-101", "REC DOUANE A CRD OWENDO", "1000000.00", "0.00")] },
    { libelle: "RUSID", type: "RUSID", libelle_total: "Total RUSID", lignes: [ligne("4663-218", "RUSID", "36850000.00", "36850000.00")] },
  ],
  ecart_total: "1000000.00",
  ecarts_commentes: false,
  valide: false,
  mode: "enregistre",
  message: null,
};

function rendre(chemin: string) {
  const client = new QueryClient({ defaultOptions: { queries: { retry: false } } });
  return render(
    <QueryClientProvider client={client}>
      <MemoryRouter initialEntries={[chemin]}>
        <Routes>
          <Route path="/sof/recettes/douanieres/traitement" element={<TraitementDouane />} />
          <Route path="/sof/recettes/douanieres/rd-model" element={<PageRdModelDouane />} />
          <Route path="/sof/recettes/douanieres/rapprochement" element={<RapprochementSrdDrhp />} />
        </Routes>
      </MemoryRouter>
    </QueryClientProvider>,
  );
}

beforeEach(() => {
  etat.chef = true;
  etat.requete.mockImplementation(async (url: string) => {
    if (url.includes("/operations")) return pageOperations(url);
    if (url.includes("/decisions")) return { nombre: 1, message: "1 opération(s) mise(s) à jour." };
    if (url.includes("/rd-model")) return rdModel;
    if (url.includes("/rapprochement/ligne")) return { ligne: rapprochement.lignes[0] };
    if (url.includes("/rapprochement")) return rapprochement;
    return synthese;
  });
});

afterEach(() => {
  cleanup();
  etat.requete.mockReset();
});

describe("Traitement du mois (recettes douanières)", () => {
  it("affiche les quatre onglets, les totaux par type et l’alerte de compte non référencé", async () => {
    rendre("/sof/recettes/douanieres/traitement");

    expect(within(screen.getByRole("tablist")).getAllByRole("tab").map((o) => o.textContent)).toEqual([
      "Synthèse",
      "Opérations Hors RUSID",
      "RUSID",
      "Corrections",
    ]);
    expect(await screen.findByText("Compte douanier non référencé : 4784-114")).toBeTruthy();
    expect(screen.getByRole("link", { name: "Référentiel des comptes" }).getAttribute("href")).toBe(
      "/sof/referentiels/recettes-douanes?onglet=comptes",
    );
    expect(screen.getByRole("button", { name: "DOUANE A CRÉDIT" })).toBeTruthy();
    expect(screen.getByText("Équilibrée")).toBeTruthy();
  });

  it("montre le RUSID par mois et par poste comptable", async () => {
    rendre("/sof/recettes/douanieres/traitement?onglet=rusid");

    expect(await screen.findByText("RECETTE PERCEPTION D'OWENDO")).toBeTruthy();
    expect(screen.getByText("2103")).toBeTruthy();
    const type = await screen.findByLabelText("Type");
    expect((type as HTMLSelectElement).disabled).toBe(true);
    expect((type as HTMLSelectElement).value).toBe("RUSID");
    const compte = screen.getByLabelText("Compte");
    expect((compte as HTMLSelectElement).disabled).toBe(true);
    expect((compte as HTMLSelectElement).value).toBe("4663-218");
    await waitFor(() =>
      expect(
        etat.requete.mock.calls.some(
          ([u]) =>
            String(u).includes("/operations") &&
            String(u).includes("nature=RUSID") &&
            String(u).includes("type=RUSID"),
        ),
      ).toBe(true),
    );
  });

  it("corrige la date d’encaissement d’une opération avec un motif", async () => {
    rendre("/sof/recettes/douanieres/traitement?onglet=operations");

    fireEvent.click(await screen.findByRole("button", { name: "Compte 4784-101" }));
    fireEvent.click(await screen.findByRole("button", { name: "Détail 4784-101 1000000.00" }));
    fireEvent.click(await screen.findByRole("button", { name: /Corriger la date/ }));
    fireEvent.change(screen.getByLabelText("Date d’encaissement retenue"), { target: { value: "2022-02-03" } });
    const enregistrer = screen.getByRole("button", { name: "Enregistrer la date" });
    expect((enregistrer as HTMLButtonElement).disabled).toBe(true);
    fireEvent.change(screen.getByLabelText("Motif"), { target: { value: "Encaissée en février." } });
    fireEvent.click(enregistrer);

    await waitFor(() => {
      const appel = etat.requete.mock.calls.find(([u]) => String(u).endsWith("/decisions"));
      expect(JSON.parse(String((appel?.[1] as { body?: string })?.body))).toEqual({
        action: "corriger_date",
        ids: [1],
        date_encaissement: "2022-02-03",
        motif: "Encaissée en février.",
      });
    });
  });

  it("masque Extraire, Clôturer et les corrections sans le rôle chef SOF", async () => {
    etat.chef = false;
    rendre("/sof/recettes/douanieres/traitement?onglet=operations");

    fireEvent.click(await screen.findByRole("button", { name: "Compte 4784-101" }));
    fireEvent.click(await screen.findByRole("button", { name: "Détail 4784-101 1000000.00" }));
    expect(await screen.findByRole("dialog")).toBeTruthy();
    expect(screen.queryByRole("button", { name: /Corriger la date/ })).toBeNull();
    expect(screen.queryByRole("button", { name: /Relancer|Extraire/ })).toBeNull();
  });
});

describe("RD Model et vue annuelle (recettes douanières)", () => {
  it("affiche les blocs par type, le total du type et TOTAL DOUANE", async () => {
    rendre("/sof/recettes/douanieres/rd-model");

    expect(await screen.findByText("RD Model › Douanes Janvier 2022")).toBeTruthy();
    expect(screen.getByText("REC DOUANE A CRD OWENDO")).toBeTruthy();
    expect(screen.getByText("Total Douane à Crédit")).toBeTruthy();
    expect(screen.getByText("TOTAL DOUANE")).toBeTruthy();
    // Janvier seulement (mois de la période), sans colonne TOTAL.
    const entetes = screen.getAllByRole("columnheader").map((th) => th.textContent?.trim());
    expect(entetes).toEqual(["Types", "Compte", "Libellé", "janvier"]);
  });

  it("vue annuelle : douze mois", async () => {
    rendre("/sof/recettes/douanieres/rd-model?onglet=annuelle");

    expect(await screen.findByText("Vue annuelle 2022")).toBeTruthy();
    expect(screen.getByRole("columnheader", { name: "Décembre" })).toBeTruthy();
    expect(screen.getByRole("columnheader", { name: "Total" })).toBeTruthy();
    expect(screen.queryByText("Extraction")).toBeNull();
    expect(screen.queryByRole("group", { name: "Affichage" })).toBeNull();
  });
});

describe("Rapprochement SRD/DRHP", () => {
  it("affiche une ligne par compte, les sous-totaux par type et l’écart à commenter", async () => {
    rendre("/sof/recettes/douanieres/rapprochement");

    expect(await screen.findByText("Rapprochement par compte")).toBeTruthy();
    expect(screen.getAllByRole("columnheader").map((th) => th.textContent?.trim())).toEqual([
      "Types",
      "Compte",
      "Libellé",
      "DOMF",
      "DRHP",
      "Écart",
      "Commentaire",
    ]);
    expect(screen.getByText("Total Douane à Crédit")).toBeTruthy();
    expect(screen.getByText("Total RUSID")).toBeTruthy();
    expect(screen.getByText("TOTAL DOUANE")).toBeTruthy();
    expect(screen.queryByText("Écart à commenter")).toBeNull();
    expect(screen.getByRole("button", { name: "Commenter 4784-101" })).toBeTruthy();
    expect(screen.getByLabelText("DRHP 4784-101")).toBeTruthy();
    expect((screen.getByRole("button", { name: /Valider/ }) as HTMLButtonElement).disabled).toBe(true);
  });
});
