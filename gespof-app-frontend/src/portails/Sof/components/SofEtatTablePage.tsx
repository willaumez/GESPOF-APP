import { useMemo, useState, type ReactNode } from "react";
import { Download } from "lucide-react";
import { toast } from "sonner";
import { SofPageHeader } from "@/portails/Sof/components/layout/SofPageHeader";
import {
  CardShell,
  MONO,
  tdCls,
  thCls,
} from "@/portails/Sof/components/SofCards";
import { SofTableZoneChargement } from "@/portails/Sof/components/SofTableChargement";
import { formatMontant } from "@/shared/lib/format";

export type ColonneEtat = {
  key: string;
  label: string;
  width?: string;
  /** Largeur mini (ex. libellés longs). */
  minWidth?: string | number;
  align?: "l" | "r" | "c";
  mono?: boolean;
  montant?: boolean;
  /** Colonne figée à gauche au scroll horizontal. */
  sticky?: boolean;
  /** Autorise le retour à la ligne (libellés longs). */
  wrap?: boolean;
  /** Largeur calée sur le contenu (nowrap + shrink-to-fit). */
  fitContent?: boolean;
};

export type ConfigEtatTable = {
  titre: string;
  description: string;
  remplace?: string;
  colonnes: ColonneEtat[];
  lignes: Array<Record<string, string | number | null>>;
  sousTitre?: string;
  /** Contrôles à droite de l’en-tête CardShell (pager, taille de page…). */
  headRight?: ReactNode;
  /** Place « Exporter .xlsx » dans l’en-tête de la carte (à droite), pas dans SofPageHeader. */
  exporterDansCarte?: boolean;
  /** Zone sous le tableau (2ᵉ pager). */
  pied?: ReactNode;
  tabs?: Array<{ id: string; label: string }>;
  /** Filtre lignes par tab si une colonne `tab` est présente. */
  tabKey?: string;
  totalKeys?: string[];
  actionsExtra?: ReactNode;
  onImporter?: () => void;
  importDisabled?: boolean;
  onRecharger?: () => void;
  rechargementEnCours?: boolean;
  synchroEnCours?: boolean;
  extraitLe?: string | null;
  messageSync?: string | null;
  /** Remplace onglets + tableau (ex. OracleChargement). */
  remplacerContenu?: ReactNode;
  /** Overlay « Chargement de la page… » sur le tableau (même loader SOF). */
  chargement?: boolean;
  /** Masque SofPageHeader (page parente gère titre / onglets). */
  masquerEntete?: boolean;
  /** Titre CardShell (défaut = titre page). */
  titreCarte?: string;
  /** Sous-titre à droite du titre (même ligne). */
  sousTitreInline?: boolean;
  /** Clic ligne (ex. drill AUTO / MANUEL / AJUSTEMENT). */
  onRowClick?: (row: Record<string, string | number | null>) => void;
};

/**
 * État / tableau consolidé SOF (SROT, exécution, rapports) — lecture maquette.
 */
export function SofEtatTablePage({ config }: { config: ConfigEtatTable }) {
  const [tab, setTab] = useState(config.tabs?.[0]?.id ?? "");

  const lignes = useMemo(() => {
    if (!config.tabs || !config.tabKey) return config.lignes;
    return config.lignes.filter((l) => String(l[config.tabKey!]) === tab);
  }, [config, tab]);

  const totaux = useMemo(() => {
    const keys = config.totalKeys ?? [];
    const out: Record<string, number> = {};
    for (const k of keys) {
      out[k] = lignes.reduce((s, l) => s + (Number(l[k]) || 0), 0);
    }
    return out;
  }, [lignes, config.totalKeys]);

  const boutonExporter = (
    <button
      type="button"
      onClick={() => toast.info("Export Excel à venir.", { duration: 3000 })}
      className="inline-flex h-[38px] items-center gap-1.5 rounded-md border border-[#cbd5e1] bg-white px-3.5 text-[13.5px] font-semibold text-[#0f172a] hover:brightness-95"
    >
      <Download className="size-4" />
      Exporter .xlsx
    </button>
  );

  const actionsEntete =
    config.exporterDansCarte && !config.actionsExtra ? undefined : (
      <div className="flex flex-wrap gap-2">
        {config.actionsExtra}
        {config.exporterDansCarte ? null : boutonExporter}
      </div>
    );

  const headRightCarte =
    config.exporterDansCarte || config.headRight ? (
      <>
        {config.headRight}
        {config.exporterDansCarte ? boutonExporter : null}
      </>
    ) : undefined;

  return (
    <div className="flex flex-col gap-6">
      {config.masquerEntete ? null : (
        <SofPageHeader
          title={config.titre}
          description={config.description}
          remplace={config.remplace}
          onImporter={config.onImporter}
          importDisabled={config.importDisabled}
          onRecharger={config.onRecharger}
          rechargementEnCours={config.rechargementEnCours}
          synchroEnCours={config.synchroEnCours}
          extraitLe={config.extraitLe}
          messageSync={config.messageSync}
          actions={actionsEntete}
        />
      )}

      {config.remplacerContenu ? (
        config.remplacerContenu
      ) : (
        <>
      {config.tabs?.length ? (
        <div className="flex gap-1 border-b border-[#e2e8f0]">
          {config.tabs.map((t) => (
            <button
              key={t.id}
              type="button"
              onClick={() => setTab(t.id)}
              className="px-3.5 py-2 text-[13.5px] font-medium"
              style={{
                color: tab === t.id ? "#1e6650" : "#64748b",
                borderBottom: tab === t.id ? "2px solid #2a7f62" : "2px solid transparent",
              }}
            >
              {t.label}
            </button>
          ))}
        </div>
      ) : null}

      <SofTableZoneChargement
        chargement={!!config.chargement}
        message="Chargement des données…"
      >
      <CardShell
        title={config.titreCarte ?? config.titre}
        sub={config.sousTitre ?? `${lignes.length} lignes`}
        subInline={config.sousTitreInline}
        headRight={headRightCarte}
      >
        <div className="overflow-auto min-h-[160px]">
          <table className="w-full min-w-[1200px] border-collapse">
            <thead>
              <tr className="border-b border-[#e2e8f0] bg-[#f8fafc]">
                {config.colonnes.map((c) => (
                  <th
                    key={c.key}
                    className={`${thCls}${c.sticky ? " sticky left-0 z-20 border-r border-[#e2e8f0] bg-[#f8fafc]" : ""}${c.fitContent ? " whitespace-nowrap" : ""}`}
                    style={{
                      textAlign:
                        c.align === "r" ? "right" : c.align === "c" ? "center" : "left",
                      width: c.fitContent ? "1%" : c.width,
                      minWidth: c.fitContent
                        ? "max-content"
                        : (c.minWidth ?? c.width),
                      whiteSpace: c.wrap
                        ? "normal"
                        : c.fitContent
                          ? "nowrap"
                          : undefined,
                    }}
                  >
                    {c.label}
                  </th>
                ))}
              </tr>
            </thead>
            <tbody>
              {lignes.length === 0 ? (
                <tr>
                  <td
                    colSpan={config.colonnes.length}
                    className="px-4 py-10 text-center text-sm text-[#64748b]"
                  >
                    {config.chargement
                      ? " "
                      : "Aucune donnée pour la période — imports et calculs à brancher."}
                  </td>
                </tr>
              ) : (
                lignes.map((l, i) => {
                  const niveau = Number(l._niveau ?? 0);
                  const gras = l._fw === 1;
                  // Fond sur chaque <td> (pas sur <tr>) pour que la colonne sticky
                  // et le reste de la ligne changent ensemble au hover.
                  const fondCellule = gras
                    ? "bg-[#f8fafc] group-hover:bg-[#eef6f2]"
                    : "bg-white group-hover:bg-[#eef6f2]";
                  return (
                  <tr
                    key={i}
                    className="group border-b border-[#f1f5f9]"
                    style={{
                      cursor: config.onRowClick ? "pointer" : undefined,
                    }}
                    onClick={() => config.onRowClick?.(l)}
                  >
                    {config.colonnes.map((c) => {
                      const v = l[c.key];
                      const txt =
                        c.montant && typeof v === "number"
                          ? formatMontant(v)
                          : v == null || v === ""
                            ? "—"
                            : String(v);
                      const indent =
                        c.key === "libelle" && niveau > 0
                          ? 12 + niveau * 16
                          : undefined;
                      return (
                        <td
                          key={c.key}
                          className={`${tdCls} ${fondCellule}${c.sticky ? " sticky left-0 z-10 border-r border-[#e2e8f0]" : ""}${c.fitContent || c.montant ? " whitespace-nowrap" : ""}`}
                          style={{
                            textAlign:
                              c.align === "r"
                                ? "right"
                                : c.align === "c"
                                  ? "center"
                                  : "left",
                            fontFamily: c.mono || c.montant ? MONO : undefined,
                            fontWeight: gras ? 600 : undefined,
                            width: c.fitContent ? "1%" : c.width,
                            minWidth: c.fitContent
                              ? "max-content"
                              : (c.minWidth ?? c.width),
                            maxWidth: c.wrap ? 420 : undefined,
                            whiteSpace: c.wrap
                              ? "normal"
                              : c.fitContent || c.montant
                                ? "nowrap"
                                : undefined,
                            overflowWrap: c.wrap ? "break-word" : undefined,
                            paddingLeft: indent,
                          }}
                          title={c.key === "libelle" ? txt : undefined}
                        >
                          {txt}
                        </td>
                      );
                    })}
                  </tr>
                  );
                })
              )}
              {config.totalKeys?.length && lignes.length > 0 ? (
                <tr className="bg-[#f0f7f4]">
                  {config.colonnes.map((c, idx) => (
                    <td
                      key={c.key}
                      className={`${tdCls}${c.sticky ? " sticky left-0 z-10 border-r border-[#e2e8f0] bg-[#f0f7f4]" : ""}`}
                      style={{
                        fontWeight: 600,
                        textAlign: c.align === "r" ? "right" : "left",
                        fontFamily: c.montant ? MONO : undefined,
                        width: c.fitContent ? "1%" : undefined,
                        minWidth: c.fitContent
                          ? "max-content"
                          : (c.minWidth ?? c.width),
                        whiteSpace: c.fitContent ? "nowrap" : undefined,
                      }}
                    >
                      {idx === 0
                        ? "Total"
                        : c.montant && totaux[c.key] != null
                          ? formatMontant(totaux[c.key])
                          : ""}
                    </td>
                  ))}
                </tr>
              ) : null}
            </tbody>
          </table>
        </div>
        {config.pied ? (
          <div className="flex justify-end border-t border-[#e2e8f0] px-4 py-3">
            {config.pied}
          </div>
        ) : null}
      </CardShell>
      </SofTableZoneChargement>
        </>
      )}
    </div>
  );
}
