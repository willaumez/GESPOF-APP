import { Fragment, useEffect, useState } from "react";
import { Download, Loader2, RefreshCw } from "lucide-react";
import { toast } from "sonner";
import { SofPageHeader } from "@/portails/Sof/components/layout/SofPageHeader";
import { SofSeg } from "@/portails/Sof/components/SofSeg";
import { SofUniteSeg } from "@/portails/Sof/components/SofUniteSeg";
import {
  obtenirVueAnnuelleDouane,
  recalculerVueAnnuelleDouane,
  type GroupeVueAnnuelleDouane,
  type VueAnnuelleDouanePage,
} from "@/portails/Sof/api/recettes-douanieres-pages";
import { listerPeriodes } from "@/portails/Sof/api/referentiel";
import {
  formaterSelonUnite,
  libelleUniteCourt,
  type UniteMontant,
} from "@/portails/Sof/lib/unite-montant";
import type { PeriodeSof } from "@/portails/Sof/types/referentiel.interface";
import { useAuth } from "@/shared/hooks/use-auth";
import { cn } from "@/shared/lib/utils";

const SOF_VERT = "#2a7f62";
const MONO = '"IBM Plex Mono", ui-monospace, monospace';

/** Largeurs des 3 colonnes figées (hors scroll horizontal). */
const W_TYPE = 54;
const W_COMPTE = 88;
const LEFT_COMPTE = W_TYPE;
const LEFT_LIBELLE = W_TYPE + W_COMPTE;

const champCls =
  "h-[34px] rounded-md border border-[#cbd5e1] bg-white px-2.5 text-[13px] text-[#0f172a] outline-none";

const stickyShadow =
  "inset -8px 0 8px -8px rgba(15, 23, 42, 0.12)";

function parseMontant(v: string): number {
  const n = Number(
    String(v)
      .replace(/[\s\u00A0\u202F']/g, "")
      .replace(",", "."),
  );
  return Number.isFinite(n) ? n : 0;
}

function sommeSerie(vals: string[]): string {
  return vals
    .reduce((s, x) => s + parseMontant(x), 0)
    .toFixed(2);
}

function cumulSerie(vals: string[]): string[] {
  let s = 0;
  return vals.map((x) => {
    s += parseMontant(x);
    return s.toFixed(2);
  });
}

function totalSelonMode(vals: string[], cumul: boolean): string {
  if (!cumul) return sommeSerie(vals);
  for (let i = vals.length - 1; i >= 0; i--) {
    const n = parseMontant(vals[i]);
    if (n !== 0) return vals[i];
  }
  return vals[vals.length - 1] ?? "0";
}

function sommeGroupeMois(
  g: GroupeVueAnnuelleDouane,
  moisIndex: number,
): number {
  return g.lignes.reduce(
    (s, l) => s + parseMontant(l.montants[moisIndex] ?? "0"),
    0,
  );
}

export default function VueAnnuelleDouanes() {
  const { hasAnyRole } = useAuth();
  const estChef = hasAnyRole(["CHEF_SOF"]);

  const [periodes, setPeriodes] = useState<PeriodeSof[]>([]);
  const [periodeId, setPeriodeId] = useState<number | "">("");
  const [unite, setUnite] = useState<UniteMontant>("M");
  const [affichage, setAffichage] = useState<"mois" | "cumul">("mois");
  const [data, setData] = useState<VueAnnuelleDouanePage | null>(null);
  const [chargement, setChargement] = useState(true);
  const [enCours, setEnCours] = useState(false);

  useEffect(() => {
    listerPeriodes()
      .then((res) => {
        const liste = [...(res.periodes ?? [])].sort(
          (a, b) => b.exercice_annee - a.exercice_annee || b.mois - a.mois,
        );
        setPeriodes(liste);
        if (liste[0]) setPeriodeId(liste[0].id);
      })
      .catch((e) =>
        toast.error(e instanceof Error ? e.message : "Périodes indisponibles."),
      );
  }, []);

  async function recharger(pid: number) {
    setChargement(true);
    try {
      setData(await obtenirVueAnnuelleDouane({ periodeId: pid }));
    } catch (e) {
      toast.error(e instanceof Error ? e.message : "Chargement impossible.");
    } finally {
      setChargement(false);
    }
  }

  useEffect(() => {
    if (periodeId === "") return;
    void recharger(periodeId);
  }, [periodeId]);

  async function recalculer() {
    if (!estChef || periodeId === "") return;
    setEnCours(true);
    try {
      const res = await recalculerVueAnnuelleDouane(periodeId);
      setData(res);
      toast.success(
        "Vue annuelle recalculée (ligne_flechee · montant_mensuel).",
      );
    } catch (e) {
      toast.error(e instanceof Error ? e.message : "Recalcul impossible.");
    } finally {
      setEnCours(false);
    }
  }

  const moisLib = data?.mois_libelles ?? [
    "Janvier",
    "Février",
    "Mars",
    "Avril",
    "Mai",
    "Juin",
    "Juillet",
    "Août",
    "Septembre",
    "Octobre",
    "Novembre",
    "Décembre",
  ];
  const moisCourant = data?.mois_courant ?? 12;
  const cumul = affichage === "cumul";
  const uL = libelleUniteCourt(unite);
  const groupes = data?.groupes ?? [];

  function montantsAffiches(m: string[]): string[] {
    return cumul ? cumulSerie(m) : m;
  }

  function CellMontant({
    valeur,
    moisIndex,
    gras,
    accent,
  }: {
    valeur: string | null;
    moisIndex?: number;
    gras?: boolean;
    /** Ligne de total (groupe / général) — teinte SOF */
    accent?: "groupe" | "general";
  }) {
    const grey =
      moisIndex != null && moisIndex + 1 >= moisCourant;
    const vide = valeur == null || parseMontant(valeur) === 0;
    const couleur =
      accent === "general"
        ? grey
          ? "#64748b"
          : "#14533f"
        : accent === "groupe"
          ? grey
            ? "#64748b"
            : "#1e6650"
          : grey
            ? "#64748b"
            : vide
              ? "#94a3b8"
              : "#0f172a";
    return (
      <td
        className={accent ? "px-2 py-2 text-right" : "px-2 py-1.5 text-right"}
        style={{
          fontFamily: MONO,
          fontVariantNumeric: "tabular-nums",
          fontWeight: gras || accent ? 600 : 400,
          color: couleur,
          background: grey && !accent ? "#f4f6f7" : undefined,
        }}
      >
        {valeur == null ? "—" : formaterSelonUnite(valeur, unite)}
      </td>
    );
  }

  const totauxAff = data
    ? montantsAffiches(data.totaux)
    : Array.from({ length: 12 }, () => "0.00");
  const totalGeneral = data
    ? totalSelonMode(
        data.totaux.map((v, i) => (i + 1 > moisCourant ? "0" : v)),
        cumul,
      )
    : "0";

  return (
    <div className="flex flex-col gap-[18px]">
      <SofPageHeader
        title="Vue annuelle"
        description="Recettes douanières par compte et par mois."
        remplace='Feuille « Douanes »'
        actions={
          <div className="flex flex-wrap gap-2">
            {estChef ? (
              <button
                type="button"
                disabled={enCours || periodeId === ""}
                onClick={() => void recalculer()}
                className="inline-flex h-[38px] items-center gap-2 rounded-md px-3.5 text-[13.5px] font-semibold text-white disabled:opacity-50"
                style={{
                  background: SOF_VERT,
                  border: `1px solid ${SOF_VERT}`,
                }}
              >
                {enCours ? (
                  <Loader2 size={16} className="animate-spin" />
                ) : (
                  <RefreshCw size={16} />
                )}
                Recalculer
              </button>
            ) : null}
            <button
              type="button"
              onClick={() =>
                toast.info("Export Excel à brancher.", { duration: 3000 })
              }
              className="inline-flex h-[38px] items-center gap-2 rounded-md border border-[#cbd5e1] bg-white px-3.5 text-[13.5px] font-semibold text-[#0f172a]"
            >
              <Download size={16} />
              Exporter .xlsx
            </button>
          </div>
        }
      />

      <div
        className="flex flex-wrap items-end gap-x-3.5 gap-y-3 rounded-lg border border-[#e2e8f0] bg-white"
        style={{ padding: "12px 14px" }}
      >
        <label className="flex flex-col gap-1 text-[11px] font-semibold tracking-[0.06em] text-[#64748b] uppercase">
          Période (exercice)
          <select
            value={periodeId === "" ? "" : String(periodeId)}
            onChange={(e) =>
              setPeriodeId(e.target.value === "" ? "" : Number(e.target.value))
            }
            className={cn(champCls, "min-w-[180px]")}
          >
            {periodes.map((p) => (
              <option key={p.id} value={p.id}>
                {(p.mois_libelle
                  ? p.mois_libelle.charAt(0).toUpperCase() +
                    p.mois_libelle.slice(1)
                  : p.mois) +
                  " " +
                  p.exercice_annee}
              </option>
            ))}
          </select>
        </label>
        <span className="flex-1" />
        <SofUniteSeg value={unite} onChange={setUnite} />
        <SofSeg
          label="Affichage"
          options={[
            { cle: "mois", libelle: "Mois" },
            { cle: "cumul", libelle: "Cumul" },
          ]}
          value={affichage}
          onChange={(v) => setAffichage(v as "mois" | "cumul")}
        />
      </div>

      <section className="min-w-0 overflow-hidden rounded-lg border border-[#e2e8f0] bg-white">
        <div
          className="border-b border-[#e2e8f0]"
          style={{ padding: "12px 16px" }}
        >
          <span className="text-[15px] font-semibold text-[#0f172a]">
            Vue annuelle
          </span>
          <p className="text-[12.5px] text-[#64748b]">
            DOMF = somme M_REGL du compte · montants en {uL}
            {cumul ? " · cumul" : ""}
            {data?.exercice_annee ? ` · exercice ${data.exercice_annee}` : ""}
            {" · mois non clos grisés"}
          </p>
        </div>

        {chargement ? (
          <div className="flex min-h-[200px] items-center justify-center gap-2 text-[13px] text-[#64748b]">
            <Loader2 size={16} className="animate-spin" /> Chargement…
          </div>
        ) : (
          <div className="overflow-x-auto">
            <table
              className="w-full min-w-[1480px] border-separate text-[13px]"
              style={{ borderSpacing: 0 }}
            >
              <thead>
                <tr className="bg-[#1e6650] text-[11px] font-semibold uppercase tracking-[0.04em] text-white">
                  <th
                    className="sticky z-30 border border-[#14533f] px-2 py-2 text-left"
                    style={{
                      left: 0,
                      width: W_TYPE,
                      minWidth: W_TYPE,
                      background: "#1e6650",
                    }}
                  >
                    Types
                  </th>
                  <th
                    className="sticky z-30 border border-[#14533f] px-2 py-2 text-left"
                    style={{
                      left: LEFT_COMPTE,
                      width: W_COMPTE,
                      minWidth: W_COMPTE,
                      background: "#1e6650",
                    }}
                  >
                    Comptes
                  </th>
                  <th
                    className="sticky z-30 whitespace-nowrap border border-[#14533f] px-2 py-2 text-left"
                    style={{
                      left: LEFT_LIBELLE,
                      width: "1%",
                      background: "#1e6650",
                      boxShadow: stickyShadow,
                    }}
                  >
                    Libellés comptes
                  </th>
                  {moisLib.map((m, i) => (
                    <th
                      key={m}
                      className="border border-[#14533f] px-2 py-2 text-right whitespace-nowrap"
                      style={{
                        background:
                          i + 1 >= moisCourant ? "#1a5a46" : "#2a7f62",
                        color: i + 1 >= moisCourant ? "#94a3b8" : undefined,
                      }}
                    >
                      {m}
                    </th>
                  ))}
                  <th
                    className="border border-[#14533f] px-2 py-2 text-right"
                    style={{ background: "#2a7f62" }}
                  >
                    {cumul ? "Cumul" : "Total"}
                  </th>
                </tr>
              </thead>
              <tbody>
                {groupes.length === 0 ? (
                  <tr>
                    <td
                      colSpan={16}
                      className="px-4 py-10 text-center text-[#64748b]"
                    >
                      {data?.message ?? "Aucune donnée. Lancez un recalcul."}
                    </td>
                  </tr>
                ) : (
                  groupes.map((g) => {
                    const type = g.type_libelle;
                    const montantsGroupe = Array.from({ length: 12 }, (_, i) =>
                      sommeGroupeMois(g, i).toFixed(2),
                    );
                    const valsGroupe = montantsAffiches(montantsGroupe);
                    const totGroupe = totalSelonMode(
                      montantsGroupe.map((v, i) =>
                        i + 1 > moisCourant ? "0" : v,
                      ),
                      cumul,
                    );
                    return (
                      <Fragment key={g.type}>
                        {g.lignes.map((l, idx) => {
                          const vals = montantsAffiches(l.montants);
                          const tot = totalSelonMode(
                            l.montants.map((v, i) =>
                              i + 1 > moisCourant ? "0" : v,
                            ),
                            cumul,
                          );
                          return (
                            <tr
                              key={l.compte}
                              className="group border-b border-dotted border-[#b7dccb] hover:bg-[#f0fdf4]"
                            >
                              {idx === 0 ? (
                                <td
                                  rowSpan={g.lignes.length}
                                  className="sticky z-20 border-r border-[#cce3d8] bg-[#f4faf7] p-0"
                                  style={{
                                    left: 0,
                                    width: W_TYPE,
                                    minWidth: W_TYPE,
                                    verticalAlign: "middle",
                                  }}
                                >
                                  {/*
                                    1 ligne : hauteur = contenu (texte vertical).
                                    Plusieurs lignes : remplissage du rowspan.
                                  */}
                                  <div
                                    className={
                                      g.lignes.length === 1
                                        ? "flex items-center justify-center px-0.5 py-2"
                                        : "pointer-events-none absolute inset-0 flex items-center justify-center overflow-hidden px-0.5"
                                    }
                                  >
                                    <span
                                      className="text-[11px] font-bold tracking-wide text-[#1e6650]"
                                      style={{
                                        writingMode: "vertical-rl",
                                        transform: "rotate(180deg)",
                                        whiteSpace:
                                          type === "DOUANE MANUELLE"
                                            ? "pre-line"
                                            : "nowrap",
                                        lineHeight:
                                          type === "DOUANE MANUELLE"
                                            ? 1.2
                                            : undefined,
                                        textAlign: "center",
                                      }}
                                    >
                                      {type === "DOUANE MANUELLE"
                                        ? "DOUANE\nMANUELLE"
                                        : type}
                                    </span>
                                  </div>
                                </td>
                              ) : null}
                              <td
                                className="sticky z-20 border-b border-dotted border-[#b7dccb] bg-white px-2 py-1.5 text-[#0f172a] group-hover:bg-[#f0fdf4]"
                                style={{
                                  left: LEFT_COMPTE,
                                  width: W_COMPTE,
                                  minWidth: W_COMPTE,
                                  fontFamily: MONO,
                                }}
                              >
                                {l.compte}
                              </td>
                              <td
                                className="sticky z-20 whitespace-nowrap border-b border-dotted border-[#b7dccb] bg-white px-2 py-1.5 font-medium text-[#0f172a] group-hover:bg-[#f0fdf4]"
                                style={{
                                  left: LEFT_LIBELLE,
                                  width: "1%",
                                  boxShadow: stickyShadow,
                                }}
                              >
                                {l.libelle}
                              </td>
                              {vals.map((v, i) => (
                                <CellMontant
                                  key={i}
                                  valeur={i + 1 > moisCourant ? null : v}
                                  moisIndex={i}
                                />
                              ))}
                              <CellMontant valeur={tot} gras />
                            </tr>
                          );
                        })}
                        <tr className="border-y border-[#9ecfba] bg-[#e3f1ea] text-[13px] font-semibold text-[#1e6650]">
                          <td
                            className="sticky z-20 whitespace-nowrap px-2 py-2"
                            colSpan={3}
                            style={{
                              left: 0,
                              background: "#e3f1ea",
                              boxShadow: stickyShadow,
                            }}
                          >
                            {g.libelle_total}
                          </td>
                          {valsGroupe.map((v, i) => (
                            <CellMontant
                              key={i}
                              valeur={i + 1 > moisCourant ? null : v}
                              moisIndex={i}
                              accent="groupe"
                            />
                          ))}
                          <CellMontant valeur={totGroupe} accent="groupe" />
                        </tr>
                      </Fragment>
                    );
                  })
                )}
              </tbody>
              {groupes.length > 0 ? (
                <tfoot>
                  <tr className="bg-[#d8eee4] text-[13px] font-bold text-[#14533f]">
                    <td
                      className="sticky z-20 whitespace-nowrap px-2 py-2.5"
                      colSpan={3}
                      style={{
                        left: 0,
                        background: "#d8eee4",
                        boxShadow: stickyShadow,
                      }}
                    >
                      Total général
                    </td>
                    {totauxAff.map((v, i) => (
                      <CellMontant
                        key={i}
                        valeur={i + 1 > moisCourant ? null : v}
                        moisIndex={i}
                        accent="general"
                      />
                    ))}
                    <CellMontant valeur={totalGeneral} accent="general" />
                  </tr>
                </tfoot>
              ) : null}
            </table>
          </div>
        )}
      </section>
    </div>
  );
}
