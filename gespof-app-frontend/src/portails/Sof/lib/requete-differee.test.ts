import { afterEach, beforeEach, describe, expect, it, vi } from "vitest";
import { ErreurApi, requeteApi } from "@/shared/lib/api";
import { requeteApiDifferee, type TraitementDiffere } from "./requete-differee";

vi.mock("@/shared/lib/api", async (original) => ({
  ...(await original<typeof import("@/shared/lib/api")>()),
  requeteApi: vi.fn(),
}));

const requete = vi.mocked(requeteApi);

function traitement(partiel: Partial<TraitementDiffere>): TraitementDiffere {
  return {
    id: "a".repeat(32),
    route: "sof_recettes_douanieres_extraction_lot",
    etat: "EN_ATTENTE",
    message: null,
    cree_le: "2026-12-07T10:00:00+01:00",
    debut_le: null,
    fin_le: null,
    duree_secondes: null,
    statut_http: null,
    reponse: null,
    ...partiel,
  };
}

describe("requeteApiDifferee", () => {
  beforeEach(() => {
    vi.useFakeTimers();
    requete.mockReset();
  });
  afterEach(() => {
    vi.useRealTimers();
  });

  it("crée le traitement puis renvoie la réponse d'origine telle quelle", async () => {
    const reponse = { comptes: [{ compte: "4711", meta: {} }], total: "12.50" };
    requete
      .mockResolvedValueOnce(traitement({}))
      .mockResolvedValueOnce(traitement({ etat: "EN_COURS" }))
      .mockResolvedValueOnce(traitement({ etat: "OK", statut_http: 200, reponse }));

    const promesse = requeteApiDifferee("/api/v1/sof/recettes-douanieres/extraction/lot?date_debut=2022-01-01");
    await vi.advanceTimersByTimeAsync(5000);

    await expect(promesse).resolves.toEqual(reponse);
    expect(requete).toHaveBeenNthCalledWith(1, "/api/v1/sof/traitements-differes", {
      method: "POST",
      body: JSON.stringify({
        methode: "GET",
        chemin: "/api/v1/sof/recettes-douanieres/extraction/lot?date_debut=2022-01-01",
        corps: null,
      }),
    });
    expect(requete).toHaveBeenNthCalledWith(2, `/api/v1/sof/traitements-differes/${"a".repeat(32)}`);
  });

  it("transmet méthode et corps d'un import (POST)", async () => {
    requete
      .mockResolvedValueOnce(traitement({}))
      .mockResolvedValueOnce(traitement({ etat: "OK", statut_http: 200, reponse: { lot: 1 } }));

    const corps = JSON.stringify({ date_debut: "2022-01-01", date_fin: "2022-01-31" });
    const promesse = requeteApiDifferee("/api/v1/sof/imports/dc/reglements/importer-oracle", { method: "POST", body: corps });
    await vi.advanceTimersByTimeAsync(100);

    await expect(promesse).resolves.toEqual({ lot: 1 });
    expect(JSON.parse(String(requete.mock.calls[0][1]?.body))).toEqual({
      methode: "POST",
      chemin: "/api/v1/sof/imports/dc/reglements/importer-oracle",
      corps,
    });
  });

  it("restitue l'erreur HTTP de l'endpoint (même statut, message de l'API)", async () => {
    requete
      .mockResolvedValueOnce(traitement({}))
      .mockResolvedValueOnce(traitement({ etat: "ERREUR", statut_http: 400, reponse: { message: "Dates invalides" } }));

    const promesse = requeteApiDifferee("/api/v1/sof/recettes-douanieres/extraction/lot");
    const verification = expect(promesse).rejects.toMatchObject({ status: 400, message: "Dates invalides" });
    await vi.advanceTimersByTimeAsync(100);
    await verification;
  });

  it("signale explicitement l'absence de worker", async () => {
    requete
      .mockResolvedValueOnce(traitement({}))
      .mockResolvedValueOnce(traitement({ etat: "ERREUR", statut_http: null, message: "aucun worker Messenger disponible" }));

    const promesse = requeteApiDifferee("/api/v1/sof/recettes-douanieres/extraction/lot");
    const verification = promesse.catch((e: unknown) => e);
    await vi.advanceTimersByTimeAsync(100);
    const erreur = await verification;
    expect(erreur).toBeInstanceOf(ErreurApi);
    expect((erreur as ErreurApi).message).toContain("worker Messenger");
  });
});
