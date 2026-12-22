import { afterEach, beforeEach, describe, expect, it, vi } from "vitest";
import { cleanup, fireEvent, render, screen, waitFor, within } from "@testing-library/react";
import { QueryClient, QueryClientProvider } from "@tanstack/react-query";
import { MemoryRouter, Route, Routes } from "react-router-dom";
import { ErreurApi } from "@/shared/lib/api";
import { feuilleMandatsTva, feuilleTcdTva } from "@/portails/Sof/lib/export-remboursements-tva";
import type { EtatSrotTva, MandatTva, PageRestesTva, SyntheseTofeTva, SyntheseTva } from "@/portails/Sof/api/recettes/traitement-tva";
import RapTofeTva from "./RapTofeTva";
import RemboursementsTva from "./RemboursementsTva";
import TraitementTva from "./TraitementTva";

const etat = vi.hoisted(() => ({
  chef: true,
  requete: vi.fn(),
  ecrire: vi.fn(),
  contexte: { periodeId: 4 as number | null, periode: "2022-02", debut: "2022-02-01", fin: "2022-02-28" },
}));

vi.mock("@/shared/lib/api", async (original) => {
  const vrai = await original<typeof import("@/shared/lib/api")>();
  return { ...vrai, requeteApi: (...args: unknown[]) => etat.requete(...args) };
});
vi.mock("xlsx", async (original) => ({ ...(await original<typeof import("xlsx")>()), writeFile: etat.ecrire }));
vi.mock("@/shared/hooks/use-auth", () => ({ useAuth: () => ({ hasAnyRole: () => etat.chef }) }));
vi.mock("@/portails/Sof/hooks/useContexteRequetesSof", () => ({ useContexteRequetesSof: () => etat.contexte }));

const MOIS = ["Janvier", "Février", "Mars", "Avril", "Mai", "Juin", "Juillet", "Août", "Septembre", "Octobre", "Novembre", "Décembre"];
const douze = (...debut: string[]) => Array.from({ length: 12 }, (_, i) => debut[i] ?? "0.00");

const execution = {
  id: 1,
  annee: 2022,
  date_situation: "2022-02-28",
  mois_cloture: 1,
  extrait_le: "2022-03-01T10:00:00+01:00",
  extrait_par: "Chef SOF",
  calcule_le: null,
  cloture_le: null,
  cloture_par: "Chef SOF",
};

const alerte = (genre: string, titre: string, plus = {}) => ({ genre, titre, detail: "Détail.", bloquante: false, information: false, nombre: 1, montant: "1000.00", ...plus });

const synthese: SyntheseTva = {
  periode: { debut: "2022-01-01", fin: "2022-02-28" },
  execution,
  statuts: [
    { statut: "RETENU", libelle: "Retenu", nombre: 2, montant: "500.00" },
    { statut: "NON_RETROUVE", libelle: "Non retrouvé dans IG", nombre: 1, montant: "300.00" },
    { statut: "ECARTE", libelle: "Écarté · motif saisi", nombre: 0, montant: "0.00" },
  ],
  conservation: { total_dc: "800.00", reparti: "800.00", ecart: "0.00", equilibre: true },
  retenu_ig: "500.00",
  reglements_sans_mandat: { nombre: 1, montant: "999.00" },
  a_recalculer: false,
  alertes: [alerte("sans_nature", "20 mandat(s) payés dans IG sans nature"), alerte("compensation", "116 mandat(s) réglés par compensation", { information: true })],
  message: null,
};

const reglement = (id: number) => ({ id, d_cpta: "2022-02-03", n_regl: `R${id}`, poste: "1140", matricule: "790100", tiers: "SOCIETE", nature: "81", montant: "200.00" });

const mandat = (id: number, plus: Partial<MandatTva> = {}): MandatTva => ({
  id,
  dat_regl: "2022-02-03",
  n_emis: `10${id}`,
  n_regl: "1",
  d_emis: "2022-01-05",
  compte: "4781-31",
  poste: "10",
  mode_reglement: "320",
  mode_libelle: "BANQUE",
  matricule: "790100",
  beneficiaire: "SOCIETE EXEMPLE",
  montant: "200.00",
  montant_net: "200.00",
  num_bv: null,
  objet: "REMB TVA",
  statut: "RETENU",
  statut_libelle: "Retenu",
  exercice: "COURANT",
  exercice_libelle: "Courant",
  ligne_srot: "400",
  mois: 2,
  petrole: false,
  matricule_different: false,
  montant_multiple: false,
  motif_non_retrouve: null,
  motif_non_retrouve_libelle: null,
  reglement: reglement(50),
  decision: null,
  motif: null,
  decide_par: null,
  decide_le: null,
  candidats: [reglement(60)],
  ...plus,
});

const mandats = [mandat(1), mandat(2, { dat_regl: "2022-01-10", mois: 1, montant_multiple: true })];

const srot: EtatSrotTva = {
  annee: 2022,
  mois: MOIS,
  execution,
  lignes: [
    { code: "400", libelle: "REMBOURSEMENTS COURANTS", exercice: "COURANT", petrole: douze("1000000.00"), hors_petrole: douze("2000000.00", "500000.00"), total: douze("3000000.00", "500000.00"), cumul: "3500000.00" },
    { code: "401", libelle: "REMBOURSEMENTS ARRIERES", exercice: "ANTERIEUR", petrole: douze(), hors_petrole: douze("4000000.00"), total: douze("4000000.00"), cumul: "4000000.00" },
  ],
  total: { montants: douze("7000000.00", "500000.00"), cumul: "7500000.00" },
  tva_nette: {
    libelle: "T.V.A",
    composantes: [
      { code: "184", libelle: "RECETTES BRUTES", signe: 1, montants: douze("90000000.00"), cumul: "90000000.00" },
      { code: "400", libelle: "REMBOURSEMENTS COURANTS", signe: -1, montants: douze("3000000.00", "500000.00"), cumul: "3500000.00" },
    ],
    montants: douze("83000000.00", "-500000.00"),
    cumul: "82500000.00",
    mois_sans_brute: [2],
  },
  message: null,
};

const couple = (mois: string, cumul: string) => ({ mois, cumul });
const tofe: SyntheseTofeTva = {
  annee: 2022,
  mois: 2,
  mois_libelle: "Février",
  execution,
  ligne_a_repartir: "200",
  natures: {
    hors_petrole: {
      libelle: "Hors pétrole",
      restes_a_payer: "1000.00",
      reglements_courants: couple("10.00", "30.00"),
      reglements_arrieres: couple("0.00", "40.00"),
      liquidations: couple("1010.00", "1030.00"),
      recettes_a_repartir: couple("5.00", "15.00"),
    },
    petrole: {
      libelle: "Pétrole",
      restes_a_payer: "7000.00",
      reglements_courants: couple("0.00", "0.00"),
      reglements_arrieres: couple("0.00", "0.00"),
      liquidations: couple("7000.00", "7000.00"),
      recettes_a_repartir: null,
    },
  },
  conversion: { annee: 2022, mois: 2, devise: "USD", taux_usd_xaf: null, rmp_assala_usd: "3000000.00", rmp_assala_saisie: false, rmp_assala_xaf: null },
  message: null,
};

const restes: PageRestesTva = {
  execution,
  lignes: [
    { ref: "M9", genre: "PAYE_APRES", genre_libelle: "Réglé après la date de situation", n_emis: "77", n_regl: "1", d_emis: "2021-12-01", d_regl: "2022-04-02", poste: "10", matricule: "790100", beneficiaire: "SOCIETE", montant: "1000.00", petrole: false, objet: "REMB", blocage: null },
  ],
  par_emission: [{ emission: "2021", libelle: "Année 2021", nombre: 1, petrole: "0.00", hors_petrole: "1000.00", total: "1000.00" }],
  totaux: { nombre: 1, petrole: "0.00", hors_petrole: "1000.00", total: "1000.00" },
  montant: "1000.00",
  total: 1,
  page: 1,
  par_page: 25,
  pages: 1,
};

const appels = (fin: string) => etat.requete.mock.calls.filter(([u]) => String(u).split("?")[0]?.endsWith(fin));
const dernier = (fin: string) => String(appels(fin).at(-1)?.[0]);
const corps = (fin: string) => JSON.parse(String((appels(fin).at(-1)?.[1] as { body?: string } | undefined)?.body));
const bouton = (nom: string | RegExp) => screen.getByRole("button", { name: nom }) as HTMLButtonElement;
const onglets = () => within(screen.getByRole("tablist")).getAllByRole("tab").map((o) => o.textContent);

function rendre(chemin: string) {
  const client = new QueryClient({ defaultOptions: { queries: { retry: false } } });
  return render(
    <QueryClientProvider client={client}>
      <MemoryRouter initialEntries={[`/sof/recettes/tva/${chemin}`]}>
        <Routes>
          <Route path="/sof/recettes/tva/traitement" element={<TraitementTva />} />
          <Route path="/sof/recettes/tva/remboursements" element={<RemboursementsTva />} />
          <Route path="/sof/recettes/tva/tofe" element={<RapTofeTva />} />
        </Routes>
      </MemoryRouter>
    </QueryClientProvider>,
  );
}

beforeEach(() => {
  etat.chef = true;
  etat.contexte = { periodeId: 4, periode: "2022-02", debut: "2022-02-01", fin: "2022-02-28" };
  etat.requete.mockImplementation(async (url: string) => {
    if (url.includes("/mandats")) {
      return { execution, lignes: mandats, montant: "400.00", total: 30, page: 1, par_page: 25, pages: 2, options: { statuts: [], exercices: [{ valeur: "ANTERIEUR", libelle: "Antérieur" }], alertes: [] } };
    }
    if (url.includes("/reglements-sans-mandat")) return { execution, lignes: [reglement(70)], montant: "200.00", total: 1, page: 1, par_page: 25, pages: 1 };
    if (url.includes("/restes-a-payer")) return restes;
    if (url.includes("/etat-srot")) return srot;
    if (url.includes("/traitement/tofe")) return tofe;
    if (url.includes("/decisions")) return { nombre: 1, message: "1 mandat(s) mis à jour." };
    return synthese;
  });
});

afterEach(() => {
  cleanup();
  etat.requete.mockReset();
  etat.ecrire.mockReset();
});

describe("Traitement du mois (TVA)", () => {
  it("affiche les onglets, la conservation et les mois clôturés", async () => {
    rendre("traitement");
    expect(onglets()).toEqual(["Synthèse", "Mandats DC ↔ règlements IG", "Règlements IG sans mandat", "Restes à payer"]);
    expect(await screen.findByText("Total DC, équilibré")).toBeTruthy();
    expect(screen.getByText(/Clôturé jusqu’à janvier/)).toBeTruthy();
    expect(bouton("Clôturer").disabled).toBe(false);
  });

  it("une alerte ouvre les mandats filtrés", async () => {
    rendre("traitement");
    fireEvent.click((await screen.findAllByRole("button", { name: "Voir les mandats" }))[0]!);
    await waitFor(() => expect(dernier("/mandats")).toContain("alerte=SANS_NATURE"));
  });

  it("revient à la première page quand un filtre change", async () => {
    rendre("traitement?onglet=appariement");
    fireEvent.click(await screen.findByRole("button", { name: "Page suivante" }));
    await waitFor(() => expect(dernier("/mandats")).toContain("page=2"));
    fireEvent.change(screen.getByLabelText("Exercice"), { target: { value: "ANTERIEUR" } });
    await waitFor(() => expect(dernier("/mandats")).toMatch(/page=1&.*exercice=ANTERIEUR/));
  });

  it("choisit un autre règlement, défait l’appariement, et n’écarte qu’avec un motif", async () => {
    rendre("traitement?onglet=appariement");
    const ouvrir = async () => fireEvent.click(await screen.findByRole("button", { name: "Détail du mandat 101" }));
    await ouvrir();
    fireEvent.click(await screen.findByRole("button", { name: "Choisir" }));
    await waitFor(() => expect(corps("/decisions")).toEqual({ action: "apparier", ids: [1], reglement_id: 60 }));
    await waitFor(() => expect(screen.queryByRole("dialog")).toBeNull());

    await ouvrir();
    fireEvent.click(await screen.findByRole("button", { name: "Défaire" }));
    await waitFor(() => expect(corps("/decisions")).toEqual({ action: "desapparier", ids: [1] }));
    await waitFor(() => expect(screen.queryByRole("dialog")).toBeNull());

    await ouvrir();
    fireEvent.click(await screen.findByRole("button", { name: "Écarter avec motif" }));
    expect(bouton("Écarter").disabled).toBe(true);
    fireEvent.change(screen.getByLabelText("Motif"), { target: { value: "Doublon" } });
    fireEvent.click(bouton("Écarter"));
    await waitFor(() => expect(corps("/decisions")).toEqual({ action: "ecarter", ids: [1], motif: "Doublon" }));
  });

  it("un mandat d’un mois clôturé ne se modifie pas", async () => {
    rendre("traitement?onglet=appariement");
    fireEvent.click(await screen.findByRole("button", { name: "Détail du mandat 102" }));
    await screen.findByRole("dialog");
    expect(screen.queryByRole("button", { name: /Défaire|Choisir|Écarter/ })).toBeNull();
  });

  it("une clôture refusée garde le dialogue ouvert, avec la raison", async () => {
    const normal = etat.requete.getMockImplementation()!;
    etat.requete.mockImplementation(async (url: string) => {
      if (url.includes("/cloturer")) throw new ErreurApi(400, "Clôture impossible : recalculez d’abord.");
      return normal(url);
    });
    rendre("traitement");
    await screen.findByText("Total DC, équilibré");
    fireEvent.click(bouton("Clôturer"));
    const dialogue = await screen.findByRole("dialog", { name: "Clôturer jusqu’à février 2022 ?" });
    fireEvent.click(within(dialogue).getByRole("button", { name: "Clôturer" }));
    expect(await within(dialogue).findByText("Clôture impossible : recalculez d’abord.")).toBeTruthy();
  });

  it("masque les actions sans le rôle chef SOF", async () => {
    etat.chef = false;
    rendre("traitement?onglet=appariement");
    fireEvent.click(await screen.findByRole("button", { name: "Détail du mandat 101" }));
    await screen.findByRole("dialog");
    expect(screen.queryByRole("button", { name: /Relancer|Clôturer|Défaire|Choisir|Écarter/ })).toBeNull();
  });
});

describe("Remboursements et SROT", () => {
  it("affiche 400, 401 et la TVA nette, et signale le mois sans TVA brute", async () => {
    rendre("remboursements");
    expect(await screen.findByRole("button", { name: "400 Janvier" })).toBeTruthy();
    expect(screen.getByText("Total des remboursements")).toBeTruthy();
    const nette = screen.getByText("TVA nette", { selector: "td" }).closest("tr")!;
    expect(nette.textContent).toContain("83");
    expect(screen.getByRole("alert").textContent).toContain("Pas de TVA brute pour février");
  });

  it("ouvre les mandats de la cellule cliquée", async () => {
    rendre("remboursements");
    fireEvent.click(await screen.findByRole("button", { name: "400 Janvier pétrole" }));
    expect(await screen.findByText("Janvier 2022, pétrole")).toBeTruthy();
    await waitFor(() => expect(dernier("/mandats")).toMatch(/statut=RETENU&ligne_srot=400&mois=1&petrole=oui/));
  });

  it("exporte depuis le dialogue, avec l’aperçu et tous les mandats retenus", async () => {
    etat.requete.mockImplementation(async (url: string) =>
      url.includes("/mandats") ? { execution, lignes: [mandat(1)], montant: "200.00", total: 1, page: 1, par_page: 100, pages: 1 } : srot,
    );
    rendre("remboursements");
    await screen.findByRole("button", { name: "400 Janvier" });
    fireEvent.click(bouton("Exporter"));
    const dialogue = await screen.findByRole("dialog", { name: "Exporter · Remboursements de TVA" });
    expect(within(dialogue).getByText("CODE")).toBeTruthy();
    expect(etat.ecrire).not.toHaveBeenCalled();

    fireEvent.click(within(dialogue).getByRole("button", { name: "Exporter" }));
    await waitFor(() => expect(etat.ecrire).toHaveBeenCalledTimes(1));
    const [classeur, nom] = etat.ecrire.mock.calls[0]!;
    expect(nom).toBe("Remboursements-TVA-2022.xlsx");
    expect(classeur.SheetNames).toEqual(["TCD TVA DC", "Mandats"]);
    expect(classeur.Sheets.Mandats["!ref"]).toBe("A1:N2");
    expect(dernier("/mandats")).toMatch(/statut=RETENU&page=1&par_page=100/);
  });

  it("exporte CODE, MOIS et MONTANT en FCFA, et le détail des mandats", () => {
    expect(feuilleTcdTva(srot)).toEqual([
      ["CODE", "MOIS", "MONTANT"],
      ["400", 1, 3000000],
      ["400", 2, 500000],
      ["401", 1, 4000000],
    ]);
    const [entetes, premiere] = feuilleMandatsTva([mandat(1)]);
    expect(premiere).toHaveLength(entetes!.length);
    expect(premiere!.slice(0, 5)).toEqual(["400", 2, "Courant", "Hors pétrole", "03/02/2022"]);
  });
});

describe("RAP et synthèse TOFE", () => {
  it("sépare hors pétrole et pétrole", async () => {
    rendre("tofe");
    expect(onglets()).toEqual(["Synthèse TOFE", "RAP TVA", "Taux de change et RMP Assala"]);
    const liquidations = () => screen.getByText("Liquidations").closest("tr")!.textContent;
    await screen.findByText("Recettes à répartir");
    expect(liquidations()).toMatch(/1\s?010.*1\s?030/);
    fireEvent.click(bouton("Pétrole"));
    expect(liquidations()).toMatch(/7\s?000/);
    expect(screen.queryByText("Recettes à répartir")).toBeNull();
  });

  it("RAP : émissions de la plus récente à la plus ancienne, paginées", async () => {
    const annees = Array.from({ length: 12 }, (_, i) => String(2010 + i));
    const groupe = (emission: string) => ({ ...restes.par_emission[0]!, emission, libelle: emission });
    etat.requete.mockImplementation(async (url: string) =>
      url.includes("/restes-a-payer") ? { ...restes, par_emission: [...annees, "2022-01", "2022-02"].map(groupe) } : tofe,
    );
    rendre("tofe?onglet=rap");
    await screen.findByRole("button", { name: "2022-02" });
    const libelles = () => screen.getAllByRole("row").slice(1).map((r) => r.querySelector("td")!.textContent);
    expect(libelles()).toEqual(["2022-02", "2022-01", ...[...annees].reverse(), "Total"]);
    expect(screen.getByText(/14 date\(s\) d’émission/)).toBeTruthy();

    fireEvent.change(screen.getByLabelText("Lignes par page"), { target: { value: "10" } });
    fireEvent.click(bouton("Page suivante"));
    expect(libelles()).toEqual(["2013", "2012", "2011", "2010", "Total"]);
  });

  it("RAP : une ligne ouvre ses mandats dans un dialogue, Total les ouvre tous", async () => {
    rendre("tofe?onglet=rap");
    const annee = await screen.findByRole("button", { name: "Année 2021" });
    expect(screen.queryByText("Réglé le 02/04/2022")).toBeNull();

    fireEvent.click(annee.closest("tr")!);
    const dialogue = await screen.findByRole("dialog", { name: "Restes à payer · Année 2021" });
    expect(await within(dialogue).findByText("Réglé le 02/04/2022")).toBeTruthy();
    expect(dernier("/restes-a-payer")).toMatch(/emission=2021&tri=date&ordre=desc/);

    fireEvent.click(within(dialogue).getByRole("button", { name: "Fermer" }));
    fireEvent.click(bouton("Total"));
    expect(await screen.findByRole("dialog", { name: "Restes à payer · toutes les émissions" })).toBeTruthy();
    await waitFor(() => expect(dernier("/restes-a-payer")).not.toContain("emission="));
  });

  it("convertit la RMP Assala et enregistre le montant et le taux", async () => {
    rendre("tofe?onglet=conversion");
    fireEvent.change(await screen.findByLabelText(/Taux moyen/), { target: { value: "abc" } });
    expect(bouton("Enregistrer").disabled).toBe(true);
    fireEvent.change(screen.getByLabelText(/Taux moyen/), { target: { value: "580,5" } });
    expect(screen.getByText(/1\s?741\s?500\s?000 FCFA/)).toBeTruthy();
    fireEvent.click(bouton("Enregistrer"));
    await waitFor(() => expect(corps("/taux-change")).toEqual({ exercice_annee: 2022, taux: [{ mois: 2, devise: "USD", taux: "580.5" }] }));
    expect(corps("/rmp-assala")).toEqual({ periode_id: 4, rmp_assala_usd: "3000000" });
  });

  it("n’enregistre pas la RMP sur un autre mois quand la période SROT n’est pas celle de la date de fin", async () => {
    etat.contexte = { ...etat.contexte, periode: "2022-01" };
    rendre("tofe?onglet=conversion");
    expect(((await screen.findByLabelText("Montant USD")) as HTMLInputElement).disabled).toBe(true);
    fireEvent.change(screen.getByLabelText(/Taux moyen/), { target: { value: "580" } });
    fireEvent.click(bouton("Enregistrer"));
    await waitFor(() => expect(appels("/taux-change")).toHaveLength(1));
    expect(appels("/rmp-assala")).toHaveLength(0);
  });
});
