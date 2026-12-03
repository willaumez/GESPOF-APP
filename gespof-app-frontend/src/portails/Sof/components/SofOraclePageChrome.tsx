import type { ReactNode } from "react";
import { ActualiserDialog } from "@/portails/Sof/components/ActualiserDialog";
import type { DonneesOracleEtat } from "@/portails/Sof/hooks/useDonneesOracle";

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
        extraitLe={oracle.extraitLe}
        actualiserEnCours={oracle.enChargement || oracle.synchroEnCours}
      />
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
