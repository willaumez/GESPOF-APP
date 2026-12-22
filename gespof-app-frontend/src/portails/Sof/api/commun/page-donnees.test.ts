import { beforeEach, describe, expect, it, vi } from "vitest";
import type { QueryFunctionContext } from "@tanstack/react-query";
import { requeteApi } from "@/shared/lib/api";
import { extraireEtatsLiquidation } from "@/portails/Sof/api/depenses/depenses";
import { extraireLotDouane } from "@/portails/Sof/api/recettes/recettes-douanieres";
import { contexteDeCle } from "./contexte-requetes";
import { clesPagesDonnees } from "./keys";
import { paramRelireOracle } from "./lecture-oracle";
import { lancerActualisationPage } from "./page-donnees";
import { optionsPageDonnees } from "./queries";

vi.mock("@/shared/lib/api", async (original) => ({
  ...(await original<typeof import("@/shared/lib/api")>()),
  requeteApi: vi.fn(async () => ({})),
}));
vi.mock("@/portails/Sof/lib/requete-differee", () => ({
  requeteApiDifferee: vi.fn(async () => ({})),
}));

const requete = vi.mocked(requeteApi);
const contexte = { periodeId: 4, periode: "2022-03", debut: "2022-01-01", fin: "2022-03-31" };

describe("données de page Oracle et Actualiser", () => {
  beforeEach(() => requete.mockClear());

  it("Actualiser réutilise par défaut la lecture Oracle récente (aucun paramètre)", async () => {
    await lancerActualisationPage("execution.rap");

    expect(requete.mock.calls[0][0]).toMatch(/\/pages\/execution\.rap\/actualiser$/);
  });

  it("« Relire Oracle maintenant » ajoute relire_oracle=1 au POST existant", async () => {
    await lancerActualisationPage("execution.rap", { relireOracle: true });

    expect(requete.mock.calls[0][0]).toMatch(/\/pages\/execution\.rap\/actualiser\?relire_oracle=1$/);
    expect(requete.mock.calls[0][1]).toMatchObject({ method: "POST" });
  });

  it("la lecture des données passe le signal TanStack et les en-têtes de la période de la clé", async () => {
    const options = optionsPageDonnees(contexte, "recettes.tva.rap");
    const signal = new AbortController().signal;

    await options.queryFn?.({ signal, queryKey: options.queryKey, meta: undefined } as unknown as QueryFunctionContext<
      typeof options.queryKey
    >);

    expect(options.queryKey).toEqual(clesPagesDonnees.page(contexte, "recettes.tva.rap"));
    expect(requete.mock.calls[0][0]).toMatch(/\/pages\/recettes\.tva\.rap\/donnees$/);
    expect(requete.mock.calls[0][1]).toEqual({
      signal,
      contexteSof: { periode: "2022-03", debut: "2022-01-01", fin: "2022-03-31" },
    });
  });

  it("chaque page a sa clé (Actualiser n'invalide qu'elle) et porte la période (annulée au changement)", () => {
    expect(clesPagesDonnees.page(contexte, "execution.rap")).not.toEqual(
      clesPagesDonnees.page(contexte, "execution.depenses"),
    );
    expect(contexteDeCle(clesPagesDonnees.page(contexte, "execution.rap"))).toEqual(contexte);
  });
});

describe("pages qui lisent Oracle à l'ouverture", () => {
  beforeEach(() => requete.mockClear());

  it("relire_oracle n'est envoyé qu'à la demande (bouton Rafraîchir)", async () => {
    expect(paramRelireOracle()).toEqual({});
    expect(paramRelireOracle({ relireOracle: false })).toEqual({});
    expect(paramRelireOracle({ relireOracle: true })).toEqual({ relire_oracle: "1" });

    await extraireEtatsLiquidation("2022-01-01", "2022-03-31");
    await extraireEtatsLiquidation("2022-01-01", "2022-03-31", { relireOracle: true });

    expect(requete.mock.calls[0][0]).not.toContain("relire_oracle");
    expect(requete.mock.calls[1][0]).toContain("relire_oracle=1");
  });

  it("la relecture passe aussi par les traitements différés (lot douanier)", async () => {
    const { requeteApiDifferee } = await import("@/portails/Sof/lib/requete-differee");

    await extraireLotDouane("2022-01-01", "2022-03-31", { relireOracle: true });

    expect(vi.mocked(requeteApiDifferee).mock.calls[0][0]).toMatch(/\/extraction\/lot\?.*relire_oracle=1/);
  });
});
