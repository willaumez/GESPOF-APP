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
import { formaterSelonUnite, libelleUniteCourt, type UniteMontant } from "@/portails/Sof/lib/unite-montant";
import {
  optionsRdModelDouane,
  type BlocRdModelDouane,
  type RdModelDouane as EtatRdModelDouane,
} from "@/portails/Sof/api/recettes/traitement-douane";

type FeuilleExportDouane = "rd-model" | "annuelle";

const FEUILLES_EXPORT_DOUANE: Array<{ id: FeuilleExportDouane; libelle: string }> = [
  { id: "rd-model", libelle: "RD Model" },
  { id: "annuelle", libelle: "Vue annuelle" },
];
const NOM_FEUILLE_EXPORT_DOUANE: Record<FeuilleExportDouane, string> = {
  "rd-model": "RD Model",
  annuelle: "Vue annuelle",
};

/**
 * Recettes douanières › RD Model et vue annuelle (à la place de l'ancienne « Vue annuelle »).
 * - RD Model › Douanes : un bloc par type, une ligne par compte, le total du type, TOTAL DOUANE,
 *   colonne = mois de la période seulement ; export Excel au format RD Model ;
 * - Vue annuelle : les douze mois, en mois ou en cumul ; le mois de la période est teinté.
 * Données de « Traitement du mois » (lignes retenues, mois de la date d'encaissement retenue).
 */

type Onglet = "rd-model" | "annuelle";

const ONGLETS: Array<{ id: Onglet; libelle: string }> = [
  { id: "rd-model", libelle: "RD Model" },
  { id: "annuelle", libelle: "Vue annuelle" },
];

const CHEMIN_TRAITEMENT = "/sof/recettes/douanieres/traitement";
const MONO = { fontFamily: '"IBM Plex Mono", ui-monospace, monospace', fontVariantNumeric: "tabular-nums" } as const;

const RD_W_TYPE = 72;
const RD_W_COMPTE = 104;
const RD_W_LIBELLE = 300;
const RD_STICKY_SHADOW = "inset -8px 0 8px -8px rgba(15, 23, 42, 0.12)";
/** En-tête de colonnes = sidebar SOF (norme tableaux référentiel / Comptes). */
const RD_TH = "#1e6650";
const RD_TH_BORDURE = "#14533f";
const RD_ENTETE = "#1e6650";
const RD_LIGNE = "#ffffff";
const RD_LIGNE_HOVER = "#f8fafc";
const RD_TEXTE = "#0f172a";
const RD_TYPE = "#e3f1ea";
const RD_TYPE_TEXTE = "#1e6650";
const RD_BORDURE = "#cbd5e1";
const SOF_VERT = "#2a7f62";
const BOUTON =
  "inline-flex h-[38px] items-center gap-2 rounded-md border border-[#cbd5e1] bg-white px-3.5 text-[13.5px] font-semibold text-[#0f172a] hover:brightness-95 disabled:cursor-not-allowed disabled:opacity-50";
const BOUTON_VERT =
  "inline-flex h-[38px] items-center gap-2 rounded-md px-3.5 text-[13.5px] font-semibold text-white hover:brightness-95 disabled:cursor-not-allowed disabled:opacity-50";
const DIALOG_PIED = "m-0 gap-2 rounded-none border-t border-[#e2e8f0] bg-transparent px-5 py-3.5 sm:justify-end";
const RD_LIGNE_HOVER_CLS =
  "[&>td:not(.rd-type)]:bg-[var(--rd-fond)] hover:[&>td:not(.rd-type)]:bg-[var(--rd-hover)] [&>td:not(.rd-type)]:transition-colors";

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

export default function RdModelDouane() {
  const contexte = useContexteRequetesSof();
  const [parametres, setParametres] = useSearchParams();
  const onglet: Onglet = parametres.get("onglet") === "annuelle" ? "annuelle" : "rd-model";
  // RD Model en millions à l'affichage (montants stockés en FCFA).
  const [unite, setUnite] = useState<UniteMontant>("M");
  const [exportOuvert, setExportOuvert] = useState(false);
  const [exportSelection, setExportSelection] = useState<FeuilleExportDouane[]>(["rd-model", "annuelle"]);
  const [exportEnCours, setExportEnCours] = useState(false);
  const [feuilleActive, setFeuilleActive] = useState<FeuilleExportDouane | null>(null);
  const rd = useQuery(optionsRdModelDouane(contexte));
  const moisPeriode = contexte.fin ? Number(contexte.fin.slice(5, 7)) : 12;
  const peutExporter = Boolean(rd.data && rd.data.executions.length > 0);
  const feuillesChoisies = useMemo(
    () => FEUILLES_EXPORT_DOUANE.filter((o) => exportSelection.includes(o.id)),
    [exportSelection],
  );
  const feuilleCourante = feuillesChoisies.find((o) => o.id === feuilleActive) ?? feuillesChoisies[0];
  const apercu = useMemo(
    () =>
      rd.data && feuilleCourante
        ? apercuFeuilleDouane(rd.data, feuilleCourante.id, moisPeriode)
        : null,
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

  function basculerExport(id: FeuilleExportDouane) {
    setExportSelection((s) => (s.includes(id) ? s.filter((x) => x !== id) : [...s, id]));
  }

  async function confirmerExport() {
    if (!rd.data || exportSelection.length === 0) return;
    setExportEnCours(true);
    try {
      await exporterDouaneExcel(rd.data, moisPeriode, exportSelection);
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
        description="Recettes par compte et type · report SROT — données du Traitement du mois."
        actions={
          <button
            type="button"
            className={BOUTON}
            disabled={!peutExporter}
            title={peutExporter ? undefined : "Aucune extraction pour l’exercice."}
            onClick={() => {
              setExportSelection(onglet === "annuelle" ? ["annuelle"] : ["rd-model"]);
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

      <Dialog open={exportOuvert} onOpenChange={(o) => (o ? setExportOuvert(true) : setExportOuvert(false))}>
        <DialogContent className="flex max-h-[calc(100dvh-2rem)] w-auto min-w-[min(560px,calc(100vw-2rem))] max-w-[calc(100vw-2rem)] flex-col gap-0 overflow-hidden p-0 sm:max-w-[calc(100vw-2rem)]">
          <DialogHeader className="shrink-0 gap-1 space-y-0 border-b border-[#e2e8f0] px-5 py-4 text-left">
            <DialogTitle>Exporter · RD Model Douanes</DialogTitle>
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
                  checked={exportSelection.length === FEUILLES_EXPORT_DOUANE.length}
                  onChange={() =>
                    setExportSelection(
                      exportSelection.length === FEUILLES_EXPORT_DOUANE.length
                        ? []
                        : FEUILLES_EXPORT_DOUANE.map((f) => f.id),
                    )
                  }
                />
                Tout sélectionner
              </label>
              {FEUILLES_EXPORT_DOUANE.map((o) => (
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
                    RD-Model-Douanes-{rd.data?.annee ?? "…"}.xlsx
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
                        title={NOM_FEUILLE_EXPORT_DOUANE[o.id]}
                      >
                        {NOM_FEUILLE_EXPORT_DOUANE[o.id]}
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
          <DialogFooter className={DIALOG_PIED}>
            <button type="button" className={BOUTON} disabled={exportEnCours} onClick={() => setExportOuvert(false)}>
              Annuler
            </button>
            <button
              type="button"
              className={BOUTON_VERT}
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

/** Colonne Types verticale (norme Comptes / référentiel). */
function CelluleTypeVerticale({
  libelle,
  rowSpan,
  titre,
}: {
  libelle: string;
  rowSpan: number;
  titre?: string;
}) {
  const peuDeLignes = rowSpan <= 3;
  const texte = peuDeLignes ? libelle.trim().split(/\s+/).join("\n") : libelle;
  return (
    <td
      rowSpan={rowSpan}
      className={cn(
        "rd-type sticky z-[2] border border-[#cbd5e1] bg-[#e3f1ea] px-1.5 py-2.5 text-center align-middle",
        peuDeLignes ? "min-w-[72px] w-[72px]" : "min-w-[64px] w-16",
      )}
      style={{ left: 0, width: RD_W_TYPE, minWidth: RD_W_TYPE, background: RD_TYPE }}
    >
      <span
        className={cn(
          "inline-block text-[14px] font-bold leading-tight tracking-[0.06em] text-[#1e6650]",
          peuDeLignes ? "whitespace-pre-line" : "whitespace-nowrap",
        )}
        style={{ writingMode: "vertical-rl", transform: "rotate(180deg)" }}
        title={titre ?? libelle}
      >
        {texte}
      </span>
    </td>
  );
}

/** TOTAL DOUANE : une seule cellule Types+Compte+Libellé, texte à gauche, sans séparateur interne. */
function CelluleTotalGeneral({ children, souple = false }: { children: ReactNode; souple?: boolean }) {
  const largeur = RD_W_TYPE + RD_W_COMPTE + RD_W_LIBELLE;
  return (
    <td
      colSpan={3}
      className="rd-fige sticky z-[2] border px-2 py-1 text-left font-semibold"
      style={{
        left: 0,
        ...(souple ? {} : { width: largeur, minWidth: largeur }),
        borderColor: RD_TH_BORDURE,
        background: RD_ENTETE,
        color: "#ffffff",
        boxShadow: RD_STICKY_SHADOW,
      }}
    >
      {children}
    </td>
  );
}

/** Cellules figées : compte et libellé (après Types), comme le RD Model Excel. */
function CellulesFigees({
  compte,
  libelle,
  gras,
  colonnesSouples = false,
}: {
  compte: string;
  libelle: ReactNode;
  gras?: boolean;
  /** Vue mois : Libellé partage l’espace avec la colonne montant. */
  colonnesSouples?: boolean;
}) {
  return (
    <>
      <td
        className={cn("sticky z-[2] border px-2 py-1 whitespace-nowrap", gras && "font-semibold")}
        style={{ left: RD_W_TYPE, width: RD_W_COMPTE, minWidth: RD_W_COMPTE, borderColor: RD_BORDURE, ...MONO }}
      >
        {compte || "\u00A0"}
      </td>
      <td
        className={cn("sticky z-[2] min-w-0 border px-2 py-1", gras && "font-semibold")}
        style={{
          left: RD_W_TYPE + RD_W_COMPTE,
          ...(colonnesSouples ? {} : { width: RD_W_LIBELLE, minWidth: RD_W_LIBELLE }),
          borderColor: RD_BORDURE,
          boxShadow: RD_STICKY_SHADOW,
        }}
      >
        {libelle}
      </td>
    </>
  );
}

function EnteteFigee({
  libelles,
  indexMoisCourant = null,
  colonnesSouples = false,
}: {
  libelles: string[];
  /** Index 0-based de la colonne mois à teinter (couleur Types) ; null = aucun. */
  indexMoisCourant?: number | null;
  /** Vue mois : Libellé et montant se partagent l’espace restant. */
  colonnesSouples?: boolean;
}) {
  const th = {
    background: RD_TH,
    borderColor: RD_TH_BORDURE,
    color: "#ffffff",
  } as const;
  const thMois = {
    background: RD_TYPE,
    borderColor: RD_TH_BORDURE,
    color: RD_TYPE_TEXTE,
  } as const;
  return (
    <tr className="text-[11px] font-semibold uppercase tracking-[0.04em] text-white">
      <th
        className="sticky z-[3] border px-1.5 py-2 text-center"
        style={{ left: 0, width: RD_W_TYPE, minWidth: RD_W_TYPE, ...th }}
      >
        Types
      </th>
      <th
        className="sticky z-[3] border px-2 py-2 text-left"
        style={{ left: RD_W_TYPE, width: RD_W_COMPTE, minWidth: RD_W_COMPTE, ...th }}
      >
        Compte
      </th>
      <th
        className="sticky z-[3] border px-2 py-2 text-left"
        style={{
          left: RD_W_TYPE + RD_W_COMPTE,
          ...(colonnesSouples ? {} : { width: RD_W_LIBELLE, minWidth: RD_W_LIBELLE }),
          boxShadow: RD_STICKY_SHADOW,
          ...th,
        }}
      >
        Libellé
      </th>
      {libelles.map((m, i) => {
        const moisCourant = indexMoisCourant != null && i === indexMoisCourant;
        return (
          <th
            key={m}
            className="border px-1.5 py-2 text-center font-semibold whitespace-nowrap"
            style={moisCourant ? thMois : th}
          >
            {m}
          </th>
        );
      })}
    </tr>
  );
}

/** Libellé de total : une seule cellule figée (Compte + Libellé), texte à gauche. */
function CelluleTotalLibelle({ children, colonnesSouples = false }: { children: ReactNode; colonnesSouples?: boolean }) {
  return (
    <td
      colSpan={2}
      className="rd-fige sticky z-[2] border px-2 py-1 text-left font-semibold"
      style={{
        left: RD_W_TYPE,
        ...(colonnesSouples ? {} : { width: RD_W_COMPTE + RD_W_LIBELLE, minWidth: RD_W_COMPTE + RD_W_LIBELLE }),
        borderColor: RD_BORDURE,
        boxShadow: RD_STICKY_SHADOW,
      }}
    >
      {children}
    </td>
  );
}

function Montants({
  valeurs,
  unite,
  gras,
  indexMoisCourant = null,
  separateurBas = false,
  fond,
}: {
  valeurs: Array<string | number>;
  unite: UniteMontant;
  gras?: boolean;
  indexMoisCourant?: number | null;
  /** Bordure basse de bloc : uniquement sur les colonnes de montants (pas Types / Compte / Libellé). */
  separateurBas?: boolean;
  /** Fond imposé (ex. TOTAL DOUANE) : pas de teinte mois courant. */
  fond?: string;
}) {
  return (
    <>
      {valeurs.map((m, i) => {
        const moisCourant = fond == null && indexMoisCourant != null && i === indexMoisCourant;
        return (
          <td
            key={i}
            className={cn(
              "border px-1.5 py-1 text-center whitespace-nowrap",
              gras && "font-semibold",
              separateurBas && "border-b-2 border-b-[#94a3b8]",
            )}
            style={{
              borderColor: fond ? RD_TH_BORDURE : RD_BORDURE,
              background: fond ?? (moisCourant ? RD_TYPE : undefined),
              color: fond ? "#ffffff" : undefined,
              ...MONO,
            }}
          >
            {montantRd(m, unite)}
          </td>
        );
      })}
    </>
  );
}

/** Aperçu Excel (4 premières lignes de données, montants en M FCFA). */
function apercuFeuilleDouane(
  d: EtatRdModelDouane,
  id: FeuilleExportDouane,
  moisPeriode: number,
): { colonnes: string[]; lignes: string[][] } {
  const aoa =
    id === "annuelle"
      ? feuilleBlocsDouane(d, 12, true)
      : feuilleBlocsDouane(d, Math.min(12, Math.max(1, moisPeriode)), false, true);
  const colonnes = (aoa[0] ?? []).map((c) => String(c ?? ""));
  const lignes = aoa
    .slice(1)
    .filter((r) => r.some((c) => c != null && String(c).trim() !== ""))
    .slice(0, 4)
    .map((r) => colonnes.map((_, i) => (r[i] == null || r[i] === "" ? "" : String(r[i]))));
  while (lignes.length < 4) lignes.push(Array.from({ length: colonnes.length }, () => ""));
  return { colonnes, lignes };
}

/**
 * Feuille RD Model / Vue annuelle.
 * `seulMois` : une seule colonne = le mois d’index `nbMois - 1` (période courante).
 * Sinon : janvier → `nbMois`.
 */
function feuilleBlocsDouane(
  d: EtatRdModelDouane,
  nbMois: number,
  avecTotalColonne: boolean,
  seulMois = false,
): Array<Array<string | number | null>> {
  const n = Math.min(12, Math.max(1, nbMois));
  const index = n - 1;
  const millions = (v: string) => (Number(v) || 0) / 1e6;
  const valeurs = (montants: string[], total: string) => {
    if (seulMois) {
      const m = millions(montants[index] ?? "0");
      return avecTotalColonne ? [m, millions(total)] : [m];
    }
    return avecTotalColonne
      ? [...montants.slice(0, n).map(millions), millions(total)]
      : montants.slice(0, n).map(millions);
  };
  const libellesMois = seulMois ? [d.mois[index] ?? ""] : d.mois.slice(0, n);
  const entetes = ["Compte", "Libellé", ...libellesMois, ...(avecTotalColonne ? ["Total"] : [])];
  const lignes: Array<Array<string | number | null>> = [entetes];
  for (const b of d.blocs) {
    lignes.push(["", b.libelle]);
    for (const l of b.lignes) lignes.push([l.compte, l.libelle, ...valeurs(l.montants, l.total)]);
    lignes.push(["", b.libelle_total, ...valeurs(b.montants, b.total)]);
  }
  lignes.push([]);
  lignes.push([
    d.srot.map((s) => s.ligne).join(", "),
    d.total_douane.libelle,
    ...valeurs(d.total_douane.montants, d.total_douane.total),
  ]);
  return lignes;
}

/** Export Excel : feuilles RD Model et/ou Vue annuelle selon la sélection. */
async function exporterDouaneExcel(
  d: EtatRdModelDouane,
  moisPeriode: number,
  feuilles: FeuilleExportDouane[],
) {
  const XLSX = await import("xlsx");
  const classeur = XLSX.utils.book_new();
  const formater = (feuille: ReturnType<typeof XLSX.utils.aoa_to_sheet>) => {
    for (const cle of Object.keys(feuille)) {
      const cellule = feuille[cle] as { t?: string; z?: string } | undefined;
      if (!cle.startsWith("!") && cellule?.t === "n") cellule.z = "#,##0.00";
    }
  };

  if (feuilles.includes("rd-model")) {
    const nbMois = Math.min(12, Math.max(1, moisPeriode));
    const aoa = feuilleBlocsDouane(d, nbMois, false, true);
    const feuille = XLSX.utils.aoa_to_sheet(aoa);
    formater(feuille);
    feuille["!cols"] = [{ wch: 12 }, { wch: 48 }, { wch: 14 }];
    XLSX.utils.book_append_sheet(classeur, feuille, "RD Model");
  }

  if (feuilles.includes("annuelle")) {
    const aoa = feuilleBlocsDouane(d, 12, true);
    const feuille = XLSX.utils.aoa_to_sheet(aoa);
    formater(feuille);
    feuille["!cols"] = [{ wch: 12 }, { wch: 48 }, ...d.mois.map(() => ({ wch: 14 })), { wch: 14 }];
    XLSX.utils.book_append_sheet(classeur, feuille, "Vue annuelle");
  }

  XLSX.writeFile(classeur, `RD-Model-Douanes-${d.annee}.xlsx`);
}

function LignesBloc({
  b,
  valeurs,
  unite,
  indexMoisCourant = null,
  colonnesSouples = false,
}: {
  b: BlocRdModelDouane;
  valeurs: (montants: string[], total: string) => Array<string | number>;
  unite: UniteMontant;
  indexMoisCourant?: number | null;
  colonnesSouples?: boolean;
}) {
  const n = b.lignes.length;
  const rowspan = n + 1;
  const titreType = `${b.libelle} (${b.nature_libelle ?? "sans nature"}${b.ligne_srot ? ` · SROT ${b.ligne_srot}` : " · non reporté"})`;

  return (
    <>
      {b.lignes.map((l, i) => (
        <tr key={l.compte} className={RD_LIGNE_HOVER_CLS} style={styleLigne(RD_LIGNE, RD_LIGNE_HOVER, l.actif ? RD_TEXTE : "#94a3b8")}>
          {i === 0 ? <CelluleTypeVerticale libelle={b.libelle} rowSpan={rowspan} titre={titreType} /> : null}
          <CellulesFigees
            compte={l.compte}
            libelle={<span>{l.libelle}{l.actif ? "" : " (inactif)"}</span>}
            colonnesSouples={colonnesSouples}
          />
          <Montants valeurs={valeurs(l.montants, l.total)} unite={unite} indexMoisCourant={indexMoisCourant} />
        </tr>
      ))}
      <tr className={RD_LIGNE_HOVER_CLS} style={styleLigne(RD_TYPE, RD_TYPE, RD_TYPE_TEXTE)}>
        {n === 0 ? <CelluleTypeVerticale libelle={b.libelle} rowSpan={1} titre={titreType} /> : null}
        <CelluleTotalLibelle colonnesSouples={colonnesSouples}>
          {b.libelle_total}
          <span className="ml-1.5 text-[11px] font-normal text-[#5a8f78]">
            ({b.nature_libelle ?? "sans nature"}
            {b.ligne_srot ? ` · SROT ${b.ligne_srot}` : " · non reporté"})
          </span>
        </CelluleTotalLibelle>
        <Montants
          valeurs={valeurs(b.montants, b.total)}
          unite={unite}
          gras
          indexMoisCourant={indexMoisCourant}
          separateurBas
        />
      </tr>
    </>
  );
}

function OngletRdModel({ d, unite, moisPeriode }: { d: EtatRdModelDouane; unite: UniteMontant; moisPeriode: number }) {
  const index = Math.min(11, Math.max(0, moisPeriode - 1));
  const valeurs = (montants: string[], _total: string) => [montants[index] ?? "0"];
  const libelles = [(d.mois[index] ?? "…").toLocaleLowerCase("fr-FR")];

  return (
    <div className="flex flex-col gap-[18px]">
      <section className="min-w-0 overflow-hidden rounded-lg border border-[#e2e8f0] bg-white">
        <div className="flex flex-wrap items-end gap-x-4 gap-y-3 border-b border-[#e2e8f0] bg-white px-4 py-3">
          <div className="flex min-w-0 flex-col gap-0.5 pb-0.5">
            <span className="text-[15px] font-semibold text-[#0f172a]">
              RD Model › Douanes {d.mois[index] ?? ""} {d.annee}
            </span>
          </div>
        </div>
        <div className="overflow-x-auto">
          <table
            className="w-full table-fixed border-separate text-[12px] text-[#0f172a]"
            style={{ borderSpacing: 0 }}
          >
            <colgroup>
              <col style={{ width: RD_W_TYPE }} />
              <col style={{ width: RD_W_COMPTE }} />
              <col />
              <col />
            </colgroup>
            <thead>
              <EnteteFigee libelles={libelles} colonnesSouples />
            </thead>
            <tbody>
              {d.blocs.map((b) => (
                <LignesBloc
                  key={b.type ?? "sans-type"}
                  b={b}
                  valeurs={valeurs}
                  unite={unite}
                  colonnesSouples
                />
              ))}
              <tr className={RD_LIGNE_HOVER_CLS} style={styleLigne(RD_ENTETE, RD_ENTETE, "#ffffff")}>
                <CelluleTotalGeneral souple>{d.total_douane.libelle}</CelluleTotalGeneral>
                <Montants
                  valeurs={valeurs(d.total_douane.montants, d.total_douane.total)}
                  unite={unite}
                  gras
                  fond={RD_ENTETE}
                />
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
  const valeurs = (montants: string[], total: string): Array<string | number> => [...montants, total];
  const libelles = [...d.mois, "Total"];
  const indexMoisCourant =
    moisPeriode >= 1 && moisPeriode <= 12 ? moisPeriode - 1 : null;
  const extraits = new Set(d.mois_extraits);
  const clotures = new Set<number>();
  for (const e of d.executions) {
    if (e.statut === "CLOTUREE") clotures.add(Number(e.debut.slice(5, 7)));
  }

  return (
    <div className="flex flex-col gap-[18px]">
      <section className="min-w-0 overflow-hidden rounded-lg border border-[#e2e8f0] bg-white">
        <div className="flex flex-wrap items-end gap-x-4 gap-y-3 border-b border-[#e2e8f0] bg-white px-4 py-3">
          <div className="flex min-w-0 flex-col gap-0.5 pb-0.5">
            <span className="text-[15px] font-semibold text-[#0f172a]">Vue annuelle {d.annee}</span>
            <span className="text-[12.5px] text-[#64748b]">
              {extraits.size} mois extrait(s) · {clotures.size} clôturé(s) · montants en {libelleUniteCourt(unite)}.
              {indexMoisCourant != null ? ` · mois de période : ${d.mois[indexMoisCourant]}` : ""}
            </span>
          </div>
        </div>
        <div className="overflow-x-auto">
          <table className="w-full min-w-[1480px] border-separate text-[12px] text-[#0f172a]" style={{ borderSpacing: 0 }}>
            <thead>
              <EnteteFigee libelles={libelles} indexMoisCourant={indexMoisCourant} />
            </thead>
            <tbody>
              {d.blocs.map((b) => (
                <Fragment key={b.type ?? "sans-type"}>
                  <LignesBloc b={b} valeurs={valeurs} unite={unite} indexMoisCourant={indexMoisCourant} />
                </Fragment>
              ))}
              <tr className={RD_LIGNE_HOVER_CLS} style={styleLigne(RD_ENTETE, RD_ENTETE, "#ffffff")}>
                <CelluleTotalGeneral>{d.total_douane.libelle}</CelluleTotalGeneral>
                <Montants
                  valeurs={valeurs(d.total_douane.montants, d.total_douane.total)}
                  unite={unite}
                  gras
                  fond={RD_ENTETE}
                />
              </tr>
              {d.srot.map((s) => (
                <tr key={`srot-${s.ligne}`} className={RD_LIGNE_HOVER_CLS} style={styleLigne(RD_LIGNE, RD_LIGNE_HOVER)}>
                  <td
                    className="rd-type sticky z-[2] border px-1.5 py-1"
                    style={{ left: 0, width: RD_W_TYPE, minWidth: RD_W_TYPE, borderColor: RD_BORDURE, background: RD_LIGNE }}
                  />
                  <CellulesFigees
                    compte={`SROT ${s.ligne}`}
                    libelle={
                      <span>
                        Report SROT · {s.libelle ?? "—"} <span className="text-[11px] text-[#64748b]">({s.types.length} type(s))</span>
                      </span>
                    }
                  />
                  <Montants valeurs={valeurs(s.montants, s.total)} unite={unite} indexMoisCourant={indexMoisCourant} />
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
