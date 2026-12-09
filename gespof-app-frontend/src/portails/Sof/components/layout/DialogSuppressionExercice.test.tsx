import { beforeEach, describe, expect, it, vi } from "vitest";
import { fireEvent, render, screen, waitFor } from "@testing-library/react";
import { QueryClientProvider } from "@tanstack/react-query";
import { creerQueryClient } from "@/shared/lib/query-client";
import {
  apercuSuppressionExercice,
  apercuSuppressionPeriode,
  supprimerExercice,
  supprimerPeriode,
} from "@/portails/Sof/api/referentiels/referentiel";
import { DialogSuppressionExercice, type CibleSuppression } from "./DialogSuppressionExercice";

vi.mock("@/portails/Sof/api/referentiels/referentiel", () => ({
  apercuSuppressionExercice: vi.fn(),
  apercuSuppressionPeriode: vi.fn(),
  supprimerExercice: vi.fn(),
  supprimerPeriode: vi.fn(),
}));

function rendre(cible: CibleSuppression, onSupprime = vi.fn()) {
  render(
    <QueryClientProvider client={creerQueryClient()}>
      <DialogSuppressionExercice cible={cible} onClose={vi.fn()} onSupprime={onSupprime} />
    </QueryClientProvider>,
  );
  return onSupprime;
}

const bouton = () => screen.getByRole("button", { name: /Supprimer définitivement/ }) as HTMLButtonElement;

describe("DialogSuppressionExercice (confirmation forte)", () => {
  beforeEach(() => {
    vi.clearAllMocks();
    vi.mocked(apercuSuppressionExercice).mockResolvedValue({
      cible: "Exercice 2024",
      confirmation_attendue: "2024",
      impact: [
        { table: "sof_lot_import", libelle: "Lots importés (et leurs lignes)", nombre: 341 },
        { table: "sof_rap_production", libelle: "Productions RAP", nombre: 0 },
        { table: "sof_periode", libelle: "Mois", nombre: 12 },
      ],
      total: 353,
    });
  });

  it("montre ce qui sera supprimé et n'autorise qu'après avoir retapé l'année exacte", async () => {
    vi.mocked(supprimerExercice).mockResolvedValue({ cible: "Exercice 2024", supprime: [], total: 353 });
    const onSupprime = rendre({ type: "exercice", annee: 2024 });

    expect(await screen.findByText("Lots importés (et leurs lignes)")).toBeTruthy();
    expect(screen.queryByText("Productions RAP")).toBeNull();
    expect(bouton().disabled).toBe(true);

    const champ = screen.getByLabelText("Confirmation de la suppression");
    fireEvent.change(champ, { target: { value: "2023" } });
    expect(bouton().disabled).toBe(true);
    fireEvent.change(champ, { target: { value: "2024" } });
    expect(bouton().disabled).toBe(false);

    fireEvent.click(bouton());
    await waitFor(() => expect(supprimerExercice).toHaveBeenCalledWith(2024, "2024"));
    await waitFor(() => expect(onSupprime).toHaveBeenCalled());
    expect(supprimerPeriode).not.toHaveBeenCalled();
  });

  it("un mois se confirme en retapant AAAA-MM", async () => {
    vi.mocked(apercuSuppressionPeriode).mockResolvedValue({
      cible: "Mois 03/2022",
      confirmation_attendue: "2022-03",
      impact: [{ table: "sof_periode", libelle: "Mois", nombre: 1 }],
      total: 1,
    });
    vi.mocked(supprimerPeriode).mockResolvedValue({ cible: "Mois 03/2022", supprime: [], total: 1 });
    rendre({ type: "mois", periodeId: 4, annee: 2022, mois: 3 });

    expect(await screen.findByText(/2022-03/)).toBeTruthy();
    fireEvent.change(screen.getByLabelText("Confirmation de la suppression"), { target: { value: "2022-03" } });
    fireEvent.click(bouton());

    await waitFor(() => expect(supprimerPeriode).toHaveBeenCalledWith(4, "2022-03"));
  });
});
