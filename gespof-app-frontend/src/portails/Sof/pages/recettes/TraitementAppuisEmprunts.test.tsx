import { afterEach, beforeEach, describe, expect, it, vi } from "vitest";
import { cleanup, fireEvent, render, screen, waitFor, within } from "@testing-library/react";
import { QueryClient, QueryClientProvider } from "@tanstack/react-query";
import { MemoryRouter, Route, Routes } from "react-router-dom";
import { ErreurApi } from "@/shared/lib/api";
import { MENU_SOF } from "@/portails/Sof/menu";
import { feuilleAppuisSrot } from "@/portails/Sof/lib/export-appuis";
import type { MenuNavItem } from "@/shared/types/menu.interface";
import type { ControlesAppuis, EtatSrotAppuis, PageOperationsAppuis, SourceDuMois, SyntheseAppuis } from "@/portails/Sof/api/recettes/traitement-appuis";
import AppuisEmpruntsSrot from "./AppuisEmpruntsSrot";
import ControlesAppuisEmprunts from "./ControlesAppuisEmprunts";
import TraitementAppuisEmprunts from "./TraitementAppuisEmprunts";

const etat = vi.hoisted(() => ({
  chef: true,
  requete: vi.fn(),
  contexte: { periodeId: 3 as number | null, periode: "2025-10", debut: "2025-10-01", fin: "2025-10-31" },
}));

vi.mock("@/shared/lib/api", async (original) => {
  const vrai = await original<typeof import("@/shared/lib/api")>();
  return { ...vrai, requeteApi: (...args: unknown[]) => etat.requete(...args) };
});
vi.mock("@/shared/hooks/use-auth", () => ({ useAuth: () => ({ hasAnyRole: () => etat.chef }) }));
vi.mock("@/portails/Sof/hooks/useContexteRequetesSof", () => ({ useContexteRequetesSof: () => etat.contexte }));

const douze = (...debut: string[]) => Array.from({ length: 12 }, (_, i) => debut[i] ?? "0.00");
const CALCULEE = { code: "CALCULEE", libelle: "Calculée (dépenses manuelles)" };
const SAISIE = { code: "SAISIE", libelle: "Saisie d’opérations" };

const source = (id: number, ligne: { ligne_rd: number; code: string } | null, libelle: string, statut: SourceDuMois["statut"], montant = "0.00", extra: Partial<SourceDuMois["ligne"]> = {}): SourceDuMois => ({
  ligne: { id, libelle_agent: libelle, ligne_srot: ligne, alimentation: SAISIE, code_m: null, detail_bailleur: false, service: "Dette publique", import: null, ...extra },
  mois: 10,
  statut,
  libelle_statut: { RECU: "Reçu", NEANT: "Néant confirmé", MANQUANT: "Manquant" }[statut],
  origine: statut === "RECU" ? { genre: "OPERATIONS", libelle: "1 opération", date: "2025-10-31" } : null,
  montant,
  confirmation: statut === "NEANT" ? { id: 5, par: "Chef SOF", le: "2025-11-07 10:00:00" } : null,
});

const synthese: SyntheseAppuis = {
  exercice: 2025,
  mois: 10,
  libelle_mois: "octobre",
  execution: { calcule_le: "2025-11-07T10:00:00+01:00", calcule_par: "Chef SOF", reprise_le: "2025-11-07T10:00:00+01:00", mois_cloture: 0, cloture_le: null, cloture_par: null },
  mois_clos: false,
  a_calculer: false,
  sources: [
    source(1, { ligne_rd: 83, code: "AUU" }, "OTA · émissions", "RECU", "81418375068.00", {
      alimentation: CALCULEE,
      code_m: { code: "AAE4", ligne: 64, libelle: "EMISSION O.T.A" },
      service: "SMC",
      import: {
        code: "titres-smc",
        libelle: "Émissions BTA / OTA (SMC)",
        page: "/sof/imports/services/titres",
        grille: { libelle: "Dépenses › BTA / OTA", page: "/sof/depenses/manuelles/titres" },
      },
    }),
    source(4, { ligne_rd: 86, code: "AX" }, "DTS · tirages", "NEANT"),
    source(5, { ligne_rd: 87, code: "AY" }, "Emprunts intérieurs", "RECU", "40000000000.00"),
    source(7, { ligne_rd: 89, code: "AY3" }, "Appuis budgétaires", "MANQUANT", "0.00", { detail_bailleur: true, service: "Prévision" }),
  ],
  compteurs: { RECU: 2, NEANT: 1, MANQUANT: 1 },
  lignes_srot: [
    { ligne_rd: 83, code: "AUU", libelle_agent: "OTA · émissions", alimentation: CALCULEE, montant: "81418375068.00" },
    { ligne_rd: 87, code: "AY", libelle_agent: "Emprunts intérieurs", alimentation: SAISIE, montant: "40000000000.00" },
  ],
  total: "121418375068.00",
  conservation: { ok: true, mois: { mois: 10, attendu: "121418375068.00", reporte: "121418375068.00", ecart: "0.00" } },
  alertes: [{ genre: "MANQUANT", titre: "1 source manquante", detail: "Appuis budgétaires : importer l’état, saisir les opérations, ou confirmer « néant ».", bloquante: true }],
  cloture: { possible: false, motifs: ["octobre : Appuis budgétaires « Manquant »"] },
};

const operations: PageOperationsAppuis = {
  items: [
    {
      id: 3,
      date: "2025-10-31",
      mois: 10,
      ligne: { id: 5, libelle_agent: "Emprunts intérieurs", ligne_srot: { ligne_rd: 87, code: "AY" } },
      bailleur: null,
      reference: "Repris de la saisie Dépenses manuelles",
      montant: "40000000000.00",
      commentaire: null,
      origine: { code: "REPRISE", libelle: "Reprise" },
      auteur: null,
      modifiable: true,
    },
  ],
  total: 1,
  montant: "40000000000.00",
  page: 1,
  par_page: 25,
  pages: 1,
  mois: 10,
};

const srot: EtatSrotAppuis = {
  exercice: 2025,
  jusquau: 10,
  mois_cloture: 0,
  unite: "FCFA",
  lignes: [
    {
      id: 2,
      libelle_agent: "BTA · émissions",
      ligne_srot: { ligne_rd: 84, code: "AV" },
      alimentation: CALCULEE,
      code_m: { code: "AAE1", ligne: 38, libelle: "Tirages" },
      remboursement: { code: "AAB", ligne: 37, libelle: "Remboursements", mois: douze("55890000000.00"), total: "55890000000.00" },
      bailleurs: [],
      mois: douze("21356000000.00"),
      total: "21356000000.00",
    },
    {
      id: 7,
      libelle_agent: "Appuis budgétaires",
      ligne_srot: { ligne_rd: 89, code: "AY3" },
      alimentation: SAISIE,
      code_m: { code: "AAE8", ligne: 69, libelle: "Appuis budgétaires" },
      remboursement: null,
      bailleurs: [
        { code: "BAD", libelle: "Banque africaine de développement", mois: douze("5.00"), total: "5.00" },
        { code: "FMI", libelle: "Fonds monétaire international", mois: douze("3.00"), total: "3.00" },
      ],
      mois: douze("8.00"),
      total: "8.00",
    },
    { id: 8, libelle_agent: "Avance BEAC (information)", ligne_srot: null, alimentation: SAISIE, code_m: null, remboursement: null, bailleurs: [], mois: douze(), total: "0.00" },
  ],
  total: { mois: douze("21356000008.00"), total: "21356000008.00", lignes_srot: [84, 89] },
  srot: {},
};

const controles: ControlesAppuis = {
  exercice: 2025,
  jusquau: 10,
  unite: "FCFA",
  flux_nets: [
    {
      id: 2,
      libelle_agent: "BTA · émissions",
      ligne_srot: { ligne_rd: 84, code: "AV" },
      code_m: { code: "AAE1", ligne: 38, libelle: "Tirages" },
      code_m_remboursement: { code: "AAB", ligne: 37, libelle: "Remboursements" },
      emissions: { mois: douze("21356000000.00"), total: "21356000000.00" },
      remboursements: { mois: douze("55890000000.00"), total: "55890000000.00" },
      net: { mois: douze("-34534000000.00"), total: "-34534000000.00" },
    },
  ],
  mois_sans_source: [{ id: 7, libelle_agent: "Appuis budgétaires", ligne_srot: { ligne_rd: 89, code: "AY3" }, service: "Prévision", mois: [10] }],
  oracle: { disponible: false, message: "Contrôle état du service ↔ Oracle : à brancher." },
};

let reponseSynthese = synthese;

beforeEach(() => {
  etat.chef = true;
  reponseSynthese = synthese;
  etat.requete.mockImplementation(async (url: string, options?: { method?: string; body?: string }) => {
    if (options?.method === "POST" && url.endsWith("/operations")) {
      const corps = JSON.parse(options.body ?? "{}");
      if (corps.ligne === 7 && !corps.bailleur) throw new ErreurApi(400, "Refusé", { erreurs: { bailleur: "Le bailleur est obligatoire pour « Appuis budgétaires »." } });
      return { id: 9, message: "Opération enregistrée pour octobre." };
    }
    if (options?.method === "POST" && url.endsWith("/calculer")) return { ...synthese, calcul: { lignes_flechees: 3, reprise: null, mois_sans_periode: [], ecarts_srot: [] } };
    if (options?.method) return { id: 5, message: "Fait." };
    if (url.includes("/referentiel/appuis-emprunts/bailleurs")) return { items: [{ id: 1, code: "BAD", libelle: "Banque africaine de développement", ligne_imputations: null, ordre: 1, actif: true }], total: 1, page: 1, par_page: 100, pages: 1 };
    if (url.includes("/operations")) return operations;
    if (url.includes("/etat-srot")) return srot;
    if (url.includes("/controles")) return controles;
    if (url.includes("/referentiel/periodes")) return { periodes: [{ id: 3, exercice_annee: 2025, mois: 10, statut: "ouverte" }] };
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
          <Route path="/traitement" element={<TraitementAppuisEmprunts />} />
          <Route path="/srot" element={<AppuisEmpruntsSrot />} />
          <Route path="/controles" element={<ControlesAppuisEmprunts />} />
        </Routes>
      </MemoryRouter>
    </QueryClientProvider>,
  );
}

const appels = (fragment: string, methode?: string) =>
  etat.requete.mock.calls.filter(([url, options]) => String(url).includes(fragment) && (methode === undefined || (options as { method?: string } | undefined)?.method === methode));
const bouton = (name: string | RegExp) => screen.getByRole("button", { name }) as HTMLButtonElement;
/** Ouvre le menu « ⋯ » d'une ligne de la liste des sources. */
const ouvrirMenu = (ligne: string) => fireEvent.keyDown(screen.getByRole("button", { name: `Autres actions · ${ligne}` }), { key: "Enter" });

// jsdom n'a pas ces fonctions, utilisées par le menu déroulant.
vi.stubGlobal("ResizeObserver", class { observe() {} unobserve() {} disconnect() {} });
Element.prototype.scrollIntoView = () => undefined;

describe("menu", () => {
  it("Recettes › Appuis, avances et emprunts est un groupe de trois pages", () => {
    const toutes = (e: MenuNavItem[]): MenuNavItem[] => e.flatMap((x) => [x, ...toutes(x.children ?? [])]);
    const entrees = toutes(MENU_SOF.sections.flatMap((s) => s.items));
    expect(entrees.find((e) => e.id === "sof-rec-aae")!.children!.map((e) => e.path)).toEqual([
      "/sof/recettes/appuis-avances-emprunts/traitement",
      "/sof/recettes/appuis-avances-emprunts/srot",
      "/sof/recettes/appuis-avances-emprunts/controles",
    ]);
    expect(entrees.find((e) => e.id === "sof-ref-appuis-emprunts")?.path).toBe("/sof/referentiels/appuis-emprunts");
  });
});

describe("Traitement du mois (appuis, avances et emprunts)", () => {
  it("liste les sources du mois avec leurs trois statuts, et ne clôture pas tant qu’une source manque", async () => {
    rendre("/traitement");
    const appuis = (await screen.findByText("Appuis budgétaires")).closest("tr")!;
    expect(within(appuis).getByText("Manquant")).toBeTruthy();
    expect(within(screen.getByText("DTS · tirages").closest("tr")!).getByText("Néant confirmé")).toBeTruthy();
    const ota = screen.getByText("OTA · émissions").closest("tr")!;
    expect(within(ota).getByText("Reçu")).toBeTruthy();
    expect(bouton("Clôturer").disabled).toBe(true);
    expect(screen.getByText(/octobre : Appuis budgétaires « Manquant »/)).toBeTruthy();
    expect(appels("/calculer", "POST")).toHaveLength(0);

    // Une action principale par ligne, selon le statut ; les autres dans le menu « ⋯ ».
    expect(within(ota).getByRole("link", { name: "Ouvrir la grille" }).getAttribute("href")).toBe("/sof/depenses/manuelles/titres");
    expect(within(appuis).getByRole("button", { name: "Saisir une opération" })).toBeTruthy();
    expect(within(screen.getByText("DTS · tirages").closest("tr")!).getByRole("button", { name: "Annuler néant" })).toBeTruthy();
    ouvrirMenu("OTA · émissions");
    expect((await screen.findByRole("menuitem", { name: "Déposer l’état" })).getAttribute("href")).toBe("/sof/imports/services/titres");
    fireEvent.keyDown(document.activeElement ?? document.body, { key: "Escape" });

    ouvrirMenu("Appuis budgétaires");
    expect(await screen.findByRole("menuitem", { name: "Voir les opérations" })).toBeTruthy();
    fireEvent.click(await screen.findByRole("menuitem", { name: "Confirmer néant" }));
    await waitFor(() => expect(appels("/confirmations", "POST")).toHaveLength(1));
    expect(JSON.parse(String((appels("/confirmations", "POST")[0][1] as { body: string }).body))).toEqual({ ligne: 7 });
  });

  it("calcule seul un exercice jamais calculé, pour le chef SOF", async () => {
    reponseSynthese = { ...synthese, execution: null };
    rendre("/traitement");
    await waitFor(() => expect(appels("/calculer", "POST")).toHaveLength(1));
  });

  it("refuse une opération d’appuis sans bailleur et l’affiche sous le champ", async () => {
    rendre("/traitement");
    fireEvent.click(within((await screen.findByText("Appuis budgétaires")).closest("tr")!).getByRole("button", { name: "Saisir une opération" }));
    const dialogue = await screen.findByRole("dialog");
    expect(within(dialogue).getByLabelText("Bailleur")).toBeTruthy();
    fireEvent.change(within(dialogue).getByLabelText("Montant"), { target: { value: "5" } });
    fireEvent.click(within(dialogue).getByRole("button", { name: "Enregistrer" }));
    expect(await within(dialogue).findByText("Le bailleur est obligatoire pour « Appuis budgétaires »." )).toBeTruthy();
    expect(JSON.parse(String((appels("/operations", "POST")[0][1] as { body: string }).body))).toMatchObject({ ligne: 7, date: "2025-10-31", bailleur: "", montant: "5" });
  });

  it("montre les saisies et la synthèse", async () => {
    rendre("/traitement?onglet=saisies");
    expect(await screen.findByText("Repris de la saisie Dépenses manuelles")).toBeTruthy();
    expect(screen.getByText("Reprise")).toBeTruthy();
    cleanup();
    rendre("/traitement?onglet=synthese");
    expect(await screen.findByText("82 · Emprunts")).toBeTruthy();
    expect(screen.getByText(/Conservation : lignes 83 à 89 = composantes/)).toBeTruthy();
    expect(screen.getByText("Bloque la clôture")).toBeTruthy();
  });

  it("un agent consulte sans boutons d’action", async () => {
    etat.chef = false;
    rendre("/traitement");
    await screen.findByText("Appuis budgétaires");
    for (const nom of [/Relancer|Calculer/, "Clôturer", "Confirmer néant", "Saisir une opération", "Annuler néant"]) expect(screen.queryByRole("button", { name: nom })).toBeNull();
    const ota = screen.getByText("OTA · émissions").closest("tr")!;
    expect(within(ota).getByRole("link", { name: "Ouvrir la grille" })).toBeTruthy();
    expect(within(screen.getByText("Appuis budgétaires").closest("tr")!).getByRole("button", { name: "Voir les opérations" })).toBeTruthy();
    expect(screen.queryByRole("link", { name: /Réglages/ })).toBeNull();
    expect(appels("/calculer", "POST")).toHaveLength(0);
  });
});

describe("Emprunts et SROT", () => {
  it("montre les remboursements grisés et les bailleurs, et ouvre le détail d’une cellule", async () => {
    rendre("/srot");
    expect(await screen.findByText(/Total Emprunts \(ligne 82 = lignes 84, 89\)/)).toBeTruthy();
    const remboursement = screen.getByTestId("remboursement");
    expect(remboursement.className).toContain("italic");
    expect(remboursement.textContent).toContain("AAB");
    expect(screen.getAllByTestId("bailleur").map((l) => l.textContent?.slice(0, 20))).toEqual([expect.stringContaining("Banque africaine"), expect.stringContaining("Fonds monétaire")]);
    expect(screen.getByText("Avance BEAC (information)").closest("tr")!.className).toContain("italic");

    fireEvent.click(screen.getByRole("button", { name: "Appuis budgétaires Janvier" }));
    expect(await screen.findByRole("dialog")).toBeTruthy();
    await waitFor(() => expect(appels("/etat-srot/detail?ligne=7&mois=1")).toHaveLength(1));
  });

  it("exporte au format de la feuille « Avance Appuis et Emprunts »", () => {
    const lignes = feuilleAppuisSrot(srot);
    expect(lignes[0].slice(0, 3)).toEqual(["Natures", "Code", "JANVIER"]);
    expect(lignes.slice(1, 4).map((l) => [l[0], l[1], l[2]])).toEqual([
      ["BTA · émissions", null, 21356000000],
      ["  Émission", "AV", 21356000000],
      ["  Remboursement (dépense)", "AAB", 55890000000],
    ]);
    expect(lignes.at(-1)?.slice(0, 3)).toEqual(["Total Emprunts (lignes 84, 89)", "82", 21356000008]);
  });
});

describe("Contrôles", () => {
  it("affiche les flux nets, les mois sans source et l’emplacement Oracle", async () => {
    rendre("/controles");
    expect(await screen.findByText("Net · BTA · émissions")).toBeTruthy();
    expect(screen.getByText(/rien en octobre/)).toBeTruthy();
    expect(screen.getByText("Contrôle état du service ↔ Oracle : à brancher.")).toBeTruthy();
  });
});
