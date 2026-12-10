import { describe, expect, it, vi } from "vitest";
import { fireEvent, render, screen } from "@testing-library/react";
import type { DonneesOracleEtat } from "@/portails/Sof/hooks/useDonneesOracle";
import { SofOraclePageChrome } from "./SofOraclePageChrome";

const suivi = vi.hoisted(() => ({ dialogImporte: false }));

vi.mock("@/portails/Sof/components/ActualiserDialog", () => {
  suivi.dialogImporte = true;
  return {
    ActualiserDialog: (props: { onRelireOracle?: () => void }) => (
      <div role="dialog">
        <button type="button" onClick={props.onRelireOracle}>
          Relire Oracle maintenant
        </button>
      </div>
    ),
  };
});

function oracle(partiel: Partial<DonneesOracleEtat>): DonneesOracleEtat {
  return {
    etat: "pret",
    enChargement: false,
    synchroEnCours: false,
    pageCode: "execution.rap",
    presets: [],
    statutGlobal: null,
    mode: "enregistre",
    progression: null,
    etapeCourante: null,
    etapes: [],
    message: null,
    blocageComptes: null,
    extraitLe: "2026-12-08T10:00:00+01:00",
    payload: { lignes: [1] },
    dialogActualiser: false,
    etatActualisation: null,
    resultatActualisation: null,
    validationEnCours: false,
    fermerDialogActualiser: vi.fn(),
    validerEnregistrement: vi.fn(),
    rafraichir: vi.fn(),
    recharger: vi.fn(),
    relireOracle: vi.fn(),
    remplacerParOracle: vi.fn(),
    ...partiel,
  };
}

describe("SofOraclePageChrome (lazy loading du dialog Actualiser)", () => {
  it("n'importe le dialog qu'au clic sur Actualiser, puis branche « Relire Oracle »", async () => {
    const etat = oracle({});
    const { rerender } = render(
      <SofOraclePageChrome oracle={etat}>
        <p>Contenu de la page</p>
      </SofOraclePageChrome>,
    );

    expect(screen.getByText("Contenu de la page")).toBeTruthy();
    expect(screen.queryByRole("dialog")).toBeNull();
    expect(suivi.dialogImporte).toBe(false);

    const ouvert = oracle({ dialogActualiser: true, etatActualisation: "A_VALIDER" });
    rerender(
      <SofOraclePageChrome oracle={ouvert}>
        <p>Contenu de la page</p>
      </SofOraclePageChrome>,
    );

    fireEvent.click(await screen.findByText("Relire Oracle maintenant"));
    expect(suivi.dialogImporte).toBe(true);
    expect(ouvert.relireOracle).toHaveBeenCalledOnce();
  });
});
