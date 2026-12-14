import { Fragment, useState, type CSSProperties, type ReactNode } from "react";
import { Link, useSearchParams } from "react-router-dom";
import { useQuery } from "@tanstack/react-query";
import { Check, Download, Loader2, Lock } from "lucide-react";
import { toast } from "sonner";
import { SofPageHeader } from "@/portails/Sof/components/layout/SofPageHeader";
import { SofChargement, SOF_CHARGEMENT_DONNEES } from "@/portails/Sof/components/SofTableChargement";
import { SofUniteSeg } from "@/portails/Sof/components/SofUniteSeg";
import { useContexteRequetesSof } from "@/portails/Sof/hooks/useContexteRequetesSof";
import { cn } from "@/shared/lib/utils";
import { formaterSelonUnite, libelleUniteCourt, type UniteMontant } from "@/portails/Sof/lib/unite-montant";
import {
  optionsRdModelDouane,
  type BlocRdModelDouane,
  type RdModelDouane as EtatRdModelDouane,
} from "@/portails/Sof/api/recettes/traitement-douane";

/**
 * Recettes douanières › RD Model et vue annuelle (à la place de l'ancienne « Vue annuelle »).
 * - RD Model › Douanes : un bloc par type, une ligne par compte, le total du type, TOTAL DOUANE,
 *   de janvier au mois de la période ; export Excel au format RD Model ;
 * - Vue annuelle : les douze mois, en mois ou en cumul, avec l'état des extractions.
 * Données de « Traitement du mois » (lignes retenues, mois de la date d'encaissement retenue).
 */

type Onglet = "rd-model" | "annuelle";

const ONGLETS: Array<{ id: Onglet; libelle: string }> = [
  { id: "rd-model", libelle: "RD Model" },
  { id: "annuelle", libelle: "Vue annuelle" },
];

const CHEMIN_TRAITEMENT = "/sof/recettes/douanieres/traitement";
const MONO = { fontFamily: '"IBM Plex Mono", ui-monospace, monospace', fontVariantNumeric: "tabular-nums" } as const;

const RD_W_COMPTE = 104;
const RD_W_LIBELLE = 300;
const RD_STICKY_SHADOW = "inset -8px 0 8px -8px rgba(15, 23, 42, 0.12)";
const RD_ENTETE = "#1e6650";
const RD_ENTETE_BORDURE = "#165340";
const RD_COLONNES = "#f1f5f9";
const RD_LIGNE = "#ffffff";
const RD_LIGNE_HOVER = "#f8fafc";
const RD_TEXTE = "#0f172a";
const RD_TYPE = "#e3f1ea";
const RD_TYPE_HOVER = "#d4ebe0";
const RD_TYPE_TEXTE = "#1e6650";
const RD_BORDURE = "#cbd5e1";
const RD_LIGNE_HOVER_CLS =
  "[&>td]:bg-[var(--rd-fond)] hover:[&>td]:bg-[var(--rd-hover)] transition-colors [&>td]:transition-colors";

const styleLigne = (fond: string, hover: string, couleur: string = RD_TEXTE): CSSProperties => ({
  ["--rd-fond" as string]: fond,
  ["--rd-hover" as string]: hover,
  color: couleur,
});

function messageErreur(e: unknown): string {
  return e instanceof Error ? e.message : "Opération impossible.";
}

function montantRd(valeur: string | number, unite: UniteMontant): string {
  const n = typeof valeur === "number" ? valeur : Number(String(valeur).replace(/[\s\u00A0\u202F']/g, "").replace(",", "."));
  if (!Number.isFinite(n) || Math.abs(n) < 0.005) return "-";
  return formaterSelonUnite(n.toFixed(2), unite);
}

/** Cumul de janvier à chaque mois. */
function cumuler(montants: string[]): number[] {
  let s = 0;
  return montants.map((m) => (s += Number(m) || 0));
}

export default function RdModelDouane() {
  const contexte = useContexteRequetesSof();
  const [parametres, setParametres] = useSearchParams();
  const onglet: Onglet = parametres.get("onglet") === "annuelle" ? "annuelle" : "rd-model";
  // RD Model en millions à l'affichage (montants stockés en FCFA).
  const [unite, setUnite] = useState<UniteMontant>("M");
  const rd = useQuery(optionsRdModelDouane(contexte));
  const moisPeriode = contexte.fin ? Number(contexte.fin.slice(5, 7)) : 12;

  function changerOnglet(id: Onglet) {
    const p = new URLSearchParams(parametres);
    p.set("onglet", id);
    setParametres(p, { replace: true });
  }

  const barreOnglets = (
    <div className="flex flex-wrap items-center justify-between gap-3">
      <div className="flex flex-wrap gap-1.5 rounded-lg border border-[#e2e8f0] bg-white p-1.5" role="tablist" aria-label="RD Model et vue annuelle">
        {ONGLETS.map((o) => (
          <button
            key={o.id}
            type="button"
            role="tab"
            aria-selected={o.id === onglet}
            onClick={() => changerOnglet(o.id)}
            className={cn(
              "h-[34px] rounded-md px-3.5 text-[13px] font-semibold transition-colors",
              o.id === onglet ? "bg-[#1e6650] text-white" : "text-[#334155] hover:bg-[#e3f1ea] hover:text-[#1e6650]",
            )}
          >
            {o.libelle}
          </button>
        ))}
      </div>
      <SofUniteSeg value={unite} onChange={setUnite} />
    </div>
  );

  return (
    <div className="flex flex-col gap-[18px]">
      <SofPageHeader
        title="RD Model et vue annuelle"
        description={
          <>
            Recettes douanières par compte, groupées par type, et report sur la ligne SROT de chaque type.
            <br />
            Données de « Traitement du mois » : lignes retenues, comptées au mois de leur date d’encaissement retenue.
          </>
        }
        onglets={barreOnglets}
      />
      <div role="tabpanel">
        {rd.isPending ? (
          <SofChargement message={SOF_CHARGEMENT_DONNEES} className="rounded-lg border border-[#e2e8f0] bg-white" />
        ) : rd.isError ? (
          <Vide>{messageErreur(rd.error)}</Vide>
        ) : rd.data.executions.length === 0 ? (
          <Vide>
            Aucune extraction pour l’exercice {rd.data.annee}.{" "}
            <Link className="font-semibold text-[#1e6650] underline" to={CHEMIN_TRAITEMENT}>
              Lancer l’extraction dans « Traitement du mois »
            </Link>
          </Vide>
        ) : onglet === "rd-model" ? (
          <OngletRdModel d={rd.data} unite={unite} moisPeriode={moisPeriode} />
        ) : (
          <OngletAnnuel d={rd.data} unite={unite} moisPeriode={moisPeriode} />
        )}
      </div>
    </div>
  );
}

function Vide({ children }: { children: ReactNode }) {
  return (
    <div className="rounded-lg border border-[#e2e8f0] bg-white px-4 py-10 text-center text-[13.5px] text-[#64748b]">{children}</div>
  );
}

function Alertes({ d }: { d: EtatRdModelDouane }) {
  if (d.alertes.length === 0) return null;
  return (
    <div className="rounded-lg border border-[#fde68a] bg-[#fffbeb] px-4 py-3 text-[12.5px] text-[#92400e]">
      {d.alertes.map((a, i) => (
        <p key={`${a.genre}-${i}`} className="m-0">
          <strong>{a.titre}</strong>
          {a.detail ? ` — ${a.detail}` : ""}
        </p>
      ))}
    </div>
  );
}

/** Cellules figées : compte (A) et libellé (B), comme le RD Model Excel. */
function CellulesFigees({ compte, libelle, gras }: { compte: string; libelle: ReactNode; gras?: boolean }) {
  return (
    <>
      <td
        className={cn("sticky z-[2] border px-2 py-1 whitespace-nowrap", gras && "font-semibold")}
        style={{ left: 0, width: RD_W_COMPTE, minWidth: RD_W_COMPTE, borderColor: RD_BORDURE, ...MONO }}
      >
        {compte || "\u00A0"}
      </td>
      <td
        className={cn("sticky z-[2] min-w-0 border px-2 py-1", gras && "font-semibold")}
        style={{ left: RD_W_COMPTE, width: RD_W_LIBELLE, minWidth: RD_W_LIBELLE, borderColor: RD_BORDURE, boxShadow: RD_STICKY_SHADOW }}
      >
        {libelle}
      </td>
    </>
  );
}

function EnteteFigee({ libelles }: { libelles: string[] }) {
  return (
    <tr className="text-[11px] font-semibold text-[#0f172a]">
      <th className="sticky z-[3] border px-2 py-1.5 text-left" style={{ left: 0, width: RD_W_COMPTE, minWidth: RD_W_COMPTE, background: RD_COLONNES, borderColor: RD_BORDURE }}>
        Compte
      </th>
      <th
        className="sticky z-[3] border px-2 py-1.5 text-left"
        style={{ left: RD_W_COMPTE, width: RD_W_LIBELLE, minWidth: RD_W_LIBELLE, background: RD_COLONNES, borderColor: RD_BORDURE, boxShadow: RD_STICKY_SHADOW }}
      >
        Libellé
      </th>
      {libelles.map((m) => (
        <th key={m} className="border px-1.5 py-1.5 text-center font-semibold whitespace-nowrap" style={{ background: RD_COLONNES, borderColor: RD_BORDURE }}>
          {m}
        </th>
      ))}
    </tr>
  );
}

function Montants({ valeurs, unite, gras }: { valeurs: Array<string | number>; unite: UniteMontant; gras?: boolean }) {
  return (
    <>
      {valeurs.map((m, i) => (
        <td key={i} className={cn("border px-1.5 py-1 text-center whitespace-nowrap", gras && "font-semibold")} style={{ borderColor: RD_BORDURE, ...MONO }}>
          {montantRd(m, unite)}
        </td>
      ))}
    </>
  );
}

/** Export Excel au format RD Model : A le compte, B le libellé, un mois par colonne (millions), total par bloc, TOTAL DOUANE. */
async function exporterRdModel(d: EtatRdModelDouane, nbMois: number) {
  const XLSX = await import("xlsx");
  const millions = (v: string) => (Number(v) || 0) / 1e6;
  const valeurs = (montants: string[], total: string) => [...montants.slice(0, nbMois).map(millions), millions(total)];
  const lignes: Array<Array<string | number | null>> = [["Compte", "Libellé", ...d.mois.slice(0, nbMois), "Total"]];
  for (const b of d.blocs) {
    lignes.push(["", b.libelle]);
    for (const l of b.lignes) lignes.push([l.compte, l.libelle, ...valeurs(l.montants, l.total)]);
    lignes.push(["", b.libelle_total, ...valeurs(b.montants, b.total)]);
  }
  lignes.push([]);
  lignes.push([d.srot.map((s) => s.ligne).join(", "), d.total_douane.libelle, ...valeurs(d.total_douane.montants, d.total_douane.total)]);
  const feuille = XLSX.utils.aoa_to_sheet(lignes);
  for (const cle of Object.keys(feuille)) {
    const cellule = feuille[cle] as { t?: string; z?: string } | undefined;
    if (!cle.startsWith("!") && cellule?.t === "n") cellule.z = "#,##0.00";
  }
  feuille["!cols"] = [{ wch: 12 }, { wch: 48 }, ...d.mois.slice(0, nbMois).map(() => ({ wch: 14 })), { wch: 14 }];
  const classeur = XLSX.utils.book_new();
  XLSX.utils.book_append_sheet(classeur, feuille, "Douanes");
  XLSX.writeFile(classeur, `RD-Model-Douanes-${d.annee}.xlsx`);
}

function LignesBloc({ b, valeurs, unite }: { b: BlocRdModelDouane; valeurs: (montants: string[], total: string) => Array<string | number>; unite: UniteMontant }) {
  return (
    <>
      <tr className={RD_LIGNE_HOVER_CLS} style={styleLigne(RD_TYPE, RD_TYPE_HOVER, RD_TYPE_TEXTE)}>
        <CellulesFigees
          compte=""
          gras
          libelle={
            <span>
              {b.libelle}
              <span className="ml-1.5 text-[11px] font-normal text-[#5a8f78]">
                ({b.nature_libelle ?? "sans nature"}
                {b.ligne_srot ? ` · SROT ${b.ligne_srot}` : " · non reporté"})
              </span>
            </span>
          }
        />
        {valeurs(b.montants, b.total).map((_, i) => (
          <td key={i} className="border" style={{ borderColor: RD_BORDURE }} />
        ))}
      </tr>
      {b.lignes.map((l) => (
        <tr key={l.compte} className={RD_LIGNE_HOVER_CLS} style={styleLigne(RD_LIGNE, RD_LIGNE_HOVER, l.actif ? RD_TEXTE : "#94a3b8")}>
          <CellulesFigees compte={l.compte} libelle={<span className="pl-2">{l.libelle}{l.actif ? "" : " (inactif)"}</span>} />
          <Montants valeurs={valeurs(l.montants, l.total)} unite={unite} />
        </tr>
      ))}
      <tr className={RD_LIGNE_HOVER_CLS} style={styleLigne(RD_TYPE, RD_TYPE_HOVER, RD_TYPE_TEXTE)}>
        <CellulesFigees compte="" libelle={b.libelle_total} gras />
        <Montants valeurs={valeurs(b.montants, b.total)} unite={unite} gras />
      </tr>
    </>
  );
}

function OngletRdModel({ d, unite, moisPeriode }: { d: EtatRdModelDouane; unite: UniteMontant; moisPeriode: number }) {
  const [enCours, setEnCours] = useState(false);
  const nbMois = Math.min(12, Math.max(1, moisPeriode));
  const valeurs = (montants: string[], total: string) => [...montants.slice(0, nbMois), total];
  const libelles = [...d.mois.slice(0, nbMois).map((m) => m.toLocaleLowerCase("fr-FR")), "TOTAL"];

  return (
    <div className="flex flex-col gap-[18px]">
      <section className="min-w-0 overflow-hidden rounded-lg border border-[#e2e8f0] bg-white">
        <div className="flex flex-wrap items-start justify-between gap-3 px-3 py-2.5" style={{ background: RD_ENTETE, borderBottom: `1px solid ${RD_ENTETE_BORDURE}` }}>
          <div className="min-w-0">
            <span className="block text-[14px] font-semibold tracking-wide text-white">RD Model › Douanes {d.annee}</span>
            <span className="mt-0.5 block text-[12px] font-normal text-white/80">
              Janvier à {d.mois[nbMois - 1]?.toLocaleLowerCase("fr-FR")}, en {libelleUniteCourt(unite)}. Un bloc par type, dans l’ordre du référentiel.
            </span>
          </div>
          <button
            type="button"
            className="inline-flex h-[34px] shrink-0 items-center gap-2 rounded-md border border-white/35 bg-white/10 px-3 text-[13px] font-semibold text-white hover:bg-white/20 disabled:cursor-not-allowed disabled:opacity-50"
            disabled={enCours}
            onClick={async () => {
              setEnCours(true);
              try {
                await exporterRdModel(d, nbMois);
              } catch (e) {
                toast.error(messageErreur(e));
              } finally {
                setEnCours(false);
              }
            }}
          >
            {enCours ? <Loader2 size={16} className="animate-spin" /> : <Download size={16} />}
            Exporter (Excel)
          </button>
        </div>
        <div className="overflow-x-auto">
          <table className="w-full min-w-[960px] border-separate text-[12px] text-[#0f172a]" style={{ borderSpacing: 0 }}>
            <thead>
              <EnteteFigee libelles={libelles} />
            </thead>
            <tbody>
              {d.blocs.map((b) => (
                <LignesBloc key={b.type ?? "sans-type"} b={b} valeurs={valeurs} unite={unite} />
              ))}
              <tr className={RD_LIGNE_HOVER_CLS} style={styleLigne(RD_ENTETE, RD_ENTETE, "#ffffff")}>
                <CellulesFigees compte={d.srot.map((s) => s.ligne).join(", ")} libelle={d.total_douane.libelle} gras />
                <Montants valeurs={valeurs(d.total_douane.montants, d.total_douane.total)} unite={unite} gras />
              </tr>
            </tbody>
          </table>
        </div>
      </section>
      <Alertes d={d} />
    </div>
  );
}

function OngletAnnuel({ d, unite, moisPeriode }: { d: EtatRdModelDouane; unite: UniteMontant; moisPeriode: number }) {
  const [affichage, setAffichage] = useState<"mois" | "cumul">("mois");
  const cumul = affichage === "cumul";
  const valeurs = (montants: string[], total: string): Array<string | number> =>
    cumul ? cumuler(montants) : [...montants, total];
  const libelles = [...d.mois, ...(cumul ? [] : ["Total"])];
  const extraits = new Set(d.mois_extraits);
  const clotures = new Set<number>();
  for (const e of d.executions) {
    if (e.statut === "CLOTUREE") clotures.add(Number(e.debut.slice(5, 7)));
  }

  return (
    <div className="flex flex-col gap-[18px]">
      <section className="min-w-0 overflow-hidden rounded-lg border border-[#e2e8f0] bg-white">
        <div className="flex flex-wrap items-end justify-between gap-3 border-b border-[#e2e8f0]" style={{ padding: "12px 16px" }}>
          <div className="min-w-0">
            <span className="block text-[15px] font-semibold text-[#0f172a]">Vue annuelle {d.annee}</span>
            <span className="text-[12.5px] text-[#64748b]">
              {extraits.size} mois extrait(s) · {clotures.size} clôturé(s) · montants en {libelleUniteCourt(unite)}.
            </span>
          </div>
          <div className="flex gap-1 rounded-md border border-[#e2e8f0] p-1" role="group" aria-label="Affichage">
            {(["mois", "cumul"] as const).map((a) => (
              <button
                key={a}
                type="button"
                aria-pressed={affichage === a}
                onClick={() => setAffichage(a)}
                className={cn(
                  "h-[28px] rounded px-3 text-[12.5px] font-semibold",
                  affichage === a ? "bg-[#1e6650] text-white" : "text-[#334155] hover:bg-[#e3f1ea]",
                )}
              >
                {a === "mois" ? "Mois" : "Cumul"}
              </button>
            ))}
          </div>
        </div>
        <div className="overflow-x-auto">
          <table className="w-full min-w-[1480px] border-separate text-[12px] text-[#0f172a]" style={{ borderSpacing: 0 }}>
            <thead>
              <EnteteFigee libelles={libelles} />
              <tr className="text-[10.5px] text-[#64748b]">
                <th className="sticky z-[3] border bg-white px-2 py-1 text-left font-normal" style={{ left: 0, borderColor: RD_BORDURE }} />
                <th
                  className="sticky z-[3] border bg-white px-2 py-1 text-left font-normal"
                  style={{ left: RD_W_COMPTE, borderColor: RD_BORDURE, boxShadow: RD_STICKY_SHADOW }}
                >
                  Extraction
                </th>
                {d.mois.map((m, i) => (
                  <th
                    key={m}
                    className="border px-1 py-1 text-center font-normal"
                    style={{ borderColor: RD_BORDURE, boxShadow: i + 1 === moisPeriode ? "inset 0 -3px 0 #fbbf24" : undefined }}
                  >
                    {clotures.has(i + 1) ? (
                      <span className="inline-flex items-center gap-1 text-[#1e6650]">
                        <Lock size={11} /> clôturé
                      </span>
                    ) : extraits.has(i + 1) ? (
                      <span className="inline-flex items-center gap-1 text-[#047857]">
                        <Check size={11} /> extrait
                      </span>
                    ) : (
                      "—"
                    )}
                  </th>
                ))}
                {cumul ? null : <th className="border px-1 py-1" style={{ borderColor: RD_BORDURE }} />}
              </tr>
            </thead>
            <tbody>
              {d.blocs.map((b) => (
                <Fragment key={b.type ?? "sans-type"}>
                  <LignesBloc b={b} valeurs={valeurs} unite={unite} />
                </Fragment>
              ))}
              <tr className={RD_LIGNE_HOVER_CLS} style={styleLigne(RD_ENTETE, RD_ENTETE, "#ffffff")}>
                <CellulesFigees compte="" libelle={d.total_douane.libelle} gras />
                <Montants valeurs={valeurs(d.total_douane.montants, d.total_douane.total)} unite={unite} gras />
              </tr>
              {d.srot.map((s) => (
                <tr key={`srot-${s.ligne}`} className={RD_LIGNE_HOVER_CLS} style={styleLigne(RD_LIGNE, RD_LIGNE_HOVER)}>
                  <CellulesFigees
                    compte={`SROT ${s.ligne}`}
                    libelle={
                      <span>
                        Report SROT · {s.libelle ?? "—"} <span className="text-[11px] text-[#64748b]">({s.types.length} type(s))</span>
                      </span>
                    }
                  />
                  <Montants valeurs={valeurs(s.montants, s.total)} unite={unite} />
                </tr>
              ))}
            </tbody>
          </table>
        </div>
      </section>
      <Alertes d={d} />
    </div>
  );
}
