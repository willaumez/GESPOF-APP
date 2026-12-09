import { lazy, Suspense, type ReactNode } from "react";
import type { DonneesOracleEtat } from "@/portails/Sof/hooks/useDonneesOracle";

/**
 * Chargé au premier clic sur Actualiser (lazy loading) : le tableau de comparaison et ses
 * onglets ne pèsent pas sur l'ouverture des pages.
 */
const ActualiserDialog = lazy(() =>
  import("@/portails/Sof/components/ActualiserDialog").then((m) => ({ default: m.ActualiserDialog })),
);

/**
 * Dialog Actualiser + bandeau état vide (snapshot PG absent).
 */
export function SofOraclePageChrome({
  oracle,
  children,
  emptyAction,
}: {
  oracle: DonneesOracleEtat;
  children: ReactNode;
  emptyAction?: ReactNode;
}) {
  return (
    <>
      {oracle.dialogActualiser ? (
        <Suspense fallback={null}>
          <ActualiserDialog
            open={oracle.dialogActualiser}
            onDismiss={oracle.fermerDialogActualiser}
            pourcentage={oracle.progression?.pourcentage ?? oracle.progression?.actuel ?? 0}
            etape={oracle.etapeCourante}
            message={oracle.message}
            etapes={oracle.etapes}
            etat={oracle.etatActualisation}
            resultat={oracle.resultatActualisation}
            pageCode={oracle.pageCode}
            validationEnCours={oracle.validationEnCours}
            onValider={oracle.validerEnregistrement}
            onActualiser={() => oracle.recharger()}
            onRelireOracle={() => oracle.relireOracle()}
            extraitLe={oracle.extraitLe}
            actualiserEnCours={oracle.enChargement}
          />
        </Suspense>
      ) : null}
      {oracle.etat === "vide" && (
        <div className="rounded-[10px] border border-dashed border-[#cbd5e1] bg-[#f8fafc] px-5 py-8 text-center">
          <p className="text-[14px] font-medium text-[#0f172a]">
            Aucune donnée enregistrée pour cette plage
          </p>
          <p className="mt-1 text-[12.5px] text-[#64748b]">
            {oracle.message ??
              "Cliquez sur Actualiser pour charger les imports, puis validez l’enregistrement."}
          </p>
          {emptyAction ? (
            <div className="mt-4 flex justify-center">{emptyAction}</div>
          ) : (
            <div className="mt-4 flex justify-center">
              <button
                type="button"
                onClick={() => oracle.recharger()}
                className="inline-flex h-9 items-center rounded-md px-3.5 text-[13px] font-semibold text-white"
                style={{
                  background: "linear-gradient(180deg, #2a7f62 0%, #1e6650 100%)",
                }}
              >
                Actualiser
              </button>
            </div>
          )}
        </div>
      )}
      {oracle.etat !== "vide" ? children : null}
    </>
  );
}
