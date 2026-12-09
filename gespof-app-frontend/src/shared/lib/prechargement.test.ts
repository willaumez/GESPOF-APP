import { describe, expect, it, vi } from "vitest";
import { enregistrerPrechargement, precharger } from "./prechargement";

describe("préchargement au survol", () => {
  it("appelle tous les préchargeurs du chemin (code + données), barre finale ignorée", () => {
    const code = vi.fn();
    const donnees = vi.fn(async () => {});
    const d1 = enregistrerPrechargement("/sof/srot/situation", code);
    const d2 = enregistrerPrechargement("/sof/srot/situation", donnees);

    precharger("/sof/srot/situation/");

    expect(code).toHaveBeenCalledTimes(1);
    expect(donnees).toHaveBeenCalledTimes(1);
    d1();
    d2();
  });

  it("désinscription : plus rien n'est appelé", () => {
    const p = vi.fn();
    const desinscrire = enregistrerPrechargement("/sof", p);
    desinscrire();

    precharger("/sof");
    expect(p).not.toHaveBeenCalled();
  });

  it("une erreur de préchargement est ignorée", () => {
    const d1 = enregistrerPrechargement("/sof/execution/depenses", () => {
      throw new Error("x");
    });
    const d2 = enregistrerPrechargement("/sof/execution/depenses", async () => {
      throw new Error("y");
    });

    expect(() => precharger("/sof/execution/depenses")).not.toThrow();
    d1();
    d2();
  });
});
