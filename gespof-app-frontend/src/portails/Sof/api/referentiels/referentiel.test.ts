import { beforeEach, describe, expect, it, vi } from "vitest";
import { requeteApi } from "@/shared/lib/api";
import { creerExercice, ouvrirNouvelExercice } from "./referentiel";

vi.mock("@/shared/lib/api", async (original) => ({
  ...(await original<typeof import("@/shared/lib/api")>()),
  requeteApi: vi.fn(async () => ({})),
}));

const requete = vi.mocked(requeteApi);

describe("exercices SOF", () => {
  beforeEach(() => requete.mockClear());

  it("« Définir l'exercice » envoie { annee } sur le POST existant", async () => {
    await creerExercice(2024);

    expect(requete.mock.calls[0][0]).toBe("/api/v1/sof/referentiel/exercices");
    expect(requete.mock.calls[0][1]).toMatchObject({ method: "POST", body: JSON.stringify({ annee: 2024 }) });
  });

  it("l'ouverture officielle N+1 reste inchangée (annee_source)", async () => {
    await ouvrirNouvelExercice(2026);

    expect(requete.mock.calls[0][1]).toMatchObject({ method: "POST", body: JSON.stringify({ annee_source: 2026 }) });
  });
});
