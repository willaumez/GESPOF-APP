import { describe, expect, it } from "vitest";
import {
  construireContexteRequetesSof,
  contexteDeCle,
  enTetesSof,
  memeContexte,
} from "./contexte-requetes";
import { clesSrot } from "../srot/keys";
import { clesExecution } from "../execution/keys";

describe("contexte des requêtes SOF", () => {
  const mars = construireContexteRequetesSof(
    { id: 4, exercice_annee: 2022, mois: 3 },
    "2022-01-01",
    "2022-03-31",
  );

  it("construit l'en-tête de période depuis la période SROT, sinon depuis la date de fin", () => {
    expect(mars).toEqual({ periodeId: 4, periode: "2022-03", debut: "2022-01-01", fin: "2022-03-31" });
    expect(construireContexteRequetesSof(null, "2022-01-01", "2022-02-20").periode).toBe("2022-02");
    expect(construireContexteRequetesSof(null, null, null).periode).toBeNull();
  });

  it("produit les en-têtes X-SOF-* envoyés par requeteApi", () => {
    expect(enTetesSof(mars)).toEqual({ periode: "2022-03", debut: "2022-01-01", fin: "2022-03-31" });
  });

  it("retrouve le contexte dans une clé, quelle que soit sa position", () => {
    expect(contexteDeCle(clesSrot.situation(mars))).toEqual(mars);
    expect(contexteDeCle(clesExecution.onglet(mars, { onglet: "titres" }))).toEqual(mars);
    expect(contexteDeCle(["autre", mars])).toBeNull();
    expect(contexteDeCle(clesSrot.racine)).toBeNull();
  });

  it("deux périodes différentes ne partagent jamais la même clé", () => {
    const fevrier = construireContexteRequetesSof({ id: 3, exercice_annee: 2022, mois: 2 }, "2022-01-01", "2022-02-28");
    expect(memeContexte(mars, fevrier)).toBe(false);
    expect(JSON.stringify(clesSrot.situation(mars))).not.toBe(JSON.stringify(clesSrot.situation(fevrier)));
    expect(memeContexte(mars, { ...mars })).toBe(true);
  });
});
