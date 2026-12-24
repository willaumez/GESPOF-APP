import { afterEach, beforeEach, describe, expect, it, vi } from "vitest";
import { cleanup, fireEvent, render, screen, waitFor, within } from "@testing-library/react";
import { QueryClient, QueryClientProvider } from "@tanstack/react-query";
import { MemoryRouter } from "react-router-dom";
import { ErreurApi } from "@/shared/lib/api";
import { MENU_SOF } from "@/portails/Sof/menu";
import type { MenuNavItem } from "@/shared/types/menu.interface";
import type { EtatSrotReglements, LigneReglement, PageLignesReglements, SyntheseReglements } from "@/portails/Sof/api/depenses/traitement-reglements";
import TraitementReglements from "./TraitementReglements";
import ReglementsSrot from "./ReglementsSrot";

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

const ligne = (id: number, extra: Partial<LigneReglement>): LigneReglement => ({
  id,
  mois: 3,
  date: "2025-03-12",
  ordonnance: `2500${id}`,
  numero_reglement: "1",
  exercice: { code: "COURANT", libelle: "Courant" },
  titre: "3",
  nature: "613209",
  libelle_nature: "Services professionnels",
  mode: "101",
  categorie: "REG",
  beneficiaire: `Bénéficiaire ${id}`,
  montant: "1000.00",
  statut: { code: "RETENU", libelle: "Retenu" },
  code_srot: "Z",
  libelle_srot: "AUTRES BIENS ET SERVICES",
  motif: null,
  raison: null,
  regle_ordre: 370,
  decision: false,
  ...extra,
});

const synthese: SyntheseReglements = {
  exercice: 2025,
  mois: 3,
  libelle_mois: "mars",
  lot: { id: 9, fichier_nom: "REGL.xlsx", mode: "excel", date_debut: "2025-01-01", date_fin: "2025-11-30", nb_lignes: 81923, montant_total: "0", importe_le: "2025-12-01 09:00:00", origine: "Fichier REGL.xlsx", couvre_le_mois: true },
  source_manquante: false,
  execution: { mois_cloture: 0, cloture_le: null, cloture_par: null },
  mois_clos: false,
  calcul: {
    mois: 3,
    calcule_le: "2025-12-01T10:00:00+01:00",
    calcule_par: "Chef SOF",
    lot_id: 9,
    lot_date_fin: "2025-11-30",
    lignes: 6943,
    sans_date: 0,
    totaux: { RETENU: { nb: 3232, montant: "23263096839.00" }, HORS_SROT: { nb: 3710, montant: "31522519710.00" }, A_CLASSER: { nb: 1, montant: "4500000.00" }, DOUBLON: { nb: 0, montant: "0.00" } },
    ecarts_report: [{ code: "Z", avant: "0.00", apres: "4114604858.00", ecart: "4114604858.00" }],
  },
  a_recalculer: false,
  cartes: [
    { statut: "RETENU", libelle: "Retenu", nb: 3232, montant: "23263096839.00" },
    { statut: "HORS_SROT", libelle: "Hors SROT", nb: 3710, montant: "31522519710.00" },
    { statut: "A_CLASSER", libelle: "À classer", nb: 1, montant: "4500000.00" },
    { statut: "DOUBLON", libelle: "Doublon", nb: 0, montant: "0.00" },
  ],
  conservation: { total_lot: "54790116549.00", retenu: "23263096839.00", hors_srot: "31522519710.00", a_classer: "4500000.00", somme: "54790116549.00", ecart: "0.00", ok: true },
  alertes: [{ niveau: "BLOQUANT", code: "A_CLASSER", message: "1 règlement à classer : décidez d’une ligne SROT ou d’un motif hors SROT." }],
  cloture_possible: false,
  refus_cloture: ["Mars : 1 règlement à classer : décidez d’une ligne SROT ou d’un motif hors SROT."],
};

const aClasser = ligne(2, { nature: null, statut: { code: "A_CLASSER", libelle: "À classer" }, code_srot: null, libelle_srot: null, regle_ordre: null, raison: "Nature absente ou illisible dans le lot : aucune règle ne s’applique.", montant: "4500000.00" });
const page = (items: LigneReglement[]): PageLignesReglements => ({ items, total: items.length, montant: "0.00", page: 1, par_page: 25, pages: 1 });

const srot: EtatSrotReglements = {
  exercice: 2025,
  mois_calcules: [1, 2, 3],
  mois_cloture: 0,
  blocs: [
    { bloc: "ANT", titre: "Dépenses sur exercices antérieurs", lignes: [{ code: "D", libelle: "BIENS ET SERVICES", mois: douze("9499500000", "5902200000", "6959542880"), total: "22361242880.00" }], mois: douze("9499500000", "5902200000", "6959542880"), total: "22361242880.00" },
    { bloc: "COURANT", titre: "Dépenses sur exercice", lignes: [{ code: "Z", libelle: "AUTRES BIENS ET SERVICES", mois: douze("0", "10731900000", "4114604858"), total: "14846504858.00" }], mois: douze("0", "10731900000", "4114604858"), total: "14846504858.00" },
  ],
  total: { mois: douze("9499500000", "16634100000", "11074147738"), total: "37207747738.00" },
  hors_srot: [{ motif: "Agence comptable", explication: "Comptés par les correspondants, ligne AJ.", mois: douze("3813900000", "19204100000", "31522519710"), total: "54540519710.00" }],
};

const appels = (fin: string, methode?: string) =>
  etat.requete.mock.calls.filter(([url, options]) => String(url).split("?")[0].endsWith(fin) && (options as { method?: string } | undefined)?.method === methode);

beforeEach(() => {
  etat.chef = true;
  etat.differee.mockResolvedValue({ ...synthese.calcul });
  etat.requete.mockImplementation(async (url: string, options?: { method?: string; body?: string }) => {
    const chemin = url.split("?")[0];
    if (options?.method === "POST" && chemin.endsWith("/decision")) {
      const corps = JSON.parse(options.body ?? "{}");
      if (!corps.commentaire) throw new ErreurApi(400, "Refusé", { erreurs: { commentaire: "Le commentaire est obligatoire." } });
      return { ...aClasser, statut: { code: "RETENU", libelle: "Retenu" }, code_srot: corps.code_srot, decision: true };
    }
    if (options?.method) return {};
    if (chemin.endsWith("/traitement")) return synthese;
    if (chemin.endsWith("/lignes")) return page([ligne(1, {}), aClasser]);
    if (chemin.endsWith("/srot")) return srot;
    if (chemin.endsWith("/srot/detail")) return { ...page([ligne(1, {})]), mois: 3, libelle_mois: "mars", code: "Z", motif: null };
    if (chemin.endsWith("/reglements-ordonnances")) {
      return { regles: [], doublons: { colonnes: [] }, options: { exercices: [], titres: [], conditions_nature: [], lignes_srot: [{ code: "Z", libelle: "AUTRES BIENS ET SERVICES", ligne_rd: 55 }], motifs: ["Agence comptable"] } };
    }
    throw new Error(`URL inattendue ${url}`);
  });
});

afterEach(() => {
  cleanup();
  vi.clearAllMocks();
});

function afficherPage(page: React.ReactNode, adresse = "/") {
  const client = new QueryClient({ defaultOptions: { queries: { retry: false } } });
  return render(
    <QueryClientProvider client={client}>
      <MemoryRouter initialEntries={[adresse]}>{page}</MemoryRouter>
    </QueryClientProvider>,
  );
}

const toutes = (e: MenuNavItem[]): MenuNavItem[] => e.flatMap((x) => [x, ...toutes(x.children ?? [])]);

describe("menu", () => {
  it("Dépenses › Règlements sur ordonnances est un groupe de trois pages ; crédits délégués et avances restent", () => {
    const entrees = toutes(MENU_SOF.sections.flatMap((s) => s.items));
    expect(entrees.find((e) => e.id === "sof-dep-ordonnances")!.children!.map((e) => e.path)).toEqual([
      "/sof/depenses/reglements/traitement",
      "/sof/depenses/reglements/srot",
      "/sof/depenses/reglements/controles",
    ]);
    expect(entrees.find((e) => e.id === "sof-dep-cdel")?.path).toBe("/sof/depenses/credits-delegues");
    expect(entrees.find((e) => e.id === "sof-dep-avances")?.path).toBe("/sof/depenses/avances");
  });
});

describe("Traitement du mois", () => {
  it("montre le lot utilisé, une carte par statut, la conservation et les alertes", async () => {
    afficherPage(<TraitementReglements />);
    expect((await screen.findByTestId("lot")).textContent).toContain("Fichier REGL.xlsx · au 30/11/2025 · 81");
    expect(within(screen.getByTestId("carte-RETENU")).getByText("3 232 règlement(s)")).toBeTruthy();
    expect(within(screen.getByTestId("carte-A_CLASSER")).getByText("À classer")).toBeTruthy();
    expect(screen.getByTestId("conservation").textContent).toContain("Conservation :");
    expect(screen.getByText(/1 règlement à classer/)).toBeTruthy();
    expect((screen.getByRole("button", { name: "Clôturer" }) as HTMLButtonElement).disabled).toBe(true);
  });

  it("calcule le mois en traitement différé", async () => {
    afficherPage(<TraitementReglements />);
    fireEvent.click(await screen.findByRole("button", { name: "Relancer" }));
    await waitFor(() => expect(etat.differee).toHaveBeenCalledTimes(1));
    expect(etat.differee.mock.calls[0][0]).toBe("/api/v1/sof/depenses/reglements/traitement/calculer");
  });

  it("décide d'un règlement à classer, le commentaire étant obligatoire", async () => {
    afficherPage(<TraitementReglements />, "/?onglet=lignes");
    const lignes = await screen.findAllByRole("row");
    const aDecider = lignes.find((l) => within(l).queryByText("À classer"))!;
    expect(within(aDecider).getByText(/Nature absente/)).toBeTruthy();
    fireEvent.click(within(aDecider).getByRole("button", { name: "Décider" }));
    const choix = await screen.findByLabelText("Ligne SROT de la décision");
    await waitFor(() => expect(within(choix).getByRole("option", { name: /^Z · / })).toBeTruthy());
    fireEvent.change(choix, { target: { value: "Z" } });
    fireEvent.click(screen.getByRole("button", { name: "Enregistrer" }));
    expect(await screen.findByText("Le commentaire est obligatoire.")).toBeTruthy();

    fireEvent.change(screen.getByLabelText("Commentaire"), { target: { value: "Fournitures, nature absente" } });
    fireEvent.click(screen.getByRole("button", { name: "Enregistrer" }));
    await waitFor(() => expect(appels("/lignes/2/decision", "POST")).toHaveLength(2));
    expect(JSON.parse(String((appels("/lignes/2/decision", "POST")[1][1] as { body: string }).body))).toEqual({ code_srot: "Z", motif_hors: "", commentaire: "Fournitures, nature absente" });
  });

  it("sans le rôle chef SOF, ni calcul ni décision", async () => {
    etat.chef = false;
    afficherPage(<TraitementReglements />, "/?onglet=lignes");
    await screen.findAllByRole("row");
    expect(screen.queryByRole("button", { name: /Relancer|Calculer/ })).toBeNull();
    expect(screen.queryByRole("button", { name: "Décider" })).toBeNull();
  });

  it("source manquante : lien vers l'import", async () => {
    etat.requete.mockImplementation(async () => ({ ...synthese, source_manquante: true, calcul: null, alertes: [], lot: { ...synthese.lot!, date_fin: "2025-03-15", couvre_le_mois: false } }));
    afficherPage(<TraitementReglements />);
    expect((await screen.findByRole("link", { name: /Imports › Extractions DC/ })).getAttribute("href")).toBe("/sof/imports/extractions?onglet=dc-reglements&preset=dc-xrgv");
    expect(screen.getByText(/ne couvre pas ce mois/)).toBeTruthy();
  });
});

describe("Règlements et SROT", () => {
  it("présente les deux blocs, le hors SROT grisé, et le détail d'une cellule", async () => {
    afficherPage(<ReglementsSrot />);
    expect(await screen.findByText("Dépenses sur exercices antérieurs")).toBeTruthy();
    expect(screen.getByText("Dépenses sur exercice")).toBeTruthy();
    const hors = screen.getByTestId("hors-srot");
    expect(hors.className).toContain("italic");
    expect(within(hors).getByText("Hors SROT · Agence comptable")).toBeTruthy();

    fireEvent.click(screen.getByRole("button", { name: "Z · AUTRES BIENS ET SERVICES Mars" }));
    expect(await screen.findByText("Bénéficiaire 1")).toBeTruthy();
    const detail = etat.requete.mock.calls.find(([url]) => String(url).includes("/srot/detail"));
    expect(String(detail![0])).toContain("mois=3");
    expect(String(detail![0])).toContain("code=Z");
  });
});
