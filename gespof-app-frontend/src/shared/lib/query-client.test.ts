import { describe, expect, it } from "vitest";
import { ErreurApi } from "./api";
import { creerQueryClient, doitReessayer } from "./query-client";

describe("doitReessayer", () => {
  it("ne réessaie pas une erreur client (4xx, dont délai dépassé 408)", () => {
    expect(doitReessayer(0, new ErreurApi(400, "x"))).toBe(false);
    expect(doitReessayer(0, new ErreurApi(403, "x"))).toBe(false);
    expect(doitReessayer(0, new ErreurApi(408, "x"))).toBe(false);
  });

  it("réessaie au plus 2 fois une erreur serveur ou réseau", () => {
    expect(doitReessayer(0, new ErreurApi(500, "x"))).toBe(true);
    expect(doitReessayer(1, new ErreurApi(0, "x"))).toBe(true);
    expect(doitReessayer(2, new ErreurApi(503, "x"))).toBe(false);
  });
});

describe("creerQueryClient", () => {
  it("applique les valeurs par défaut (30 s frais, 10 min en cache, pas de refetch au focus)", () => {
    const defauts = creerQueryClient().getDefaultOptions().queries;
    expect(defauts?.staleTime).toBe(30_000);
    expect(defauts?.gcTime).toBe(600_000);
    expect(defauts?.refetchOnWindowFocus).toBe(false);
  });
});
