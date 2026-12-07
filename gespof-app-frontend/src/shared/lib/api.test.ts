import { afterEach, beforeEach, describe, expect, it, vi } from "vitest";
import {
  ErreurApi,
  EVENEMENT_SESSION_EXPIREE,
  estAnnulation,
  requeteApi,
  requeteApiBlob,
} from "./api";

vi.mock("./auth-stockage", () => ({ lireJeton: () => "jeton-test" }));

/** fetch simulé qui respecte le signal : il ne répond jamais, sauf annulation. */
function fetchSuspendu() {
  return vi.fn((_url: string, init?: RequestInit) =>
    new Promise<Response>((_resoudre, rejeter) => {
      init?.signal?.addEventListener("abort", () =>
        rejeter(new DOMException("The operation was aborted.", "AbortError")),
      );
    }),
  );
}

describe("requeteApi", () => {
  beforeEach(() => {
    vi.useFakeTimers();
    localStorage.clear();
  });
  afterEach(() => {
    vi.useRealTimers();
    vi.unstubAllGlobals();
  });

  it("renvoie le JSON et envoie le jeton", async () => {
    const fetchMock = vi.fn(async (_url: string, _init?: RequestInit) => new Response(JSON.stringify({ ok: 1 }), { status: 200 }));
    vi.stubGlobal("fetch", fetchMock);

    await expect(requeteApi("/api/v1/auth/me")).resolves.toEqual({ ok: 1 });
    const init = fetchMock.mock.calls[0][1] as RequestInit;
    expect((init.headers as Record<string, string>).Authorization).toBe("Bearer jeton-test");
  });

  it("annulation volontaire : rejette avec une AbortError (pas d'ErreurApi, pas de message)", async () => {
    vi.stubGlobal("fetch", fetchSuspendu());
    const controleur = new AbortController();

    const promesse = requeteApi("/api/v1/sof/srot/situation", { signal: controleur.signal });
    controleur.abort();

    const erreur = await promesse.catch((e: unknown) => e);
    expect(estAnnulation(erreur)).toBe(true);
    expect(erreur).not.toBeInstanceOf(ErreurApi);
  });

  it("signal déjà annulé : aucune requête envoyée", async () => {
    const fetchMock = vi.fn();
    vi.stubGlobal("fetch", fetchMock);
    const controleur = new AbortController();
    controleur.abort();

    const erreur = await requeteApi("/api/v1/sof/srot/situation", { signal: controleur.signal }).catch((e: unknown) => e);
    expect(estAnnulation(erreur)).toBe(true);
    expect(fetchMock).not.toHaveBeenCalled();
  });

  it("délai dépassé : ErreurApi 408 (et non une annulation)", async () => {
    vi.stubGlobal("fetch", fetchSuspendu());
    const promesse = requeteApi("/api/v1/sof/srot/situation", { timeoutMs: 1000 });
    const verification = promesse.catch((e: unknown) => e);

    await vi.advanceTimersByTimeAsync(1000);
    const erreur = await verification;
    expect(erreur).toBeInstanceOf(ErreurApi);
    expect((erreur as ErreurApi).status).toBe(408);
  });

  it("délai par défaut : 30 s pour une lecture, 120 s pour une écriture", async () => {
    vi.stubGlobal("fetch", fetchSuspendu());

    const lecture = requeteApi("/api/v1/sof/srot/situation").catch((e: ErreurApi) => e.status);
    const ecriture = requeteApi("/api/v1/sof/periodes/1/valider", { method: "POST" }).catch((e: ErreurApi) => e.status);
    let lectureTerminee = false;
    let ecritureTerminee = false;
    void lecture.then(() => (lectureTerminee = true));
    void ecriture.then(() => (ecritureTerminee = true));

    await vi.advanceTimersByTimeAsync(29_999);
    expect(lectureTerminee).toBe(false);
    await vi.advanceTimersByTimeAsync(1);
    await expect(lecture).resolves.toBe(408);
    expect(ecritureTerminee).toBe(false);
    await vi.advanceTimersByTimeAsync(90_000);
    await expect(ecriture).resolves.toBe(408);
  });

  it("en-têtes SOF : contexte explicite prioritaire sur le localStorage", async () => {
    localStorage.setItem("gespof.sof.periode-active", "2022-02");
    localStorage.setItem("gespof.sof.date-debut", "2022-01-01");
    localStorage.setItem("gespof.sof.date-fin", "2022-02-20");
    const fetchMock = vi.fn(async (_url: string, _init?: RequestInit) => new Response("{}", { status: 200 }));
    vi.stubGlobal("fetch", fetchMock);

    await requeteApi("/api/v1/sof/srot/situation");
    await requeteApi("/api/v1/sof/srot/situation", {
      contexteSof: { periode: "2022-03", debut: "2022-01-01", fin: "2022-03-31" },
    });
    await requeteApi("/api/v1/auth/me");

    const enTetes = fetchMock.mock.calls.map((c) => (c[1] as RequestInit).headers as Record<string, string>);
    expect(enTetes[0]["X-SOF-Periode"]).toBe("2022-02");
    expect(enTetes[1]["X-SOF-Periode"]).toBe("2022-03");
    expect(enTetes[1]["X-SOF-Date-Fin"]).toBe("2022-03-31");
    expect(enTetes[2]["X-SOF-Periode"]).toBeUndefined();
  });

  it("401 avec le jeton de session : émet l'événement de session expirée", async () => {
    vi.stubGlobal("fetch", vi.fn(async () => new Response("{}", { status: 401 })));
    const ecouteur = vi.fn();
    window.addEventListener(EVENEMENT_SESSION_EXPIREE, ecouteur);

    await expect(requeteApi("/api/v1/sof/srot/situation")).rejects.toMatchObject({ status: 401 });
    expect(ecouteur).toHaveBeenCalledTimes(1);
    window.removeEventListener(EVENEMENT_SESSION_EXPIREE, ecouteur);
  });

  it("erreur HTTP : message de l'API conservé", async () => {
    vi.stubGlobal("fetch", vi.fn(async () => new Response(JSON.stringify({ message: "Période close." }), { status: 409 })));
    await expect(requeteApi("/api/v1/sof/periodes/1/valider", { method: "POST" })).rejects.toMatchObject({
      status: 409,
      message: "Période close.",
    });
  });

  it("serveur injoignable : ErreurApi 0", async () => {
    vi.stubGlobal("fetch", vi.fn(async () => {
      throw new TypeError("Failed to fetch");
    }));
    await expect(requeteApi("/api/v1/auth/me")).rejects.toMatchObject({ status: 0 });
  });
});

describe("requeteApiBlob", () => {
  afterEach(() => vi.unstubAllGlobals());

  it("404 : message spécifique au fichier", async () => {
    vi.stubGlobal("fetch", vi.fn(async () => new Response("{}", { status: 404 })));
    await expect(requeteApiBlob("/api/v1/sof/x/telecharger")).rejects.toMatchObject({
      status: 404,
      message: "Le fichier Excel est introuvable sur le serveur.",
    });
  });
});
