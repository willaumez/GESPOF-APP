import { afterEach, beforeEach, describe, expect, it, vi } from "vitest";
import { envoyerFormulaireApi, ErreurApi, requeteApi } from "@/shared/lib/api";
import { envoyerFormulaireDiffere, requeteApiDifferee, type TraitementDiffere } from "./requete-differee";

vi.mock("@/shared/lib/api", async (original) => ({
  ...(await original<typeof import("@/shared/lib/api")>()),
  requeteApi: vi.fn(),
  envoyerFormulaireApi: vi.fn(),
}));

const requete = vi.mocked(requeteApi);
const formulaire = vi.mocked(envoyerFormulaireApi);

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

describe("envoyerFormulaireDiffere", () => {
  beforeEach(() => {
    vi.useFakeTimers();
    requete.mockReset();
    formulaire.mockReset();
  });
  afterEach(() => {
    vi.useRealTimers();
  });

  it("dépose le fichier et les champs, suit l'avancement, puis rend la réponse de l'import", async () => {
    const reponse = { nombre: 137080 };
    formulaire.mockResolvedValueOnce(traitement({ route: "sof_ig_avances_budget_importer_excel", message: "En file d’attente (worker Messenger)…" }));
    requete
      .mockResolvedValueOnce(traitement({ etat: "EN_COURS", message: "Import en cours : 24 000 lignes lues (≈ 17 % du lot précédent)…" }))
      .mockResolvedValueOnce(traitement({ etat: "OK", statut_http: 201, reponse }));
    const messages: Array<string | null> = [];
    const fd = new FormData();
    fd.append("fichier", new File(["x"], "COMPTA.xlsx"));
    fd.append("compte", "4701-5");

    const promesse = envoyerFormulaireDiffere("/api/v1/sof/imports/ig/avances/importer-excel", fd, {
      surProgression: (t) => messages.push(t.message),
    });
    await vi.advanceTimersByTimeAsync(6000);

    await expect(promesse).resolves.toEqual(reponse);
    const [chemin, depot] = formulaire.mock.calls[0];
    expect(chemin).toBe("/api/v1/sof/traitements-differes");
    expect(depot.get("chemin")).toBe("/api/v1/sof/imports/ig/avances/importer-excel");
    expect(depot.get("methode")).toBe("POST");
    expect(depot.get("compte")).toBe("4701-5");
    expect((depot.get("fichier") as File).name).toBe("COMPTA.xlsx");
    expect(messages).toEqual(["En file d’attente (worker Messenger)…", "Import en cours : 24 000 lignes lues (≈ 17 % du lot précédent)…", null]);
  });

  it("sans worker : le message d'attente est montré, puis l'erreur explicite", async () => {
    formulaire.mockResolvedValueOnce(traitement({}));
    requete
      .mockResolvedValueOnce(traitement({ message: "En attente : aucun traitement actif (worker Messenger arrêté). Il démarrera dès qu’un worker tournera." }))
      .mockResolvedValueOnce(traitement({ etat: "ERREUR", message: "Traitement non démarré après 90 s : aucun worker Messenger disponible." }));
    const messages: Array<string | null> = [];

    const promesse = envoyerFormulaireDiffere("/api/v1/sof/imports/ig/avances/importer-excel", new FormData(), {
      surProgression: (t) => messages.push(t.message),
    });
    const attente = expect(promesse).rejects.toMatchObject({ status: 503, message: "Traitement non démarré après 90 s : aucun worker Messenger disponible." });
    await vi.advanceTimersByTimeAsync(6000);
    await attente;
    expect(messages[1]).toContain("aucun traitement actif");
  });
});
