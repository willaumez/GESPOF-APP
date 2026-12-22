import { afterEach, beforeEach, describe, expect, it, vi } from "vitest";
import { cleanup, fireEvent, render, screen, waitFor, within } from "@testing-library/react";
import { QueryClient, QueryClientProvider } from "@tanstack/react-query";
import { MemoryRouter } from "react-router-dom";
import ReferentielFiscal from "./ReferentielFiscal";

const etat = vi.hoisted(() => ({ chef: true, requete: vi.fn() }));

vi.mock("@/shared/lib/api", async (original) => {
  const vrai = await original<typeof import("@/shared/lib/api")>();
  return { ...vrai, requeteApi: (...args: unknown[]) => etat.requete(...args) };
});
vi.mock("@/shared/hooks/use-auth", () => ({
  useAuth: () => ({ hasAnyRole: () => etat.chef }),
}));

const PEC = { code: "PRISE_EN_CHARGE", libelle: "Prise en charge" };
const TVA = { code: "184", libelle: "RECETTES BRUTES" };
const IRVM = { code: "140", libelle: "IRVM" };

const options = {
  groupes: [{ code: "IMPOTS_COURANT", libelle: "RECEVEURS DES IMPOTS", role: PEC, table_nature: "52", actif: true }],
  codes_rf: [
    { code: "RF1", libelle: "TVA", niveau: "RUBRIQUE", ligne_srot: null, petroliere: false, actif: true },
    { code: "RF2", libelle: "TVA brute", niveau: "SOUS_RUBRIQUE", ligne_srot: TVA, petroliere: false, actif: true },
    { code: "RF80", libelle: "Redevance pétrolière", niveau: "DETAIL", ligne_srot: null, petroliere: true, actif: true },
  ],
  lignes_srot: [TVA, IRVM],
  roles: [{ code: "TRANSFERT", libelle: "Transfert" }, PEC],
  tables: [
    { code: "52", libelle: "52 · Recettes fiscales" },
    { code: "53", libelle: "53 · Recettes domaniales" },
  ],
  exercices: [{ code: "COURANT", libelle: "Courant" }],
  niveaux: [
    { code: "RUBRIQUE", libelle: "Rubrique" },
    { code: "SOUS_RUBRIQUE", libelle: "Sous-rubrique" },
    { code: "DETAIL", libelle: "Détail" },
  ],
  modes_recouvrement: [{ code: "ETAX", libelle: "e-Tax" }],
  sources_a_repartir: [
    { code: "DRHP", libelle: "Montant DRHP saisi" },
    { code: "CHAINE", libelle: "Calculé par la chaîne" },
  ],
};

const groupes = [
  { code: "IMPOTS_COURANT", libelle: "RECEVEURS DES IMPOTS", role: PEC, table_nature: "52", nb_comptes: 6, ordre: 2, actif: true },
];
const comptes = [
  {
    compte: "4781-11",
    libelle: "RECETTES A IMPUTER : IMPOTS SANS ROLE",
    groupe: { code: "IMPOTS_COURANT", libelle: "RECEVEURS DES IMPOTS", actif: true },
    role: PEC,
    table_nature: "52",
    exercice: { code: "COURANT", libelle: "Courant" },
    controle_contentieux: false,
    disponibilite_ordre: false,
    petroliere_probable: false,
    ordre: 4,
    actif: true,
  },
];
const rf = (code: string, libelle: string, niveau: string, ligne: typeof TVA | null, heritee = false) => ({
  code_rf: code,
  libelle,
  niveau: { code: niveau, libelle: niveau },
  parent: null,
  ligne_srot: ligne,
  ligne_srot_heritee: heritee,
  petroliere: false,
  validee: true,
  nb_natures: 0,
  ordre: 1,
  actif: true,
});
const matrice = [
  rf("RF49", "Autres recettes fiscales", "RUBRIQUE", null),
  rf("RF62", "Impôt IRVM", "SOUS_RUBRIQUE", IRVM),
  rf("RF63", "RCM (Divid, jetons, tantième)", "DETAIL", IRVM, true),
];
const nature = (code: string, libelle: string, validee: boolean) => ({
  cle: `52-${code}`,
  table_nature: "52",
  nature: code,
  libelle,
  code_rf: { code: "RF2", libelle: "TVA brute" },
  ligne_srot: TVA,
  ligne_srot_directe: null,
  petroliere: false,
  validee,
  actif: true,
});
const natures = [nature("81", "TAXE SUR LA VALEUR AJOUTEE", true), nature("82", "TVA DIFFEREE", false)];
const modes = [
  { code: "299", libelle: "Règlement E-tax", mode_recouvrement: { code: "ETAX", libelle: "e-Tax" }, prise_en_charge_transfert: true, actif: true },
];
const parametres = {
  prefixe_poste_receveur: "6",
  exclure_controles_contentieux: false,
  source_ligne_a_repartir: "DRHP",
  ligne_srot_a_repartir: "200",
  code_rf_a_repartir: "RF137",
  code_rf_disponibilite_ordre: "RF5",
};

const page = <T,>(items: T[]) => ({ items, total: items.length, page: 1, par_page: 25, pages: 1 });

function repondre(url: string) {
  const [chemin, requete] = url.split("?");
  if (chemin.endsWith("/options")) return options;
  if (chemin.endsWith("/parametres")) return parametres;
  if (chemin.endsWith("/libelle-oracle")) return { libelle: "LIBELLE LU DANS ORACLE" };
  if (chemin.endsWith("/groupes")) return page(groupes);
  if (chemin.endsWith("/comptes")) return page(comptes);
  if (chemin.endsWith("/matrice")) return page(matrice);
  if (chemin.endsWith("/modes")) return page(modes);
  const aConfirmer = new URLSearchParams(requete ?? "").get("correspondance") === "A_CONFIRMER";
  return page(aConfirmer ? natures.filter((n) => !n.validee) : natures);
}

function afficher(onglet?: string) {
  const client = new QueryClient({ defaultOptions: { queries: { retry: false } } });
  return render(
    <QueryClientProvider client={client}>
      <MemoryRouter initialEntries={[`/sof/referentiels/recettes-fiscales${onglet ? `?onglet=${onglet}` : ""}`]}>
        <ReferentielFiscal />
      </MemoryRouter>
    </QueryClientProvider>,
  );
}

/** Balise du champ portant ce libellé dans le formulaire ouvert. */
async function champ(libelle: string): Promise<Element | null> {
  const dialogue = await screen.findByRole("dialog");
  const etiquette = within(dialogue)
    .getAllByText((_, e) => e?.tagName === "LABEL" && (e.textContent ?? "").replace(/ \*$/, "") === libelle)[0];
  return dialogue.querySelector(`#${etiquette!.getAttribute("for")}`);
}

describe("Référentiel Recettes fiscales", () => {
  beforeEach(() => {
    etat.chef = true;
    etat.requete.mockReset();
    etat.requete.mockImplementation(async (url: string) => repondre(url));
  });
  afterEach(() => cleanup());

  it("présente les cinq onglets et ouvre les groupes de comptes", async () => {
    afficher();
    expect(await screen.findByText("IMPOTS_COURANT")).toBeTruthy();
    expect(screen.getAllByRole("tab").map((o) => o.textContent)).toEqual([
      "Groupes de comptes 1",
      "Comptes",
      "Matrice RF",
      "Natures",
      "Identification",
    ]);
    expect(screen.getAllByRole("columnheader").map((th) => th.textContent?.trim())).toEqual([
      "Code",
      "Libellé",
      "Rôle",
      "Table",
      "Nb comptes",
      "Ordre",
      "Statut",
      "Actions",
    ]);
  });

  it("affiche la matrice en arbre, avec la ligne SROT héritée", async () => {
    afficher("matrice");
    expect((await screen.findByText("Autres recettes fiscales")).className).toContain("font-bold");
    expect(screen.getByText("Impôt IRVM").className).toContain("pl-5");
    const detail = screen.getByText("RCM (Divid, jetons, tantième)");
    expect(detail.className).toContain("pl-10");
    expect(within(detail.closest("tr")!).getByText("héritée")).toBeTruthy();
    expect(screen.getAllByText("héritée")).toHaveLength(1);
  });

  it("affiche le nombre de lignes dans l'onglet actif, pas dans la barre de filtres", async () => {
    afficher();
    await screen.findByText("IMPOTS_COURANT");
    expect(screen.queryByTestId("compteur")).toBeNull();

    fireEvent.click(screen.getByRole("tab", { name: "Natures" }));
    expect(await screen.findByRole("tab", { name: "Natures 2" })).toBeTruthy();
    expect(screen.getByRole("tab", { name: "Groupes de comptes" })).toBeTruthy();

    fireEvent.change(screen.getByLabelText("Correspondance"), { target: { value: "A_CONFIRMER" } });
    expect(await screen.findByRole("tab", { name: "Natures 1" })).toBeTruthy();

    // Identification : nombre de modes de règlement.
    fireEvent.click(screen.getByRole("tab", { name: "Identification" }));
    expect(await screen.findByRole("tab", { name: "Identification 1" })).toBeTruthy();
    expect(screen.queryByTestId("compteur")).toBeNull();
  });

  it("filtre les natures « À confirmer »", async () => {
    afficher("natures");
    expect(await screen.findByText("TAXE SUR LA VALEUR AJOUTEE")).toBeTruthy();

    fireEvent.change(screen.getByLabelText("Correspondance"), { target: { value: "A_CONFIRMER" } });
    await waitFor(() => expect(screen.queryByText("TAXE SUR LA VALEUR AJOUTEE")).toBeNull());
    expect(screen.getByText("TVA DIFFEREE")).toBeTruthy();
  });

  it("montre le rôle et la table du compte en lecture seule, et reprend le libellé Oracle", async () => {
    afficher("comptes");
    fireEvent.click(await screen.findByRole("button", { name: /^Modifier 4781-11/ }));
    await waitFor(async () => expect((await champ("Rôle"))?.textContent).toBe("Prise en charge"));
    expect((await champ("Rôle"))?.tagName).toBe("OUTPUT");
    expect((await champ("Table de nature"))?.tagName).toBe("OUTPUT");
    expect((await champ("Table de nature"))?.textContent).toBe("52");

    fireEvent.click(screen.getByRole("button", { name: "Reprendre le libellé Oracle" }));
    await waitFor(async () => expect(((await champ("Libellé")) as HTMLInputElement).value).toBe("LIBELLE LU DANS ORACLE"));
    expect(etat.requete.mock.calls.some(([u]) => String(u).endsWith("/libelle-oracle?compte=4781-11"))).toBe(true);
  });

  it("montre la ligne SROT d’une nature en lecture seule, donnée par le code RF", async () => {
    afficher("natures");
    fireEvent.click(await screen.findByRole("button", { name: /^Modifier 52\/81/ }));
    await waitFor(async () => expect((await champ("Ligne SROT"))?.textContent).toBe("184 · RECETTES BRUTES"));
    expect((await champ("Ligne SROT"))?.tagName).toBe("OUTPUT");
    expect(screen.queryByText("Ligne SROT directe")).toBeNull();
  });

  it("enregistre les paramètres de la chaîne modifiés", async () => {
    afficher("identification");
    const formulaire = await screen.findByRole("form", { name: "Paramètres de la chaîne" });
    expect(await screen.findByText("Règlement E-tax")).toBeTruthy();
    const enregistrer = within(formulaire).getByRole("button", { name: "Enregistrer les paramètres" });
    expect((enregistrer as HTMLButtonElement).disabled).toBe(true);

    fireEvent.change(within(formulaire).getByLabelText("Source des recettes à répartir"), { target: { value: "CHAINE" } });
    fireEvent.click(enregistrer);
    await waitFor(() => {
      const appel = etat.requete.mock.calls.find(([, init]) => (init as { method?: string })?.method === "PUT");
      expect(String(appel?.[0])).toMatch(/\/fiscal\/parametres$/);
      expect(JSON.parse(String((appel?.[1] as { body?: string }).body))).toEqual({ source_ligne_a_repartir: "CHAINE" });
    });
  });

  it("masque les boutons d’édition sans le rôle chef SOF", async () => {
    etat.chef = false;
    afficher("identification");
    const formulaire = await screen.findByRole("form", { name: "Paramètres de la chaîne" });
    expect(await screen.findByText("Règlement E-tax")).toBeTruthy();
    expect(screen.queryByRole("button", { name: /Ajouter|Importer|Enregistrer|Modifier|Supprimer/ })).toBeNull();
    expect((within(formulaire).getByLabelText("Postes des receveurs des impôts") as HTMLInputElement).disabled).toBe(true);
    expect(screen.getByRole("button", { name: "Exporter" })).toBeTruthy();
  });

  it("ouvre le dialogue d'export multi-feuilles avec l'aperçu de la feuille", async () => {
    afficher();
    await screen.findByText("RECEVEURS DES IMPOTS");
    fireEvent.click(screen.getByRole("button", { name: /^Exporter$/ }));
    const dialogue = await screen.findByRole("dialog", { name: "Exporter · Recettes fiscales" });
    for (const libelle of ["Groupes de comptes", "Comptes", "Matrice RF", "Natures", "Modes de règlement"]) {
      expect((within(dialogue).getByRole("checkbox", { name: libelle }) as HTMLInputElement).checked).toBe(true);
    }
    expect(await within(dialogue).findByText("IMPOTS_COURANT")).toBeTruthy();
    expect(within(dialogue).getByRole("columnheader", { name: "Rôle" })).toBeTruthy();

    fireEvent.click(within(dialogue).getByRole("button", { name: "Natures" }));
    expect(await within(dialogue).findByText("TAXE SUR LA VALEUR AJOUTEE")).toBeTruthy();
  });
});
