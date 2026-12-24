import { afterEach, beforeEach, describe, expect, it, vi } from "vitest";
import { cleanup, fireEvent, render, screen, waitFor, within } from "@testing-library/react";
import { QueryClient, QueryClientProvider } from "@tanstack/react-query";
import { ErreurApi } from "@/shared/lib/api";
import type { ElementChargement, SuiviChargements as Suivi } from "@/portails/Sof/api/commun/suivi-chargements";
import SuiviChargements from "./SuiviChargements";

const api = vi.hoisted(() => ({ requete: vi.fn() }));
const auth = vi.hoisted(() => ({ chef: true }));
vi.mock("@/shared/hooks/use-auth", () => ({ useAuth: () => ({ hasAnyRole: () => auth.chef }) }));
const periode = vi.hoisted(() => ({ dateDebutIso: "2023-02-01", dateFinIso: "2023-02-28" }));
vi.mock("@/portails/Sof/hooks/PeriodeContext", () => ({ usePeriode: () => ({ ...periode }) }));
vi.mock("@/shared/lib/api", async (original) => ({
  ...(await original<typeof import("@/shared/lib/api")>()),
  requeteApi: (...args: unknown[]) => api.requete(...args),
}));

const element = (id: string, plus: Partial<ElementChargement>): ElementChargement => ({
  id,
  type: "page",
  code: id,
  libelle: `Chargement ${id}`,
  debut: "2023-02-01",
  fin: "2023-02-28",
  etat: "OK",
  depuis: null,
  termine_le: "2026-12-21T09:00:00+01:00",
  duree_secondes: 75,
  progression: null,
  message: null,
  ...plus,
});

const suivi: Suivi = {
  maintenant: "2026-12-21T10:57:00+01:00",
  cycle: { actif: true, motif: null, dernier: "2026-12-21T09:55:00+01:00", prochain: "2026-12-21T10:25:00+01:00", intervalle_secondes: 1800, sessions: 1 },
  files: [
    { code: "sof_prechargement", libelle: "Préchargement", en_attente: 1, en_cours: 0, differes: 0, plus_ancien: "2026-12-21T09:55:32+01:00", worker: "absent" },
    { code: "sof_long", libelle: "Traitements", en_attente: 0, en_cours: 0, differes: 0, plus_ancien: null, worker: "repos" },
  ],
  elements: [element("a", {}), element("b", { etat: "EN_ATTENTE", termine_le: null }), element("c", { etat: "ERREUR", message: "ORA-12170" })],
};

function rendre() {
  render(
    <QueryClientProvider client={new QueryClient()}>
      <SuiviChargements />
    </QueryClientProvider>,
  );
}
const icone = () => screen.findByRole("button", { name: /1 en attente, 1 en erreur/ });

describe("SuiviChargements (outil de développement)", () => {
  beforeEach(() => {
    localStorage.clear();
    auth.chef = true;
    api.requete.mockReset().mockResolvedValue(suivi);
  });
  afterEach(() => cleanup());

  it("ouvre la liste des chargements, erreurs d'abord, et signale le worker absent", async () => {
    rendre();
    fireEvent.click(await icone());
    const dialogue = await screen.findByRole("dialog", { name: "Chargements en arrière-plan" });

    const lignes = () => within(dialogue).getAllByRole("row").slice(1).map((r) => r.querySelector("td")!.textContent);
    expect(lignes()).toEqual(["Erreur", "En attente", "Terminé"]);
    expect(within(dialogue).getByText("ORA-12170")).toBeTruthy();
    expect(within(dialogue).getAllByText("1 min 15 s").length).toBeGreaterThan(0);
    expect(within(dialogue).getByText("Aucun worker n’écoute cette file")).toBeTruthy();
    expect(within(dialogue).getByText(/en retard/)).toBeTruthy();

    fireEvent.click(within(dialogue).getByRole("button", { name: "En attente 1" }));
    expect(lignes()).toEqual(["En attente"]);
  });

  it("vide l'historique, et n'annule tout qu'après confirmation", async () => {
    const actions = () => api.requete.mock.calls.filter(([, o]) => (o as { method?: string })?.method === "POST").map(([u]) => String(u));
    api.requete.mockImplementation(async (url: string, o?: { method?: string }) =>
      o?.method !== "POST" ? suivi : { ...suivi, elements: url.endsWith("/annuler") ? [] : [suivi.elements[1]] },
    );
    rendre();
    fireEvent.click(await icone());
    fireEvent.click(await screen.findByRole("button", { name: "Vider l’historique" }));
    await waitFor(() => expect(screen.queryByText("Chargement a")).toBeNull());
    expect(screen.getByText("Chargement b")).toBeTruthy();

    fireEvent.click(screen.getByRole("button", { name: "Tout annuler" }));
    expect(actions()).toHaveLength(1);
    fireEvent.click(screen.getByRole("button", { name: "Oui, tout annuler" }));
    await waitFor(() => expect(screen.queryByText("Chargement b")).toBeNull());
    expect(actions()).toEqual(["/api/v1/dev/sof/chargements/historique/vider", "/api/v1/dev/sof/chargements/annuler"]);
  });

  it("un agent ne voit pas les actions", async () => {
    auth.chef = false;
    rendre();
    fireEvent.click(await icone());
    await screen.findByRole("dialog");
    expect(screen.queryByRole("button", { name: "Tout annuler" })).toBeNull();
  });

  it("suit la période affichée, et montre toutes les périodes à la demande", async () => {
    api.requete.mockResolvedValue({ ...suivi, elements: [...suivi.elements, element("janvier", { debut: "2023-01-01", fin: "2023-01-31" })] });
    const client = new QueryClient();
    const vue = () => (
      <QueryClientProvider client={client}>
        <SuiviChargements />
      </QueryClientProvider>
    );
    const { rerender } = render(vue());
    fireEvent.click(await icone());
    expect(screen.queryByText("Chargement janvier")).toBeNull();
    expect(screen.getByText("2 sur 3 chargés")).toBeTruthy();

    Object.assign(periode, { dateDebutIso: "2023-01-01", dateFinIso: "2023-01-31" });
    rerender(vue());
    expect(screen.getByText("Chargement janvier")).toBeTruthy();
    expect(screen.queryByText("Chargement b")).toBeNull();

    fireEvent.click(screen.getByRole("button", { name: "Toutes les périodes" }));
    expect(screen.getByText("Chargement b")).toBeTruthy();
    Object.assign(periode, { dateDebutIso: "2023-02-01", dateFinIso: "2023-02-28" });
  });

  it("se déplace, retient sa position, et un déplacement n'ouvre pas le dialogue", async () => {
    rendre();
    const bouton = await icone();
    const depart = { x: parseInt(bouton.style.left, 10), y: parseInt(bouton.style.top, 10) };

    fireEvent.pointerDown(bouton, { button: 0, clientX: 500, clientY: 500 });
    fireEvent.pointerMove(bouton, { clientX: 400, clientY: 350 });
    fireEvent.pointerUp(bouton, { clientX: 400, clientY: 350 });
    fireEvent.click(bouton);

    expect([bouton.style.left, bouton.style.top]).toEqual([`${depart.x - 100}px`, `${depart.y - 150}px`]);
    expect(screen.queryByRole("dialog")).toBeNull();

    cleanup();
    rendre();
    expect((await icone()).style.left).toBe(`${depart.x - 100}px`);
  });

  it("reste dans l'écran", async () => {
    rendre();
    const bouton = await icone();
    fireEvent.pointerDown(bouton, { button: 0, clientX: 500, clientY: 500 });
    fireEvent.pointerMove(bouton, { clientX: -5000, clientY: -5000 });
    expect([bouton.style.left, bouton.style.top]).toEqual(["8px", "8px"]);
  });

  it("disparaît quand le serveur n'est pas en environnement de développement", async () => {
    api.requete.mockRejectedValue(new ErreurApi(404, "Introuvable"));
    rendre();
    await vi.waitFor(() => expect(screen.queryByRole("button")).toBeNull());
  });
});
