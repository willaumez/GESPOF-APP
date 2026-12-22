import type { ReactNode } from "react";
import { beforeEach, describe, expect, it, vi } from "vitest";
import { act, renderHook, waitFor } from "@testing-library/react";
import { QueryClient, QueryClientProvider } from "@tanstack/react-query";
import type { ContexteRequetesSof } from "@/portails/Sof/api/commun/contexte-requetes";
import { useExtractionAutomatique, useSuiviExtraction } from "./useExtractionMois";

const api = vi.hoisted(() => ({ requete: vi.fn() }));
vi.mock("@/shared/lib/api", async (original) => ({
  ...(await original<typeof import("@/shared/lib/api")>()),
  requeteApi: (...args: unknown[]) => api.requete(...args),
}));

const plage = (debut: string, fin: string): ContexteRequetesSof => ({ periodeId: 1, periode: fin.slice(0, 7), debut, fin });
const JANVIER = plage("2023-01-01", "2023-01-31");
const FEVRIER = plage("2023-02-01", "2023-02-28");

/** Page minimale : une extraction (`extraire`) et une base vide tant qu'elle n'a pas réussi. */
function monter(domaine: string, extraire: (c: ContexteRequetesSof) => Promise<unknown>, contexte = JANVIER, aCharger = true) {
  const client = new QueryClient();
  const wrapper = ({ children }: { children: ReactNode }) => <QueryClientProvider client={client}>{children}</QueryClientProvider>;
  return renderHook(
    (p: { contexte: ContexteRequetesSof }) => {
      const suivi = useSuiviExtraction(domaine, p.contexte);
      const raison = useExtractionAutomatique({
        domaine,
        contexte: p.contexte,
        aCharger,
        lancer: () => void suivi.executer(() => extraire(p.contexte), () => undefined),
      });
      return { ...suivi, raison };
    },
    { wrapper, initialProps: { contexte } },
  );
}
const respirer = () => act(() => new Promise((r) => setTimeout(r, 30)));

describe("extraction automatique à l'ouverture", () => {
  beforeEach(() => {
    api.requete.mockReset().mockResolvedValue({
      periodes: [1, 2].map((mois) => ({ id: mois, exercice_annee: 2023, mois, statut: "ouverte" })),
    });
  });

  it("part une seule fois quand PostgreSQL n'a rien pour un mois ouvert", async () => {
    const extraire = vi.fn(() => new Promise(() => undefined));
    const { result } = monter("a", extraire);
    await waitFor(() => expect(extraire).toHaveBeenCalledWith(JANVIER));
    await respirer();
    expect(extraire).toHaveBeenCalledTimes(1);
    expect(result.current.progression).toBe("Extraction Oracle demandée…");
  });

  it("ne part pas si des données existent ou sans le droit d'extraire", async () => {
    const extraire = vi.fn(async () => undefined);
    monter("b", extraire, JANVIER, false);
    await respirer();
    expect(extraire).not.toHaveBeenCalled();
  });

  it("ne part pas sur un mois non ouvert, ni sur une plage partielle", async () => {
    const extraire = vi.fn(async () => undefined);
    const mars = monter("c", extraire, plage("2023-03-01", "2023-03-31"));
    await waitFor(() => expect(mars.result.current.raison).toContain("Mois non ouvert"));
    const partielle = monter("c", extraire, plage("2023-01-01", "2023-02-20"));
    expect(partielle.result.current.raison).toContain("mois entiers");
    await respirer();
    expect(extraire).not.toHaveBeenCalled();
  });

  it("après un échec, montre l'erreur et n'insiste pas en revenant sur la page", async () => {
    const extraire = vi.fn(async () => {
      throw new Error("Oracle indisponible");
    });
    const premiere = monter("d", extraire);
    await waitFor(() => expect(premiere.result.current.erreur).toBe("Oracle indisponible"));
    premiere.unmount();
    monter("d", extraire);
    await respirer();
    expect(extraire).toHaveBeenCalledTimes(1);
  });

  it("attend la fin du mois précédent avant d'extraire le suivant, sans mélanger leur suivi", async () => {
    let finir: (v: unknown) => void = () => undefined;
    const extraire = vi.fn((c: ContexteRequetesSof) => (c === JANVIER ? new Promise((r) => (finir = r)) : new Promise(() => undefined)));
    const { result, rerender } = monter("e", extraire);
    await waitFor(() => expect(extraire).toHaveBeenCalledTimes(1));

    rerender({ contexte: FEVRIER });
    expect(result.current.progression).toBeNull();
    await respirer();
    expect(extraire).toHaveBeenCalledTimes(1);

    await act(async () => finir(undefined));
    await waitFor(() => expect(extraire).toHaveBeenLastCalledWith(FEVRIER));
  });
});
