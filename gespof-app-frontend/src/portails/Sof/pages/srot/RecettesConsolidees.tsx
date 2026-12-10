import { useEffect, useState } from "react";
import { toast } from "sonner";
import { SofRdModelArbre } from "@/portails/Sof/components/srot/SofRdModelArbre";
import {
  obtenirDrillRdModel,
  obtenirEtatRecettesRdModel,
  recalculerCumulRdModel,
  type DrillRdModel,
  type EtatRdModel,
  type ModeRdModel,
} from "@/portails/Sof/api/srot/rd-model";
import { usePeriode } from "@/portails/Sof/hooks/PeriodeContext";
import { useAuth } from "@/shared/hooks/use-auth";
import { formatMontant } from "@/shared/lib/format";
import { MONO } from "@/portails/Sof/components/SofCards";

export default function Page() {
  const { periodeSof } = usePeriode();
  const { hasAnyRole } = useAuth();
  const estChef = hasAnyRole(["CHEF_SOF"]);
  const [mode, setMode] = useState<ModeRdModel>("srot");
  const [etat, setEtat] = useState<EtatRdModel | null>(null);
  const [chargement, setChargement] = useState(true);
  const [recalc, setRecalc] = useState(false);
  const [drill, setDrill] = useState<DrillRdModel | null>(null);

  async function charger() {
    if (periodeSof?.id == null) {
      setEtat(null);
      setChargement(false);
      return;
    }
    setChargement(true);
    try {
      const { etat: e } = await obtenirEtatRecettesRdModel(periodeSof.id, mode);
      setEtat(e);
    } catch (err) {
      toast.error(err instanceof Error ? err.message : "Chargement impossible.");
      setEtat(null);
    } finally {
      setChargement(false);
    }
  }

  useEffect(() => {
    void charger();
    // eslint-disable-next-line react-hooks/exhaustive-deps -- période + mode
  }, [periodeSof?.id, mode]);

  async function onRecalculer() {
    if (!estChef) return;
    setRecalc(true);
    try {
      const { cumul } = await recalculerCumulRdModel({
        periode_id: periodeSof?.id ?? null,
        exercice: etat?.exercice,
      });
      toast.success(
        `Cumul AUTO reconstruit · ${cumul.nb_codes} codes · ${cumul.nb_cellules} cellules.`,
      );
      await charger();
    } catch (err) {
      toast.error(err instanceof Error ? err.message : "Recalcul impossible.");
    } finally {
      setRecalc(false);
    }
  }

  async function onDrill(code: string) {
    if (!code) return;
    try {
      const { drill: d } = await obtenirDrillRdModel("recettes", code, {
        periode_id: periodeSof?.id ?? null,
        mois: etat?.mois,
      });
      setDrill(d);
    } catch (err) {
      toast.error(err instanceof Error ? err.message : "Drill impossible.");
    }
  }

  return (
    <SofRdModelArbre
      titre={
        mode === "srot" ? "Recettes consolidées" : "Recettes — RD Model"
      }
      description={
        mode === "srot"
          ? "SROT consolidé (§8.1) : AUTO + MANUEL + ajustements. Cliquez un code pour le drill."
          : "RD Model (§6.6) : AUTO + MANUEL. Totaux via composition signée."
      }
      remplace={
        mode === "srot"
          ? "RD Synthèse Analyse · Recettes · srot-recettes"
          : "RD Model › Recettes"
      }
      etat={etat}
      chargement={chargement}
      mode={mode}
      onMode={setMode}
      estChef={estChef}
      recalc={recalc}
      onRecalculer={() => void onRecalculer()}
      onDrill={(code) => void onDrill(code)}
      drill={
        drill ? (
          <div
            className="fixed inset-0 z-50 flex items-center justify-center bg-black/30 p-4"
            onClick={() => setDrill(null)}
            onKeyDown={(e) => e.key === "Escape" && setDrill(null)}
            role="presentation"
          >
            <div
              className="w-full max-w-md rounded-[12px] border border-[#e2e8f0] bg-white p-5 shadow-lg"
              onClick={(e) => e.stopPropagation()}
              role="dialog"
              aria-modal
            >
              <h3 className="text-[15px] font-semibold text-[#0f172a]">
                Drill · {drill.code}
              </h3>
              <p className="mt-1 text-[12.5px] text-[#64748b]">
                Mois {drill.mois} · exercice {drill.exercice}
                {drill.ligne_rd != null ? ` · L${drill.ligne_rd}` : ""}
              </p>
              <dl className="mt-4 space-y-2 text-[13px]">
                {(
                  [
                    ["AUTO", drill.parts.AUTO],
                    ["MANUEL", drill.parts.MANUEL],
                    ["AJUSTEMENT", drill.parts.AJUSTEMENT],
                  ] as const
                ).map(([k, v]) => (
                  <div key={k} className="flex justify-between gap-4">
                    <dt className="text-[#64748b]">{k}</dt>
                    <dd style={{ fontFamily: MONO }}>
                      {formatMontant(Number(v))}
                    </dd>
                  </div>
                ))}
                <div className="flex justify-between gap-4 border-t border-[#e2e8f0] pt-2 font-semibold">
                  <dt>Total</dt>
                  <dd style={{ fontFamily: MONO }}>
                    {formatMontant(Number(drill.total))}
                  </dd>
                </div>
              </dl>
              <button
                type="button"
                className="mt-4 h-9 w-full rounded-[8px] border border-[#e2e8f0] text-sm font-medium text-[#334155]"
                onClick={() => setDrill(null)}
              >
                Fermer
              </button>
            </div>
          </div>
        ) : null
      }
    />
  );
}
