import { afterEach, beforeEach, describe, expect, it, vi } from "vitest";
import { cleanup, fireEvent, render, screen, waitFor, within } from "@testing-library/react";
import { QueryClient, QueryClientProvider } from "@tanstack/react-query";
import { MemoryRouter } from "react-router-dom";
import { MENU_SOF } from "@/portails/Sof/menu";
import type { MenuNavItem } from "@/shared/types/menu.interface";
import type {
  ControlesCreditsDelegues as Controles,
  EtatSrotCreditsDelegues,
  PageLignesCreditsDelegues,
  ReglementCreditDelegue,
  SyntheseCreditsDelegues,
} from "@/portails/Sof/api/depenses/traitement-credits-delegues";
import TraitementCreditsDelegues from "./TraitementCreditsDelegues";
import CreditsDeleguesSrot from "./CreditsDeleguesSrot";
import ControlesCreditsDelegues from "./ControlesCreditsDelegues";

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

const ligne = (id: number, extra: Partial<ReglementCreditDelegue> = {}): ReglementCreditDelegue => ({
  id,
  mois: 3,
  date: "2025-03-20",
  poste: "2900",
  numero_reglement: `5118551${id}`,
  numero_ad: "2529000019",
  ad_conforme: true,
  exercice: { code: "COURANT", libelle: "Courant" },
  source_exercice: "PREFIXE",
  reference: "0049  Nat:631301",
  nature: 631301,
  titre: { code: 4, libelle: "Transferts" },
  disponibilite: "B",
  beneficiaire: `Bénéficiaire ${id}`,
  montant: "157552153.00",
  statut: { code: "RETENU", libelle: "Retenu" },
  code_srot: "AI",
  libelle_srot: "Crédits délégués (exercice)",
  motif: null,
  decision: false,
  ...extra,
});

const aConfirmer = (id: number) =>
  ligne(id, {
    numero_ad: `33040009${id}`,
    ad_conforme: false,
    exercice: { code: "ARRIERE", libelle: "Arriéré" },
    source_exercice: "NON_CONFORME",
    statut: { code: "A_CONFIRMER", libelle: "À confirmer" },
    code_srot: "D1",
    montant: "40984193.00",
  });

const synthese: SyntheseCreditsDelegues = {
  exercice: 2025,
  mois: 3,
  libelle_mois: "mars",
  prefixe_ad: 25,
  lot: { id: 7, fichier_nom: "CDEL IG.xlsx", mode: "excel", date_debut: "2025-01-01", date_fin: "2025-11-28", nb_lignes: 17264, montant_total: "0", importe_le: "2025-12-01 09:00:00", origine: "Fichier CDEL IG.xlsx", couvre_le_mois: true },
  source_manquante: false,
  execution: { mois_cloture: 0, cloture_le: null, cloture_par: null },
  mois_clos: false,
  calcul: {
    mois: 3,
    calcule_le: "2025-12-01T10:00:00+01:00",
    calcule_par: "Chef SOF",
    lot_id: 7,
    lot_date_fin: "2025-11-28",
    prefixe_ad: 25,
    lignes: 1655,
    sans_date: 0,
    totaux: { RETENU: { nb: 1653, montant: "4299048647.00" }, HORS_SROT: { nb: 0, montant: "0.00" }, A_CONFIRMER: { nb: 2, montant: "81968386.00" } },
    ecarts_report: [{ code: "AI", avant: "0.00", apres: "3394236401.00", ecart: "3394236401.00" }],
  },
  a_recalculer: false,
  cartes: [
    { statut: "RETENU", libelle: "Retenu", nb: 1653, montant: "4299048647.00" },
    { statut: "HORS_SROT", libelle: "Hors SROT", nb: 0, montant: "0.00" },
    { statut: "A_CONFIRMER", libelle: "À confirmer", nb: 2, montant: "81968386.00" },
  ],
  conservation: { total_lot: "4381017033.00", retenu: "4299048647.00", hors_srot: "0.00", a_confirmer: "81968386.00", somme: "4381017033.00", ecart: "0.00", ok: true },
  par_titre: [
    { exercice: { code: "COURANT", libelle: "Courant" }, titre: 2, libelle_titre: "Personnel", nb: 100, montant: "613139323.00" },
    { exercice: { code: "ARRIERE", libelle: "Arriéré" }, titre: 5, libelle_titre: "Investissement", nb: 2, montant: "100500000.00" },
  ],
  alertes: [{ niveau: "BLOQUANT", code: "A_CONFIRMER", message: "2 lignes à confirmer (n° d’AD non conforme, arriéré proposé) : confirmez ou choisissez l’autre exercice." }],
  cloture_possible: false,
  refus_cloture: ["Mars : 2 lignes à confirmer."],
};

const page = (items: ReglementCreditDelegue[]): PageLignesCreditsDelegues => ({ items, total: items.length, montant: "0.00", page: 1, par_page: 25, pages: 1 });

const srot: EtatSrotCreditsDelegues = {
  exercice: 2025,
  mois_calcules: [1, 2, 3],
  mois_cloture: 0,
  lignes: [
    {
      code: "AI",
      libelle: "Crédits délégués (exercice)",
      exercice: { code: "COURANT", libelle: "Courant" },
      mois: douze("76000000", "719800000", "3394236401"),
      total: "4190036401.00",
      disponibilites: [
        { disponibilite: "N", libelle: "Numéraire", mois: douze("0", "20200000", "871600000"), total: "891800000.00" },
        { disponibilite: "B", libelle: "Bancaire", mois: douze("76000000", "699600000", "2522636401"), total: "3298236401.00" },
      ],
    },
    { code: "D1", libelle: "Crédits délégués (exercices antérieurs)", exercice: { code: "ARRIERE", libelle: "Arriéré" }, mois: douze("526000000", "768200000", "904812246"), total: "2199012246.00", disponibilites: [] },
  ],
  total: { mois: douze("602000000", "1488000000", "4299048647"), total: "6389048647.00" },
  a_confirmer: { mois: douze("0", "0", "81968386"), total: "81968386.00" },
  hors_srot: [{ motif: "Opération d’ordre", mois: douze(), total: "0.00" }],
};

const controles: Controles = {
  exercice: 2025,
  mois: 3,
  libelle_mois: "mars",
  prefixe_ad: 25,
  prefixes: [
    { prefixe: "25", exercice: "COURANT", libelle: "25", libelle_exercice: "Courant", nb: 16531, montant: "29428790718.00" },
    { prefixe: null, exercice: "ARRIERE", libelle: "n° non conforme (pas 10 chiffres)", libelle_exercice: "Arriéré", nb: 27, montant: "86283344.00" },
  ],
  rapprochement_dc: {
    depot: { fichier_nom: "CDEL.xlsx", depose_le: "2025-12-01T09:00:00+01:00", fin: "2025-11-30" },
    nb_ad_ig: 1893,
    total_ig: "29428790718.00",
    nb_ad_communs: 1893,
    nb_ad_ig_absents_dc: 0,
    total_ig_communs: "29428790718.00",
    total_dc_communs: "30689477476.00",
    ecart: "1260686758.00",
    nb_ecarts: 3,
    ecarts: [{ numero_ad: "2527000027", ig: "1000.00", dc: "253698663.00", ecart: "253697663.00" }],
    message: null,
  },
  par_titre: [
    { exercice: { code: "COURANT", libelle: "Courant" }, titre: 2, libelle_titre: "Personnel", nb: 1, montant: "5600328551.00" },
    { exercice: { code: "ARRIERE", libelle: "Arriéré" }, titre: 5, libelle_titre: "Investissement", nb: 1, montant: "501781153.00" },
  ],
  cles_en_double: [],
  natures_illisibles: { nb: 0, montant: "0.00" },
  decisions_sans_objet: [],
  fleche_etranger: { nb: 0, montant: "0.00" },
};

const appels = (fin: string, methode?: string) =>
  etat.requete.mock.calls.filter(([url, options]) => String(url).split("?")[0].endsWith(fin) && (options as { method?: string } | undefined)?.method === methode);

beforeEach(() => {
  etat.chef = true;
  etat.differee.mockResolvedValue({ ...synthese.calcul });
  etat.requete.mockImplementation(async (url: string, options?: { method?: string; body?: string }) => {
    const chemin = url.split("?")[0];
    if (options?.method === "POST" && chemin.endsWith("/decisions")) {
      const corps = JSON.parse(options.body ?? "{}");
      return { nombre: corps.ids.length, message: `${corps.ids.length} lignes classées en arriéré : la décision est gardée à la relance.` };
    }
    if (options?.method) return {};
    if (chemin.endsWith("/traitement")) return synthese;
    if (chemin.endsWith("/lignes")) return page([ligne(1), aConfirmer(2), aConfirmer(3)]);
    if (chemin.endsWith("/srot")) return srot;
    if (chemin.endsWith("/srot/detail")) return { ...page([ligne(1)]), mois: 3, libelle_mois: "mars", code: "AI", motif: null };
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
  it("Dépenses › Crédits délégués est un groupe de trois pages ; les avances gardent leur page", () => {
    const entrees = toutes(MENU_SOF.sections.flatMap((s) => s.items));
    expect(entrees.find((e) => e.id === "sof-dep-cdel")!.children!.map((e) => e.path)).toEqual([
      "/sof/depenses/credits-delegues/traitement",
      "/sof/depenses/credits-delegues/srot",
      "/sof/depenses/credits-delegues/controles",
    ]);
    expect(entrees.find((e) => e.id === "sof-dep-avances")?.path).toBe("/sof/depenses/avances");
  });
});

describe("Traitement du mois", () => {
  it("montre le lot IG, une carte par statut avec AI et D1, la conservation et les alertes", async () => {
    afficherPage(<TraitementCreditsDelegues />);
    expect((await screen.findByTestId("lot")).textContent).toContain("Fichier CDEL IG.xlsx · au 28/11/2025 · 17");
    expect(within(screen.getByTestId("carte-RETENU")).getByText(/1 653 règlement\(s\)/)).toBeTruthy();
    await waitFor(() => expect(within(screen.getByTestId("carte-RETENU")).getByText(/AI .* · D1 /)).toBeTruthy());
    expect(within(screen.getByTestId("carte-A_CONFIRMER")).getByText("À confirmer")).toBeTruthy();
    expect(screen.getByTestId("conservation").textContent).toContain("à confirmer");
    expect(screen.getByText(/2 lignes à confirmer/)).toBeTruthy();
    expect((screen.getByRole("button", { name: "Clôturer" }) as HTMLButtonElement).disabled).toBe(true);
  });

  it("calcule le mois en traitement différé", async () => {
    afficherPage(<TraitementCreditsDelegues />);
    fireEvent.click(await screen.findByRole("button", { name: "Relancer" }));
    await waitFor(() => expect(etat.differee).toHaveBeenCalledTimes(1));
    expect(etat.differee.mock.calls[0][0]).toBe("/api/v1/sof/depenses/credits-delegues/traitement/calculer");
  });

  it("confirme plusieurs lignes à la fois, le commentaire étant facultatif", async () => {
    afficherPage(<TraitementCreditsDelegues />, "/?onglet=lignes");
    await screen.findByText("Bénéficiaire 1");
    // Seules les lignes à confirmer ont une case à cocher.
    expect(screen.queryByRole("checkbox", { name: /5118551 ?1$/ })).toBeNull();
    fireEvent.click(screen.getByRole("checkbox", { name: "Choisir le règlement 51185512" }));
    fireEvent.click(screen.getByRole("checkbox", { name: "Choisir le règlement 51185513" }));
    fireEvent.click(within(screen.getByTestId("barre-selection")).getByRole("button", { name: "Confirmer la sélection" }));

    expect(await screen.findByText("2 règlements à confirmer")).toBeTruthy();
    expect((screen.getByRole("radio", { name: /Confirmer : arriéré \(D1\)/ }) as HTMLInputElement).checked).toBe(true);
    fireEvent.click(screen.getByRole("button", { name: "Enregistrer" }));
    await waitFor(() => expect(appels("/decisions", "POST")).toHaveLength(1));
    expect(JSON.parse(String((appels("/decisions", "POST")[0][1] as { body: string }).body))).toEqual({ ids: [2, 3], exercice: "ARRIERE", commentaire: "" });
  });

  it("« Changer » propose l'autre exercice", async () => {
    afficherPage(<TraitementCreditsDelegues />, "/?onglet=lignes");
    await screen.findByText("Bénéficiaire 2");
    const rangee = screen.getAllByRole("row").find((r) => within(r).queryByText("Bénéficiaire 2"))!;
    fireEvent.click(within(rangee).getByRole("button", { name: "Changer" }));
    expect((await screen.findByRole("radio", { name: /Changer : courant \(AI\)/ }) as HTMLInputElement).checked).toBe(true);
    fireEvent.change(screen.getByLabelText("Commentaire"), { target: { value: "AD de l’exercice, zéro perdu" } });
    fireEvent.click(screen.getByRole("button", { name: "Enregistrer" }));
    await waitFor(() => expect(appels("/decisions", "POST")).toHaveLength(1));
    expect(JSON.parse(String((appels("/decisions", "POST")[0][1] as { body: string }).body))).toEqual({ ids: [2], exercice: "COURANT", commentaire: "AD de l’exercice, zéro perdu" });
  });

  it("onglet Par titre : le mois par exercice et par titre", async () => {
    afficherPage(<TraitementCreditsDelegues />, "/?onglet=titres");
    expect(await screen.findByText("2 · Personnel")).toBeTruthy();
    expect(screen.getByText("5 · Investissement")).toBeTruthy();
    expect(screen.getByTestId("total-titres").textContent).toMatch(/713/);
  });

  it("sans le rôle chef SOF, ni calcul ni décision", async () => {
    etat.chef = false;
    afficherPage(<TraitementCreditsDelegues />, "/?onglet=lignes");
    await screen.findByText("Bénéficiaire 1");
    expect(screen.queryByRole("button", { name: /Relancer|Calculer/ })).toBeNull();
    expect(screen.queryByRole("button", { name: "Confirmer" })).toBeNull();
    expect(screen.queryByRole("checkbox")).toBeNull();
  });

  it("source manquante : lien vers l'import IG", async () => {
    etat.requete.mockImplementation(async () => ({ ...synthese, source_manquante: true, calcul: null, alertes: [], lot: { ...synthese.lot!, date_fin: "2025-03-15", couvre_le_mois: false } }));
    afficherPage(<TraitementCreditsDelegues />);
    expect((await screen.findByRole("link", { name: /Imports › Extractions IG/ })).getAttribute("href")).toBe("/sof/imports/extractions?onglet=ig-operations&preset=ig-cdel-4742");
    expect(screen.getByText(/ne couvre pas ce mois/)).toBeTruthy();
  });
});

describe("Crédits délégués et SROT", () => {
  it("présente AI et D1 avec le détail par disponibilité, le hors SROT grisé, et le détail d'une cellule", async () => {
    afficherPage(<CreditsDeleguesSrot />);
    expect(await screen.findByTestId("ligne-AI")).toBeTruthy();
    expect(screen.getByTestId("ligne-D1")).toBeTruthy();
    expect(screen.getByText("dont numéraire")).toBeTruthy();
    expect(screen.getByText("dont bancaire")).toBeTruthy();
    expect(screen.getByTestId("a-confirmer")).toBeTruthy();
    expect(screen.getByTestId("hors-srot").className).toContain("italic");

    fireEvent.click(screen.getByRole("button", { name: "AI · Bancaire Mars" }));
    expect(await screen.findByText("Bénéficiaire 1")).toBeTruthy();
    const detail = etat.requete.mock.calls.find(([url]) => String(url).includes("/srot/detail"));
    expect(String(detail![0])).toContain("mois=3");
    expect(String(detail![0])).toContain("code=AI");
    expect(String(detail![0])).toContain("disponibilite=B");
  });
});

describe("Contrôles", () => {
  it("préfixes, rapprochement avec la situation DC et montants par titre", async () => {
    afficherPage(<ControlesCreditsDelegues />);
    expect(await screen.findAllByTestId("prefixe")).toHaveLength(2);
    expect(screen.getByText(/À confirmer \(arriéré proposé\)/)).toBeTruthy();
    expect(screen.getByTestId("ecart-dc").textContent).toMatch(/1\s?260/);
    expect(screen.getByText("2527000027")).toBeTruthy();
    expect(within(screen.getByTestId("par-titre")).getByText(/T5 Investissement/)).toBeTruthy();
  });

  it("sans situation DC déposée : message et lien vers l'import DC", async () => {
    etat.requete.mockImplementation(async () => ({ ...controles, rapprochement_dc: { depot: null, nb_ad_ig: 10, message: "Aucune situation des crédits délégués déposée." } }));
    afficherPage(<ControlesCreditsDelegues />);
    expect(await screen.findByText(/Aucune situation des crédits délégués déposée/)).toBeTruthy();
    expect(screen.getByRole("link", { name: /Imports › Extractions DC/ }).getAttribute("href")).toBe("/sof/imports/extractions?onglet=dc-ordonnances&preset=dc-cdel");
  });
});
