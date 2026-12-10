import { useEffect, useState } from "react";
import { Loader2, RefreshCw } from "lucide-react";
import { toast } from "sonner";
import { SofEtatTablePage } from "@/portails/Sof/components/SofEtatTablePage";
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

  const lignes =
    etat?.lignes.map((l) => {
      const type = (l.type ?? "").toUpperCase();
      const section =
        type === "TOTAL" || type === "AGREGAT" || l.niveau === 0;
      const codeDrill =
        l.code_synthetique || !l.drill ? "" : (l.code_source || l.code);
      return {
        code: l.code,
        libelle: l.libelle,
        mois: Number(l.mois) || 0,
        cumul: Number(l.cumul) || 0,
        _niveau: l.niveau,
        _fw: section || type === "TITRE" ? 1 : 0,
        _code: codeDrill,
      };
    }) ?? [];

  return (
    <>
      <SofEtatTablePage
        config={{
          chargement: chargement && !etat,
          titre:
            mode === "srot"
              ? "Recettes consolidées"
              : "Recettes — RD Model",
          description:
            mode === "srot"
              ? "SROT consolidé (§8.1) : AUTO + MANUEL + ajustements. Cliquez un code pour le drill."
              : "RD Model (§6.6) : AUTO + MANUEL. Totaux via composition signée.",
          remplace:
            mode === "srot"
              ? "RD Synthèse Analyse · Recettes · srot-recettes"
              : "RD Model › Recettes",
          colonnes: [
            { key: "code", label: "Code", mono: true, width: "80px" },
            { key: "libelle", label: "Rubrique" },
            { key: "mois", label: "Mois", align: "r", montant: true },
            { key: "cumul", label: "Cumul", align: "r", montant: true },
          ],
          lignes,
          totalKeys: ["mois", "cumul"],
          sousTitre: etat
            ? `Exercice ${etat.exercice} · mois ${etat.mois} · ${etat.origine} · FCFA · ${etat.lignes.length} lignes`
            : undefined,
          actionsExtra: (
            <div className="flex flex-wrap items-center gap-2">
              <div className="inline-flex h-10 overflow-hidden rounded-[10px] border border-[#e2e8f0]">
                <button
                  type="button"
                  onClick={() => setMode("auto")}
                  className="px-3 text-sm font-medium"
                  style={{
                    background: mode === "auto" ? "#2a7f62" : "#fff",
                    color: mode === "auto" ? "#fff" : "#334155",
                  }}
                >
                  RD Model
                </button>
                <button
                  type="button"
                  onClick={() => setMode("srot")}
                  className="px-3 text-sm font-medium"
                  style={{
                    background: mode === "srot" ? "#2a7f62" : "#fff",
                    color: mode === "srot" ? "#fff" : "#334155",
                  }}
                >
                  Synthèse
                </button>
              </div>
              {estChef ? (
                <button
                  type="button"
                  disabled={recalc}
                  onClick={() => void onRecalculer()}
                  className="inline-flex h-10 items-center gap-1.5 rounded-[10px] border border-[#e2e8f0] bg-white px-3.5 text-sm font-medium text-[#334155] disabled:opacity-50"
                >
                  {recalc ? (
                    <Loader2 className="size-4 animate-spin" />
                  ) : (
                    <RefreshCw className="size-4" />
                  )}
                  Recalculer AUTO
                </button>
              ) : null}
            </div>
          ),
          onRowClick: (row) => {
            const code = String(row._code ?? "");
            if (code) void onDrill(code);
          },
        }}
      />

      {drill ? (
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
      ) : null}
    </>
  );
}
