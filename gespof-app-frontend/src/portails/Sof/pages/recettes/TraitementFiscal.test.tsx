import { afterEach, beforeEach, describe, expect, it, vi } from "vitest";
import { cleanup, fireEvent, render, screen, waitFor, within } from "@testing-library/react";
import { QueryClient, QueryClientProvider } from "@tanstack/react-query";
import { MemoryRouter, Route, Routes } from "react-router-dom";
import { ErreurApi } from "@/shared/lib/api";
import type { EtatImpots, OperationFiscale, PriseEnCharge, RapprochementFiscal, SyntheseFiscale } from "@/portails/Sof/api/recettes/traitement-fiscal";
import FeuilleImpots from "./FeuilleImpots";
import RapprochementDgi from "./RapprochementDgi";
import TraitementFiscal from "./TraitementFiscal";

const etat = vi.hoisted(() => ({ chef: true, requete: vi.fn(), ecrire: vi.fn() }));

vi.mock("xlsx", async (original) => ({ ...(await original<typeof import("xlsx")>()), writeFile: etat.ecrire }));

vi.mock("@/shared/lib/api", async (original) => {
  const vrai = await original<typeof import("@/shared/lib/api")>();
  return { ...vrai, requeteApi: (...args: unknown[]) => etat.requete(...args) };
});
vi.mock("@/shared/hooks/use-auth", () => ({ useAuth: () => ({ hasAnyRole: () => etat.chef }) }));
vi.mock("@/portails/Sof/hooks/useContexteRequetesSof", () => ({
  useContexteRequetesSof: () => ({ periodeId: 4, periode: "2022-01", debut: "2022-01-01", fin: "2022-01-31" }),
}));

const MOIS = ["Janvier", "Février", "Mars", "Avril", "Mai", "Juin", "Juillet", "Août", "Septembre", "Octobre", "Novembre", "Décembre"];
const douze = (premier: string) => [premier, ...Array.from({ length: 11 }, () => "0.00")];

const execution = {
  id: 1,
  debut: "2022-01-01",
  fin: "2022-01-31",
  statut: "OUVERTE" as const,
  statut_libelle: "Ouverte",
  extrait_le: "2022-02-01T10:00:00+01:00",
  extrait_par: "Chef SOF",
  calcule_le: null,
  cloture_le: null,
  cloture_par: null,
};

const alerte = (genre: string, titre: string, plus = {}) => ({ genre, titre, detail: "Détail.", bloquante: false, nombre: 1, montant: "1000.00", ...plus });

const synthese: SyntheseFiscale = {
  periode: { debut: "2022-01-01", fin: "2022-01-31" },
  execution,
  statuts: [
    { statut: "RETENUE", libelle: "Retenue", nombre: 3, montant: "5000.00" },
    { statut: "ECARTEE_PETROLE", libelle: "Écartée : pétrole", nombre: 1, montant: "2000.00" },
  ],
  conservation: { extrait: "7000.00", retenu: "5000.00", ecarte: "2000.00", ecart: "0.00", equilibre: true },
  par_ligne: [{ ligne_srot: "110", libelle: "Taxe sur la valeur ajoutée", montant: "5000.00" }],
  petrole: { couverte: true, retenues: 1, a_qualifier: { nombre: 0, montant: "0.00" } },
  a_recalculer: false,
  natures_a_verifier: [
    { table: "52", nature: "53", libelle: "Taxe X", code_rf: "RF123", code_rf_libelle: "Autres taxes", inconnue: false, nombre: 4, montant: "900.00" },
  ],
  alertes: [
    alerte("sans_pec", "2 transfert(s) sans prise en charge"),
    alerte("controle_contentieux", "3 opération(s) de contrôle"),
    alerte("petrole_absente", "Chaîne pétrole absente", { bloquante: true, nombre: 0 }),
  ],
  message: null,
};

const operation = (id: number, plus: Partial<OperationFiscale> = {}): OperationFiscale => ({
  id,
  poste: "3005",
  d_cpta: "2022-01-12",
  n_regl: `22000${id}`,
  n_lig_r: "1",
  matricule: "790100A",
  tiers: "SOCIETE EXEMPLE",
  compte: "4781-101",
  compte_libelle: "IMPOTS",
  transfert: false,
  nature: "81",
  montant: "1000.00",
  disponibilite: "B",
  mode_reglement: "2",
  mode_recouvrement: "BANCAIRE",
  mode_recouvrement_libelle: "Bancaire",
  statut: "RETENUE",
  statut_libelle: "Retenue",
  table_retenue: "52",
  nature_retenue: "81",
  nature_libelle: "TVA",
  code_rf: "RF2",
  code_rf_libelle: "TVA",
  ligne_srot: "110",
  ligne_srot_libelle: "Taxe sur la valeur ajoutée",
  correspondance_validee: true,
  controle_contentieux: false,
  anomalie: null,
  anomalie_libelle: null,
  pec: null,
  pec_choisie: false,
  decision: null,
  motif: null,
  decide_par: null,
  decide_le: null,
  ...plus,
});

const pec: PriseEnCharge = {
  id: 50,
  compte: "4783-101",
  d_cpta: "2022-02-03",
  n_regl: "220050",
  poste: "3005",
  table: "53",
  nature: "23",
  nature_libelle: "IS",
  mois_suivant: true,
};

const arepartir = { ligne_srot: "200", source: "CALCUL", source_libelle: "Montant calculé", drhp: [null, ...Array.from({ length: 11 }, () => null)], calcule: douze("700.00"), ecart: douze("0.00") };

const impots: EtatImpots = {
  annee: 2022,
  mois: MOIS,
  mois_extraits: [1],
  executions: [execution],
  lignes: [
    {
      code: "110",
      libelle: "Taxe sur la valeur ajoutée",
      calcule: douze("5000000.00"),
      ajustement: douze("1000000.00"),
      reprise: Array.from({ length: 12 }, () => null),
      total: douze("6000000.00"),
      cumul: "6000000.00",
      detail: [{ code_rf: "RF2", libelle: "TVA", montants: douze("5000000.00"), natures: [{ table: "52", nature: "81", libelle: "TVA INTERIEURE", montants: douze("5000000.00") }] }],
    },
  ],
  arbre: [
    { ligne_rd: 10, code: null, libelle: "A. IMPÔTS ET TAXES", niveau: 0, montants: douze("6000000.00"), cumul: "6000000.00" },
    { ligne_rd: 11, code: "110", libelle: "Taxe sur la valeur ajoutée", niveau: 1, montants: douze("6000000.00"), cumul: "6000000.00" },
  ],
  total: { montants: douze("6000000.00"), cumul: "6000000.00" },
  non_reporte: { montants: douze("0.00"), detail: [] },
  a_repartir: arepartir,
  saisies: [
    { mois: 1, ligne_srot: "110", genre: "AJUSTEMENT", genre_libelle: "Ajustement", montant: "1000000.00", motif: "Correction DGI", saisi_par: "Chef SOF", saisi_le: "2022-02-02T09:00:00+01:00" },
  ],
  controles: { impot_rd: { gespof: douze("0"), dgi: douze("0"), ecart: douze("0") }, modes: [] },
};

const mode = (code: string, libelle: string, gespof: string, dgi: string, plus = {}) => ({
  mode: code,
  libelle,
  comparable: true,
  gespof,
  dgi,
  ecart: (Number(gespof) - Number(dgi)).toFixed(2),
  commentaire: null,
  ...plus,
});

const rapprochement: RapprochementFiscal = {
  annee: 2022,
  mois: 1,
  mois_libelle: "janvier",
  periode_id: 4,
  fichier_dgi: true,
  extraction: true,
  modes: [mode("ETAX", "E-tax", "100.00", "100.00"), mode("BANCAIRE", "Bancaire", "500.00", "400.00"), mode("AUTRE", "Autre", "50.00", "0.00", { comparable: false })],
  ecarts_commentes: false,
  valide: false,
  a_revalider: false,
  valide_par: null,
  valide_le: null,
  lignes: [{ code: "110", libelle: "Taxe sur la valeur ajoutée", gespof: douze("600.00"), dgi: douze("500.00"), ecart: douze("100.00") }],
  impot_rd: { gespof: douze("650.00"), dgi: douze("500.00"), ecart: douze("150.00") },
  a_repartir: arepartir,
};

function pageOperations(url: string) {
  const page = Number(new URL(url, "http://localhost").searchParams.get("page") ?? 1);
  return {
    execution,
    lignes: [operation(page)],
    montant: "30000.00",
    total: 30,
    page,
    par_page: 25,
    pages: 2,
    options: {
      statuts: [{ valeur: "RETENUE", libelle: "Retenue" }],
      anomalies: [{ valeur: "SANS_PEC", libelle: "Sans prise en charge" }],
      groupes: [{ valeur: "4781", libelle: "Impôts" }],
      comptes: [{ valeur: "4781-101", libelle: "4781-101" }],
      codes_rf: [{ valeur: "RF2", libelle: "RF2" }],
      lignes_srot: [{ valeur: "110", libelle: "110" }],
    },
  };
}

const appels = (fin: string) => etat.requete.mock.calls.filter(([u]) => String(u).split("?")[0]?.endsWith(fin));
const corps = (fin: string) => JSON.parse(String((appels(fin).at(-1)?.[1] as { body?: string } | undefined)?.body));
const desactive = (nom: string | RegExp) => (screen.getByRole("button", { name: nom }) as HTMLButtonElement).disabled;
const onglets = () => within(screen.getByRole("tablist")).getAllByRole("tab").map((o) => o.textContent);

function rendre(chemin: string) {
  const client = new QueryClient({ defaultOptions: { queries: { retry: false } } });
  return render(
    <QueryClientProvider client={client}>
      <MemoryRouter initialEntries={[chemin]}>
        <Routes>
          <Route path="/sof/recettes/fiscales/traitement" element={<TraitementFiscal />} />
          <Route path="/sof/recettes/fiscales/impots" element={<FeuilleImpots />} />
          <Route path="/sof/recettes/fiscales/rapprochement" element={<RapprochementDgi />} />
        </Routes>
      </MemoryRouter>
    </QueryClientProvider>,
  );
}

beforeEach(() => {
  etat.chef = true;
  etat.requete.mockImplementation(async (url: string) => {
    if (url.includes("/operations")) return pageOperations(url);
    if (url.includes("/appariements")) {
      return {
        execution,
        vue: "sans_pec",
        totaux: { sans_pec: { nombre: 1, montant: "1000.00" }, apparies: { nombre: 0, montant: "0.00" } },
        lignes: [{ ...operation(7, { compte: "1812-201", transfert: true }), candidats: [pec] }],
        total: 1,
        page: 1,
        par_page: 25,
        pages: 1,
      };
    }
    if (url.includes("/decisions")) return { nombre: 1, message: "1 opération(s) mise(s) à jour." };
    if (url.includes("/ajustements")) return { message: "Ajustement enregistré." };
    if (url.includes("/etat-impots")) return impots;
    if (url.includes("/referentiel")) return { codes_rf: [] };
    if (url.includes("/dgi/drhp")) return {};
    if (url.includes("/rapprochement")) return rapprochement;
    return synthese;
  });
});

afterEach(() => {
  cleanup();
  etat.requete.mockReset();
  etat.ecrire.mockReset();
});

describe("Export Excel (recettes fiscales)", () => {
  it.each([
    ["traitement", "Traitement-Fiscal-2022-01-01_2022-01-31.xlsx", ["Synthèse", "Par ligne SROT", "Sans prise en charge", "Natures à vérifier"]],
    ["impots", "Feuille-Impots-2022.xlsx", ["Impôts", "Par nature", "Ajustements"]],
    [
      "rapprochement",
      "Rapprochement-DGI-2022-01.xlsx",
      ["Par mode de recouvrement", "Par ligne SROT", "Contrôle Montant Impôt RD", "Recettes à répartir (DRHP)"],
    ],
  ])("%s : un classeur avec toutes les feuilles", async (page, fichier, feuilles) => {
    rendre(`/sof/recettes/fiscales/${page}`);
    const bouton = await screen.findByRole("button", { name: "Exporter" });
    await waitFor(() => expect((bouton as HTMLButtonElement).disabled).toBe(false));
    fireEvent.click(bouton);
    fireEvent.click(within(await screen.findByRole("dialog")).getByRole("button", { name: "Exporter" }));
    await waitFor(() => expect(etat.ecrire).toHaveBeenCalledTimes(1));
    const [classeur, nom] = etat.ecrire.mock.calls[0]!;
    expect(nom).toBe(fichier);
    expect(classeur.SheetNames).toEqual(feuilles);
  });
});

describe("Traitement du mois (recettes fiscales)", () => {
  const page = "/sof/recettes/fiscales/traitement";

  it("affiche les onglets, les statuts et la conservation", async () => {
    rendre(page);
    expect(onglets()).toEqual(["Synthèse", "Opérations", "Transferts ↔ prises en charge", "Natures à vérifier"]);
    expect(await screen.findByText("Extrait, équilibré")).toBeTruthy();
    expect(screen.getByText("Bloque la clôture")).toBeTruthy();
    expect(screen.getByRole("link", { name: "Recettes pétrolières" }).getAttribute("href")).toBe("/sof/recettes/petrolieres/traitement");
  });

  it("une alerte ouvre les opérations avec le filtre correspondant", async () => {
    rendre(page);
    fireEvent.click(await screen.findByRole("button", { name: "Voir les opérations" }));
    await waitFor(() => expect(String(appels("/operations").at(-1)?.[0])).toContain("controle=OUI"));
    expect(String(appels("/operations").at(-1)?.[0])).toContain("statut=RETENUE");
  });

  it("change de page, puis revient à la première quand un filtre change", async () => {
    rendre(`${page}?onglet=operations`);
    fireEvent.click(await screen.findByRole("button", { name: "Page suivante" }));
    await waitFor(() => expect(String(appels("/operations").at(-1)?.[0])).toContain("page=2"));
    fireEvent.change(screen.getByLabelText("Ligne SROT"), { target: { value: "110" } });
    await waitFor(() => expect(String(appels("/operations").at(-1)?.[0])).toMatch(/page=1&.*ligne_srot=110/));
  });

  it("n’écarte une opération qu’avec un motif", async () => {
    rendre(`${page}?onglet=operations`);
    fireEvent.click(await screen.findByRole("button", { name: "Détail du règlement 220001" }));
    fireEvent.click(await screen.findByRole("button", { name: "Écarter avec motif" }));
    expect(desactive("Écarter")).toBe(true);
    fireEvent.change(screen.getByLabelText("Motif"), { target: { value: "Doublon." } });
    fireEvent.click(screen.getByRole("button", { name: "Écarter" }));
    await waitFor(() => expect(corps("/decisions")).toEqual({ action: "ecarter", ids: [1], motif: "Doublon." }));
  });

  it("propose une prise en charge du mois suivant et enregistre le choix", async () => {
    rendre(`${page}?onglet=appariement`);
    fireEvent.click(await screen.findByRole("button", { name: "Choisir (1)" }));
    expect(await screen.findByText("mois suivant")).toBeTruthy();
    fireEvent.click(screen.getByRole("button", { name: "Choisir" }));
    await waitFor(() => expect(corps("/decisions")).toEqual({ action: "apparier", ids: [7], pec_id: 50 }));
  });

  it("natures à vérifier : renvoie à la nature dans le référentiel", async () => {
    rendre(`${page}?onglet=natures`);
    expect((await screen.findByRole("link", { name: "Référentiel" })).getAttribute("href")).toBe("/sof/referentiels/recettes-fiscales?onglet=natures&q=52%2F53");
  });

  it("mois ouvert sans données : charge depuis Oracle dès l’ouverture, pour cette période", async () => {
    let extrait = false;
    etat.requete.mockImplementation(async (url: string, init?: { method?: string }) => {
      if (url.includes("/referentiel/periodes")) return { periodes: [{ id: 4, exercice_annee: 2022, mois: 1, statut: "ouverte" }] };
      if (url.includes("/traitements-differes") && init?.method === "POST") {
        extrait = true;
        return { id: "x", etat: "OK", statut_http: 200, message: null, reponse: { ...synthese, extraction: { operations: 27283 } } };
      }
      return extrait ? synthese : { ...synthese, execution: null, message: "Aucune extraction pour cette période." };
    });
    rendre(page);
    expect(await screen.findByText("Extrait, équilibré")).toBeTruthy();

    const demandes = appels("/traitements-differes");
    expect(demandes).toHaveLength(1);
    const options = demandes[0]![1] as { body: string; contexteSof: unknown };
    expect(JSON.parse(options.body).chemin).toMatch(/fiscales\/traitement\/extraire$/);
    expect(options.contexteSof).toMatchObject({ debut: "2022-01-01", fin: "2022-01-31" });
  });

  it("masque les actions sans le rôle chef SOF", async () => {
    etat.chef = false;
    rendre(`${page}?onglet=operations`);
    fireEvent.click(await screen.findByRole("button", { name: "Détail du règlement 220001" }));
    await screen.findByRole("dialog");
    expect(screen.queryByRole("button", { name: /Écarter/ })).toBeNull();
    cleanup();
    rendre(`${page}?onglet=appariement`);
    await screen.findByText("1812-201 · 220007");
    expect(screen.queryByRole("button", { name: /Relancer|Extraire|Clôturer|Choisir/ })).toBeNull();
  });
});

describe("Feuille Impôts et SROT", () => {
  const page = "/sof/recettes/fiscales/impots";

  it("affiche l’arbre en millions et le total", async () => {
    rendre(page);
    expect(onglets()).toEqual(["Feuille Impôts", "Par nature", "Ajustements"]);
    expect(await screen.findByText("A. IMPÔTS ET TAXES")).toBeTruthy();
    expect(screen.getByRole("button", { name: "110 Janvier" }).textContent).toContain("6");
    // Un agrégat ne s'ouvre pas : il n'a pas de montant propre.
    expect(screen.queryByRole("button", { name: "null Janvier" })).toBeNull();
  });

  it("montre le détail d’une cellule et refuse un ajustement sans motif", async () => {
    rendre(page);
    fireEvent.click(await screen.findByRole("button", { name: "110 Janvier" }));
    expect(await screen.findByText(/TVA INTERIEURE/)).toBeTruthy();
    expect(desactive("Enregistrer l’ajustement")).toBe(true);
    fireEvent.change(screen.getByLabelText("Ajustement"), { target: { value: "-250000" } });
    expect(desactive("Enregistrer l’ajustement")).toBe(true);
    fireEvent.change(screen.getByLabelText("Motif"), { target: { value: "Régularisation" } });
    fireEvent.click(screen.getByRole("button", { name: "Enregistrer l’ajustement" }));
    await waitFor(() => expect(corps("/ajustements")).toEqual({ annee: 2022, mois: 1, ligne_srot: "110", motif: "Régularisation", montant: "-250000" }));
  });

  it("garde le dialogue ouvert et affiche l’erreur du serveur", async () => {
    const normal = etat.requete.getMockImplementation()!;
    etat.requete.mockImplementation(async (url: string) => {
      if (url.includes("/ajustements")) throw new ErreurApi(400, "Ce mois est clôturé : il n’est plus modifiable.");
      return normal(url);
    });
    rendre(page);
    fireEvent.click(await screen.findByRole("button", { name: "110 Janvier" }));
    fireEvent.change(await screen.findByLabelText("Motif"), { target: { value: "Essai" } });
    fireEvent.click(screen.getByRole("button", { name: "Enregistrer l’ajustement" }));
    expect(await screen.findByText("Ce mois est clôturé : il n’est plus modifiable.")).toBeTruthy();
    expect(screen.getByRole("dialog")).toBeTruthy();
  });

  it("sans le rôle chef SOF, la cellule se consulte sans saisie", async () => {
    etat.chef = false;
    rendre(page);
    fireEvent.click(await screen.findByRole("button", { name: "110 Janvier" }));
    await screen.findByRole("dialog");
    expect(screen.queryByLabelText("Ajustement")).toBeNull();
    expect(screen.queryByRole("button", { name: /Enregistrer/ })).toBeNull();
  });

  it("liste les ajustements avec motif et auteur", async () => {
    rendre(`${page}?onglet=ajustements`);
    expect(await screen.findByText("Correction DGI")).toBeTruthy();
    expect(screen.getByText("Chef SOF")).toBeTruthy();
    expect(screen.getByRole("button", { name: "Supprimer" })).toBeTruthy();
  });
});

describe("Rapprochement DGI", () => {
  const page = "/sof/recettes/fiscales/rapprochement";

  it("bloque la validation tant qu’un écart n’est pas commenté", async () => {
    rendre(page);
    expect(await screen.findByText("À commenter")).toBeTruthy();
    expect(onglets()).toEqual(["Par mode de recouvrement", "Par ligne SROT", "Contrôle Montant Impôt RD", "Recettes à répartir (DRHP)"]);
    expect(desactive("Valider")).toBe(true);
    // Le mode absent du fichier DGI n'entre pas dans le total : 600 − 500 = 100.
    const total = screen.getByText("Total").closest("tr")!;
    expect([...total.querySelectorAll("td")].map((td) => td.textContent)).toEqual(["Total", "600", "500", "100", ""]);

    fireEvent.click(screen.getByRole("button", { name: "Commenter Bancaire" }));
    fireEvent.change(screen.getByLabelText("Commentaire Bancaire"), { target: { value: "Décalage" } });
    fireEvent.click(screen.getByRole("button", { name: "Enregistrer le commentaire" }));
    await waitFor(() => expect(corps("/rapprochement/ligne")).toEqual({ periode_id: 4, mode: "BANCAIRE", commentaire: "Décalage" }));
  });

  it("importe le fichier DGI depuis la page, pour le chef SOF seulement", async () => {
    rendre(page);
    expect(await screen.findByRole("button", { name: "Remplacer le fichier DGI" })).toBeTruthy();
    cleanup();
    etat.chef = false;
    rendre(page);
    await screen.findByText("À commenter");
    expect(screen.queryByRole("button", { name: /fichier DGI/ })).toBeNull();
  });

  it("DRHP : calcule l’écart à la saisie, refuse un montant illisible, enregistre douze mois", async () => {
    rendre(`${page}?onglet=drhp`);
    const janvier = await screen.findByLabelText("Montant DRHP Janvier");
    fireEvent.change(janvier, { target: { value: "12x" } });
    fireEvent.click(screen.getByRole("button", { name: "Enregistrer" }));
    expect(appels("/dgi/drhp")).toHaveLength(0);

    fireEvent.change(janvier, { target: { value: "1 000" } });
    expect(janvier.closest("tr")!.lastElementChild?.textContent).toBe("300");
    fireEvent.click(screen.getByRole("button", { name: "Enregistrer" }));
    await waitFor(() => expect(appels("/dgi/drhp")).toHaveLength(1));
    const envoye = corps("/dgi/drhp");
    expect(envoye.exercice).toBe(2022);
    expect(envoye.lignes).toHaveLength(12);
    expect(envoye.lignes[0]).toEqual({ mois: 1, montant_fcfa: "1000.00" });
  });
});
