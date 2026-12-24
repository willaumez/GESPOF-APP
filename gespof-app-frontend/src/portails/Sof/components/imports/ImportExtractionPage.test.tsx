import { afterEach, describe, expect, it, vi } from "vitest";
import { cleanup, fireEvent, render, screen, waitFor } from "@testing-library/react";
import { MemoryRouter } from "react-router-dom";
import type { ClientImportExtraction, EtatImportExtraction, OptionsImportFichier } from "@/portails/Sof/api/imports/import-extraction";
import type { TraitementDiffere } from "@/portails/Sof/lib/requete-differee";
import { ImportExtractionPage, type ConfigImportExtraction } from "./ImportExtractionPage";

vi.mock("@/shared/hooks/use-auth", () => ({ useAuth: () => ({ hasAnyRole: () => true }) }));
vi.mock("@/portails/Sof/hooks/PeriodeContext", () => ({ usePeriode: () => ({ dateDebutIso: "2025-01-01", dateFinIso: "2025-03-31" }) }));
vi.mock("@/portails/Sof/components/SofCards", async (original) => ({
  ...(await original<typeof import("@/portails/Sof/components/SofCards")>()),
  usePeriodesSof: () => ({ periodes: [{ id: 3, exercice_annee: 2025, mois: 3, libelle: "Mars 2025" }], periodeId: 3, periode: { id: 3, exercice_annee: 2025, mois: 3, libelle: "Mars 2025" }, pret: true }),
}));

type Ligne = { id: number };

const etatVide: EtatImportExtraction<Ligne> = {
  periode: null,
  compte: "4742",
  nature: "",
  colonnes: [],
  lot: null,
  lignes: [],
  anomalies: [],
  nombre: 0,
  total: "0",
  premiere_date: null,
  derniere_date: null,
  page: 1,
  page_size: 25,
  pages: 0,
  message: null,
};

const enCours = (message: string): TraitementDiffere => ({
  id: "a".repeat(32),
  route: "sof_ig_credits_delegues_importer_excel",
  etat: "EN_COURS",
  message,
  cree_le: "2026-12-24T10:00:00+01:00",
  debut_le: null,
  fin_le: null,
  duree_secondes: null,
  statut_http: null,
  reponse: null,
});

afterEach(() => {
  cleanup();
  vi.clearAllMocks();
});

describe("ImportExtractionPage : import de fichier par un worker", () => {
  it("affiche l'avancement transmis pendant l'import", async () => {
    let terminer: (r: EtatImportExtraction<Ligne>) => void = () => undefined;
    const importerExcel = vi.fn((_params: unknown, options?: OptionsImportFichier) => {
      options?.surProgression?.(enCours("Import en cours : 6 000 lignes lues (≈ 35 % du lot précédent)…"));
      return new Promise<EtatImportExtraction<Ligne>>((resolve) => {
        terminer = resolve;
      });
    });
    const client: ClientImportExtraction<Ligne> = {
      obtenirEtat: vi.fn(async () => etatVide),
      importerOracle: vi.fn(),
      importerExcel,
    };
    const config = {
      titre: "Crédits délégués (IG)",
      description: "",
      remplace: "",
      requeteOracle: "",
      filtres: [],
      colonnes: ["D_CPTA"],
      controles: [],
      libelleMontant: "Montant",
      messageVide: "Aucune ligne.",
      client,
      cellule: () => "",
      estMontant: () => false,
      estMono: () => false,
    } as unknown as ConfigImportExtraction<Ligne>;

    const { container } = render(
      <MemoryRouter>
        <ImportExtractionPage config={config} />
      </MemoryRouter>,
    );
    fireEvent.click(await screen.findByRole("button", { name: "Déposer un fichier Excel" }));
    const input = container.querySelector('input[type="file"]') as HTMLInputElement;
    fireEvent.change(input, { target: { files: [new File(["x"], "CDEL IG.xlsx")] } });

    await waitFor(() => expect(screen.getByTestId("progression-import").textContent).toBe("Import en cours : 6 000 lignes lues (≈ 35 % du lot précédent)…"));
    expect(importerExcel.mock.calls[0][0]).toMatchObject({ periode_id: 3, date_debut: "2025-01-01", date_fin: "2025-03-31" });

    terminer({ ...etatVide, nombre: 0 });
    await waitFor(() => expect(screen.queryByText(/Import en cours/)).toBeNull());
  });
});
