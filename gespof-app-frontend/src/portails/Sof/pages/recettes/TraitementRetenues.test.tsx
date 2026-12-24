import { afterEach, beforeEach, describe, expect, it, vi } from "vitest";
import { cleanup, fireEvent, render, screen, waitFor, within } from "@testing-library/react";
import { QueryClient, QueryClientProvider } from "@tanstack/react-query";
import { MemoryRouter, Route, Routes } from "react-router-dom";
import { ErreurApi } from "@/shared/lib/api";
import { MENU_SOF } from "@/portails/Sof/menu";
import { feuilleRetenuesSrot } from "@/portails/Sof/lib/export-retenues";
import type { MenuNavItem } from "@/shared/types/menu.interface";
import type {
  Ajustements,
  ControlesRetenues as Controles,
  EtatSrotRetenues,
  ExecutionRetenues,
  MouvementRetenue,
  PageMouvements,
  SyntheseRetenues,
} from "@/portails/Sof/api/recettes/traitement-retenues";
import ControlesRetenues from "./ControlesRetenues";
import RetenuesSrot from "./RetenuesSrot";
import TraitementRetenues from "./TraitementRetenues";

const etat = vi.hoisted(() => ({
  chef: true,
  requete: vi.fn(),
  contexte: { periodeId: 2 as number | null, periode: "2025-02", debut: "2025-02-01", fin: "2025-02-28" },
}));

vi.mock("@/shared/lib/api", async (original) => {
  const vrai = await original<typeof import("@/shared/lib/api")>();
  return { ...vrai, requeteApi: (...args: unknown[]) => etat.requete(...args) };
});
vi.mock("@/shared/hooks/use-auth", () => ({ useAuth: () => ({ hasAnyRole: () => etat.chef }) }));
vi.mock("@/portails/Sof/hooks/useContexteRequetesSof", () => ({ useContexteRequetesSof: () => etat.contexte }));

const douze = (...debut: string[]) => Array.from({ length: 12 }, (_, i) => debut[i] ?? "0.00");
const PENSIONS = { code: "410", libelle: "PENSIONS" };
const MALADIE = { code: "420", libelle: "RETENUS ASSURANCE MALADIE" };

const execution: ExecutionRetenues = {
  id: 1,
  annee: 2025,
  source: "FICHE",
  source_libelle: "Fiche de compte importée",
  lu_jusquau: "2025-02-28",
  periode_lue: true,
  mois_cloture: 0,
  extrait_le: "2025-03-01T10:00:00+01:00",
  extrait_par: "Chef SOF",
  reprise_le: "2025-03-01T10:00:00+01:00",
  cloture_le: null,
  cloture_par: null,
};

const montants = (credits: string, debits = "0.00", ajustement = "0.00") => ({
  credits,
  debits,
  retenu: credits,
  ajustement,
  montant: (Number(credits) + Number(ajustement)).toFixed(2),
});

const synthese: SyntheseRetenues = {
  periode: { debut: "2025-01-01", fin: "2025-02-28" },
  execution,
  source: { code: "FICHE", libelle: "Fiche de compte importée", disponible: true },
  montant_retenu: { code: "CREDITS", libelle: "Crédits du mois" },
  comptes: [
    { compte: "4311-1", libelle_ligne: "Régime général", ligne_srot: PENSIONS, actif: true, mois: montants("2983402924.00"), cumul: montants("5526497790.87") },
    { compte: "4663-317", libelle_ligne: "Assurance maladie (CNAMGS)", ligne_srot: MALADIE, actif: true, mois: montants("983189384.00", "900000000.00"), cumul: montants("2057880750.49") },
  ],
  lignes: [
    { ...PENSIONS, mois: "2983402924.00", cumul: "5526497790.87" },
    { ...MALADIE, mois: "983189384.00", cumul: "2057880750.49" },
  ],
  statuts: [
    { statut: "RETENU", libelle: "Retenu", nombre: 3, montant: "3966592308.00" },
    { statut: "NON_COMPTE", libelle: "Non compté (débit)", nombre: 1, montant: "900000000.00" },
    { statut: "ECARTE", libelle: "Écarté · motif saisi", nombre: 0, montant: "0.00" },
    { statut: "HORS_REFERENTIEL", libelle: "Hors référentiel · non compté", nombre: 1, montant: "7.00" },
  ],
  conservation: { lu: "4866592315.00", somme: "4866592315.00", ecart: "0.00", equilibre: true },
  a_recalculer: false,
  alertes: [{ genre: "hors_referentiel", titre: "1 compte(s) lus hors du référentiel : 4311-9", detail: "Détail.", nombre: 1, montant: "7.00", bloquante: false }],
  message: null,
};

const mouvement = (id: number, plus: Partial<MouvementRetenue> = {}): MouvementRetenue => ({
  id,
  compte: "4311-1",
  libelle_ligne: "Régime général",
  d_cpta: "2025-02-05",
  mois: 2,
  piece: `P${id}`,
  libelle: "Retenues solde",
  debit: null,
  credit: "2983402924.00",
  montant_retenu: "2983402924.00",
  statut: { code: "RETENU", libelle: "Retenu" },
  explication: null,
  motif_ecart: null,
  decide_par: null,
  origine: "fiche.xlsx (déposé le 2025-03-01)",
  cloture: false,
  ...plus,
});

const pageMouvements: PageMouvements = {
  execution,
  lignes: [mouvement(1)],
  total: 1,
  montant: "2983402924.00",
  page: 1,
  par_page: 25,
  pages: 1,
  options: { statuts: [{ valeur: "RETENU", libelle: "Retenu" }], comptes: [{ valeur: "4311-1", libelle: "4311-1 · Régime général" }] },
};

const ajustements: Ajustements = {
  execution,
  lignes: [
    {
      id: 7,
      compte: "4311-1",
      libelle_ligne: "Régime général",
      mois: 1,
      montant: "2543094866.87",
      motif: "Repris de la saisie Dépenses manuelles",
      origine: { code: "REPRISE", libelle: "Reprise" },
      auteur: "Chef SOF",
      modifie_le: "2025-03-01T10:00:00+01:00",
      cloture: false,
    },
  ],
  comptes: [
    { valeur: "4311-1", libelle: "4311-1 · Régime général" },
    { valeur: "4663-317", libelle: "4663-317 · Assurance maladie (CNAMGS)" },
  ],
};

const srot: EtatSrotRetenues = {
  annee: 2025,
  mois: 2,
  execution,
  lignes: [
    {
      ...PENSIONS,
      comptes: [
        { compte: "4311-1", libelle_ligne: "Régime général", mois: douze("2543094866.87", "2983402924.00"), ajustements: douze("2543094866.87"), total: "5526497790.87" },
        { compte: "4311-2", libelle_ligne: "Régime particulier", mois: douze("0.00", "41783000.00"), ajustements: douze(), total: "41783000.00" },
        { compte: "7251-3", libelle_ligne: "Régime contractuel", mois: douze("0.00", "50324955.00"), ajustements: douze(), total: "50324955.00" },
      ],
      mois: douze("2543094866.87", "3075510879.00"),
      total: "5618605745.87",
    },
    {
      ...MALADIE,
      comptes: [{ compte: "4663-317", libelle_ligne: "Assurance maladie (CNAMGS)", mois: douze("1074691366.49", "983189384.00"), ajustements: douze("1074691366.49"), total: "2057880750.49" }],
      mois: douze("1074691366.49", "983189384.00"),
      total: "2057880750.49",
    },
  ],
  total: { mois: douze("3617786233.36", "4058700263.00"), total: "7676486496.36" },
};

const controles: Controles = {
  annee: 2025,
  mois: 2,
  execution,
  reversements: [
    {
      compte: "4663-317",
      libelle_ligne: "Assurance maladie (CNAMGS)",
      ligne_srot: MALADIE,
      correspondants: { depenses: { code: "AL", libelle: "ASSURANCE MALADIE" }, recettes: { code: "AAA", libelle: "Correspondants" } },
      mois: [
        { mois: 1, retenues: "0.00", reversements: "0.00", reste: "0.00" },
        { mois: 2, retenues: "983189384.00", reversements: "900000000.00", reste: "83189384.00" },
      ],
    },
  ],
  sans_mouvement: [{ compte: "4311-2", mois: 2 }],
  hors_referentiel: [{ compte: "4311-9", nombre: 1, montant: "7.00", explication: "Compte absent du référentiel." }],
  fiche_oracle: { disponible: false, message: "Contrôle fiche de compte ↔ Oracle : disponible quand la source Oracle sera branchée." },
};

let reponseSynthese = synthese;

beforeEach(() => {
  etat.chef = true;
  reponseSynthese = synthese;
  etat.requete.mockImplementation(async (url: string, options?: { method?: string; body?: string }) => {
    if (options?.method === "POST" && url.endsWith("/ajustements")) {
      const corps = JSON.parse(options.body ?? "{}");
      if (Number(corps.montant) > 1e12) throw new ErreurApi(400, "Refusé", { erreurs: { montant: "Montant trop grand." } });
      return { id: 9, message: "Ajustement enregistré." };
    }
    if (options?.method === "POST" && url.endsWith("/extraire")) return { ...synthese, extraction: { source: "FICHE", mouvements: 5, ignorees: 0, hors_referentiel: 1, reprise: null, ecarts_srot: [] } };
    if (options?.method) return { id: 7, nombre: 1, message: "Fait." };
    if (url.includes("/mouvements")) return pageMouvements;
    if (url.includes("/ajustements")) return ajustements;
    if (url.includes("/etat-srot")) return srot;
    if (url.includes("/controles")) return controles;
    if (url.includes("/referentiel/periodes")) return { periodes: [{ id: 2, exercice_annee: 2025, mois: 2, statut: "ouverte" }] };
    return reponseSynthese;
  });
});

afterEach(() => {
  cleanup();
  etat.requete.mockReset();
});

function rendre(adresse: string) {
  const client = new QueryClient({ defaultOptions: { queries: { retry: false } } });
  render(
    <QueryClientProvider client={client}>
      <MemoryRouter initialEntries={[adresse]}>
        <Routes>
          <Route path="/traitement" element={<TraitementRetenues />} />
          <Route path="/srot" element={<RetenuesSrot />} />
          <Route path="/controles" element={<ControlesRetenues />} />
        </Routes>
      </MemoryRouter>
    </QueryClientProvider>,
  );
}

const appels = (fragment: string, methode?: string) =>
  etat.requete.mock.calls.filter(([url, options]) => String(url).includes(fragment) && (methode === undefined || (options as { method?: string } | undefined)?.method === methode));
const corps = (fragment: string, methode: string) => JSON.parse(String((appels(fragment, methode).at(-1)![1] as { body: string }).body));
const bouton = (name: string | RegExp) => screen.getByRole("button", { name }) as HTMLButtonElement;

describe("menu", () => {
  it("Recettes › Retenues pension et CNAMGS est un groupe de trois pages, et quitte les dépenses manuelles", () => {
    const toutes = (e: MenuNavItem[]): MenuNavItem[] => e.flatMap((x) => [x, ...toutes(x.children ?? [])]);
    const entrees = toutes(MENU_SOF.sections.flatMap((s) => s.items));
    expect(entrees.find((e) => e.id === "sof-rec-retenues")!.children!.map((e) => e.path)).toEqual([
      "/sof/recettes/retenues/traitement",
      "/sof/recettes/retenues/srot",
      "/sof/recettes/retenues/controles",
    ]);
    expect(entrees.some((e) => e.path === "/sof/depenses/manuelles/retenues")).toBe(false);
  });
});

describe("Traitement du mois (retenues)", () => {
  it("affiche la synthèse par compte, la conservation et la source", async () => {
    rendre("/traitement");
    expect(await screen.findByText("Total lu, équilibré")).toBeTruthy();
    expect(screen.getByText("Source : Fiche de compte importée")).toBeTruthy();
    expect(screen.getByRole("link", { name: /Imports › Fiches de comptes/ }).getAttribute("href")).toBe("/sof/imports/services/fiches-comptes");
    const ligne = screen.getByRole("button", { name: /4663-317 · Assurance maladie/ }).closest("tr")!;
    expect(ligne.textContent).toMatch(/983\s?189\s?384/);
    expect(appels("/extraire", "POST")).toHaveLength(0);
  });

  it("lit la source seule quand la période n’est pas lue, pour le chef SOF", async () => {
    reponseSynthese = { ...synthese, execution: null, message: "La source n’a pas encore été lue." };
    rendre("/traitement");
    await waitFor(() => expect(appels("/extraire", "POST")).toHaveLength(1));
  });

  it("un compte de la synthèse ouvre ses mouvements, qui ne s’écartent qu’avec un motif", async () => {
    rendre("/traitement");
    fireEvent.click(await screen.findByRole("button", { name: /4311-1 · Régime général/ }));
    await waitFor(() => expect(String(appels("/mouvements").at(-1)![0])).toContain("compte=4311-1"));
    fireEvent.click(await screen.findByRole("button", { name: /Détail du mouvement P1/ }));
    fireEvent.click(await screen.findByRole("button", { name: "Écarter avec motif" }));
    expect(bouton("Écarter").disabled).toBe(true);
    fireEvent.change(screen.getByLabelText("Motif"), { target: { value: "Doublon de la fiche de janvier" } });
    fireEvent.click(bouton("Écarter"));
    await waitFor(() => expect(corps("/decisions", "POST")).toEqual({ action: "ecarter", ids: [1], motif: "Doublon de la fiche de janvier" }));
  });

  it("un ajustement ne s’enregistre pas sans motif, et le refus du serveur reste affiché", async () => {
    rendre("/traitement?onglet=ajustements");
    expect(await screen.findByText("Repris de la saisie Dépenses manuelles")).toBeTruthy();
    expect(screen.getByRole("button", { name: "Lever la reprise" })).toBeTruthy();
    fireEvent.click(screen.getByRole("button", { name: "Ajouter un ajustement" }));
    const dialogue = await screen.findByRole("dialog", { name: "Nouvel ajustement" });
    fireEvent.change(within(dialogue).getByLabelText("Compte"), { target: { value: "4663-317" } });
    fireEvent.change(within(dialogue).getByLabelText("Montant"), { target: { value: "10" } });
    const enregistrer = within(dialogue).getByRole("button", { name: "Enregistrer" }) as HTMLButtonElement;
    expect(enregistrer.disabled).toBe(true);

    fireEvent.change(within(dialogue).getByLabelText("Montant"), { target: { value: "9999999999999" } });
    fireEvent.change(within(dialogue).getByLabelText("Motif"), { target: { value: "Fiche de février non reçue" } });
    fireEvent.click(enregistrer);
    expect(await within(dialogue).findByText("Montant trop grand.")).toBeTruthy();

    fireEvent.change(within(dialogue).getByLabelText("Montant"), { target: { value: "10" } });
    fireEvent.click(enregistrer);
    await waitFor(() => expect(screen.queryByRole("dialog")).toBeNull());
    expect(corps("/ajustements", "POST")).toEqual({ compte: "4663-317", mois: 2, montant: "10", motif: "Fiche de février non reçue" });
  });

  it("masque les actions sans le rôle chef SOF", async () => {
    etat.chef = false;
    rendre("/traitement?onglet=ajustements");
    expect(await screen.findByText("Repris de la saisie Dépenses manuelles")).toBeTruthy();
    expect(screen.queryByRole("button", { name: /Relancer|Lire la source|Clôturer|Réglages|Ajouter|Modifier|Lever/ })).toBeNull();
  });
});

describe("Retenues et SROT", () => {
  it("présente 410 avec ses trois régimes, puis 420, et le total", async () => {
    rendre("/srot");
    expect(await screen.findByText("Total des retenues")).toBeTruthy();
    const lignes = screen.getAllByRole("row").slice(1).map((r) => r.querySelector("td")!.textContent);
    expect(lignes).toEqual([
      "410PENSIONS",
      "Régime général (4311-1)",
      "Régime particulier (4311-2)",
      "Régime contractuel (7251-3)",
      "420RETENUS ASSURANCE MALADIE",
      "Assurance maladie (CNAMGS) (4663-317)",
      "Total des retenues",
    ]);
    expect(screen.getByRole("button", { name: "4311-1 Janvier" }).className).toContain("text-[#3730a3]");
  });

  it("une cellule ouvre ses mouvements et son ajustement", async () => {
    rendre("/srot");
    fireEvent.click(await screen.findByRole("button", { name: "4311-1 Janvier" }));
    const dialogue = await screen.findByRole("dialog", { name: "Régime général (4311-1)" });
    await waitFor(() => expect(String(appels("/mouvements").at(-1)![0])).toMatch(/compte=4311-1&mois=1/));
    expect(await within(dialogue).findByText("Repris de la saisie Dépenses manuelles")).toBeTruthy();
  });

  it("exporte au format des lignes 76 à 80", () => {
    const feuille = feuilleRetenuesSrot(srot);
    expect(feuille.map((l) => l[0])).toEqual(["Libellé", "PENSIONS", "Régime général (4311-1)", "Régime particulier (4311-2)", "Régime contractuel (7251-3)", "RETENUS ASSURANCE MALADIE", "Assurance maladie (CNAMGS) (4663-317)", "TOTAL"]);
    expect(feuille[1]!.slice(1, 4)).toEqual(["410", 2543094866.87, 3075510879]);
  });
});

describe("Contrôles", () => {
  it("suit les reversements et signale le compte aussi suivi par les correspondants", async () => {
    rendre("/controles");
    expect(await screen.findByText("Assurance maladie (CNAMGS) (4663-317)")).toBeTruthy();
    expect(screen.getByText(/aussi dans le référentiel des correspondants/).textContent).toMatch(/AL · ASSURANCE MALADIE.*AAA · Correspondants/);
    expect(screen.getByText("Février").closest("tr")!.textContent).toMatch(/83\s?189\s?384/);
    expect(screen.getByText(/aucun mouvement en février/)).toBeTruthy();
    expect(screen.getByText(/disponible quand la source Oracle sera branchée/)).toBeTruthy();
  });
});
