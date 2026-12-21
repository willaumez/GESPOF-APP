import { beforeEach, describe, expect, it, vi } from "vitest";
import { fireEvent, render, screen, waitFor, within } from "@testing-library/react";
import { QueryClientProvider } from "@tanstack/react-query";
import { MemoryRouter } from "react-router-dom";
import {
  lireArbreFlechage,
  lireCouvertureFlechage,
  lireImpactFlechage,
  lireParTypeFlechage,
  simulerBrouillon,
  testerFlechage,
} from "@/portails/Sof/api/referentiels/regles-flechage";
import type {
  ArbreFlechageVue,
  NoeudSrot,
  ParTypeFlechageVue,
  RegleFlechageSimple,
} from "@/portails/Sof/types/regles-flechage.interface";
import { creerQueryClient } from "@/shared/lib/query-client";
import ReglesFlechage from "./ReglesFlechage";

const auth = vi.hoisted(() => ({ roles: ["CHEF_SOF"] as string[] }));

vi.mock("@/shared/hooks/use-auth", () => ({
  useAuth: () => ({
    hasAnyRole: (roles: string[]) =>
      roles.some((r) => auth.roles.includes(r) || (auth.roles.includes("ADMINISTRATEUR") && r === "CHEF_SOF")),
    hasRole: (role: string) => auth.roles.includes(role),
  }),
}));
vi.mock("@/portails/Sof/hooks/useContexteRequetesSof", () => ({
  useContexteRequetesSof: () => ({ periodeId: 14, periode: "2024-01", debut: "2024-01-01", fin: "2024-01-31" }),
}));
vi.mock("@/portails/Sof/api/referentiels/regles-flechage", () => ({
  lireArbreFlechage: vi.fn(),
  lireParTypeFlechage: vi.fn(),
  lireCouvertureFlechage: vi.fn(),
  lireImpactFlechage: vi.fn(async () => ({ table: null, nombre_periodes: 0, periodes: [] })),
  lireValeursFlechage: vi.fn(async () => ({ colonne: "CATEGORIE", domaine: "corresp_depense", valeurs: [] })),
  lireBrouillonFlechage: vi.fn(async () => ({ brouillon: null })),
  lirePhrasesTable: vi.fn(),
  testerFlechage: vi.fn(),
  simulerBrouillon: vi.fn(),
  ajouterRegleBrouillon: vi.fn(),
  modifierRegleBrouillon: vi.fn(),
  retirerRegleBrouillon: vi.fn(),
  annulerBrouillonFlechage: vi.fn(),
  publierBrouillonFlechage: vi.fn(),
  enregistrerPrefixeAd: vi.fn(),
}));
vi.mock("@/portails/Sof/api/depenses/depenses-automatisees", () => ({
  recalculerDepensesAutomatisees: vi.fn(),
}));

function regle(p: Partial<RegleFlechageSimple> & Pick<RegleFlechageSimple, "table" | "phrase" | "code">): RegleFlechageSimple {
  return {
    type: p.table,
    court: p.table === "ABCD" ? "Avance" : "Règlement",
    cle: String(p.priorite ?? 100).padStart(5, "0"),
    priorite: 100,
    variante: "TOUTES",
    segment: "exercice",
    note: null,
    sortie: p.code,
    libelle_code: null,
    exclusion: false,
    etat: "en_vigueur",
    ...p,
  };
}

function ligne(code: string, libelle: string, chemin: string[], p: Partial<NoeudSrot> = {}): NoeudSrot {
  return {
    code,
    libelle,
    niveau: chemin.length + 1,
    groupe: false,
    detail: false,
    provisoire: false,
    choisissable: true,
    chemin,
    regles: [],
    enfants: [],
    ...p,
  };
}

const LOCATIONS = [
  regle({ table: "REGLEMENTS", priorite: 360, phrase: "Règlements sur ordonnances de l'exercice, titre 3 · Biens et services, nature commençant par 612", code: "X", libelle_code: "Locations" }),
  regle({ table: "ABCD", priorite: 110, phrase: "Avances au budget de l'exercice, nature IG 51", code: "X", libelle_code: "Locations" }),
];

const etat = { date: "2024-01-31", version: { numero: 1, date_effet: "2024-01-01" }, brouillon: null };

const arbreD: ArbreFlechageVue = {
  sens: "D",
  etat,
  avec_brouillon: false,
  note: null,
  regles_hors_nomenclature: [],
  noeuds: [
    {
      ...ligne("DEP-G06", "Depenses Sur Exercice", []),
      groupe: true,
      choisissable: false,
      enfants: [
        {
          ...ligne("DEP-G11", "C. Biens et services", ["Depenses Sur Exercice"]),
          groupe: true,
          choisissable: false,
          enfants: [
            ligne("X", "Locations", ["Depenses Sur Exercice", "C. Biens et services"], { regles: LOCATIONS }),
            ligne("Z", "Autres biens et services", ["Depenses Sur Exercice", "C. Biens et services"]),
          ],
        },
        ligne("DEP-G17", "F. Primes d'incitation", ["Depenses Sur Exercice"], { provisoire: true, choisissable: false }),
        ligne("AK1", "Budget", ["Depenses Sur Exercice"]),
      ],
    },
  ],
};

const parTypeD: ParTypeFlechageVue = {
  sens: "D",
  etat,
  avec_brouillon: false,
  titres: [{ valeur: 3, libelle: "3 · Biens et services" }],
  types: [
    {
      type: "REGLEMENTS",
      libelle: "Règlements sur ordonnances",
      court: "Règlement",
      description: "Paiements des ordonnances.",
      ajout: true,
      version: { numero: 1, date_effet: "2024-01-01" },
      brouillon: null,
      exclusions: [
        regle({ table: "REGLEMENTS", priorite: 10, segment: "exclusion", phrase: "Règlements sur ordonnances payés par un poste autre que REG ou TPG", code: "", sortie: "jamais compté", exclusion: true, raison: "Catégorie hors REG et TPG : non retenue en SROT" }),
      ],
      regles: [{ ...LOCATIONS[0], ordre: 1 }],
    },
  ],
  reglages: {
    tables: [
      { table: "TITRE_AB", libelle: "Titre budgétaire selon la nature", modifiable: true, version: null, regles: [regle({ table: "TITRE_AB", priorite: 100, phrase: "Avances et crédits délégués dont la nature commence par 67", code: "1", sortie: "titre 1 · Charges financières de la dette", titre: "1" })] },
    ],
    prefixe_ad: { annee: 2024, valeur: 24, exercice_existe: true },
    compat_excel: { compat_excel: true, variante: "COMPAT", libelle: "Compatible Excel", source: "environnement" },
  },
};

const couverture = {
  couverture: {
    lot_id: null,
    lot_importe_le: null,
    recettes: [],
    depenses: [],
    sans_regle: [],
    message: null,
    domaines: [
      {
        domaine: "corresp_depense",
        onglet: "corr",
        libelle: "Correspondants · dépenses",
        page: "correspondants",
        periode: null,
        nombre_lignes: 10,
        montant_total: "0",
        nombre_non_flechees: 3,
        montant_non_flechees: "48200000.00",
        par_motif: [],
        par_valeur: [
          { valeurs: { categorie: "Fonds de Garantie" }, table: "CORR_DEPENSES", regle: 900, motif: "CATEGORIE_SANS_REGLE", nombre: 3, montant: "48200000.00", a_traiter: true, libelle: "Fonds de Garantie" },
          { valeurs: { categorie: "Opération d'ordre" }, table: "CORR_DEPENSES", regle: 10, motif: "X", nombre: 1, montant: "10.00", a_traiter: false, libelle: "Exclue" },
        ],
      },
    ],
  },
};

function afficher() {
  return render(
    <QueryClientProvider client={creerQueryClient()}>
      <MemoryRouter>
        <ReglesFlechage />
      </MemoryRouter>
    </QueryClientProvider>,
  );
}

describe("Règles de fléchage (page simple)", () => {
  beforeEach(() => {
    vi.clearAllMocks();
    auth.roles = ["CHEF_SOF"];
    vi.mocked(lireArbreFlechage).mockResolvedValue(arbreD);
    vi.mocked(lireParTypeFlechage).mockResolvedValue(parTypeD);
    vi.mocked(lireCouvertureFlechage).mockResolvedValue(couverture as never);
    vi.mocked(lireImpactFlechage).mockResolvedValue({ table: null, nombre_periodes: 0, periodes: [] });
    vi.mocked(simulerBrouillon).mockReset();
  });

  it("affiche l'arbre : regroupements en titres, lignes avec leur badge, code provisoire « — »", async () => {
    afficher();
    const arbre = await screen.findByRole("navigation", { name: "Nomenclature SROT" });

    expect(within(arbre).getByText("C. Biens et services").closest("button")).toBeNull();
    const locations = within(arbre).getByRole("button", { name: /Locations/ });
    expect(within(locations).getByText("2 règles")).toBeTruthy();
    const budget = within(arbre).getByRole("button", { name: /Budget/ });
    expect(within(budget).getByText("autre source")).toBeTruthy();
    const primes = within(arbre).getByRole("button", { name: /Primes d'incitation/ });
    expect(within(primes).getByText("—")).toBeTruthy();
    expect(await screen.findByText("Règles en vigueur au 31/01/2024 : version 1 du 01/01/2024. Aucune modification en cours.")).toBeTruthy();
  });

  it("montre la fiche d'une ligne : chemin, code, règles qui y mènent", async () => {
    afficher();
    const arbre = await screen.findByRole("navigation", { name: "Nomenclature SROT" });
    fireEvent.click(within(arbre).getByRole("button", { name: /Locations/ }));

    const fiche = screen.getByRole("region", { name: "Fiche de la ligne" });
    expect(within(fiche).getByText("Locations")).toBeTruthy();
    expect(within(fiche).getByText("C. Biens et services", { exact: false })).toBeTruthy();
    expect(within(fiche).getByText(LOCATIONS[0].phrase)).toBeTruthy();
    expect(within(fiche).getAllByRole("button", { name: "Changer de ligne" })).toHaveLength(2);
    expect(within(fiche).getByRole("button", { name: "+ Envoyer d'autres opérations ici" })).toBeTruthy();

    fireEvent.click(within(arbre).getByRole("button", { name: /Budget/ }));
    expect(screen.getByText(/Aucune règle de fléchage : cette ligne est alimentée par une autre source/)).toBeTruthy();
  });

  it("éditeur : aperçu en clair et sélecteur limité aux lignes choisissables du bon sens", async () => {
    vi.mocked(simulerBrouillon).mockResolvedValue({
      table: "REGLEMENTS",
      phrase: "Règlements sur ordonnances de l'exercice, titre 3 · Biens et services, nature commençant par 6131",
      code: "X",
      libelle_code: "Locations",
      placee_avant: { phrase: "Règlements sur ordonnances de l'exercice, titre 3 · Biens et services, nature commençant par 611", plus_generale: true },
    });
    afficher();
    const arbre = await screen.findByRole("navigation", { name: "Nomenclature SROT" });
    fireEvent.click(within(arbre).getByRole("button", { name: /Locations/ }));
    fireEvent.click(screen.getByRole("button", { name: "+ Envoyer d'autres opérations ici" }));

    const dialogue = await screen.findByRole("dialog");
    const options = within(dialogue).getAllByRole("option").map((o) => o.textContent ?? "");
    expect(options.some((o) => o.startsWith("X Locations"))).toBe(true);
    expect(options.some((o) => o.startsWith("AK1"))).toBe(true);
    expect(options.some((o) => o.includes("Primes d'incitation"))).toBe(false);
    expect(options.some((o) => o.includes("Biens et services") && o.startsWith("DEP"))).toBe(false);
    expect(within(dialogue).getByRole("option", { name: /Locations/ }).getAttribute("aria-selected")).toBe("true");

    fireEvent.change(within(dialogue).getByLabelText("Natures"), { target: { value: "6131" } });
    await waitFor(() =>
      expect(vi.mocked(simulerBrouillon).mock.calls.map((c) => c[0])).toContainEqual(
        expect.objectContaining({
          effet: false,
          saisie: expect.objectContaining({ type: "REGLEMENTS", titre: 3, natures: { mode: "commencant", valeurs: "6131" }, code: "X" }),
        }),
      ),
    );
    expect(within(dialogue).getByText(/nature commençant par 6131 → X · Locations/)).toBeTruthy();
    expect(within(dialogue).getByText(/Placée avant : « .*commençant par 611 » \(plus générale\)/)).toBeTruthy();
  });

  it("n'affiche aucun nom de colonne technique, sur aucun onglet", async () => {
    vi.mocked(testerFlechage).mockResolvedValue({
      resultat: {
        trouve: true, code: "B", libelle: "Main d'oeuvre non perm.", motif: null, titre: 2, titre_bud: null, titre_ab: null,
        type_exercice: null, nature: null, anomalies: [], meta: {}, domaine: "reglement", date: "2024-01-31",
        compat_excel: true, variante: { compat_excel: true, variante: "COMPAT", libelle: "Compatible Excel", source: "environnement" },
        trace: [{ etape: 1, table: "REGLEMENTS", priorite: 360, sorties: { CODE: "B" } }], message: "",
      },
    });
    afficher();
    await screen.findByRole("navigation", { name: "Nomenclature SROT" });
    const interdits = /NAT3|NAT4|C_NOP|CATEG\b|Priorité|Variante|GNAT|AVANCE_EXERCICE/;
    expect(document.body.textContent).not.toMatch(interdits);

    for (const onglet of ["Par type d'opération", "Tester une opération", "À traiter"]) {
      fireEvent.click(screen.getByRole("tab", { name: new RegExp(onglet) }));
      if (onglet === "Tester une opération") {
        fireEvent.click(screen.getByRole("button", { name: "Tester" }));
        await screen.findByRole("region", { name: "Résultat du test" });
      }
      if (onglet === "Par type d'opération") await screen.findByText("Jamais comptés dans la SROT");
      expect(document.body.textContent).not.toMatch(interdits);
    }
  });

  it("le testeur envoie le domaine et des entrées métier, et affiche la règle appliquée", async () => {
    vi.mocked(testerFlechage).mockResolvedValue({
      resultat: {
        trouve: true, code: "X", libelle: "Locations", motif: null, titre: 3, titre_bud: null, titre_ab: null,
        type_exercice: null, nature: null, anomalies: [], meta: {}, domaine: "reglement", date: "2024-01-31",
        compat_excel: true, variante: { compat_excel: true, variante: "COMPAT", libelle: "Compatible Excel", source: "environnement" },
        trace: [{ etape: 1, table: "REGLEMENTS", priorite: 360, sorties: { CODE: "X" } }], message: "",
      },
    });
    afficher();
    await screen.findByRole("navigation", { name: "Nomenclature SROT" });
    fireEvent.click(screen.getByRole("tab", { name: "Tester une opération" }));
    await screen.findByText("Exercice de l'ordonnance");
    fireEvent.click(screen.getByRole("button", { name: "Tester" }));

    const resultat = await screen.findByRole("region", { name: "Résultat du test" });
    expect(within(resultat).getByText("Locations")).toBeTruthy();
    expect(within(resultat).getByText(LOCATIONS[0].phrase)).toBeTruthy();
    expect(vi.mocked(testerFlechage).mock.calls[0][0]).toMatchObject({
      domaine: "reglement",
      entrees: { type: "ANT", titre: "2", nature: "661901", categorie: "REG" },
      periode_id: 14,
      brouillon: false,
    });
  });

  it("« À traiter » : pastille et opérations sans règle, groupées par valeur", async () => {
    afficher();
    await screen.findByRole("navigation", { name: "Nomenclature SROT" });
    const onglet = await screen.findByRole("tab", { name: /À traiter\s*1/ });
    fireEvent.click(onglet);

    expect(screen.getByText("Correspondants (dépenses) · Fonds de Garantie")).toBeTruthy();
    expect(screen.getByText(/48\s200\s000 FCFA/)).toBeTruthy();
    expect(screen.queryByText(/Exclue/)).toBeNull();
    // Une catégorie de correspondant se range dans son référentiel, pas par une règle.
    expect(screen.queryByRole("button", { name: "Choisir une ligne SROT" })).toBeNull();
    expect(screen.getByRole("link", { name: "Référentiels › Correspondants" }).getAttribute("href")).toBe(
      "/sof/referentiels/correspondants?onglet=categories",
    );
  });

  it("un agent lit et teste sans boutons de modification ni vue technique", async () => {
    auth.roles = ["AGENT_SOF"];
    afficher();
    const arbre = await screen.findByRole("navigation", { name: "Nomenclature SROT" });
    fireEvent.click(within(arbre).getByRole("button", { name: /Locations/ }));

    expect(screen.queryByRole("button", { name: "Changer de ligne" })).toBeNull();
    expect(screen.queryByRole("button", { name: "+ Envoyer d'autres opérations ici" })).toBeNull();
    expect(screen.queryByRole("link", { name: "Vue technique" })).toBeNull();
    expect(vi.mocked(lireArbreFlechage).mock.calls[0][0]).toMatchObject({ sens: "D", brouillon: false });
  });

  it("« Vue technique » est réservée à l'administrateur", async () => {
    auth.roles = ["ADMINISTRATEUR"];
    afficher();
    await screen.findByRole("navigation", { name: "Nomenclature SROT" });
    const lien = screen.getByRole("link", { name: "Vue technique" });
    expect(lien.getAttribute("href")).toBe("/sof/referentiels/parametrables?nature=TABLE_DECISION");
  });
});
