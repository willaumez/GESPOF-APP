import { afterEach, beforeEach, describe, expect, it, vi } from "vitest";
import { cleanup, fireEvent, render, screen, waitFor, within } from "@testing-library/react";
import { QueryClient, QueryClientProvider } from "@tanstack/react-query";
import { MemoryRouter, Route, Routes } from "react-router-dom";
import type {
  OperationPetrole,
  PageOperationsPetrole,
  RdModelPetrole,
  SynthesePetrole,
} from "@/portails/Sof/api/recettes/traitement-petrole";
import type { RapprochementPage } from "@/portails/Sof/api/recettes/recettes-petrolieres-pages";
import PageRdModelPetrole from "./RdModelPetrole";
import RapprochementSrpDrap from "./RapprochementSrpDrap";
import TraitementPetrole from "./TraitementPetrole";

const etat = vi.hoisted(() => ({ chef: true, requete: vi.fn(), ecrire: vi.fn() }));

vi.mock("xlsx", async (original) => ({ ...(await original<typeof import("xlsx")>()), writeFile: etat.ecrire }));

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

const MOIS = ["Janvier", "Février", "Mars", "Avril", "Mai", "Juin", "Juillet", "Août", "Septembre", "Octobre", "Novembre", "Décembre"];
const montants = (janvier: string) => [janvier, ...Array<string>(11).fill("0.00")];

const rdModel: RdModelPetrole = {
  annee: 2022,
  mois: MOIS,
  blocs: [
    {
      type: "IS",
      cle_bloc: "4781-11N04",
      libelle: "I.S. PETROLE",
      ligne_srot: "103",
      ligne_srot_libelle: ". I.S. PETROLE",
      lignes: [
        { genre: "societe", code: "790335E", libelle: "TOTAL GABON", matricule: "790335", montants: montants("800000.00"), total: "800000.00" },
        { genre: "non_prevue", code: "", libelle: "Société non prévue", societes: [{ matricule: "783618", nom: "MAUREL & PROM", total: "1000.00" }], montants: montants("1000.00"), total: "1000.00" },
      ],
      montants: montants("801000.00"),
      total: "801000.00",
    },
  ],
  pied: { total_net: { libelle: "Total net", montants: montants("801000.00"), total: "801000.00" } },
  srot: [{ ligne: "103", libelle: ". I.S. PETROLE", types: ["IS"], montants: montants("801000.00"), total: "801000.00" }],
  alertes: [],
  signalements: [],
  executions: [],
};

const ligneRapprochement = (cle: string, libelle: string, domf: string, externe: string, commentaire: string | null = null) => ({
  id: null,
  cle,
  libelle,
  montant_domf: domf,
  montant_externe: externe,
  ecart: (Number(domf) - Number(externe)).toFixed(2),
  commentaire,
  valide: false,
  valide_par: null,
  valide_le: null,
});

const rapprochement: RapprochementPage = {
  periode: { id: 4, mois: 1, exercice_annee: 2022, mois_libelle: "Janvier" },
  domaine: "PETROLE",
  lignes: [
    ligneRapprochement("IS", "I.S. PETROLE", "800000.00", "0.00"),
    ligneRapprochement("RMP", "RMP", "1200000.00", "1200000.00"),
  ],
  ecart_total: "800000.00",
  ecarts_commentes: false,
  valide: false,
  mode: "enregistre",
  message: null,
};

/** Traitement du mois et RD Model sont deux pages : les anciens onglets de l'une mènent à l'autre. */
function rendre(onglet = "synthese", chemin = "/sof/recettes/petrolieres/traitement") {
  const client = new QueryClient({ defaultOptions: { queries: { retry: false } } });
  return render(
    <QueryClientProvider client={client}>
      <MemoryRouter initialEntries={[`${chemin}?onglet=${onglet}`]}>
        <Routes>
          <Route path="/sof/recettes/petrolieres/traitement" element={<TraitementPetrole />} />
          <Route path="/sof/recettes/petrolieres/rd-model" element={<PageRdModelPetrole />} />
          <Route path="/sof/recettes/petrolieres/rapprochement" element={<RapprochementSrpDrap />} />
        </Routes>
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
    if (url.includes("/rd-model")) return rdModel;
    if (url.includes("/rapprochement/ligne")) return { ligne: rapprochement.lignes[0] };
    if (url.includes("/rapprochement")) return rapprochement;
    return synthese;
  });
});

afterEach(() => {
  cleanup();
  etat.requete.mockReset();
  etat.ecrire.mockReset();
});

describe("Export Excel (recettes pétrolières)", () => {
  it("Traitement du mois : lit les opérations statut par statut, sans les non pétrolières", async () => {
    const nonPetroliere = { statut: "ECARTEE_NON_PETROLIERE" as const, libelle: "Non pétrolière", nombre: 27715, montant: "9.00" };
    etat.requete.mockImplementation(async (url: string) =>
      url.includes("/operations") ? pageOperations(url) : { ...synthese, statuts: [...synthese.statuts, nonPetroliere] },
    );
    rendre();
    const bouton = await screen.findByRole("button", { name: "Exporter" });
    await waitFor(() => expect((bouton as HTMLButtonElement).disabled).toBe(false));
    fireEvent.click(bouton);
    const dialogue = await screen.findByRole("dialog", { name: "Exporter · Traitement des recettes pétrolières" });
    fireEvent.click(within(dialogue).getByRole("button", { name: "Exporter" }));

    await waitFor(() => expect(etat.ecrire).toHaveBeenCalledTimes(1));
    const [classeur, nom] = etat.ecrire.mock.calls[0]!;
    expect(nom).toBe("Traitement-Petrole-2022-01-01_2022-01-31.xlsx");
    expect(classeur.SheetNames).toEqual(["Synthèse", "Transferts à qualifier", "Opérations", "Doublons 18-47"]);
    expect(classeur.Sheets["Opérations"]["!ref"]).toBe(`A1:M${1 + 2 * TOTAL}`);
    expect(etat.requete.mock.calls.some(([u]) => String(u).includes("ECARTEE_NON_PETROLIERE"))).toBe(false);
  });
});

describe("Traitement du mois (recettes pétrolières)", () => {
  it("affiche les quatre onglets du traitement et change de contenu", async () => {
    rendre();
    const onglets = within(screen.getByRole("tablist")).getAllByRole("tab");
    expect(onglets.map((o) => o.textContent)).toEqual([
      "Synthèse",
      "Transferts à qualifier",
      "Opérations",
      "Doublons 18 / 47",
    ]);
    expect(await screen.findByText("Règle de conservation")).toBeTruthy();

    fireEvent.click(screen.getByRole("tab", { name: "Doublons 18 / 47" }));
    expect(screen.getByRole("tab", { name: "Doublons 18 / 47" }).getAttribute("aria-selected")).toBe("true");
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

    fireEvent.change(screen.getByRole("combobox", { name: "opération(s) par page" }), { target: { value: "10" } });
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

describe("RD Model et contrôle OP BEAC (recettes pétrolières)", () => {
  it("affiche le RD Model par blocs, avec la société non prévue", async () => {
    rendre("rd-model", "/sof/recettes/petrolieres/rd-model");
    expect(within(screen.getByRole("tablist")).getAllByRole("tab").map((o) => o.textContent)).toEqual([
      "RD Model",
      "Contrôle OP BEAC",
      "Vue annuelle",
    ]);
    expect(await screen.findByText("RD Model › Pétrole Janvier 2022")).toBeTruthy();
    expect(screen.getByText("4781-11N04")).toBeTruthy();
    expect(screen.getByText("TOTAL GABON")).toBeTruthy();
    expect(screen.getByText("Société non prévue")).toBeTruthy();
    expect(screen.getByRole("button", { name: /Exporter \(Excel\)/ })).toBeTruthy();
    // Mois de la période seulement (sans colonne TOTAL).
    const entetes = screen.getAllByRole("columnheader").map((th) => th.textContent?.trim());
    expect(entetes.slice(0, 3)).toEqual(["NIF", "Sociétés pétrolières", "janvier"]);
  });

  it("vue annuelle : douze mois", async () => {
    rendre("annuelle", "/sof/recettes/petrolieres/rd-model");
    expect(await screen.findByText("Vue annuelle 2022")).toBeTruthy();
    expect(screen.getAllByRole("columnheader", { name: "décembre" }).length).toBeGreaterThan(0);
    expect(screen.getAllByRole("columnheader", { name: "TOTAL" }).length).toBeGreaterThan(0);
    expect(screen.queryByRole("group", { name: "Affichage" })).toBeNull();
  });

  it("affiche le contrôle OP BEAC de la période", async () => {
    rendre("controle-beac", "/sof/recettes/petrolieres/rd-model");
    expect(await screen.findByText("Contrôle OP BEAC par type")).toBeTruthy();
    expect(screen.getByText("I.S. PETROLE")).toBeTruthy();
    expect(screen.getByText("Paiements OP BEAC non rapprochés (0)")).toBeTruthy();
  });

  it("renvoie vers le traitement du mois quand la période n’est pas extraite", async () => {
    etat.requete.mockImplementation(async (url: string) =>
      url.includes("/rd-model") ? rdModel : { ...synthese, execution: null, message: "Aucune extraction." },
    );
    rendre("controle-beac", "/sof/recettes/petrolieres/rd-model");
    const lien = await screen.findByRole("link", { name: /Traitement du mois/ });
    expect(lien.getAttribute("href")).toBe("/sof/recettes/petrolieres/traitement");
  });

  it("mène les anciens onglets du traitement vers cette page", async () => {
    rendre("controle-beac");
    expect(await screen.findByText("Contrôle OP BEAC par type")).toBeTruthy();
    expect(screen.getByRole("heading", { name: "RD Model et contrôle OP BEAC" })).toBeTruthy();
  });
});

describe("Rapprochement SRP/DRAP (recettes pétrolières)", () => {
  it("présente DOMF, SRP/DRAP et écart par type, avec le bouton commenter", async () => {
    rendre("", "/sof/recettes/petrolieres/rapprochement");
    expect(await screen.findByText("I.S. PETROLE")).toBeTruthy();
    expect(screen.getByRole("heading", { name: "Rapprochement SRP/DRAP" })).toBeTruthy();
    for (const titre of ["Type", "DOMF", "SRP/DRAP", "Écart", "Commentaire"]) {
      expect(screen.getByRole("columnheader", { name: titre })).toBeTruthy();
    }
    expect(screen.queryByText("Écart à commenter")).toBeNull();
    expect(screen.getByRole("button", { name: "Commenter I.S. PETROLE" })).toBeTruthy();
    expect(screen.getByText("Total")).toBeTruthy();
    expect((screen.getByRole("button", { name: /Valider/ }) as HTMLButtonElement).disabled).toBe(true);
  });

  it("enregistre le montant SRP/DRAP saisi en FCFA", async () => {
    rendre("", "/sof/recettes/petrolieres/rapprochement");
    const champ = await screen.findByRole("textbox", { name: "SRP/DRAP I.S. PETROLE" });
    fireEvent.change(champ, { target: { value: "800000" } });
    fireEvent.blur(champ);
    await waitFor(() =>
      expect(etat.requete).toHaveBeenCalledWith(
        expect.stringContaining("/rapprochement/ligne"),
        expect.objectContaining({
          method: "PUT",
          body: JSON.stringify({ periode_id: 4, cle: "IS", montant_externe: "800000.00" }),
        }),
      ),
    );
  });

  it("n’offre ni saisie ni validation sans le rôle chef SOF", async () => {
    etat.chef = false;
    rendre("", "/sof/recettes/petrolieres/rapprochement");
    expect(await screen.findByText("I.S. PETROLE")).toBeTruthy();
    expect(screen.queryByRole("textbox", { name: "SRP/DRAP I.S. PETROLE" })).toBeNull();
    expect(screen.queryByRole("button", { name: /Valider/ })).toBeNull();
    expect(screen.queryByRole("button", { name: "Importer" })).toBeNull();
  });

  it("ouvre le dialogue d’import SRP/DRAP pour le chef SOF", async () => {
    rendre("", "/sof/recettes/petrolieres/rapprochement");
    await screen.findByText("I.S. PETROLE");
    const importer = screen.getByRole("button", { name: "Importer" }) as HTMLButtonElement;
    expect(importer.disabled).toBe(false);
    fireEvent.click(importer);
    expect(await screen.findByText("Importer · SRP / DRAP")).toBeTruthy();
    expect(screen.getByRole("radio", { name: "SRP" })).toBeTruthy();
    expect(screen.getByRole("radio", { name: "DRAP" })).toBeTruthy();
    expect((screen.getByRole("radio", { name: "SRP" }) as HTMLInputElement).checked).toBe(true);
    expect(screen.getByRole("button", { name: "Déposer le fichier SRP" })).toBeTruthy();
    expect(screen.getByRole("button", { name: "Choisir un fichier…" })).toBeTruthy();
  });
});

