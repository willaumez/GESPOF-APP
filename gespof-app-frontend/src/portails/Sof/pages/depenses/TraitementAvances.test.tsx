import { afterEach, beforeEach, describe, expect, it, vi } from "vitest";
import { cleanup, fireEvent, render, screen, waitFor, within } from "@testing-library/react";
import { QueryClient, QueryClientProvider } from "@tanstack/react-query";
import { MemoryRouter } from "react-router-dom";
import { MENU_SOF } from "@/portails/Sof/menu";
import type { MenuNavItem } from "@/shared/types/menu.interface";
import type {
  ControlesAvances as Controles,
  EtatSrotAvances,
  PageLignesAvances,
  ReglementAvance,
  SyntheseAvances,
} from "@/portails/Sof/api/depenses/traitement-avances";
import TraitementAvances from "./TraitementAvances";
import AvancesSrot from "./AvancesSrot";
import ControlesAvances from "./ControlesAvances";

const etat = vi.hoisted(() => ({
  chef: true,
  requete: vi.fn(),
  differee: vi.fn(),
  contexte: { periodeId: 3 as number | null, periode: "2025-03", debut: "2025-03-01", fin: "2025-03-31" },
}));

vi.mock("@/shared/lib/api", async (original) => {
  const vrai = await original<typeof import("@/shared/lib/api")>();
  return { ...vrai, requeteApi: (...args: unknown[]) => etat.requete(...args) };
});
vi.mock("@/portails/Sof/lib/requete-differee", () => ({ requeteApiDifferee: (...args: unknown[]) => etat.differee(...args) }));
vi.mock("@/shared/hooks/use-auth", () => ({ useAuth: () => ({ hasAnyRole: () => etat.chef }) }));
vi.mock("@/portails/Sof/hooks/useContexteRequetesSof", () => ({ useContexteRequetesSof: () => etat.contexte }));

const douze = (...debut: string[]) => Array.from({ length: 12 }, (_, i) => debut[i] ?? "0.00");

const ligne = (id: number, extra: Partial<ReglementAvance> = {}): ReglementAvance => ({
  id,
  mois: 3,
  date: "2025-03-28",
  poste: "1140",
  numero_reglement: `6807561${id}`,
  compte: "4701-524",
  exercice: { code: "ANTERIEURE", libelle: "Avance antérieure" },
  nature: 602504,
  titre: 3,
  titre_budgetaire: 3,
  disponibilite: "B",
  beneficiaire: `Bénéficiaire ${id}`,
  montant: "1000000000.00",
  statut: { code: "RETENU", libelle: "Retenu" },
  source: { code: "REGLEMENTS", libelle: "Règles des règlements" },
  code_srot: "D",
  libelle_srot: "Biens et services (ant.)",
  motif: null,
  regle: 140,
  decision: false,
  decidable: false,
  ...extra,
});

const sansNature = (id: number) =>
  ligne(id, {
    nature: null,
    titre: 0,
    titre_budgetaire: 0,
    disponibilite: "N",
    montant: "2256037.00",
    statut: { code: "HORS_SROT", libelle: "Hors SROT" },
    source: { code: "NATURES", libelle: "Natures à 2 chiffres" },
    code_srot: null,
    libelle_srot: null,
    motif: "Nature absente",
    regle: null,
    decidable: true,
  });

const lotFichier = (id: number, nb: number, vide: string | null) => ({
  id,
  fichier_nom: "COMPTA.xlsx",
  mode: "excel",
  date_debut: "2025-01-01",
  date_fin: "2025-11-28",
  nb_lignes: nb,
  montant_total: "0",
  importe_le: "2025-12-01 09:00:00",
  lot_vide: vide,
  origine: "Fichier COMPTA.xlsx",
});

const synthese: SyntheseAvances = {
  exercice: 2025,
  mois: 3,
  libelle_mois: "mars",
  lots: [
    { compte: "4701-5 · avances de l’État", prefixe: "4701-5", source: "ig-avances-4701", lot: lotFichier(7, 137080, null), couvre_le_mois: true },
    { compte: "4706-1 · avances des postes comptables", prefixe: "4706-1", source: "ig-avances-4706", lot: lotFichier(8, 0, "Aucune opération sur le compte pour la période."), couvre_le_mois: true },
  ],
  source_manquante: false,
  execution: { mois_cloture: 0, cloture_le: null, cloture_par: null },
  mois_clos: false,
  calcul: {
    mois: 3,
    calcule_le: "2025-12-01T10:00:00+01:00",
    calcule_par: "Chef SOF",
    lot_ids: [7, 8],
    lots: [
      { source: "ig-avances-4701", id: 7, date_fin: "2025-11-28", nb_lignes: 137080 },
      { source: "ig-avances-4706", id: 8, date_fin: "2025-11-28", nb_lignes: 0 },
    ],
    lignes: 12310,
    sans_date: 0,
    totaux: { RETENU: { nb: 120, montant: "26272358971.00" }, HORS_SROT: { nb: 12190, montant: "2406868796.00" }, A_CLASSER: { nb: 0, montant: "0.00" } },
    ecarts_report: [{ code: "I", avant: "0.00", apres: "25000000000.00", ecart: "25000000000.00" }],
  },
  a_recalculer: false,
  cartes: [
    { statut: "RETENU", libelle: "Retenu", nb: 120, montant: "26272358971.00" },
    { statut: "HORS_SROT", libelle: "Hors SROT", nb: 12190, montant: "2406868796.00" },
    { statut: "A_CLASSER", libelle: "À classer", nb: 0, montant: "0.00" },
  ],
  par_ligne: [
    { code: "B", libelle: "Main d’œuvre non permanente (ant.)", montant: "266108971.00" },
    { code: "D", libelle: "Biens et services (ant.)", montant: "1006250000.00" },
    { code: "I", libelle: "Investissement (ant.)", montant: "25000000000.00" },
  ],
  decisions: 0,
  sans_nature: { nb: 193, montant: "41428148.00" },
  conservation: { total_lot: "28679227767.00", retenu: "26272358971.00", hors_srot: "2406868796.00", a_classer: "0.00", somme: "28679227767.00", ecart: "0.00", ok: true },
  alertes: [{ niveau: "INFO", code: "NATURE_ABSENTE", message: "193 lignes sans nature (41428148.00) : hors SROT, comme le classeur. Vous pouvez reclasser une ligne." }],
  cloture_possible: true,
  refus_cloture: [],
};

const page = (items: ReglementAvance[]): PageLignesAvances => ({ items, total: items.length, montant: "0.00", page: 1, par_page: 25, pages: 1 });

const srot: EtatSrotAvances = {
  exercice: 2025,
  mois_calcules: [1, 2, 3],
  mois_cloture: 0,
  blocs: [
    {
      exercice: { code: "ANTERIEURE", libelle: "Avance antérieure" },
      titre: "Dépenses sur exercices antérieurs",
      mois: douze("1605400000", "3707500000", "26272358971"),
      total: "31585258971.00",
      lignes: [
        { code: "B", libelle: "Main d’œuvre non permanente (ant.)", mois: douze("285200000", "5900000", "266108971"), total: "557208971.00" },
        { code: "D", libelle: "Biens et services (ant.)", mois: douze("1320200000", "3701600000", "1006250000"), total: "6028050000.00" },
        { code: "I", libelle: "Investissement (ant.)", mois: douze("0", "0", "25000000000"), total: "25000000000.00" },
      ],
    },
    { exercice: { code: "EXERCICE", libelle: "Avance de l’exercice" }, titre: "Dépenses sur exercice", mois: douze(), total: "0.00", lignes: [] },
  ],
  total: { mois: douze("1605400000", "3707500000", "26272358971"), total: "31585258971.00" },
  a_classer: { mois: douze(), total: "0.00" },
  hors_srot: [
    { motif: "Solde courante", explication: "Payée sur avance, comptée par les dépenses manuelles (ligne N).", mois: douze("2337400000", "2187100000", "2365440648"), total: "6889940648.00" },
    { motif: "Nature absente", explication: "Pas de nature dans le lot : aucune règle ne s’applique. L’agent peut reclasser une ligne.", mois: douze("25200000", "30800000", "41428148"), total: "97428148.00" },
  ],
};

const controles: Controles = {
  exercice: 2025,
  mois: 3,
  libelle_mois: "mars",
  hors_srot: [
    { motif: "Solde courante", explication: "Payée sur avance, comptée par les dépenses manuelles (ligne N).", nb: 30000, montant: "6889940648.00" },
    { motif: "Nature absente", explication: "Pas de nature dans le lot : aucune règle ne s’applique.", nb: 500, montant: "97428148.00" },
  ],
  par_compte: [
    { compte: "4701-525", exercice: "EXERCICE", libelle_exercice: "Avance de l’exercice", nb: 30400, montant: "6950000000.00" },
    { compte: "4701-524", exercice: "ANTERIEURE", libelle_exercice: "Avance antérieure", nb: 300, montant: "31622627767.00" },
  ],
  par_titre: [
    { titre: 2, libelle: "Personnel", ex: "0.00", ant: "557208971.00", total: "557208971.00" },
    { titre: 3, libelle: "Biens et services", ex: "0.00", ant: "6028050000.00", total: "6028050000.00" },
    { titre: 5, libelle: "Investissement", ex: "0.00", ant: "25000000000.00", total: "25000000000.00" },
  ],
  cles_en_double: [],
  decisions_sans_objet: [],
  fleche_etranger: { nb: 0, montant: "0.00" },
};

const referentiel = {
  exercice: { annee: 2025, deux_chiffres: "25" },
  familles: [],
  natures: [],
  titres: [],
  options: { exercices: [], titres: [], lignes_srot: [{ code: "D", libelle: "Biens et services (ant.)", ligne_rd: 40 }, { code: "Z", libelle: "Autres biens et services", ligne_rd: 30 }] },
};

const appels = (fin: string, methode?: string) =>
  etat.requete.mock.calls.filter(([url, options]) => String(url).split("?")[0].endsWith(fin) && (options as { method?: string } | undefined)?.method === methode);

beforeEach(() => {
  etat.chef = true;
  etat.differee.mockResolvedValue({ ...synthese.calcul });
  etat.requete.mockImplementation(async (url: string, options?: { method?: string; body?: string }) => {
    const chemin = url.split("?")[0];
    if (options?.method === "POST" && chemin.endsWith("/decision")) return { ...sansNature(2), statut: { code: "RETENU", libelle: "Retenu" }, code_srot: "Z", decision: true };
    if (options?.method) return {};
    if (chemin.endsWith("/referentiel/avances-budget")) return referentiel;
    if (chemin.endsWith("/traitement")) return synthese;
    if (chemin.endsWith("/lignes")) return page([ligne(1), sansNature(2), ligne(3, { decision: true, decidable: true, source: { code: "DECISION", libelle: "Décision" }, code_srot: "Z", regle: null })]);
    if (chemin.endsWith("/srot")) return srot;
    if (chemin.endsWith("/srot/detail")) return { ...page([ligne(1)]), mois: 2, libelle_mois: "février", code: "D", motif: null };
    if (chemin.endsWith("/controles")) return controles;
    throw new Error(`URL inattendue ${url}`);
  });
});

afterEach(() => {
  cleanup();
  vi.clearAllMocks();
});

function afficherPage(contenu: React.ReactNode, adresse = "/") {
  const client = new QueryClient({ defaultOptions: { queries: { retry: false } } });
  return render(
    <QueryClientProvider client={client}>
      <MemoryRouter initialEntries={[adresse]}>{contenu}</MemoryRouter>
    </QueryClientProvider>,
  );
}

const toutes = (e: MenuNavItem[]): MenuNavItem[] => e.flatMap((x) => [x, ...toutes(x.children ?? [])]);

describe("menu", () => {
  it("Dépenses › Avances au budget est un groupe de trois pages", () => {
    const entrees = toutes(MENU_SOF.sections.flatMap((s) => s.items));
    expect(entrees.find((e) => e.id === "sof-dep-avances")!.children!.map((e) => [e.label, e.path])).toEqual([
      ["Traitement du mois", "/sof/depenses/avances/traitement"],
      ["Avances et SROT", "/sof/depenses/avances/srot"],
      ["Contrôles", "/sof/depenses/avances/controles"],
    ]);
  });
});

describe("Traitement du mois", () => {
  it("montre les deux lots (4706-1 vide), une carte par statut, la conservation et la nature absente", async () => {
    afficherPage(<TraitementAvances />);
    expect((await screen.findByTestId("lot-4701-5")).textContent).toContain("Fichier COMPTA.xlsx · au 28/11/2025 · 137");
    const poste = screen.getByTestId("lot-4706-1");
    expect(poste.textContent).toContain("0 ligne ·");
    expect(poste.textContent).toContain("Aucune opération sur le compte pour la période.");
    expect(within(screen.getByTestId("carte-RETENU")).getByText(/B .* · D .* · I /)).toBeTruthy();
    await waitFor(() => expect(within(screen.getByTestId("carte-HORS_SROT")).getByText(/solde courante .* · nature absente /)).toBeTruthy());
    expect(within(screen.getByTestId("carte-A_CLASSER")).getByText("À classer")).toBeTruthy();
    expect(screen.getByTestId("conservation").textContent).toContain("à classer");
    expect(screen.getByText(/193 lignes sans nature/)).toBeTruthy();
    expect((screen.getByRole("button", { name: "Clôturer" }) as HTMLButtonElement).disabled).toBe(false);
  });

  it("calcule le mois en traitement différé", async () => {
    afficherPage(<TraitementAvances />);
    fireEvent.click(await screen.findByRole("button", { name: "Relancer" }));
    await waitFor(() => expect(etat.differee).toHaveBeenCalledTimes(1));
    expect(etat.differee.mock.calls[0][0]).toBe("/api/v1/sof/depenses/avances/traitement/calculer");
  });

  it("décide une ligne sans nature : ligne SROT et commentaire obligatoire", async () => {
    afficherPage(<TraitementAvances />, "/?onglet=lignes");
    await screen.findByText("Bénéficiaire 2");
    // Une ligne retenue par une règle ne se décide pas ; une ligne décidée se retire.
    const rangee = (nom: string) => screen.getAllByRole("row").find((r) => within(r).queryByText(nom))!;
    expect(within(rangee("Bénéficiaire 1")).queryByRole("button")).toBeNull();
    expect(within(rangee("Bénéficiaire 3")).getByRole("button", { name: /Retirer la décision/ })).toBeTruthy();
    expect(within(rangee("Bénéficiaire 1")).getByText("Règle 140")).toBeTruthy();

    fireEvent.click(within(rangee("Bénéficiaire 2")).getByRole("button", { name: "Décider" }));
    expect(await screen.findByText("Décider · nature absente")).toBeTruthy();
    expect(screen.getByText(/Pas de nature dans le lot/)).toBeTruthy();
    expect((screen.getByRole("radio", { name: "Garder hors SROT" }) as HTMLInputElement).checked).toBe(true);
    fireEvent.click(screen.getByRole("radio", { name: "Ligne SROT" }));
    const liste = screen.getByLabelText("Ligne SROT de la décision");
    await waitFor(() => expect(within(liste).getByRole("option", { name: "Z · Autres biens et services" })).toBeTruthy());
    fireEvent.change(liste, { target: { value: "Z" } });
    fireEvent.change(screen.getByLabelText("Commentaire"), { target: { value: "Fournitures : nature 602 oubliée" } });
    fireEvent.click(screen.getByRole("button", { name: "Enregistrer" }));
    await waitFor(() => expect(appels("/lignes/2/decision", "POST")).toHaveLength(1));
    expect(JSON.parse(String((appels("/lignes/2/decision", "POST")[0][1] as { body: string }).body))).toEqual({ code_srot: "Z", commentaire: "Fournitures : nature 602 oubliée" });
  });

  it("retire une décision", async () => {
    afficherPage(<TraitementAvances />, "/?onglet=lignes");
    await screen.findByText("Bénéficiaire 3");
    fireEvent.click(screen.getByRole("button", { name: /Retirer la décision/ }));
    await waitFor(() => expect(appels("/lignes/3/decision", "DELETE")).toHaveLength(1));
  });

  it("onglet Par ligne SROT : le mois en deux blocs", async () => {
    afficherPage(<TraitementAvances />, "/?onglet=srot");
    const table = await screen.findByTestId("par-ligne-srot");
    expect(within(table).getByText("Dépenses sur exercices antérieurs")).toBeTruthy();
    expect(within(table).getByText("Dépenses sur exercice")).toBeTruthy();
    expect(within(table).getByText("Investissement (ant.)")).toBeTruthy();
    expect(within(table).getByText("Aucune ligne ce mois-ci.")).toBeTruthy();
    expect(screen.getByTestId("retenu-du-mois").textContent).toMatch(/26/);
  });

  it("sans le rôle chef SOF, ni calcul ni décision", async () => {
    etat.chef = false;
    afficherPage(<TraitementAvances />, "/?onglet=lignes");
    await screen.findByText("Bénéficiaire 2");
    expect(screen.queryByRole("button", { name: /Relancer|Calculer/ })).toBeNull();
    expect(screen.queryByRole("button", { name: "Décider" })).toBeNull();
  });

  it("source manquante : le lot qui ne couvre pas le mois, lien vers l'import IG", async () => {
    etat.requete.mockImplementation(async () => ({
      ...synthese,
      source_manquante: true,
      calcul: null,
      alertes: [],
      lots: [synthese.lots[0], { ...synthese.lots[1], lot: null, couvre_le_mois: false }],
    }));
    afficherPage(<TraitementAvances />);
    expect((await screen.findByTestId("lot-4706-1")).textContent).toContain("Aucun lot pour l’exercice");
    expect(screen.getByRole("link", { name: /Imports › Extractions IG/ }).getAttribute("href")).toBe("/sof/imports/extractions?onglet=ig-operations&preset=ig-avances-etat");
    expect(screen.getByText(/ne couvre pas ce mois/)).toBeTruthy();
  });
});

describe("Avances et SROT", () => {
  it("présente les deux blocs, le hors SROT grisé, et le détail d'une cellule", async () => {
    afficherPage(<AvancesSrot />);
    expect(await screen.findByTestId("bloc-ANTERIEURE")).toBeTruthy();
    expect(screen.getByTestId("bloc-EXERCICE")).toBeTruthy();
    expect(screen.getByTestId("ligne-D")).toBeTruthy();
    expect(screen.getByText("Aucune ligne en 2025.")).toBeTruthy();
    expect(screen.queryByTestId("a-classer")).toBeNull();
    const hors = screen.getAllByTestId("hors-srot");
    expect(hors).toHaveLength(2);
    expect(hors[0].className).toContain("italic");

    fireEvent.click(screen.getByRole("button", { name: "D · Biens et services (ant.) Février" }));
    expect(await screen.findByText("Bénéficiaire 1")).toBeTruthy();
    const detail = etat.requete.mock.calls.find(([url]) => String(url).includes("/srot/detail"));
    expect(String(detail![0])).toContain("mois=2");
    expect(String(detail![0])).toContain("code=D");
    expect(String(detail![0])).toContain("exercice=ANTERIEURE");
  });
});

describe("Contrôles", () => {
  it("hors SROT par motif avec l'explication, par compte, par titre budgétaire", async () => {
    afficherPage(<ControlesAvances />);
    const hors = await screen.findByTestId("hors-srot-motifs");
    expect(within(hors).getByText(/comptée par les dépenses manuelles/)).toBeTruthy();
    expect(screen.getByTestId("total-hors-srot").textContent).toMatch(/6\s?987/);
    expect(within(screen.getByTestId("par-compte")).getByText("4701-525")).toBeTruthy();
    expect(within(screen.getByTestId("par-compte")).getByText("Avance antérieure")).toBeTruthy();
    expect(within(screen.getByTestId("par-titre")).getByText("5 · Investissement")).toBeTruthy();
    expect(screen.getByTestId("titres-ant").textContent).toMatch(/31\s?585/);
  });
});
