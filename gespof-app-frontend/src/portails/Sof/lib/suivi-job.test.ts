import { afterEach, beforeEach, describe, expect, it, vi } from "vitest";
import {
  estAnnulation,
  estProductionTerminee,
  libelleProgression,
  suivreJob,
} from "./suivi-job";

type Job = { etat_job: string; progression: number; message_job?: string | null };

function lecteur(etats: Job[]) {
  let i = 0;
  return vi.fn(async () => etats[Math.min(i++, etats.length - 1)]);
}

describe("suivreJob", () => {
  beforeEach(() => {
    vi.useFakeTimers();
  });
  afterEach(() => {
    vi.useRealTimers();
  });

  it("interroge jusqu'à l'état terminal et notifie chaque progression", async () => {
    const lire = lecteur([
      { etat_job: "EN_COURS", progression: 2 },
      { etat_job: "EN_COURS", progression: 55 },
      { etat_job: "OK", progression: 100 },
    ]);
    const surProgression = vi.fn();

    const promesse = suivreJob({ lire, estTermine: estProductionTerminee, surProgression, intervalleMs: 2500 });
    await vi.advanceTimersByTimeAsync(5000);

    await expect(promesse).resolves.toMatchObject({ etat_job: "OK" });
    expect(lire).toHaveBeenCalledTimes(3);
    expect(surProgression.mock.calls.map((c) => (c[0] as Job).progression)).toEqual([2, 55, 100]);
  });

  it("respecte l'intervalle : pas de nouvelle lecture avant 2,5 s", async () => {
    const lire = lecteur([{ etat_job: "EN_COURS", progression: 10 }]);
    void suivreJob({ lire, estTermine: estProductionTerminee, intervalleMs: 2500 }).catch(() => {});

    await vi.advanceTimersByTimeAsync(2400);
    expect(lire).toHaveBeenCalledTimes(1);
    await vi.advanceTimersByTimeAsync(200);
    expect(lire).toHaveBeenCalledTimes(2);
  });

  it("tolère des échecs réseau passagers", async () => {
    let n = 0;
    const lire = vi.fn(async (): Promise<Job> => {
      n += 1;
      if (n <= 2) throw new Error("Serveur inaccessible");
      return { etat_job: "ERREUR", progression: 100 };
    });

    const promesse = suivreJob({ lire, estTermine: estProductionTerminee, intervalleMs: 1000 });
    await vi.advanceTimersByTimeAsync(3000);

    await expect(promesse).resolves.toMatchObject({ etat_job: "ERREUR" });
  });

  it("abandonne après 4 échecs réseau consécutifs", async () => {
    const lire = vi.fn(async (): Promise<Job> => {
      throw new Error("Serveur inaccessible");
    });

    const promesse = suivreJob({ lire, estTermine: estProductionTerminee, intervalleMs: 1000 });
    const verification = expect(promesse).rejects.toThrow("Serveur inaccessible");
    await vi.advanceTimersByTimeAsync(5000);
    await verification;
    expect(lire).toHaveBeenCalledTimes(4);
  });

  it("s'arrête sur annulation (démontage de la page) avec une AbortError", async () => {
    const lire = lecteur([{ etat_job: "EN_COURS", progression: 10 }]);
    const controleur = new AbortController();

    const promesse = suivreJob({ lire, estTermine: estProductionTerminee, signal: controleur.signal });
    const verification = promesse.then(
      () => "résolu",
      (e: unknown) => (estAnnulation(e) ? "annulé" : "autre erreur"),
    );
    await vi.advanceTimersByTimeAsync(100);
    controleur.abort();
    await vi.advanceTimersByTimeAsync(100);

    await expect(verification).resolves.toBe("annulé");
    expect(lire).toHaveBeenCalledTimes(1);
  });

  it("rend la main après le délai maximal sans bloquer l'interface", async () => {
    const lire = lecteur([{ etat_job: "EN_COURS", progression: 10 }]);

    const promesse = suivreJob({ lire, estTermine: estProductionTerminee, intervalleMs: 1000, delaiMaxMs: 3000 });
    const verification = expect(promesse).rejects.toThrow(/continue sur le serveur/);
    await vi.advanceTimersByTimeAsync(5000);
    await verification;
  });
});

describe("libelleProgression", () => {
  it("affiche le message du job et le pourcentage", () => {
    expect(libelleProgression({ etat_job: "EN_COURS", progression: 42.4, message_job: "Export Excel…" })).toBe(
      "Export Excel… (42 %)",
    );
    expect(libelleProgression({ etat_job: "EN_COURS", progression: 0, message_job: null })).toBe(
      "Traitement en cours… (0 %)",
    );
  });
});
