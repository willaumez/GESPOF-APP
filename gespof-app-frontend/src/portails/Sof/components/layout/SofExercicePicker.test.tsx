import { beforeEach, describe, expect, it, vi } from "vitest";
import { cleanup, fireEvent, render, screen, waitFor } from "@testing-library/react";
import { QueryClientProvider } from "@tanstack/react-query";
import { creerQueryClient } from "@/shared/lib/query-client";
import {
  apercuSuppressionPeriode,
  creerExercice,
  listerExercices,
  listerPeriodes,
  ouvrirPeriode,
} from "@/portails/Sof/api/referentiels/referentiel";
import type { ExerciceSof, PeriodeSof } from "@/portails/Sof/types/referentiel.interface";
import { SofExercicePicker } from "./SofExercicePicker";

const periode = vi.hoisted(() => ({
  setPeriode: vi.fn(),
  setPeriodeSof: vi.fn(),
  setExerciceSof: vi.fn(),
}));
const auth = vi.hoisted(() => ({ roles: ["CHEF_SOF"] as string[] }));

vi.mock("@/portails/Sof/hooks/PeriodeContext", () => ({
  usePeriode: () => ({
    exerciceSof: { annee: 2022 },
    periodeSof: null,
    dateDebutIso: "2022-01-01",
    dateFinIso: "2022-02-20",
    ...periode,
  }),
}));
vi.mock("@/shared/hooks/use-auth", () => ({
  useAuth: () => ({ hasAnyRole: (roles: string[]) => roles.some((r) => auth.roles.includes(r)) }),
}));
vi.mock("@/portails/Sof/api/referentiels/referentiel", () => ({
  listerExercices: vi.fn(),
  listerPeriodes: vi.fn(),
  creerExercice: vi.fn(),
  ouvrirPeriode: vi.fn(),
  apercuSuppressionExercice: vi.fn(),
  apercuSuppressionPeriode: vi.fn(),
  supprimerExercice: vi.fn(),
  supprimerPeriode: vi.fn(),
}));

function exercice(annee: number, statut: ExerciceSof["statut"] = "ouvert"): ExerciceSof {
  return {
    annee,
    balance_initiale: "0.00",
    loi_en_vigueur: "LFI",
    loi_en_vigueur_libelle: "LFI",
    prefixe_ad: annee % 100,
    delai_arriere_jours: 90,
    statut,
    statut_libelle: statut === "ouvert" ? "Ouvert" : "Clôturé",
    date_ouverture: `${annee}-01-02`,
    date_cloture: null,
    ouvert: statut === "ouvert",
  };
}

function periodeSof(annee: number, mois: number): PeriodeSof {
  return {
    id: annee * 100 + mois,
    exercice_annee: annee,
    mois,
    mois_libelle: null,
    date_situation: null,
    statut: "ouverte",
    statut_libelle: "Ouverte",
  };
}

function rendre() {
  render(
    <QueryClientProvider client={creerQueryClient()}>
      <SofExercicePicker />
    </QueryClientProvider>,
  );
  fireEvent.click(screen.getByRole("button", { name: "Choisir l'exercice et le mois" }));
}

describe("SofExercicePicker (exercice puis mois, comme le sélecteur de journée SP)", () => {
  beforeEach(() => {
    vi.clearAllMocks();
    auth.roles = ["CHEF_SOF"];
    vi.mocked(listerExercices).mockResolvedValue({ exercices: [exercice(2022), exercice(2026), exercice(2027, "cloture")] });
    vi.mocked(listerPeriodes).mockImplementation(async (annee) => ({
      periodes: annee === 2026 ? [periodeSof(2026, 10)] : Array.from({ length: 12 }, (_, i) => periodeSof(2022, i + 1)),
    }));
  });

  it("liste les exercices, puis le mois choisi règle la plage, la période et l'exercice", async () => {
    rendre();

    expect(await screen.findByText("Exercice 2027")).toBeTruthy();
    fireEvent.click(screen.getByText("Exercice 2026"));
    const octobre = await screen.findByRole("button", { name: /oct\./ });
    // Seul octobre existe en 2026 : les autres mois sont désactivés.
    expect((screen.getByRole("button", { name: /mars/ }) as HTMLButtonElement).disabled).toBe(true);
    fireEvent.click(octobre);

    expect(periode.setPeriodeSof).toHaveBeenCalledWith(expect.objectContaining({ exercice_annee: 2026, mois: 10 }));
    expect(periode.setPeriode).toHaveBeenCalledWith({
      from: new Date(2026, 9, 1),
      to: new Date(2026, 9, 31),
    });
    expect(periode.setExerciceSof).toHaveBeenLastCalledWith(expect.objectContaining({ annee: 2026 }));
  });

  it("« Créer » définit un exercice absent", async () => {
    vi.mocked(creerExercice).mockResolvedValue({ exercice: exercice(2024) });
    rendre();
    await screen.findByText("Exercice 2022");

    fireEvent.change(screen.getByLabelText("Année de l'exercice à définir"), { target: { value: "2024" } });
    fireEvent.click(screen.getByRole("button", { name: "Créer" }));

    await waitFor(() => expect(creerExercice).toHaveBeenCalled());
    expect(vi.mocked(creerExercice).mock.calls[0][0]).toBe(2024);
  });

  it("le chef SOF ouvre par double-clic le mois qui suit un mois ouvert", async () => {
    vi.mocked(ouvrirPeriode).mockResolvedValue({ periode: periodeSof(2026, 11) });
    rendre();
    fireEvent.click(await screen.findByText("Exercice 2026"));

    const novembre = await screen.findByRole("button", { name: "Ouvrir nov. 2026" });
    fireEvent.click(novembre);
    expect(ouvrirPeriode).not.toHaveBeenCalled();
    fireEvent.doubleClick(novembre);
    await waitFor(() => expect(ouvrirPeriode).toHaveBeenCalledWith(2026, 11));
    expect(ouvrirPeriode).toHaveBeenCalledTimes(1);
    await waitFor(() => expect(periode.setPeriodeSof).toHaveBeenCalledWith(expect.objectContaining({ exercice_annee: 2026, mois: 11 })));
  });

  it("seuls janvier et le mois suivant s'ouvrent ; un agent n'en ouvre aucun", async () => {
    rendre();
    fireEvent.click(await screen.findByText("Exercice 2026"));
    await screen.findByRole("button", { name: "Ouvrir nov. 2026" });
    expect(screen.getAllByRole("button", { name: /^Ouvrir / }).map((b) => b.getAttribute("aria-label"))).toEqual(["Ouvrir janv. 2026", "Ouvrir nov. 2026"]);

    cleanup();
    auth.roles = ["AGENT_SOF"];
    rendre();
    fireEvent.click(await screen.findByText("Exercice 2026"));
    await screen.findByRole("button", { name: /oct\./ });
    expect(screen.queryAllByRole("button", { name: /^Ouvrir / })).toHaveLength(0);
  });

  it("un agent sans droit de création ne voit pas « Définir un exercice »", async () => {
    auth.roles = ["AGENT_SOF"];
    rendre();
    await screen.findByText("Exercice 2022");

    expect(screen.queryByLabelText("Année de l'exercice à définir")).toBeNull();
  });

  it("seul l'administrateur voit la suppression d'un exercice et d'un mois", async () => {
    rendre();
    await screen.findByText("Exercice 2022");
    expect(screen.queryByRole("button", { name: "Supprimer l'exercice 2022" })).toBeNull();
    expect(screen.queryByText("Supprimer un mois")).toBeNull();
  });

  it("l'administrateur ouvre la confirmation depuis un exercice ou un mois", async () => {
    auth.roles = ["ADMINISTRATEUR"];
    vi.mocked(apercuSuppressionPeriode).mockResolvedValue({
      cible: "Mois 03/2022",
      confirmation_attendue: "2022-03",
      impact: [],
      total: 0,
    });
    rendre();

    expect(await screen.findByRole("button", { name: "Supprimer l'exercice 2022" })).toBeTruthy();
    fireEvent.click(await screen.findByText("Supprimer un mois"));
    fireEvent.click(await screen.findByRole("button", { name: "Supprimer mars 2022" }));

    expect(await screen.findByText(/Supprimer le mois 03\/2022/)).toBeTruthy();
    await waitFor(() => expect(apercuSuppressionPeriode).toHaveBeenCalledWith(202203));
    // En mode suppression, cliquer un mois ne le sélectionne pas.
    expect(periode.setPeriodeSof).not.toHaveBeenCalled();
  });
});
