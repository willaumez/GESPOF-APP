import { useCallback, useEffect, useMemo, useState } from "react";
import { Link } from "react-router-dom";
import { ArrowRight, Loader2, RefreshCw, Search, TriangleAlert } from "lucide-react";
import { toast } from "sonner";
import { recalculerDepensesAutomatisees } from "@/portails/Sof/api/depenses/depenses-automatisees";
import {
  lireDomainesFlechage,
  lireImpactFlechage,
} from "@/portails/Sof/api/referentiels/regles-flechage";
import { SofPageHeader } from "@/portails/Sof/components/layout/SofPageHeader";
import { SofChargement } from "@/portails/Sof/components/SofTableChargement";
import { usePeriode } from "@/portails/Sof/hooks/PeriodeContext";
import type {
  DomainesFlechageVue,
  ImpactFlechageVue,
  OngletFlechageCode,
  ResultatTestFlechage,
  TableDecisionVue,
} from "@/portails/Sof/types/regles-flechage.interface";
import { useAuth } from "@/shared/hooks/use-auth";
import { cn } from "@/shared/lib/utils";
import { cheminEditeurTable, DialogCouverture, DialogModifierRegles } from "./regles-flechage/DialogsFlechage";
import { formaterDate, libelleEtape, reglesRetenues } from "./regles-flechage/format";
import { TableRegles } from "./regles-flechage/TableRegles";
import { TesteurFlechage } from "./regles-flechage/TesteurFlechage";

const MONO = '"IBM Plex Mono", ui-monospace, monospace';
const BOUTON =
  "inline-flex h-[38px] items-center gap-2 rounded-md border border-[#cbd5e1] bg-white px-3.5 text-[13.5px] font-semibold text-[#0f172a]";

/**
 * Règles de fléchage : tables de décision en base (PostgreSQL), versionnées, lues à la fin du
 * mois de la période de la barre du haut. Modification par brouillon, non-régression puis
 * publication (Chef SOF), dans l'éditeur des référentiels paramétrables.
 */
export default function ReglesFlechage() {
  const { hasAnyRole } = useAuth();
  const estChef = hasAnyRole(["CHEF_SOF"]);
  const { periodeSof } = usePeriode();
  const periodeId = periodeSof?.id ?? undefined;

  const [onglet, setOnglet] = useState<OngletFlechageCode>("corr");
  const [sensCorr, setSensCorr] = useState<"recette" | "depense">("depense");
  const [recherche, setRecherche] = useState("");
  const [vue, setVue] = useState<DomainesFlechageVue | null>(null);
  const [chargement, setChargement] = useState(true);
  const [resultat, setResultat] = useState<ResultatTestFlechage | null>(null);
  const [couvertureOuverte, setCouvertureOuverte] = useState(false);
  const [modifierOuvert, setModifierOuvert] = useState(false);
  const [impact, setImpact] = useState<ImpactFlechageVue | null>(null);
  const [recalcul, setRecalcul] = useState(false);

  useEffect(() => {
    const controleur = new AbortController();
    setChargement(true);
    lireDomainesFlechage({ periodeId }, { signal: controleur.signal })
      .then(setVue)
      .catch((e) => {
        if (!controleur.signal.aborted) {
          toast.error(e instanceof Error ? e.message : "Règles de fléchage indisponibles.");
        }
      })
      .finally(() => {
        if (!controleur.signal.aborted) setChargement(false);
      });
    return () => controleur.abort();
  }, [periodeId]);

  const chargerImpact = useCallback((signal?: AbortSignal) => {
    lireImpactFlechage(undefined, { signal })
      .then(setImpact)
      .catch(() => setImpact(null));
  }, []);

  useEffect(() => {
    const controleur = new AbortController();
    chargerImpact(controleur.signal);
    return () => controleur.abort();
  }, [chargerImpact]);

  const ongletVue = vue?.domaines.find((d) => d.onglet === onglet) ?? null;
  const chaines = useMemo(() => {
    if (!ongletVue) return [];
    if (onglet !== "corr") return ongletVue.chaines;
    const domaine = sensCorr === "recette" ? "corresp_recette" : "corresp_depense";
    return ongletVue.chaines.filter((c) => c.domaine === domaine);
  }, [ongletVue, onglet, sensCorr]);
  const tablesParCode = useMemo(() => {
    const m = new Map<string, TableDecisionVue>();
    for (const t of ongletVue?.tables ?? []) m.set(t.code, t);
    return m;
  }, [ongletVue]);
  const tablesAffichees = useMemo(
    () =>
      chaines
        .flatMap((c) => c.etapes.map((e) => tablesParCode.get(e.table)))
        .filter((t, i, liste): t is TableDecisionVue => !!t && liste.indexOf(t) === i),
    [chaines, tablesParCode],
  );

  const nomenclature = chaines[0]?.nomenclature ?? "depenses";
  const libelleCode = useCallback(
    (code: string) => vue?.libelles_codes[nomenclature]?.[code],
    [vue, nomenclature],
  );
  const retenues = useMemo(() => reglesRetenues(resultat?.trace ?? []), [resultat]);
  const dateReference = vue?.date ?? new Date().toISOString().slice(0, 10);

  async function recalculer() {
    if (!impact) return;
    const travaux = impact.periodes.flatMap((p) =>
      p.pages
        .filter((pg) => pg.page !== null)
        .map((pg) => ({ periode: p.periode, page: pg.page! })),
    );
    const uniques = travaux.filter(
      (t, i) => travaux.findIndex((u) => u.periode.id === t.periode.id && u.page === t.page) === i,
    );
    setRecalcul(true);
    try {
      for (const t of uniques) {
        await recalculerDepensesAutomatisees(t.page, t.periode.id);
      }
      toast.success(`${uniques.length} page${uniques.length > 1 ? "s" : ""} recalculée${uniques.length > 1 ? "s" : ""}.`);
    } catch (e) {
      toast.error(e instanceof Error ? e.message : "Recalcul impossible.");
    } finally {
      setRecalcul(false);
      chargerImpact();
    }
  }

  const brouillons = (ongletVue?.tables ?? []).filter((t) => t.brouillon);

  return (
    <div className="flex flex-col gap-[18px]">
      <SofPageHeader
        title="Règles de fléchage"
        description="Tables de décision en base, versionnées. Une modification passe par un brouillon, un contrôle de non-régression puis une publication."
        remplace="VBA Reglements, ABCD, Titre_AB, TitreAvances, CorrespondantsR/D, formule Crédits délégués"
        actions={
          <div className="flex flex-wrap gap-2">
            <button type="button" onClick={() => setCouvertureOuverte(true)} className={cn(BOUTON, "hover:brightness-95")}>
              Couverture
            </button>
            {estChef ? (
              <button
                type="button"
                onClick={() => setModifierOuvert(true)}
                disabled={!ongletVue}
                className={cn(BOUTON, "hover:brightness-95 disabled:opacity-50")}
              >
                Modifier les règles
              </button>
            ) : null}
          </div>
        }
      />

      {impact && impact.nombre_periodes > 0 ? (
        <div
          role="status"
          className="flex flex-wrap items-center justify-between gap-3 rounded-lg border px-4 py-3 text-[13.5px]"
          style={{ background: "#fff7ed", borderColor: "#fed7aa", color: "#9a3412" }}
        >
          <span className="flex items-center gap-2">
            <TriangleAlert size={16} />
            {impact.nombre_periodes} période{impact.nombre_periodes > 1 ? "s ont" : " a"} été fléchée
            {impact.nombre_periodes > 1 ? "s" : ""} avec une version antérieure des règles (
            {impact.periodes
              .map((p) => `${String(p.periode.mois).padStart(2, "0")}/${p.periode.annee}`)
              .join(", ")}
            ).
          </span>
          {estChef ? (
            <button
              type="button"
              onClick={() => void recalculer()}
              disabled={recalcul}
              className="inline-flex h-8 items-center gap-1.5 rounded-md border border-[#fdba74] bg-white px-3 text-[12.5px] font-semibold text-[#9a3412] disabled:opacity-50"
            >
              {recalcul ? <Loader2 size={13} className="animate-spin" /> : <RefreshCw size={13} />}
              Recalculer
            </button>
          ) : null}
        </div>
      ) : null}

      {vue ? (
        <div
          className="flex flex-wrap items-center gap-x-3 gap-y-1.5 rounded-lg border border-[#e2e8f0] bg-white text-[13px] text-[#334155]"
          style={{ padding: "10px 14px" }}
          aria-label="Versions en vigueur"
        >
          <span className="font-semibold text-[#0f172a]">Règles en vigueur au {formaterDate(vue.date)} :</span>
          {(ongletVue?.tables ?? []).map((t) => (
            <span key={t.code} className="rounded bg-[#f1f5f9] px-2 py-0.5 text-[12px]">
              <span style={{ fontFamily: MONO }}>{t.code}</span>{" "}
              {t.version_en_vigueur
                ? `n° ${t.version_en_vigueur.numero} du ${formaterDate(t.version_en_vigueur.date_effet)}`
                : "aucune version"}
            </span>
          ))}
          {brouillons.map((t) => (
            <Link
              key={`b-${t.code}`}
              to={cheminEditeurTable(t.code)}
              className="rounded bg-[#fef3c7] px-2 py-0.5 text-[12px] font-semibold text-[#92400e]"
            >
              Brouillon n° {t.brouillon!.numero} · {t.code}
            </Link>
          ))}
          <span className="ml-auto text-[12px]">
            Variante : <strong>{vue.variante.libelle}</strong>
            {vue.variante.source === "parametre" ? " (paramètre en base)" : " (configuration)"}
          </span>
        </div>
      ) : null}

      <div
        className="flex flex-wrap items-end gap-x-3.5 gap-y-3 rounded-lg border border-[#e2e8f0] bg-white"
        style={{ padding: "12px 14px" }}
      >
        <label className="flex min-w-0 flex-1 flex-col gap-1 text-[11px] font-semibold tracking-[0.06em] text-[#64748b] uppercase">
          Recherche
          <span className="flex h-[34px] w-full max-w-[420px] items-center gap-1.5 rounded-md border border-[#cbd5e1] bg-white px-2.5 text-[#64748b]">
            <Search size={14} aria-hidden />
            <input
              value={recherche}
              onChange={(e) => setRecherche(e.target.value)}
              placeholder="Condition, code, libellé SROT, motif…"
              className="min-w-0 flex-1 border-0 bg-transparent text-[13px] font-normal tracking-normal text-[#0f172a] normal-case outline-none placeholder:text-[#94a3b8]"
            />
          </span>
        </label>
        {onglet === "corr" ? (
          <div className="flex rounded-md border border-[#cbd5e1] bg-[#f8fafc] p-0.5" role="group" aria-label="Sens">
            {(
              [
                ["depense", "Dépenses"],
                ["recette", "Recettes"],
              ] as const
            ).map(([sens, libelle]) => (
              <button
                key={sens}
                type="button"
                onClick={() => setSensCorr(sens)}
                className="h-7 rounded px-2.5 text-[12.5px] font-semibold"
                style={{
                  background: sensCorr === sens ? "#fff" : "transparent",
                  color: sensCorr === sens ? "#1e6650" : "#475569",
                  boxShadow: sensCorr === sens ? "0 1px 2px rgba(15,23,42,.15)" : "none",
                }}
              >
                {libelle}
              </button>
            ))}
          </div>
        ) : null}
      </div>

      <div className="flex gap-1 overflow-x-auto border-b border-[#e2e8f0] px-3" role="tablist" style={{ scrollbarWidth: "none" }}>
        {(vue?.domaines ?? []).map((d) => {
          const on = onglet === d.onglet;
          return (
            <button
              key={d.onglet}
              type="button"
              role="tab"
              aria-selected={on}
              onClick={() => {
                setOnglet(d.onglet);
                setRecherche("");
              }}
              className="flex h-[46px] shrink-0 items-center gap-2 border-0 bg-transparent px-3 text-[14px] whitespace-nowrap"
              style={{
                fontWeight: on ? 600 : 500,
                color: on ? "#1e6650" : "#64748b",
                boxShadow: on ? "inset 0 -2px 0 #2a7f62" : "inset 0 -2px 0 transparent",
              }}
            >
              {d.libelle}
            </button>
          );
        })}
      </div>

      <div className="flex flex-col gap-4 xl:flex-row xl:items-start">
        <div className="flex min-w-0 flex-[1.6] flex-col gap-3">
          {chargement && !vue ? (
            <SofChargement minHeight={240} />
          ) : (
            <>
              {chaines.map((c) => (
                <div
                  key={c.code}
                  className="flex flex-wrap items-center gap-1.5 rounded-lg border border-[#e2e8f0] bg-[#f8fafc] text-[12.5px]"
                  style={{ padding: "10px 12px" }}
                  aria-label={`Chaîne ${c.code}`}
                >
                  <span className="mr-1 font-semibold text-[#334155]">{c.libelle} :</span>
                  {c.etapes.map((e, i) => (
                    <span key={`${e.etape}-${e.table}`} className="flex items-center gap-1.5">
                      {i > 0 ? <ArrowRight size={13} className="text-[#94a3b8]" /> : null}
                      <span
                        className="rounded border border-[#dfe7e3] bg-white px-2 py-0.5 text-[#1e293b]"
                        style={{ fontFamily: MONO }}
                      >
                        {libelleEtape(e)}
                      </span>
                    </span>
                  ))}
                </div>
              ))}
              {chaines.flatMap((c) =>
                c.etapes.map((e) => {
                  const table = tablesParCode.get(e.table);
                  return table ? (
                    <TableRegles
                      key={`${c.code}-${e.etape}-${e.table}`}
                      table={table}
                      etape={e}
                      recherche={recherche}
                      dateReference={dateReference}
                      libelleCode={libelleCode}
                      retenues={retenues}
                    />
                  ) : null;
                }),
              )}
            </>
          )}
        </div>

        <div className="w-full xl:w-[320px] xl:shrink-0">
          <TesteurFlechage
            onglet={onglet}
            sensCorr={sensCorr}
            onSensCorr={setSensCorr}
            dateDefaut={dateReference}
            resultat={resultat}
            onResultat={setResultat}
          />
        </div>
      </div>

      <DialogCouverture open={couvertureOuverte} onOpenChange={setCouvertureOuverte} periodeId={periodeId} />
      {estChef ? (
        <DialogModifierRegles open={modifierOuvert} onOpenChange={setModifierOuvert} tables={tablesAffichees} />
      ) : null}
    </div>
  );
}
