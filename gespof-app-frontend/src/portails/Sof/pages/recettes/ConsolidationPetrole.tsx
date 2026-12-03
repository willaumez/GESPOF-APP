import { useCallback, useState } from "react";
import { Link, useNavigate } from "react-router-dom";
import { Loader2, RefreshCw } from "lucide-react";
import { toast } from "sonner";
import { SofPageHeader } from "@/portails/Sof/components/layout/SofPageHeader";
import { SofOraclePageChrome } from "@/portails/Sof/components/SofOraclePageChrome";
import { SofUniteSeg } from "@/portails/Sof/components/SofUniteSeg";
import { OracleChargement } from "@/portails/Sof/components/OracleChargement";
import {
  obtenirConsolidation,
  type ConsolidationPage,
} from "@/portails/Sof/api/recettes-petrolieres-pages";
import { sofPageEnChargement, useDonneesOracle } from "@/portails/Sof/hooks/useDonneesOracle";
import { usePeriode } from "@/portails/Sof/hooks/PeriodeContext";
import {
  formaterSelonUnite,
  type UniteMontant,
} from "@/portails/Sof/lib/unite-montant";

const SOF_VERT = "#2a7f62";
const PRESETS_PETROLE = ["ig-petrole-comptes", "ig-petrole-1812-201"];

export default function ConsolidationPetrole() {
  const navigate = useNavigate();
  const { periodeSof } = usePeriode();
  const periodeId = periodeSof?.id ?? null;

  const [unite, setUnite] = useState<UniteMontant>("M");
  const [data, setData] = useState<ConsolidationPage | null>(null);
  const [chargement, setChargement] = useState(true);
  const [enCours, setEnCours] = useState(false);

  const recharger = useCallback(async () => {
    if (periodeId == null) {
      setData(null);
      setChargement(false);
      return;
    }
    setChargement(true);
    try {
      setData(await obtenirConsolidation(periodeId));
    } catch (e) {
      toast.error(e instanceof Error ? e.message : "Chargement impossible.");
    } finally {
      setChargement(false);
    }
  }, [periodeId]);

  const oracle = useDonneesOracle(
    PRESETS_PETROLE,
    async (payload) => {
      if (payload === null) {
        setData(null);
        setChargement(false);
        return;
      }
      await recharger();
    },
    { pageCode: "recettes.petrole.consolidation" },
  );
  const enChargementPage = sofPageEnChargement(
    oracle.enChargement,
    chargement,
    data != null,
  );

  const moisLibelle = periodeSof?.mois_libelle
    ? periodeSof.mois_libelle.charAt(0).toUpperCase() +
      periodeSof.mois_libelle.slice(1)
    : "Mois";

  async function lancerRecalcul() {
    if (periodeId == null) return;
    setEnCours(true);
    try {
      const res = await obtenirConsolidation(periodeId);
      setData(res);
      const auto = (res as ConsolidationPage & { nb_auto_qualifiees?: number })
        .nb_auto_qualifiees;
      toast.success(
        typeof auto === "number" && auto > 0
          ? `Consolidation à jour · ${auto} type(s) auto via OP BEAC.`
          : "Consolidation à jour.",
      );
    } catch (e) {
      toast.error(e instanceof Error ? e.message : "Actualisation impossible.");
    } finally {
      setEnCours(false);
    }
  }

  const lignes = data?.lignes ?? [];
  const alertes = data?.alertes ?? [];

  return (
    <div className="flex flex-col gap-[18px]">
      <SofPageHeader
        onRecharger={() => oracle.recharger()}
        rechargementEnCours={oracle.enChargement}
        synchroEnCours={oracle.synchroEnCours}
        extraitLe={oracle.extraitLe}
        messageSync={oracle.message}
        title="Consolidation par type"
        description="Montants pétroliers par type — calculés automatiquement (imports, match OP BEAC, qualifications)."
        actions={
          <div className="flex flex-wrap gap-2">
            <Link
              to="/sof/recettes/petrolieres/transferts"
              className="inline-flex h-[38px] items-center rounded-md border border-[#cbd5e1] bg-white px-3.5 text-[13.5px] font-semibold text-[#0f172a] hover:brightness-95"
            >
              Qualification
            </Link>
            <button
              type="button"
              onClick={() => void lancerRecalcul()}
              disabled={enCours || periodeId == null}
              title="Rafraîchir (déjà automatique à l’ouverture)"
              className="inline-flex h-[38px] cursor-pointer items-center gap-2 rounded-md border px-3.5 text-[13.5px] font-semibold text-white"
              style={{ background: SOF_VERT, borderColor: SOF_VERT }}
            >
              {enCours ? (
                <Loader2 size={16} className="animate-spin" />
              ) : (
                <RefreshCw size={16} />
              )}
              Actualiser
            </button>
          </div>
        }
        onImporter={() => navigate("/sof/imports/extractions")}
        importDisabled={oracle.enChargement}
      />

      <SofOraclePageChrome oracle={oracle}>
        <div
          className="flex flex-wrap items-end gap-3 rounded-lg border border-[#e2e8f0] bg-white"
          style={{ padding: "12px 14px" }}
        >
          <p className="text-[13px] text-[#64748b]">
            Période topbar
            {moisLibelle !== "Mois" ? ` · ${moisLibelle}` : ""}
            {periodeSof?.exercice_annee ? ` ${periodeSof.exercice_annee}` : ""}
          </p>
          <span className="flex-1" />
          <SofUniteSeg value={unite} onChange={setUnite} />
        </div>

        <section className="min-w-0 overflow-hidden rounded-lg border border-[#e2e8f0] bg-white">
          <div
            className="border-b border-[#e2e8f0]"
            style={{ padding: "12px 16px" }}
          >
            <span className="text-[15px] font-semibold text-[#0f172a]">
              Consolidation par type
            </span>
            <p className="text-[12.5px] text-[#64748b]">
              Origine AUTO · tables ligne_flechee / montant_mensuel
            </p>
          </div>
          {enChargementPage ? (
            <OracleChargement progression={oracle.progression} />
          ) : (
            <div className="overflow-x-auto">
              <div style={{ minWidth: 480 }}>
                <div
                  className="grid border-b border-[#e2e8f0] bg-[#f8fafc]"
                  style={{ gridTemplateColumns: "minmax(220px, 2fr) 180px" }}
                >
                  <div className="px-2.5 py-[9px] text-[11px] font-semibold tracking-[0.05em] text-[#64748b] uppercase">
                    Type
                  </div>
                  <div className="px-2.5 py-[9px] text-right text-[11px] font-semibold tracking-[0.05em] text-[#64748b] uppercase">
                    Montant
                  </div>
                </div>
                {lignes.map((l) => (
                  <div
                    key={l.type}
                    className="grid min-h-[42px] border-b border-[#eef2f4] text-[13px]"
                    style={{ gridTemplateColumns: "minmax(220px, 2fr) 180px" }}
                  >
                    <div className="flex items-center px-2.5 py-1.5 font-medium">
                      {l.type_libelle}
                    </div>
                    <div
                      className="flex items-center justify-end px-2.5 py-1.5"
                      style={{
                        fontFamily: '"IBM Plex Mono", ui-monospace, monospace',
                      }}
                    >
                      {formaterSelonUnite(l.montant, unite)}
                    </div>
                  </div>
                ))}
                <div
                  className="grid min-h-[44px] border-t border-[#e2e8f0] bg-[#f8fafc] text-[13px] font-semibold"
                  style={{ gridTemplateColumns: "minmax(220px, 2fr) 180px" }}
                >
                  <div className="flex items-center px-2.5 py-1.5">Total</div>
                  <div
                    className="flex items-center justify-end px-2.5 py-1.5"
                    style={{
                      fontFamily: '"IBM Plex Mono", ui-monospace, monospace',
                    }}
                  >
                    {formaterSelonUnite(data?.total ?? "0", unite)}
                  </div>
                </div>
              </div>
            </div>
          )}
        </section>

        <section className="min-w-0 overflow-hidden rounded-lg border border-[#e2e8f0] bg-white">
          <div
            className="border-b border-[#e2e8f0]"
            style={{ padding: "12px 16px" }}
          >
            <span className="text-[15px] font-semibold text-[#0f172a]">
              Alertes
            </span>
            <p className="text-[12.5px] text-[#64748b]">
              Doublons et montants sans justificatif
            </p>
          </div>
          {alertes.length === 0 ? (
            <div className="px-4 py-5 text-[13.5px] text-[#64748b]">
              Aucune alerte.
            </div>
          ) : (
            <ul className="divide-y divide-[#eef2f4]">
              {alertes.map((a, i) => (
                <li
                  key={`${a.ig_operation_id}-${i}`}
                  className="flex flex-wrap items-start justify-between gap-3 px-4 py-3"
                >
                  <div>
                    <div className="text-[13.5px] font-semibold text-[#0f172a]">
                      {a.titre}
                    </div>
                    <div className="text-[12.5px] text-[#64748b]">{a.detail}</div>
                  </div>
                  <span
                    className="inline-flex h-[22px] items-center rounded-full px-2 text-[11.5px] font-semibold"
                    style={{ background: "#ffe4e6", color: "#be123c" }}
                  >
                    À traiter
                  </span>
                </li>
              ))}
            </ul>
          )}
        </section>
      </SofOraclePageChrome>
    </div>
  );
}