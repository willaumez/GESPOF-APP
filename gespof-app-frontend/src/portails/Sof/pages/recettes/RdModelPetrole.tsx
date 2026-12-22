import { Fragment, useEffect, useMemo, useState, type CSSProperties, type ReactNode } from "react";
import { Link, useSearchParams } from "react-router-dom";
import { useQuery } from "@tanstack/react-query";
import { Download, FileSpreadsheet, Loader2 } from "lucide-react";
import { toast } from "sonner";
import { SofPageHeader } from "@/portails/Sof/components/layout/SofPageHeader";
import { SofChargement, SOF_CHARGEMENT_DONNEES } from "@/portails/Sof/components/SofTableChargement";
import { SofUniteSeg } from "@/portails/Sof/components/SofUniteSeg";
import {
  Dialog,
  DialogContent,
  DialogDescription,
  DialogFooter,
  DialogHeader,
  DialogTitle,
} from "@/shared/components/ui/dialog";
import { useContexteRequetesSof } from "@/portails/Sof/hooks/useContexteRequetesSof";
import { cn } from "@/shared/lib/utils";
import { formaterSelonUnite, libelleUniteCourt, UNITE_MONTANT_DEFAUT, type UniteMontant } from "@/portails/Sof/lib/unite-montant";
import type { ContexteRequetesSof } from "@/portails/Sof/api/commun/contexte-requetes";
import {
  optionsRdModelPetrole,
  optionsSynthesePetrole,
  type RdModelPetrole,
  type SynthesePetrole,
} from "@/portails/Sof/api/recettes/traitement-petrole";

type FeuilleExportPetrole = "rd-model" | "srot" | "annuelle";

const FEUILLES_EXPORT_PETROLE: Array<{ id: FeuilleExportPetrole; libelle: string }> = [
  { id: "rd-model", libelle: "RD Model" },
  { id: "srot", libelle: "Report SROT" },
  { id: "annuelle", libelle: "Vue annuelle" },
];
const NOM_FEUILLE_EXPORT: Record<FeuilleExportPetrole, string> = {
  "rd-model": "RD Model",
  srot: "Report SROT",
  annuelle: "Vue annuelle",
};
const SOF_VERT = "#2a7f62";

/**
 * Recettes pétrolières › RD Model et contrôle OP BEAC (à la place de « Détail par société »).
 * - RD Model › Pétrole : mois de la période seulement, report SROT du mois ;
 * - Contrôle OP BEAC : paiements OP BEAC de la période comparés aux montants retenus ;
 * - Vue annuelle : les douze mois (mois ou cumul), report SROT annuel.
 * Les données viennent de « Traitement du mois » (extraction, qualification, clôture).
 */

type Onglet = "rd-model" | "controle-beac" | "annuelle";

const ONGLETS: Array<{ id: Onglet; libelle: string }> = [
  { id: "rd-model", libelle: "RD Model" },
  { id: "controle-beac", libelle: "Contrôle OP BEAC" },
  { id: "annuelle", libelle: "Vue annuelle" },
];

function lireOnglet(valeur: string | null): Onglet {
  if (valeur === "controle-beac" || valeur === "annuelle") return valeur;
  return "rd-model";
}

const CHEMIN_TRAITEMENT = "/sof/recettes/petrolieres/traitement";
const MONO = { fontFamily: '"IBM Plex Mono", ui-monospace, monospace', fontVariantNumeric: "tabular-nums" } as const;
const BOUTON =
  "inline-flex h-[38px] items-center gap-2 rounded-md border border-[#cbd5e1] bg-white px-3.5 text-[13.5px] font-semibold text-[#0f172a] hover:brightness-95 disabled:cursor-not-allowed disabled:opacity-50";

function dateFr(iso: string | null | undefined): string {
  if (!iso) return "—";
  const [a, m, j] = iso.slice(0, 10).split("-");
  return `${j}/${m}/${a}`;
}

function messageErreur(e: unknown): string {
  return e instanceof Error ? e.message : "Opération impossible.";
}

export default function RdModelPetrole() {
  const contexte = useContexteRequetesSof();
  const [parametres, setParametres] = useSearchParams();
  const onglet = lireOnglet(parametres.get("onglet"));
  const [unite, setUnite] = useState<UniteMontant>(UNITE_MONTANT_DEFAUT);
  const [exportOuvert, setExportOuvert] = useState(false);
  const [exportSelection, setExportSelection] = useState<FeuilleExportPetrole[]>(["rd-model", "srot"]);
  const [exportEnCours, setExportEnCours] = useState(false);
  const [feuilleActive, setFeuilleActive] = useState<FeuilleExportPetrole | null>(null);
  const rd = useQuery(optionsRdModelPetrole(contexte));
  const peutExporter = Boolean(rd.data);
  const moisPeriode = contexte.fin ? Number(contexte.fin.slice(5, 7)) : 12;
  const feuillesChoisies = useMemo(
    () => FEUILLES_EXPORT_PETROLE.filter((o) => exportSelection.includes(o.id)),
    [exportSelection],
  );
  const feuilleCourante = feuillesChoisies.find((o) => o.id === feuilleActive) ?? feuillesChoisies[0];
  const apercu = useMemo(
    () =>
      rd.data && feuilleCourante ? apercuFeuillePetrole(rd.data, feuilleCourante.id, moisPeriode) : null,
    [rd.data, feuilleCourante, moisPeriode],
  );

  useEffect(() => {
    if (!exportOuvert) {
      setFeuilleActive(null);
      return;
    }
    if (feuillesChoisies.length === 0) {
      setFeuilleActive(null);
      return;
    }
    setFeuilleActive((actuelle) =>
      actuelle && exportSelection.includes(actuelle) ? actuelle : feuillesChoisies[0]!.id,
    );
  }, [exportOuvert, exportSelection, feuillesChoisies]);

  function changerOnglet(id: Onglet) {
    const p = new URLSearchParams(parametres);
    p.set("onglet", id);
    setParametres(p, { replace: true });
  }

  function basculerExport(id: FeuilleExportPetrole) {
    setExportSelection((s) => (s.includes(id) ? s.filter((x) => x !== id) : [...s, id]));
  }

  async function confirmerExport() {
    if (!rd.data || exportSelection.length === 0) return;
    setExportEnCours(true);
    try {
      await exporterPetroleExcel(rd.data, exportSelection, moisPeriode);
      setExportOuvert(false);
      toast.success("Export Excel téléchargé.");
    } catch (e) {
      toast.error(messageErreur(e));
    } finally {
      setExportEnCours(false);
    }
  }

  const barreOnglets = (
    <div className="flex flex-wrap items-center justify-between gap-3">
      <div
        className="flex flex-wrap gap-1.5 rounded-lg border border-[#e2e8f0] bg-white p-1.5"
        role="tablist"
        aria-label="RD Model, contrôle OP BEAC et vue annuelle"
      >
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
        title="RD Model et contrôle OP BEAC"
        description="Recettes par société et type · contrôle OP BEAC — données du Traitement du mois."
        actions={
          <button
            type="button"
            className={BOUTON}
            disabled={!peutExporter}
            title={peutExporter ? undefined : "Données RD Model indisponibles."}
            onClick={() => {
              setExportSelection(onglet === "annuelle" ? ["annuelle"] : ["rd-model", "srot"]);
              setExportOuvert(true);
            }}
          >
            <Download size={16} />
            Exporter (Excel)
          </button>
        }
        onglets={barreOnglets}
      />
      <div role="tabpanel">
        {onglet === "controle-beac" ? (
          <ControleBeacPeriode contexte={contexte} unite={unite} />
        ) : (
          <OngletRdModel contexte={contexte} unite={unite} mode={onglet === "annuelle" ? "annuelle" : "mois"} />
        )}
      </div>

      <Dialog open={exportOuvert} onOpenChange={(o) => (o ? setExportOuvert(true) : setExportOuvert(false))}>
        <DialogContent className="flex max-h-[calc(100dvh-2rem)] w-auto min-w-[min(560px,calc(100vw-2rem))] max-w-[calc(100vw-2rem)] flex-col gap-0 overflow-hidden p-0 sm:max-w-[calc(100vw-2rem)]">
          <DialogHeader className="shrink-0 gap-1 space-y-0 border-b border-[#e2e8f0] px-5 py-4 text-left">
            <DialogTitle>Exporter · RD Model Pétrole</DialogTitle>
            <DialogDescription className="text-[12.5px]">
              Un seul fichier Excel : une feuille par case cochée. Aperçu des 4 premières lignes.
            </DialogDescription>
          </DialogHeader>
          <div className="min-h-0 flex-1 space-y-3 overflow-y-auto px-5 py-4">
            <div className="flex flex-wrap items-center gap-x-4 gap-y-2">
              <label className="flex cursor-pointer items-center gap-2 text-[13px] font-semibold text-[#0f172a]">
                <input
                  type="checkbox"
                  className="size-3.5 accent-[#1e6650]"
                  checked={exportSelection.length === FEUILLES_EXPORT_PETROLE.length}
                  onChange={() =>
                    setExportSelection(
                      exportSelection.length === FEUILLES_EXPORT_PETROLE.length
                        ? []
                        : FEUILLES_EXPORT_PETROLE.map((f) => f.id),
                    )
                  }
                />
                Tout sélectionner
              </label>
              {FEUILLES_EXPORT_PETROLE.map((o) => (
                <label key={o.id} className="flex cursor-pointer items-center gap-1.5 text-[13px] text-[#334155]">
                  <input
                    type="checkbox"
                    className="size-3.5 accent-[#1e6650]"
                    checked={exportSelection.includes(o.id)}
                    onChange={() => basculerExport(o.id)}
                  />
                  {o.libelle}
                </label>
              ))}
            </div>

            {feuilleCourante && apercu ? (
              <div className="overflow-hidden rounded border border-[#b0b0b0] bg-white">
                <div className="flex items-center gap-2 border-b border-[#d0d0d0] bg-[#f2f2f2] px-3 py-1.5">
                  <FileSpreadsheet className="size-3.5 shrink-0 text-[#64748b]" strokeWidth={1.6} />
                  <span className="text-[12px] text-[#475569]">
                    RD-Model-Petrole-{rd.data?.annee ?? "…"}.xlsx
                  </span>
                  <span className="text-[11px] text-[#94a3b8]">
                    · ligne 1 = en-têtes · lignes 2–5 = 4 premiers éléments · montants en M FCFA
                  </span>
                </div>
                <div className="overflow-x-auto bg-white">
                  <table className="w-max min-w-full border-collapse text-left font-[Calibri,Arial,Helvetica,sans-serif] text-[12px]">
                    <thead>
                      <tr className="bg-[#f3f3f3]">
                        <th className="sticky left-0 z-[1] w-9 border border-[#d4d4d4] bg-[#f3f3f3] px-1 py-0.5 text-center text-[10px] font-normal text-[#757575]" />
                        {apercu.colonnes.map((_, i) => (
                          <th
                            key={`lettre-${i}`}
                            className="min-w-[96px] border border-[#d4d4d4] px-2 py-0.5 text-center text-[10px] font-normal text-[#757575]"
                          >
                            {String.fromCharCode(65 + i)}
                          </th>
                        ))}
                      </tr>
                      <tr className="bg-[#f3f3f3]">
                        <th className="sticky left-0 z-[1] border border-[#d4d4d4] bg-[#f3f3f3] px-1 py-1 text-center text-[10px] font-normal text-[#757575]">
                          1
                        </th>
                        {apercu.colonnes.map((c) => (
                          <th
                            key={`entete-${c}`}
                            className="border border-[#d4d4d4] bg-[#f3f3f3] px-2 py-1 text-[12px] font-semibold text-[#0f172a]"
                            title={c}
                          >
                            {c}
                          </th>
                        ))}
                      </tr>
                    </thead>
                    <tbody>
                      {apercu.lignes.map((ligne, i) => (
                        <tr key={`ligne-${i + 2}`}>
                          <td className="sticky left-0 z-[1] border border-[#d4d4d4] bg-[#f3f3f3] px-1 py-1 text-center text-[10px] text-[#757575]">
                            {i + 2}
                          </td>
                          {apercu.colonnes.map((_, j) => (
                            <td
                              key={`cell-${i}-${j}`}
                              className="border border-[#d4d4d4] bg-white px-2 py-1 text-[12px] text-[#0f172a]"
                            >
                              {ligne[j] || <span className="text-[#cbd5e1]">&nbsp;</span>}
                            </td>
                          ))}
                        </tr>
                      ))}
                    </tbody>
                  </table>
                </div>
                <div className="flex items-end gap-0 overflow-x-auto border-t border-[#d0d0d0] bg-[#f2f2f2] px-1 pt-1">
                  {feuillesChoisies.map((o) => {
                    const active = o.id === (feuilleActive ?? feuilleCourante.id);
                    return (
                      <button
                        key={o.id}
                        type="button"
                        onClick={() => setFeuilleActive(o.id)}
                        className={cn(
                          "relative -mb-px max-w-[160px] truncate rounded-t-sm border px-3 py-1 text-[12px]",
                          active
                            ? "z-[1] border-[#b0b0b0] border-b-white bg-white font-semibold text-[#0f172a]"
                            : "border-transparent bg-[#e8e8e8] text-[#475569] hover:bg-[#eeeeee]",
                        )}
                        title={NOM_FEUILLE_EXPORT[o.id]}
                      >
                        {NOM_FEUILLE_EXPORT[o.id]}
                      </button>
                    );
                  })}
                </div>
              </div>
            ) : (
              <p className="m-0 rounded border border-dashed border-[#d4d4d4] px-3 py-6 text-center text-[13px] text-[#94a3b8]">
                Cochez au moins une feuille pour prévisualiser le format.
              </p>
            )}
          </div>
          <DialogFooter className="shrink-0 gap-2 rounded-none border-t border-[#e2e8f0] bg-transparent px-5 py-3.5 sm:justify-end">
            <button type="button" className={BOUTON} disabled={exportEnCours} onClick={() => setExportOuvert(false)}>
              Annuler
            </button>
            <button
              type="button"
              className="inline-flex h-[38px] items-center gap-2 rounded-md px-3.5 text-[13.5px] font-semibold text-white hover:brightness-95 disabled:opacity-50"
              style={{ background: SOF_VERT, border: `1px solid ${SOF_VERT}` }}
              disabled={exportEnCours || exportSelection.length === 0}
              onClick={() => void confirmerExport()}
            >
              {exportEnCours ? <Loader2 size={16} className="animate-spin" /> : null}
              Exporter
            </button>
          </DialogFooter>
        </DialogContent>
      </Dialog>
    </div>
  );
}

// ------------------------------------------------------------------ éléments communs

function Chargement({ compact = false }: { compact?: boolean }) {
  return (
    <SofChargement
      message={SOF_CHARGEMENT_DONNEES}
      compact={compact}
      minHeight={compact ? 160 : undefined}
      className="rounded-lg border border-[#e2e8f0] bg-white"
    />
  );
}

function Vide({ children }: { children: ReactNode }) {
  return (
    <div className="rounded-lg border border-[#e2e8f0] bg-white px-4 py-10 text-center text-[13.5px] text-[#64748b]">
      {children}
    </div>
  );
}

/** Largeurs colonnes figées RD Model (NIF + sociétés) + norme tableaux SOF. */
const RD_W_NIF = 118;
const RD_W_SOC = 240;
const RD_LEFT_SOC = RD_W_NIF;
const RD_STICKY_SHADOW = "inset -8px 0 8px -8px rgba(15, 23, 42, 0.12)";
const RD_TH = "#1e6650";
const RD_TH_BORDURE = "#14533f";
const RD_ENTETE = "#1e6650";
const RD_LIGNE = "#ffffff";
const RD_LIGNE_HOVER = "#f8fafc";
const RD_TEXTE = "#0f172a";
const RD_TYPE = "#e3f1ea";
const RD_TYPE_HOVER = "#d4ebe0";
const RD_TYPE_TEXTE = "#1e6650";
const RD_ALERTE = "#f8d0d4";
const RD_ALERTE_HOVER = "#f3b8be";
const RD_ALERTE_TEXTE = "#9f1239";
const RD_BORDURE = "#cbd5e1";
const RD_LIGNE_HOVER_CLS =
  "[&>td]:bg-[var(--rd-fond)] hover:[&>td]:bg-[var(--rd-hover)] transition-colors [&>td]:transition-colors";
const styleTh = { background: RD_TH, borderColor: RD_TH_BORDURE, color: "#ffffff" } as const;

function Section({ titre, sousTitre, outils, children }: { titre: string; sousTitre?: ReactNode; outils?: ReactNode; children: ReactNode }) {
  return (
    <section className="min-w-0 overflow-hidden rounded-lg border border-[#e2e8f0] bg-white">
      <div className="flex flex-wrap items-end gap-x-4 gap-y-3 border-b border-[#e2e8f0] bg-white px-4 py-3">
        <div className="flex min-w-0 flex-col gap-0.5 pb-0.5">
          <span className="text-[15px] font-semibold text-[#0f172a]">{titre}</span>
          {sousTitre ? <span className="text-[12.5px] text-[#64748b]">{sousTitre}</span> : null}
        </div>
        {outils ? <div className="ml-auto flex flex-wrap items-end gap-x-3 gap-y-2">{outils}</div> : null}
      </div>
      {children}
    </section>
  );
}

type Colonne<T> = { titre: string; droite?: boolean; largeur: string; rendu: (l: T) => ReactNode };

function Tableau<T extends { id: number }>({ colonnes, lignes, vide, largeurMin = 960 }: { colonnes: Colonne<T>[]; lignes: T[]; vide: string; largeurMin?: number }) {
  const grille = colonnes.map((c) => c.largeur).join(" ");
  return (
    <div className="overflow-x-auto">
      <div style={{ minWidth: largeurMin }}>
        <div className="grid" style={{ gridTemplateColumns: grille, background: RD_TH }}>
          {colonnes.map((c, i) => (
            <div
              key={`${c.titre}-${i}`}
              className={cn(
                "border px-2.5 py-2 text-[11px] font-semibold uppercase tracking-[0.04em] text-white",
                c.droite && "text-right",
              )}
              style={{ borderColor: RD_TH_BORDURE }}
            >
              {c.titre}
            </div>
          ))}
        </div>
        {lignes.length === 0 ? (
          <div className="px-4 py-8 text-center text-[13.5px] text-[#64748b]">{vide}</div>
        ) : (
          lignes.map((l) => (
            <div key={l.id} className="grid min-h-[44px] border-b border-[#eef2f4] text-[13px]" style={{ gridTemplateColumns: grille }}>
              {colonnes.map((c, i) => (
                <div key={i} className={cn("flex min-w-0 items-center border-x border-[#cbd5e1] px-2.5 py-1.5", c.droite && "justify-end")}>
                  {c.rendu(l)}
                </div>
              ))}
            </div>
          ))
        )}
      </div>
    </div>
  );
}

/** Contrôle OP BEAC de la période : il suppose une extraction faite dans « Traitement du mois ». */
function ControleBeacPeriode({ contexte, unite }: { contexte: ContexteRequetesSof; unite: UniteMontant }) {
  const synthese = useQuery(optionsSynthesePetrole(contexte));
  if (synthese.isPending) return <Chargement />;
  if (synthese.isError) return <Vide>{messageErreur(synthese.error)}</Vide>;
  if (!synthese.data.execution) {
    return (
      <Vide>
        Aucune extraction pour cette période.{" "}
        <Link className="font-semibold text-[#1e6650] underline" to={CHEMIN_TRAITEMENT}>
          Lancer l’extraction dans « Traitement du mois »
        </Link>
      </Vide>
    );
  }
  return <OngletControleBeac synthese={synthese.data} unite={unite} />;
}

// ------------------------------------------------------------------ RD Model

function millions(v: string): number {
  return Number(v) / 1e6;
}

/** Aperçu Excel (4 premières lignes de données, montants en M FCFA). */
function apercuFeuillePetrole(
  rd: RdModelPetrole,
  id: FeuilleExportPetrole,
  moisPeriode: number,
): { colonnes: string[]; lignes: string[][] } {
  const fmt = (v: string | number) => {
    const n = typeof v === "number" ? v : Number(String(v).replace(/[\s\u00A0\u202F']/g, "").replace(",", ".")) / 1e6;
    return Number.isFinite(n) ? n.toFixed(2) : "";
  };
  const pad = (lignes: string[][], cols: number) => {
    while (lignes.length < 4) lignes.push(Array.from({ length: cols }, () => ""));
    return lignes.slice(0, 4);
  };
  const index = Math.min(11, Math.max(0, moisPeriode - 1));

  if (id === "srot") {
    const colonnes = ["Ligne", "Libellé SROT", ...rd.mois, "Total"];
    const lignes = rd.srot.map((s) => [
      s.ligne,
      s.libelle ?? "—",
      ...s.montants.map((m) => fmt(m)),
      fmt(s.total),
    ]);
    return { colonnes, lignes: pad(lignes, colonnes.length) };
  }

  if (id === "rd-model") {
    const moisLib = rd.mois[index] ?? "…";
    const colonnes = ["NIF", "Sociétés pétrolières", moisLib];
    const lignes: string[][] = [];
    for (const bloc of rd.blocs) {
      lignes.push([bloc.cle_bloc ?? bloc.type, bloc.libelle, fmt(bloc.montants[index] ?? "0")]);
      for (const l of bloc.lignes) {
        lignes.push([l.code, l.libelle, fmt(l.montants[index] ?? "0")]);
      }
    }
    return { colonnes, lignes: pad(lignes, colonnes.length) };
  }

  const colonnes = ["NIF", "Sociétés pétrolières", ...rd.mois, "Total"];
  const lignes: string[][] = [];
  for (const bloc of rd.blocs) {
    lignes.push([
      bloc.cle_bloc ?? bloc.type,
      bloc.libelle,
      ...bloc.montants.map((m) => fmt(m)),
      fmt(bloc.total),
    ]);
    for (const l of bloc.lignes) {
      lignes.push([l.code, l.libelle, ...l.montants.map((m) => fmt(m)), fmt(l.total)]);
    }
  }
  return { colonnes, lignes: pad(lignes, colonnes.length) };
}

/** Export Excel : feuilles RD Model (mois), Report SROT et/ou Vue annuelle. */
async function exporterPetroleExcel(
  rd: RdModelPetrole,
  feuilles: FeuilleExportPetrole[],
  moisPeriode: number,
) {
  const XLSX = await import("xlsx");
  const classeur = XLSX.utils.book_new();
  const formater = (feuille: ReturnType<typeof XLSX.utils.aoa_to_sheet>) => {
    for (const cle of Object.keys(feuille)) {
      const cellule = feuille[cle] as { t?: string; z?: string } | undefined;
      if (!cle.startsWith("!") && cellule?.t === "n") cellule.z = "#,##0.00";
    }
  };
  const index = Math.min(11, Math.max(0, moisPeriode - 1));
  const nombresAnnee = (montants: string[], total: string) => [...montants.map(millions), millions(total)];
  const montantMois = (montants: string[]) => millions(montants[index] ?? "0");
  const colsAnnee = [{ wch: 14 }, { wch: 44 }, ...rd.mois.map(() => ({ wch: 14 })), { wch: 13 }];
  const colsMois = [{ wch: 14 }, { wch: 44 }, { wch: 14 }];

  if (feuilles.includes("rd-model")) {
    const moisLib = rd.mois[index] ?? "Mois";
    const lignes: Array<Array<string | number | null>> = [["NIF", "Sociétés pétrolières", moisLib]];
    for (const bloc of rd.blocs) {
      lignes.push([bloc.cle_bloc ?? bloc.type, bloc.libelle, montantMois(bloc.montants)]);
      for (const l of bloc.lignes) {
        lignes.push([l.code, l.libelle, montantMois(l.montants)]);
      }
      lignes.push([]);
    }
    lignes.push(["", rd.pied.total_net.libelle, montantMois(rd.pied.total_net.montants)]);
    const feuille = XLSX.utils.aoa_to_sheet(lignes);
    formater(feuille);
    feuille["!cols"] = colsMois;
    XLSX.utils.book_append_sheet(classeur, feuille, "RD Model");
  }

  if (feuilles.includes("srot")) {
    const lignes: Array<Array<string | number | null>> = [["Ligne", "Libellé SROT", ...rd.mois, "Total"]];
    for (const s of rd.srot) {
      lignes.push([s.ligne, s.libelle ?? "—", ...nombresAnnee(s.montants, s.total)]);
    }
    const feuille = XLSX.utils.aoa_to_sheet(lignes);
    formater(feuille);
    feuille["!cols"] = colsAnnee;
    XLSX.utils.book_append_sheet(classeur, feuille, "Report SROT");
  }

  if (feuilles.includes("annuelle")) {
    const lignes: Array<Array<string | number | null>> = [
      ["NIF", "Sociétés pétrolières", ...rd.mois, "Total"],
    ];
    for (const bloc of rd.blocs) {
      lignes.push([bloc.cle_bloc ?? bloc.type, bloc.libelle, ...nombresAnnee(bloc.montants, bloc.total)]);
      for (const l of bloc.lignes) {
        lignes.push([l.code, l.libelle, ...nombresAnnee(l.montants, l.total)]);
      }
      lignes.push([]);
    }
    lignes.push([
      "",
      rd.pied.total_net.libelle,
      ...nombresAnnee(rd.pied.total_net.montants, rd.pied.total_net.total),
    ]);
    const feuille = XLSX.utils.aoa_to_sheet(lignes);
    formater(feuille);
    feuille["!cols"] = colsAnnee;
    XLSX.utils.book_append_sheet(classeur, feuille, "Vue annuelle");
  }

  XLSX.writeFile(classeur, `RD-Model-Petrole-${rd.annee}.xlsx`);
}

function montantRd(valeur: string, unite: UniteMontant): string {
  const n = Number(String(valeur).replace(/[\s\u00A0\u202F']/g, "").replace(",", "."));
  if (!Number.isFinite(n) || n === 0) return "-";
  return formaterSelonUnite(valeur, unite);
}

function OngletRdModel({
  contexte,
  unite,
  mode,
}: {
  contexte: ContexteRequetesSof;
  unite: UniteMontant;
  mode: "mois" | "annuelle";
}) {
  const rd = useQuery(optionsRdModelPetrole(contexte));
  if (rd.isPending) return <Chargement compact />;
  if (rd.isError) return <Vide>{messageErreur(rd.error)}</Vide>;
  const d = rd.data;
  const annuelle = mode === "annuelle";
  const colonnesSouples = !annuelle;

  const cellulesStickies = (code: string, libelle: ReactNode, gras?: boolean) => (
    <>
      <td
        className={cn("sticky z-[2] border px-2 py-1 whitespace-nowrap", gras && "font-semibold")}
        style={{ left: 0, width: RD_W_NIF, minWidth: RD_W_NIF, borderColor: RD_BORDURE, ...MONO }}
      >
        {code || "\u00A0"}
      </td>
      <td
        className={cn("sticky z-[2] min-w-0 border px-2 py-1", gras && "font-semibold")}
        style={{
          left: RD_LEFT_SOC,
          ...(colonnesSouples ? {} : { width: RD_W_SOC, minWidth: RD_W_SOC }),
          borderColor: RD_BORDURE,
          boxShadow: RD_STICKY_SHADOW,
        }}
      >
        {libelle}
      </td>
    </>
  );

  const styleLigne = (fond: string, hover: string, couleur: string = RD_TEXTE): CSSProperties =>
    ({
      ["--rd-fond" as string]: fond,
      ["--rd-hover" as string]: hover,
      color: couleur,
    });

  const moisPeriode = contexte.fin ? Number(contexte.fin.slice(5, 7)) : 0;
  const indexMoisCourant = moisPeriode >= 1 && moisPeriode <= 12 ? moisPeriode - 1 : 0;
  const indexTeinte = annuelle ? indexMoisCourant : null;

  const valeursLigne = (montants: string[], total: string): Array<string | number> => {
    if (!annuelle) return [montants[indexMoisCourant] ?? "0"];
    return [...montants, total];
  };

  const libellesColonnes = !annuelle
    ? [(d.mois[indexMoisCourant] ?? "…").toLocaleLowerCase("fr-FR")]
    : [...d.mois.map((m) => m.toLocaleLowerCase("fr-FR")), "TOTAL"];

  const celluleMontantsTeintes = (montants: string[], total: string, gras?: boolean, fond?: string) =>
    valeursLigne(montants, total).map((m, i) => {
      const moisCourant = fond == null && indexTeinte != null && i === indexTeinte;
      const texte = typeof m === "number" ? formaterSelonUnite(m.toFixed(2), unite) : montantRd(m, unite);
      return (
        <td
          key={i}
          className={cn("border px-1.5 py-1 text-center tabular-nums whitespace-nowrap", gras && "font-semibold")}
          style={{
            borderColor: fond ? RD_TH_BORDURE : RD_BORDURE,
            background: fond ?? (moisCourant ? RD_TYPE : undefined),
            color: fond ? "#ffffff" : undefined,
            ...MONO,
          }}
        >
          {typeof m === "number" ? (Math.abs(m) < 0.005 ? "-" : texte) : texte}
        </td>
      );
    });

  const enteteMois = (
    <>
      <th
        className="sticky z-[3] border px-2 py-2 text-left"
        style={{ left: 0, width: RD_W_NIF, minWidth: RD_W_NIF, ...styleTh }}
      >
        NIF
      </th>
      <th
        className="sticky z-[3] border px-2 py-2 text-left"
        style={{
          left: RD_LEFT_SOC,
          ...(colonnesSouples ? {} : { width: RD_W_SOC, minWidth: RD_W_SOC }),
          boxShadow: RD_STICKY_SHADOW,
          ...styleTh,
        }}
      >
        Sociétés pétrolières
      </th>
      {libellesColonnes.map((m, i) => {
        const moisCourant = indexTeinte != null && i === indexTeinte && m !== "TOTAL";
        return (
          <th
            key={`${m}-${i}`}
            className="border px-1.5 py-2 text-center font-semibold whitespace-nowrap"
            style={
              moisCourant
                ? { background: RD_TYPE, borderColor: RD_TH_BORDURE, color: RD_TYPE_TEXTE }
                : styleTh
            }
          >
            {m === "TOTAL" ? "TOTAL" : m}
          </th>
        );
      })}
    </>
  );

  return (
    <div className="flex flex-col gap-[18px]">
      <section className="min-w-0 overflow-hidden rounded-lg border border-[#e2e8f0] bg-white">
        <div className="flex flex-wrap items-end gap-x-4 gap-y-3 border-b border-[#e2e8f0] bg-white px-4 py-3">
          <div className="flex min-w-0 flex-col gap-0.5 pb-0.5">
            <span className="text-[15px] font-semibold text-[#0f172a]">
              {annuelle
                ? `Vue annuelle ${d.annee}`
                : `RD Model › Pétrole ${d.mois[indexMoisCourant] ?? ""} ${d.annee}`}
            </span>
            {annuelle ? (
              <span className="text-[12.5px] text-[#64748b]">
                Montants en {libelleUniteCourt(unite)}
                {indexMoisCourant != null ? ` · mois de période : ${d.mois[indexMoisCourant]}` : ""}
              </span>
            ) : null}
          </div>
        </div>
        <div className="overflow-x-auto">
          <table
            className={cn(
              "w-full border-separate text-[12px] text-[#0f172a]",
              annuelle ? "min-w-[1680px]" : "table-fixed",
            )}
            style={{ borderSpacing: 0 }}
          >
            {colonnesSouples ? (
              <colgroup>
                <col style={{ width: RD_W_NIF }} />
                <col />
                <col />
              </colgroup>
            ) : null}
            <thead>
              <tr className="text-[11px] font-semibold uppercase tracking-[0.04em] text-white">{enteteMois}</tr>
            </thead>
            <tbody>
              {d.blocs.map((b) => (
                <Fragment key={b.type}>
                  <tr className={RD_LIGNE_HOVER_CLS} style={styleLigne(RD_TYPE, RD_TYPE_HOVER, RD_TYPE_TEXTE)}>
                    {cellulesStickies(
                      b.cle_bloc ?? b.type,
                      <span>
                        {b.libelle}
                        <span className="ml-1.5 text-[11px] font-normal text-[#5a8f78]">
                          ({b.type} · {b.ligne_srot})
                        </span>
                      </span>,
                      true,
                    )}
                    {celluleMontantsTeintes(b.montants, b.total, true)}
                  </tr>
                  {b.lignes.map((l, i) => {
                    const alerte = l.genre === "non_prevue" || l.genre === "exceptionnelle";
                    return (
                      <tr
                        key={`${b.type}-${i}`}
                        className={RD_LIGNE_HOVER_CLS}
                        style={styleLigne(
                          alerte ? RD_ALERTE : RD_LIGNE,
                          alerte ? RD_ALERTE_HOVER : RD_LIGNE_HOVER,
                          alerte ? RD_ALERTE_TEXTE : RD_TEXTE,
                        )}
                      >
                        {cellulesStickies(
                          l.code,
                          l.genre === "non_prevue" ? (
                            <span title={(l.societes ?? []).map((s) => s.nom).join(", ")}>{l.libelle}</span>
                          ) : l.genre === "exceptionnelle" ? (
                            <span className="italic">{l.libelle}</span>
                          ) : (
                            <span className="pl-2">{l.libelle}</span>
                          ),
                        )}
                        {celluleMontantsTeintes(l.montants, l.total)}
                      </tr>
                    );
                  })}
                </Fragment>
              ))}
              <tr className={RD_LIGNE_HOVER_CLS} style={styleLigne(RD_ENTETE, RD_ENTETE, "#ffffff")}>
                <td
                  colSpan={2}
                  className="sticky z-[2] border px-2 py-1 text-left font-semibold"
                  style={{
                    left: 0,
                    ...(colonnesSouples ? {} : { width: RD_W_NIF + RD_W_SOC, minWidth: RD_W_NIF + RD_W_SOC }),
                    borderColor: RD_TH_BORDURE,
                    background: RD_ENTETE,
                    color: "#ffffff",
                    boxShadow: RD_STICKY_SHADOW,
                  }}
                >
                  {d.pied.total_net.libelle}
                </td>
                {celluleMontantsTeintes(d.pied.total_net.montants, d.pied.total_net.total, true, RD_ENTETE)}
              </tr>
            </tbody>
          </table>
        </div>
      </section>

      <Section titre="Report SROT">
        <div className="overflow-x-auto">
          <table
            className={cn(
              "w-full border-separate text-[12px] text-[#0f172a]",
              annuelle ? "min-w-[1680px]" : "table-fixed",
            )}
            style={{ borderSpacing: 0 }}
          >
            {colonnesSouples ? (
              <colgroup>
                <col style={{ width: RD_W_NIF }} />
                <col />
                <col />
              </colgroup>
            ) : null}
            <thead>
              <tr className="text-[11px] font-semibold uppercase tracking-[0.04em] text-white">
                <th
                  className="sticky z-[3] border px-2 py-2 text-left"
                  style={{ left: 0, width: RD_W_NIF, minWidth: RD_W_NIF, ...styleTh }}
                >
                  Ligne
                </th>
                <th
                  className="sticky z-[3] border px-2 py-2 text-left"
                  style={{
                    left: RD_LEFT_SOC,
                    ...(colonnesSouples ? {} : { width: RD_W_SOC, minWidth: RD_W_SOC }),
                    boxShadow: RD_STICKY_SHADOW,
                    ...styleTh,
                  }}
                >
                  Libellé SROT
                </th>
                {libellesColonnes.map((m, i) => {
                  const moisCourant = indexTeinte != null && i === indexTeinte && m !== "TOTAL";
                  return (
                    <th
                      key={`srot-${m}-${i}`}
                      className="border px-1.5 py-2 text-center font-semibold whitespace-nowrap"
                      style={
                        moisCourant
                          ? { background: RD_TYPE, borderColor: RD_TH_BORDURE, color: RD_TYPE_TEXTE }
                          : styleTh
                      }
                    >
                      {m === "TOTAL" ? "TOTAL" : m}
                    </th>
                  );
                })}
              </tr>
            </thead>
            <tbody>
              {d.srot.map((s) => (
                <tr key={`srot-${s.ligne}`} className={RD_LIGNE_HOVER_CLS} style={styleLigne(RD_LIGNE, RD_LIGNE_HOVER)}>
                  {cellulesStickies(
                    s.ligne,
                    <span>
                      {s.libelle ?? "—"}{" "}
                      <span className="text-[11px] text-[#64748b]">({s.types.join(" + ")})</span>
                    </span>,
                  )}
                  {celluleMontantsTeintes(s.montants, s.total)}
                </tr>
              ))}
            </tbody>
          </table>
        </div>
      </Section>

      {d.signalements.length > 0 ? (
        <div className="rounded-lg border border-[#fde68a] bg-[#fffbeb] px-4 py-3 text-[12.5px] text-[#92400e]">
          {d.signalements.map((s) => (
            <p key={s} className="m-0">
              {s}
            </p>
          ))}
        </div>
      ) : null}
    </div>
  );
}

// ------------------------------------------------------------------ Contrôle OP BEAC

function OngletControleBeac({ synthese, unite }: { synthese: SynthesePetrole; unite: UniteMontant }) {
  const c = synthese.controle_beac;
  const paiements = c.non_rapproches.map((p, i) => ({ ...p, id: i }));
  const lignes = [
    ...c.types.map((t) => ({ ...t, total: false as const })),
    { type: "total", libelle: "Total", op_beac: c.total_op_beac, gespof: c.total_gespof, ecart: c.ecart, total: true as const },
  ];

  const styleLigne = (fond: string, hover: string, couleur: string = RD_TEXTE): CSSProperties =>
    ({
      ["--rd-fond" as string]: fond,
      ["--rd-hover" as string]: hover,
      color: couleur,
    });

  const celluleMontant = (valeur: string, options?: { gras?: boolean; ecart?: boolean; fond?: string }) => {
    const n = Number(String(valeur).replace(/[\s\u00A0\u202F']/g, "").replace(",", "."));
    const zero = Number.isFinite(n) && n === 0;
    const fond = options?.fond;
    const couleurEcart = !fond && options?.ecart ? (zero ? "#047857" : "#be123c") : fond ? "#ffffff" : undefined;
    return (
      <td
        className={cn("border px-2 py-1.5 text-center tabular-nums whitespace-nowrap", options?.gras && "font-semibold")}
        style={{
          borderColor: fond ? RD_TH_BORDURE : RD_BORDURE,
          background: fond,
          color: couleurEcart,
          ...MONO,
        }}
      >
        {zero ? "-" : formaterSelonUnite(valeur, unite)}
      </td>
    );
  };

  return (
    <div className="flex flex-col gap-[18px]">
      <section className="min-w-0 overflow-hidden rounded-lg border border-[#e2e8f0] bg-white">
        <div className="flex flex-wrap items-end gap-x-4 gap-y-3 border-b border-[#e2e8f0] bg-white px-4 py-3">
          <div className="flex min-w-0 flex-col gap-0.5 pb-0.5">
            <span className="text-[15px] font-semibold text-[#0f172a]">Contrôle OP BEAC par type</span>
            <span className="text-[12.5px] text-[#64748b]">
              Paiements OP BEAC (code motif rattaché au type) comparés aux montants retenus dans GESPOF (
              {libelleUniteCourt(unite)}).
            </span>
          </div>
        </div>
        <div className="overflow-x-auto">
          <table className="w-full min-w-[720px] border-separate text-[12px] text-[#0f172a]" style={{ borderSpacing: 0 }}>
            <thead>
              <tr className="text-[11px] font-semibold uppercase tracking-[0.04em] text-white">
                <th
                  className="sticky z-[3] border px-2 py-2 text-left"
                  style={{ left: 0, minWidth: 220, boxShadow: RD_STICKY_SHADOW, ...styleTh }}
                >
                  Type
                </th>
                {["OP BEAC", "GESPOF", "Écart"].map((titre) => (
                  <th
                    key={titre}
                    className="border px-2 py-2 text-center font-semibold whitespace-nowrap"
                    style={{ ...styleTh, minWidth: 120 }}
                  >
                    {titre}
                  </th>
                ))}
              </tr>
            </thead>
            <tbody>
              {lignes.map((t) => (
                <tr
                  key={t.type}
                  className={RD_LIGNE_HOVER_CLS}
                  style={styleLigne(
                    t.total ? RD_ENTETE : RD_LIGNE,
                    t.total ? RD_ENTETE : RD_LIGNE_HOVER,
                    t.total ? "#ffffff" : RD_TEXTE,
                  )}
                >
                  <td
                    className={cn("sticky z-[2] border px-2 py-1.5", t.total && "font-semibold")}
                    style={{
                      left: 0,
                      minWidth: 220,
                      borderColor: t.total ? RD_TH_BORDURE : RD_BORDURE,
                      background: t.total ? RD_ENTETE : undefined,
                      color: t.total ? "#ffffff" : undefined,
                      boxShadow: RD_STICKY_SHADOW,
                    }}
                  >
                    {t.libelle}
                  </td>
                  {celluleMontant(t.op_beac, { gras: t.total, fond: t.total ? RD_ENTETE : undefined })}
                  {celluleMontant(t.gespof, { gras: t.total, fond: t.total ? RD_ENTETE : undefined })}
                  {celluleMontant(t.ecart, { gras: t.total, ecart: !t.total, fond: t.total ? RD_ENTETE : undefined })}
                </tr>
              ))}
            </tbody>
          </table>
        </div>
      </section>

      <Section
        titre={`Paiements OP BEAC non rapprochés (${c.non_rapproches.length})`}
        sousTitre="Paiements qu’aucune opération retenue ou à qualifier ne justifie."
      >
        <Tableau
          colonnes={[
            { titre: "Date", largeur: "92px", rendu: (p) => <span style={MONO}>{dateFr(p.date)}</span> },
            { titre: "N° règlement", largeur: "110px", rendu: (p) => <span style={MONO}>{p.n_regl ?? "—"}</span> },
            { titre: "Tiers", largeur: "minmax(200px,1.5fr)", rendu: (p) => <span className="truncate">{p.tiers ?? p.matricule ?? "—"}</span> },
            { titre: "Motif", largeur: "minmax(200px,1.3fr)", rendu: (p) => <span className="truncate">{p.motif}</span> },
            { titre: "Type", largeur: "150px", rendu: (p) => p.type_libelle ?? "—" },
            { titre: "Montant", droite: true, largeur: "140px", rendu: (p) => <span style={MONO}>{formaterSelonUnite(p.montant, unite)}</span> },
          ]}
          lignes={paiements}
          vide="Tous les paiements OP BEAC sont rapprochés."
        />
      </Section>
    </div>
  );
}
