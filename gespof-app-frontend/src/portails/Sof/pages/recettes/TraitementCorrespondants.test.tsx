import { afterEach, beforeEach, describe, expect, it, vi } from "vitest";
import { cleanup, fireEvent, render, screen, waitFor, within } from "@testing-library/react";
import { QueryClient, QueryClientProvider } from "@tanstack/react-query";
import { MemoryRouter, Route, Routes } from "react-router-dom";
import { feuilleComptesCorrespondants, feuilleSrotCorrespondants } from "@/portails/Sof/lib/export-correspondants";
import { MENU_SOF } from "@/portails/Sof/menu";
import type { MenuNavItem } from "@/shared/types/menu.interface";
import type {
  ComptesAClasser,
  ControleDsi,
  EtatSrotCorrespondants,
  ExecutionCorrespondants,
  MontantCompte,
  PageMontants,
  PageOperations,
  SyntheseCorrespondants,
} from "@/portails/Sof/api/recettes/traitement-correspondants";
import CorrespondantsDepenses from "@/portails/Sof/pages/depenses/Correspondants";
import ControleDsiCorrespondants from "./ControleDsiCorrespondants";
import CorrespondantsSrot from "./CorrespondantsSrot";
import TraitementCorrespondants from "./TraitementCorrespondants";

const etat = vi.hoisted(() => ({
  chef: true,
  requete: vi.fn(),
  differee: vi.fn(),
  ecrire: vi.fn(),
  importer: vi.fn(),
  contexte: { periodeId: 4 as number | null, periode: "2023-02", debut: "2023-02-01", fin: "2023-02-28" },
}));

vi.mock("@/shared/lib/api", async (original) => {
  const vrai = await original<typeof import("@/shared/lib/api")>();
  return { ...vrai, requeteApi: (...args: unknown[]) => etat.requete(...args) };
});
vi.mock("@/portails/Sof/lib/requete-differee", () => ({ requeteApiDifferee: (...args: unknown[]) => etat.differee(...args) }));
vi.mock("@/portails/Sof/api/recettes/correspondants", async (original) => ({
  ...(await original<typeof import("@/portails/Sof/api/recettes/correspondants")>()),
  importerExcelCorrespondants: (...args: unknown[]) => etat.importer(...args),
}));
vi.mock("xlsx", async (original) => ({ ...(await original<typeof import("xlsx")>()), writeFile: etat.ecrire }));
vi.mock("@/shared/hooks/use-auth", () => ({ useAuth: () => ({ hasAnyRole: () => etat.chef }) }));
vi.mock("@/portails/Sof/hooks/useContexteRequetesSof", () => ({ useContexteRequetesSof: () => etat.contexte }));

const douze = (...debut: string[]) => Array.from({ length: 12 }, (_, i) => debut[i] ?? "0.00");

const execution: ExecutionCorrespondants = {
  id: 1,
  annee: 2023,
  source: "ORACLE",
  source_libelle: "Oracle",
  mois_lus: [
    { mois: 1, jusquau: "2023-01-31" },
    { mois: 2, jusquau: "2023-02-28" },
  ],
  mois_affiche_lu: true,
  mois_cloture: 1,
  extrait_le: "2023-03-01T10:00:00+01:00",
  extrait_par: "Chef SOF",
  cloture_le: null,
  cloture_par: "Chef SOF",
};

const statuts = (retenu: string, aClasser: string): SyntheseCorrespondants["sens"][number]["statuts"] => [
  { statut: "RETENU", libelle: "Retenu", comptes: 2, nombre: 3, montant: retenu },
  { statut: "HORS_SROT", libelle: "Hors SROT", comptes: 0, nombre: 0, montant: "0.00" },
  { statut: "SUIVI_AILLEURS", libelle: "Suivi ailleurs", comptes: 0, nombre: 0, montant: "0.00" },
  { statut: "A_CLASSER", libelle: "À classer", comptes: 1, nombre: 1, montant: aClasser },
  { statut: "ECARTE", libelle: "Écarté", comptes: 0, nombre: 0, montant: "0.00" },
];

const alerte = (genre: string, titre: string, plus = {}) => ({ genre, titre, detail: "Détail.", bloquante: false, nombre: 1, montant: "1000.00", ...plus });
const doubleSuivi = alerte("double_suivi", "4663-218 est aussi suivi dans Recettes douanières");

const synthese: SyntheseCorrespondants = {
  periode: { debut: "2023-01-01", fin: "2023-02-28" },
  execution,
  source: "ORACLE",
  sens: [
    { sens: "RECETTE", libelle: "Recettes", extrait: "900.00", statuts: statuts("700.00", "200.00"), conservation: { extrait: "900.00", somme: "900.00", ecart: "0.00", equilibre: true } },
    { sens: "DEPENSE", libelle: "Dépenses", extrait: "500.00", statuts: statuts("400.00", "50.00"), conservation: { extrait: "500.00", somme: "450.00", ecart: "50.00", equilibre: false } },
  ],
  a_recalculer: false,
  alertes: [
    alerte("source_non_confirmee", "Montants non encore confirmés par la DSI", { montant: "0.00" }),
    alerte("a_classer", "2 compte(s) à classer", { nombre: 2, bloquante: true }),
    doubleSuivi,
  ],
  message: null,
};

const montant = (id: number, plus: Partial<MontantCompte> = {}): MontantCompte => ({
  id,
  sens: "RECETTE",
  compte: `4663-10${id}`,
  libelle: "COMPTE EXEMPLE",
  categorie: "Collectivités locales",
  mois: 2,
  montant: "200.00",
  nb_lignes: 3,
  ligne_srot: { code: "AV", libelle: "COLLECTIVITES LOCALES" },
  statut: { code: "RETENU", libelle: "Retenu" },
  explication: null,
  motif_ecart: null,
  decide_par: null,
  cloture: false,
  ...plus,
});

const montants: PageMontants = {
  execution,
  lignes: [
    montant(1),
    montant(2, { mois: 1, cloture: true }),
    montant(3, { compte: "4742-", statut: { code: "ECARTE", libelle: "Écarté" }, motif_ecart: "Doublon", decide_par: "Chef SOF" }),
  ],
  total: 60,
  montant: "600.00",
  page: 1,
  par_page: 25,
  pages: 3,
  options: {
    statuts: [{ valeur: "RETENU", libelle: "Retenu" }],
    categories: ["Collectivités locales"],
    lignes_recettes: [{ code: "AV", libelle: "COLLECTIVITES LOCALES" }],
    lignes_depenses: [{ code: "AV", libelle: "AUTRES DEPENSES" }],
  },
};

const operations: PageOperations = {
  compte: "4663-101",
  mois: 2,
  sens: "RECETTE",
  lignes: [
    { poste: "10", date_comptable: "2023-02-03", numero_reglement: "555", ligne: 1, matricule: null, libelle: "VERSEMENT", nature: null, montant: "200.00", disponibilite: "N", mode_reglement: "1" },
  ],
  total: 1,
  montant: "200.00",
  page: 1,
  par_page: 10,
  pages: 1,
};

const aClasser: ComptesAClasser = {
  lignes: [
    { compte: "4663-777", libelle: "NOUVEAU COMPTE", racine: "4663", categorie_proposee: { id: 5, libelle: "Organismes publics" }, recettes: "200.00", depenses: "0.00" },
    { compte: "4444-888", libelle: "SANS PROPOSITION", racine: "4444", categorie_proposee: null, recettes: "0.00", depenses: "50.00" },
  ],
  categories: [
    { id: 5, libelle: "Organismes publics" },
    { id: 9, libelle: "Bourses" },
  ],
};

const srot: EtatSrotCorrespondants = {
  annee: 2023,
  mois: 2,
  execution,
  etats: [
    {
      sens: "RECETTE",
      lignes: [
        { code: "AV", libelle: "COLLECTIVITES LOCALES", mois: douze("3000000.00", "500000.00"), total: "3500000.00" },
        { code: "AAF", libelle: "AUTRES CORRESPONDANTS", mois: douze(), total: "0.00" },
      ],
      total: { mois: douze("3000000.00", "500000.00"), total: "3500000.00" },
      hors_srot: [{ categorie: "Bourses", motif: "Suivies dans les dépenses de personnel", mois: douze("1000000.00"), total: "1000000.00" }],
    },
    {
      sens: "DEPENSE",
      lignes: [{ code: "W", libelle: "AUTRES DEPENSES", mois: douze(), total: "0.00" }],
      total: { mois: douze(), total: "0.00" },
      hors_srot: [],
    },
  ],
};

const controle: ControleDsi = {
  annee: 2023,
  mois: 2,
  execution,
  fichiers: [{ sens: "RECETTE", fichier: "corr_recettes.xlsx", importe_le: "2023-03-02T09:00:00+01:00" }],
  lignes: [
    { sens: "RECETTE", ligne_srot: "AV", mois: 1, chaine: "300.00", dsi: "300.00", ecart: "0.00" },
    { sens: "RECETTE", ligne_srot: "AW", mois: 2, chaine: "200.00", dsi: "150.00", ecart: "50.00" },
  ],
  comptes: [
    { sens: "RECETTE", compte: "4663-101", mois: 2, chaine: "200.00", dsi: "150.00", ecart: "50.00", presence: "LES_DEUX" },
    { sens: "DEPENSE", compte: "4663-102", mois: 1, chaine: null, dsi: "10.00", ecart: "-10.00", presence: "DSI" },
  ],
  comptes_identiques: 12,
  categories: [{ compte: "4663-101", referentiel: "Collectivités locales", dsi: "Organismes publics" }],
  message: null,
};

const PAGES = [
  ["/traitement", TraitementCorrespondants],
  ["/srot", CorrespondantsSrot],
  ["/controle-dsi", ControleDsiCorrespondants],
  ["/depenses", CorrespondantsDepenses],
] as const;

function rendre(adresse: string) {
  const client = new QueryClient({ defaultOptions: { queries: { retry: false } } });
  render(
    <QueryClientProvider client={client}>
      <MemoryRouter initialEntries={[adresse]}>
        <Routes>
          {PAGES.map(([chemin, Page]) => (
            <Route key={chemin} path={chemin} element={<Page />} />
          ))}
        </Routes>
      </MemoryRouter>
    </QueryClientProvider>,
  );
}

let reponseSynthese = synthese;
let reponseControle = controle;

beforeEach(() => {
  etat.chef = true;
  reponseSynthese = synthese;
  reponseControle = controle;
  etat.differee.mockResolvedValue({ ...synthese, extraction: { source: "ORACLE", mois_lus: [2], operations: 10, ecarts_srot: [] } });
  etat.requete.mockImplementation(async (url: string, options?: { method?: string }) => {
    if (options?.method === "POST" || options?.method === "PUT") return { nombre: 1, message: "Fait." };
    if (url.includes("/montants")) return montants;
    if (url.includes("/operations")) return operations;
    if (url.includes("/comptes-a-classer")) return aClasser;
    if (url.includes("/etat-srot")) return srot;
    if (url.includes("/controle-dsi")) return reponseControle;
    if (url.includes("/reglages")) {
      return { source_montants: "ORACLE", sources: [{ valeur: "ORACLE", libelle: "Oracle" }, { valeur: "DSI", libelle: "Fichier DSI" }] };
    }
    if (url.includes("/periodes")) return { periodes: [{ id: 4, exercice_annee: 2023, mois: 2, statut: "ouverte" }] };
    return reponseSynthese;
  });
});

afterEach(() => {
  cleanup();
  etat.requete.mockReset();
  etat.differee.mockReset();
  etat.ecrire.mockReset();
  etat.importer.mockReset();
});

const appels = (fragment: string) => etat.requete.mock.calls.filter(([url]) => (url as string).includes(fragment));
const dernier = (fragment: string) => appels(fragment).at(-1)?.[0] as string;
const corps = (fragment: string) =>
  JSON.parse(appels(fragment).map(([, options]) => (options as { body?: string } | undefined)?.body).filter(Boolean).at(-1) ?? "null");
const bouton = (name: string | RegExp) => screen.getByRole("button", { name }) as HTMLButtonElement;
const DETAIL = "Détail du compte 4663-101, recettes de février";

describe("menu", () => {
  it("Recettes › Correspondants est un groupe de trois pages ; Dépenses › Correspondants garde son adresse", () => {
    const toutes = (e: MenuNavItem[]): MenuNavItem[] => e.flatMap((x) => [x, ...toutes(x.children ?? [])]);
    const entrees = toutes(MENU_SOF.sections.flatMap((s) => s.items));
    const groupe = entrees.find((e) => e.id === "sof-rec-correspondants")!;
    expect(groupe.children!.map((e) => e.path)).toEqual([
      "/sof/recettes/correspondants/traitement",
      "/sof/recettes/correspondants/srot",
      "/sof/recettes/correspondants/controle-dsi",
    ]);
    expect(entrees.find((e) => e.id === "sof-dep-correspondants")!.path).toBe("/sof/depenses/correspondants");
  });
});

describe("Traitement du mois (correspondants)", () => {
  it("affiche les deux sens, la conservation et l’avertissement DSI une seule fois", async () => {
    rendre("/traitement");
    expect(await screen.findByText("Total extrait, équilibré")).toBeTruthy();
    expect(screen.getByText(/Total extrait, écart de 50/)).toBeTruthy();
    expect(screen.getAllByText(/Montants non encore confirmés par la DSI/)).toHaveLength(1);
    expect(screen.getByRole("tab", { name: "Comptes à classer (2)" })).toBeTruthy();
    expect(screen.getByText("Source : Oracle")).toBeTruthy();
    expect(etat.differee).not.toHaveBeenCalled();
  });

  it("un statut et une alerte ouvrent les montants filtrés", async () => {
    rendre("/traitement");
    fireEvent.click(within(await screen.findByRole("table", { name: "Dépenses" })).getByRole("button", { name: "Retenu" }));
    await waitFor(() => expect(dernier("/montants")).toMatch(/sens=DEPENSE&statut=RETENU/));

    fireEvent.click(screen.getByRole("tab", { name: "Synthèse" }));
    fireEvent.click(await screen.findByRole("button", { name: "Voir les montants" }));
    await waitFor(() => expect(dernier("/montants")).toMatch(/q=4663-218&statut=RETENU/));
  });

  it("lance l’extraction seule si le mois affiché manque, et seulement pour le chef SOF", async () => {
    reponseSynthese = { ...synthese, execution: { ...execution, mois_affiche_lu: false } };
    rendre("/traitement");
    await waitFor(() => expect(etat.differee).toHaveBeenCalledTimes(1));
    expect(etat.differee.mock.calls[0]![0]).toBe("/api/v1/sof/recettes/correspondants/traitement/extraire");

    cleanup();
    etat.differee.mockClear();
    etat.chef = false;
    rendre("/traitement");
    expect(await screen.findByText(/Le mois de février n’est pas encore lu en entier/)).toBeTruthy();
    expect(etat.differee).not.toHaveBeenCalled();
  });

  it("montre les opérations du compte, et n’écarte qu’avec un motif", async () => {
    rendre("/traitement?onglet=montants");
    fireEvent.click(await screen.findByRole("button", { name: DETAIL }));
    const dialogue = await screen.findByRole("dialog", { name: "Compte 4663-101" });
    expect(await within(dialogue).findByText("VERSEMENT")).toBeTruthy();
    expect(dernier("/operations")).toMatch(/compte=4663-101&mois=2&sens=RECETTE/);

    fireEvent.click(bouton("Écarter avec motif"));
    expect(bouton("Écarter").disabled).toBe(true);
    fireEvent.change(screen.getByLabelText("Motif"), { target: { value: "  " } });
    expect(bouton("Écarter").disabled).toBe(true);
    fireEvent.change(screen.getByLabelText("Motif"), { target: { value: "Doublon" } });
    fireEvent.click(bouton("Écarter"));
    await waitFor(() => expect(corps("/decisions")).toEqual({ action: "ecarter", ids: [1], motif: "Doublon" }));
  });

  it("annule un écart ; une racine n’a pas d’opérations ; un mois clôturé ne se modifie pas", async () => {
    rendre("/traitement?onglet=montants");
    fireEvent.click(await screen.findByRole("button", { name: /Détail du compte 4742-/ }));
    expect(await screen.findByText(/n’a pas d’opérations propres/)).toBeTruthy();
    expect(appels("/operations")).toHaveLength(0);
    fireEvent.click(bouton("Annuler l’écart"));
    await waitFor(() => expect(corps("/decisions")).toEqual({ action: "annuler", ids: [3] }));
    await waitFor(() => expect(screen.queryByRole("dialog")).toBeNull());

    fireEvent.click(await screen.findByRole("button", { name: /Détail du compte 4663-102/ }));
    expect(await screen.findByText(/Mois clôturé/)).toBeTruthy();
    expect(screen.queryByRole("button", { name: /Écarter/ })).toBeNull();
  });

  it("la ligne SROT se choisit après le sens, et repart de zéro quand il change", async () => {
    rendre("/traitement?onglet=montants");
    const ligne = (await screen.findByLabelText("Ligne SROT")) as HTMLSelectElement;
    await screen.findByRole("button", { name: DETAIL });
    expect([...ligne.options].map((o) => o.text)).toEqual(["Choisir d’abord le sens"]);
    fireEvent.change(screen.getByLabelText("Sens"), { target: { value: "RECETTE" } });
    await waitFor(() => expect([...ligne.options].map((o) => o.text)).toContain("AV · COLLECTIVITES LOCALES"));
    fireEvent.change(ligne, { target: { value: "AV" } });
    await waitFor(() => expect(dernier("/montants")).toContain("ligne_srot=AV"));
    fireEvent.change(screen.getByLabelText("Sens"), { target: { value: "DEPENSE" } });
    await waitFor(() => expect(dernier("/montants")).toContain("sens=DEPENSE"));
    expect(dernier("/montants")).not.toContain("ligne_srot");
  });

  it("classe un compte dans la catégorie proposée, ou dans celle choisie", async () => {
    rendre("/traitement?onglet=a-classer");
    fireEvent.click(await screen.findByRole("button", { name: "Classer 4663-777" }));
    await waitFor(() => expect(corps("/decisions")).toEqual({ action: "classer", compte: "4663-777", categorie: 5 }));

    expect(bouton("Classer 4444-888").disabled).toBe(true);
    await waitFor(() => expect((screen.getByLabelText("Catégorie du compte 4444-888") as HTMLSelectElement).disabled).toBe(false));
    fireEvent.change(screen.getByLabelText("Catégorie du compte 4444-888"), { target: { value: "9" } });
    fireEvent.click(bouton("Classer 4444-888"));
    await waitFor(() => expect(corps("/decisions")).toEqual({ action: "classer", compte: "4444-888", categorie: 9 }));
  });

  it("clôture après confirmation du double comptage, quand un compte est suivi ailleurs", async () => {
    rendre("/traitement");
    await screen.findByText("Total extrait, équilibré");
    fireEvent.click(bouton("Clôturer"));
    const dialogue = await screen.findByRole("dialog", { name: "Clôturer jusqu’à février 2023 ?" });
    const confirmer = within(dialogue).getByRole("button", { name: "Clôturer" }) as HTMLButtonElement;
    expect(confirmer.disabled).toBe(true);
    fireEvent.click(within(dialogue).getByLabelText("J’ai vérifié qu’il n’y a pas de double comptage"));
    fireEvent.click(confirmer);
    await waitFor(() => expect(corps("/cloturer")).toEqual({ double_comptage_verifie: true }));
  });

  it("sans double suivi, la clôture ne demande rien de plus", async () => {
    reponseSynthese = { ...synthese, alertes: [] };
    rendre("/traitement");
    await screen.findByText("Rien à vérifier pour cette période.");
    fireEvent.click(bouton("Clôturer"));
    const dialogue = await screen.findByRole("dialog");
    expect(within(dialogue).queryByRole("checkbox")).toBeNull();
    expect((within(dialogue).getByRole("button", { name: "Clôturer" }) as HTMLButtonElement).disabled).toBe(false);
  });

  it("change la source des montants dans les réglages", async () => {
    rendre("/traitement");
    fireEvent.click(await screen.findByRole("button", { name: "Réglages" }));
    fireEvent.click(await screen.findByLabelText("Fichier DSI"));
    fireEvent.click(bouton("Enregistrer"));
    await waitFor(() => expect(corps("/reglages")).toEqual({ source_montants: "DSI" }));
  });

  it("masque les actions sans le rôle chef SOF", async () => {
    etat.chef = false;
    rendre("/traitement?onglet=montants");
    fireEvent.click(await screen.findByRole("button", { name: DETAIL }));
    await screen.findByText("VERSEMENT");
    expect(screen.queryByRole("button", { name: /Relancer|Clôturer|Réglages|Écarter/ })).toBeNull();

    cleanup();
    rendre("/traitement?onglet=a-classer");
    expect(await screen.findByText("Organismes publics")).toBeTruthy();
    expect(screen.queryByRole("button", { name: /Classer/ })).toBeNull();
  });
});

describe("Correspondants et SROT", () => {
  it("garde les lignes sans montant, et sépare le bloc Hors SROT avec son motif", async () => {
    rendre("/srot");
    const vide = (await screen.findByText("AUTRES CORRESPONDANTS")).closest("tr")!;
    expect(vide.textContent).toBe(`AAFAUTRES CORRESPONDANTS${"-".repeat(13)}`);
    expect(screen.getByText("Total reporté dans la SROT").closest("tr")!.textContent).toContain("3,50");
    expect(screen.getByText("Suivies dans les dépenses de personnel")).toBeTruthy();

    fireEvent.click(screen.getByRole("tab", { name: "Dépenses" }));
    expect(await screen.findByText("AUTRES DEPENSES")).toBeTruthy();
    expect(screen.getByText("Aucun montant hors SROT.")).toBeTruthy();
  });

  it("une cellule ouvre ses comptes, puis un compte ses opérations", async () => {
    rendre("/srot");
    fireEvent.click(await screen.findByRole("button", { name: "AV · COLLECTIVITES LOCALES, Février" }));
    await waitFor(() => expect(dernier("/montants")).toMatch(/statut=RETENU&ligne_srot=AV&sens=RECETTE&mois=2/));
    fireEvent.click(await screen.findByRole("button", { name: DETAIL }));
    expect(await screen.findByText("VERSEMENT")).toBeTruthy();

    cleanup();
    rendre("/srot");
    fireEvent.click(await screen.findByRole("button", { name: "Hors SROT · Bourses, Janvier" }));
    await waitFor(() => expect(dernier("/montants")).toMatch(/statut=HORS_SROT&categorie=Bourses&sens=RECETTE&mois=1/));
  });

  it("exporte une ligne par compte et par code, et les lignes SROT", async () => {
    const lignes = feuilleComptesCorrespondants([
      montant(1, { mois: 1 }),
      montant(1, { mois: 2, montant: "50.00" }),
      montant(1, { mois: 3, montant: "7.00", ligne_srot: null, statut: { code: "ECARTE", libelle: "Écarté" } }),
    ]);
    expect(lignes[0]).toHaveLength(16);
    expect(lignes[0]!.slice(0, 4)).toEqual(["Catégorie", "C_IT", "Libellé", "JANVIER"]);
    expect(lignes.slice(1)).toEqual([
      ["Collectivités locales", "4663-101", "COMPTE EXEMPLE", 200, 50, ...Array(10).fill(null), "AV"],
      ["Collectivités locales", "4663-101", "COMPTE EXEMPLE", null, null, 7, ...Array(9).fill(null), "Écarté"],
    ]);
    expect(feuilleSrotCorrespondants(srot.etats[0]!).map((l) => l[0])).toEqual(["Code", "AV", "AAF", "", "Hors SROT"]);
  });

  it("Dépenses › Correspondants : seulement les dépenses, avec le lien vers le traitement", async () => {
    rendre("/depenses");
    expect(await screen.findByText("AUTRES DEPENSES")).toBeTruthy();
    expect(screen.queryByText("COLLECTIVITES LOCALES")).toBeNull();
    expect(screen.getByRole("link", { name: "Traitement du mois" }).getAttribute("href")).toBe("/sof/recettes/correspondants/traitement");
    fireEvent.click(bouton("Exporter"));
    const dialogue = await screen.findByRole("dialog", { name: "Exporter · Dépenses des correspondants" });
    expect(within(dialogue).getByLabelText("SROT dépenses")).toBeTruthy();
    expect(within(dialogue).queryByLabelText("Recettes")).toBeNull();
  });
});

describe("Contrôle fichier DSI", () => {
  it("montre les écarts par ligne, puis toutes les lignes", async () => {
    rendre("/controle-dsi");
    expect(await screen.findByText("AW")).toBeTruthy();
    expect(screen.getByText(/corr_recettes\.xlsx/)).toBeTruthy();
    expect(screen.queryByText("AV")).toBeNull();
    fireEvent.click(screen.getByRole("checkbox"));
    expect(screen.getByText("AV")).toBeTruthy();
    expect(screen.getByRole("link", { name: "Fichiers importés" }).getAttribute("href")).toBe("/sof/imports/services/correspondants");
  });

  it("importe un fichier DSI depuis un dialogue, qui reste ouvert avec la raison d’un refus", async () => {
    rendre("/controle-dsi");
    fireEvent.click(await screen.findByRole("button", { name: "Importer" }));
    const dialogue = await screen.findByRole("dialog", { name: "Importer · Fichier DSI des correspondants" });
    expect(within(dialogue).getByText("CATÉGORIE")).toBeTruthy();
    expect(within(dialogue).getByText(/du même\s+sens déposé pour février 2023/)).toBeTruthy();
    fireEvent.click(within(dialogue).getByLabelText("Dépenses"));
    const deposer = () =>
      fireEvent.change(dialogue.querySelector('input[type="file"]')!, { target: { files: [new File(["x"], "corr.xlsx")] } });

    etat.importer.mockRejectedValueOnce(new Error("En-têtes introuvables."));
    deposer();
    expect(await within(dialogue).findByText("En-têtes introuvables.")).toBeTruthy();

    etat.importer.mockResolvedValueOnce({ imports: { DEPENSE: { nb_lignes: 3 } } });
    const avant = appels("/controle-dsi").length;
    deposer();
    await waitFor(() => expect(screen.queryByRole("dialog")).toBeNull());
    expect(etat.importer.mock.calls[1]![0]).toMatchObject({ periode_id: 4, sens: "DEPENSE" });
    expect(appels("/controle-dsi").length).toBeGreaterThan(avant);
  });

  it("liste les comptes en écart, et filtre par sens", async () => {
    rendre("/controle-dsi?onglet=comptes");
    expect(await screen.findByText("Absent de la chaîne")).toBeTruthy();
    fireEvent.change(screen.getByLabelText("Sens"), { target: { value: "RECETTE" } });
    expect(screen.queryByText("Absent de la chaîne")).toBeNull();
    expect(screen.getByText("Montants différents")).toBeTruthy();
  });

  it("prend la catégorie DSI après confirmation, pour le chef SOF seulement", async () => {
    rendre("/controle-dsi?onglet=categories");
    fireEvent.click(await screen.findByRole("button", { name: "Prendre la catégorie DSI pour 4663-101" }));
    const dialogue = await screen.findByRole("dialog");
    expect(appels("/decisions")).toHaveLength(0);
    fireEvent.click(within(dialogue).getByRole("button", { name: "Prendre la catégorie DSI" }));
    await waitFor(() => expect(corps("/decisions")).toEqual({ action: "categorie_dsi", compte: "4663-101", categorie: "Organismes publics" }));

    cleanup();
    etat.chef = false;
    rendre("/controle-dsi?onglet=categories");
    expect(await screen.findByText("Organismes publics")).toBeTruthy();
    expect(screen.queryByRole("button", { name: /Prendre|Importer/ })).toBeNull();
  });

  it("sans fichier : un simple message", async () => {
    reponseControle = { ...controle, fichiers: [], lignes: [], comptes: [], categories: [], message: "Aucun fichier DSI importé pour cet exercice." };
    rendre("/controle-dsi");
    expect(await screen.findByText("Aucun fichier DSI importé pour cet exercice.")).toBeTruthy();
    expect(screen.queryByRole("tab")).toBeNull();
    expect(bouton("Exporter").disabled).toBe(true);
  });
});
